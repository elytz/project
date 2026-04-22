<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/settings.php';

use MongoDB\BSON\UTCDateTime;

/**
 * Public — returns donation addresses and recent verified donations.
 * No auth required (the addresses are meant to be shared).
 *
 * Values come from the admin-editable `settings` collection first
 * (via Settings::get), and fall back to .env for legacy compatibility.
 */

// UPI
$upiId = (string) Settings::get('upi_id', '');
$upiQr = (string) Settings::get('upi_qr', '');

// USDT networks — admin-configurable list.
// Fallback: if admin hasn't set up the list yet, try the legacy per-network
// .env keys (USDT_ERC20_ADDR / _QR, etc.) so early deploys still work.
$networks = Settings::get('usdt_networks', null);
if (!is_array($networks) || empty($networks)) {
    $networks = [];
    $envMap = [
        'erc20'    => ['Ethereum (ERC20)',  'USDT_ERC20'],
        'trc20'    => ['Tron (TRC20)',      'USDT_TRC20'],
        'bep20'    => ['BNB Chain (BEP20)', 'USDT_BEP20'],
        'polygon'  => ['Polygon',           'USDT_POLYGON'],
        'arbitrum' => ['Arbitrum',          'USDT_ARBITRUM'],
    ];
    foreach ($envMap as $slug => [$label, $prefix]) {
        $addr = (string) Config::get($prefix . '_ADDR', '');
        $qr   = (string) Config::get($prefix . '_QR',   '');
        if ($addr !== '') {
            $networks[] = ['slug' => $slug, 'label' => $label, 'address' => $addr, 'qr' => $qr];
        }
    }
}

$gumroad = (string) Settings::get('gumroad_url', '');

// Thank-you wall — last 20 verified donations (anonymised if requested)
$wall = [];
try {
    $cursor = Db::collection('donations')->find(
        ['verified' => true],
        ['sort' => ['created_at' => -1], 'limit' => 20]
    );
    foreach ($cursor as $d) {
        $wall[] = [
            'name'    => (string)($d['display_name'] ?? 'Anonymous'),
            'method'  => (string)($d['method']  ?? ''),
            'network' => (string)($d['network'] ?? ''),
            'at'      => ($d['created_at'] instanceof UTCDateTime)
                            ? $d['created_at']->toDateTime()->format('Y-m-d')
                            : null,
        ];
    }
} catch (Throwable $e) { /* noop */ }

Http::jsonSuccess([
    'upi'      => ['enabled' => $upiId !== '', 'id' => $upiId, 'qr' => $upiQr],
    'usdt'     => ['enabled' => !empty($networks), 'networks' => array_values($networks)],
    'gumroad'  => ['enabled' => $gumroad !== '', 'url' => $gumroad],
    'wall'     => $wall,
]);
