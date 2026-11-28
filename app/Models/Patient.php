<?php

namespace App\Models;

use App\Services\Nepal\BikramSambatService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Patient extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ulid',
        'patient_code',
        'full_name',
        'normalized_name',
        'gender',
        'date_of_birth',
        'dob_bs',
        'age_years',
        'phone',
        'address',
        'district',
        'province',
        'emergency_contact_name',
        'emergency_contact_phone',
        'blood_group',
        'notes',
        'merged_into_patient_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'age_years' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Patient $patient): void {
            if (empty($patient->ulid)) {
                $patient->ulid = (string) Str::ulid();
            }
            if (empty($patient->patient_code)) {
                $patient->patient_code = self::generatePatientCode();
            }
            if (! empty($patient->full_name)) {
                $patient->normalized_name = self::normalizeName($patient->full_name);
            }
            if (! empty($patient->phone)) {
                $patient->phone = BikramSambatService::normalizeNepalPhone($patient->phone);
            }
            if ($patient->date_of_birth && empty($patient->dob_bs)) {
                $patient->dob_bs = BikramSambatService::adToBs($patient->date_of_birth);
            }
        });

        static::updating(function (Patient $patient): void {
            if ($patient->isDirty('full_name') && ! empty($patient->full_name)) {
                $patient->normalized_name = self::normalizeName($patient->full_name);
            }
            if ($patient->isDirty('phone') && ! empty($patient->phone)) {
                $patient->phone = BikramSambatService::normalizeNepalPhone($patient->phone);
            }
            if ($patient->isDirty('date_of_birth') && $patient->date_of_birth) {
                $patient->dob_bs = BikramSambatService::adToBs($patient->date_of_birth);
            }
        });
    }

    public static function normalizeName(string $name): string
    {
        $clean = preg_replace('/\s+/', ' ', mb_strtolower(trim($name)));

        return $clean ?? mb_strtolower(trim($name));
    }

    public static function generatePatientCode(): string
    {
        $year = now()->format('Y');
        $prefix = "PAT-{$year}-";
        $latest = self::withTrashed()
            ->where('patient_code', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('patient_code');

        $nextNumber = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $m)) {
            $nextNumber = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT);
    }

    public function identifiers(): HasMany
    {
        return $this->hasMany(PatientIdentifier::class);
    }

    public function encounters(): HasMany
    {
        return $this->hasMany(Encounter::class)->orderByDesc('visit_date');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderByDesc('document_date');
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'merged_into_patient_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
