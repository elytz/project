<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = Auth::requireUser();

$pageTitle = 'My Leads';
$active = 'leads';
include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/nav_app.php';
?>

<main class="flex-1 px-4 py-6" x-data="leadsPage()" x-init="load()">
  <div class="max-w-3xl mx-auto">
    <div class="mb-6 flex items-end justify-between gap-4 flex-wrap">
      <div>
        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">My Leads</h1>
        <p class="mt-1 text-gray-600 text-sm">
          Posts from the community that match your interests.
          <a href="/app/settings.php" class="text-brand hover:underline">Edit interests →</a>
        </p>
      </div>
      <div class="flex items-center gap-2 flex-wrap">
        <button @click="filter='all'; load()"
                class="px-3 py-1.5 rounded-full border text-sm font-medium"
                :class="filter === 'all' ? 'border-brand bg-brand text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50'">
          All
        </button>
        <button @click="filter='unread'; load()"
                class="px-3 py-1.5 rounded-full border text-sm font-medium"
                :class="filter === 'unread' ? 'border-brand bg-brand text-white' : 'border-gray-300 text-gray-700 hover:bg-gray-50'">
          Unread
          <span x-show="unread > 0"
                class="ml-1 inline-block min-w-[18px] px-1 text-xs rounded-full"
                :class="filter === 'unread' ? 'bg-white/20' : 'bg-brand text-white'"
                x-text="unread"></span>
        </button>
        <button @click="markAllRead()" x-show="unread > 0"
                class="px-3 py-1.5 rounded-full text-sm text-gray-500 hover:text-brand">
          Mark all read
        </button>
      </div>
    </div>

    <template x-if="loading">
      <div class="text-center py-12 text-gray-400">Loading…</div>
    </template>

    <template x-if="!loading && leads.length === 0">
      <div class="text-center py-16 text-gray-500 bg-white border border-gray-200 rounded-2xl">
        <p class="font-medium" x-text="filter === 'unread' ? 'No unread leads.' : 'No matches yet.'"></p>
        <p class="text-sm mt-1">New posts are matched against your interests every few minutes.</p>
        <p class="text-sm mt-1">Tip: add more detailed interests in <a href="/app/settings.php" class="text-brand hover:underline">settings</a>.</p>
      </div>
    </template>

    <div class="flex flex-col gap-3">
      <template x-for="lead in leads" :key="lead.id">
        <article class="bg-white border rounded-2xl shadow-sm p-5 transition"
                 :class="lead.viewed ? 'border-gray-200' : 'border-brand ring-1 ring-brand/20'">
          <!-- Match meta -->
          <div class="flex items-center gap-2 flex-wrap mb-3">
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-brand-bg text-brand">
              Match <span x-text="lead.score"></span>/100
            </span>
            <span class="text-xs text-gray-400" x-text="window.relTime(lead.matched_at)"></span>
            <span class="text-xs text-gray-400" x-show="!lead.viewed">· new</span>
            <template x-if="lead.matched_tags && lead.matched_tags.length">
              <div class="flex items-center gap-1 flex-wrap ml-auto">
                <template x-for="t in lead.matched_tags" :key="t">
                  <span class="text-[11px] font-medium px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200" x-text="t"></span>
                </template>
              </div>
            </template>
          </div>

          <!-- Original post -->
          <div class="flex items-start gap-3">
            <img :src="window.avatarUrl(lead.message.user_id, 72)" :alt="lead.message.user_name"
                 class="w-10 h-10 rounded-full border border-gray-200 flex-shrink-0">
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2 flex-wrap">
                <a :href="'/app/profile.php?u=' + lead.message.user_id" class="font-semibold hover:text-brand truncate" x-text="lead.message.user_name"></a>
                <span class="text-xs text-gray-500 truncate" x-text="lead.message.user_role"></span>
                <span class="text-xs text-gray-400" x-text="window.relTime(lead.message.created_at)"></span>
              </div>
              <div class="mt-0.5">
                <span class="inline-block text-xs font-semibold px-2 py-0.5 rounded-md"
                      :class="tagClass(lead.message.tag)" x-text="lead.message.tag"></span>
              </div>
              <p class="mt-3 text-gray-800 whitespace-pre-wrap break-words leading-relaxed" x-text="lead.message.text"></p>
            </div>
          </div>

          <div class="mt-4 flex gap-2 flex-wrap">
            <a :href="'/app/dm.chat.php?with=' + lead.message.user_id" class="btn-brand text-sm py-2 px-5">
              Message
            </a>
            <button @click="markRead(lead)" x-show="!lead.viewed"
                    class="px-4 py-2 rounded-full border border-gray-300 text-sm text-gray-600 hover:bg-gray-50">
              Mark read
            </button>
          </div>
        </article>
      </template>
    </div>
  </div>
</main>

<script>
  function leadsPage() {
    return {
      leads: [], unread: 0, filter: 'all', loading: true,
      async load() {
        this.loading = true;
        try {
          const res = await fetch('/app/api/leads.list.php?filter=' + this.filter + '&limit=50');
          const data = await res.json();
          if (data.success) { this.leads = data.leads; this.unread = data.unread; }
        } catch (e) { /* noop */ }
        this.loading = false;
      },
      async markRead(lead) {
        try {
          await fetch('/app/api/leads.read.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ids: [lead.id] }),
          });
          const idx = this.leads.findIndex(l => l.id === lead.id);
          if (idx >= 0) this.leads[idx] = { ...lead, viewed: true };
          if (this.unread > 0) this.unread--;
        } catch (e) { /* noop */ }
      },
      async markAllRead() {
        try {
          await fetch('/app/api/leads.read.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ all: true }),
          });
          this.leads = this.leads.map(l => ({ ...l, viewed: true }));
          this.unread = 0;
        } catch (e) { /* noop */ }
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
    };
  }
</script>

</body>
</html>
