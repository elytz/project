<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

Http::requirePost();
$user = Auth::requireUser(true);
$in = Http::input();

$current = (string)($in['current'] ?? '');
$next    = (string)($in['next']    ?? '');

if ($current === '' || $next === '') Http::jsonError(400, 'Both current and new password are required.');
if (strlen($next) < 8)                Http::jsonError(400, 'New password must be at least 8 characters.');

if (!Auth::verifyPassword($current, (string)$user['password_hash'])) {
    Http::jsonError(401, 'Current password is incorrect.');
}

$newUser = Db::collection('users')->findOneAndUpdate(
    ['_id' => $user['_id']],
    [
        '$set' => ['password_hash' => Auth::hashPassword($next)],
        '$inc' => ['token_version' => 1], // signs out other devices
    ],
    ['returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
);

// Re-issue cookie with fresh token_version for *this* session
Auth::setAuthCookie(Auth::issueJwt($newUser));
Http::jsonSuccess();
