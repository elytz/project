<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

Http::requirePost();
$me = Auth::requireUser(true);
$in = Http::input();

$endpoint = (string)($in['endpoint'] ?? '');

if ($endpoint !== '') {
    Db::collection('push_subs')->deleteMany([
        'user_id'  => $me['_id'],
        'endpoint' => $endpoint,
    ]);
} else {
    // Remove all subs for this user if no endpoint specified
    Db::collection('push_subs')->deleteMany(['user_id' => $me['_id']]);
}

Http::jsonSuccess();
