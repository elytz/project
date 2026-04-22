<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

use MongoDB\BSON\UTCDateTime;

$token = $_GET['token'] ?? '';
$tokenValid = false;

if ($token) {
    $doc = Db::collection('email_tokens')->findOne(['token' => $token, 'purpose' => 'reset']);
    if ($doc) {
        $exp = $doc['expires_at'] ?? null;
        $expMs = $exp instanceof UTCDateTime ? $exp->toDateTime()->getTimestamp() : 0;
        $tokenValid = $expMs > time();
    }
}

$pageTitle = 'Reset password';
include __DIR__ . '/partials/head.php';
?>
<?php include __DIR__ . '/partials/nav_public.php'; ?>

<main class="flex-1 flex items-center justify-center px-4 py-12"
      x-data="resetForm()">
  <div class="w-full max-w-md">
    <?php if (!$tokenValid): ?>
      <div class="text-center">
        <h1 class="text-2xl font-bold">Invalid or expired link</h1>
        <p class="mt-3 text-gray-600">Please request a fresh reset link.</p>
        <a href="/app/forgot.php" class="btn-brand mt-6">Request new link</a>
      </div>
    <?php else: ?>
      <div class="text-center mb-8">
        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Choose a new password</h1>
      </div>
      <form class="space-y-5 bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm"
            @submit.prevent="submit()">
        <input type="hidden" x-bind:value="token" value="<?= htmlspecialchars($token) ?>">
        <div>
          <label class="field-label">New password</label>
          <input type="password" x-model="password" required minlength="8" class="field-input">
        </div>
        <div>
          <label class="field-label">Confirm password</label>
          <input type="password" x-model="confirm" required minlength="8" class="field-input">
        </div>
        <div x-show="error" class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm" x-text="error"></div>
        <button type="submit" class="btn-brand w-full justify-center" :disabled="busy" x-text="busy ? 'Saving…' : 'Save password'"></button>
      </form>
    <?php endif; ?>
  </div>
</main>

<script>
  function resetForm() {
    return {
      token: <?= json_encode($token) ?>,
      password: '', confirm: '', busy: false, error: '',
      async submit() {
        this.error = '';
        if (this.password !== this.confirm) { this.error = 'Passwords do not match'; return; }
        this.busy = true;
        try {
          const res = await fetch('/app/api/reset.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ token: this.token, password: this.password }),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Reset failed');
          window.location.href = '/app/feed.php';
        } catch (e) {
          this.error = e.message;
        } finally {
          this.busy = false;
        }
      },
    };
  }
</script>

</body>
</html>
