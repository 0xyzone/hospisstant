<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentExtraction extends Model
{
    protected $fillable = [
        'document_id',
        'ocr_result_id',
        'extracted_data',
        'field_confidences',
        'low_confidence_fields',
        'suggested_category_id',
        'suggested_patient_id',
        'suggested_hospital_id',
        'suggested_encounter_id',
        'patient_match_candidates',
        'encounter_match_candidates',
        'user_corrections',
        'is_confirmed',
        'confirmed_by',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'extracted_data' => 'array',
            'field_confidences' => 'array',
            'low_confidence_fields' => 'array',
            'patient_match_candidates' => 'array',
            'encounter_match_candidates' => 'array',
            'user_corrections' => 'array',
            'is_confirmed' => 'boolean',
            'confirmed_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function ocrResult(): BelongsTo
    {
        return $this->belongsTo(DocumentOcrResult::class, 'ocr_result_id');
    }

    public function suggestedCategory(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'suggested_category_id');
    }

    public function suggestedPatient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'suggested_patient_id');
    }

    public function suggestedHospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class, 'suggested_hospital_id');
    }

    public function suggestedEncounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class, 'suggested_encounter_id');
    }
}
