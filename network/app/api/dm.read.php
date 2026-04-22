<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/pusher.php';

use MongoDB\BSON\ObjectId;

Http::requirePost();
$me = Auth::requireUser(true);
$in = Http::input();

$convoIdStr = (string)($in['conversation_id'] ?? '');
if ($convoIdStr === '') Http::jsonError(400, 'conversation_id is required.');

try { $convoId = new ObjectId($convoIdStr); }
catch (Throwable $e) { Http::jsonError(400, 'Invalid conversation id.'); }

$convo = Db::collection('dms')->findOne(['_id' => $convoId]);
if (!$convo) Http::jsonError(404, 'Not found.');

// Participant check
$isParticipant = false;
foreach ($convo['participants'] as $p) {
    if ((string)$p === (string)$me['_id']) { $isParticipant = true; break; }
}
if (!$isParticipant) Http::jsonError(403, 'Forbidden.');

// Mark all messages from the other participant as read by me
Db::collection('dm_messages')->updateMany(
    [
        'conversation_id' => $convoId,
        'sender_id'       => ['$ne' => $me['_id']],
        'read_by'         => ['$ne' => $me['_id']],
    ],
    ['$addToSet' => ['read_by' => $me['_id']]]
);

// Reset unread count on the conversation
$unread = is_array($convo['unread'] ?? null) ? $convo['unread'] : [];
$unread[(string)$me['_id']] = 0;
Db::collection('dms')->updateOne(['_id' => $convoId], ['$set' => ['unread' => $unread]]);

// Tell the other side about the read receipt
Realtime::trigger('private-dm-' . $convoIdStr, 'dm:read', [
    'conversation_id' => $convoIdStr,
    'reader_id'       => (string)$me['_id'],
]);

Http::jsonSuccess();
