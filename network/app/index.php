<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

if (Auth::currentUser()) {
    header('Location: /app/feed.php');
} else {
    header('Location: /app/login.php');
}
exit;
