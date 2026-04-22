<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

// Already logged in? Send to feed.
if (Auth::currentUser()) {
    header('Location: /app/feed.php');
    exit;
}

$pageTitle = 'Sign Up';
$pageDescription = 'Join the Aana Network community.';
$turnstileSite = Config::get('TURNSTILE_SITE_KEY', '');
include __DIR__ . '/partials/head.php';
?>
<?php include __DIR__ . '/partials/nav_public.php'; ?>

<?php if ($turnstileSite): ?>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<?php endif; ?>

<main class="flex-1 flex items-center justify-center px-4 py-12"
      x-data="signupForm()" x-init="init()">
  <div class="w-full max-w-lg">
    <div class="text-center mb-8">
      <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Create your account</h1>
      <p class="mt-2 text-gray-600">Takes less than 60 seconds.</p>
    </div>

    <form class="space-y-5 bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm"
          @submit.prevent="submit()">
      <div>
        <label class="field-label">Name</label>
        <input type="text" x-model="form.name" required maxlength="80" class="field-input" placeholder="Your name">
      </div>

      <div>
        <label class="field-label">Email</label>
        <input type="email" x-model="form.email" required class="field-input" placeholder="you@example.com">
      </div>

      <div>
        <label class="field-label">Password</label>
        <input type="password" x-model="form.password" required minlength="8" class="field-input" placeholder="At least 8 characters">
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="field-label">Country</label>
          <input type="text" x-model="form.country" required maxlength="60" class="field-input" placeholder="India">
        </div>
        <div>
          <label class="field-label">City</label>
          <input type="text" x-model="form.city" required maxlength="60" class="field-input" placeholder="Chennai">
        </div>
      </div>

      <div>
        <label class="field-label">Role</label>
        <select x-model="form.role" required class="field-input">
          <option value="">Select your role…</option>
          <option>Founder</option>
          <option>Service Provider</option>
          <option>Investor</option>
          <option>Job Seeker</option>
          <option>Other</option>
        </select>
      </div>

      <div>
        <label class="field-label">What do you do?</label>
        <textarea x-model="form.what_you_do" required maxlength="120" rows="2" class="field-input"
                  placeholder="E.g. Mobile app developer based in Singapore"></textarea>
        <p class="mt-1 text-xs text-gray-500" x-text="120 - form.what_you_do.length + ' characters left'"></p>
      </div>

      <div>
        <label class="field-label">What can you solve? <span class="text-gray-400 text-xs">(optional)</span></label>
        <textarea x-model="form.what_i_solve" maxlength="240" rows="2" class="field-input"
                  placeholder="E.g. Build MVPs in 4 weeks, architect Postgres + Redis stacks"></textarea>
        <p class="mt-1 text-xs text-gray-500">What problems can you help other members with?</p>
      </div>

      <div>
        <label class="field-label">What are you looking for? <span class="text-gray-400 text-xs">(optional)</span></label>
        <textarea x-model="form.what_i_expect" maxlength="240" rows="2" class="field-input"
                  placeholder="E.g. Design co-founder, early customers, an angel investor"></textarea>
        <p class="mt-1 text-xs text-gray-500">What do you need from the community right now?</p>
      </div>

      <div>
        <label class="field-label">Interests <span class="text-gray-400 text-xs">(comma-separated)</span></label>
        <input type="text" x-model="form.interests" maxlength="200" class="field-input"
               placeholder="mobile apps, AI, fintech, Web3">
      </div>

      <div>
        <label class="field-label">LinkedIn URL <span class="text-gray-400 text-xs">(optional)</span></label>
        <input type="url" x-model="form.linkedin" class="field-input" placeholder="https://linkedin.com/in/you">
      </div>

      <?php if ($turnstileSite): ?>
        <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars($turnstileSite) ?>"
             data-callback="turnstileCallback" data-theme="light"></div>
      <?php endif; ?>

      <div x-show="error" class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm" x-text="error"></div>
      <div x-show="success" class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm">
        You're registered. We sent a verification email to <span class="font-semibold" x-text="form.email"></span>.
        Click the link inside to activate your account.
      </div>

      <button type="submit" class="btn-brand w-full justify-center" :disabled="busy || success" x-text="busy ? 'Creating account…' : 'Create account'"></button>

      <p class="text-xs text-gray-500 text-center">
        By signing up, you agree to our
        <a href="/terms.html" class="underline hover:text-brand">Terms</a> &amp;
        <a href="/privacy.html" class="underline hover:text-brand">Privacy Policy</a>.
      </p>

      <p class="text-center text-sm text-gray-600 pt-2">
        Already have an account? <a href="/app/login.php" class="text-brand font-semibold">Log in</a>
      </p>
    </form>
  </div>
</main>

<script>
  let turnstileToken = '';
  function turnstileCallback(t) { turnstileToken = t; }

  function signupForm() {
    return {
      form: { name:'', email:'', password:'', country:'', city:'', role:'', what_you_do:'', what_i_solve:'', what_i_expect:'', interests:'', linkedin:'' },
      busy: false, error: '', success: false,
      init() {},
      async submit() {
        this.error = '';
        this.busy = true;
        try {
          const payload = { ...this.form, turnstile_token: turnstileToken };
          const res = await fetch('/app/api/signup.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Signup failed');
          this.success = true;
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
