<?php

/**
 * Local smoke check — no DB, no network, no real credentials required.
 *
 * Run from the project root:
 *   php smoke-check.php
 *
 * It confirms:
 *   - Required PHP extensions are available
 *   - Composer dependencies are installed
 *   - All lib/ classes load cleanly
 *   - All app/ + workers/ PHP files parse
 *   - .env.example is readable
 *
 * It does NOT connect to MongoDB, Pusher, Resend, Turnstile, or Ollama.
 * For a full integration test, fill in .env and run:
 *   php -S localhost:8080
 */

declare(strict_types=1);

$errors = [];
$ok     = [];

// 1. PHP version
if (PHP_VERSION_ID < 80000) {
    $errors[] = 'PHP 8.0+ required; found ' . PHP_VERSION;
} else {
    $ok[] = 'PHP ' . PHP_VERSION;
}

// 2. Required extensions
$need = ['mongodb', 'curl', 'openssl', 'json', 'mbstring'];
foreach ($need as $ext) {
    if (!extension_loaded($ext)) {
        $errors[] = "PHP extension missing: {$ext}";
    } else {
        $ok[] = "extension: {$ext}";
    }
}

// 3. Composer vendor present
$autoload = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    $errors[] = 'vendor/ missing — run: composer install';
} else {
    require $autoload;
    $ok[] = 'composer vendor loaded';
}

// 4. Lib classes load
if (file_exists($autoload)) {
    foreach (['config.php', 'db.php', 'auth.php', 'http.php', 'mail.php', 'turnstile.php', 'pusher.php', 'ollama.php', 'push.php'] as $f) {
        $path = __DIR__ . '/lib/' . $f;
        try {
            require_once $path;
            $ok[] = "loaded lib/{$f}";
        } catch (Throwable $e) {
            $errors[] = "load fail lib/{$f}: " . $e->getMessage();
        }
    }
}

// 5. Syntax check every PHP file in app/ and workers/
$roots = ['app', 'workers'];
foreach ($roots as $root) {
    $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/' . $root, RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($rii as $file) {
        if ($file->getExtension() !== 'php') continue;
        $path = $file->getPathname();
        $out = shell_exec('php -l ' . escapeshellarg($path) . ' 2>&1');
        if (str_contains((string)$out, 'No syntax errors detected')) {
            // quiet
        } else {
            $errors[] = 'syntax: ' . $path . ' → ' . trim((string)$out);
        }
    }
}

// 6. .env.example readable
if (!is_readable(__DIR__ . '/.env.example')) {
    $errors[] = '.env.example not readable';
} else {
    $ok[] = '.env.example ok';
}

// --- Report ---
echo PHP_EOL;
echo "✔ PASSED  " . count($ok)     . ' checks' . PHP_EOL;
echo "✗ FAILED  " . count($errors) . ' checks' . PHP_EOL;
echo PHP_EOL;

if ($errors) {
    echo "Failures:" . PHP_EOL;
    foreach ($errors as $e) echo "  - {$e}" . PHP_EOL;
    exit(1);
}

echo "OK. Next steps:" . PHP_EOL;
echo "  1. cp .env.example .env  (edit values)" . PHP_EOL;
echo "  2. MongoDB: local or Atlas free tier" . PHP_EOL;
echo "  3. php -r \"require 'lib/db.php'; Db::ensureIndexes();\"" . PHP_EOL;
echo "  4. php workers/seed-rules.php" . PHP_EOL;
echo "  5. php -S localhost:8080   (open http://localhost:8080)" . PHP_EOL;
exit(0);
