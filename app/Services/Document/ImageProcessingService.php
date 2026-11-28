<?php

namespace App\Services\Document;

use App\Models\Document;
use App\Models\DocumentFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;

final class ImageProcessingService
{
    private ImageManager $manager;

    public function __construct()
    {
        $driver = extension_loaded('imagick') ? new ImagickDriver() : new GdDriver();
        $this->manager = new ImageManager($driver);
    }

    /**
     * Store the exact original uploaded file in private storage without any destructive modification.
     */
    public function storeOriginal(Document $document, UploadedFile $file, ?int $userId = null): DocumentFile
    {
        $disk = 'private';
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $filename = 'original_' . Str::random(8) . '.' . $ext;
        $directory = "documents/{$document->ulid}/original";
        $path = $file->storeAs($directory, $filename, $disk);

        $absolutePath = Storage::disk($disk)->path($path);
        $hash = hash_file('sha256', $absolutePath) ?: null;
        [$width, $height] = $this->getImageDimensions($absolutePath, $file->getMimeType());

        return DocumentFile::create([
            'document_id' => $document->id,
            'version_type' => 'original',
            'disk' => $disk,
            'file_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'file_size' => $file->getSize() ?: filesize($absolutePath),
            'width' => $width,
            'height' => $height,
            'sha256_hash' => $hash,
            'processing_metadata' => ['preserved_original' => true],
            'is_current' => true,
            'created_by' => $userId,
        ]);
    }

    /**
     * Store a base64-encoded image from the camera/canvas capture while preserving original bytes.
     */
    public function storeOriginalFromBase64(Document $document, string $base64Data, string $filename = 'capture.jpg', ?int $userId = null): DocumentFile
    {
        $disk = 'private';
        if (str_contains($base64Data, ',')) {
            [, $base64Data] = explode(',', $base64Data, 2);
        }

        $binary = base64_decode($base64Data, true);
        if ($binary === false) {
            throw new \InvalidArgumentException('Invalid base64 image payload.');
        }

        $ext = pathinfo($filename, PATHINFO_EXTENSION) ?: 'jpg';
        $path = "documents/{$document->ulid}/original/original_" . Str::random(8) . ".{$ext}";
        Storage::disk($disk)->put($path, $binary);

        $absolutePath = Storage::disk($disk)->path($path);
        $mime = mime_content_type($absolutePath) ?: 'image/jpeg';
        $hash = hash('sha256', $binary);
        [$width, $height] = $this->getImageDimensions($absolutePath, $mime);

        return DocumentFile::create([
            'document_id' => $document->id,
            'version_type' => 'original',
            'disk' => $disk,
            'file_path' => $path,
            'original_filename' => $filename,
            'mime_type' => $mime,
            'file_size' => strlen($binary),
            'width' => $width,
            'height' => $height,
            'sha256_hash' => $hash,
            'processing_metadata' => ['preserved_original' => true, 'source' => 'camera'],
            'is_current' => true,
            'created_by' => $userId,
        ]);
    }

