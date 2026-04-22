<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/turnstile.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$in = Http::input();

$email       = strtolower(Http::sanitize($in['email'] ?? '', 200));
$password    = (string)($in['password'] ?? '');
$captchaTok  = (string)($in['turnstile_token'] ?? '');

if ($email === '' || $password === '') {
    Http::jsonError(400, 'Email and password are required.');
}

// Captcha (skip only in dev; same rule as signup)
if (!Turnstile::verify($captchaTok, Http::clientIp())) {
    Http::jsonError(400, 'Captcha verification failed. Please refresh and try again.');
}

// Rate-limit login attempts per IP: 5 per 15 min
$ip = Http::clientIp();
$attempts = Db::collection('login_attempts');
$since = new UTCDateTime((time() - 900) * 1000);
$attemptCount = $attempts->countDocuments(['ip' => $ip, 'created_at' => ['$gte' => $since]]);
if ($attemptCount >= 5) {
    Http::jsonError(429, 'Too many login attempts. Please wait 15 minutes.');
}
$attempts->insertOne(['ip' => $ip, 'email' => $email, 'created_at' => new UTCDateTime()]);

$user = Db::collection('users')->findOne(['email' => $email]);
if (!$user || !Auth::verifyPassword($password, (string)$user['password_hash'])) {
    Http::jsonError(401, 'Invalid email or password.');
}
if (!empty($user['is_banned'])) {
    Http::jsonError(403, 'Your account has been suspended. Contact support.');
}
if (empty($user['is_verified'])) {
    Http::jsonError(
        403,
        'Please verify your email. Check your inbox for the verification link.',
        ['needs_verification' => true]
    );
}

Auth::setAuthCookie(Auth::issueJwt($user));

Http::jsonSuccess([
    'user' => [
        'id'    => (string)$user['_id'],
        'name'  => $user['name'],
        'email' => $user['email'],
    ],
]);
