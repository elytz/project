<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

use MongoDB\BSON\UTCDateTime;

$token = $_GET['token'] ?? '';
$state = 'invalid';
$user = null;

if ($token) {
    $tokenDoc = Db::collection('email_tokens')->findOne([
        'token'   => $token,
        'purpose' => 'verify',
    ]);

    if ($tokenDoc) {
        $expiresAt = $tokenDoc['expires_at'] ?? null;
        $expiresMs = $expiresAt instanceof UTCDateTime ? $expiresAt->toDateTime()->getTimestamp() : 0;
        if ($expiresMs > time()) {
            $user = Db::collection('users')->findOneAndUpdate(
                ['_id' => $tokenDoc['user_id']],
                ['$set' => ['is_verified' => true, 'verified_at' => new UTCDateTime()]],
                ['returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
            );
            Db::collection('email_tokens')->deleteOne(['_id' => $tokenDoc['_id']]);
            if ($user) {
                Auth::setAuthCookie(Auth::issueJwt($user));
                $state = 'ok';
            }
        } else {
            $state = 'expired';
        }
    }
}

$pageTitle = 'Verify email';
include __DIR__ . '/partials/head.php';
?>
<?php include __DIR__ . '/partials/nav_public.php'; ?>

<main class="flex-1 flex items-center justify-center px-4 py-16">
  <div class="w-full max-w-md text-center">
    <?php if ($state === 'ok'): ?>
      <div class="w-16 h-16 bg-gradient-to-br from-brand to-brand-purple rounded-full flex items-center justify-center mx-auto mb-6">
        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
      </div>
      <h1 class="text-2xl font-bold">Email confirmed</h1>
      <p class="mt-3 text-gray-600">You're all set. Welcome to Aana Network.</p>
      <a href="/app/feed.php" class="btn-brand mt-6">Go to your feed</a>
    <?php elseif ($state === 'expired'): ?>
      <h1 class="text-2xl font-bold">Link expired</h1>
      <p class="mt-3 text-gray-600">Verification links are valid for 24 hours. Go to login, try signing in, and you'll see a "Send me a new verification email" option.</p>
      <a href="/app/login.php" class="btn-brand mt-6">Go to login</a>
    <?php else: ?>
      <h1 class="text-2xl font-bold">Invalid link</h1>
      <p class="mt-3 text-gray-600">We couldn't verify that token. Try signing up again or contact support.</p>
      <a href="/app/signup.php" class="btn-brand mt-6">Sign up</a>
    <?php endif; ?>
  </div>
</main>

</body>
</html>
