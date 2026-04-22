<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$in = Http::input();

$token    = (string)($in['token'] ?? '');
$password = (string)($in['password'] ?? '');

if ($token === '' || strlen($password) < 8) {
    Http::jsonError(400, 'Invalid request. Password must be at least 8 characters.');
}

$tokenDoc = Db::collection('email_tokens')->findOne(['token' => $token, 'purpose' => 'reset']);
if (!$tokenDoc) Http::jsonError(400, 'Invalid or expired token.');

$exp = $tokenDoc['expires_at'] ?? null;
$expMs = $exp instanceof UTCDateTime ? $exp->toDateTime()->getTimestamp() : 0;
if ($expMs <= time()) Http::jsonError(400, 'Token has expired.');

$users = Db::collection('users');
$result = $users->findOneAndUpdate(
    ['_id' => $tokenDoc['user_id']],
    [
        '$set' => ['password_hash' => Auth::hashPassword($password)],
        '$inc' => ['token_version' => 1], // invalidate all existing sessions
    ],
    ['returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
);

if (!$result) Http::jsonError(500, 'Could not reset password.');

Db::collection('email_tokens')->deleteOne(['_id' => $tokenDoc['_id']]);

// Issue fresh session for the user
Auth::setAuthCookie(Auth::issueJwt($result));

Http::jsonSuccess();
