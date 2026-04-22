<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

Http::requirePost();
$user = Auth::requireUser(true);

Auth::logoutEverywhere($user['_id']);
Auth::clearAuthCookie();
Http::jsonSuccess();
