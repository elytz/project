<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/pusher.php';

use MongoDB\BSON\ObjectId;

Http::requirePost();
$user = Auth::requireUser(true);

$socketId = (string)($_POST['socket_id']    ?? '');
$channel  = (string)($_POST['channel_name'] ?? '');

if ($socketId === '' || $channel === '') {
    Http::jsonError(400, 'socket_id and channel_name are required.');
}

$userIdStr = (string)$user['_id'];
$authorized = false;

// 1) Own user channel
if ($channel === 'private-user-' . $userIdStr) {
    $authorized = true;
}

// 2) DM channel — verify the user is a participant of the referenced conversation
elseif (preg_match('/^private-dm-([a-f0-9]{24})$/', $channel, $m)) {
    try {
        $convo = Db::collection('dms')->findOne(['_id' => new ObjectId($m[1])]);
        if ($convo) {
            foreach ($convo['participants'] as $p) {
                if ((string)$p === $userIdStr) { $authorized = true; break; }
            }
        }
    } catch (Throwable $e) { /* treat as unauthorized */ }
}

if (!$authorized) Http::jsonError(403, 'Forbidden.');

$auth = Realtime::authorizePrivateChannel($socketId, $channel);
header('Content-Type: application/json');
echo $auth;
