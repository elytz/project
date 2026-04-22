<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

Auth::requireUser(true);

Http::jsonSuccess([
    'public_key' => (string)Config::get('VAPID_PUBLIC_KEY', ''),
]);
