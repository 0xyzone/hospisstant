<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'group',
        'is_encrypted',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = self::query()->where('key', $key)->first();
        if (! $setting || $setting->value === null) {
            return $default;
        }

        $raw = $setting->is_encrypted ? Crypt::decryptString($setting->value) : $setting->value;
        $decoded = json_decode($raw, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;
    }

    public static function setValue(string $key, mixed $value, string $group = 'general', bool $encrypt = false, ?int $userId = null): self
    {
        $encoded = is_string($value) ? $value : json_encode($value);
        $stored = $encrypt ? Crypt::encryptString((string) $encoded) : $encoded;

        return self::updateOrCreate(
            ['key' => $key],
            [
                'value' => $stored,
                'group' => $group,
                'is_encrypted' => $encrypt,
                'updated_by' => $userId,
            ]
        );
    }
}
