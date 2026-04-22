<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/cache.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$me = Auth::requireUser(true);
$in = Http::input();

$targetType = (string)($in['target_type'] ?? 'message');
$targetStr  = (string)($in['target_id']   ?? '');
$reason     = Http::sanitize($in['reason'] ?? '', 280);

if (!in_array($targetType, ['message', 'user'], true)) Http::jsonError(400, 'Invalid target_type.');
if ($targetStr === '') Http::jsonError(400, 'target_id is required.');
if ($reason === '')     Http::jsonError(400, 'Please share why you are reporting this.');

try { $targetId = new ObjectId($targetStr); }
catch (Throwable $e) { Http::jsonError(400, 'Invalid target_id.'); }

$reports = Db::collection('reports');

// One report per (reporter, target) — overwrite the reason if re-reporting
$existing = $reports->findOne([
    'reporter_id' => $me['_id'],
    'target_type' => $targetType,
    'target_id'   => $targetId,
]);
if ($existing) {
    $reports->updateOne(
        ['_id' => $existing['_id']],
        ['$set' => ['reason' => $reason, 'updated_at' => new UTCDateTime()]]
    );
} else {
    $reports->insertOne([
        'reporter_id' => $me['_id'],
        'target_type' => $targetType,
        'target_id'   => $targetId,
        'reason'      => $reason,
        'status'      => 'open',
        'created_at'  => new UTCDateTime(),
        'updated_at'  => new UTCDateTime(),
    ]);
}

// Auto-hide messages with 3+ open reports in the last 24h
if ($targetType === 'message') {
    $since = new UTCDateTime((time() - 86400) * 1000);
    $count = $reports->countDocuments([
        'target_type' => 'message',
        'target_id'   => $targetId,
        'status'      => 'open',
        'created_at'  => ['$gte' => $since],
    ]);
    if ($count >= 3) {
        Db::collection('messages')->updateOne(
            ['_id' => $targetId],
            ['$set' => ['status' => 'hidden', 'hidden_reason' => 'auto-hidden: 3+ reports', 'updated_at' => new UTCDateTime()]]
        );
        // Hiding drops the message from the feed slice.
        Cache::delete('feed:group:approved:v1');
    }
}

Http::jsonSuccess();
