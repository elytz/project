<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$user = Auth::requireUser(true);

$in = Http::input();
$tag  = strtoupper(Http::sanitize($in['tag']  ?? '', 12));
$text = Http::sanitize($in['text'] ?? '', 2000);

$allowedTags = ['[NEED]', '[OFFER]', '[INTRO]', '[WIN]', '[ASK]'];
if (!in_array($tag, $allowedTags, true)) {
    Http::jsonError(400, 'Pick a valid tag.');
}
if ($text === '' || mb_strlen($text) < 5) {
    Http::jsonError(400, 'Message is too short.');
}

// Simple per-user rate limit: max 10 messages in 60s, 60 messages in 1h.
$now = time();
$messages = Db::collection('messages');
$recent60s = $messages->countDocuments([
    'user_id'    => $user['_id'],
    'channel'    => 'group',
    'created_at' => ['$gte' => new UTCDateTime(($now - 60) * 1000)],
]);
if ($recent60s >= 10) Http::jsonError(429, 'Slow down — too many posts in the last minute.');
$recent60m = $messages->countDocuments([
    'user_id'    => $user['_id'],
    'channel'    => 'group',
    'created_at' => ['$gte' => new UTCDateTime(($now - 3600) * 1000)],
]);
if ($recent60m >= 60) Http::jsonError(429, 'Hourly message limit reached.');

$nowTs = new UTCDateTime();
$doc = [
    'user_id'   => $user['_id'],
    'user_name' => (string)($user['name'] ?? ''),
    'user_role' => (string)($user['role'] ?? ''),
    'channel'   => 'group',
    'parent_id' => null,
    'tag'       => $tag,
    'text'      => $text,
    'status'    => 'pending',
    'reactions' => new stdClass(), // empty object; will become { emoji: [uids] }
    'reply_count' => 0,
    'created_at'=> $nowTs,
    'updated_at'=> $nowTs,
];

$insert = $messages->insertOne($doc);
$messageId = $insert->getInsertedId();

// Enqueue for moderation
Db::collection('pending_reviews')->insertOne([
    'message_id' => $messageId,
    'text'       => $tag . ' ' . $text,
    'user_id'    => $user['_id'],
    'tag'        => $tag,
    'created_at' => $nowTs,
    'attempts'   => 0,
]);

Http::jsonSuccess([
    'message' => [
        'id'        => (string)$messageId,
        'user_id'   => (string)$user['_id'],
        'user_name' => $doc['user_name'],
        'user_role' => $doc['user_role'],
        'tag'       => $tag,
        'text'      => $text,
        'status'    => 'pending',
        'created_at'=> $nowTs->toDateTime()->format(DATE_ATOM),
    ],
]);
