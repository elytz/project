<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/pusher.php';
require_once __DIR__ . '/../../lib/cache.php';
require_once __DIR__ . '/../../lib/tag_matcher.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$user = Auth::requireUser(true);
$in = Http::input();

$messageId = (string)($in['message_id'] ?? '');
$emoji     = (string)($in['emoji']      ?? '');

$allowed = ['❤️', '🙏', '💡', '🔥'];
if (!in_array($emoji, $allowed, true)) Http::jsonError(400, 'Invalid reaction.');
if (!$messageId) Http::jsonError(400, 'message_id is required.');

try {
    $oid = new ObjectId($messageId);
} catch (Throwable $e) {
    Http::jsonError(400, 'Invalid message id.');
}

$messages = Db::collection('messages');
$message = $messages->findOne(['_id' => $oid]);
if (!$message) Http::jsonError(404, 'Message not found.');
// Reactions only allowed on visible/approved messages
if (!in_array($message['status'] ?? '', ['approved', 'approved_with_hold'], true)) {
    Http::jsonError(403, 'Cannot react to this message.');
}

$reactions = $message['reactions'] ?? [];
if (!is_array($reactions)) $reactions = [];
$list = $reactions[$emoji] ?? [];
$userIdStr = (string)$user['_id'];
$listStr = array_map('strval', is_array($list) ? $list : []);

$wasReacting = in_array($userIdStr, $listStr, true);
if ($wasReacting) {
    // Toggle off
    $listStr = array_values(array_filter($listStr, fn($u) => $u !== $userIdStr));
} else {
    $listStr[] = $userIdStr;
}

if ($listStr) {
    $reactions[$emoji] = $listStr;
} else {
    unset($reactions[$emoji]);
}

$messages->updateOne(
    ['_id' => $oid],
    ['$set' => ['reactions' => empty($reactions) ? new stdClass() : $reactions, 'updated_at' => new UTCDateTime()]]
);

// Cached feed slice contains embedded reaction counts — stale after this write.
Cache::delete('feed:group:approved:v1');

// Implicit personalization: when the user starts reacting (not toggling off),
// nudge their tag affinity for each of the post's tags. Quietly fails if the
// post has no tags yet.
if (!$wasReacting && !empty($message['tags']) && is_array($message['tags'])) {
    try {
        TagMatcher::bumpAffinity($user['_id'], $message['tags']);
    } catch (Throwable $e) {
        error_log('[react] affinity bump failed: ' . $e->getMessage());
    }
}

$count = count($listStr);
Realtime::trigger('public-group', 'message:reacted', [
    'id'     => $messageId,
    'emoji'  => $emoji,
    'count'  => $count,
    'by'     => $userIdStr,
    'added'  => in_array($userIdStr, $listStr, true),
]);

Http::jsonSuccess(['count' => $count, 'mine' => in_array($userIdStr, $listStr, true)]);
