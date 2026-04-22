<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/cache.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

$admin = Auth::requireAdmin(true);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $filter = trim((string)($_GET['filter'] ?? 'flagged')); // flagged|rejected|hidden|all
    $map = [
        'flagged'  => ['status' => ['$in' => ['rejected', 'hidden', 'approved_with_hold']]],
        'rejected' => ['status' => 'rejected'],
        'hidden'   => ['status' => 'hidden'],
        'hold'     => ['status' => 'approved_with_hold'],
        'all'      => [],
    ];
    $q = $map[$filter] ?? $map['flagged'];
    $q['channel'] = 'group';

    $cursor = Db::collection('messages')->find(
        $q,
        ['sort' => ['updated_at' => -1, 'created_at' => -1], 'limit' => 100]
    );

    $out = [];
    foreach ($cursor as $m) {
        $out[] = [
            'id'               => (string)$m['_id'],
            'user_id'          => (string)($m['user_id']   ?? ''),
            'user_name'        => (string)($m['user_name'] ?? ''),
            'tag'              => (string)($m['tag']       ?? ''),
            'text'             => (string)($m['text']      ?? ''),
            'status'           => (string)($m['status']    ?? ''),
            'rejection_reason' => (string)($m['rejection_reason'] ?? ''),
            'rule_broken'      => (int)   ($m['rule_broken'] ?? 0),
            'created_at'       => ($m['created_at'] instanceof UTCDateTime)
                                    ? $m['created_at']->toDateTime()->format(DATE_ATOM) : null,
        ];
    }
    Http::jsonSuccess(['messages' => $out]);
}

// POST — moderator action
Http::requirePost();
$in = Http::input();
$id     = (string)($in['message_id'] ?? '');
$action = (string)($in['action']     ?? '');

if ($id === '') Http::jsonError(400, 'message_id is required.');
try { $oid = new ObjectId($id); }
catch (Throwable $e) { Http::jsonError(400, 'Invalid message_id.'); }

$coll = Db::collection('messages');
$doc = $coll->findOne(['_id' => $oid]);
if (!$doc) Http::jsonError(404, 'Not found.');

$statusUpdate = null;
switch ($action) {
    case 'approve':
        $statusUpdate = ['status' => 'approved', 'rejection_reason' => null, 'rule_broken' => null];
        break;
    case 'reject':
        $statusUpdate = ['status' => 'rejected', 'rejection_reason' => 'Moderator override'];
        break;
    case 'hide':
        $statusUpdate = ['status' => 'hidden', 'hidden_reason' => 'Hidden by moderator'];
        break;
    case 'delete':
        $statusUpdate = ['status' => 'deleted'];
        break;
    default:
        Http::jsonError(400, 'Unknown action.');
}
$statusUpdate['updated_at'] = new UTCDateTime();
$coll->updateOne(['_id' => $oid], ['$set' => $statusUpdate]);

// Any visibility change (approve/reject/hide/delete) invalidates the feed slice.
Cache::delete('feed:group:approved:v1');

Db::collection('audit_logs')->insertOne([
    'actor_id'   => $admin['_id'],
    'action'     => 'mod:' . $action,
    'target'     => $oid,
    'created_at' => new UTCDateTime(),
]);

Http::jsonSuccess();
