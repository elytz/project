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
    $status = trim((string)($_GET['status'] ?? 'open'));
    $filter = $status === 'all' ? [] : ['status' => $status];

    $rows = Db::collection('reports')->find(
        $filter,
        ['sort' => ['created_at' => -1], 'limit' => 100]
    );
    $rows = iterator_to_array($rows);

    // Batch-load targets
    $msgIds = []; $userIds = []; $reporterIds = [];
    foreach ($rows as $r) {
        if ($r['target_type'] === 'message') $msgIds[] = $r['target_id'];
        if ($r['target_type'] === 'user')    $userIds[] = $r['target_id'];
        $reporterIds[] = $r['reporter_id'];
    }
    $msgMap = $userMap = $reporterMap = [];
    if ($msgIds) {
        $mc = Db::collection('messages')->find(
            ['_id' => ['$in' => $msgIds]],
            ['projection' => ['text' => 1, 'tag' => 1, 'status' => 1, 'user_name' => 1]]
        );
        foreach ($mc as $m) $msgMap[(string)$m['_id']] = $m;
    }
    if ($userIds) {
        $uc = Db::collection('users')->find(
            ['_id' => ['$in' => $userIds]],
            ['projection' => ['name' => 1, 'email' => 1]]
        );
        foreach ($uc as $u) $userMap[(string)$u['_id']] = $u;
    }
    if ($reporterIds) {
        $rc = Db::collection('users')->find(
            ['_id' => ['$in' => $reporterIds]],
            ['projection' => ['name' => 1, 'email' => 1]]
        );
        foreach ($rc as $u) $reporterMap[(string)$u['_id']] = $u;
    }

    $out = [];
    foreach ($rows as $r) {
        $tid = (string)$r['target_id'];
        $target = null;
        if ($r['target_type'] === 'message' && isset($msgMap[$tid])) {
            $target = [
                'id'        => $tid,
                'type'      => 'message',
                'user_name' => (string)($msgMap[$tid]['user_name'] ?? ''),
                'tag'       => (string)($msgMap[$tid]['tag']       ?? ''),
                'text'      => (string)($msgMap[$tid]['text']      ?? ''),
                'status'    => (string)($msgMap[$tid]['status']    ?? ''),
            ];
        } elseif ($r['target_type'] === 'user' && isset($userMap[$tid])) {
            $target = [
                'id'    => $tid,
                'type'  => 'user',
                'name'  => (string)($userMap[$tid]['name']  ?? ''),
                'email' => (string)($userMap[$tid]['email'] ?? ''),
            ];
        }

        $out[] = [
            'id'          => (string)$r['_id'],
            'reporter'    => [
                'id'    => (string)$r['reporter_id'],
                'name'  => (string)($reporterMap[(string)$r['reporter_id']]['name']  ?? ''),
                'email' => (string)($reporterMap[(string)$r['reporter_id']]['email'] ?? ''),
            ],
            'target_type' => (string)$r['target_type'],
            'target'      => $target,
            'reason'      => (string)($r['reason'] ?? ''),
            'status'      => (string)($r['status'] ?? 'open'),
            'created_at'  => ($r['created_at'] instanceof UTCDateTime)
                                ? $r['created_at']->toDateTime()->format(DATE_ATOM) : null,
        ];
    }
    Http::jsonSuccess(['reports' => $out]);
}

// POST — resolve a report
Http::requirePost();
$in = Http::input();
$id     = (string)($in['report_id'] ?? '');
$action = (string)($in['action']    ?? 'resolve');

if ($id === '') Http::jsonError(400, 'report_id is required.');
try { $oid = new ObjectId($id); }
catch (Throwable $e) { Http::jsonError(400, 'Invalid report_id.'); }

$status = match ($action) {
    'resolve'  => 'resolved',
    'dismiss'  => 'dismissed',
    default    => null,
};
if (!$status) Http::jsonError(400, 'Unknown action.');

Db::collection('reports')->updateOne(
    ['_id' => $oid],
    ['$set' => ['status' => $status, 'resolved_by' => $admin['_id'], 'resolved_at' => new UTCDateTime()]]
);

Http::jsonSuccess();
