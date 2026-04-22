<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

$admin = Auth::requireAdmin(true);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $q       = trim((string)($_GET['q']       ?? ''));
    $status  = trim((string)($_GET['status']  ?? 'all')); // all / banned / unverified
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $per     = 30;

    $filter = [];
    if ($q !== '') {
        $regex = new MongoDB\BSON\Regex(preg_quote($q, '/'), 'i');
        $filter['$or'] = [
            ['name'  => $regex],
            ['email' => $regex],
        ];
    }
    if ($status === 'banned')     $filter['is_banned']   = true;
    if ($status === 'unverified') $filter['is_verified'] = false;

    $total = Db::collection('users')->countDocuments($filter);
    $cursor = Db::collection('users')->find(
        $filter,
        [
            'sort'       => ['created_at' => -1],
            'skip'       => ($page - 1) * $per,
            'limit'      => $per,
            'projection' => [
                'name' => 1, 'email' => 1, 'role' => 1, 'location' => 1,
                'is_verified' => 1, 'is_admin' => 1, 'is_banned' => 1,
                'created_at' => 1, 'last_active_at' => 1,
            ],
        ]
    );

    $out = [];
    foreach ($cursor as $u) {
        $out[] = [
            'id'          => (string)$u['_id'],
            'name'        => (string)($u['name'] ?? ''),
            'email'       => (string)($u['email'] ?? ''),
            'role'        => (string)($u['role'] ?? ''),
            'country'     => (string)($u['location']['country'] ?? ''),
            'is_verified' => (bool)($u['is_verified'] ?? false),
            'is_admin'    => (bool)($u['is_admin']    ?? false),
            'is_banned'   => (bool)($u['is_banned']   ?? false),
            'joined_at'   => ($u['created_at'] instanceof UTCDateTime)
                                ? $u['created_at']->toDateTime()->format('Y-m-d')
                                : null,
            'last_active' => ($u['last_active_at'] instanceof UTCDateTime)
                                ? $u['last_active_at']->toDateTime()->format(DATE_ATOM)
                                : null,
        ];
    }

    Http::jsonSuccess([
        'members' => $out,
        'total'   => $total,
        'page'    => $page,
        'pages'   => (int)ceil($total / $per),
    ]);
}

// POST — mutation
Http::requirePost();
$in = Http::input();
$userId = (string)($in['user_id'] ?? '');
$action = (string)($in['action']  ?? '');

if ($userId === '') Http::jsonError(400, 'user_id is required.');
try { $oid = new ObjectId($userId); }
catch (Throwable $e) { Http::jsonError(400, 'Invalid user_id.'); }

$users = Db::collection('users');
$target = $users->findOne(['_id' => $oid]);
if (!$target) Http::jsonError(404, 'User not found.');

switch ($action) {
    case 'ban':
        if ((string)$target['_id'] === (string)$admin['_id']) {
            Http::jsonError(400, "Can't ban yourself.");
        }
        $users->updateOne(['_id' => $oid], ['$set' => ['is_banned' => true], '$inc' => ['token_version' => 1]]);
        // Cut off any future pushes
        Db::collection('push_subs')->deleteMany(['user_id' => $oid]);
        // Purge the user's community footprint:
        //  - Group messages → soft-delete (audit trail preserved)
        //  - DMs they sent → hard-delete (private; gone for both sides)
        //  - Any pending moderation rows on their posts → remove
        //  - Reports they filed → close
        //  - Interest matches pointing at their posts → drop from target feeds
        Db::collection('messages')->updateMany(
            ['user_id' => $oid, 'channel' => 'group'],
            ['$set' => ['status' => 'deleted', 'deleted_reason' => 'User banned', 'updated_at' => new UTCDateTime()]]
        );
        Db::collection('pending_reviews')->deleteMany(['user_id' => $oid]);
        Db::collection('dm_messages')->deleteMany(['sender_id' => $oid]);
        Db::collection('user_matches')->deleteMany(['user_id' => $oid]); // won't see matches anymore
        Db::collection('reports')->updateMany(
            ['reporter_id' => $oid, 'status' => 'open'],
            ['$set' => ['status' => 'closed_banned', 'resolved_at' => new UTCDateTime()]]
        );
        break;
    case 'unban':
        $users->updateOne(['_id' => $oid], ['$set' => ['is_banned' => false]]);
        break;
    case 'make_admin':
        $users->updateOne(['_id' => $oid], ['$set' => ['is_admin' => true]]);
        break;
    case 'revoke_admin':
        if ((string)$target['_id'] === (string)$admin['_id']) {
            Http::jsonError(400, "Can't revoke your own admin.");
        }
        $users->updateOne(['_id' => $oid], ['$set' => ['is_admin' => false]]);
        break;
    default:
        Http::jsonError(400, 'Unknown action.');
}

Db::collection('audit_logs')->insertOne([
    'actor_id'   => $admin['_id'],
    'action'     => 'member:' . $action,
    'target'     => $oid,
    'created_at' => new UTCDateTime(),
]);

Http::jsonSuccess();
