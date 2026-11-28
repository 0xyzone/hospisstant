<?php

namespace App\Services\Document;

use App\Models\Document;
use App\Models\DocumentRelationship;
use App\Models\Encounter;
use App\Services\AuditService;
use Illuminate\Support\Collection;

final class DocumentRelationshipService
{
    /**
     * Find candidate encounters for a document based on patient, hospital,
     * registration number, and date proximity.
     *
     * @return Collection<int, array{encounter: Encounter, score: float, reasons: list<string>}>
     */
    public function suggestEncounters(Document $document): Collection
    {
        if (! $document->patient_id) {
            return collect();
        }

        $encounters = Encounter::query()
            ->with('hospital')
            ->where('patient_id', $document->patient_id)
            ->orderByDesc('visit_date')
            ->limit(25)
            ->get();

        $results = [];

        foreach ($encounters as $encounter) {
            $score = 0.0;
            $reasons = [];

            if ($document->hospital_id && $encounter->hospital_id === $document->hospital_id) {
                $score += 25.0;
                $reasons[] = 'Same hospital';
            }

            if (
                $document->registration_number &&
                $encounter->hospital_registration_no &&
                strcasecmp(trim($document->registration_number), trim($encounter->hospital_registration_no)) === 0
            ) {
                $score += 45.0;
                $reasons[] = "Matching Hospital Reg No ({$encounter->hospital_registration_no})";
            }

            if ($document->document_date && $encounter->visit_date) {
                $daysDiff = abs($document->document_date->diffInDays($encounter->visit_date));
                if ($daysDiff === 0) {
                    $score += 35.0;
                    $reasons[] = 'Same visit date';
                } elseif ($daysDiff <= 3) {
                    $score += 25.0;
                    $reasons[] = "Within {$daysDiff} day(s) of visit date";
                } elseif ($daysDiff <= 7) {
                    $score += 10.0;
                    $reasons[] = "Within {$daysDiff} days of visit date";
                }
            }

            if ($score >= 30.0) {
                $results[] = [
                    'encounter' => $encounter,
                    'score' => min(100.0, $score),
                    'reasons' => $reasons,
                ];
            }
        }

        return collect($results)->sortByDesc('score')->values();
    }

    /**
     * Suggest relationships between this document and other documents of the same patient.
     */
    public function suggestDocumentRelationships(Document $document): void
    {
        if (! $document->patient_id) {
            return;
        }

        $others = Document::query()
            ->where('patient_id', $document->patient_id)
            ->where('id', '!=', $document->id)
            ->latest('document_date')
            ->limit(30)
            ->get();

        foreach ($others as $other) {
            $score = 0.0;
            $reasons = [];

            if ($document->encounter_id && $other->encounter_id === $document->encounter_id) {
                $score += 60.0;
                $reasons[] = 'Same hospital encounter';
            }

            if ($document->hospital_id && $other->hospital_id === $document->hospital_id) {
                $score += 15.0;
                $reasons[] = 'Same hospital';
            }

            if (
                $document->registration_number &&
                $other->registration_number &&
                strcasecmp(trim($document->registration_number), trim($other->registration_number)) === 0
            ) {
                $score += 35.0;
                $reasons[] = "Matching Reg No ({$document->registration_number})";
            }

            if ($document->document_date && $other->document_date) {
                $days = abs($document->document_date->diffInDays($other->document_date));
                if ($days === 0) {
                    $score += 25.0;
                    $reasons[] = 'Same document date';
                } elseif ($days <= 3) {
                    $score += 15.0;
                    $reasons[] = "Dates within {$days} day(s)";
                }
            }

            if ($score >= 40.0) {
                $firstId = min($document->id, $other->id);
                $secondId = max($document->id, $other->id);

                DocumentRelationship::firstOrCreate(
                    [
                        'source_document_id' => $firstId,
                        'related_document_id' => $secondId,
                    ],
                    [
                        'encounter_id' => $document->encounter_id ?? $other->encounter_id,
                        'relationship_type' => 'same_encounter',
                        'confidence_score' => min(100.0, $score),
                        'match_reasons' => $reasons,
                        'status' => ($document->encounter_id && $other->encounter_id === $document->encounter_id) ? 'confirmed' : 'suggested',
                    ]
                );
            }
        }
    }

    public function confirmRelationship(DocumentRelationship $relationship, ?int $userId = null): void
    {
        $relationship->update([
            'status' => 'confirmed',
            'reviewed_by' => $userId,
            'reviewed_at' => now(),
        ]);

        AuditService::log('relationship.confirmed', $relationship);
    }

    public function rejectRelationship(DocumentRelationship $relationship, ?int $userId = null): void
    {
        $relationship->update([
            'status' => 'rejected',
            'reviewed_by' => $userId,
            'reviewed_at' => now(),
        ]);

        AuditService::log('relationship.rejected', $relationship);
    }

    public function linkManually(Document $source, Document $related, string $type = 'same_encounter', ?int $userId = null): DocumentRelationship
    {
        $firstId = min($source->id, $related->id);
        $secondId = max($source->id, $related->id);

        $rel = DocumentRelationship::updateOrCreate(
            ['source_document_id' => $firstId, 'related_document_id' => $secondId],
            [
                'encounter_id' => $source->encounter_id ?? $related->encounter_id,
                'relationship_type' => $type,
                'confidence_score' => 100.0,
                'match_reasons' => ['Manually linked by staff'],
                'status' => 'confirmed',
                'created_by' => $userId,
                'reviewed_by' => $userId,
                'reviewed_at' => now(),
            ]
        );

        AuditService::log('relationship.manual_linked', $rel);

        return $rel;
    }
}
