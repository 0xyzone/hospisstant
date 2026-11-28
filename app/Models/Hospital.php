<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Hospital extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ulid',
        'name',
        'short_name',
        'code',
        'type',
        'address',
        'district',
        'province',
        'phone',
        'email',
        'website',
        'ocr_profile',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'ocr_profile' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Hospital $hospital): void {
            if (empty($hospital->ulid)) {
                $hospital->ulid = (string) Str::ulid();
            }
        });
    }

    public function encounters(): HasMany
    {
        return $this->hasMany(Encounter::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function patientIdentifiers(): HasMany
    {
        return $this->hasMany(PatientIdentifier::class);
    }
}
