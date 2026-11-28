<?php

namespace App\Models;

use App\Services\Nepal\BikramSambatService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Encounter extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ulid',
        'encounter_code',
        'patient_id',
        'hospital_id',
        'hospital_registration_no',
        'admission_no',
        'visit_date',
        'visit_date_bs',
        'discharge_date',
        'discharge_date_bs',
        'department',
        'doctor_name',
        'visit_type',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date',
            'discharge_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Encounter $encounter): void {
            if (empty($encounter->ulid)) {
                $encounter->ulid = (string) Str::ulid();
            }
            if (empty($encounter->encounter_code)) {
                $encounter->encounter_code = self::generateEncounterCode();
            }
            if ($encounter->visit_date && empty($encounter->visit_date_bs)) {
                $encounter->visit_date_bs = BikramSambatService::adToBs($encounter->visit_date);
            }
            if ($encounter->discharge_date && empty($encounter->discharge_date_bs)) {
                $encounter->discharge_date_bs = BikramSambatService::adToBs($encounter->discharge_date);
            }
        });
    }

    public static function generateEncounterCode(): string
    {
        $year = now()->format('Y');
        $prefix = "ENC-{$year}-";
        $latest = self::withTrashed()
            ->where('encounter_code', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('encounter_code');

        $nextNumber = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $m)) {
            $nextNumber = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->orderBy('document_date')->orderBy('created_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
