<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

use MongoDB\BSON\UTCDateTime;

/**
 * Runtime site settings — admin-editable key/value store backed by the
 * `settings` Mongo collection. Pattern mirrors elytz/jobs: admins change
 * values from the UI without touching `.env`.
 *
 * Lookup order:
 *   1. `settings` collection (admin-editable)
 *   2. `.env` value via Config::get() (ops-level default)
 *   3. caller-supplied default
 *
 * Stored shape: { _id: ObjectId, key: string (unique), value: mixed,
 *                 updated_at: UTCDateTime, updated_by: ObjectId|null }
 */
final class Settings
{
    /** Per-request cache so one page load only hits the collection once. */
    private static ?array $cache = null;

    /** Which `.env` key (if any) backs a given settings key. */
    private const ENV_FALLBACK = [
        'upi_id'       => 'UPI_ID',
        'upi_qr'       => 'UPI_QR',
        'gumroad_url'  => 'GUMROAD_URL',
        'tawk_id'      => 'TAWK_ID',
        'support_email'=> 'SUPPORT_EMAIL',
    ];

    public static function get(string $key, $default = null)
    {
        self::loadCache();
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }
        $envKey = self::ENV_FALLBACK[$key] ?? null;
        if ($envKey) {
            $v = Config::get($envKey);
            if ($v !== null && $v !== '') return $v;
        }
        return $default;
    }

    /** Read all settings at once (for the admin edit form). */
    public static function all(): array
    {
        self::loadCache();
        return self::$cache;
    }

    public static function set(string $key, $value, $actorId = null): void
    {
        Db::collection('settings')->updateOne(
            ['key' => $key],
            [
                '$set' => [
                    'key'        => $key,
                    'value'      => $value,
                    'updated_at' => new UTCDateTime(),
                    'updated_by' => $actorId,
                ],
            ],
            ['upsert' => true]
        );
        if (self::$cache !== null) self::$cache[$key] = $value;
    }

    public static function delete(string $key): void
    {
        Db::collection('settings')->deleteOne(['key' => $key]);
        if (self::$cache !== null) unset(self::$cache[$key]);
    }

    /** For tests / workers that want fresh reads. */
    public static function bust(): void
    {
        self::$cache = null;
    }

    private static function loadCache(): void
    {
        if (self::$cache !== null) return;
        self::$cache = [];
        try {
            foreach (Db::collection('settings')->find() as $doc) {
                self::$cache[(string)$doc['key']] = $doc['value'] ?? null;
            }
        } catch (Throwable $e) {
            error_log('[Settings] load failed: ' . $e->getMessage());
        }
    }
}
