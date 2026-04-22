<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;

Auth::requireAdmin(true);

$now = time();
$day   = new UTCDateTime(($now - 86400)   * 1000);
$week  = new UTCDateTime(($now - 7*86400) * 1000);
$month = new UTCDateTime(($now - 30*86400) * 1000);

$users    = Db::collection('users');
$messages = Db::collection('messages');
$reports  = Db::collection('reports');
$audit    = Db::collection('moderation_audit');

Http::jsonSuccess([
    'members' => [
        'total'          => $users->countDocuments([]),
        'verified'       => $users->countDocuments(['is_verified' => true]),
        'banned'         => $users->countDocuments(['is_banned' => true]),
        'active_7d'      => $users->countDocuments(['last_active_at' => ['$gte' => $week]]),
        'new_7d'         => $users->countDocuments(['created_at'     => ['$gte' => $week]]),
    ],
    'messages' => [
        'total'          => $messages->countDocuments(['channel' => 'group']),
        'approved'       => $messages->countDocuments(['channel' => 'group', 'status' => 'approved']),
        'rejected'       => $messages->countDocuments(['channel' => 'group', 'status' => 'rejected']),
        'hidden'         => $messages->countDocuments(['channel' => 'group', 'status' => 'hidden']),
        'pending'        => $messages->countDocuments(['channel' => 'group', 'status' => 'pending']),
        'day'            => $messages->countDocuments(['channel' => 'group', 'created_at' => ['$gte' => $day]]),
    ],
    'reports' => [
        'open'           => $reports->countDocuments(['status' => 'open']),
        'total'          => $reports->countDocuments([]),
    ],
    'moderation' => [
        'audits_24h'     => $audit->countDocuments(['created_at' => ['$gte' => $day]]),
        'rejections_24h' => $audit->countDocuments(['created_at' => ['$gte' => $day], 'verdict' => 'reject']),
        'errors_24h'     => $audit->countDocuments(['created_at' => ['$gte' => $day], 'verdict' => 'error']),
    ],
]);
