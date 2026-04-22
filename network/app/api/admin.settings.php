<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/settings.php';

$admin  = Auth::requireAdmin(true);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ---- Whitelist of settings we expose via this endpoint ----
// Keep the allowlist strict — no ad-hoc writes to arbitrary keys.
$stringKeys = ['upi_id', 'upi_qr', 'gumroad_url', 'tawk_id'];
$listKeys   = ['usdt_networks']; // array-valued
$allKeys    = array_merge($stringKeys, $listKeys);

if ($method === 'GET') {
    $out = [];
    foreach ($allKeys as $k) {
        $out[$k] = Settings::get($k, in_array($k, $listKeys, true) ? [] : '');
    }
    Http::jsonSuccess(['settings' => $out]);
}

// POST — save
Http::requirePost();
$in = Http::input();

foreach ($stringKeys as $k) {
    if (!array_key_exists($k, $in)) continue;
    $v = Http::sanitize((string)($in[$k] ?? ''), 500);
    Settings::set($k, $v, $admin['_id']);
}

// usdt_networks: validated list of rows
if (array_key_exists('usdt_networks', $in) && is_array($in['usdt_networks'])) {
    $clean = [];
    $validSlugs = ['erc20', 'trc20', 'bep20', 'polygon', 'arbitrum', 'solana', 'optimism', 'base', 'avalanche'];
    foreach ($in['usdt_networks'] as $row) {
        if (!is_array($row)) continue;
        $slug    = strtolower(Http::sanitize((string)($row['slug']    ?? ''), 30));
        $label   = Http::sanitize((string)($row['label']   ?? ''), 60);
        $address = Http::sanitize((string)($row['address'] ?? ''), 200);
        $qr      = Http::sanitize((string)($row['qr']      ?? ''), 300);
        if ($slug === '' || $address === '') continue;  // drop empty rows
        if (!in_array($slug, $validSlugs, true)) continue;
        $clean[] = [
            'slug'    => $slug,
            'label'   => $label !== '' ? $label : ucfirst($slug),
            'address' => $address,
            'qr'      => $qr,
        ];
    }
    Settings::set('usdt_networks', $clean, $admin['_id']);
}

Http::jsonSuccess();
