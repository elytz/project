<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$in = Http::input();

$method      = (string)($in['method'] ?? '');
$network     = (string)($in['network'] ?? '');
$amount      = Http::sanitize($in['amount']       ?? '', 40);
$txRef       = Http::sanitize($in['tx_ref']       ?? '', 200);
$displayName = Http::sanitize($in['display_name'] ?? '', 80);
$note        = Http::sanitize($in['note']         ?? '', 500);

// Display name appears on a public wall, so strip URLs and zero-width chars
// that get used for impersonation tricks.
$displayName = preg_replace('#https?://\S+#i', '', $displayName);
$displayName = preg_replace('/[\x{200B}-\x{200F}\x{FEFF}]/u', '', $displayName);
$displayName = trim($displayName);

if (!in_array($method, ['upi', 'usdt', 'gumroad'], true)) {
    Http::jsonError(400, 'Invalid method.');
}
if ($method === 'usdt' && $network === '') {
    Http::jsonError(400, 'USDT donations need a network.');
}
if ($txRef === '' && $method !== 'gumroad') {
    Http::jsonError(400, 'Please share a transaction reference so we can verify.');
}

// Optional: the submitter may be logged in (nicer for tracking) or anonymous.
$userId = null;
$user = Auth::currentUser();
if ($user) $userId = $user['_id'];

// Rate-limit anonymous acknowledgements to prevent spam (3 per IP per hour)
if (!$userId) {
    $ip = Http::clientIp();
    if ($ip !== '') {
        $since = new UTCDateTime((time() - 3600) * 1000);
        $recent = Db::collection('donations')->countDocuments([
            'donor_user_id' => null,
            'ip'            => $ip,
            'created_at'    => ['$gte' => $since],
        ]);
        if ($recent >= 3) Http::jsonError(429, 'Too many submissions. Try again later.');
    }
}

$doc = [
    'donor_user_id' => $userId,
    'display_name'  => $displayName !== '' ? $displayName : 'Anonymous',
    'method'        => $method,
    'network'       => $network !== '' ? $network : null,
    'amount'        => $amount,
    'tx_ref'        => $txRef,
    'note'          => $note,
    'verified'      => false,
    'verified_by'   => null,
    'created_at'    => new UTCDateTime(),
    'ip'            => Http::clientIp(),
];

try {
    Db::collection('donations')->insertOne($doc);
} catch (MongoDB\Driver\Exception\BulkWriteException $e) {
    if (str_contains($e->getMessage(), 'duplicate key')) {
        Http::jsonError(409, 'This transaction reference has already been submitted.');
    }
    throw $e;
}
Http::jsonSuccess(['message' => "Thanks — we'll verify and add you to the wall."]);
