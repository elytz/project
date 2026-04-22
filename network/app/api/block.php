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

$targetStr = (string)($in['user_id'] ?? '');
$action    = (string)($in['action']  ?? 'block'); // 'block' or 'unblock'

if ($targetStr === '') Http::jsonError(400, 'user_id is required.');
try { $targetId = new ObjectId($targetStr); }
catch (Throwable $e) { Http::jsonError(400, 'Invalid user_id.'); }
if ((string)$me['_id'] === $targetStr) Http::jsonError(400, 'Cannot block yourself.');

$blocks = Db::collection('user_blocks');
$cacheKey = 'user:' . (string)$me['_id'] . ':blocks:v1';

if ($action === 'unblock') {
    $blocks->deleteMany([
        'blocker_id' => $me['_id'],
        'blocked_id' => $targetId,
    ]);
    Cache::delete($cacheKey);
    Http::jsonSuccess(['blocked' => false]);
}

// block
$existing = $blocks->findOne(['blocker_id' => $me['_id'], 'blocked_id' => $targetId]);
if (!$existing) {
    $blocks->insertOne([
        'blocker_id' => $me['_id'],
        'blocked_id' => $targetId,
        'created_at' => new UTCDateTime(),
    ]);
}
Cache::delete($cacheKey);
Http::jsonSuccess(['blocked' => true]);
