<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = Auth::requireUser();

$pageTitle = 'Feed';
$pageDescription = 'Community feed — share, ask, offer.';
$active = 'feed';
include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/nav_app.php';

$pusherKey     = htmlspecialchars((string)Config::get('PUSHER_KEY', ''));
$pusherCluster = htmlspecialchars((string)Config::get('PUSHER_CLUSTER', 'ap2'));
$currentUserId = (string)$currentUser['_id'];
$currentUserName = htmlspecialchars((string)($currentUser['name'] ?? 'Me'));
?>

<style>
  /* Tag-letter avatar (replaces Gravatar in the feed) */
  .tag-avatar {
    flex-shrink: 0;
    width: 40px; height: 40px;
    display: inline-flex; align-items: center; justify-content: center;
    border-radius: 12px;
    color: #fff; font-weight: 700; font-size: 1rem;
    letter-spacing: 0.02em;
    text-decoration: none;
    transition: transform 0.15s ease;
  }
  .tag-avatar:hover { transform: scale(1.05); }
  .tag-avatar.ta-need   { background: linear-gradient(135deg, #2563eb, #3b82f6); }
  .tag-avatar.ta-offer  { background: linear-gradient(135deg, #059669, #10b981); }
  .tag-avatar.ta-intro  { background: linear-gradient(135deg, #7c3aed, #a855f7); }
  .tag-avatar.ta-win    { background: linear-gradient(135deg, #d97706, #f59e0b); }
  .tag-avatar.ta-ask    { background: linear-gradient(135deg, #4f46e5, #6366f1); }
  .tag-avatar.ta-other  { background: linear-gradient(135deg, #6b7280, #9ca3af); }

  /* Pending: pulsing amber left border instead of a separate "Reviewing" pill */
  .msg-card { border-left: 3px solid transparent; transition: border-color 0.2s; }
  .msg-pending { border-left-color: #f59e0b; animation: msgPulse 1.5s ease-in-out infinite; }
  @keyframes msgPulse {
    0%, 100% { border-left-color: #f59e0b; box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.18); }
    50%      { border-left-color: #fde68a; box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.10); }
  }

  /* Rejected: solid red left border (keeps its reason panel) */
  .msg-rejected { border-left-color: #dc2626; background: rgba(254, 242, 242, 0.3); }

  /* Compose textarea near / over limit */
  .compose-ta { transition: border-color 0.15s, box-shadow 0.15s; }
  .compose-ta.over-limit {
    border-color: #dc2626 !important;
    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.12) !important;
  }
</style>

<main class="flex flex-col" x-data="feed()" x-init="init()"
      style="height: calc(100vh - 56px); height: calc(100dvh - 56px); min-height: 0;">
  <!-- Message list -->
  <div id="messages-scroll"
       class="flex-1 overflow-y-auto bg-gray-50 px-3 sm:px-6 py-4"
       @scroll.throttle.100ms="onScroll($event)">
    <div class="max-w-3xl mx-auto flex flex-col gap-3">
      <!-- Top: load older -->
      <div class="text-center py-2">
        <button x-show="hasMore && !loadingOlder" @click="loadOlder()"
                class="text-sm text-gray-500 hover:text-brand underline">Load older</button>
        <span x-show="loadingOlder" class="text-sm text-gray-400">Loading…</span>
      </div>

      <!-- Empty state -->
      <template x-if="!loadingInitial && messages.length === 0">
        <div class="text-center py-16 text-gray-500">
          <p class="font-medium">No posts yet.</p>
          <p class="text-sm mt-1">Be the first to share something below.</p>
        </div>
      </template>

      <!-- Initial load -->
      <template x-if="loadingInitial">
        <div class="text-center py-16 text-gray-400">Loading feed…</div>
      </template>

      <!-- Messages -->
      <template x-for="m in messages" :key="m.id">
        <article class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 sm:p-5 msg-card"
                 :class="{
                   'msg-pending': m.status === 'pending',
                   'msg-rejected': m.status === 'rejected'
                 }">
          <!-- Header: tag-letter circle, name, time -->
          <div class="flex items-start gap-3">
            <a :href="'/app/profile.php?u=' + m.user_id"
               :class="'tag-avatar ' + tagAvatarClass(m.tag)"
               :title="m.tag + ' — view ' + m.user_name"
               x-text="tagLetter(m.tag)"></a>
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2 flex-wrap">
                <a :href="'/app/profile.php?u=' + m.user_id"
                   class="font-semibold text-gray-900 truncate hover:text-brand"
                   x-text="m.user_name"></a>
                <span class="text-xs text-gray-500 truncate" x-text="m.user_role"></span>
                <span class="text-xs text-gray-400" x-text="relTime(m.created_at)"></span>
              </div>
            </div>
          </div>

          <!-- Body -->
          <p class="mt-2.5 text-gray-800 whitespace-pre-wrap break-words leading-relaxed" x-text="m.text"></p>

          <!-- Rejection reason (only visible to owner) -->
          <template x-if="m.status === 'rejected' && m.rejection_reason">
            <div class="mt-3 bg-red-50 border border-red-200 rounded-lg px-3 py-2 text-sm text-red-700">
              <span class="font-semibold">Why it was blocked:</span>
              <span x-text="m.rejection_reason"></span>
            </div>
          </template>

          <!-- Reactions + actions -->
          <template x-if="m.status === 'approved' || m.status === 'approved_with_hold'">
            <div class="mt-4 flex items-center gap-2 flex-wrap">
              <template x-for="emoji in allEmojis" :key="emoji">
                <button @click="react(m, emoji)"
                        class="inline-flex items-center gap-1 px-2 py-1 rounded-full border text-sm transition"
                        :class="(m.reactions[emoji]?.mine) ? 'border-brand bg-brand-bg text-brand' : 'border-gray-200 text-gray-600 hover:bg-gray-50'">
                  <span x-text="emoji"></span>
                  <span class="text-xs font-medium" x-show="(m.reactions[emoji]?.count ?? 0) > 0" x-text="m.reactions[emoji]?.count"></span>
                </button>
              </template>
              <button @click="openReport(m)" x-show="!m.mine"
                      class="ml-auto text-xs text-gray-400 hover:text-red-600 transition"
                      title="Report">
                <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1zm0 0v7"/></svg>
                Report
              </button>
            </div>
          </template>
        </article>
      </template>

      <div id="bottom-sentinel" aria-hidden="true"></div>
    </div>
  </div>

  <!-- "New messages" pill when scrolled up -->
  <div class="relative max-w-3xl w-full mx-auto">
    <button x-show="newPill > 0" @click="scrollToBottom(true)" x-transition
            class="absolute -top-14 left-1/2 -translate-x-1/2 z-10 btn-brand text-sm py-2 px-4">
      <span x-text="newPill + ' new message' + (newPill > 1 ? 's' : '')"></span> ↓
    </button>
  </div>

  <!-- Report modal -->
  <div x-show="reportOpen" x-transition.opacity
       class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4" style="display:none;"
       @click.self="reportOpen = false">
    <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6">
      <h3 class="text-lg font-semibold">Report this post</h3>
      <p class="mt-1 text-sm text-gray-600">Tell us briefly what's wrong. A moderator will review.</p>
      <textarea x-model="reportReason" rows="3" maxlength="280"
                placeholder="E.g. spam, hate speech, off-topic…"
                class="field-input mt-4"></textarea>
      <div x-show="reportError" class="mt-2 text-sm text-red-700" x-text="reportError"></div>
      <div x-show="reportSent" class="mt-2 text-sm text-green-700">Thanks — we got your report.</div>
      <div class="mt-5 flex justify-end gap-3">
        <button @click="reportOpen = false" class="px-4 py-2 rounded-full border border-gray-300 text-gray-700 hover:bg-gray-50 text-sm font-medium">
          Cancel
        </button>
        <button @click="submitReport()" class="btn-brand text-sm py-2 px-5"
                :disabled="reportSending || !reportReason.trim() || reportSent"
                x-text="reportSending ? 'Submitting…' : (reportSent ? 'Submitted' : 'Submit report')"></button>
      </div>
    </div>
  </div>

  <!-- Compose -->
  <div class="border-t border-gray-200 bg-white px-3 sm:px-6 py-3">
    <form class="max-w-3xl mx-auto flex flex-col gap-2" @submit.prevent="send()">
      <div class="flex items-center gap-2 flex-wrap">
        <template x-for="t in allTags" :key="t.id">
          <button type="button" @click="composeTag = t.id"
                  :title="t.hint"
                  class="text-xs font-semibold px-2.5 py-1 rounded-md border transition"
                  :class="composeTag === t.id ? 'bg-brand text-white border-brand' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50'"
                  x-text="t.id"></button>
        </template>
      </div>
      <div class="flex items-end gap-2">
        <textarea x-model="composeText" rows="1"
                  x-ref="composeTa"
                  :placeholder="currentTag.placeholder"
                  class="field-input resize-none compose-ta"
                  :class="{ 'over-limit': overLimit }"
                  @input="autosize()"
                  @keydown="onKeydown($event)"></textarea>

        <!-- Send column: char counter sits above the icon button -->
        <div class="flex flex-col items-end gap-1 flex-shrink-0">
          <span class="text-xs leading-none font-medium tabular-nums"
                x-show="composeText.length >= 1500"
                :class="overLimit ? 'text-red-600' : 'text-gray-500'"
                x-text="composeText.length + '/2000'"></span>
          <button type="submit"
                  class="send-btn"
                  :class="{ 'is-disabled': sending || !composeText.trim() || overLimit }"
                  :disabled="sending || !composeText.trim() || overLimit"
                  :aria-label="sending ? 'Sending' : 'Send message'"
                  title="Send (Enter)">
            <svg x-show="!sending" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <line x1="22" y1="2" x2="11" y2="13"/>
              <polygon points="22 2 15 22 11 13 2 9 22 2"/>
            </svg>
            <svg x-show="sending" class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"/><path stroke="currentColor" stroke-width="3" d="M12 2a10 10 0 0 1 10 10"/></svg>
          </button>
        </div>
      </div>
      <div x-show="sendError" class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-3 py-2 text-sm" x-text="sendError"></div>
    </form>
  </div>
</main>

<script src="https://js.pusher.com/8.4.0/pusher.min.js"></script>
<script>
  function feed() {
    return {
      me: { id: <?= json_encode($currentUserId) ?>, name: <?= json_encode($currentUserName) ?> },
      allTags: [
        { id: '[NEED]',  hint: 'Tangible need — client, hire, intro, service, co-founder',
          placeholder: "I'm looking for… (e.g. a Flutter dev for a 2-week project)" },
        { id: '[OFFER]', hint: "I can do something for the community — a service, a skill, a spare slot",
          placeholder: "I'm offering… (e.g. free 30-min CTO call for early-stage founders)" },
        { id: '[INTRO]', hint: 'Introduce yourself — who you are, what you build',
          placeholder: "Hi I'm…, I build…, happy to help with… looking to connect with…" },
        { id: '[WIN]',   hint: 'Celebrate a milestone — launched product, closed deal, raise, etc.',
          placeholder: "Just shipped / launched / closed… (celebrate a real milestone)" },
        { id: '[ASK]',   hint: "Ask for advice or opinions — not a tangible hire, just the community's experience",
          placeholder: "Has anyone…? How do you…? What's your take on…?" },
      ],
      allEmojis: ['❤️', '🙏', '💡', '🔥'],
      messages: [],
      blocks: [], // ids the current user has blocked — used to filter Pusher arrivals
      composeTag: '[NEED]',
      composeText: '',
      sending: false,
      sendError: '',
      hasMore: true,
      loadingOlder: false,
      loadingInitial: true,
      newPill: 0,
      nearBottom: true,
      pusher: null,
      reportOpen: false,
      reportTarget: null,
      reportReason: '',
      reportSending: false,
      reportSent: false,
      reportError: '',

      get overLimit() { return this.composeText.length > 2000; },
      get currentTag() {
        return this.allTags.find(t => t.id === this.composeTag) || this.allTags[0];
      },

      async init() {
        await this.loadInitial();
        this.setupPusher();
        this.$nextTick(() => { this.scrollToBottom(false); this.autosize(); });
        // Offer "Add to Home Screen" on mobile, once per week. If the install
        // banner isn't shown (criteria not met, already installed, dismissed),
        // fall through to the notifications pre-prompt so we don't stack both.
        if (window.Aana && window.Aana.mountInstallBanner) {
          setTimeout(() => window.Aana.mountInstallBanner(), 1200);
        }
        if (window.Aana && window.Aana.mountNotifyBanner) {
          setTimeout(() => {
            if (!document.getElementById('an-install-banner')) {
              window.Aana.mountNotifyBanner();
            }
          }, 4000);
        }
      },

      async loadInitial() {
        this.loadingInitial = true;
        try {
          const res = await fetch('/app/api/message.list.php?limit=50');
          const data = await res.json();
          if (data.success) {
            this.blocks = Array.isArray(data.blocks) ? data.blocks.map(String) : [];
            this.messages = data.messages;
            this.hasMore = data.messages.length === 50;
          }
        } catch (e) { /* noop */ }
        this.loadingInitial = false;
      },

      isBlocked(userId) {
        return userId && this.blocks.includes(String(userId));
      },

      async loadOlder() {
        if (!this.hasMore || this.messages.length === 0) return;
        this.loadingOlder = true;
        const oldest = this.messages[0];
        const container = document.getElementById('messages-scroll');
        const prevScrollHeight = container.scrollHeight;
        try {
          const res = await fetch('/app/api/message.list.php?limit=30&before=' + encodeURIComponent(oldest.id));
          const data = await res.json();
          if (data.success) {
            if (Array.isArray(data.blocks)) this.blocks = data.blocks.map(String);
            this.messages = [...data.messages, ...this.messages];
            this.hasMore = data.messages.length === 30;
            this.$nextTick(() => {
              container.scrollTop = container.scrollHeight - prevScrollHeight;
            });
          }
        } catch (e) { /* noop */ }
        this.loadingOlder = false;
      },

      setupPusher() {
        if (!<?= $pusherKey ? 'true' : 'false' ?>) return;
        this.pusher = new Pusher(<?= json_encode($pusherKey) ?>, {
          cluster: <?= json_encode($pusherCluster) ?>,
          authEndpoint: '/app/api/pusher.auth.php',
        });
        const group = this.pusher.subscribe('public-group');
        group.bind('message:approved', (data) => this.onApproved(data));
        group.bind('message:reacted',  (data) => this.onReacted(data));

        const priv = this.pusher.subscribe('private-user-' + this.me.id);
        priv.bind('message:rejected', (data) => this.onRejected(data));
      },

      onApproved(data) {
        // Pusher broadcasts to everyone; drop posts from users we've blocked.
        if (this.isBlocked(data.user_id)) return;
        const idx = this.messages.findIndex(m => m.id === data.id);
        if (idx >= 0) {
          // Flip pending → approved
          this.messages[idx] = { ...this.messages[idx], status: 'approved' };
        } else {
          // New message from someone else
          this.messages.push({
            id: data.id, user_id: data.user_id, user_name: data.user_name,
            user_role: data.user_role, tag: data.tag, text: data.text,
            status: 'approved', rejection_reason: null, reactions: {},
            reply_count: 0, created_at: data.created_at,
            mine: data.user_id === this.me.id,
          });
          if (this.nearBottom) {
            this.$nextTick(() => this.scrollToBottom(true));
          } else {
            this.newPill++;
          }
        }
      },

      onRejected(data) {
        const idx = this.messages.findIndex(m => m.id === data.id);
        if (idx >= 0) {
          this.messages[idx] = {
            ...this.messages[idx],
            status: 'rejected',
            rejection_reason: data.reason,
          };
        }
      },

      onReacted(data) {
        if (this.isBlocked(data.by)) return;
        const idx = this.messages.findIndex(m => m.id === data.id);
        if (idx < 0) return;
        const m = { ...this.messages[idx] };
        m.reactions = { ...m.reactions };
        const existing = m.reactions[data.emoji] || { count: 0, mine: false };
        m.reactions[data.emoji] = {
          count: data.count,
          mine: data.by === this.me.id ? data.added : existing.mine,
        };
        if (m.reactions[data.emoji].count === 0) delete m.reactions[data.emoji];
        this.messages[idx] = m;
      },

      async send() {
        const text = this.composeText.trim();
        if (!text) return;
        this.sending = true; this.sendError = '';
        try {
          const res = await fetch('/app/api/message.send.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ tag: this.composeTag, text }),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Could not post.');
          // Optimistically append my own pending message
          this.messages.push({ ...data.message, reactions: {}, reply_count: 0, mine: true });
          this.composeText = '';
          this.$nextTick(() => { this.scrollToBottom(true); this.autosize(); });
        } catch (e) {
          this.sendError = e.message;
        } finally {
          this.sending = false;
        }
      },

      async react(m, emoji) {
        if (m.status !== 'approved' && m.status !== 'approved_with_hold') return;
        try {
          const res = await fetch('/app/api/message.react.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ message_id: m.id, emoji }),
          });
          const data = await res.json();
          if (data.success) {
            const r = { ...m.reactions };
            if (data.count > 0) r[emoji] = { count: data.count, mine: data.mine };
            else delete r[emoji];
            const idx = this.messages.findIndex(x => x.id === m.id);
            if (idx >= 0) this.messages[idx] = { ...this.messages[idx], reactions: r };
          }
        } catch (e) { /* noop */ }
      },

      onScroll(e) {
        const el = e.target;
        const distFromBottom = el.scrollHeight - (el.scrollTop + el.clientHeight);
        this.nearBottom = distFromBottom < 100;
        if (this.nearBottom) this.newPill = 0;
      },

      scrollToBottom(smooth) {
        const el = document.getElementById('messages-scroll');
        if (!el) return;
        if (smooth) el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });
        else el.scrollTop = el.scrollHeight;
        this.newPill = 0;
      },

      tagClass(tag) {
        return {
          '[NEED]':  'bg-blue-50 text-blue-700',
          '[OFFER]': 'bg-green-50 text-green-700',
          '[INTRO]': 'bg-purple-50 text-purple-700',
          '[WIN]':   'bg-amber-50 text-amber-700',
          '[ASK]':   'bg-indigo-50 text-indigo-700',
        }[tag] || 'bg-gray-100 text-gray-700';
      },
      tagLetter(tag) {
        const clean = String(tag || '').replace(/[\[\]]/g, '').toUpperCase();
        return clean ? clean.charAt(0) : '·';
      },
      tagAvatarClass(tag) {
        return {
          '[NEED]':  'ta-need',
          '[OFFER]': 'ta-offer',
          '[INTRO]': 'ta-intro',
          '[WIN]':   'ta-win',
          '[ASK]':   'ta-ask',
        }[tag] || 'ta-other';
      },

      onKeydown(e) {
        // Enter → send, Shift+Enter → newline, all other keys unchanged.
        // IME composition safety: skip while the user is mid-composition
        // (e.g., for CJK / Tamil input), otherwise Enter to commit would
        // accidentally submit the message.
        if (e.key !== 'Enter' || e.isComposing || e.keyCode === 229) return;
        if (e.shiftKey) return;   // shift+enter → let the browser insert a newline
        e.preventDefault();
        this.send();
      },

      // WhatsApp-style auto-grow: expand to fit content up to 6 lines, then scroll.
      autosize() {
        const ta = this.$refs.composeTa;
        if (!ta) return;
        const cs = getComputedStyle(ta);
        const lh = parseFloat(cs.lineHeight) || (parseFloat(cs.fontSize) * 1.5);
        const padTop = parseFloat(cs.paddingTop)    || 0;
        const padBot = parseFloat(cs.paddingBottom) || 0;
        const max = Math.round(lh * 6 + padTop + padBot);

        ta.style.height = 'auto';
        const next = Math.min(ta.scrollHeight, max);
        ta.style.height = next + 'px';
        ta.style.overflowY = ta.scrollHeight > max ? 'auto' : 'hidden';
      },

      openReport(m) {
        this.reportTarget = m;
        this.reportReason = '';
        this.reportError = '';
        this.reportSent = false;
        this.reportOpen = true;
      },

      async submitReport() {
        if (!this.reportTarget) return;
        const reason = (this.reportReason || '').trim();
        if (!reason) { this.reportError = 'Please share why.'; return; }
        this.reportSending = true; this.reportError = '';
        try {
          const res = await fetch('/app/api/message.report.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ target_type: 'message', target_id: this.reportTarget.id, reason }),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Could not submit report');
          this.reportSent = true;
          setTimeout(() => { this.reportOpen = false; }, 1200);
        } catch (e) {
          this.reportError = e.message;
        } finally {
          this.reportSending = false;
        }
      },

      relTime(iso) { return window.relTime(iso); },
      md5Lower(s) { return window.md5(String(s).toLowerCase()); },
    };
  }
</script>

</body>
</html>
