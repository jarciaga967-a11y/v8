<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pageTitle = 'Dashboard';
$pdo = db();

// Common counters
$totalUsers = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$totalReqs  = (int)$pdo->query('SELECT COUNT(*) FROM document_requests')->fetchColumn();
$pendingReqs= (int)$pdo->query('SELECT COUNT(*) FROM document_requests WHERE status="pending"')->fetchColumn();
$approvedReqs=(int)$pdo->query('SELECT COUNT(*) FROM document_requests WHERE status="approved"')->fetchColumn();
$declinedReqs=(int)$pdo->query('SELECT COUNT(*) FROM document_requests WHERE status="declined"')->fetchColumn();
$totalAnn   = (int)$pdo->query('SELECT COUNT(*) FROM announcements')->fetchColumn();
$totalBiz   = (int)$pdo->query('SELECT COUNT(*) FROM business_listings')->fetchColumn();
$totalInc   = (int)$pdo->query('SELECT COUNT(*) FROM incident_reports')->fetchColumn();
$newInc     = (int)$pdo->query('SELECT COUNT(*) FROM incident_reports WHERE status="new"')->fetchColumn();
$totalDir   = (int)$pdo->query('SELECT COUNT(*) FROM directory_posts')->fetchColumn();

// Per-user counters
$stmt = $pdo->prepare('SELECT COUNT(*) FROM document_requests WHERE user_id = :u'); $stmt->execute([':u'=>$user['id']]);
$myReqsCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM directory_posts WHERE user_id = :u'); $stmt->execute([':u'=>$user['id']]);
$myDirCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM business_listings WHERE user_id = :u'); $stmt->execute([':u'=>$user['id']]);
$myBizCount = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE recipient_id = :u AND is_read = 0'); $stmt->execute([':u'=>$user['id']]);
$myUnreadMsgs = (int)$stmt->fetchColumn();

// Latest announcements (top 3)
$latestAnn = $pdo->query(
    'SELECT a.*, u.full_name, u.role FROM announcements a
     JOIN users u ON u.id = a.user_id
     ORDER BY a.is_pinned DESC, a.created_at DESC LIMIT 5'
)->fetchAll();

// Recent activity from across the system (last 10)
$activity = $pdo->query(
    "(SELECT 'request' AS kind, r.created_at, r.id, r.document_type AS title, u.full_name AS who, r.status AS extra
        FROM document_requests r JOIN users u ON u.id = r.user_id
        ORDER BY r.created_at DESC LIMIT 5)
     UNION ALL
     (SELECT 'announcement', a.created_at, a.id, a.title, u.full_name, a.priority
        FROM announcements a JOIN users u ON u.id = a.user_id
        ORDER BY a.created_at DESC LIMIT 5)
     UNION ALL
     (SELECT 'incident', i.created_at, i.id, i.incident_type, u.full_name, i.status
        FROM incident_reports i JOIN users u ON u.id = i.tanod_id
        ORDER BY i.created_at DESC LIMIT 5)
     UNION ALL
     (SELECT 'directory', d.created_at, d.id, d.title, u.full_name, d.post_type
        FROM directory_posts d JOIN users u ON u.id = d.user_id
        ORDER BY d.created_at DESC LIMIT 5)
     ORDER BY created_at DESC LIMIT 10"
)->fetchAll();

// Last 6 months of requests for mini chart
$monthly = $pdo->query(
    "SELECT DATE_FORMAT(created_at,'%Y-%m') AS ym, COUNT(*) AS c
       FROM document_requests
      WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 6 MONTH)
      GROUP BY ym ORDER BY ym"
)->fetchAll();

// Top notifications
$nq = $pdo->prepare(
    'SELECT * FROM notifications WHERE user_id = :u ORDER BY created_at DESC LIMIT 5'
);
$nq->execute([':u'=>$user['id']]);
$myNotifs = $nq->fetchAll();

include __DIR__ . '/includes/header.php';

