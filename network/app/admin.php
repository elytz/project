<?php
require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/auth.php';

$currentUser = Auth::requireAdmin();

$pageTitle = 'Admin';
$active = '';
include __DIR__ . '/partials/head.php';
include __DIR__ . '/partials/nav_app.php';
?>

<main class="flex-1 px-4 py-6" x-data="adminPage()" x-init="init()">
  <div class="max-w-6xl mx-auto">
    <div class="mb-6">
      <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">Admin</h1>
      <p class="mt-1 text-gray-600 text-sm">Community control panel.</p>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap gap-2 mb-6 border-b border-gray-200">
      <template x-for="t in tabs" :key="t.id">
        <button @click="switchTab(t.id)"
                class="px-4 py-2 text-sm font-medium border-b-2 -mb-px transition"
                :class="tab === t.id ? 'border-brand text-brand' : 'border-transparent text-gray-500 hover:text-gray-800'">
          <span x-text="t.label"></span>
          <span x-show="t.badge" class="ml-1 bg-brand text-white text-xs rounded-full px-1.5" x-text="t.badge"></span>
        </button>
      </template>
    </div>

    <!-- STATS -->
    <section x-show="tab === 'stats'" class="grid grid-cols-2 md:grid-cols-4 gap-4">
      <template x-if="stats">
        <div class="contents">
          <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-xs text-gray-500 uppercase tracking-wide">Members</div>
            <div class="text-2xl font-bold mt-1" x-text="stats.members.total"></div>
            <div class="text-xs text-gray-500 mt-1">+<span x-text="stats.members.new_7d"></span> in 7d · <span x-text="stats.members.active_7d"></span> active</div>
          </div>
          <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-xs text-gray-500 uppercase tracking-wide">Group messages</div>
            <div class="text-2xl font-bold mt-1" x-text="stats.messages.total"></div>
            <div class="text-xs text-gray-500 mt-1"><span x-text="stats.messages.day"></span> in 24h · <span x-text="stats.messages.pending"></span> pending</div>
          </div>
          <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-xs text-gray-500 uppercase tracking-wide">Open reports</div>
            <div class="text-2xl font-bold mt-1 text-red-600" x-text="stats.reports.open"></div>
            <div class="text-xs text-gray-500 mt-1"><span x-text="stats.reports.total"></span> lifetime</div>
          </div>
          <div class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="text-xs text-gray-500 uppercase tracking-wide">Moderation 24h</div>
            <div class="text-2xl font-bold mt-1" x-text="stats.moderation.audits_24h"></div>
            <div class="text-xs text-gray-500 mt-1"><span x-text="stats.moderation.rejections_24h"></span> rejections · <span x-text="stats.moderation.errors_24h"></span> errors</div>
          </div>
        </div>
      </template>
    </section>

    <!-- MEMBERS -->
    <section x-show="tab === 'members'">
      <div class="mb-4 flex flex-wrap gap-3 items-center">
        <input type="search" x-model.debounce.400ms="memberQ" @input="loadMembers()"
               placeholder="Search name or email" class="field-input max-w-sm">
        <select x-model="memberStatus" @change="loadMembers()" class="field-input max-w-xs">
          <option value="all">All</option>
          <option value="unverified">Unverified</option>
          <option value="banned">Banned</option>
        </select>
      </div>
      <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
            <tr>
              <th class="text-left px-4 py-3">Member</th>
              <th class="text-left px-4 py-3">Role</th>
              <th class="text-left px-4 py-3">Status</th>
              <th class="text-left px-4 py-3">Joined</th>
              <th class="text-right px-4 py-3">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <template x-for="m in members" :key="m.id">
              <tr>
                <td class="px-4 py-3">
                  <a :href="'/app/profile.php?u=' + m.id" class="font-medium text-gray-900 hover:text-brand" x-text="m.name"></a>
                  <div class="text-xs text-gray-500" x-text="m.email"></div>
                </td>
                <td class="px-4 py-3 text-gray-600" x-text="m.role"></td>
                <td class="px-4 py-3">
                  <span x-show="m.is_banned" class="text-xs bg-red-100 text-red-700 px-2 py-0.5 rounded-full">Banned</span>
                  <span x-show="!m.is_banned && !m.is_verified" class="text-xs bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full">Unverified</span>
                  <span x-show="!m.is_banned && m.is_verified" class="text-xs bg-green-100 text-green-700 px-2 py-0.5 rounded-full">Active</span>
                  <span x-show="m.is_admin" class="text-xs bg-brand-bg text-brand px-2 py-0.5 rounded-full ml-1">Admin</span>
                </td>
                <td class="px-4 py-3 text-gray-500 text-xs" x-text="m.joined_at"></td>
                <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                  <button x-show="!m.is_banned"   @click="memberAction(m, 'ban')"           class="text-xs text-red-600 hover:underline">Ban</button>
                  <button x-show="m.is_banned"    @click="memberAction(m, 'unban')"         class="text-xs text-gray-600 hover:underline">Unban</button>
                  <button x-show="!m.is_admin"    @click="memberAction(m, 'make_admin')"    class="text-xs text-brand hover:underline">Make admin</button>
                  <button x-show="m.is_admin"     @click="memberAction(m, 'revoke_admin')"  class="text-xs text-gray-600 hover:underline">Revoke admin</button>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
      <div class="mt-4 flex items-center justify-between text-sm" x-show="memberPages > 1">
        <button @click="memberPage > 1 && (memberPage--, loadMembers())" :disabled="memberPage <= 1"
                class="px-3 py-1.5 border rounded-full disabled:opacity-40">Previous</button>
        <span class="text-gray-500">Page <span x-text="memberPage"></span> / <span x-text="memberPages"></span></span>
        <button @click="memberPage < memberPages && (memberPage++, loadMembers())" :disabled="memberPage >= memberPages"
                class="px-3 py-1.5 border rounded-full disabled:opacity-40">Next</button>
      </div>
    </section>

    <!-- MODERATION -->
    <section x-show="tab === 'moderation'">
      <div class="mb-4 flex gap-2">
        <template x-for="f in ['flagged','rejected','hidden','hold','all']" :key="f">
          <button @click="modFilter=f; loadMod()"
                  class="px-3 py-1.5 rounded-full border text-sm"
                  :class="modFilter === f ? 'border-brand bg-brand text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
                  x-text="f"></button>
        </template>
      </div>
      <div class="space-y-3">
        <template x-for="m in modMessages" :key="m.id">
          <article class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="flex items-center gap-2 text-xs text-gray-500 mb-2">
              <span class="font-medium text-gray-900" x-text="m.user_name"></span>
              <span class="px-1.5 py-0.5 rounded bg-gray-100 text-gray-700" x-text="m.tag"></span>
              <span class="px-1.5 py-0.5 rounded" :class="modBadge(m.status)" x-text="m.status"></span>
              <span x-show="m.rule_broken" class="text-gray-400">rule <span x-text="m.rule_broken"></span></span>
              <span x-text="window.relTime(m.created_at)"></span>
            </div>
            <p class="text-gray-800 whitespace-pre-wrap" x-text="m.text"></p>
            <p x-show="m.rejection_reason" class="text-sm text-red-600 mt-2" x-text="'Reason: ' + m.rejection_reason"></p>
            <div class="mt-3 flex gap-2">
              <button @click="modAction(m, 'approve')" class="text-xs px-3 py-1.5 rounded-full border border-green-300 text-green-700 hover:bg-green-50">Approve</button>
              <button @click="modAction(m, 'reject')"  class="text-xs px-3 py-1.5 rounded-full border border-red-300 text-red-700 hover:bg-red-50">Reject</button>
              <button @click="modAction(m, 'hide')"    class="text-xs px-3 py-1.5 rounded-full border border-gray-300 text-gray-700 hover:bg-gray-50">Hide</button>
              <button @click="modAction(m, 'delete')"  class="text-xs px-3 py-1.5 rounded-full border border-gray-300 text-gray-700 hover:bg-gray-50">Delete</button>
            </div>
          </article>
        </template>
        <div x-show="!loadingMod && modMessages.length === 0" class="text-center py-10 text-gray-500">No messages here.</div>
      </div>
    </section>

    <!-- REPORTS -->
    <section x-show="tab === 'reports'">
      <div class="space-y-3">
        <template x-for="r in reports" :key="r.id">
          <article class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="flex items-center gap-2 text-xs text-gray-500 mb-2">
              <span>Reported by <span class="font-medium text-gray-900" x-text="r.reporter.name || r.reporter.email"></span></span>
              <span x-text="window.relTime(r.created_at)"></span>
              <span class="px-1.5 py-0.5 rounded bg-gray-100" x-text="r.target_type"></span>
              <span class="px-1.5 py-0.5 rounded" :class="r.status === 'open' ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-600'" x-text="r.status"></span>
            </div>
            <p class="text-gray-800 mb-3" x-text="'“' + r.reason + '”'"></p>
            <template x-if="r.target && r.target.type === 'message'">
              <div class="bg-gray-50 border border-gray-200 rounded-lg p-3 text-sm">
                <div class="text-xs text-gray-500 mb-1"><span x-text="r.target.user_name"></span> · <span x-text="r.target.tag"></span> · <span x-text="r.target.status"></span></div>
                <div class="whitespace-pre-wrap" x-text="r.target.text"></div>
              </div>
            </template>
            <template x-if="r.target && r.target.type === 'user'">
              <div class="text-sm text-gray-700">
                Target user: <a :href="'/app/profile.php?u=' + r.target.id" class="text-brand" x-text="r.target.name"></a>
              </div>
            </template>
            <div class="mt-3 flex gap-2" x-show="r.status === 'open'">
              <button @click="reportAction(r, 'resolve')" class="text-xs px-3 py-1.5 rounded-full border border-green-300 text-green-700 hover:bg-green-50">Resolve</button>
              <button @click="reportAction(r, 'dismiss')" class="text-xs px-3 py-1.5 rounded-full border border-gray-300 text-gray-700 hover:bg-gray-50">Dismiss</button>
            </div>
          </article>
        </template>
        <div x-show="!loadingReports && reports.length === 0" class="text-center py-10 text-gray-500">No reports.</div>
      </div>
    </section>

    <!-- RULES -->
    <section x-show="tab === 'rules'">
      <div class="flex items-end justify-between mb-4 flex-wrap gap-3">
        <p class="text-sm text-gray-600 max-w-xl">
          Edit the rules the AI moderator applies. Changes go live on the next worker tick — no redeploy.
        </p>
        <button @click="openRule(null)" class="btn-brand text-sm py-2 px-4">New rule</button>
      </div>
      <div class="space-y-2">
        <template x-for="r in rules" :key="r.id">
          <div class="bg-white border border-gray-200 rounded-xl p-4 flex items-start gap-3">
            <div class="w-10 h-10 rounded-full bg-brand-gradient flex items-center justify-center text-white font-bold flex-shrink-0" x-text="r.number"></div>
            <div class="flex-1">
              <div class="flex items-center gap-2 flex-wrap">
                <span class="font-semibold" x-text="r.name"></span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="r.severity === 'hard' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700'" x-text="r.severity"></span>
                <span class="text-xs px-2 py-0.5 rounded-full" :class="r.active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600'" x-text="r.active ? 'active' : 'inactive'"></span>
              </div>
              <p class="text-sm text-gray-600 mt-1" x-text="r.description"></p>
            </div>
            <div class="flex-shrink-0 flex gap-2">
              <button @click="openRule(r)" class="text-xs text-brand hover:underline">Edit</button>
              <button @click="deleteRule(r)" class="text-xs text-red-600 hover:underline">Delete</button>
            </div>
          </div>
        </template>
      </div>

      <!-- Rule editor modal -->
      <div x-show="ruleOpen" x-transition.opacity
           class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4"
           style="display:none;" @click.self="ruleOpen = false">
        <div class="bg-white rounded-2xl shadow-xl max-w-lg w-full p-6">
          <h3 class="text-lg font-semibold mb-4" x-text="editingRule?.id ? 'Edit rule' : 'New rule'"></h3>
          <div class="space-y-4">
            <div class="grid grid-cols-3 gap-3">
              <div>
                <label class="field-label">Number</label>
                <input type="number" x-model.number="editingRule.number" min="0" class="field-input">
              </div>
              <div class="col-span-2">
                <label class="field-label">Name</label>
                <input type="text" x-model="editingRule.name" maxlength="120" class="field-input">
              </div>
            </div>
            <div>
              <label class="field-label">Description</label>
              <textarea x-model="editingRule.description" rows="3" maxlength="600" class="field-input"></textarea>
            </div>
            <div class="flex gap-4">
              <label class="flex items-center gap-2 text-sm">
                <span>Severity:</span>
                <select x-model="editingRule.severity" class="field-input py-1">
                  <option value="soft">Soft</option>
                  <option value="hard">Hard</option>
                </select>
              </label>
              <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" x-model="editingRule.active">
                <span>Active</span>
              </label>
            </div>
            <div x-show="ruleError" class="text-sm text-red-700" x-text="ruleError"></div>
            <div class="flex justify-end gap-3">
              <button @click="ruleOpen=false" class="px-4 py-2 rounded-full border border-gray-300 text-gray-700 text-sm">Cancel</button>
              <button @click="saveRule()" class="btn-brand text-sm py-2 px-5" x-text="savingRule ? 'Saving…' : 'Save'"></button>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- TAGS -->
    <section x-show="tab === 'tags'" class="space-y-6">
      <div x-show="tagSuggestions.length" class="bg-amber-50 border border-amber-200 rounded-2xl p-5">
        <h2 class="text-lg font-semibold mb-1">Pending suggestions</h2>
        <p class="text-sm text-gray-700 mb-4">
          The moderation worker noticed these topics in posts but has no matching tag. Promote the ones worth keeping; reject the rest so they're not re-suggested.
        </p>
        <div class="space-y-2">
          <template x-for="s in tagSuggestions" :key="s.id">
            <div class="flex flex-wrap items-center gap-2 bg-white border border-amber-200 rounded-lg px-3 py-2">
              <span class="font-semibold text-gray-900" x-text="s.slug"></span>
              <span class="text-xs text-gray-500" x-text="'suggested in ' + s.count + ' post' + (s.count === 1 ? '' : 's')"></span>
              <input x-model="s.label" placeholder="Label" class="field-input flex-1 min-w-[120px] max-w-[200px] text-sm py-1.5">
              <select x-model="s.category" class="field-input text-sm py-1.5 w-auto">
                <template x-for="c in tagCategories" :key="c">
                  <option :value="c" x-text="c"></option>
                </template>
              </select>
              <button @click="promoteSuggestion(s)" class="text-sm font-semibold text-emerald-700 hover:bg-emerald-100 px-3 py-1.5 rounded">Promote</button>
              <button @click="rejectSuggestion(s)" class="text-sm text-red-600 hover:bg-red-50 px-3 py-1.5 rounded">Reject</button>
            </div>
          </template>
        </div>
      </div>

      <div class="bg-white border border-gray-200 rounded-2xl p-5 shadow-sm">
        <h2 class="text-lg font-semibold mb-1">Tag vocabulary</h2>
        <p class="text-sm text-gray-600 mb-4">
          Posts are auto-tagged with these labels by the moderation worker; user interests are matched against the same set.
          Deactivate a tag to stop using it for new posts (existing matches remain).
        </p>

        <div class="flex flex-wrap items-end gap-2 mb-5 pb-5 border-b border-gray-100">
          <div>
            <label class="field-label">Slug</label>
            <input x-model="tagDraft.slug" placeholder="e.g. solana" class="field-input" maxlength="30">
          </div>
          <div>
            <label class="field-label">Label</label>
            <input x-model="tagDraft.label" placeholder="e.g. Solana" class="field-input" maxlength="60">
          </div>
          <div>
            <label class="field-label">Category</label>
            <select x-model="tagDraft.category" class="field-input">
              <template x-for="c in tagCategories" :key="c">
                <option :value="c" x-text="c"></option>
              </template>
            </select>
          </div>
          <button @click="createTag()" class="btn-brand text-sm py-2.5 px-5">Add tag</button>
          <span x-show="tagError" class="text-sm text-red-600" x-text="tagError"></span>
        </div>

        <template x-for="cat in tagCategories" :key="cat">
          <div class="mb-4" x-show="tags.some(t => t.category === cat)">
            <div class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2" x-text="cat"></div>
            <div class="flex flex-wrap gap-2">
              <template x-for="t in tags.filter(x => x.category === cat)" :key="t.id">
                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full border text-sm"
                     :class="t.active ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-gray-200 bg-gray-50 text-gray-500'">
                  <span class="font-medium" x-text="t.slug"></span>
                  <span class="text-xs text-gray-500" x-text="'(' + t.label + ')'"></span>
                  <button @click="toggleTag(t)" class="text-xs underline" x-text="t.active ? 'deactivate' : 'activate'"></button>
                  <button @click="deleteTag(t)" class="text-xs text-red-600 hover:underline">×</button>
                </div>
              </template>
            </div>
          </div>
        </template>
      </div>
    </section>

    <!-- DONATIONS -->
    <section x-show="tab === 'donations'">
      <div class="mb-4 flex gap-2 flex-wrap">
        <template x-for="f in ['pending','verified','all']" :key="f">
          <button @click="donationStatus=f; loadDonations()"
                  class="px-3 py-1.5 rounded-full border text-sm"
                  :class="donationStatus === f ? 'border-brand bg-brand text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
                  x-text="f"></button>
        </template>
      </div>
      <div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
            <tr>
              <th class="text-left px-4 py-3">Donor</th>
              <th class="text-left px-4 py-3">Method</th>
              <th class="text-left px-4 py-3">Amount</th>
              <th class="text-left px-4 py-3">Tx ref</th>
              <th class="text-left px-4 py-3">When</th>
              <th class="text-right px-4 py-3">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <template x-for="d in donations" :key="d.id">
              <tr>
                <td class="px-4 py-3">
                  <div class="font-medium" x-text="d.display_name"></div>
                  <div class="text-xs text-gray-500" x-show="d.note" x-text="d.note"></div>
                </td>
                <td class="px-4 py-3 text-gray-600">
                  <span class="capitalize" x-text="d.method"></span>
                  <span class="text-xs text-gray-400" x-show="d.network" x-text="' · ' + d.network"></span>
                </td>
                <td class="px-4 py-3 text-gray-900 font-medium" x-text="d.amount"></td>
                <td class="px-4 py-3 text-gray-500 font-mono text-xs break-all max-w-[260px]" x-text="d.tx_ref"></td>
                <td class="px-4 py-3 text-gray-500 text-xs" x-text="window.relTime(d.created_at)"></td>
                <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                  <button x-show="!d.verified" @click="donationAction(d, 'verify')"
                          class="text-xs text-green-700 hover:underline">Verify</button>
                  <button x-show="d.verified" @click="donationAction(d, 'unverify')"
                          class="text-xs text-gray-600 hover:underline">Un-verify</button>
                  <button @click="donationAction(d, 'delete')"
                          class="text-xs text-red-600 hover:underline">Delete</button>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
        <div x-show="donations.length === 0" class="px-4 py-10 text-center text-sm text-gray-500">No donations in this bucket.</div>
      </div>
    </section>

    <!-- FEEDBACK -->
    <section x-show="tab === 'feedback'">
      <div class="mb-4 flex gap-2 flex-wrap items-center">
        <span class="text-xs text-gray-500 uppercase tracking-wide">Status:</span>
        <template x-for="s in ['open','resolved','all']" :key="s">
          <button @click="feedbackStatus=s; loadFeedback()"
                  class="px-3 py-1.5 rounded-full border text-sm"
                  :class="feedbackStatus === s ? 'border-brand bg-brand text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
                  x-text="s"></button>
        </template>
        <span class="text-xs text-gray-500 uppercase tracking-wide ml-3">Type:</span>
        <template x-for="t in ['all','bug','feature','other']" :key="t">
          <button @click="feedbackType=t; loadFeedback()"
                  class="px-3 py-1.5 rounded-full border text-sm"
                  :class="feedbackType === t ? 'border-brand bg-brand text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
                  x-text="t"></button>
        </template>
      </div>
      <div class="space-y-3">
        <template x-for="f in feedback" :key="f.id">
          <article class="bg-white border border-gray-200 rounded-xl p-4">
            <div class="flex items-center gap-2 text-xs text-gray-500 mb-2 flex-wrap">
              <span class="px-2 py-0.5 rounded font-medium"
                    :class="f.type === 'bug' ? 'bg-red-100 text-red-700' : (f.type === 'feature' ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-700')"
                    x-text="f.type"></span>
              <span class="font-medium text-gray-900" x-text="f.user_name || f.user_email"></span>
              <span x-text="window.relTime(f.created_at)"></span>
              <span class="ml-auto px-2 py-0.5 rounded"
                    :class="f.status === 'open' ? 'bg-amber-100 text-amber-700' : 'bg-green-100 text-green-700'"
                    x-text="f.status"></span>
            </div>
            <div class="font-semibold" x-text="f.subject"></div>
            <p class="mt-2 text-sm text-gray-700 whitespace-pre-wrap" x-text="f.message"></p>
            <div class="mt-3 flex gap-2">
              <button x-show="f.status === 'open'" @click="feedbackAction(f, 'resolve')"
                      class="text-xs px-3 py-1.5 rounded-full border border-green-300 text-green-700 hover:bg-green-50">Mark resolved</button>
              <button x-show="f.status !== 'open'" @click="feedbackAction(f, 'reopen')"
                      class="text-xs px-3 py-1.5 rounded-full border border-gray-300 text-gray-700 hover:bg-gray-50">Reopen</button>
              <button @click="feedbackAction(f, 'delete')"
                      class="text-xs px-3 py-1.5 rounded-full border border-red-300 text-red-700 hover:bg-red-50">Delete</button>
            </div>
          </article>
        </template>
        <div x-show="feedback.length === 0" class="text-center py-10 text-gray-500">No feedback in this bucket.</div>
      </div>
    </section>

    <!-- SETTINGS -->
    <section x-show="tab === 'settings'" class="space-y-6">
      <p class="text-sm text-gray-600">
        Admin-editable runtime settings. SMTP credentials stay in <code>.env</code> (change on the server).
        Anything you set here overrides the corresponding <code>.env</code> value on the next page load.
      </p>

      <!-- UPI -->
      <div class="bg-white border border-gray-200 rounded-xl p-5">
        <h3 class="font-semibold mb-3">UPI (India)</h3>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="field-label">UPI ID / VPA</label>
            <input type="text" x-model="siteSettings.upi_id" class="field-input" placeholder="aanasolutions@upi">
          </div>
          <div>
            <label class="field-label">UPI QR image path</label>
            <input type="text" x-model="siteSettings.upi_qr" class="field-input" placeholder="/assets/upi.png">
            <p class="mt-1 text-xs text-gray-500">Drop the QR PNG into <code>/assets/</code> and put the path here.</p>
          </div>
        </div>
      </div>

      <!-- USDT -->
      <div class="bg-white border border-gray-200 rounded-xl p-5">
        <div class="flex items-center justify-between mb-3">
          <h3 class="font-semibold">USDT wallet addresses</h3>
          <button @click="addUsdtRow()" type="button" class="text-sm text-brand hover:underline">+ Add network</button>
        </div>
        <p class="text-xs text-gray-500 mb-3">
          Each row is one network donors can pick on the donate page. Leave the list empty to hide the USDT tab.
        </p>
        <div class="space-y-3" x-show="siteSettings.usdt_networks.length > 0">
          <template x-for="(n, idx) in siteSettings.usdt_networks" :key="idx">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-end border-t border-gray-100 pt-3 first:border-t-0 first:pt-0">
              <div class="md:col-span-3">
                <label class="field-label">Network</label>
                <select x-model="n.slug" class="field-input">
                  <template x-for="o in usdtSlugOptions" :key="o.slug">
                    <option :value="o.slug" x-text="o.label"></option>
                  </template>
                </select>
              </div>
              <div class="md:col-span-3">
                <label class="field-label">Label (shown to donors)</label>
                <input type="text" x-model="n.label" class="field-input" placeholder="Ethereum (ERC20)">
              </div>
              <div class="md:col-span-4">
                <label class="field-label">Wallet address</label>
                <input type="text" x-model="n.address" class="field-input" placeholder="0x... or T...">
              </div>
              <div class="md:col-span-2">
                <label class="field-label">QR image path</label>
                <input type="text" x-model="n.qr" class="field-input" placeholder="/assets/usdt-erc20.png">
              </div>
              <div class="md:col-span-12 -mt-1">
                <button type="button" @click="removeUsdtRow(idx)" class="text-xs text-red-600 hover:underline">Remove this row</button>
              </div>
            </div>
          </template>
        </div>
        <div x-show="siteSettings.usdt_networks.length === 0" class="text-sm text-gray-500 py-4 text-center">
          No networks configured. Donors won't see the USDT tab until you add at least one.
        </div>
      </div>

      <!-- Gumroad + Tawk -->
      <div class="bg-white border border-gray-200 rounded-xl p-5">
        <h3 class="font-semibold mb-3">Other</h3>
        <div class="space-y-3">
          <div>
            <label class="field-label">Gumroad URL</label>
            <input type="url" x-model="siteSettings.gumroad_url" class="field-input" placeholder="https://aanasolutions.gumroad.com/coffee">
          </div>
          <div>
            <label class="field-label">Tawk.to widget ID</label>
            <input type="text" x-model="siteSettings.tawk_id" class="field-input" placeholder="6793342c825083258e0a6ed1/1iibg7kep">
            <p class="mt-1 text-xs text-gray-500">Used on public pages only. Leave blank to disable.</p>
          </div>
        </div>
      </div>

      <div x-show="settingsError" class="bg-red-50 border border-red-200 text-red-700 rounded-lg px-4 py-3 text-sm" x-text="settingsError"></div>
      <div x-show="settingsSaved" class="bg-green-50 border border-green-200 text-green-800 rounded-lg px-4 py-3 text-sm">Saved.</div>
      <div class="pt-1">
        <button @click="saveSettings()" class="btn-brand" :disabled="settingsSaving" x-text="settingsSaving ? 'Saving…' : 'Save settings'"></button>
      </div>
    </section>

  </div>
