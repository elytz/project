<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

$admin  = Auth::requireAdmin(true);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $status = trim((string)($_GET['status'] ?? 'open')); // open | resolved | all
    $type   = trim((string)($_GET['type']   ?? 'all'));  // bug | feature | other | all

    $filter = [];
    if ($status !== 'all') $filter['status'] = $status;
    if ($type   !== 'all') $filter['type']   = $type;

    $cursor = Db::collection('feedback')->find(
        $filter,
        ['sort' => ['created_at' => -1], 'limit' => 100]
    );

    $out = [];
    foreach ($cursor as $f) {
        $out[] = [
            'id'         => (string)$f['_id'],
            'user_id'    => isset($f['user_id']) ? (string)$f['user_id'] : null,
            'user_name'  => (string)($f['user_name']  ?? ''),
            'user_email' => (string)($f['user_email'] ?? ''),
            'type'       => (string)($f['type']       ?? 'other'),
            'subject'    => (string)($f['subject']    ?? ''),
            'message'    => (string)($f['message']    ?? ''),
            'status'     => (string)($f['status']     ?? 'open'),
            'created_at' => ($f['created_at'] instanceof UTCDateTime)
                              ? $f['created_at']->toDateTime()->format(DATE_ATOM)
                              : null,
        ];
    }
    Http::jsonSuccess(['feedback' => $out]);
}

Http::requirePost();
$in = Http::input();
$id     = (string)($in['id']     ?? '');
$action = (string)($in['action'] ?? '');

if ($id === '') Http::jsonError(400, 'id is required.');
try { $oid = new ObjectId($id); }
catch (Throwable $e) { Http::jsonError(400, 'Invalid id.'); }

switch ($action) {
    case 'resolve':
        Db::collection('feedback')->updateOne(
            ['_id' => $oid],
            ['$set' => ['status' => 'resolved', 'resolved_by' => $admin['_id'], 'resolved_at' => new UTCDateTime()]]
        );
        break;
    case 'reopen':
        Db::collection('feedback')->updateOne(
            ['_id' => $oid],
            ['$set' => ['status' => 'open']]
        );
        break;
    case 'delete':
        Db::collection('feedback')->deleteOne(['_id' => $oid]);
        break;
    default:
        Http::jsonError(400, 'Unknown action.');
}

Http::jsonSuccess();
