<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

$me = Auth::requireUser(true);

$convoIdStr = (string)($_GET['conversation'] ?? '');
$otherIdStr = (string)($_GET['with']          ?? '');
$limit      = max(10, min(100, (int)($_GET['limit']  ?? 50)));
$before     = (string)($_GET['before'] ?? '');

// Resolve conversation: either by id, or by the other participant
$convo = null;
$dms = Db::collection('dms');
if ($convoIdStr) {
    try { $convo = $dms->findOne(['_id' => new ObjectId($convoIdStr)]); }
    catch (Throwable $e) {}
} elseif ($otherIdStr) {
    try {
        $otherId = new ObjectId($otherIdStr);
        $participants = [$me['_id'], $otherId];
        usort($participants, fn($a, $b) => strcmp((string)$a, (string)$b));
        $convo = $dms->findOne(['participants' => $participants]);
    } catch (Throwable $e) {}
}

if (!$convo) {
    // No conversation yet — return empty list + an "other" stub
    $other = null;
    if ($otherIdStr) {
        try {
            $other = Db::collection('users')->findOne(
                ['_id' => new ObjectId($otherIdStr)],
                ['projection' => ['name' => 1, 'email' => 1, 'role' => 1, 'location' => 1, 'what_you_do' => 1]]
            );
        } catch (Throwable $e) {}
    }
    Http::jsonSuccess([
        'conversation_id' => null,
        'other' => $other ? [
            'id'   => (string)$other['_id'],
            'name' => (string)($other['name'] ?? 'Member'),
            'role' => (string)($other['role'] ?? ''),
        ] : null,
        'messages' => [],
    ]);
}

// Verify the current user is a participant
$isParticipant = false;
foreach ($convo['participants'] as $p) {
    if ((string)$p === (string)$me['_id']) { $isParticipant = true; break; }
}
if (!$isParticipant) Http::jsonError(403, 'Forbidden.');

$otherId = null;
foreach ($convo['participants'] as $p) {
    if ((string)$p !== (string)$me['_id']) { $otherId = $p; break; }
}
$other = Db::collection('users')->findOne(
    ['_id' => $otherId],
    ['projection' => ['name' => 1, 'email' => 1, 'role' => 1, 'location' => 1, 'what_you_do' => 1]]
);

$filter = ['conversation_id' => $convo['_id']];
if ($before) {
    try {
        $beforeDoc = Db::collection('dm_messages')->findOne(['_id' => new ObjectId($before)]);
        if ($beforeDoc) $filter['created_at'] = ['$lt' => $beforeDoc['created_at']];
    } catch (Throwable $e) {}
}

$rows = Db::collection('dm_messages')->find(
    $filter,
    ['sort' => ['created_at' => -1], 'limit' => $limit]
);

$out = [];
foreach ($rows as $m) {
    $readBy = array_map('strval', is_array($m['read_by'] ?? null) ? $m['read_by'] : []);
    $out[] = [
        'id'          => (string)$m['_id'],
        'sender_id'   => (string)$m['sender_id'],
        'mine'        => (string)$m['sender_id'] === (string)$me['_id'],
        'text'        => (string)$m['text'],
        'read'        => in_array((string)$otherId, $readBy, true),
        'created_at'  => ($m['created_at'] instanceof UTCDateTime)
                           ? $m['created_at']->toDateTime()->format(DATE_ATOM)
                           : null,
    ];
}
$out = array_reverse($out); // oldest first

Http::jsonSuccess([
    'conversation_id' => (string)$convo['_id'],
    'other' => $other ? [
        'id'    => (string)$other['_id'],
        'name'  => (string)($other['name'] ?? 'Member'),
        'role'  => (string)($other['role'] ?? ''),
    ] : null,
    'messages' => $out,
]);
