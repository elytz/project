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

$coll = Db::collection('moderation_rules');

if ($method === 'GET') {
    $rows = $coll->find([], ['sort' => ['number' => 1]]);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id'          => (string)$r['_id'],
            'number'      => (int)   ($r['number']      ?? 0),
            'name'        => (string)($r['name']        ?? ''),
            'description' => (string)($r['description'] ?? ''),
            'severity'    => (string)($r['severity']    ?? 'soft'),
            'active'      => (bool)  ($r['active']      ?? false),
        ];
    }
    Http::jsonSuccess(['rules' => $out]);
}

// POST: create / update / delete
Http::requirePost();
$in = Http::input();
$action = (string)($in['action'] ?? 'upsert');

if ($action === 'delete') {
    $id = (string)($in['id'] ?? '');
    if ($id === '') Http::jsonError(400, 'id is required.');
    try { $oid = new ObjectId($id); }
    catch (Throwable $e) { Http::jsonError(400, 'Invalid id.'); }
    $coll->deleteOne(['_id' => $oid]);
    Http::jsonSuccess();
}

// upsert (default)
$id        = (string)($in['id'] ?? '');
$number    = (int)   ($in['number']      ?? 0);
$name      = Http::sanitize($in['name']         ?? '', 120);
$desc      = Http::sanitize($in['description']  ?? '', 600);
$severity  = in_array(($in['severity'] ?? 'soft'), ['hard', 'soft'], true) ? $in['severity'] : 'soft';
$active    = (bool)  ($in['active']      ?? true);

if ($name === '' || $desc === '') Http::jsonError(400, 'Name and description are required.');

$set = [
    'number'      => $number,
    'name'        => $name,
    'description' => $desc,
    'severity'    => $severity,
    'active'      => $active,
    'updated_at'  => new UTCDateTime(),
    'updated_by'  => $admin['_id'],
];

try {
    if ($id !== '') {
        try { $oid = new ObjectId($id); }
        catch (Throwable $e) { Http::jsonError(400, 'Invalid id.'); }
        $coll->updateOne(['_id' => $oid], ['$set' => $set]);
    } else {
        $set['created_at'] = new UTCDateTime();
        // Auto-assign next rule number if zero
        if ($number === 0) {
            $max = $coll->findOne([], ['sort' => ['number' => -1], 'projection' => ['number' => 1]]);
            $set['number'] = ((int)($max['number'] ?? 0)) + 1;
        }
        $coll->insertOne($set);
    }
} catch (MongoDB\Driver\Exception\BulkWriteException $e) {
    if (str_contains($e->getMessage(), 'duplicate key')) {
        Http::jsonError(409, 'A rule with that number already exists.');
    }
    throw $e;
}

Http::jsonSuccess();
