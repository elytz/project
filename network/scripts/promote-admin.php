<?php

declare(strict_types=1);

/**
 * Dev helper — grant admin role to a user by email. Also bumps their
 * token_version so the change is picked up on next request without a
 * manual re-login.
 *
 * Usage:
 *   php scripts/promote-admin.php someone@example.com
 */

require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';

$email = strtolower(trim((string)($argv[1] ?? '')));
if ($email === '') {
    fwrite(STDERR, "Usage: php scripts/promote-admin.php <email>\n");
    exit(1);
}

$result = Db::collection('users')->updateOne(
    ['email' => $email],
    [
        '$set' => ['is_admin' => true],
        '$inc' => ['token_version' => 1],
    ]
);

if ($result->getMatchedCount() === 0) {
    fwrite(STDERR, "No user found with email {$email}\n");
    exit(2);
}

echo "Admin granted: {$email} (modified={$result->getModifiedCount()})\n";
