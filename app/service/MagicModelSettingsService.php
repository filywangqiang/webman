<?php

namespace app\service;

use app\model\Settings;
use app\tenant\TenantMongo;
use InvalidArgumentException;
use MongoDB\Laravel\Eloquent\Builder as MongoEloquentBuilder;
use Throwable;
use support\Redis;

/**
 * Reads and writes magic-model settings from system or tenant Mongo collections.
 *
 * Public entry points:
 * - getMagicModelSettings()
 * - setMagicModelSettings()
 *
 * Routing rules:
 * - clubId > 0 uses tenant collection `mg_settings`
 * - clubId <= 0 uses system collection `settings`
 *
 * Current reads and writes go through the Laravel MongoDB Eloquent builder.
 */
class MagicModelSettingsService
{
    protected const CACHE_TTL = 604800;

    /**
     * Backward-compatible read entry point.
     */
    public static function getMagicModelSettings(
        string $modelName,
        int $clubId = 0,
        string|int|null $field = null,
        mixed $default = null
    ): mixed {
        return static::get($modelName, $clubId, $field, $default);
    }

    /**
     * Backward-compatible write entry point.
     */
    public static function setMagicModelSettings(string $modelName, array $data, int $clubId = 0): void
    {
        static::set($modelName, $data, $clubId);
    }

    /**
     * Reads settings with Redis cache fallback to MongoDB.
     *
     * Lookup order:
     * 1. Read from Redis
     * 2. On cache miss, read from MongoDB
     * 3. Backfill Redis after a successful MongoDB read
     */
    public static function get(
        string $modelName,
        int $clubId = 0,
        string|int|null $field = null,
        mixed $default = null
    ): mixed {
        $modelName = static::normalizeModelName($modelName);
        $cacheKey = static::cacheKey($modelName, $clubId);

        $settings = static::getCachedSettings($cacheKey);
        if ($settings === null) {
            $result = static::settingsQuery($clubId)
                ->where('name', $modelName)
                ->first(['name', 'settings']);

            if ($result !== null) {
                $settings = static::normalizeSettings($result->getAttribute('settings'));
                static::cacheSettings($cacheKey, $settings);
            }
        }

        if ($field !== null && $field !== '') {
            if (! is_array($settings) || $settings === []) {
                return $default;
            }

            return static::extractFieldValue($settings, $field, $default);
        }

        return is_array($settings) ? $settings : [];
    }

    /**
     * Merges new settings into the existing document and clears the cache.
     *
     * Return value:
     * - merged settings when the document already exists
     * - inserted settings when the document is created
     *
     * @return array
     */
    public static function set(string $modelName, array $data, int $clubId = 0): array
    {
        $modelName = static::normalizeModelName($modelName);
        $cacheKey = static::cacheKey($modelName, $clubId);

        $result = static::settingsQuery($clubId)
            ->where('name', $modelName)
            ->first(['id', 'name', 'settings']);

        if ($result !== null) {
            $oldSettings = static::normalizeSettings($result->getAttribute('settings'));
            $newSettings = array_merge($oldSettings, $data);

            // Update by the real primary key to avoid a second name-based match.
            static::settingsQuery($clubId)
                ->whereKey($result->getKey())
                ->update(['settings' => $newSettings]);
        } else {
            $newSettings = $data;

            static::settingsQuery($clubId)->create([
                'name' => $modelName,
                'settings' => $newSettings,
            ]);
        }

        static::forgetCachedSettings($cacheKey);

        return $newSettings;
    }

    /**
     * Selects the tenant or system settings model for the given club id.
     */
    protected static function settingsQuery(int $clubId): MongoEloquentBuilder
    {
        if ($clubId > 0) {
            return TenantMongo::magicModel('settings', $clubId)->query();
        }

        return Settings::query();
    }

    /**
     * Validates and normalizes the incoming model name.
     */
    protected static function normalizeModelName(string $modelName): string
    {
        $modelName = trim($modelName);
        if ($modelName === '') {
            throw new InvalidArgumentException('modelName cannot be empty.');
        }

        return $modelName;
    }

    /**
     * Ensures the stored settings payload is always returned as an array.
     */
    protected static function normalizeSettings(mixed $settings): array
    {
        return is_array($settings) ? $settings : [];
    }

    /**
     * Builds the Redis cache key for a model/club pair.
     */
    protected static function cacheKey(string $modelName, int $clubId): string
    {
        return sprintf('setting-%d-%s', $clubId, $modelName);
    }

    /**
     * Reads cached settings from Redis.
     *
     * Returns null when:
     * - Redis is unavailable
     * - the cache key is missing
     * - the cached payload is invalid JSON
     */
    protected static function getCachedSettings(string $cacheKey): ?array
    {
        try {
            $cached = Redis::get($cacheKey);
        } catch (Throwable) {
            return null;
        }

        if (! is_string($cached) || $cached === '') {
            return null;
        }

        $settings = json_decode($cached, true);
        if (! is_array($settings) || json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return $settings;
    }

    /**
     * Stores normalized settings in Redis.
     */
    protected static function cacheSettings(string $cacheKey, array $settings): void
    {
        try {
            $payload = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($payload)) {
                Redis::setex($cacheKey, static::CACHE_TTL, $payload);
            }
        } catch (Throwable) {
        }
    }

    /**
     * Removes the Redis cache entry for the settings payload.
     */
    protected static function forgetCachedSettings(string $cacheKey): void
    {
        try {
            Redis::del($cacheKey);
        } catch (Throwable) {
        }
    }

    /**
     * Reads a nested field from the settings array using dot notation.
     *
     * Supported examples:
     * - title
     * - seo.title
     * - list.0.name
     */
    protected static function extractFieldValue(array $settings, string|int $field, mixed $default = null): mixed
    {
        $segments = is_int($field) ? [$field] : explode('.', $field);
        $value = $settings;

        foreach ($segments as $segment) {
            if (! is_array($value)) {
                return $default;
            }

            $key = is_string($segment) && ctype_digit($segment) ? (int) $segment : $segment;
            if (! array_key_exists($key, $value)) {
                return $default;
            }

            $value = $value[$key];
        }

        return $value;
    }
}