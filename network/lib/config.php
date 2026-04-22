<?php

declare(strict_types=1);

/**
 * Loads configuration from environment variables, falling back to a .env file
 * in the project root when present. Keep this tiny — no framework dependencies.
 */

final class Config
{
    private static array $cache = [];
    private static bool $envLoaded = false;

    public static function get(string $key, ?string $default = null): ?string
    {
        self::ensureEnvLoaded();
        if (!array_key_exists($key, self::$cache)) {
            $value = getenv($key);
            self::$cache[$key] = $value === false ? null : $value;
        }
        return self::$cache[$key] ?? $default;
    }

    public static function require(string $key): string
    {
        $v = self::get($key);
        if ($v === null || $v === '') {
            throw new RuntimeException("Missing required config: {$key}");
        }
        return $v;
    }

    public static function int(string $key, int $default): int
    {
        $v = self::get($key);
        return $v === null ? $default : (int)$v;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = strtolower((string)self::get($key, ''));
        if ($v === '') return $default;
        return in_array($v, ['1', 'true', 'yes', 'on'], true);
    }

    private static function ensureEnvLoaded(): void
    {
        if (self::$envLoaded) return;
        self::$envLoaded = true;

        $envPath = dirname(__DIR__) . '/.env';
        if (!is_readable($envPath)) return;

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            $eq = strpos($line, '=');
            if ($eq === false) continue;
            $name = trim(substr($line, 0, $eq));
            $value = trim(substr($line, $eq + 1));
            // strip surrounding quotes if present
            if (strlen($value) >= 2
                && (($value[0] === '"' && $value[-1] === '"')
                    || ($value[0] === "'" && $value[-1] === "'"))) {
                $value = substr($value, 1, -1);
            }
            if (getenv($name) === false) {
                putenv("{$name}={$value}");
            }
        }
    }
}