</main>

<script>
  function adminPage() {
    return {
      tab: 'stats',
      stats: null,
      members: [], memberQ: '', memberStatus: 'all', memberPage: 1, memberPages: 1,
      modMessages: [], modFilter: 'flagged', loadingMod: false,
      reports: [], loadingReports: false,
      rules: [], ruleOpen: false, editingRule: {}, savingRule: false, ruleError: '',
      tabs: [
        { id: 'stats',      label: 'Stats' },
        { id: 'members',    label: 'Members' },
        { id: 'moderation', label: 'Moderation' },
        { id: 'reports',    label: 'Reports' },
        { id: 'rules',      label: 'Rules' },
        { id: 'tags',       label: 'Tags' },
        { id: 'donations',  label: 'Donations' },
        { id: 'feedback',   label: 'Feedback' },
        { id: 'settings',   label: 'Settings' },
      ],
      donations: [], donationStatus: 'pending',
      feedback: [], feedbackStatus: 'open', feedbackType: 'all',
      siteSettings: { upi_id: '', upi_qr: '', gumroad_url: '', tawk_id: '', usdt_networks: [] },
      settingsSaving: false, settingsSaved: false, settingsError: '',
      usdtSlugOptions: [
        { slug: 'erc20',     label: 'Ethereum (ERC20)' },
        { slug: 'trc20',     label: 'Tron (TRC20)' },
        { slug: 'bep20',     label: 'BNB Chain (BEP20)' },
        { slug: 'polygon',   label: 'Polygon' },
        { slug: 'arbitrum',  label: 'Arbitrum' },
        { slug: 'solana',    label: 'Solana' },
        { slug: 'optimism',  label: 'Optimism' },
        { slug: 'base',      label: 'Base' },
        { slug: 'avalanche', label: 'Avalanche' },
      ],

      async init() { this.switchTab('stats'); },

      switchTab(id) {
        this.tab = id;
        if (id === 'stats')      this.loadStats();
        if (id === 'members')    this.loadMembers();
        if (id === 'moderation') this.loadMod();
        if (id === 'reports')    this.loadReports();
        if (id === 'rules')      this.loadRules();
        if (id === 'tags')       this.loadTags();
        if (id === 'donations')  this.loadDonations();
        if (id === 'feedback')   this.loadFeedback();
        if (id === 'settings')   this.loadSettings();
      },

      tags: [], tagDraft: { slug: '', label: '', category: 'tech' }, tagError: '',
      tagCategories: ['tech', 'domain', 'function', 'intent', 'geo', 'other'],
      tagSuggestions: [],

      async loadTags() {
        const r = await fetch('/app/api/admin.tags.php');
        const d = await r.json();
        if (d.success) {
          this.tags = d.tags;
          this.tagSuggestions = (d.suggestions || []).map(s => ({ ...s, label: s.slug.replace(/-/g, ' '), category: 'other' }));
        }
      },
      async promoteSuggestion(s) {
        if (!s.label) { alert('Enter a label'); return; }
        const r = await fetch('/app/api/admin.tags.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'promote_suggestion', id: s.id, label: s.label, category: s.category }),
        });
        const d = await r.json();
        if (!d.success) { alert(d.error || 'Failed'); return; }
        if (d.already_existed) alert(d.message || 'Tag already existed');
        this.loadTags();
      },
      async rejectSuggestion(s) {
        await fetch('/app/api/admin.tags.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'reject_suggestion', id: s.id }),
        });
        this.loadTags();
      },
      async createTag() {
        this.tagError = '';
        if (!this.tagDraft.slug || !this.tagDraft.label) { this.tagError = 'Slug and label required'; return; }
        const r = await fetch('/app/api/admin.tags.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'create', ...this.tagDraft }),
        });
        const d = await r.json();
        if (!d.success) { this.tagError = d.error || 'Failed'; return; }
        this.tagDraft = { slug: '', label: '', category: this.tagDraft.category };
        this.loadTags();
      },
      async toggleTag(t) {
        await fetch('/app/api/admin.tags.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'toggle', id: t.id, active: !t.active }),
        });
        this.loadTags();
      },
      async deleteTag(t) {
        if (!confirm(`Delete tag "${t.slug}"? Existing matches stay; new posts won't get this tag.`)) return;
        await fetch('/app/api/admin.tags.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'delete', id: t.id }),
        });
        this.loadTags();
      },

      async loadSettings() {
        const r = await fetch('/app/api/admin.settings.php');
        const d = await r.json();
        if (d.success) {
          this.siteSettings = {
            upi_id: d.settings.upi_id || '',
            upi_qr: d.settings.upi_qr || '',
            gumroad_url: d.settings.gumroad_url || '',
            tawk_id: d.settings.tawk_id || '',
            usdt_networks: Array.isArray(d.settings.usdt_networks) ? d.settings.usdt_networks : [],
          };
        }
      },
      addUsdtRow() {
        this.siteSettings.usdt_networks.push({ slug: 'erc20', label: '', address: '', qr: '' });
      },
      removeUsdtRow(idx) {
        this.siteSettings.usdt_networks.splice(idx, 1);
      },
      async saveSettings() {
        this.settingsSaving = true; this.settingsSaved = false; this.settingsError = '';
        try {
          const r = await fetch('/app/api/admin.settings.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(this.siteSettings),
          });
          const d = await r.json();
          if (!r.ok || !d.success) throw new Error(d.error || 'Save failed');
          this.settingsSaved = true;
          setTimeout(() => this.settingsSaved = false, 2500);
        } catch (e) { this.settingsError = e.message; }
        finally { this.settingsSaving = false; }
      },

      async loadFeedback() {
        const p = new URLSearchParams({ status: this.feedbackStatus, type: this.feedbackType });
        const r = await fetch('/app/api/admin.feedback.php?' + p.toString());
        const d = await r.json();
        if (d.success) this.feedback = d.feedback;
      },
      async feedbackAction(f, action) {
        const r = await fetch('/app/api/admin.feedback.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id: f.id, action }),
        });
        const res = await r.json();
        if (res.success) this.loadFeedback();
        else alert(res.error || 'Action failed');
      },

      async loadDonations() {
        const r = await fetch('/app/api/admin.donations.php?status=' + encodeURIComponent(this.donationStatus));
        const d = await r.json();
        if (d.success) this.donations = d.donations;
      },
      async donationAction(d, action) {
        const r = await fetch('/app/api/admin.donations.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ id: d.id, action }),
        });
        const res = await r.json();
        if (res.success) this.loadDonations();
        else alert(res.error || 'Action failed');
      },

      async loadStats() {
        const r = await fetch('/app/api/admin.stats.php');
        const d = await r.json();
        if (d.success) this.stats = d;
      },

      async loadMembers() {
        const p = new URLSearchParams({ q: this.memberQ, status: this.memberStatus, page: String(this.memberPage) });
        const r = await fetch('/app/api/admin.members.php?' + p.toString());
        const d = await r.json();
        if (d.success) { this.members = d.members; this.memberPages = d.pages; }
      },
      async memberAction(m, action) {
        const r = await fetch('/app/api/admin.members.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ user_id: m.id, action }),
        });
        const d = await r.json();
        if (d.success) this.loadMembers();
        else alert(d.error || 'Action failed');
      },

      async loadMod() {
        this.loadingMod = true;
        const r = await fetch('/app/api/admin.moderation.php?filter=' + encodeURIComponent(this.modFilter));
        const d = await r.json();
        if (d.success) this.modMessages = d.messages;
        this.loadingMod = false;
      },
      async modAction(m, action) {
        const r = await fetch('/app/api/admin.moderation.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ message_id: m.id, action }),
        });
        const d = await r.json();
        if (d.success) this.loadMod();
        else alert(d.error || 'Action failed');
      },
      modBadge(status) {
        return {
          rejected: 'bg-red-100 text-red-700',
          hidden: 'bg-gray-200 text-gray-700',
          approved: 'bg-green-100 text-green-700',
          approved_with_hold: 'bg-amber-100 text-amber-700',
          pending: 'bg-amber-100 text-amber-700',
        }[status] || 'bg-gray-100 text-gray-600';
      },

      async loadReports() {
        this.loadingReports = true;
        const r = await fetch('/app/api/admin.reports.php?status=open');
        const d = await r.json();
        if (d.success) this.reports = d.reports;
        this.loadingReports = false;
      },
      async reportAction(r, action) {
        const res = await fetch('/app/api/admin.reports.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ report_id: r.id, action }),
        });
        const d = await res.json();
        if (d.success) this.loadReports();
        else alert(d.error || 'Action failed');
      },

      async loadRules() {
        const r = await fetch('/app/api/admin.rules.php');
        const d = await r.json();
        if (d.success) this.rules = d.rules;
      },
      openRule(r) {
        this.editingRule = r ? { ...r } : { id: '', number: 0, name: '', description: '', severity: 'soft', active: true };
        this.ruleError = '';
        this.ruleOpen = true;
      },
      async saveRule() {
        this.savingRule = true; this.ruleError = '';
        try {
          const r = await fetch('/app/api/admin.rules.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'upsert', ...this.editingRule }),
          });
          const d = await r.json();
          if (!r.ok || !d.success) throw new Error(d.error || 'Save failed');
          this.ruleOpen = false; this.loadRules();
        } catch (e) { this.ruleError = e.message; }
        finally { this.savingRule = false; }
      },
      async deleteRule(r) {
        if (!confirm('Delete rule ' + r.number + ' (' + r.name + ')?')) return;
        const res = await fetch('/app/api/admin.rules.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'delete', id: r.id }),
        });
        const d = await res.json();
        if (d.success) this.loadRules();
      },
    };
  }
</script>

</body>
</html>
