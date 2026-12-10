<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class Settings
{
    public static function all(): array
    {
        return Cache::rememberForever('mywallet.settings', function () {
            $stored = Setting::query()->pluck('value', 'key')->all();

            return array_merge(config('mywallet.settings_defaults'), $stored);
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(array $values, ?int $adminId = null): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $adminId]);
        }
        Cache::forget('mywallet.settings');
    }
}
