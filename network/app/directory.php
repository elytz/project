<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = Auth::requireUser();

$pageTitle = 'Directory';
$active = 'directory';
include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/nav_app.php';
?>

<main class="flex-1 px-4 py-6" x-data="directoryPage()" x-init="load()">
  <div class="max-w-6xl mx-auto">
    <div class="mb-6 flex items-end justify-between gap-4 flex-wrap">
      <div>
        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Directory</h1>
        <p class="mt-1 text-gray-600 text-sm">Browse members. Reach out to anyone you'd like to connect with.</p>
      </div>
    </div>

    <!-- Filters -->
    <div class="bg-white border border-gray-200 rounded-xl p-4 mb-4 grid gap-3 grid-cols-1 sm:grid-cols-4">
      <div class="sm:col-span-2">
        <input type="search" x-model.debounce.400ms="q" @input="reload()"
               placeholder="Search name, bio, what they do…"
               class="field-input">
      </div>
      <div>
        <select x-model="role" @change="reload()" class="field-input">
          <option value="">All roles</option>
          <template x-for="r in facets.roles" :key="r">
            <option :value="r" x-text="r"></option>
          </template>
        </select>
      </div>
      <div>
        <select x-model="country" @change="reload()" class="field-input">
          <option value="">All countries</option>
          <template x-for="c in facets.countries" :key="c">
            <option :value="c" x-text="c"></option>
          </template>
        </select>
      </div>
    </div>

    <div class="mb-4 text-sm text-gray-500"
         x-text="loading ? 'Loading…' : (total + ' member' + (total === 1 ? '' : 's'))"></div>

    <!-- Members grid -->
    <div class="grid gap-4 grid-cols-1 sm:grid-cols-2 lg:grid-cols-3">
      <template x-for="m in members" :key="m.id">
        <a :href="'/app/profile.php?u=' + m.id"
           class="bg-white border border-gray-200 rounded-2xl p-5 hover:border-brand hover:shadow-md transition block">
          <div class="flex items-start gap-3">
            <img :src="window.avatarUrl(m.id, 128)" :alt="m.name"
                 class="w-14 h-14 rounded-full border border-gray-200 flex-shrink-0">
            <div class="flex-1 min-w-0">
              <div class="font-semibold text-gray-900 truncate" x-text="m.name"></div>
              <div class="text-xs text-gray-500 truncate" x-text="[m.role, [m.city, m.country].filter(Boolean).join(', ')].filter(Boolean).join(' · ')"></div>
              <p class="mt-2 text-sm text-gray-700 line-clamp-2" x-text="m.what_you_do"></p>

              <div class="mt-3 space-y-1" x-show="m.what_i_solve || m.what_i_expect">
                <div class="text-xs text-gray-600 line-clamp-1" x-show="m.what_i_solve">
                  <span class="text-green-700 font-semibold">Solves:</span>
                  <span x-text="m.what_i_solve"></span>
                </div>
                <div class="text-xs text-gray-600 line-clamp-1" x-show="m.what_i_expect">
                  <span class="text-blue-700 font-semibold">Wants:</span>
                  <span x-text="m.what_i_expect"></span>
                </div>
              </div>

              <template x-if="m.interests && m.interests.length">
                <div class="mt-3 flex flex-wrap gap-1.5">
                  <template x-for="tag in m.interests.slice(0, 3)" :key="tag">
                    <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600"
                          x-text="tag"></span>
                  </template>
                  <template x-if="m.interests.length > 3">
                    <span class="text-xs px-2 py-0.5 text-gray-400"
                          x-text="'+' + (m.interests.length - 3)"></span>
                  </template>
                </div>
              </template>
            </div>
          </div>
        </a>
      </template>
    </div>

    <template x-if="!loading && members.length === 0">
      <div class="text-center py-16 text-gray-500">
        <p>No members match these filters.</p>
        <button @click="q=''; role=''; country=''; reload()" class="mt-2 text-sm text-brand hover:underline">Clear filters</button>
      </div>
    </template>

    <!-- Pagination -->
    <div class="mt-8 flex items-center justify-center gap-4" x-show="pages > 1">
      <button @click="prev()" :disabled="page <= 1"
              class="px-4 py-2 rounded-full border border-gray-300 text-gray-700 disabled:opacity-40 disabled:cursor-not-allowed text-sm font-medium">
        Previous
      </button>
      <span class="text-sm text-gray-500">Page <span x-text="page"></span> of <span x-text="pages"></span></span>
      <button @click="next()" :disabled="page >= pages"
              class="px-4 py-2 rounded-full border border-gray-300 text-gray-700 disabled:opacity-40 disabled:cursor-not-allowed text-sm font-medium">
        Next
      </button>
    </div>
  </div>
</main>

<script>
  function directoryPage() {
    return {
      q: '', role: '', country: '', tag: '',
      page: 1, pages: 1, total: 0,
      members: [], facets: { roles: [], countries: [] },
      loading: false,
      async load() {
        this.loading = true;
        try {
          const params = new URLSearchParams({
            q: this.q, role: this.role, country: this.country, page: String(this.page),
          });
          const res = await fetch('/app/api/directory.php?' + params.toString());
          const data = await res.json();
          if (data.success) {
            this.members = data.members;
            this.total = data.total;
            this.pages = data.pages;
            this.facets = data.facets;
          }
        } catch (e) { /* noop */ }
        this.loading = false;
      },
      reload() { this.page = 1; this.load(); },
      prev() { if (this.page > 1) { this.page--; this.load(); window.scrollTo(0,0); } },
      next() { if (this.page < this.pages) { this.page++; this.load(); window.scrollTo(0,0); } },
    };
  }
</script>

<style>
  .line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
</style>

</body>
</html>
