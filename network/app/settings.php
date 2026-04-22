<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = Auth::requireUser();

$pageTitle = 'Settings';
$active = 'settings';
include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/nav_app.php';

$interestsStr = htmlspecialchars(implode(', ', $currentUser['interests'] ?? []));
$loc = $currentUser['location'] ?? ['country' => '', 'city' => ''];
?>

<main class="flex-1 px-4 py-8">
  <div class="max-w-3xl mx-auto">
    <div class="mb-8">
      <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Settings</h1>
      <p class="mt-1 text-gray-600">Update your profile, interests, and preferences.</p>
    </div>

    <!-- Profile -->
    <section class="bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm mb-6"
             x-data="profileForm()">
      <h2 class="text-lg font-semibold mb-6">Profile</h2>
      <form class="space-y-5" @submit.prevent="save()">
        <div>
          <label class="field-label">Name</label>
          <input type="text" x-model="form.name" required maxlength="80" class="field-input">
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="field-label">Country</label>
            <input type="text" x-model="form.country" required maxlength="60" class="field-input">
          </div>
          <div>
            <label class="field-label">City</label>
            <input type="text" x-model="form.city" required maxlength="60" class="field-input">
          </div>
        </div>
        <div>
          <label class="field-label">Role</label>
          <select x-model="form.role" class="field-input">
            <option>Founder</option>
            <option>Service Provider</option>
            <option>Investor</option>
            <option>Job Seeker</option>
            <option>Other</option>
          </select>
        </div>
        <div>
          <label class="field-label">What do you do?</label>
          <textarea x-model="form.what_you_do" required maxlength="120" rows="2" class="field-input"></textarea>
        </div>
        <div>
          <label class="field-label">What can you solve?</label>
          <textarea x-model="form.what_i_solve" maxlength="240" rows="2" class="field-input"
                    placeholder="Problems you can help other members with"></textarea>
        </div>
        <div>
          <label class="field-label">What are you looking for?</label>
          <textarea x-model="form.what_i_expect" maxlength="240" rows="2" class="field-input"
                    placeholder="What you need from the community right now"></textarea>
        </div>
        <div>
          <label class="field-label">Bio <span class="text-gray-400 text-xs">(optional, 280 chars)</span></label>
          <textarea x-model="form.bio" maxlength="280" rows="3" class="field-input"></textarea>
        </div>
        <div>
          <label class="field-label">Interests <span class="text-gray-400 text-xs">(comma-separated)</span></label>
          <input type="text" x-model="form.interests" maxlength="400" class="field-input">
          <p class="mt-1 text-xs text-gray-500">These drive the posts we surface in your "My Leads" feed.</p>
        </div>
        <div>
          <label class="field-label">LinkedIn URL</label>
          <input type="url" x-model="form.linkedin" class="field-input">
        </div>
        <div x-show="error" class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm" x-text="error"></div>
        <div x-show="saved" class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm">Saved.</div>
        <div class="pt-2">
          <button type="submit" class="btn-brand" :disabled="busy" x-text="busy ? 'Saving…' : 'Save changes'"></button>
        </div>
      </form>
    </section>

    <!-- Password -->
    <section class="bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm mb-6"
             x-data="passwordForm()">
      <h2 class="text-lg font-semibold mb-6">Change password</h2>
      <form class="space-y-4" @submit.prevent="save()">
        <div>
          <label class="field-label">Current password</label>
          <input type="password" x-model="current" required class="field-input">
        </div>
        <div>
          <label class="field-label">New password</label>
          <input type="password" x-model="next" required minlength="8" class="field-input">
        </div>
        <div x-show="error" class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm" x-text="error"></div>
        <div x-show="saved" class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm">Password changed. All other sessions signed out.</div>
        <div class="pt-2">
          <button type="submit" class="btn-brand" :disabled="busy" x-text="busy ? 'Saving…' : 'Change password'"></button>
        </div>
      </form>
    </section>

    <!-- Notifications -->
    <section class="bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm mb-6"
             x-data="notifyForm()" x-init="init()">
      <h2 class="text-lg font-semibold mb-4">Notifications</h2>
      <p class="text-sm text-gray-600 mb-5">
        Get a native-style alert when someone DMs you or a high-match lead appears — even when the app is closed.
      </p>

      <div x-show="status === 'unsupported'" class="text-sm text-gray-500">
        Your browser doesn't support push notifications.
      </div>
      <div x-show="status === 'denied'" class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-3">
        You blocked notifications in your browser. Clear the site permissions to enable them again.
      </div>

      <div class="space-y-3" x-show="status === 'not-subscribed' || status === 'no-sw'">
        <button @click="enable()" class="btn-brand" :disabled="busy" x-text="busy ? 'Enabling…' : 'Enable push notifications'"></button>
        <div x-show="error" class="text-sm text-red-700" x-text="error"></div>
      </div>

      <div class="space-y-4" x-show="status === 'subscribed'">
        <label class="flex items-center gap-3 text-sm">
          <input type="checkbox" x-model="prefs.dm" @change="save()" class="w-4 h-4 accent-blue-600">
          <span>Direct messages</span>
        </label>
        <label class="flex items-center gap-3 text-sm">
          <input type="checkbox" x-model="prefs.leads" @change="save()" class="w-4 h-4 accent-blue-600">
          <span>High-match leads</span>
        </label>
        <div class="pt-3 flex flex-wrap gap-3">
          <button @click="disable()" class="px-4 py-2 rounded-full border border-red-300 text-red-700 hover:bg-red-50 text-sm font-medium" :disabled="busy">
            Turn off push on this device
          </button>
          <span x-show="savedAt" class="text-xs text-gray-400 self-center">Saved</span>
        </div>
      </div>

      <div class="mt-6 pt-5 border-t border-gray-100">
        <h3 class="text-sm font-semibold mb-2">Install as an app</h3>
        <p class="text-sm text-gray-600 mb-3">Add Aana Network to your home screen so it opens like a native app.</p>
        <button @click="installApp()" x-show="canInstall"
                class="px-5 py-2.5 rounded-full border border-brand text-brand hover:bg-brand-bg text-sm font-medium">
          Install app
        </button>
        <p x-show="!canInstall" class="text-xs text-gray-500">
          On iPhone: tap Share → "Add to Home Screen". On Android: the install option appears in your browser menu or returns here after a couple of visits.
        </p>
      </div>
    </section>

    <!-- Feedback -->
    <section class="bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm mb-6"
             x-data="feedbackForm()">
      <h2 class="text-lg font-semibold mb-2">Report a bug or request a feature</h2>
      <p class="text-sm text-gray-600 mb-4">
        Found something broken? Got an idea for what would make this better?
        A line or two here lands straight in the admin's inbox — we read every single one.
      </p>

      <template x-if="!open && !sent">
        <button type="button" @click="open = true" class="btn-brand text-sm py-2.5 px-5">
          Send feedback
        </button>
      </template>

      <template x-if="open && !sent">
        <form class="space-y-4 mt-2" @submit.prevent="submit()">
          <div class="flex gap-2 flex-wrap">
            <template x-for="t in types" :key="t.id">
              <button type="button" @click="form.type = t.id"
                      class="px-3 py-1.5 rounded-full text-sm border font-medium transition"
                      :class="form.type === t.id ? 'bg-brand text-white border-brand' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                      x-text="t.label"></button>
            </template>
          </div>
          <div>
            <label class="field-label">Subject</label>
            <input type="text" x-model="form.subject" required maxlength="160"
                   class="field-input" placeholder="One-line summary">
          </div>
          <div>
            <label class="field-label">Details</label>
            <textarea x-model="form.message" required maxlength="4000" rows="4" class="field-input"
                      placeholder="Steps to reproduce, what you expected, what actually happened — or describe the feature you'd like."></textarea>
          </div>
          <div x-show="error" class="text-sm text-red-700" x-text="error"></div>
          <div class="flex items-center gap-3 pt-1">
            <button type="submit" class="btn-brand text-sm py-2.5 px-5" :disabled="busy"
                    x-text="busy ? 'Sending…' : 'Submit'"></button>
            <button type="button" @click="open = false; error = ''"
                    class="text-sm text-gray-600 hover:text-gray-900">Cancel</button>
          </div>
        </form>
      </template>

      <div x-show="sent" class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm">
        Thanks — we got it.
      </div>
    </section>

    <!-- Donate -->
    <section class="bg-gradient-to-br from-blue-50 to-purple-50 border border-blue-200 rounded-2xl p-6 sm:p-8 mb-6">
      <h2 class="text-lg font-semibold mb-2">Donate to Aana Network</h2>
      <p class="text-sm text-gray-700 mb-4">
        Aana Network is free to join. If it has helped you, consider a one-time donation —
        UPI, USDT (any network), or Gumroad. Zero fees, 100% goes to keeping the servers
        and AI moderator running.
      </p>
      <a href="/donate.html" class="btn-brand text-sm py-2.5 px-5">Open donate page →</a>
    </section>

    <!-- Session -->
    <section class="bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm mb-6">
      <h2 class="text-lg font-semibold mb-4">Session</h2>
      <p class="text-sm text-gray-600 mb-4">Signed in as <span class="font-medium text-gray-900"><?= htmlspecialchars($currentUser['email']) ?></span>.</p>
      <div class="flex flex-wrap gap-3">
        <a href="/app/logout.php" class="px-5 py-2.5 rounded-full border border-gray-300 text-gray-700 hover:bg-gray-50 text-sm font-medium">
          Log out this device
        </a>
        <button class="px-5 py-2.5 rounded-full border border-red-300 text-red-700 hover:bg-red-50 text-sm font-medium"
                onclick="logoutEverywhere()">
          Log out everywhere
        </button>
      </div>
    </section>

    <!-- Privacy & data -->
    <section class="bg-white border border-gray-200 rounded-2xl p-6 sm:p-8 shadow-sm"
             x-data="privacyData()">
      <h2 class="text-lg font-semibold mb-2">Privacy &amp; data</h2>
      <p class="text-sm text-gray-600 mb-5">
        Under GDPR and similar laws, you can download a copy of your data or delete
        your account at any time.
      </p>

      <div class="space-y-4">
        <div class="flex items-start justify-between gap-4 flex-wrap">
          <div>
            <div class="font-medium text-gray-900">Download my data</div>
            <p class="text-sm text-gray-600 mt-0.5">A JSON file with your profile, posts, DMs you sent, blocks, and matches.</p>
          </div>
          <a href="/app/api/user.export.php" download
             class="px-5 py-2.5 rounded-full border border-gray-300 text-gray-700 hover:bg-gray-50 text-sm font-medium whitespace-nowrap">
            Download
          </a>
        </div>

        <hr class="border-gray-100">

        <div class="flex items-start justify-between gap-4 flex-wrap">
          <div>
            <div class="font-medium text-red-700">Delete my account</div>
            <p class="text-sm text-gray-600 mt-0.5">
              Permanent. DMs are deleted on both sides. Your posts stay visible but are shown as from "[deleted member]".
            </p>
          </div>
          <button @click="open = true"
                  class="px-5 py-2.5 rounded-full border border-red-300 text-red-700 hover:bg-red-50 text-sm font-medium whitespace-nowrap">
            Delete account…
          </button>
        </div>
      </div>

      <!-- Confirmation modal -->
      <div x-show="open" x-transition.opacity
           class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4"
           style="display:none;" @click.self="open = false">
        <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6">
          <h3 class="text-lg font-semibold text-red-700">Delete account</h3>
          <p class="mt-2 text-sm text-gray-700">
            This cannot be undone. To confirm, type your email address:
            <span class="font-semibold"><?= htmlspecialchars($currentUser['email']) ?></span>
          </p>
          <input type="email" x-model="confirmEmail"
                 placeholder="<?= htmlspecialchars($currentUser['email']) ?>"
                 class="field-input mt-4" autocomplete="off">
          <div x-show="error" class="mt-2 text-sm text-red-700" x-text="error"></div>
          <div class="mt-5 flex justify-end gap-3">
            <button @click="open = false; error = ''"
                    class="px-4 py-2 rounded-full border border-gray-300 text-gray-700 hover:bg-gray-50 text-sm font-medium">
              Cancel
            </button>
            <button @click="submit()" :disabled="busy || !confirmEmail"
                    class="px-5 py-2 rounded-full bg-red-600 text-white text-sm font-medium hover:bg-red-700 disabled:opacity-50"
                    x-text="busy ? 'Deleting…' : 'Delete my account'"></button>
          </div>
        </div>
      </div>
    </section>

  </div>
