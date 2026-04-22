<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$user = Auth::requireUser(true);
$in   = Http::input();

$type    = (string)($in['type'] ?? 'bug');
$subject = Http::sanitize($in['subject'] ?? '', 160);
$message = Http::sanitize($in['message'] ?? '', 4000);

if (!in_array($type, ['bug', 'feature', 'other'], true)) {
    Http::jsonError(400, 'Pick a valid type.');
}
if ($subject === '' || mb_strlen($subject) < 3) {
    Http::jsonError(400, 'Please give your feedback a short subject.');
}
if ($message === '' || mb_strlen($message) < 10) {
    Http::jsonError(400, 'Please share a bit more detail (at least 10 characters).');
}

// Rate-limit — 5 reports per user per hour to keep abuse in check
$since = new UTCDateTime((time() - 3600) * 1000);
$recent = Db::collection('feedback')->countDocuments([
    'user_id'    => $user['_id'],
    'created_at' => ['$gte' => $since],
]);
if ($recent >= 5) Http::jsonError(429, "Thanks — we've already got several from you in the last hour. Try again later.");

Db::collection('feedback')->insertOne([
    'user_id'    => $user['_id'],
    'user_name'  => (string)($user['name']  ?? ''),
    'user_email' => (string)($user['email'] ?? ''),
    'type'       => $type,
    'subject'    => $subject,
    'message'    => $message,
    'status'     => 'open',
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    'created_at' => new UTCDateTime(),
]);

Http::jsonSuccess(['message' => "Thanks — we read every piece of feedback."]);
