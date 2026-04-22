<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = Auth::requireUser();

$withUser = (string)($_GET['with'] ?? '');
if ($withUser === '') {
    header('Location: /app/dm.php');
    exit;
}

$pageTitle = 'Direct Message';
$active = 'dm';
include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/nav_app.php';

$pusherKey     = htmlspecialchars((string)Config::get('PUSHER_KEY', ''));
$pusherCluster = htmlspecialchars((string)Config::get('PUSHER_CLUSTER', 'ap2'));
$currentUserId = (string)$currentUser['_id'];
$currentUserName = htmlspecialchars((string)($currentUser['name'] ?? 'Me'));
?>

<main class="flex flex-col" x-data="dmChat()" x-init="init()"
      style="height: calc(100vh - 56px); height: calc(100dvh - 56px); min-height: 0;">
  <!-- Chat header -->
  <div class="border-b border-gray-200 bg-white px-3 sm:px-6 py-3 flex items-center gap-3">
    <a href="/app/dm.php" class="text-gray-500 hover:text-brand" aria-label="Back">
      <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
    </a>
    <template x-if="other">
      <a :href="'/app/profile.php?u=' + other.id" class="flex items-center gap-3 flex-1 min-w-0 hover:opacity-80">
        <img :src="window.avatarUrl(other.id, 80)" :alt="other.name"
             class="w-9 h-9 rounded-full border border-gray-200">
        <div class="min-w-0">
          <div class="font-semibold text-gray-900 truncate" x-text="other.name"></div>
          <div class="text-xs text-gray-500 truncate" x-text="typing ? 'typing…' : other.role"></div>
        </div>
      </a>
    </template>
  </div>

  <!-- Message list -->
  <div id="dm-scroll"
       class="flex-1 overflow-y-auto bg-gray-50 px-3 sm:px-6 py-4"
       @scroll.throttle.100ms="onScroll($event)">
    <div class="max-w-2xl mx-auto flex flex-col gap-2">
      <div class="text-center py-2">
        <button x-show="hasMore && !loadingOlder && messages.length > 0" @click="loadOlder()"
                class="text-sm text-gray-500 hover:text-brand underline">Load older</button>
        <span x-show="loadingOlder" class="text-sm text-gray-400">Loading…</span>
      </div>

      <template x-if="loadingInitial">
        <div class="text-center py-16 text-gray-400">Loading…</div>
      </template>

      <template x-if="!loadingInitial && messages.length === 0">
        <div class="text-center py-16 text-gray-500">
          <p class="font-medium">No messages yet.</p>
          <p class="text-sm mt-1">Say hi 👋</p>
        </div>
      </template>

      <template x-for="(m, idx) in messages" :key="m.id">
        <div class="flex" :class="m.mine ? 'justify-end' : 'justify-start'">
          <div class="max-w-[80%] sm:max-w-[70%] rounded-2xl px-4 py-2.5 shadow-sm"
               :class="m.mine ? 'bg-gradient-to-br from-brand to-brand-purple text-white' : 'bg-white border border-gray-200 text-gray-900'">
            <p class="whitespace-pre-wrap break-words leading-relaxed text-sm" x-text="m.text"></p>
            <div class="mt-1 text-[10px] opacity-70 flex items-center gap-1 justify-end">
              <span x-text="window.relTime(m.created_at)"></span>
              <template x-if="m.mine">
                <span x-text="m.read ? '✓✓' : '✓'"></span>
              </template>
            </div>
          </div>
        </div>
      </template>

      <div x-show="typing" class="flex justify-start">
        <div class="bg-white border border-gray-200 rounded-2xl px-4 py-2.5 shadow-sm text-sm text-gray-500">
          <span class="inline-flex gap-1">
            <span class="w-1.5 h-1.5 bg-gray-400 rounded-full animate-bounce"></span>
            <span class="w-1.5 h-1.5 bg-gray-400 rounded-full animate-bounce" style="animation-delay:0.15s"></span>
            <span class="w-1.5 h-1.5 bg-gray-400 rounded-full animate-bounce" style="animation-delay:0.3s"></span>
          </span>
        </div>
      </div>
    </div>
  </div>

  <!-- Compose -->
  <div class="border-t border-gray-200 bg-white px-3 sm:px-6 py-3">
    <form class="max-w-2xl mx-auto flex items-end gap-2" @submit.prevent="send()">
      <textarea x-model="composeText" rows="1" maxlength="2000"
                x-ref="composeTa"
                placeholder="Message…"
                class="field-input resize-none"
                @keydown="onKeydown($event)"
                @input="onTyping(); autosize()"></textarea>

      <div class="flex flex-col items-end gap-1 flex-shrink-0">
        <span class="text-xs leading-none font-medium text-gray-500 tabular-nums"
              x-show="composeText.length >= 1500"
              x-text="composeText.length + '/2000'"></span>
        <button type="submit"
                class="send-btn"
                :class="{ 'is-disabled': sending || !composeText.trim() }"
                :disabled="sending || !composeText.trim()"
                :aria-label="sending ? 'Sending' : 'Send message'"
                title="Send (Enter)">
          <svg x-show="!sending" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="22" y1="2" x2="11" y2="13"/>
            <polygon points="22 2 15 22 11 13 2 9 22 2"/>
          </svg>
          <svg x-show="sending" class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"/><path stroke="currentColor" stroke-width="3" d="M12 2a10 10 0 0 1 10 10"/></svg>
        </button>
      </div>
    </form>
    <div x-show="sendError" class="max-w-2xl mx-auto mt-2 text-sm text-red-700" x-text="sendError"></div>
  </div>
</main>