</main>

<script>
  const userSeed = <?= json_encode([
      'name'           => $currentUser['name'] ?? '',
      'country'        => $loc['country'] ?? '',
      'city'           => $loc['city'] ?? '',
      'role'           => $currentUser['role'] ?? 'Founder',
      'what_you_do'    => $currentUser['what_you_do']   ?? '',
      'what_i_solve'   => $currentUser['what_i_solve']  ?? '',
      'what_i_expect'  => $currentUser['what_i_expect'] ?? '',
      'bio'            => $currentUser['bio'] ?? '',
      'interests'      => implode(', ', $currentUser['interests'] ?? []),
      'linkedin'       => $currentUser['linkedin'] ?? '',
  ]) ?>;

  function profileForm() {
    return {
      form: { ...userSeed },
      busy: false, saved: false, error: '',
      async save() {
        this.error = ''; this.saved = false; this.busy = true;
        try {
          const res = await fetch('/app/api/profile.update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(this.form),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Save failed');
          this.saved = true;
        } catch (e) {
          this.error = e.message;
        } finally {
          this.busy = false;
        }
      },
    };
  }

  function passwordForm() {
    return {
      current: '', next: '', busy: false, saved: false, error: '',
      async save() {
        this.error = ''; this.saved = false; this.busy = true;
        try {
          const res = await fetch('/app/api/password.change.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ current: this.current, next: this.next }),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Change failed');
          this.saved = true; this.current = ''; this.next = '';
        } catch (e) {
          this.error = e.message;
        } finally {
          this.busy = false;
        }
      },
    };
  }

  async function logoutEverywhere() {
    if (!confirm('This will sign out all your devices. Continue?')) return;
    const res = await fetch('/app/api/logout-all.php', { method: 'POST' });
    const data = await res.json();
    if (data.success) window.location.href = '/app/login.php';
  }

  function privacyData() {
    return {
      open: false, confirmEmail: '', busy: false, error: '',
      async submit() {
        this.error = ''; this.busy = true;
        try {
          const res = await fetch('/app/api/user.delete.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ confirm_email: this.confirmEmail }),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Delete failed');
          window.location.href = '/?deleted=1';
        } catch (e) {
          this.error = e.message;
        } finally {
          this.busy = false;
        }
      },
    };
  }

  const notifySeed = <?= json_encode([
      'dm'           => (bool)($currentUser['notify']['dm']           ?? true),
      'leads'        => (bool)($currentUser['notify']['leads']        ?? true),
      'push_enabled' => (bool)($currentUser['notify']['push_enabled'] ?? true),
  ]) ?>;

  function notifyForm() {
    return {
      status: 'unknown', prefs: { ...notifySeed },
      busy: false, error: '', savedAt: null, canInstall: false,

      async init() {
        this.canInstall = window.Aana && window.Aana.canInstall && window.Aana.canInstall();
        window.addEventListener('an:install-available', () => this.canInstall = true);
        this.status = window.Aana ? await window.Aana.pushStatus() : 'unsupported';
      },

      async enable() {
        this.error = ''; this.busy = true;
        try {
          await window.Aana.enablePush();
          this.status = 'subscribed';
          await this.save();
        } catch (e) { this.error = e.message; }
        finally { this.busy = false; }
      },
      async disable() {
        this.busy = true;
        try {
          await window.Aana.disablePush();
          this.status = 'not-subscribed';
        } catch (e) { /* ignore */ }
        finally { this.busy = false; }
      },
      async save() {
        try {
          await fetch('/app/api/notify.update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ push_enabled: true, dm: this.prefs.dm, leads: this.prefs.leads }),
          });
          this.savedAt = Date.now();
          setTimeout(() => this.savedAt = null, 2000);
        } catch (e) { /* ignore */ }
      },

      async installApp() {
        const ok = window.Aana && await window.Aana.promptInstall();
        if (ok) this.canInstall = false;
      },
    };
  }

  function feedbackForm() {
    return {
      open: false, sent: false, busy: false, error: '',
      types: [
        { id: 'bug',     label: 'Bug' },
        { id: 'feature', label: 'Feature request' },
        { id: 'other',   label: 'Something else' },
      ],
      form: { type: 'bug', subject: '', message: '' },
      async submit() {
        this.error = ''; this.busy = true;
        try {
          const res = await fetch('/app/api/feedback.submit.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(this.form),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Could not submit');
          this.sent = true; this.open = false;
          this.form = { type: 'bug', subject: '', message: '' };
          setTimeout(() => this.sent = false, 4000);
        } catch (e) { this.error = e.message; }
        finally { this.busy = false; }
      },
    };
  }
</script>

</body>
</html>
