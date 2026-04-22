<?php
/**
 * App nav shown once user is logged in.
 * @var array $currentUser — populated by the including page
 *
 * Mobile-app-style: single sticky row, tabs on the left, a Settings cog on
 * the right. Unread counts are computed server-side with indexed queries.
 */
require_once __DIR__ . '/../../lib/cache.php';

$active = $active ?? '';

try {
    // Unread leads badge must match the Leads page. That means we can only
    // count matches whose underlying message is still visible (approved) AND
    // whose author the current user hasn't blocked. Single aggregation.
    $blockedIds = Cache::remember(
        'user:' . (string)$currentUser['_id'] . ':blocks:v1',
        300,
        function () use ($currentUser) {
            $ids = [];
            foreach (Db::collection('user_blocks')->find(['blocker_id' => $currentUser['_id']]) as $b) {
                $ids[] = $b['blocked_id'];
            }
            return $ids;
        }
    );
    $msgMatch = [
        'msg.status'  => ['$in' => ['approved', 'approved_with_hold']],
    ];
    if ($blockedIds) $msgMatch['msg.user_id'] = ['$nin' => $blockedIds];

    $pipeline = [
        ['$match'  => ['user_id' => $currentUser['_id'], 'viewed' => false]],
        ['$lookup' => [
            'from'         => 'messages',
            'localField'   => 'message_id',
            'foreignField' => '_id',
            'as'           => 'msg',
        ]],
        ['$unwind' => '$msg'],
        ['$match'  => $msgMatch],
        ['$count'  => 'total'],
    ];
    $agg = Db::collection('user_matches')->aggregate($pipeline)->toArray();
    $unreadLeads = $agg ? (int)$agg[0]['total'] : 0;
} catch (Throwable $e) { $unreadLeads = 0; }

try {
    $unreadDm = Db::collection('dms')->countDocuments([
        'participants'                        => $currentUser['_id'],
        'unread.' . (string)$currentUser['_id'] => ['$gt' => 0],
    ]);
} catch (Throwable $e) { $unreadDm = 0; }

// Short labels so all tabs fit on narrow phones.
$items = [
    ['feed',      '/app/feed.php',      'Feed'],
    ['leads',     '/app/leads.php',     'Leads',   $unreadLeads],
    ['dm',        '/app/dm.php',        'Chats',   $unreadDm],
    ['directory', '/app/directory.php', 'Members'],
];
if (!empty($currentUser['is_admin'])) {
    $items[] = ['admin', '/app/admin.php', 'Admin'];
}
?>
<nav class="an-nav">
  <div class="an-nav-inner">
    <div class="an-tabs no-scrollbar">
      <?php foreach ($items as $it):
        $slug = $it[0]; $href = $it[1]; $label = $it[2]; $badge = $it[3] ?? 0;
        $isActive = $active === $slug;
      ?>
        <a href="<?= $href ?>" class="an-tab<?= $isActive ? ' is-active' : '' ?>">
          <?= htmlspecialchars($label) ?>
          <?php if ($badge > 0): ?>
            <span class="an-badge"><?= (int)$badge ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>

    <a href="/app/settings.php"
       class="an-menu-btn<?= $active === 'settings' ? ' is-active' : '' ?>"
       title="Menu" aria-label="Menu">
      <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24">
        <line x1="4" y1="6"  x2="20" y2="6"/>
        <line x1="4" y1="12" x2="20" y2="12"/>
        <line x1="4" y1="18" x2="20" y2="18"/>
      </svg>
    </a>
  </div>
</nav>
<style>
  /* Dark nav — explicit colors so Tailwind CDN JIT + browser caches can't
     drift away from the design. */
  .an-nav {
    position: sticky; top: 0; z-index: 50;
    background: #0f172a;                   /* slate-900 */
    border-bottom: 1px solid #1f2937;
    color: #e5e7eb;
  }
  .an-nav-inner {
    max-width: 1152px; margin: 0 auto;
    height: 56px; padding: 0 6px;
    display: flex; align-items: center; gap: 4px;
  }
  @media (min-width: 640px) { .an-nav-inner { padding: 0 16px; gap: 8px; } }

  .an-tabs {
    display: flex; align-items: center; gap: 2px;
    flex: 1 1 auto; min-width: 0;
    overflow-x: auto;
  }
  @media (min-width: 640px) { .an-tabs { gap: 4px; } }
  .no-scrollbar { scrollbar-width: none; -ms-overflow-style: none; }
  .no-scrollbar::-webkit-scrollbar { display: none; }

  .an-tab {
    flex-shrink: 0;
    display: inline-flex; align-items: center; gap: 6px;
    padding: 8px 12px;
    border-radius: 8px;
    color: #d1d5db;                        /* gray-300 on dark bg */
    font-size: 0.92rem; font-weight: 500;
    line-height: 1;
    text-decoration: none; white-space: nowrap;
    transition: background 0.15s, color 0.15s;
  }
  @media (min-width: 640px) {
    .an-tab { padding: 8px 14px; font-size: 0.95rem; }
  }
  .an-tab:hover { background: rgba(255,255,255,0.06); color: #fff; }
  .an-tab.is-active {
    color: #fff;
    background: linear-gradient(135deg, #2563eb, #7c3aed);
    font-weight: 600;
  }

  .an-badge {
    padding: 2px 7px;
    font-size: 0.7rem; font-weight: 700;
    border-radius: 9999px;
    background: #ef4444; color: #fff;
    line-height: 1;
  }
  .an-tab.is-active .an-badge { background: rgba(255,255,255,0.25); }

  .an-menu-btn {
    flex-shrink: 0;
    width: 40px; height: 40px;
    display: inline-flex; align-items: center; justify-content: center;
    border-radius: 8px;
    color: #d1d5db;
    transition: background 0.15s, color 0.15s;
  }
  .an-menu-btn:hover { background: rgba(255,255,255,0.08); color: #fff; }
  .an-menu-btn.is-active { background: rgba(255,255,255,0.12); color: #fff; }
</style>
