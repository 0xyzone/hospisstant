<?php

namespace App\Models;

use App\Services\Nepal\BikramSambatService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Document extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ulid',
        'document_code',
        'patient_id',
        'hospital_id',
        'encounter_id',
        'document_category_id',
        'title',
        'document_date',
        'document_date_bs',
        'extracted_date_text',
        'bill_number',
        'receipt_number',
        'report_number',
        'registration_number',
        'total_amount',
        'currency',
        'processing_status',
        'verification_status',
        'classification_confidence',
        'source_type',
        'notes',
        'uploaded_by',
        'verified_by',
        'verified_at',
        'retention_until',
    ];

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'total_amount' => 'decimal:2',
            'classification_confidence' => 'decimal:2',
            'verified_at' => 'datetime',
            'retention_until' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Document $document): void {
            if (empty($document->ulid)) {
                $document->ulid = (string) Str::ulid();
            }
            if (empty($document->document_code)) {
                $document->document_code = self::generateDocumentCode();
            }
            if ($document->document_date && empty($document->document_date_bs)) {
                $document->document_date_bs = BikramSambatService::adToBs($document->document_date);
            }
        });

        static::updating(function (Document $document): void {
            if ($document->isDirty('document_date') && $document->document_date) {
                $document->document_date_bs = BikramSambatService::adToBs($document->document_date);
            }
        });
    }

    public static function generateDocumentCode(): string
    {
        $year = now()->format('Y');
        $prefix = "DOC-{$year}-";
        $latest = self::withTrashed()
            ->where('document_code', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('document_code');

        $nextNumber = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $m)) {
            $nextNumber = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $nextNumber, 6, '0', STR_PAD_LEFT);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'document_category_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(DocumentFile::class);
    }

    public function originalFile(): HasOne
    {
        return $this->hasOne(DocumentFile::class)
            ->where('version_type', 'original')
            ->where('is_current', true)
            ->orderByDesc('id');
    }

    public function processedFile(): HasOne
    {
        return $this->hasOne(DocumentFile::class)
            ->where('version_type', 'processed')
            ->where('is_current', true)
            ->orderByDesc('id');
    }

    public function printReadyFile(): HasOne
    {
        return $this->hasOne(DocumentFile::class)
            ->where('version_type', 'print_ready')
            ->where('is_current', true)
            ->orderByDesc('id');
    }

    public function thumbnailFile(): HasOne
    {
        return $this->hasOne(DocumentFile::class)
            ->where('version_type', 'thumbnail')
            ->where('is_current', true)
            ->orderByDesc('id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(DocumentPage::class)->orderBy('page_number');
    }

    public function ocrResults(): HasMany
    {
        return $this->hasMany(DocumentOcrResult::class)->latest();
    }

    public function latestOcrResult(): HasOne
    {
        return $this->hasOne(DocumentOcrResult::class)->latestOfMany();
    }

    public function extraction(): HasOne
    {
        return $this->hasOne(DocumentExtraction::class)->latestOfMany();
    }

    public function processingJobs(): HasMany
    {
        return $this->hasMany(DocumentProcessingJob::class)->latest();
    }

    public function processingLogs(): HasMany
    {
        return $this->hasMany(DocumentProcessingLog::class)->latest('created_at');
    }

    public function sourceRelationships(): HasMany
    {
        return $this->hasMany(DocumentRelationship::class, 'source_document_id');
    }

    public function targetRelationships(): HasMany
    {
        return $this->hasMany(DocumentRelationship::class, 'related_document_id');
    }
}
