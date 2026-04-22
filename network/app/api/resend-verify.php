<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/mail.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$in = Http::input();

$email = strtolower(Http::sanitize($in['email'] ?? '', 200));
if ($email === '' || !Http::validEmail($email)) {
    Http::jsonError(400, 'Valid email is required.');
}

// Always return success — never leak whether the email is registered or
// whether it's already verified. The actual work runs in silence.
$user = Db::collection('users')->findOne(['email' => $email]);
if ($user && empty($user['is_verified']) && empty($user['is_banned'])) {
    // Per-user cooldown: refuse if a verification token was issued within
    // the last 5 minutes, to stop spammy resends.
    $fiveMinAgo = new UTCDateTime((time() - 300) * 1000);
    $recent = Db::collection('email_tokens')->findOne([
        'user_id'    => $user['_id'],
        'purpose'    => 'verify',
        'created_at' => ['$gte' => $fiveMinAgo],
    ]);

    if (!$recent) {
        // Drop any stale verify tokens for this user, then issue a fresh one.
        Db::collection('email_tokens')->deleteMany([
            'user_id' => $user['_id'],
            'purpose' => 'verify',
        ]);
        $token = bin2hex(random_bytes(32));
        Db::collection('email_tokens')->insertOne([
            'user_id'    => $user['_id'],
            'token'      => $token,
            'purpose'    => 'verify',
            'created_at' => new UTCDateTime(),
            'expires_at' => new UTCDateTime((time() + 86400) * 1000), // 24h
        ]);
        $verifyUrl = rtrim(Config::require('APP_URL'), '/') . '/app/verify.php?token=' . $token;
        Mailer::sendVerifyEmail($email, (string)($user['name'] ?? 'there'), $verifyUrl);
    }
} else {
    // Burn equivalent CPU + small jitter to mask the "no account" / "already
    // verified" branches — same trick we use in forgot.php.
    bin2hex(random_bytes(32));
    usleep(random_int(150_000, 350_000));
}

Http::jsonSuccess();
