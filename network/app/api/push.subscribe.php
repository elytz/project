<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$me = Auth::requireUser(true);
$in = Http::input();

$endpoint = (string)($in['endpoint'] ?? '');
$p256dh   = (string)($in['keys']['p256dh'] ?? '');
$auth     = (string)($in['keys']['auth']   ?? '');
$label    = Http::sanitize($in['device_label'] ?? '', 100);

if ($endpoint === '' || $p256dh === '' || $auth === '') {
    Http::jsonError(400, 'Invalid subscription payload.');
}

// SSRF defense: only accept endpoints on known browser push services.
// We POST to this URL later from the worker (web-push lib) — must not be
// pointed at internal infra.
$endpointHost = parse_url($endpoint, PHP_URL_HOST);
$endpointScheme = parse_url($endpoint, PHP_URL_SCHEME);
if ($endpointScheme !== 'https' || !$endpointHost) {
    Http::jsonError(400, 'Invalid push endpoint.');
}
$allowedSuffixes = [
    'fcm.googleapis.com',
    'updates.push.services.mozilla.com',
    'web.push.apple.com',
    'notify.windows.com',
    'wns2-bn3p.notify.windows.com', // covers a couple of regional WNS hosts
    '.notify.windows.com',
];
$ok = false;
foreach ($allowedSuffixes as $s) {
    if ($s === $endpointHost) { $ok = true; break; }
    if (str_starts_with($s, '.') && str_ends_with($endpointHost, $s)) { $ok = true; break; }
}
if (!$ok) Http::jsonError(400, 'Push endpoint host is not allowed.');

// Upsert by endpoint (endpoint is unique per browser+user)
Db::collection('push_subs')->updateOne(
    ['endpoint' => $endpoint],
    ['$set' => [
        'user_id'      => $me['_id'],
        'endpoint'     => $endpoint,
        'keys'         => ['p256dh' => $p256dh, 'auth' => $auth],
        'device_label' => $label !== '' ? $label : ($_SERVER['HTTP_USER_AGENT'] ?? ''),
        'updated_at'   => new UTCDateTime(),
    ], '$setOnInsert' => [
        'created_at'   => new UTCDateTime(),
    ]],
    ['upsert' => true]
);

// Default notify prefs if missing
$updates = [];
if (!isset($me['notify']) || !is_array($me['notify'])) {
    $updates['notify'] = ['push_enabled' => true, 'dm' => true, 'leads' => true];
} else {
    if (!isset($me['notify']['push_enabled'])) $updates['notify.push_enabled'] = true;
}
if ($updates) {
    Db::collection('users')->updateOne(['_id' => $me['_id']], ['$set' => $updates]);
}

Http::jsonSuccess();
