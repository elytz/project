<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use MongoDB\BSON\ObjectId;

/**
 * Authentication & JWT session helpers.
 *
 * Design:
 * - JWT stored in HttpOnly + Secure + SameSite=Lax cookie
 * - 30-day expiry (configurable via JWT_EXPIRY_DAYS)
 * - Sliding refresh: any request where the token is older than
 *   JWT_REFRESH_AFTER_HOURS re-issues a fresh token in the response
 * - token_version on the user doc enables logout-everywhere by increment
 */
final class Auth
{
    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function issueJwt(array $user): string
    {
        $now = time();
        $expiry = $now + (Config::int('JWT_EXPIRY_DAYS', 30) * 86400);
        $payload = [
            'uid' => (string)$user['_id'],
            'tv'  => (int)($user['token_version'] ?? 1),
            'iat' => $now,
            'exp' => $expiry,
        ];
        return JWT::encode($payload, Config::require('JWT_SECRET'), 'HS256');
    }

    public static function setAuthCookie(string $jwt): void
    {
        $name = Config::get('JWT_COOKIE_NAME', 'an_auth');
        $expiry = time() + (Config::int('JWT_EXPIRY_DAYS', 30) * 86400);
        setcookie($name, $jwt, [
            'expires' => $expiry,
            'path' => '/',
            'domain' => '',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function clearAuthCookie(): void
    {
        $name = Config::get('JWT_COOKIE_NAME', 'an_auth');
        setcookie($name, '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * Read the current JWT, verify it, look up the user, and if the token
     * is older than the refresh threshold, issue a new one.
     *
     * @return array|null The user document, or null if not logged in / invalid.
     */
    public static function currentUser(): ?array
    {
        $name = Config::get('JWT_COOKIE_NAME', 'an_auth');
        $jwt = $_COOKIE[$name] ?? null;
        if (!$jwt) return null;

        try {
            $decoded = (array) JWT::decode($jwt, new Key(Config::require('JWT_SECRET'), 'HS256'));
        } catch (Throwable $e) {
            return null;
        }

        $uid = $decoded['uid'] ?? null;
        $tv  = $decoded['tv'] ?? 0;
        $iat = $decoded['iat'] ?? 0;
        if (!$uid) return null;

        try {
            $user = Db::collection('users')->findOne(['_id' => new ObjectId((string)$uid)]);
        } catch (Throwable $e) {
            return null;
        }
        if (!$user) return null;
        if ((int)($user['token_version'] ?? 1) !== (int)$tv) return null;
        if (!empty($user['is_banned'])) return null;

        // Sliding refresh
        $refreshAfter = Config::int('JWT_REFRESH_AFTER_HOURS', 24) * 3600;
        if ((time() - (int)$iat) >= $refreshAfter) {
            self::setAuthCookie(self::issueJwt($user));
        }

        // Debounced last_active_at write — only update if the existing value is
        // older than 2 minutes. Saves write amplification on hot users.
        try {
            $stale = new MongoDB\BSON\UTCDateTime((time() - 120) * 1000);
            Db::collection('users')->updateOne(
                [
                    '_id' => $user['_id'],
                    '$or' => [
                        ['last_active_at' => ['$lt'    => $stale]],
                        ['last_active_at' => ['$exists' => false]],
                    ],
                ],
                ['$set' => ['last_active_at' => new MongoDB\BSON\UTCDateTime()]]
            );
        } catch (Throwable $e) { /* noop */ }

        return $user;
    }

    /** Require login; send JSON 401 or redirect to /app/login if missing. */
    public static function requireUser(bool $json = false): array
    {
        $user = self::currentUser();
        if ($user) return $user;
        if ($json) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Not authenticated']);
            exit;
        }
        $next = urlencode(self::safeNext($_SERVER['REQUEST_URI'] ?? '/app/'));
        header('Location: /app/login.php?next=' . $next);
        exit;
    }

    /** Require admin role. Call AFTER requireUser. */
    public static function requireAdmin(bool $json = false): array
    {
        $user = self::requireUser($json);
        if (empty($user['is_admin'])) {
            if ($json) {
                http_response_code(403);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Admin only']);
                exit;
            }
            http_response_code(403);
            echo 'Admin only.';
            exit;
        }
        return $user;
    }

    public static function logoutEverywhere(ObjectId $userId): void
    {
        Db::collection('users')->updateOne(
            ['_id' => $userId],
            ['$inc' => ['token_version' => 1]]
        );
    }

    /** CSRF token per-session (uses JWT as the basis). */
    public static function csrfToken(): string
    {
        $name = Config::get('JWT_COOKIE_NAME', 'an_auth');
        $jwt = $_COOKIE[$name] ?? '';
        return hash_hmac('sha256', 'csrf:' . $jwt, Config::require('JWT_SECRET'));
    }

    public static function verifyCsrf(?string $provided): bool
    {
        if (!$provided) return false;
        return hash_equals(self::csrfToken(), $provided);
    }

    private static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['SERVER_PORT'] ?? null) == 443
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    /**
     * Validate a `next=` redirect param. Only allow same-origin paths
     * starting with `/`, never protocol-relative `//host` or `/\host`.
     */
    public static function safeNext(?string $next, string $fallback = '/app/feed.php'): string
    {
        if (!$next) return $fallback;
        if (!str_starts_with($next, '/')) return $fallback;
        if (str_starts_with($next, '//')) return $fallback;
        if (str_starts_with($next, '/\\')) return $fallback;
        if (preg_match('#[\r\n]#', $next))  return $fallback;
        return $next;
    }
}
