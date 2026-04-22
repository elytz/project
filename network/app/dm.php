<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = Auth::requireUser();

$pageTitle = 'Messages';
$active = 'dm';
include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/nav_app.php';
?>

<main class="flex-1 px-4 py-6" x-data="inbox()" x-init="load()">
  <div class="max-w-3xl mx-auto">
    <div class="flex items-end justify-between gap-4 mb-6 flex-wrap">
      <div>
        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Messages</h1>
        <p class="mt-1 text-gray-600 text-sm">Your private conversations.</p>
      </div>
      <a href="/app/directory.php" class="btn-brand text-sm">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        Start a new chat
      </a>
    </div>

    <template x-if="loading">
      <div class="text-center py-12 text-gray-400">Loading…</div>
    </template>

    <template x-if="!loading && conversations.length === 0">
      <div class="text-center py-16 text-gray-500 bg-white border border-gray-200 rounded-2xl">
        <p class="font-medium">No conversations yet.</p>
        <p class="text-sm mt-1">Browse the <a href="/app/directory.php" class="text-brand hover:underline">directory</a> to message other members.</p>
      </div>
    </template>

    <div class="bg-white border border-gray-200 rounded-2xl overflow-hidden divide-y divide-gray-100"
         x-show="conversations.length > 0">
      <template x-for="c in conversations" :key="c.conversation_id">
        <a :href="'/app/dm.chat.php?with=' + c.other_id"
           class="flex items-center gap-4 px-4 sm:px-5 py-4 hover:bg-gray-50 transition">
          <img :src="window.avatarUrl(c.other_id, 96)" :alt="c.other_name"
               class="w-12 h-12 rounded-full border border-gray-200 flex-shrink-0">
          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between gap-2">
              <span class="font-semibold text-gray-900 truncate" x-text="c.other_name"></span>
              <span class="text-xs text-gray-400 flex-shrink-0" x-text="window.relTime(c.last_message_at)"></span>
            </div>
            <div class="flex items-center justify-between gap-2 mt-0.5">
              <span class="text-sm text-gray-600 truncate"
                    :class="c.unread > 0 ? 'font-medium text-gray-900' : ''"
                    x-text="c.last_message"></span>
              <span x-show="c.unread > 0"
                    class="flex-shrink-0 min-w-[20px] h-5 px-1.5 bg-brand text-white text-xs rounded-full flex items-center justify-center"
                    x-text="c.unread"></span>
            </div>
          </div>
        </a>
      </template>
    </div>
  </div>
</main>

<script>
  function inbox() {
    return {
      conversations: [],
      loading: true,
      async load() {
        try {
          const res = await fetch('/app/api/dm.conversations.php');
          const data = await res.json();
          if (data.success) this.conversations = data.conversations;
        } catch (e) { /* noop */ }
        this.loading = false;
      },
    };
  }
</script>

</body>
</html>
