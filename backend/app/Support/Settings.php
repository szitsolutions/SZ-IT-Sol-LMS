<?php

namespace App\Support;

use App\Models\SystemSetting;

class Settings
{
    public const DEFAULTS = [
        'organization_name' => 'SZ IT Solutions',
        'contact_email' => '',
        'contact_phone' => '',
        'address' => '',
        'leave_counts_as_present' => true,
        'certificate_min_attendance' => 0,
    ];

    public static function all(): array
    {
        $stored = SystemSetting::query()->whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all();
        $result = [];
        foreach (self::DEFAULTS as $key => $default) {
            $value = $stored[$key] ?? null;
            // Values are stored as JSON arrays by the model cast: ['v' => mixed].
            $result[$key] = is_array($value) && array_key_exists('v', $value) ? $value['v'] : $default;
        }

        return $result;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    public static function put(string $key, mixed $value): void
    {
        SystemSetting::updateOrCreate(['key' => $key], ['value' => ['v' => $value]]);
    }
}
