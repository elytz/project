<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Cloudflare Turnstile captcha verification.
 * https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
 */
final class Turnstile
{
    public static function verify(string $token, string $remoteIp = ''): bool
    {
        $secret = Config::get('TURNSTILE_SECRET_KEY');
        // Dev bypass — no secret configured and we're in dev: accept anything
        // (including empty token from curl/CLI tests).
        if (!$secret) {
            return Config::get('APP_ENV') === 'development';
        }
        if ($token === '') return false;

        $payload = http_build_query([
            'secret'   => $secret,
            'response' => $token,
            'remoteip' => $remoteIp,
        ]);

        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            error_log('Turnstile curl error: ' . $err);
            return false;
        }
        $decoded = json_decode((string)$body, true);
        return is_array($decoded) && !empty($decoded['success']);
    }
}
