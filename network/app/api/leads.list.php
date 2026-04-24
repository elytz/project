<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;
use MongoDB\BSON\ObjectId;

$me = Auth::requireUser(true);

$limit  = max(10, min(100, (int)($_GET['limit']  ?? 50)));
$filter = (string)($_GET['filter'] ?? 'all'); // 'all' or 'unread'

// Blocked users — their posts shouldn't surface as leads
$blockedIds = [];
foreach (Db::collection('user_blocks')->find(['blocker_id' => $me['_id']]) as $b) {
    $blockedIds[] = $b['blocked_id'];
}
$blockedIdStrings = array_map('strval', $blockedIds);

$matchFilter = ['user_id' => $me['_id']];
if ($filter === 'unread') $matchFilter['viewed'] = false;

$cursor = Db::collection('user_matches')->find(
    $matchFilter,
    ['sort' => ['matched_at' => -1], 'limit' => $limit]
);

$matches = iterator_to_array($cursor);

// Batch-load referenced messages + sender info
$msgIds = array_values(array_unique(array_map(fn($x) => $x['message_id'], $matches)));
$messagesById = [];
if ($msgIds) {
    $mc = Db::collection('messages')->find(
        ['_id' => ['$in' => $msgIds]],
        ['projection' => ['user_id' => 1, 'user_name' => 1, 'user_role' => 1, 'tag' => 1, 'text' => 1, 'status' => 1, 'created_at' => 1]]
    );
    foreach ($mc as $m) $messagesById[(string)$m['_id']] = $m;
}

$out = [];
foreach ($matches as $m) {
    $msg = $messagesById[(string)$m['message_id']] ?? null;
    if (!$msg) continue;
    // Don't surface rejected/hidden messages as leads
    if (!in_array($msg['status'] ?? '', ['approved', 'approved_with_hold'], true)) continue;
    // Don't surface posts from users I've blocked
    if (in_array((string)$msg['user_id'], $blockedIdStrings, true)) continue;

    $matchedTags = isset($m['matched_tags']) && is_array($m['matched_tags'])
        ? array_values(array_filter($m['matched_tags'], 'is_string'))
        : [];
    $out[] = [
        'id'           => (string)$m['_id'],
        'message_id'   => (string)$m['message_id'],
        'score'        => (int)($m['score']  ?? 0),
        'reason'       => (string)($m['reason'] ?? ''),
        'matched_tags' => $matchedTags,
        'viewed'       => (bool)($m['viewed'] ?? false),
        'matched_at'   => ($m['matched_at'] instanceof UTCDateTime)
                          ? $m['matched_at']->toDateTime()->format(DATE_ATOM)
                          : null,
        'message'      => [
            'user_id'   => (string)$msg['user_id'],
            'user_name' => (string)($msg['user_name'] ?? 'Member'),
            'user_role' => (string)($msg['user_role'] ?? ''),
            'tag'       => (string)($msg['tag']       ?? ''),
            'text'      => (string)($msg['text']      ?? ''),
            'created_at'=> ($msg['created_at'] instanceof UTCDateTime)
                              ? $msg['created_at']->toDateTime()->format(DATE_ATOM)
                              : null,
        ],
    ];
}

// Single aggregation — count only unread matches whose message is still
// visible (approved) AND whose author isn't blocked. Mirrors nav_app.php.
$msgMatch = [
    'msg.status' => ['$in' => ['approved', 'approved_with_hold']],
];
if ($blockedIds) $msgMatch['msg.user_id'] = ['$nin' => $blockedIds];

$pipeline = [
    ['$match'  => ['user_id' => $me['_id'], 'viewed' => false]],
    ['$lookup' => [
        'from'         => 'messages',
        'localField'   => 'message_id',
        'foreignField' => '_id',
        'as'           => 'msg',
    ]],
    ['$unwind' => '$msg'],
    ['$match'  => $msgMatch],
    ['$count'  => 'total'],
];
$agg = Db::collection('user_matches')->aggregate($pipeline)->toArray();
$unreadTotal = $agg ? (int)$agg[0]['total'] : 0;

Http::jsonSuccess([
    'leads'  => $out,
    'unread' => $unreadTotal,
]);
