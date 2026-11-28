<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Encounter;
use App\Models\Patient;
use App\Models\PatientIdentifier;
use App\Services\Nepal\BikramSambatService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PatientMatchingService
{
    /**
     * Find potential matching patients using multiple attributes:
     * hospital registration number, phone, DOB, and normalized name similarity.
     *
     * @return Collection<int, array{patient: Patient, score: float, reasons: list<string>}>
     */
    public function findCandidates(
        ?string $name = null,
        ?string $phone = null,
        ?string $hospitalRegNo = null,
        ?int $hospitalId = null,
        ?string $dob = null,
        ?int $excludePatientId = null,
    ): Collection {
        $candidates = [];

        $normalizedPhone = BikramSambatService::normalizeNepalPhone($phone);
        $normalizedName = $name ? Patient::normalizeName($name) : null;

        // 1. Exact identifier match (Hospital Reg No / Hospital Patient ID)
        if ($hospitalRegNo) {
            $identQuery = PatientIdentifier::query()
                ->with('patient')
                ->where('identifier_value', trim($hospitalRegNo));

            if ($hospitalId) {
                $identQuery->where(function ($q) use ($hospitalId): void {
                    $q->where('hospital_id', $hospitalId)->orWhereNull('hospital_id');
                });
            }

            foreach ($identQuery->get() as $ident) {
                if (! $ident->patient || $ident->patient->merged_into_patient_id) {
                    continue;
                }
                if ($excludePatientId && $ident->patient_id === $excludePatientId) {
                    continue;
                }
                $this->addScore($candidates, $ident->patient, 60.0, "Matching Hospital ID / Reg No ({$hospitalRegNo})");
            }
        }

        // 2. Exact phone match
        if ($normalizedPhone) {
            $phonePatients = Patient::query()
                ->whereNull('merged_into_patient_id')
                ->where('phone', $normalizedPhone)
                ->when($excludePatientId, fn ($q) => $q->where('id', '!=', $excludePatientId))
                ->get();

            foreach ($phonePatients as $patient) {
                $this->addScore($candidates, $patient, 45.0, "Matching Phone ({$normalizedPhone})");
            }
        }

        // 3. Name similarity + DOB match
        if ($normalizedName && mb_strlen($normalizedName) >= 3) {
            $tokens = array_filter(explode(' ', $normalizedName), fn (string $t) => mb_strlen($t) >= 2);
            $nameQuery = Patient::query()
                ->whereNull('merged_into_patient_id')
                ->when($excludePatientId, fn ($q) => $q->where('id', '!=', $excludePatientId));

            if (count($tokens) > 0) {
                $nameQuery->where(function ($q) use ($tokens): void {
                    foreach ($tokens as $token) {
                        $q->orWhere('normalized_name', 'like', "%{$token}%");
                    }
                });
            }

            foreach ($nameQuery->limit(40)->get() as $patient) {
                similar_text($normalizedName, $patient->normalized_name, $percent);
                if ($percent >= 72.0) {
                    $nameScore = round($percent * 0.4, 2);
                    $this->addScore($candidates, $patient, $nameScore, sprintf('Name similarity (%.0f%%)', $percent));

                    if ($dob && $patient->date_of_birth && $patient->date_of_birth->format('Y-m-d') === $dob) {
                        $this->addScore($candidates, $patient, 25.0, 'Matching Date of Birth');
                    }
                }
            }
        }

        return collect($candidates)
            ->sortByDesc('score')
            ->take(10)
            ->values();
    }

    /**
     * Merge a duplicate patient into a target patient, preserving all documents,
     * encounters, identifiers, and writing an audit log.
     */
    public function mergePatients(Patient $source, Patient $target): void
    {
        if ($source->id === $target->id) {
            return;
        }

        DB::transaction(function () use ($source, $target): void {
            Encounter::query()
                ->where('patient_id', $source->id)
                ->update(['patient_id' => $target->id]);

            Document::query()
                ->where('patient_id', $source->id)
                ->update(['patient_id' => $target->id]);

            PatientIdentifier::query()
                ->where('patient_id', $source->id)
                ->update(['patient_id' => $target->id, 'is_primary' => false]);

            // Preserve any missing metadata on target
            $updates = [];
            foreach (['phone', 'date_of_birth', 'dob_bs', 'address', 'district', 'province', 'blood_group'] as $field) {
                if (empty($target->{$field}) && ! empty($source->{$field})) {
                    $updates[$field] = $source->{$field};
                }
            }
            if (! empty($updates)) {
                $target->update($updates);
            }

            $source->update([
                'merged_into_patient_id' => $target->id,
                'notes' => trim(($source->notes ? $source->notes . "\n" : '') . "Merged into {$target->patient_code} on " . now()->toDateTimeString()),
            ]);

            $source->delete();

            AuditService::log(
                event: 'patient.merged',
                auditable: $target,
                oldValues: ['merged_source_id' => $source->id, 'merged_source_code' => $source->patient_code],
                newValues: ['target_patient_id' => $target->id, 'target_patient_code' => $target->patient_code],
            );
        });
    }

    /**
     * @param array<int, array{patient: Patient, score: float, reasons: list<string>}> $candidates
     */
    private function addScore(array &$candidates, Patient $patient, float $score, string $reason): void
    {
        if (! isset($candidates[$patient->id])) {
            $candidates[$patient->id] = [
                'patient' => $patient,
                'score' => 0.0,
                'reasons' => [],
            ];
        }

        $candidates[$patient->id]['score'] = min(100.0, $candidates[$patient->id]['score'] + $score);
        if (! in_array($reason, $candidates[$patient->id]['reasons'], true)) {
            $candidates[$patient->id]['reasons'][] = $reason;
        }
    }
}
