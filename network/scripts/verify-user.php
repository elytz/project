<?php

declare(strict_types=1);

/**
 * Dev helper — force-verify a user by email, without going through the
 * email-verification link. Useful when SMTP isn't configured or when
 * testing signup flows locally.
 *
 * Usage:
 *   php scripts/verify-user.php someone@example.com
 */

require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';

use MongoDB\BSON\UTCDateTime;

$email = strtolower(trim((string)($argv[1] ?? '')));
if ($email === '') {
    fwrite(STDERR, "Usage: php scripts/verify-user.php <email>\n");
    exit(1);
}

$user = Db::collection('users')->findOneAndUpdate(
    ['email' => $email],
    ['$set'  => ['is_verified' => true, 'verified_at' => new UTCDateTime()]],
    ['returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
);

if (!$user) {
    fwrite(STDERR, "No user found with email {$email}\n");
    exit(2);
}

echo "Verified: {$email} (id=" . (string)$user['_id'] . ")\n";
