<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/cache.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

$user = Auth::requireUser(true);

$limit  = max(10, min(100, (int)($_GET['limit']  ?? 50)));
$before = $_GET['before'] ?? null; // message_id for pagination

const FEED_CACHE_KEY      = 'feed:group:approved:v1';
const FEED_CACHE_TTL      = 30;         // seconds
const FEED_CACHE_SLICE    = 50;         // we always cache the newest 50 approved
const BLOCKS_CACHE_TTL    = 300;        // 5 min per-user
$userIdStr = (string)$user['_id'];

// --- Per-user blocks (cached) --------------------------------------------------
$blockedIds = Cache::remember(
    'user:' . $userIdStr . ':blocks:v1',
    BLOCKS_CACHE_TTL,
    function () use ($user) {
        $ids = [];
        $cursor = Db::collection('user_blocks')->find(['blocker_id' => $user['_id']]);
        foreach ($cursor as $b) $ids[] = (string)$b['blocked_id'];
        return $ids;
    }
);

// --- Pagination path: bypass cache, query DB directly --------------------------
if ($before !== null) {
    try {
        $beforeDoc = Db::collection('messages')->findOne(['_id' => new ObjectId($before)]);
    } catch (Throwable $e) { $beforeDoc = null; }

    $filter = buildFeedFilter($user['_id'], $blockedIds, $beforeDoc['created_at'] ?? null);
    $rows   = Db::collection('messages')->find(
        $filter,
        ['sort' => ['created_at' => -1], 'limit' => $limit]
    );
    $out = array_map(fn($m) => shapeMessage($m, $userIdStr), iterator_to_array($rows, false));
    Http::jsonSuccess([
        'messages' => array_reverse($out),
        'count'    => count($out),
        'blocks'   => $blockedIds,
    ]);
}

// --- Initial load: cache the global approved slice -----------------------------
$approvedSlice = Cache::remember(
    FEED_CACHE_KEY,
    FEED_CACHE_TTL,
    function () {
        $cursor = Db::collection('messages')->find(
            [
                'channel'   => 'group',
                'parent_id' => null,
                'status'    => ['$in' => ['approved', 'approved_with_hold']],
            ],
            ['sort' => ['created_at' => -1], 'limit' => FEED_CACHE_SLICE]
        );
        return iterator_to_array($cursor, false);
    }
);

// Filter out blocked authors in-PHP
if ($blockedIds) {
    $approvedSlice = array_values(array_filter(
        $approvedSlice,
        fn($m) => !in_array((string)$m['user_id'], $blockedIds, true)
    ));
}

// Fetch the user's OWN pending/rejected posts so they can see their own status.
// Small, per-user, indexed on (user_id, created_at). Not worth caching.
$ownPendingRejected = iterator_to_array(
    Db::collection('messages')->find(
        [
            'channel'   => 'group',
            'parent_id' => null,
            'user_id'   => $user['_id'],
            'status'    => ['$in' => ['pending', 'rejected']],
        ],
        ['sort' => ['created_at' => -1], 'limit' => $limit]
    ),
    false
);

// Merge, sort desc, trim to limit
$merged = array_merge($approvedSlice, $ownPendingRejected);
usort($merged, function ($a, $b) {
    $ta = $a['created_at'] instanceof UTCDateTime ? $a['created_at']->toDateTime()->getTimestamp() : 0;
    $tb = $b['created_at'] instanceof UTCDateTime ? $b['created_at']->toDateTime()->getTimestamp() : 0;
    return $tb <=> $ta;
});
$merged = array_slice($merged, 0, $limit);

$out = array_map(fn($m) => shapeMessage($m, $userIdStr), $merged);

// Oldest-first so the UI can append at the bottom of the scroll area
Http::jsonSuccess([
    'messages' => array_reverse($out),
    'count'    => count($out),
    'blocks'   => $blockedIds,
]);

// -----------------------------------------------------------------------------
// Helpers
// -----------------------------------------------------------------------------

function buildFeedFilter(ObjectId $meId, array $blockedIds, ?UTCDateTime $beforeAt): array
{
    $filter = [
        '$and' => [
            ['channel'   => 'group'],
            ['parent_id' => null],
            [
                '$or' => [
                    ['status' => ['$in' => ['approved', 'approved_with_hold']]],
                    ['$and' => [
                        ['user_id' => $meId],
                        ['status'  => ['$in' => ['pending', 'rejected']]],
                    ]],
                ],
            ],
        ],
    ];
    if ($blockedIds) {
        $blockedOids = [];
        foreach ($blockedIds as $b) {
            try { $blockedOids[] = new ObjectId($b); } catch (Throwable $e) {}
        }
        if ($blockedOids) $filter['$and'][] = ['user_id' => ['$nin' => $blockedOids]];
    }
    if ($beforeAt) $filter['$and'][] = ['created_at' => ['$lt' => $beforeAt]];
    return $filter;
}

function shapeMessage(array $m, string $userIdStr): array
{
    $reactions = [];
    if (isset($m['reactions']) && is_array($m['reactions'])) {
        foreach ($m['reactions'] as $emoji => $users) {
            $count = is_array($users) ? count($users) : 0;
            $mine  = is_array($users) && in_array($userIdStr, array_map('strval', $users), true);
            if ($count > 0) $reactions[$emoji] = ['count' => $count, 'mine' => $mine];
        }
    }
    return [
        'id'                => (string)$m['_id'],
        'user_id'           => (string)$m['user_id'],
        'user_name'         => $m['user_name'] ?? 'Member',
        'user_role'         => $m['user_role'] ?? '',
        'tag'               => $m['tag'] ?? '',
        'text'              => $m['text'] ?? '',
        'status'            => $m['status'] ?? 'approved',
        'rejection_reason'  => $m['rejection_reason'] ?? null,
        'reactions'         => $reactions,
        'reply_count'       => (int)($m['reply_count'] ?? 0),
        'created_at'        => ($m['created_at'] instanceof UTCDateTime)
                                 ? $m['created_at']->toDateTime()->format(DATE_ATOM)
                                 : null,
        'mine'              => (string)$m['user_id'] === $userIdStr,
    ];
}
