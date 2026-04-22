<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;

$me = Auth::requireUser(true);

// Blocked users — hide conversations with them from the inbox listing.
// Existing message history inside an already-open chat still loads via
// dm.messages.php (intentional — user may want to see what they said).
$blockedIds = [];
foreach (Db::collection('user_blocks')->find(['blocker_id' => $me['_id']]) as $b) {
    $blockedIds[] = $b['blocked_id'];
}
$blockedIdStrings = array_map('strval', $blockedIds);

$cursor = Db::collection('dms')->find(
    ['participants' => $me['_id']],
    ['sort' => ['last_message_at' => -1], 'limit' => 100]
);

$convos = [];
$otherIds = [];
foreach ($cursor as $c) {
    $other = null;
    foreach ($c['participants'] as $p) {
        if ((string)$p !== (string)$me['_id']) { $other = $p; break; }
    }
    if (!$other) continue;
    if (in_array((string)$other, $blockedIdStrings, true)) continue; // hide blocked
    $convos[] = [
        '_id'             => $c['_id'],
        'other_id'        => $other,
        'last_message'    => $c['last_message']    ?? '',
        'last_message_at' => $c['last_message_at'] ?? null,
        'unread'          => (int)($c['unread'][(string)$me['_id']] ?? 0),
    ];
    $otherIds[] = $other;
}

// Batch-load the "other" users for display
$others = [];
if ($otherIds) {
    $u = Db::collection('users')->find(
        ['_id' => ['$in' => $otherIds]],
        ['projection' => ['name' => 1, 'email' => 1, 'role' => 1, 'location' => 1, 'what_you_do' => 1]]
    );
    foreach ($u as $user) $others[(string)$user['_id']] = $user;
}

$out = [];
foreach ($convos as $c) {
    $other = $others[(string)$c['other_id']] ?? null;
    if (!$other) continue;
    $out[] = [
        'conversation_id' => (string)$c['_id'],
        'other_id'        => (string)$c['other_id'],
        'other_name'      => (string)($other['name'] ?? 'Member'),
        'other_role'      => (string)($other['role'] ?? ''),
        'other_email'     => (string)($other['email'] ?? ''),
        'last_message'    => (string)$c['last_message'],
        'last_message_at' => ($c['last_message_at'] instanceof UTCDateTime)
                                ? $c['last_message_at']->toDateTime()->format(DATE_ATOM)
                                : null,
        'unread'          => $c['unread'],
    ];
}

Http::jsonSuccess(['conversations' => $out]);
