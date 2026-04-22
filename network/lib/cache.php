<?php

declare(strict_types=1);

/**
 * Lightweight user-cache with runtime backend selection.
 *
 *   1. APCu          — where available (XAMPP, some Hostinger plans)
 *   2. Filesystem    — fallback when APCu is missing
 *   3. No-op         — last resort; app still works, just uncached
 *
 * Used to offload repeated MongoDB Atlas reads (feed slice, per-user blocks).
 */
final class Cache
{
    private static ?string $backend = null;
    private static ?string $dir     = null;

    public static function backend(): string
    {
        if (self::$backend !== null) return self::$backend;

        if (function_exists('apcu_enabled') && apcu_enabled()) {
            self::$backend = 'apcu';
            return self::$backend;
        }

        $dir = __DIR__ . '/../storage/cache';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        if (is_dir($dir) && is_writable($dir)) {
            self::$dir     = $dir;
            self::$backend = 'filesystem';
            return self::$backend;
        }

        self::$backend = 'noop';
        return self::$backend;
    }

    /** @return mixed */
    public static function get(string $key, $default = null)
    {
        switch (self::backend()) {
            case 'apcu':
                $ok = false;
                $v  = apcu_fetch($key, $ok);
                return $ok ? $v : $default;

            case 'filesystem':
                $path = self::path($key);
                if (!is_file($path)) return $default;
                $raw = @file_get_contents($path);
                if ($raw === false || $raw === '') return $default;
                $nl = strpos($raw, "\n");
                if ($nl === false) return $default;
                $expires = (int)substr($raw, 0, $nl);
                if ($expires !== 0 && $expires < time()) {
                    @unlink($path);
                    return $default;
                }
                $payload = substr($raw, $nl + 1);
                // Only allow the classes we actually store (BSON primitives). Any
                // other class in the payload means a tampered file; reject.
                $allowed = [
                    'stdClass',
                    'MongoDB\\BSON\\ObjectId',
                    'MongoDB\\BSON\\UTCDateTime',
                    'MongoDB\\BSON\\Binary',
                    'MongoDB\\Model\\BSONDocument',
                    'MongoDB\\Model\\BSONArray',
                ];
                $val = @unserialize($payload, ['allowed_classes' => $allowed]);
                return $val === false && $payload !== serialize(false) ? $default : $val;

            default:
                return $default;
        }
    }

    /** @param mixed $value */
    public static function set(string $key, $value, int $ttlSeconds): void
    {
        switch (self::backend()) {
            case 'apcu':
                apcu_store($key, $value, max(0, $ttlSeconds));
                return;

            case 'filesystem':
                $path    = self::path($key);
                $expires = $ttlSeconds > 0 ? time() + $ttlSeconds : 0;
                $body    = $expires . "\n" . serialize($value);
                $tmp     = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
                if (@file_put_contents($tmp, $body, LOCK_EX) === false) return;
                if (!@rename($tmp, $path)) @unlink($tmp);
                return;

            default:
                return;
        }
    }

    public static function delete(string $key): void
    {
        switch (self::backend()) {
            case 'apcu':
                apcu_delete($key);
                return;

            case 'filesystem':
                $path = self::path($key);
                if (is_file($path)) @unlink($path);
                return;
        }
    }

    /**
     * Fetch-or-compute with caching. Producer runs only on miss.
     * @param callable():mixed $producer
     * @return mixed
     */
    public static function remember(string $key, int $ttlSeconds, callable $producer)
    {
        $sentinel = "\0cache_miss";
        $hit = self::get($key, $sentinel);
        if ($hit !== $sentinel) return $hit;
        $value = $producer();
        self::set($key, $value, $ttlSeconds);
        return $value;
    }

    private static function path(string $key): string
    {
        return self::$dir . DIRECTORY_SEPARATOR . sha1($key) . '.cache';
    }
}