$themes = [
    'brand'=>['from'=>'from-brand-500','to'=>'to-brand-700','bg'=>'bg-brand-50','tx'=>'text-brand-700'],
    'green'=>['from'=>'from-emerald-500','to'=>'to-emerald-700','bg'=>'bg-emerald-50','tx'=>'text-emerald-700'],
    'amber'=>['from'=>'from-amber-500','to'=>'to-orange-600','bg'=>'bg-amber-50','tx'=>'text-amber-700'],
    'rose' =>['from'=>'from-rose-500','to'=>'to-pink-600','bg'=>'bg-rose-50','tx'=>'text-rose-700'],
    'indigo'=>['from'=>'from-indigo-500','to'=>'to-indigo-700','bg'=>'bg-indigo-50','tx'=>'text-indigo-700'],
    'cyan' =>['from'=>'from-cyan-500','to'=>'to-sky-700','bg'=>'bg-cyan-50','tx'=>'text-cyan-700'],
];

function stat_card_modern(string $label, $value, string $icon, array $theme, ?string $trend = null) {
    echo '<div class="group relative overflow-hidden bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-lg transition-all duration-300 p-5">';
    echo '  <div class="absolute -top-8 -right-8 h-24 w-24 rounded-full ' . $theme['bg'] . ' opacity-60 group-hover:scale-125 transition"></div>';
    echo '  <div class="relative flex items-start justify-between">';
    echo '    <div>';
    echo '      <div class="text-sm text-slate-500 font-medium">' . e($label) . '</div>';
    echo '      <div class="mt-2 text-3xl font-black text-slate-900">' . e((string)$value) . '</div>';
    if ($trend) echo '<div class="mt-1 text-xs ' . $theme['tx'] . ' font-medium">' . e($trend) . '</div>';
    echo '    </div>';
    echo '    <div class="h-11 w-11 rounded-xl bg-gradient-to-br ' . $theme['from'] . ' ' . $theme['to'] . ' text-white inline-flex items-center justify-center shadow-md"><i class="lucide lucide-' . e($icon) . ' text-lg"></i></div>';
    echo '  </div>';
    echo '</div>';
}
?>

