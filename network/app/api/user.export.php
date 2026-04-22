<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;
use MongoDB\BSON\ObjectId;

/**
 * GDPR self-service data export.
 *
 * Returns a single JSON file containing everything tied to the current user.
 * Streamed as a file attachment so the browser offers "Save as…".
 */

$me  = Auth::requireUser(true);
$uid = $me['_id'];

// Rate-limit: one export per 15 minutes per user.
$lastExport = $me['last_export_at'] ?? null;
if ($lastExport instanceof UTCDateTime) {
    $lastTs = $lastExport->toDateTime()->getTimestamp();
    if (time() - $lastTs < 900) {
        Http::jsonError(429, 'You can request another export in a few minutes.');
    }
}

function self_format($v)
{
    if ($v instanceof UTCDateTime) return $v->toDateTime()->format(DATE_ATOM);
    if ($v instanceof ObjectId)    return (string)$v;
    if (is_array($v)) {
        $out = [];
        foreach ($v as $k => $item) $out[$k] = self_format($item);
        return $out;
    }
    if (is_object($v)) return self_format((array)$v);
    return $v;
}

// --- Profile (no password hash, no token version) -----------------------------
$profile = self_format($me);
unset($profile['password_hash'], $profile['token_version']);

// --- Messages authored by me --------------------------------------------------
$messages = [];
foreach (Db::collection('messages')->find(['user_id' => $uid], ['sort' => ['created_at' => -1]]) as $m) {
    $messages[] = self_format($m);
}

// --- DM messages I sent (plus conversation metadata for context) --------------
$dmMessages = [];
$convoIds   = [];
foreach (Db::collection('dm_messages')->find(['sender_id' => $uid], ['sort' => ['created_at' => -1]]) as $m) {
    $dmMessages[] = self_format($m);
    if (isset($m['conversation_id'])) $convoIds[(string)$m['conversation_id']] = $m['conversation_id'];
}
$dmConversations = [];
if ($convoIds) {
    $cc = Db::collection('dms')->find(['_id' => ['$in' => array_values($convoIds)]]);
    foreach ($cc as $c) $dmConversations[] = self_format($c);
}

// --- Blocks I created ---------------------------------------------------------
$blocks = [];
foreach (Db::collection('user_blocks')->find(['blocker_id' => $uid]) as $b) {
    $blocks[] = self_format($b);
}

// --- Interest matches routed to me --------------------------------------------
$matches = [];
foreach (Db::collection('user_matches')->find(['user_id' => $uid]) as $m) {
    $matches[] = self_format($m);
}

// --- Reports I've filed -------------------------------------------------------
$reports = [];
foreach (Db::collection('reports')->find(['reporter_id' => $uid]) as $r) {
    $reports[] = self_format($r);
}

// --- Feedback I've submitted --------------------------------------------------
$feedback = [];
foreach (Db::collection('feedback')->find(['user_id' => $uid]) as $f) {
    $feedback[] = self_format($f);
}

// --- Push subscription endpoints (without the encryption keys) ----------------
$pushSubs = [];
foreach (Db::collection('push_subscriptions')->find(['user_id' => $uid]) as $p) {
    $pushSubs[] = [
        'endpoint'   => (string)($p['endpoint'] ?? ''),
        'created_at' => isset($p['created_at']) && $p['created_at'] instanceof UTCDateTime
            ? $p['created_at']->toDateTime()->format(DATE_ATOM) : null,
    ];
}

$payload = [
    'exported_at'      => (new DateTime())->format(DATE_ATOM),
    'profile'          => $profile,
    'messages'         => $messages,
    'dm_messages'      => $dmMessages,
    'dm_conversations' => $dmConversations,
    'blocks'           => $blocks,
    'matches'          => $matches,
    'reports_filed'    => $reports,
    'feedback'         => $feedback,
    'push_subscriptions' => $pushSubs,
];

// Mark the export so we can rate-limit future requests.
Db::collection('users')->updateOne(
    ['_id' => $uid],
    ['$set' => ['last_export_at' => new UTCDateTime()]]
);

// Stream as a file attachment.
$filename = 'aana-network-export-' . (string)$uid . '.json';
header('Content-Type: application/json; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');
echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
