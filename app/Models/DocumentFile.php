<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class DocumentFile extends Model
{
    protected $fillable = [
        'document_id',
        'version_type',
        'disk',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'width',
        'height',
        'sha256_hash',
        'processing_metadata',
        'is_current',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'processing_metadata' => 'array',
            'is_current' => 'boolean',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function signedViewUrl(int $minutes = 15): string
    {
        return URL::temporarySignedRoute('documents.files.view', now()->addMinutes($minutes), [
            'documentFile' => $this->id,
        ]);
    }

    public function signedDownloadUrl(int $minutes = 15): string
    {
        return URL::temporarySignedRoute('documents.files.download', now()->addMinutes($minutes), [
            'documentFile' => $this->id,
        ]);
    }
}
