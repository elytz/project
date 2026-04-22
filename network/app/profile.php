<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/http.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

$currentUser = Auth::requireUser();
$userIdStr   = trim((string)($_GET['u'] ?? ''));

// Resolve the profile server-side. Avoids any JS/Alpine dependency for core
// rendering; the page always shows SOMETHING even if JS fails to load.
$profile = null;
$profileError = '';
if ($userIdStr === '') {
    $profileError = 'No user specified.';
} else {
    try {
        $oid = new ObjectId($userIdStr);
    } catch (Throwable $e) {
        $profileError = 'Invalid profile link.';
    }
    if ($profileError === '') {
        $profile = Db::collection('users')->findOne(
            ['_id' => $oid, 'is_verified' => true, 'is_banned' => ['$ne' => true]],
            ['projection' => [
                'name' => 1, 'role' => 1, 'location' => 1,
                'what_you_do' => 1, 'what_i_solve' => 1, 'what_i_expect' => 1,
                'bio' => 1, 'interests' => 1, 'linkedin' => 1,
                'created_at' => 1, 'last_active_at' => 1,
            ]]
        );
        if (!$profile) $profileError = 'Member not found.';
    }
}

$isMe = $profile && (string)$profile['_id'] === (string)$currentUser['_id'];
$blockedByMe = false;
if ($profile && !$isMe) {
    $blockedByMe = (bool) Db::collection('user_blocks')->findOne([
        'blocker_id' => $currentUser['_id'],
        'blocked_id' => $profile['_id'],
    ]);
}

$pageTitle = $profile ? ($profile['name'] ?? 'Profile') : 'Profile';
$active    = 'directory';
include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/nav_app.php';

// ---- Pre-format values for the template ----
if ($profile) {
    $pName        = Http::escape((string)($profile['name'] ?? 'Member'));
    $pRole        = Http::escape((string)($profile['role'] ?? ''));
    $pCountry     = Http::escape((string)($profile['location']['country'] ?? ''));
    $pCity        = Http::escape((string)($profile['location']['city']    ?? ''));
    $pWhatYouDo   = Http::escape((string)($profile['what_you_do']   ?? ''));
    $pSolve       = Http::escape((string)($profile['what_i_solve']  ?? ''));
    $pExpect      = Http::escape((string)($profile['what_i_expect'] ?? ''));
    $pBio         = Http::escape((string)($profile['bio'] ?? ''));
    $pLinkedin    = (string)($profile['linkedin'] ?? '');
    $pInterests   = is_array($profile['interests'] ?? null) ? $profile['interests'] : [];
    $pJoinedAt    = ($profile['created_at'] instanceof UTCDateTime)
                      ? $profile['created_at']->toDateTime()->format('M Y')
                      : '';
    $pId          = (string)$profile['_id'];
    $pLocationStr = trim(implode(', ', array_filter([$pCity, $pCountry])));
}
?>

