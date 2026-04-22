<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/cache.php';

use MongoDB\BSON\UTCDateTime;

/**
 * GDPR self-service account deletion.
 *
 * Requires the user to type their own email address as confirmation — same
 * pattern GitHub and Slack use. Cascades across every collection that stores
 * user-attributable data; posts are anonymized rather than deleted so threads
 * stay coherent.
 */

Http::requirePost();
$me = Auth::requireUser(true);
$in = Http::input();

$confirmEmail = strtolower(trim((string)($in['confirm_email'] ?? '')));
if ($confirmEmail !== strtolower((string)($me['email'] ?? ''))) {
    Http::jsonError(400, 'Type your email address exactly to confirm deletion.');
}

$uid = $me['_id'];
$uidStr = (string)$uid;

// ---- 1. Anonymize public messages (keep text so threads stay coherent) ------
Db::collection('messages')->updateMany(
    ['user_id' => $uid],
    ['$set' => [
        'user_name' => '[deleted member]',
        'user_role' => '',
        'updated_at' => new UTCDateTime(),
    ]]
);

// ---- 2. Delete DMs both sides ------------------------------------------------
$myConvos = [];
foreach (Db::collection('dms')->find(['participants' => $uid], ['projection' => ['_id' => 1]]) as $c) {
    $myConvos[] = $c['_id'];
}
if ($myConvos) {
    Db::collection('dm_messages')->deleteMany(['conversation_id' => ['$in' => $myConvos]]);
    Db::collection('dms')->deleteMany(['_id' => ['$in' => $myConvos]]);
}

// ---- 3. Blocks I made or I'm the subject of ---------------------------------
Db::collection('user_blocks')->deleteMany([
    '$or' => [['blocker_id' => $uid], ['blocked_id' => $uid]],
]);

// ---- 4. Interest matches routed to me (my feed) ------------------------------
Db::collection('user_matches')->deleteMany(['user_id' => $uid]);

// ---- 5. Reports I filed (keep reports filed against me as evidence) ---------
Db::collection('reports')->deleteMany(['reporter_id' => $uid]);

// ---- 6. Feedback I wrote ----------------------------------------------------
Db::collection('feedback')->deleteMany(['user_id' => $uid]);

// ---- 7. Push subscriptions --------------------------------------------------
Db::collection('push_subscriptions')->deleteMany(['user_id' => $uid]);

// ---- 8. Email verification / reset tokens -----------------------------------
Db::collection('email_tokens')->deleteMany(['user_id' => $uid]);

// ---- 9. Audit log for the deletion itself (required for GDPR compliance) ----
Db::collection('audit_logs')->insertOne([
    'actor_id'   => $uid,
    'action'     => 'user:self_delete',
    'target'     => $uid,
    'created_at' => new UTCDateTime(),
]);

// ---- 10. Finally, the user document -----------------------------------------
Db::collection('users')->deleteOne(['_id' => $uid]);

// Clear the feed cache since messages were just anonymized.
Cache::delete('feed:group:approved:v1');
Cache::delete('user:' . $uidStr . ':blocks:v1');

Auth::clearAuthCookie();

Http::jsonSuccess(['message' => 'Your account has been deleted.']);
