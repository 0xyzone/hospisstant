<?php

namespace App\Http\Controllers;

use App\Models\DocumentFile;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentFileController extends Controller
{
    public function view(Request $request, DocumentFile $documentFile): StreamedResponse
    {
        $document = $documentFile->document;
        Gate::authorize('view', $document);

        $disk = Storage::disk($documentFile->disk);
        abort_unless($disk->exists($documentFile->file_path), 404);

        return $disk->response($documentFile->file_path, $documentFile->original_filename, [
            'Content-Type' => $documentFile->mime_type ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function download(Request $request, DocumentFile $documentFile): StreamedResponse
    {
        $document = $documentFile->document;
        Gate::authorize('download', $document);

        $disk = Storage::disk($documentFile->disk);
        abort_unless($disk->exists($documentFile->file_path), 404);

        AuditService::log(
            event: 'document.downloaded',
            auditable: $document,
            newValues: [
                'file_id' => $documentFile->id,
                'version_type' => $documentFile->version_type,
                'filename' => $documentFile->original_filename,
            ]
        );

        return $disk->download(
            $documentFile->file_path,
            $documentFile->original_filename ?? "{$document->document_code}_{$documentFile->version_type}"
        );
    }
}
