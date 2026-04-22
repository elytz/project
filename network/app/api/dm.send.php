<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/pusher.php';
require_once __DIR__ . '/../../lib/push.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$me = Auth::requireUser(true);
$in = Http::input();

$toUserId = (string)($in['to']   ?? '');
$text     = Http::sanitize($in['text'] ?? '', 2000);

if ($toUserId === '' || $text === '') Http::jsonError(400, 'Recipient and message are required.');
try { $toOid = new ObjectId($toUserId); } catch (Throwable $e) { Http::jsonError(400, 'Invalid recipient.'); }
if ((string)$me['_id'] === $toUserId) Http::jsonError(400, 'Cannot DM yourself.');

// Verify the recipient exists, is verified, and not banned
$to = Db::collection('users')->findOne(['_id' => $toOid]);
if (!$to || !empty($to['is_banned']) || empty($to['is_verified'])) {
    Http::jsonError(404, 'Recipient not available.');
}

// Block check — either direction blocks DM delivery
$blocks = Db::collection('user_blocks');
$blockedEither = $blocks->findOne([
    '$or' => [
        ['blocker_id' => $me['_id'],  'blocked_id' => $toOid],
        ['blocker_id' => $toOid,      'blocked_id' => $me['_id']],
    ],
]);
if ($blockedEither) Http::jsonError(403, 'You cannot message this user.');

// Rate limit: max 20 DMs/min per sender
$recent = Db::collection('dm_messages')->countDocuments([
    'sender_id'  => $me['_id'],
    'created_at' => ['$gte' => new UTCDateTime((time() - 60) * 1000)],
]);
if ($recent >= 20) Http::jsonError(429, 'Slow down — too many DMs sent recently.');

// Find or create the conversation — participants sorted for a deterministic key
$participants = [$me['_id'], $toOid];
usort($participants, fn($a, $b) => strcmp((string)$a, (string)$b));

$dms = Db::collection('dms');
$now = new UTCDateTime();

// Atomic upsert + counter update so concurrent sends don't clobber each other.
// $inc on a dotted path either increments the existing counter or creates it.
$result = $dms->findOneAndUpdate(
    ['participants' => $participants],
    [
        '$set' => [
            'last_message_at'                  => $now,
            'last_message'                     => mb_substr($text, 0, 120),
            'unread.' . (string)$me['_id']     => 0,
        ],
        '$inc' => [
            'unread.' . (string)$toOid         => 1,
        ],
        '$setOnInsert' => [
            'participants' => $participants,
            'created_at'   => $now,
        ],
    ],
    [
        'upsert'          => true,
        'returnDocument'  => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER,
        'projection'      => ['_id' => 1],
    ]
);
$convoId = $result['_id'];

$msgInsert = Db::collection('dm_messages')->insertOne([
    'conversation_id' => $convoId,
    'sender_id'       => $me['_id'],
    'recipient_id'    => $toOid,
    'text'            => $text,
    'read_by'         => [$me['_id']],
    'created_at'      => $now,
]);

$payload = [
    'id'              => (string)$msgInsert->getInsertedId(),
    'conversation_id' => (string)$convoId,
    'sender_id'       => (string)$me['_id'],
    'sender_name'     => (string)($me['name'] ?? ''),
    'text'            => $text,
    'created_at'      => $now->toDateTime()->format(DATE_ATOM),
];

// Broadcast to both participants on the DM channel + notify recipient for badge updates
Realtime::trigger('private-dm-' . (string)$convoId, 'dm:new', $payload);
Realtime::trigger('private-user-' . (string)$toOid, 'dm:unread', [
    'conversation_id' => (string)$convoId,
    'from_user_id'    => (string)$me['_id'],
    'from_user_name'  => (string)($me['name'] ?? ''),
    'preview'         => mb_substr($text, 0, 120),
]);

// Web push (best-effort; never blocks the response if it fails)
try {
    $wantsPush = ($to['notify']['push_enabled'] ?? true) && ($to['notify']['dm'] ?? true);
    if ($wantsPush) {
        Push::sendToUser($toOid, [
            'title' => ($me['name'] ?? 'New message') . ' on Aana Network',
            'body'  => mb_substr($text, 0, 140),
            'url'   => '/app/dm.chat.php?with=' . (string)$me['_id'],
            'tag'   => 'dm-' . (string)$convoId,
            'renotify' => true,
        ]);
    }
} catch (Throwable $e) {
    error_log('[dm.send] push failed: ' . $e->getMessage());
}

Http::jsonSuccess(['message' => $payload]);