    /**
     * Generate processed, print-ready, and thumbnail versions from the original image.
     * Never modifies the original file.
     *
     * @param array{
     *     rotate?: int,
     *     crop?: array{x: int|float, y: int|float, width: int|float, height: int|float, unit?: string}|null,
     *     brightness?: int,
     *     contrast?: int,
     *     sharpen?: int,
     *     grayscale?: bool,
     *     enhance_bill?: bool
     * } $options
     * @return array{processed: ?DocumentFile, print_ready: ?DocumentFile, thumbnail: ?DocumentFile}
     */
    public function processImage(Document $document, DocumentFile $originalFile, array $options = [], ?int $userId = null): array
    {
        if (! str_starts_with((string) $originalFile->mime_type, 'image/')) {
            return ['processed' => null, 'print_ready' => null, 'thumbnail' => null];
        }

        $disk = $originalFile->disk;
        $sourcePath = Storage::disk($disk)->path($originalFile->file_path);

        $image = $this->manager->decodePath($sourcePath);
        $image->orient();

        $rotate = (int) ($options['rotate'] ?? 0);
        if ($rotate !== 0 && $rotate % 360 !== 0) {
            $image->rotate(-$rotate);
        }

        if (! empty($options['crop']) && is_array($options['crop'])) {
            $crop = $options['crop'];
            $imgW = $image->width();
            $imgH = $image->height();
            $isPercent = ($crop['unit'] ?? 'px') === 'percent';

            $cw = (int) round($isPercent ? ($imgW * ((float) $crop['width'] / 100)) : (float) $crop['width']);
            $ch = (int) round($isPercent ? ($imgH * ((float) $crop['height'] / 100)) : (float) $crop['height']);
            $cx = (int) round($isPercent ? ($imgW * ((float) $crop['x'] / 100)) : (float) $crop['x']);
            $cy = (int) round($isPercent ? ($imgH * ((float) $crop['y'] / 100)) : (float) $crop['y']);

            if ($cw > 20 && $ch > 20) {
                $image->crop(
                    min($cw, max(1, $imgW - $cx)),
                    min($ch, max(1, $imgH - $cy)),
                    max(0, $cx),
                    max(0, $cy)
                );
            }
        }

        $brightness = (int) ($options['brightness'] ?? 4);
        $contrast = (int) ($options['contrast'] ?? 12);
        $sharpen = (int) ($options['sharpen'] ?? 10);
        $enhanceBill = (bool) ($options['enhance_bill'] ?? true);

        if ($enhanceBill) {
            if ($brightness !== 0) {
                $image->brightness(max(-100, min(100, $brightness)));
            }
            if ($contrast !== 0) {
                $image->contrast(max(-100, min(100, $contrast)));
            }
            if ($sharpen > 0) {
                $image->sharpen(min(100, $sharpen));
            }
        }

        // Save processed image (high quality JPEG)
        $processedPath = "documents/{$document->ulid}/processed/processed_" . Str::random(8) . '.jpg';
        $processedBinary = (string) $image->encodeUsingMediaType('image/jpeg', quality: 92);
        Storage::disk($disk)->put($processedPath, $processedBinary);

        DocumentFile::query()
            ->where('document_id', $document->id)
            ->whereIn('version_type', ['processed', 'print_ready', 'thumbnail'])
            ->update(['is_current' => false]);

        $processedFile = DocumentFile::create([
            'document_id' => $document->id,
            'version_type' => 'processed',
            'disk' => $disk,
            'file_path' => $processedPath,
            'original_filename' => 'processed_' . ($originalFile->original_filename ?? 'document.jpg'),
            'mime_type' => 'image/jpeg',
            'file_size' => strlen($processedBinary),
            'width' => $image->width(),
            'height' => $image->height(),
            'sha256_hash' => hash('sha256', $processedBinary),
            'processing_metadata' => $options,
            'is_current' => true,
            'created_by' => $userId,
        ]);

        // Print-ready version (lossless PNG or high-res clean contrast, optionally grayscale)
        $printImage = clone $image;
        if (! empty($options['grayscale'])) {
            $printImage->greyscale();
        }
        $printPath = "documents/{$document->ulid}/print/print_" . Str::random(8) . '.png';
        $printBinary = (string) $printImage->encodeUsingMediaType('image/png');
        Storage::disk($disk)->put($printPath, $printBinary);

        $printReadyFile = DocumentFile::create([
            'document_id' => $document->id,
            'version_type' => 'print_ready',
            'disk' => $disk,
            'file_path' => $printPath,
            'original_filename' => 'print_' . pathinfo($originalFile->original_filename ?? 'document', PATHINFO_FILENAME) . '.png',
            'mime_type' => 'image/png',
            'file_size' => strlen($printBinary),
            'width' => $printImage->width(),
            'height' => $printImage->height(),
            'sha256_hash' => hash('sha256', $printBinary),
            'processing_metadata' => array_merge($options, ['dpi_target' => 300]),
            'is_current' => true,
            'created_by' => $userId,
        ]);

        // Thumbnail (400px wide)
        $thumbImage = clone $image;
        $thumbImage->scaleDown(width: 400);
        $thumbPath = "documents/{$document->ulid}/thumbs/thumb_" . Str::random(8) . '.jpg';
        $thumbBinary = (string) $thumbImage->encodeUsingMediaType('image/jpeg', quality: 80);
        Storage::disk($disk)->put($thumbPath, $thumbBinary);

        $thumbnailFile = DocumentFile::create([
            'document_id' => $document->id,
            'version_type' => 'thumbnail',
            'disk' => $disk,
            'file_path' => $thumbPath,
            'original_filename' => 'thumb.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => strlen($thumbBinary),
            'width' => $thumbImage->width(),
            'height' => $thumbImage->height(),
            'sha256_hash' => hash('sha256', $thumbBinary),
            'processing_metadata' => ['width' => 400],
            'is_current' => true,
            'created_by' => $userId,
        ]);

        return [
            'processed' => $processedFile,
            'print_ready' => $printReadyFile,
            'thumbnail' => $thumbnailFile,
        ];
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function getImageDimensions(string $absolutePath, ?string $mime): array
    {
        if (! $mime || ! str_starts_with($mime, 'image/')) {
            return [null, null];
        }

        $info = @getimagesize($absolutePath);
        if (! is_array($info)) {
            return [null, null];
        }

        return [(int) $info[0], (int) $info[1]];
    }
}
