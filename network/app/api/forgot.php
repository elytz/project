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

$user = Db::collection('users')->findOne(['email' => $email]);

// Always return success — don't reveal which emails are registered.
if ($user) {
    $token = bin2hex(random_bytes(32));
    Db::collection('email_tokens')->insertOne([
        'user_id'    => $user['_id'],
        'token'      => $token,
        'purpose'    => 'reset',
        'created_at' => new UTCDateTime(),
        'expires_at' => new UTCDateTime((time() + 3600) * 1000), // 1h
    ]);
    $url = rtrim(Config::require('APP_URL'), '/') . '/app/reset.php?token=' . $token;
    Mailer::sendPasswordResetEmail($email, $user['name'] ?? 'there', $url);
} else {
    // Burn equivalent CPU + a small randomized delay so the response time
    // doesn't leak whether the email is registered.
    bin2hex(random_bytes(32));
    usleep(random_int(150_000, 350_000));
}

Http::jsonSuccess();
