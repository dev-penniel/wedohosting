<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['group', 'key', 'value', 'type'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $settings = Cache::rememberForever('wedo.settings', function () {
            return static::query()->pluck('value', 'key')->all();
        });

        if (! array_key_exists($key, $settings) || $settings[$key] === null) {
            return $default;
        }

        return $settings[$key];
    }

    public static function set(string $key, mixed $value, string $group = 'general', string $type = 'string'): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['group' => $group, 'value' => is_array($value) ? json_encode($value) : (string) $value, 'type' => $type],
        );

        Cache::forget('wedo.settings');
    }

    public static function allCached(): array
    {
        return Cache::rememberForever('wedo.settings', fn () => static::query()->pluck('value', 'key')->all());
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('wedo.settings'));
        static::deleted(fn () => Cache::forget('wedo.settings'));
    }
}
