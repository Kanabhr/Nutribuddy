<?php

namespace App\Models;

use App\Support\StorefrontCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'group'];

    protected static ?bool $settingsTableExists = null;

    protected static array $cachedValues = [];

    protected static function booted(): void
    {
        static::saved(fn () => StorefrontCache::forgetSettings());
        static::deleted(fn () => StorefrontCache::forgetSettings());
    }

    public static function get(string $key, $default = null)
    {
        if (array_key_exists($key, static::$cachedValues)) {
            return static::normalizeScalarValue(static::$cachedValues[$key], $default);
        }

        $all = static::allSettings();
        if (! array_key_exists($key, $all)) {
            return $default;
        }

        return static::normalizeScalarValue($all[$key], $default);
    }

    /**
     * Retrieve a JSON-encoded setting array safely from the cached settings map.
     *
     * @param  array<mixed>  $default
     * @return array<mixed>
     */
    public static function getJson(string $key, array $default = []): array
    {
        $all = static::allSettings();
        if (! array_key_exists($key, $all)) {
            return $default;
        }

        $raw = $all[$key];
        if (is_array($raw)) {
            return $raw;
        }

        if (! is_string($raw) || trim($raw) === '') {
            return $default;
        }

        $decoded = json_decode($raw, true);

        return (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : $default;
    }

    public static function set(string $key, $value, string $group = 'general')
    {
        if (! static::settingsTableExists()) {
            return null;
        }

        $setting = static::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group]);
        StorefrontCache::forgetSettings();

        return $setting;
    }

    /**
     * Loads all settings once per request/cache TTL instead of querying each key individually.
     *
     * @return array<string, mixed>
     */
    protected static function allSettings(): array
    {
        $container = app();
        if ($container->bound(StorefrontCache::SETTING_INSTANCE)) {
            $bound = $container->make(StorefrontCache::SETTING_INSTANCE);
            if (is_array($bound)) {
                return $bound;
            }
        }

        try {
            $map = Cache::remember(StorefrontCache::SETTING_ALL, now()->addMinutes(15), function (): array {
                return static::query()->pluck('value', 'key')->all();
            });
        } catch (\Throwable) {
            return [];
        }

        $container->instance(StorefrontCache::SETTING_INSTANCE, $map);

        return $map;
    }

    private static function normalizeScalarValue(mixed $value, mixed $default): mixed
    {
        if ($value === null || is_array($value)) {
            return $default;
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $default;
            }
        }

        return $value;
    }

    protected static function settingsTableExists(): bool
    {
        if (static::$settingsTableExists !== null) {
            return static::$settingsTableExists;
        }

        try {
            static::$settingsTableExists = Schema::hasTable((new static())->getTable());
        } catch (\Throwable) {
            static::$settingsTableExists = false;
        }

        return static::$settingsTableExists;
    }
}