<main class="flex-1 px-4 py-8">
  <div class="max-w-3xl mx-auto">
    <a href="/app/directory.php" class="inline-flex items-center text-sm text-gray-500 hover:text-brand mb-4">
      <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
      Back to directory
    </a>

    <?php if ($profileError): ?>
      <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm">
        <?= Http::escape($profileError) ?>
      </div>
    <?php elseif ($profile): ?>
      <article class="bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm"
               x-data="profileActions(<?= json_encode(['id' => $pId, 'blocked' => $blockedByMe]) ?>)">
        <header class="flex items-start gap-5 flex-wrap">
          <!-- Letter avatar from the member's name — no Gravatar round-trip needed -->
          <div class="w-20 h-20 rounded-2xl bg-gradient-to-br from-brand to-brand-purple text-white flex items-center justify-center text-3xl font-bold flex-shrink-0">
            <?= Http::escape(mb_strtoupper(mb_substr($pName, 0, 1) ?: '·')) ?>
          </div>
          <div class="flex-1 min-w-0">
            <h1 class="text-2xl font-bold tracking-tight"><?= $pName ?></h1>
            <div class="mt-1 text-gray-500 text-sm flex items-center gap-2 flex-wrap">
              <?php if ($pRole): ?><span><?= $pRole ?></span><?php endif; ?>
              <?php if ($pLocationStr): ?><span class="text-gray-300">·</span><span><?= $pLocationStr ?></span><?php endif; ?>
              <?php if ($pJoinedAt): ?>
                <span class="text-gray-300">·</span>
                <span class="text-gray-400 text-xs">Joined <?= $pJoinedAt ?></span>
              <?php endif; ?>
            </div>

            <?php if ($pWhatYouDo): ?>
              <p class="mt-3 text-gray-700"><?= $pWhatYouDo ?></p>
            <?php endif; ?>

            <?php if ($pBio): ?>
              <p class="mt-3 text-gray-600 whitespace-pre-wrap"><?= $pBio ?></p>
            <?php endif; ?>

            <?php if ($pInterests): ?>
              <div class="mt-4 flex flex-wrap gap-2">
                <?php foreach ($pInterests as $tag): ?>
                  <span class="text-xs px-2.5 py-1 rounded-full bg-brand-bg text-brand font-medium">
                    <?= Http::escape((string)$tag) ?>
                  </span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </header>

        <?php if ($pSolve || $pExpect): ?>
          <div class="mt-6 grid gap-4 sm:grid-cols-2">
            <?php if ($pSolve): ?>
              <div class="bg-green-50 border border-green-200 rounded-xl p-4">
                <div class="text-xs font-semibold uppercase tracking-wide text-green-700 mb-1.5">Can solve</div>
                <p class="text-sm text-gray-800 whitespace-pre-wrap"><?= $pSolve ?></p>
              </div>
            <?php endif; ?>
            <?php if ($pExpect): ?>
              <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
                <div class="text-xs font-semibold uppercase tracking-wide text-blue-700 mb-1.5">Looking for</div>
                <p class="text-sm text-gray-800 whitespace-pre-wrap"><?= $pExpect ?></p>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($pLinkedin && filter_var($pLinkedin, FILTER_VALIDATE_URL)): ?>
          <a href="<?= Http::escape($pLinkedin) ?>" target="_blank" rel="noopener"
             class="mt-5 inline-flex items-center gap-2 text-sm text-brand hover:underline">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect x="2" y="9" width="4" height="12"/><circle cx="4" cy="4" r="2"/></svg>
            LinkedIn
          </a>
        <?php endif; ?>

        <?php if ($isMe): ?>
          <div class="mt-8 pt-6 border-t border-gray-100">
            <a href="/app/settings.php" class="btn-brand">Edit profile</a>
          </div>
        <?php else: ?>
          <div class="mt-8 pt-6 border-t border-gray-100 flex flex-wrap items-center gap-3">
            <a href="/app/dm.chat.php?with=<?= Http::escape($pId) ?>" class="btn-brand">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>
              Send message
            </a>
            <button type="button" @click="toggleBlock()"
                    class="px-5 py-2.5 rounded-full border text-sm font-medium"
                    :class="blocked ? 'border-brand text-brand hover:bg-brand-bg' : 'border-red-300 text-red-700 hover:bg-red-50'"
                    x-text="blocked ? 'Unblock' : 'Block'"></button>
          </div>
        <?php endif; ?>

        <p x-show="actionError" class="mt-4 text-sm text-red-700" x-text="actionError"></p>
      </article>
    <?php endif; ?>
  </div>
</main>

<script>
  function profileActions(init) {
    return {
      userId: init.id,
      blocked: !!init.blocked,
      actionError: '',
      async toggleBlock() {
        this.actionError = '';
        const action = this.blocked ? 'unblock' : 'block';
        try {
          const res = await fetch('/app/api/block.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ user_id: this.userId, action }),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Action failed');
          this.blocked = !!data.blocked;
        } catch (e) {
          this.actionError = e.message;
        }
      },
    };
  }
</script>

</body>
</html>
