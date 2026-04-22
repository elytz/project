<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

$nextUrl = Auth::safeNext($_GET['next'] ?? null);

if (Auth::currentUser()) {
    header('Location: ' . $nextUrl);
    exit;
}

$pageTitle = 'Log In';
$pageDescription = 'Log in to Aana Network.';
$turnstileSite = Config::get('TURNSTILE_SITE_KEY', '');
include __DIR__ . '/partials/head.php';
?>
<?php include __DIR__ . '/partials/nav_public.php'; ?>

<?php if ($turnstileSite): ?>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<?php endif; ?>

<main class="flex-1 flex items-center justify-center px-4 py-12"
      x-data="loginForm()" x-init="init()">
  <div class="w-full max-w-md">
    <div class="text-center mb-8">
      <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Welcome back</h1>
      <p class="mt-2 text-gray-600">Sign in to continue.</p>
    </div>

    <form class="space-y-5 bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm"
          @submit.prevent="submit()">
      <div>
        <label class="field-label">Email</label>
        <input type="email" x-model="form.email" required class="field-input" placeholder="you@example.com" autofocus>
      </div>
      <div>
        <label class="field-label">Password</label>
        <input type="password" x-model="form.password" required class="field-input">
        <p class="mt-1.5 text-right text-sm">
          <a href="/app/forgot.php" class="text-brand hover:underline">Forgot password?</a>
        </p>
      </div>

      <?php if ($turnstileSite): ?>
        <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars($turnstileSite) ?>"
             data-callback="turnstileCallback" data-theme="light"></div>
      <?php endif; ?>

      <div x-show="error && !needsVerify" class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm" x-text="error"></div>

      <!-- Unverified-email state: offer a resend -->
      <div x-show="needsVerify"
           class="bg-amber-50 border border-amber-200 rounded-lg px-4 py-3 text-sm text-amber-900 space-y-2">
        <p>Your account exists but your email isn't verified yet.</p>
        <p x-show="resendSent" class="text-green-800">
          We just sent a new verification link to <span class="font-semibold" x-text="form.email"></span>. Check your inbox (and spam).
        </p>
        <div x-show="!resendSent">
          <button type="button" @click="resend()"
                  class="inline-flex items-center gap-2 text-amber-900 font-semibold underline decoration-dotted hover:text-amber-950"
                  :disabled="resendBusy"
                  x-text="resendBusy ? 'Sending…' : 'Send me a new verification email'"></button>
        </div>
      </div>

      <button type="submit" class="btn-brand w-full justify-center" :disabled="busy" x-text="busy ? 'Signing in…' : 'Sign in'"></button>

      <p class="text-center text-sm text-gray-600 pt-2">
        New here? <a href="/app/signup.php" class="text-brand font-semibold">Create an account</a>
      </p>
    </form>
  </div>
</main>

<script>
  let turnstileToken = '';
  function turnstileCallback(t) { turnstileToken = t; }

  function loginForm() {
    return {
      form: { email: '', password: '' },
      busy: false, error: '',
      needsVerify: false, resendBusy: false, resendSent: false,
      init() {},
      async submit() {
        this.error = '';
        this.needsVerify = false;
        this.resendSent = false;
        this.busy = true;
        try {
          const res = await fetch('/app/api/login.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...this.form, turnstile_token: turnstileToken }),
            credentials: 'same-origin',
          });
          const data = await res.json();
          if (!res.ok || !data.success) {
            if (data && data.needs_verification) {
              this.needsVerify = true;
              this.error = '';
              return;
            }
            throw new Error(data.error || 'Login failed');
          }
          window.location.href = <?= json_encode($nextUrl) ?>;
        } catch (e) {
          this.error = e.message;
        } finally {
          this.busy = false;
        }
      },
      async resend() {
        this.resendBusy = true;
        try {
          const res = await fetch('/app/api/resend-verify.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ email: this.form.email }),
          });
          await res.json();
          this.resendSent = true;
        } catch (e) {
          // Silent — the server always returns success for this endpoint
          this.resendSent = true;
        } finally {
          this.resendBusy = false;
        }
      },
    };
  }
</script>

</body>
</html>
