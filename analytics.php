<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_role(['admin','captain']);
$pdo = db();
$pageTitle = 'Analytics';

$stats = [
    'total_users'      => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'residents'        => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='resident'")->fetchColumn(),
    'officials'        => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('secretary','kagawad','captain','tanod')")->fetchColumn(),
    'total_requests'   => (int)$pdo->query('SELECT COUNT(*) FROM document_requests')->fetchColumn(),
    'pending_requests' => (int)$pdo->query("SELECT COUNT(*) FROM document_requests WHERE status='pending'")->fetchColumn(),
    'approved_requests'=> (int)$pdo->query("SELECT COUNT(*) FROM document_requests WHERE status='approved'")->fetchColumn(),
    'declined_requests'=> (int)$pdo->query("SELECT COUNT(*) FROM document_requests WHERE status='declined'")->fetchColumn(),
    'total_businesses' => (int)$pdo->query('SELECT COUNT(*) FROM business_listings')->fetchColumn(),
    'directory_posts'  => (int)$pdo->query('SELECT COUNT(*) FROM directory_posts')->fetchColumn(),
    'announcements'    => (int)$pdo->query('SELECT COUNT(*) FROM announcements')->fetchColumn(),
    'incidents'        => (int)$pdo->query('SELECT COUNT(*) FROM incident_reports')->fetchColumn(),
    'incidents_new'    => (int)$pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status='new'")->fetchColumn(),
];

// Requests by month (last 6 months)
$monthly = $pdo->query(
    "SELECT DATE_FORMAT(created_at,'%Y-%m') AS ym, COUNT(*) AS c
     FROM document_requests
     WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 6 MONTH)
     GROUP BY ym ORDER BY ym"
)->fetchAll();

$byRole = $pdo->query(
    "SELECT role, COUNT(*) AS c FROM users GROUP BY role"
)->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <?php
    $cards = [
        ['Total users',     $stats['total_users'],     'users',         'brand'],
        ['Residents',       $stats['residents'],       'user',          'indigo'],
        ['Officials',       $stats['officials'],       'shield-check',  'green'],
        ['Document requests',$stats['total_requests'], 'file-text',     'amber'],
        ['Pending requests',$stats['pending_requests'],'clock',         'amber'],
        ['Approved',        $stats['approved_requests'],'check-check',  'green'],
        ['Declined',        $stats['declined_requests'],'x-circle',     'rose'],
        ['Businesses',      $stats['total_businesses'],'store',         'brand'],
        ['Directory posts', $stats['directory_posts'], 'users',         'indigo'],
        ['Announcements',   $stats['announcements'],   'megaphone',     'amber'],
        ['Incidents (all)', $stats['incidents'],       'shield-alert',  'rose'],
        ['Incidents (new)', $stats['incidents_new'],   'flag',          'rose'],
    ];
    $colors = [
        'brand'=>'bg-brand-50 text-brand-700',
        'green'=>'bg-green-50 text-green-700',
        'amber'=>'bg-amber-50 text-amber-700',
        'rose' =>'bg-rose-50 text-rose-700',
        'indigo'=>'bg-indigo-50 text-indigo-700',
    ];
    foreach ($cards as [$lbl,$val,$icon,$col]): ?>
      <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5 flex items-center gap-4">
        <div class="h-12 w-12 rounded-xl <?= $colors[$col] ?> flex items-center justify-center">
          <i class="lucide lucide-<?= e($icon) ?> text-xl"></i>
        </div>
        <div>
          <div class="text-sm text-slate-500"><?= e($lbl) ?></div>
          <div class="text-2xl font-extrabold text-slate-900"><?= e((string)$val) ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="grid lg:grid-cols-2 gap-6">
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-4 flex items-center gap-2"><i class="lucide lucide-bar-chart-3 text-brand-600"></i> Document requests (last 6 months)</h3>
      <?php
        $max = 1;
        foreach ($monthly as $m) { if ((int)$m['c'] > $max) $max = (int)$m['c']; }
      ?>
      <?php if (!$monthly): ?>
        <p class="text-slate-500 text-sm">No data yet.</p>
      <?php else: ?>
        <div class="space-y-3">
          <?php foreach ($monthly as $m):
              $pct = round(((int)$m['c'] / $max) * 100); ?>
            <div>
              <div class="flex justify-between text-xs text-slate-600 mb-1">
                <span><?= e(date('M Y', strtotime($m['ym'] . '-01'))) ?></span>
                <span class="font-semibold text-slate-800"><?= (int)$m['c'] ?></span>
              </div>
              <div class="h-2.5 w-full bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full bg-brand-600 rounded-full" style="width: <?= $pct ?>%"></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-4 flex items-center gap-2"><i class="lucide lucide-users text-indigo-600"></i> Users by role</h3>
      <?php $sum = max(1, array_sum(array_column($byRole, 'c'))); ?>
      <div class="space-y-3">
        <?php foreach ($byRole as $r):
            $pct = round(((int)$r['c'] / $sum) * 100); ?>
          <div>
            <div class="flex justify-between text-xs text-slate-600 mb-1">
              <span><?= e(role_label($r['role'])) ?></span>
              <span class="font-semibold text-slate-800"><?= (int)$r['c'] ?> (<?= $pct ?>%)</span>
            </div>
            <div class="h-2.5 w-full bg-slate-100 rounded-full overflow-hidden">
              <div class="h-full bg-indigo-500 rounded-full" style="width: <?= $pct ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
