<?php

declare(strict_types=1);

/**
 * Small HTTP helpers used by API endpoints.
 */
final class Http
{
    public static function requirePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            self::jsonError(405, 'Method not allowed');
        }
        self::assertSameOrigin();
    }

    /**
     * Defense-in-depth on top of SameSite=Lax cookies: refuse mutating
     * requests whose Origin or Referer header points to a different host.
     *
     * Browsers always send Origin on cross-origin POST and on same-origin
     * fetch/XHR. If Origin is absent (rare, some same-origin form POSTs),
     * we fall back to checking Referer. If both are absent, allow — most
     * server-to-server tools don't send these and this would otherwise
     * break local cron/curl health checks.
     */
    public static function assertSameOrigin(): void
    {
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') return;
        // Normalise host: strip a trailing default port so "example.com:80"
        // matches "example.com".
        $host = preg_replace('/:80$|:443$/', '', $host);

        $origin  = (string)($_SERVER['HTTP_ORIGIN']  ?? '');
        $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');

        $check = function (string $url) use ($host): bool {
            if ($url === '') return true;
            $parts = parse_url($url);
            if (!is_array($parts) || empty($parts['host'])) return false;
            $cmp = strtolower($parts['host']);
            if (!empty($parts['port']) && (int)$parts['port'] !== 80 && (int)$parts['port'] !== 443) {
                $cmp .= ':' . (int)$parts['port'];
            }
            return $cmp === $host;
        };

        if ($origin !== '') {
            if (!$check($origin)) self::jsonError(403, 'Cross-origin request rejected.');
            return;
        }
        if ($referer !== '') {
            if (!$check($referer)) self::jsonError(403, 'Cross-origin request rejected.');
        }
    }

    /** Parse JSON body or form POST into an array. */
    public static function input(): array
    {
        $ct = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($ct, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true);
            return is_array($data) ? $data : [];
        }
        return $_POST;
    }

    public static function jsonSuccess(array $data = []): void
    {
        header('Content-Type: application/json');
        echo json_encode(array_merge(['success' => true], $data));
        exit;
    }

    public static function jsonError(int $status, string $message, array $extra = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode(array_merge(['success' => false, 'error' => $message], $extra));
        exit;
    }

    public static function clientIp(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $k) {
            $v = $_SERVER[$k] ?? '';
            if ($v === '') continue;
            return trim(explode(',', $v)[0]);
        }
        return '';
    }

    /**
     * Trim, normalize control characters, and cap length. We intentionally
     * do NOT call strip_tags here — it eats legitimate `>` characters in
     * user prose ("a > b") because PHP treats them as unclosed tags.
     * Output escaping (htmlspecialchars on render, or Alpine `x-text`) is
     * the right defense against XSS.
     */
    public static function sanitize(?string $s, int $max = 500): string
    {
        $s = (string)($s ?? '');
        // Strip control chars except tab/newline/carriage-return
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
        $s = trim($s);
        return mb_substr($s, 0, $max);
    }

    public static function validEmail(string $email): bool
    {
        return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
    }

    public static function validUrl(string $url): bool
    {
        return (bool) filter_var($url, FILTER_VALIDATE_URL);
    }

    public static function escape(?string $s): string
    {
        return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
