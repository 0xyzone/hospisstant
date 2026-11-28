<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentOcrResult extends Model
{
    protected $fillable = [
        'document_id',
        'provider',
        'raw_text',
        'raw_payload',
        'language_detected',
        'overall_confidence',
        'status',
        'error_message',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'overall_confidence' => 'decimal:2',
            'processed_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