<script src="https://js.pusher.com/8.4.0/pusher.min.js"></script>
<script>
  function dmChat() {
    return {
      me:   { id: <?= json_encode($currentUserId) ?>, name: <?= json_encode($currentUserName) ?> },
      withUser: <?= json_encode($withUser) ?>,
      conversationId: null,
      other: null,
      messages: [],
      composeText: '',
      sending: false,
      sendError: '',
      hasMore: false,
      loadingOlder: false,
      loadingInitial: true,
      nearBottom: true,
      typing: false,
      typingTimeout: null,
      pusher: null,
      channel: null,

      async init() {
        await this.loadInitial();
        if (this.conversationId) this.setupPusher();
        this.$nextTick(() => { this.scrollToBottom(false); this.autosize(); });
        this.markRead();
      },

      async loadInitial() {
        this.loadingInitial = true;
        try {
          const res = await fetch('/app/api/dm.messages.php?with=' + encodeURIComponent(this.withUser) + '&limit=50');
          const data = await res.json();
          if (data.success) {
            this.conversationId = data.conversation_id;
            this.other = data.other;
            this.messages = data.messages;
            this.hasMore = data.messages.length === 50;
          }
        } catch (e) { /* noop */ }
        this.loadingInitial = false;
      },

      async loadOlder() {
        if (!this.conversationId || !this.messages.length) return;
        this.loadingOlder = true;
        const oldest = this.messages[0];
        const container = document.getElementById('dm-scroll');
        const prevScrollHeight = container.scrollHeight;
        try {
          const url = '/app/api/dm.messages.php?conversation=' + encodeURIComponent(this.conversationId) + '&limit=30&before=' + encodeURIComponent(oldest.id);
          const res = await fetch(url);
          const data = await res.json();
          if (data.success) {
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
        if (this.pusher || this.channel) return;            // already subscribed
        if (!<?= $pusherKey ? 'true' : 'false' ?>) return;
        if (!this.conversationId) return;                   // need an id to subscribe
        this.pusher = new Pusher(<?= json_encode($pusherKey) ?>, {
          cluster: <?= json_encode($pusherCluster) ?>,
          authEndpoint: '/app/api/pusher.auth.php',
        });
        this.channel = this.pusher.subscribe('private-dm-' + this.conversationId);
        this.channel.bind('dm:new',    (d) => this.onNew(d));
        this.channel.bind('dm:read',   (d) => this.onRead(d));
        this.channel.bind('client-typing', (d) => this.onPeerTyping(d));
      },

      onNew(data) {
        if (this.messages.some(m => m.id === data.id)) return;
        this.messages.push({
          id: data.id,
          sender_id: data.sender_id,
          mine: data.sender_id === this.me.id,
          text: data.text,
          read: false,
          created_at: data.created_at,
        });
        if (this.nearBottom) this.$nextTick(() => this.scrollToBottom(true));
        if (data.sender_id !== this.me.id) this.markRead();
      },

      onRead(data) {
        if (data.reader_id === this.me.id) return;
        // The other side read my messages — flip all mine to read
        this.messages = this.messages.map(m => m.mine ? { ...m, read: true } : m);
      },

      onPeerTyping(data) {
        if (data.from === this.me.id) return;
        this.typing = true;
        clearTimeout(this._peerTypingClear);
        this._peerTypingClear = setTimeout(() => this.typing = false, 2000);
      },

      async send() {
        const text = this.composeText.trim();
        if (!text) return;
        this.sending = true; this.sendError = '';
        try {
          const res = await fetch('/app/api/dm.send.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ to: this.withUser, text }),
          });
          const data = await res.json();
          if (!res.ok || !data.success) throw new Error(data.error || 'Could not send.');
          // Conversation might have just been created — subscribe if not already
          if (!this.conversationId) {
            this.conversationId = data.message.conversation_id;
            this.setupPusher();
          }
          this.composeText = '';
          // The Pusher dm:new event will add the message. In case it doesn't arrive quickly,
          // also render optimistically on our side:
          if (!this.messages.some(m => m.id === data.message.id)) {
            this.messages.push({
              id: data.message.id,
              sender_id: this.me.id,
              mine: true,
              text: data.message.text,
              read: false,
              created_at: data.message.created_at,
            });
          }
          this.$nextTick(() => { this.scrollToBottom(true); this.autosize(); });
        } catch (e) {
          this.sendError = e.message;
        } finally {
          this.sending = false;
        }
      },

      onKeydown(e) {
        // Enter → send, Shift+Enter → newline. Skip during IME composition.
        if (e.key !== 'Enter' || e.isComposing || e.keyCode === 229) return;
        if (e.shiftKey) return;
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
        ta.style.height = Math.min(ta.scrollHeight, max) + 'px';
        ta.style.overflowY = ta.scrollHeight > max ? 'auto' : 'hidden';
      },

      onTyping() {
        if (!this.channel) return;
        clearTimeout(this.typingTimeout);
        try {
          this.channel.trigger('client-typing', { from: this.me.id });
        } catch (e) { /* client events may be disabled — ignore */ }
        this.typingTimeout = setTimeout(() => {}, 1500);
      },

      async markRead() {
        if (!this.conversationId) return;
        try {
          await fetch('/app/api/dm.read.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ conversation_id: this.conversationId }),
          });
        } catch (e) { /* noop */ }
      },

      onScroll(e) {
        const el = e.target;
        const distFromBottom = el.scrollHeight - (el.scrollTop + el.clientHeight);
        this.nearBottom = distFromBottom < 120;
      },

      scrollToBottom(smooth) {
        const el = document.getElementById('dm-scroll');
        if (!el) return;
        if (smooth) el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });
        else el.scrollTop = el.scrollHeight;
      },
    };
  }
</script>

</body>
</html>
