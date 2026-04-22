<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

$me = Auth::requireUser(true);

$q       = trim((string)($_GET['q']       ?? ''));
$role    = trim((string)($_GET['role']    ?? ''));
$country = trim((string)($_GET['country'] ?? ''));
$tag     = trim((string)($_GET['tag']     ?? ''));
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 24;

// Exclude blocked users (both directions)
$blockedIds = [];
$blocks = Db::collection('user_blocks')->find([
    '$or' => [
        ['blocker_id' => $me['_id']],
        ['blocked_id' => $me['_id']],
    ],
]);
foreach ($blocks as $b) {
    $other = (string)$b['blocker_id'] === (string)$me['_id']
        ? $b['blocked_id']
        : $b['blocker_id'];
    if ($other instanceof MongoDB\BSON\ObjectId) {
        $blockedIds[] = $other;
    }
}

$idClause = ['$ne' => $me['_id']];
if ($blockedIds) $idClause['$nin'] = $blockedIds;

$filter = [
    'is_verified' => true,
    'is_banned'   => ['$ne' => true],
    '_id'         => $idClause,
];

if ($role !== '') {
    $filter['role'] = $role;
}
if ($country !== '') {
    $filter['location.country'] = $country;
}
if ($tag !== '') {
    $filter['interests'] = $tag;
}
if ($q !== '') {
    $regex = new MongoDB\BSON\Regex(preg_quote($q, '/'), 'i');
    $filter['$or'] = [
        ['name'        => $regex],
        ['what_you_do' => $regex],
        ['bio'         => $regex],
    ];
}

$total = Db::collection('users')->countDocuments($filter);

$cursor = Db::collection('users')->find(
    $filter,
    [
        'sort'       => ['last_active_at' => -1, 'created_at' => -1],
        'skip'       => ($page - 1) * $perPage,
        'limit'      => $perPage,
        'projection' => [
            'name' => 1, 'email' => 1, 'role' => 1, 'location' => 1,
            'what_you_do' => 1, 'what_i_solve' => 1, 'what_i_expect' => 1,
            'bio' => 1, 'interests' => 1, 'linkedin' => 1,
            'last_active_at' => 1,
        ],
    ]
);

$members = [];
foreach ($cursor as $u) {
    $members[] = [
        'id'            => (string)$u['_id'],
        'name'          => (string)($u['name'] ?? 'Member'),
        // email kept internal — never surface it in directory listings
        'role'          => (string)($u['role'] ?? ''),
        'country'       => (string)($u['location']['country'] ?? ''),
        'city'          => (string)($u['location']['city']    ?? ''),
        'what_you_do'   => (string)($u['what_you_do']   ?? ''),
        'what_i_solve'  => (string)($u['what_i_solve']  ?? ''),
        'what_i_expect' => (string)($u['what_i_expect'] ?? ''),
        'bio'           => (string)($u['bio'] ?? ''),
        'interests'     => is_array($u['interests'] ?? null) ? $u['interests'] : [],
    ];
}

// Role + country filter options (small, cheap aggregation)
$roles = Db::collection('users')->distinct('role', ['is_verified' => true, 'is_banned' => ['$ne' => true]]);
$countries = Db::collection('users')->distinct('location.country', ['is_verified' => true, 'is_banned' => ['$ne' => true]]);

Http::jsonSuccess([
    'members'   => $members,
    'total'     => $total,
    'page'      => $page,
    'per_page'  => $perPage,
    'pages'     => (int)ceil($total / $perPage),
    'facets'    => [
        'roles'     => array_values($roles),
        'countries' => array_values($countries),
    ],
]);
