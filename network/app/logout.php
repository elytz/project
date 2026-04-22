<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

Auth::clearAuthCookie();
header('Location: /');
exit;
