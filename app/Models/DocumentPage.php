<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPage extends Model
{
    protected $fillable = [
        'document_id',
        'page_number',
        'original_file_id',
        'processed_file_id',
        'print_ready_file_id',
        'ocr_text',
        'confidence',
    ];

    protected function casts(): array
    {
        return [
            'page_number' => 'integer',
            'confidence' => 'decimal:2',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function originalFile(): BelongsTo
    {
        return $this->belongsTo(DocumentFile::class, 'original_file_id');
    }

    public function processedFile(): BelongsTo
    {
        return $this->belongsTo(DocumentFile::class, 'processed_file_id');
    }

    public function printReadyFile(): BelongsTo
    {
        return $this->belongsTo(DocumentFile::class, 'print_ready_file_id');
    }
}