<div class="space-y-6">
  <!-- Welcome banner -->
  <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-brand-600 via-brand-700 to-indigo-800 text-white p-6 sm:p-8 shadow-xl shadow-brand-500/20">
    <div class="absolute -top-20 -right-20 w-72 h-72 rounded-full bg-white/10 blur-3xl"></div>
    <div class="absolute -bottom-20 -left-20 w-72 h-72 rounded-full bg-indigo-400/20 blur-3xl"></div>
    <div class="relative flex flex-wrap items-center justify-between gap-4">
      <div>
        <div class="flex items-center gap-2 text-blue-100/90 text-sm">
          <i class="lucide lucide-calendar"></i> <?= date('l, F j, Y') ?>
        </div>
        <h2 class="mt-2 text-2xl sm:text-3xl font-black">Good day, <?= e(explode(' ', $user['full_name'])[0]) ?>!</h2>
        <p class="mt-1 text-blue-100"><?= e(role_label($user['role'])) ?> · Welcome back to <?= e(APP_NAME) ?>.</p>
      </div>
      <div class="flex gap-2 flex-wrap">
        <a href="<?= url('announcements.php') ?>" class="inline-flex items-center gap-2 rounded-lg bg-white/15 backdrop-blur px-4 py-2 text-sm font-medium hover:bg-white/25 transition">
          <i class="lucide lucide-megaphone"></i> Announcements
        </a>
        <a href="<?= url('messages.php') ?>" class="relative inline-flex items-center gap-2 rounded-lg bg-white/15 backdrop-blur px-4 py-2 text-sm font-medium hover:bg-white/25 transition">
          <i class="lucide lucide-message-circle"></i> Messages
          <?php if ($myUnreadMsgs): ?><span class="inline-flex items-center justify-center min-w-5 h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-bold"><?= $myUnreadMsgs ?></span><?php endif; ?>
        </a>
        <a href="<?= url('profile.php') ?>" class="inline-flex items-center gap-2 rounded-lg bg-white text-brand-700 px-4 py-2 text-sm font-bold hover:bg-blue-50 shadow"><i class="lucide lucide-user"></i> My profile</a>
      </div>
    </div>
  </div>

  <!-- Role-based stat row -->
  <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
  <?php
  switch ($user['role']) {
    case 'admin':
      stat_card_modern('Total users', $totalUsers, 'users', $themes['brand']);
      stat_card_modern('Document requests', $totalReqs, 'file-text', $themes['green'], $pendingReqs . ' pending');
      stat_card_modern('Announcements', $totalAnn, 'megaphone', $themes['amber']);
      stat_card_modern('Incident reports', $totalInc, 'shield-alert', $themes['rose'], $newInc . ' new');
      break;
    case 'secretary':
      stat_card_modern('All requests', $totalReqs, 'file-text', $themes['brand']);
      stat_card_modern('Pending', $pendingReqs, 'clock', $themes['amber'], 'Needs review');
      stat_card_modern('Approved', $approvedReqs, 'check-check', $themes['green']);
      stat_card_modern('Declined', $declinedReqs, 'x-circle', $themes['rose']);
      break;
    case 'kagawad':
      stat_card_modern('Announcements', $totalAnn, 'megaphone', $themes['brand']);
      stat_card_modern('Directory posts', $totalDir, 'users-round', $themes['indigo']);
      stat_card_modern('New reports', $newInc, 'shield-alert', $themes['rose'], 'Pending review');
      stat_card_modern('All reports', $totalInc, 'file-warning', $themes['amber']);
      break;
    case 'captain':
      stat_card_modern('Total users', $totalUsers, 'users', $themes['brand']);
      stat_card_modern('Document requests', $totalReqs, 'file-text', $themes['green']);
      stat_card_modern('Businesses', $totalBiz, 'store', $themes['amber']);
      stat_card_modern('Pending requests', $pendingReqs, 'clock', $themes['rose']);
      break;
    case 'tanod':
      $myRep = $pdo->prepare('SELECT COUNT(*) FROM incident_reports WHERE tanod_id = :u');
      $myRep->execute([':u'=>$user['id']]);
      stat_card_modern('My reports', (int)$myRep->fetchColumn(), 'shield-alert', $themes['brand']);
      stat_card_modern('All reports', $totalInc, 'file-warning', $themes['amber']);
      stat_card_modern('Reviewed',
        (int)$pdo->query('SELECT COUNT(*) FROM incident_reports WHERE status="reviewed"')->fetchColumn(),
        'eye', $themes['indigo']);
      stat_card_modern('Resolved',
        (int)$pdo->query('SELECT COUNT(*) FROM incident_reports WHERE status="resolved"')->fetchColumn(),
        'check-check', $themes['green']);
      break;
    default: // resident
      stat_card_modern('My requests', $myReqsCount, 'file-text', $themes['brand']);
      stat_card_modern('My directory posts', $myDirCount, 'users-round', $themes['indigo']);
      stat_card_modern('My businesses', $myBizCount, 'store', $themes['amber']);
      stat_card_modern('Unread messages', $myUnreadMsgs, 'message-circle', $themes['cyan']);
  }
  ?>
  </div>

  <!-- 3-column main content -->
  <div class="grid lg:grid-cols-3 gap-6">
    <!-- Announcements -->
    <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl shadow-sm">
      <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200">
        <h3 class="font-bold text-slate-900 flex items-center gap-2"><i class="lucide lucide-megaphone text-brand-600"></i> Latest announcements</h3>
        <a href="<?= url('announcements.php') ?>" class="text-sm text-brand-600 font-medium hover:underline">View all <i class="lucide lucide-arrow-right text-xs"></i></a>
      </div>
      <ul class="divide-y divide-slate-100">
        <?php if (!$latestAnn): ?>
          <li class="p-6 text-sm text-slate-500 text-center">No announcements yet.</li>
        <?php else: foreach ($latestAnn as $a):
          $palette = $a['priority'] === 'urgent' ? 'bg-rose-100 text-rose-700'
                   : ($a['priority'] === 'high' ? 'bg-amber-100 text-amber-700' : 'bg-brand-100 text-brand-700');
        ?>
          <li class="p-5 hover:bg-slate-50 transition flex gap-4">
            <div class="h-10 w-10 rounded-xl <?= $palette ?> flex-shrink-0 inline-flex items-center justify-center">
              <i class="lucide lucide-<?= $a['is_pinned'] ? 'pin' : 'megaphone' ?>"></i>
            </div>
            <div class="flex-1 min-w-0">
              <div class="flex items-center justify-between gap-2">
                <h4 class="font-semibold text-slate-900 truncate"><?= e($a['title']) ?></h4>
                <?= status_badge($a['priority']) ?>
              </div>
              <p class="mt-1 text-sm text-slate-600 line-clamp-2"><?= e(mb_strimwidth($a['content'], 0, 180, '…')) ?></p>
              <div class="mt-2 text-xs text-slate-400">By <?= e($a['full_name']) ?> · <?= e(role_label($a['role'])) ?> · <?= format_dt($a['created_at']) ?></div>
            </div>
          </li>
        <?php endforeach; endif; ?>
      </ul>
    </div>

    <!-- Right column: notifications + quick actions -->
    <div class="space-y-6">
      <!-- Notifications widget -->
      <div class="bg-white border border-slate-200 rounded-2xl shadow-sm">
        <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200">
          <h3 class="font-bold text-slate-900 flex items-center gap-2"><i class="lucide lucide-bell text-rose-500"></i> Notifications</h3>
          <a href="<?= url('notifications.php') ?>" class="text-xs text-brand-600 font-medium hover:underline">All</a>
        </div>
        <ul class="divide-y divide-slate-100">
          <?php if (!$myNotifs): ?>
            <li class="p-5 text-sm text-slate-500 text-center">You're all caught up!</li>
          <?php else: foreach ($myNotifs as $n): ?>
            <li class="p-4 flex items-start gap-3 <?= $n['is_read'] ? '' : 'bg-brand-50/30' ?>">
              <div class="h-8 w-8 rounded-full <?= $n['is_read'] ? 'bg-slate-100 text-slate-500' : 'bg-brand-100 text-brand-700' ?> inline-flex items-center justify-center flex-shrink-0">
                <i class="lucide lucide-bell text-sm"></i>
              </div>
              <div class="flex-1 min-w-0">
                <div class="text-sm text-slate-800 truncate"><?= e($n['message']) ?></div>
                <div class="text-xs text-slate-500 mt-0.5"><?= format_dt($n['created_at']) ?></div>
              </div>
              <?php if (!empty($n['link'])): ?>
                <a href="<?= url($n['link']) ?>" class="text-xs text-brand-600 hover:underline self-center">Open</a>
              <?php endif; ?>
            </li>
          <?php endforeach; endif; ?>
        </ul>
      </div>

      <!-- Quick actions -->
      <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
        <h3 class="font-bold text-slate-900 mb-4 flex items-center gap-2"><i class="lucide lucide-zap text-amber-500"></i> Quick actions</h3>
        <div class="space-y-2">
          <?php
          $qa = [];
          switch ($user['role']) {
            case 'admin':
              $qa = [
                ['users.php','Create staff account','user-plus'],
                ['announcements.php','Post an announcement','megaphone'],
                ['analytics.php','View analytics','bar-chart-3'],
                ['users.php','Manage users','user-cog'],
              ]; break;
            case 'secretary':
              $qa = [
                ['documents.php?status=pending','Review pending requests','file-text'],
                ['announcements.php','See announcements','megaphone'],
                ['messages.php','Open messages','message-circle'],
              ]; break;
            case 'kagawad':
              $qa = [
                ['announcements.php','Post announcement','megaphone'],
                ['incidents.php?status=new','Review new reports','shield-alert'],
                ['directory.php','Browse directory','users-round'],
              ]; break;
            case 'captain':
              $qa = [
                ['announcements.php','Post priority announcement','megaphone'],
                ['analytics.php','View analytics','bar-chart-3'],
                ['business.php','See businesses','store'],
              ]; break;
            case 'tanod':
              $qa = [
                ['incidents.php?new=1','Submit incident report','shield-alert'],
                ['incidents.php','My reports','file-warning'],
              ]; break;
            default:
              $qa = [
                ['documents.php?new=1','Request a document','file-text'],
                ['complaints.php','File a complaint','scale'],
                ['appointments.php','Book an appointment','calendar-check'],
                ['directory.php?new=1','Promote your skills','user-plus'],
                ['business.php?new=1','List your business','store'],
                ['messages.php','Check messages','message-circle'],
              ];
          }
          foreach ($qa as [$href,$lbl,$icon]): ?>
            <a href="<?= url($href) ?>" class="group flex items-center gap-3 px-3 py-2.5 rounded-lg border border-slate-200 hover:bg-brand-50 hover:border-brand-300 transition text-sm font-medium text-slate-700 hover:text-brand-700">
              <span class="h-8 w-8 rounded-lg bg-brand-50 text-brand-600 inline-flex items-center justify-center group-hover:bg-brand-600 group-hover:text-white transition">
                <i class="lucide lucide-<?= e($icon) ?>"></i>
              </span>
              <?= e($lbl) ?>
              <i class="lucide lucide-arrow-right ml-auto text-slate-400 group-hover:text-brand-600 group-hover:translate-x-0.5 transition"></i>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Bottom row: activity + mini chart -->
  <div class="grid lg:grid-cols-3 gap-6">
    <!-- Activity feed -->
    <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl shadow-sm">
      <div class="px-5 py-4 border-b border-slate-200">
        <h3 class="font-bold text-slate-900 flex items-center gap-2"><i class="lucide lucide-activity text-emerald-600"></i> Recent activity</h3>
      </div>
      <ul class="divide-y divide-slate-100">
        <?php if (!$activity): ?>
          <li class="p-6 text-sm text-slate-500 text-center">No activity yet.</li>
        <?php else: foreach ($activity as $act):
          $cfg = [
            'request' => ['icon'=>'file-text','color'=>'bg-emerald-100 text-emerald-700','label'=>'Document request'],
            'announcement' => ['icon'=>'megaphone','color'=>'bg-brand-100 text-brand-700','label'=>'Announcement'],
            'incident' => ['icon'=>'shield-alert','color'=>'bg-rose-100 text-rose-700','label'=>'Incident report'],
            'directory' => ['icon'=>'users-round','color'=>'bg-indigo-100 text-indigo-700','label'=>'Directory post'],
          ][$act['kind']] ?? ['icon'=>'circle','color'=>'bg-slate-100 text-slate-700','label'=>'Activity'];
        ?>
          <li class="p-4 flex items-start gap-3 hover:bg-slate-50 transition">
            <div class="h-9 w-9 rounded-xl <?= $cfg['color'] ?> inline-flex items-center justify-center flex-shrink-0">
              <i class="lucide lucide-<?= e($cfg['icon']) ?>"></i>
            </div>
            <div class="flex-1 min-w-0">
              <div class="text-xs uppercase tracking-wide font-semibold text-slate-500"><?= e($cfg['label']) ?></div>
              <div class="text-sm text-slate-800 font-medium truncate"><?= e($act['title']) ?></div>
              <div class="text-xs text-slate-500 mt-0.5"><?= e($act['who']) ?> · <?= format_dt($act['created_at']) ?></div>
            </div>
            <?php if (!empty($act['extra'])): ?>
              <div class="self-center"><?= status_badge($act['extra']) ?></div>
            <?php endif; ?>
          </li>
        <?php endforeach; endif; ?>
      </ul>
    </div>

    <!-- Mini chart -->
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 flex items-center gap-2"><i class="lucide lucide-trending-up text-brand-600"></i> Requests trend</h3>
      <p class="text-xs text-slate-500 mt-1">Last 6 months</p>
      <?php $maxC = 1; foreach ($monthly as $m) if ((int)$m['c'] > $maxC) $maxC = (int)$m['c']; ?>
      <?php if (!$monthly): ?>
        <p class="mt-4 text-sm text-slate-500">No data yet.</p>
      <?php else: ?>
        <div class="mt-5 flex items-end justify-between gap-2 h-40">
          <?php foreach ($monthly as $m):
            $h = max(6, round(((int)$m['c'] / $maxC) * 140)); ?>
            <div class="flex-1 flex flex-col items-center gap-1.5">
              <div class="text-[10px] font-bold text-slate-700"><?= (int)$m['c'] ?></div>
              <div class="w-full bg-gradient-to-t from-brand-600 to-brand-400 rounded-t-md hover:from-brand-700 hover:to-brand-500 transition" style="height: <?= $h ?>px"></div>
              <div class="text-[10px] text-slate-500 font-medium"><?= e(date('M', strtotime($m['ym'] . '-01'))) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <a href="<?= url('analytics.php') ?>" class="mt-4 inline-flex items-center gap-1 text-sm text-brand-600 font-semibold hover:underline">
        View analytics <i class="lucide lucide-arrow-right text-xs"></i>
      </a>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
