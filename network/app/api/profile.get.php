<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

$me = Auth::requireUser(true);

$userIdStr = (string)($_GET['u'] ?? '');
if ($userIdStr === '') Http::jsonError(400, 'User id is required.');

try { $userId = new ObjectId($userIdStr); }
catch (Throwable $e) { Http::jsonError(400, 'Invalid user id.'); }

$user = Db::collection('users')->findOne(
    ['_id' => $userId, 'is_verified' => true, 'is_banned' => ['$ne' => true]],
    ['projection' => [
        'name' => 1, 'email' => 1, 'role' => 1, 'location' => 1,
        'what_you_do' => 1, 'what_i_solve' => 1, 'what_i_expect' => 1,
        'bio' => 1, 'interests' => 1, 'linkedin' => 1,
        'created_at' => 1, 'last_active_at' => 1,
    ]]
);
if (!$user) Http::jsonError(404, 'Member not found.');

// One round-trip — read both block edges (if any) at once.
$blocked = false;
$blockedByMe = false;
$cursor = Db::collection('user_blocks')->find([
    '$or' => [
        ['blocker_id' => $me['_id'],  'blocked_id' => $userId],
        ['blocker_id' => $userId,     'blocked_id' => $me['_id']],
    ],
]);
foreach ($cursor as $b) {
    $blocked = true;
    if ((string)$b['blocker_id'] === (string)$me['_id']) $blockedByMe = true;
}

Http::jsonSuccess([
    'profile' => [
        'id'            => (string)$user['_id'],
        'name'          => (string)($user['name'] ?? 'Member'),
        // email is intentionally NOT exposed publicly — we never share
        // members' personal contact details.
        'role'          => (string)($user['role'] ?? ''),
        'country'       => (string)($user['location']['country'] ?? ''),
        'city'          => (string)($user['location']['city']    ?? ''),
        'what_you_do'   => (string)($user['what_you_do']   ?? ''),
        'what_i_solve'  => (string)($user['what_i_solve']  ?? ''),
        'what_i_expect' => (string)($user['what_i_expect'] ?? ''),
        'bio'           => (string)($user['bio'] ?? ''),
        'interests'     => is_array($user['interests'] ?? null) ? $user['interests'] : [],
        'linkedin'      => (string)($user['linkedin'] ?? ''),
        'joined_at'     => ($user['created_at'] instanceof UTCDateTime)
                              ? $user['created_at']->toDateTime()->format('Y-m-d')
                              : null,
        'last_active'   => ($user['last_active_at'] instanceof UTCDateTime)
                              ? $user['last_active_at']->toDateTime()->format(DATE_ATOM)
                              : null,
        'is_me'         => (string)$user['_id'] === (string)$me['_id'],
        'blocked'       => $blocked,
        'blocked_by_me' => $blockedByMe,
    ],
]);
