<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_role(['admin','captain']);
$pdo = db();
$pageTitle = 'Analytics & Reports';

// CSV export
if (($_GET['export'] ?? '') === 'csv') {
    $reportType = $_GET['report'] ?? 'summary';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="panipone-' . $reportType . '-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($reportType === 'documents') {
        fputcsv($out, ['Tracking','Type','Requester','Status','Pickup Date','Submitted']);
        $q = $pdo->query('SELECT r.tracking_code, r.document_type, u.full_name, r.status, r.pickup_date, r.created_at
                          FROM document_requests r JOIN users u ON u.id = r.user_id
                          ORDER BY r.created_at DESC');
        foreach ($q as $row) fputcsv($out, $row);
    } elseif ($reportType === 'complaints') {
        fputcsv($out, ['Case No','Title','Category','Status','Filed By','Filed At']);
        $q = $pdo->query('SELECT c.case_no, c.title, c.category, c.status, u.full_name, c.created_at
                          FROM complaints c JOIN users u ON u.id = c.user_id
                          ORDER BY c.created_at DESC');
        foreach ($q as $row) fputcsv($out, $row);
    } elseif ($reportType === 'appointments') {
        fputcsv($out, ['Service','Resident','Scheduled At','Status','Queue']);
        $q = $pdo->query('SELECT a.service, u.full_name, a.scheduled_at, a.status, a.queue_no
                          FROM appointments a JOIN users u ON u.id = a.user_id
                          ORDER BY a.scheduled_at DESC');
        foreach ($q as $row) fputcsv($out, $row);
    } else {
        fputcsv($out, ['Metric','Value']);
        fputcsv($out, ['Residents',        (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='resident'")->fetchColumn()]);
        fputcsv($out, ['Document requests',(int)$pdo->query('SELECT COUNT(*) FROM document_requests')->fetchColumn()]);
        fputcsv($out, ['Complaints',       (int)$pdo->query('SELECT COUNT(*) FROM complaints')->fetchColumn()]);
        fputcsv($out, ['Businesses',       (int)$pdo->query('SELECT COUNT(*) FROM business_listings')->fetchColumn()]);
        fputcsv($out, ['Appointments',     (int)$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn()]);
    }
    fclose($out);
    exit;
}

// PDF export (HTML view with print)
if (($_GET['export'] ?? '') === 'pdf') {
    echo '<!doctype html><html><head><title>Analytics report</title>';
    echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
    echo '<style>@media print{.no-print{display:none}}</style></head><body class="p-4">';
    echo '<div class="no-print mb-3"><button class="btn btn-primary" onclick="window.print()">Print / Save as PDF</button> <a class="btn btn-link" href="' . url('analytics.php') . '">Back</a></div>';
    echo '<h1>PanipOne — Analytics report</h1><p>Generated ' . date('M j, Y g:i A') . '</p>';
    echo '<table class="table table-bordered"><thead><tr><th>Metric</th><th>Value</th></tr></thead><tbody>';
    $rowsX = [
        'Total residents'    => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='resident'")->fetchColumn(),
        'Total officials'    => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('secretary','kagawad','captain','tanod')")->fetchColumn(),
        'Document requests'  => (int)$pdo->query('SELECT COUNT(*) FROM document_requests')->fetchColumn(),
        'Approved requests'  => (int)$pdo->query("SELECT COUNT(*) FROM document_requests WHERE status='approved'")->fetchColumn(),
        'Total complaints'   => (int)$pdo->query('SELECT COUNT(*) FROM complaints')->fetchColumn(),
        'Resolved complaints'=> (int)$pdo->query("SELECT COUNT(*) FROM complaints WHERE status='resolved'")->fetchColumn(),
        'Businesses'         => (int)$pdo->query('SELECT COUNT(*) FROM business_listings')->fetchColumn(),
        'Approved businesses'=> (int)$pdo->query("SELECT COUNT(*) FROM business_listings WHERE approval_status='approved'")->fetchColumn(),
        'Directory posts'    => (int)$pdo->query('SELECT COUNT(*) FROM directory_posts')->fetchColumn(),
        'Appointments'       => (int)$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn(),
        'Announcements'      => (int)$pdo->query('SELECT COUNT(*) FROM announcements')->fetchColumn(),
        'Blotter records'    => (int)$pdo->query('SELECT COUNT(*) FROM blotter_records')->fetchColumn(),
    ];
    foreach ($rowsX as $k => $v) echo '<tr><td>' . e($k) . '</td><td>' . (int)$v . '</td></tr>';
    echo '</tbody></table></body></html>';
    exit;
}

$stats = [
    'total_users'        => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'residents'          => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='resident'")->fetchColumn(),
    'officials'          => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('secretary','kagawad','captain','tanod')")->fetchColumn(),
    'total_requests'     => (int)$pdo->query('SELECT COUNT(*) FROM document_requests')->fetchColumn(),
    'pending_requests'   => (int)$pdo->query("SELECT COUNT(*) FROM document_requests WHERE status='pending'")->fetchColumn(),
    'approved_requests'  => (int)$pdo->query("SELECT COUNT(*) FROM document_requests WHERE status='approved'")->fetchColumn(),
    'total_businesses'   => (int)$pdo->query('SELECT COUNT(*) FROM business_listings')->fetchColumn(),
    'directory_posts'    => (int)$pdo->query('SELECT COUNT(*) FROM directory_posts')->fetchColumn(),
    'announcements'      => (int)$pdo->query('SELECT COUNT(*) FROM announcements')->fetchColumn(),
    'complaints'         => (int)$pdo->query('SELECT COUNT(*) FROM complaints')->fetchColumn(),
    'blotter'            => (int)$pdo->query('SELECT COUNT(*) FROM blotter_records')->fetchColumn(),
    'appointments'       => (int)$pdo->query('SELECT COUNT(*) FROM appointments')->fetchColumn(),
];

$monthlyDocs   = $pdo->query("SELECT DATE_FORMAT(created_at,'%Y-%m') ym, COUNT(*) c FROM document_requests
                              WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 12 MONTH) GROUP BY ym ORDER BY ym")->fetchAll();
$monthlyAppts  = $pdo->query("SELECT DATE_FORMAT(created_at,'%Y-%m') ym, COUNT(*) c FROM appointments
                              WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 12 MONTH) GROUP BY ym ORDER BY ym")->fetchAll();
$monthlyResidents = $pdo->query("SELECT DATE_FORMAT(created_at,'%Y-%m') ym, COUNT(*) c FROM users
                                 WHERE role='resident' AND created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 12 MONTH)
                                 GROUP BY ym ORDER BY ym")->fetchAll();
$byRole        = $pdo->query("SELECT role, COUNT(*) c FROM users GROUP BY role")->fetchAll();
$byGender      = $pdo->query("SELECT COALESCE(gender,'unspecified') g, COUNT(*) c FROM users WHERE role='resident' GROUP BY g")->fetchAll();
$complaintCats = $pdo->query("SELECT category, COUNT(*) c FROM complaints GROUP BY category")->fetchAll();
$bizApprovals  = $pdo->query("SELECT approval_status, COUNT(*) c FROM business_listings GROUP BY approval_status")->fetchAll();
$dirCats       = $pdo->query("SELECT COALESCE(category,'Uncategorized') ct, COUNT(*) c FROM directory_posts GROUP BY ct ORDER BY c DESC")->fetchAll();

// Age demographics (residents)
$ageBuckets = $pdo->query("
    SELECT
      SUM(CASE WHEN birthdate IS NULL THEN 1 ELSE 0 END)                        unknown_count,
      SUM(CASE WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 0 AND 12   THEN 1 ELSE 0 END) c_child,
      SUM(CASE WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 13 AND 17  THEN 1 ELSE 0 END) c_teen,
      SUM(CASE WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 18 AND 35  THEN 1 ELSE 0 END) c_youngadult,
      SUM(CASE WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 36 AND 59  THEN 1 ELSE 0 END) c_adult,
      SUM(CASE WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 60              THEN 1 ELSE 0 END) c_senior
    FROM users
    WHERE role='resident'
")->fetch();

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <div class="flex flex-wrap items-center justify-between gap-2">
    <p class="text-sm text-slate-500">Snapshot of community activity. Interactive charts powered by Chart.js.</p>
    <div class="flex gap-2">
      <a href="?export=csv&report=summary"     class="text-sm inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50"><i class="lucide lucide-file-spreadsheet"></i> Export CSV (Excel)</a>
      <a href="?export=csv&report=documents"   class="text-sm inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50"><i class="lucide lucide-file-down"></i> Documents CSV</a>
      <a href="?export=csv&report=complaints"  class="text-sm inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50"><i class="lucide lucide-file-down"></i> Complaints CSV</a>
      <a href="?export=csv&report=appointments"class="text-sm inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-2 hover:bg-slate-50"><i class="lucide lucide-file-down"></i> Appointments CSV</a>
      <a href="?export=pdf" target="_blank"    class="text-sm inline-flex items-center gap-1 rounded-lg bg-brand-600 text-white px-3 py-2 hover:bg-brand-700"><i class="lucide lucide-printer"></i> Print / PDF</a>
    </div>
  </div>

  <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <?php
    $cards = [
        ['Total residents', $stats['residents'],    'users',         'bg-brand-50 text-brand-700'],
        ['Officials',       $stats['officials'],    'shield-check',  'bg-green-50 text-green-700'],
        ['Document requests',$stats['total_requests'],'file-text',   'bg-amber-50 text-amber-700'],
        ['Complaints',      $stats['complaints'],   'scale',         'bg-rose-50 text-rose-700'],
        ['Blotter records', $stats['blotter'],      'book-open',     'bg-rose-50 text-rose-700'],
        ['Businesses',      $stats['total_businesses'],'store',      'bg-amber-50 text-amber-700'],
        ['Directory posts', $stats['directory_posts'],'users-round', 'bg-indigo-50 text-indigo-700'],
        ['Appointments',    $stats['appointments'], 'calendar-check','bg-cyan-50 text-cyan-700'],
    ];
    foreach ($cards as [$lbl,$val,$icon,$cls]): ?>
      <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5 flex items-center gap-4">
        <div class="h-12 w-12 rounded-xl <?= $cls ?> flex items-center justify-center">
          <i class="lucide lucide-<?= e($icon) ?> text-xl"></i>
        </div>
        <div>
          <div class="text-sm text-slate-500"><?= e($lbl) ?></div>
          <div class="text-2xl font-extrabold text-slate-900"><?= (int)$val ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="grid lg:grid-cols-2 gap-6">
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-2 flex items-center gap-2"><i class="lucide lucide-bar-chart-3 text-brand-600"></i> Monthly document requests (12 mo)</h3>
      <canvas id="chDocs" height="160"></canvas>
    </div>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-2 flex items-center gap-2"><i class="lucide lucide-line-chart text-indigo-600"></i> Appointments trend (12 mo)</h3>
      <canvas id="chAppts" height="160"></canvas>
    </div>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-2 flex items-center gap-2"><i class="lucide lucide-area-chart text-emerald-600"></i> Resident growth (12 mo)</h3>
      <canvas id="chResidents" height="160"></canvas>
    </div>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-2 flex items-center gap-2"><i class="lucide lucide-pie-chart text-amber-600"></i> Users by role</h3>
      <canvas id="chRoles" height="160"></canvas>
    </div>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-2 flex items-center gap-2"><i class="lucide lucide-users text-cyan-600"></i> Gender distribution</h3>
      <canvas id="chGender" height="160"></canvas>
    </div>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-2 flex items-center gap-2"><i class="lucide lucide-bar-chart-2 text-rose-600"></i> Age demographics</h3>
      <canvas id="chAge" height="160"></canvas>
    </div>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-2 flex items-center gap-2"><i class="lucide lucide-scale text-rose-600"></i> Complaint categories</h3>
      <canvas id="chComplaints" height="160"></canvas>
    </div>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 mb-2 flex items-center gap-2"><i class="lucide lucide-store text-amber-600"></i> Business approval status</h3>
      <canvas id="chBiz" height="160"></canvas>
    </div>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5 lg:col-span-2">
      <h3 class="font-bold text-slate-900 mb-2 flex items-center gap-2"><i class="lucide lucide-list-checks text-brand-600"></i> Top service / skill categories</h3>
      <canvas id="chCats" height="120"></canvas>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
const palette = ['#2563eb','#16a34a','#f59e0b','#dc2626','#7c3aed','#0ea5e9','#10b981','#ef4444','#eab308','#8b5cf6','#06b6d4','#22c55e','#f97316'];

function lineChart(id, labels, data, label, fill=false){
  return new Chart(document.getElementById(id), {
    type: 'line',
    data: { labels, datasets: [{ label, data, fill, tension:0.3, borderColor:'#2563eb', backgroundColor:'rgba(37,99,235,0.15)' }] },
    options: { responsive:true, plugins:{ legend:{ display:false } } }
  });
}
function barChart(id, labels, data, label, color='#2563eb'){
  return new Chart(document.getElementById(id), {
    type: 'bar',
    data: { labels, datasets: [{ label, data, backgroundColor: color, borderRadius: 6 }] },
    options: { responsive:true, plugins:{ legend:{ display:false } } }
  });
}
function pieChart(id, labels, data){
  return new Chart(document.getElementById(id), {
    type: 'pie',
    data: { labels, datasets: [{ data, backgroundColor: palette }] },
    options: { responsive:true }
  });
}
function doughnutChart(id, labels, data){
  return new Chart(document.getElementById(id), {
    type: 'doughnut',
    data: { labels, datasets: [{ data, backgroundColor: palette }] },
    options: { responsive:true }
  });
}

const months = <?= json_encode(array_map(static fn($r) => date('M Y', strtotime($r['ym'] . '-01')), $monthlyDocs)) ?>;
const docs   = <?= json_encode(array_map(static fn($r) => (int)$r['c'], $monthlyDocs)) ?>;
const apptMonths = <?= json_encode(array_map(static fn($r) => date('M Y', strtotime($r['ym'] . '-01')), $monthlyAppts)) ?>;
const appts      = <?= json_encode(array_map(static fn($r) => (int)$r['c'], $monthlyAppts)) ?>;
const resMonths  = <?= json_encode(array_map(static fn($r) => date('M Y', strtotime($r['ym'] . '-01')), $monthlyResidents)) ?>;
const resCounts  = <?= json_encode(array_map(static fn($r) => (int)$r['c'], $monthlyResidents)) ?>;

barChart('chDocs',   months,     docs,   'Document requests');
lineChart('chAppts', apptMonths, appts,  'Appointments');
lineChart('chResidents', resMonths, resCounts, 'New residents', true);

const roles    = <?= json_encode(array_map(static fn($r) => ucfirst($r['role']), $byRole)) ?>;
const roleData = <?= json_encode(array_map(static fn($r) => (int)$r['c'], $byRole)) ?>;
pieChart('chRoles', roles, roleData);

const gLabels = <?= json_encode(array_map(static fn($r) => ucfirst($r['g']), $byGender)) ?>;
const gData   = <?= json_encode(array_map(static fn($r) => (int)$r['c'], $byGender)) ?>;
doughnutChart('chGender', gLabels, gData);

const ages = <?= json_encode([
    'Children (0–12)' => (int)($ageBuckets['c_child']     ?? 0),
    'Teens (13–17)'   => (int)($ageBuckets['c_teen']      ?? 0),
    '18–35'           => (int)($ageBuckets['c_youngadult']?? 0),
    '36–59'           => (int)($ageBuckets['c_adult']     ?? 0),
    'Seniors (60+)'   => (int)($ageBuckets['c_senior']    ?? 0),
    'Unspecified'     => (int)($ageBuckets['unknown_count']?? 0),
]) ?>;
barChart('chAge', Object.keys(ages), Object.values(ages), 'Residents', '#7c3aed');

const cmpCats = <?= json_encode(array_map(static fn($r) => $r['category'], $complaintCats)) ?>;
const cmpData = <?= json_encode(array_map(static fn($r) => (int)$r['c'], $complaintCats)) ?>;
doughnutChart('chComplaints', cmpCats, cmpData);

const bizLabels = <?= json_encode(array_map(static fn($r) => ucwords(str_replace('_',' ', $r['approval_status'])), $bizApprovals)) ?>;
const bizData   = <?= json_encode(array_map(static fn($r) => (int)$r['c'], $bizApprovals)) ?>;
pieChart('chBiz', bizLabels, bizData);

const dirLabels = <?= json_encode(array_map(static fn($r) => $r['ct'], $dirCats)) ?>;
const dirData   = <?= json_encode(array_map(static fn($r) => (int)$r['c'], $dirCats)) ?>;
barChart('chCats', dirLabels, dirData, 'Posts', '#10b981');
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
