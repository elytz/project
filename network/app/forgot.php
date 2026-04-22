<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

if (Auth::currentUser()) { header('Location: /app/feed.php'); exit; }

$pageTitle = 'Forgot password';
include __DIR__ . '/partials/head.php';
?>
<?php include __DIR__ . '/partials/nav_public.php'; ?>

<main class="flex-1 flex items-center justify-center px-4 py-12"
      x-data="forgotForm()">
  <div class="w-full max-w-md">
    <div class="text-center mb-8">
      <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Reset your password</h1>
      <p class="mt-2 text-gray-600">We'll email you a reset link.</p>
    </div>

    <form class="space-y-5 bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm"
          @submit.prevent="submit()">
      <div>
        <label class="field-label">Email</label>
        <input type="email" x-model="email" required class="field-input" autofocus>
      </div>

      <div x-show="error" class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm" x-text="error"></div>
      <div x-show="sent" class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm">
        If an account exists for that email, a reset link is on its way.
      </div>

      <button type="submit" class="btn-brand w-full justify-center" :disabled="busy || sent" x-text="busy ? 'Sending…' : 'Send reset link'"></button>

      <p class="text-center text-sm text-gray-600 pt-2">
        Remember your password? <a href="/app/login.php" class="text-brand font-semibold">Log in</a>
      </p>
    </form>
  </div>
</main>

<script>
  function forgotForm() {
    return {
      email: '', busy: false, error: '', sent: false,
      async submit() {
        this.error = '';
        this.busy = true;
        try {
          const res = await fetch('/app/api/forgot.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email: this.email }),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Request failed');
          this.sent = true;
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
