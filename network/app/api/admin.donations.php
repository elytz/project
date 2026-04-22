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
    $status = trim((string)($_GET['status'] ?? 'pending')); // pending | verified | all
    $filter = match ($status) {
        'pending'  => ['verified' => false],
        'verified' => ['verified' => true],
        default    => [],
    };

    $cursor = Db::collection('donations')->find(
        $filter,
        ['sort' => ['created_at' => -1], 'limit' => 100]
    );

    $out = [];
    foreach ($cursor as $d) {
        $out[] = [
            'id'            => (string)$d['_id'],
            'display_name'  => (string)($d['display_name'] ?? 'Anonymous'),
            'method'        => (string)($d['method']  ?? ''),
            'network'       => (string)($d['network'] ?? ''),
            'amount'        => (string)($d['amount']  ?? ''),
            'tx_ref'        => (string)($d['tx_ref']  ?? ''),
            'note'          => (string)($d['note']    ?? ''),
            'verified'      => (bool)($d['verified'] ?? false),
            'donor_user_id' => isset($d['donor_user_id']) ? (string)$d['donor_user_id'] : null,
            'created_at'    => ($d['created_at'] instanceof UTCDateTime)
                                  ? $d['created_at']->toDateTime()->format(DATE_ATOM)
                                  : null,
        ];
    }
    Http::jsonSuccess(['donations' => $out]);
}

// POST — verify / un-verify / delete
Http::requirePost();
$in = Http::input();
$id     = (string)($in['id'] ?? '');
$action = (string)($in['action'] ?? '');

if ($id === '') Http::jsonError(400, 'id is required.');
try { $oid = new ObjectId($id); }
catch (Throwable $e) { Http::jsonError(400, 'Invalid id.'); }

switch ($action) {
    case 'verify':
        Db::collection('donations')->updateOne(
            ['_id' => $oid],
            ['$set' => ['verified' => true,  'verified_by' => $admin['_id'], 'verified_at' => new UTCDateTime()]]
        );
        break;
    case 'unverify':
        Db::collection('donations')->updateOne(
            ['_id' => $oid],
            ['$set' => ['verified' => false, 'verified_by' => null]]
        );
        break;
    case 'delete':
        Db::collection('donations')->deleteOne(['_id' => $oid]);
        break;
    default:
        Http::jsonError(400, 'Unknown action.');
}
Http::jsonSuccess();
