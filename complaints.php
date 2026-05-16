<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Complaints & Blotter';

$isHandler  = in_array($user['role'], ['admin','secretary','kagawad','captain','tanod'], true);
$canFile    = $user['role'] === 'resident' || $isHandler;
$categories = complaint_categories();
$statuses   = [
    'pending_review'      => 'Pending Review',
    'under_investigation' => 'Under Investigation',
    'scheduled_mediation' => 'Scheduled for Mediation',
    'scheduled_hearing'   => 'Scheduled for Hearing',
    'resolved'            => 'Resolved',
    'dismissed'           => 'Dismissed',
    'escalated'           => 'Escalated',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canFile) {
        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $respondent = trim($_POST['respondent_name'] ?? '');
        $incidentDate = trim($_POST['incident_date'] ?? '');
        $incidentLocation = trim($_POST['incident_location'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $witnessName = trim($_POST['witness_name'] ?? '');
        $witnessContact = trim($_POST['witness_contact'] ?? '');

        $errors = [];
        if ($title === '')                              $errors[] = 'Title is required.';
        if (!in_array($category, $categories, true))    $errors[] = 'A valid category is required.';
        if ($respondent === '')                         $errors[] = 'Respondent name is required.';
        if ($incidentDate === '')                       $errors[] = 'Incident date is required.';
        if ($incidentLocation === '')                   $errors[] = 'Incident location is required.';
        if ($description === '')                        $errors[] = 'Description is required.';

        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect('complaints.php');
        }

        $caseNo = gen_code('CMP', 6);
        $stmt = $pdo->prepare(
            'INSERT INTO complaints (
                user_id, case_no, title, category, respondent_name, incident_date,
                incident_location, description, witness_name, witness_contact
             ) VALUES (
                :u, :cn, :t, :c, :rn, :dt, :loc, :d, :wn, :wc
             )'
        );
        $stmt->execute([
            ':u'  => $user['id'],
            ':cn' => $caseNo,
            ':t'  => $title,
            ':c'  => $category,
            ':rn' => $respondent,
            ':dt' => date('Y-m-d H:i:s', strtotime($incidentDate)),
            ':loc'=> $incidentLocation,
            ':d'  => $description,
            ':wn' => $witnessName ?: null,
            ':wc' => $witnessContact ?: null,
        ]);
        $newId = (int)$pdo->lastInsertId();

        // Optional evidence upload (multi-file)
        if (!empty($_FILES['evidence']) && is_array($_FILES['evidence']['name'])) {
            $files = $_FILES['evidence'];
            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                if ($files['error'][$i] !== UPLOAD_ERR_OK)     continue;

                $_FILES['_e'] = [
                    'name'     => $files['name'][$i],
                    'type'     => $files['type'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error'    => $files['error'][$i],
                    'size'     => $files['size'][$i],
                ];
                try {
                    $path = handle_upload('_e', 'complaints', ['jpg','jpeg','png','pdf']);
                    if ($path) {
                        $pdo->prepare(
                            'INSERT INTO complaint_evidence
                              (complaint_id, file_path, original_name, mime_type, size_bytes, uploaded_by)
                             VALUES (:c,:p,:o,:m,:s,:u)'
                        )->execute([
                            ':c'=>$newId, ':p'=>$path,
                            ':o'=>$files['name'][$i],
                            ':m'=>$files['type'][$i],
                            ':s'=>(int)$files['size'][$i],
                            ':u'=>$user['id']
                        ]);
                    }
                } catch (RuntimeException $ex) {
                    flash('error', 'Evidence: ' . $ex->getMessage());
                }
                unset($_FILES['_e']);
            }
        }

        // Notify handlers
        $recipients = $pdo->query("SELECT id FROM users WHERE role IN ('secretary','kagawad','captain','admin') AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($recipients as $rid) {
            notify((int)$rid, 'New complaint filed: ' . $title . ' (' . $caseNo . ')', 'complaints.php');
        }
        audit_log((int)$user['id'], 'complaint_file', 'complaints', $newId, ['case'=>$caseNo]);
        flash('success','Complaint filed. Case number: ' . $caseNo);
        redirect('complaints.php');
    }

    if ($action === 'update_status' && $isHandler) {
        $id = (int)($_POST['id'] ?? 0);
        $newStatus = $_POST['status'] ?? '';
        if (!isset($statuses[$newStatus])) {
            flash('error','Invalid status.'); redirect('complaints.php');
        }
        $resolution = trim($_POST['resolution'] ?? '');

        $sql = 'UPDATE complaints SET status = :s, handled_by = :h, resolution = :r';
        $params = [':s'=>$newStatus, ':h'=>$user['id'], ':r'=>$resolution ?: null, ':i'=>$id];
        if (in_array($newStatus, ['resolved','dismissed'], true)) {
            $sql .= ', resolved_at = NOW()';
        }
        $sql .= ' WHERE id = :i';
        $pdo->prepare($sql)->execute($params);

        $cur = $pdo->prepare('SELECT user_id, title, case_no FROM complaints WHERE id=:i');
        $cur->execute([':i'=>$id]); $row = $cur->fetch();
        if ($row) {
            notify_all_channels((int)$row['user_id'],
                'Complaint ' . $row['case_no'] . ' (' . $row['title'] . ') is now: ' . $statuses[$newStatus],
                'complaints.php');
        }
        audit_log((int)$user['id'], 'complaint_status', 'complaints', $id, ['status'=>$newStatus]);
        flash('success','Status updated.');
        redirect('complaints.php');
    }

    if ($action === 'schedule_mediation' && $isHandler) {
        $id = (int)($_POST['id'] ?? 0);
        $at = $_POST['scheduled_at'] ?? '';
        $loc = trim($_POST['location'] ?? '');
        if ($at === '') { flash('error','Schedule date/time required.'); redirect('complaints.php'); }

        $pdo->prepare(
            'INSERT INTO mediation_schedule (complaint_id, scheduled_at, location, mediator_id)
             VALUES (:c,:s,:l,:m)'
        )->execute([
            ':c'=>$id, ':s'=>date('Y-m-d H:i:s', strtotime($at)),
            ':l'=>$loc ?: null, ':m'=>$user['id']
        ]);
        $pdo->prepare('UPDATE complaints SET status="scheduled_mediation", handled_by=:u WHERE id=:i')
            ->execute([':u'=>$user['id'], ':i'=>$id]);
        $cur = $pdo->prepare('SELECT user_id, title, case_no FROM complaints WHERE id=:i');
        $cur->execute([':i'=>$id]); $row = $cur->fetch();
        if ($row) notify_all_channels((int)$row['user_id'],
            'Mediation scheduled for ' . $row['case_no'] . ' on ' . date('M j, Y g:i A', strtotime($at)),
            'complaints.php');
        audit_log((int)$user['id'], 'complaint_mediation', 'complaints', $id);
        flash('success','Mediation scheduled.');
        redirect('complaints.php');
    }

    if ($action === 'schedule_hearing' && $isHandler) {
        $id = (int)($_POST['id'] ?? 0);
        $at = $_POST['scheduled_at'] ?? '';
        $loc = trim($_POST['location'] ?? '');
        if ($at === '') { flash('error','Schedule date/time required.'); redirect('complaints.php'); }

        $pdo->prepare(
            'INSERT INTO hearing_schedule (complaint_id, scheduled_at, location, presiding_officer_id)
             VALUES (:c,:s,:l,:o)'
        )->execute([
            ':c'=>$id, ':s'=>date('Y-m-d H:i:s', strtotime($at)),
            ':l'=>$loc ?: null, ':o'=>$user['id']
        ]);
        $pdo->prepare('UPDATE complaints SET status="scheduled_hearing", handled_by=:u WHERE id=:i')
            ->execute([':u'=>$user['id'], ':i'=>$id]);
        $cur = $pdo->prepare('SELECT user_id, title, case_no FROM complaints WHERE id=:i');
        $cur->execute([':i'=>$id]); $row = $cur->fetch();
        if ($row) notify_all_channels((int)$row['user_id'],
            'Hearing scheduled for ' . $row['case_no'] . ' on ' . date('M j, Y g:i A', strtotime($at)),
            'complaints.php');
        audit_log((int)$user['id'], 'complaint_hearing', 'complaints', $id);
        flash('success','Hearing scheduled.');
        redirect('complaints.php');
    }

    if ($action === 'create_blotter' && $isHandler) {
        $id = (int)($_POST['id'] ?? 0);
        $cur = $pdo->prepare('SELECT * FROM complaints WHERE id=:i');
        $cur->execute([':i'=>$id]); $c = $cur->fetch();
        if (!$c) { flash('error','Complaint not found.'); redirect('complaints.php'); }

        $bNo = gen_code('BLT', 6);
        $pdo->prepare(
            'INSERT INTO blotter_records
              (complaint_id, blotter_no, entry_date, complainant, respondent, nature, narrative, recorded_by)
             VALUES (:c,:b,NOW(),:cp,:rs,:n,:nr,:u)'
        )->execute([
            ':c'=>$id, ':b'=>$bNo,
            ':cp'=>$c['user_id'], ':rs'=>$c['respondent_name'],
            ':n'=>$c['category'], ':nr'=>$c['description'], ':u'=>$user['id']
        ]);
        audit_log((int)$user['id'], 'blotter_create', 'blotter_records', (int)$pdo->lastInsertId(), ['blotter'=>$bNo]);
        flash('success','Blotter recorded: ' . $bNo);
        redirect('complaints.php');
    }
}

// Filters / listing
$statusFilter = $_GET['status'] ?? '';
$catFilter    = $_GET['cat']    ?? '';
$q            = trim($_GET['q'] ?? '');

$sql = 'SELECT c.*, u.full_name AS complainant_name
          FROM complaints c
          JOIN users u ON u.id = c.user_id
         WHERE c.deleted_at IS NULL';
$params = [];
if (!$isHandler) { $sql .= ' AND c.user_id = :me'; $params[':me'] = $user['id']; }
if (isset($statuses[$statusFilter])) { $sql .= ' AND c.status = :s'; $params[':s'] = $statusFilter; }
if (in_array($catFilter, $categories, true)) { $sql .= ' AND c.category = :ct'; $params[':ct'] = $catFilter; }
if ($q !== '') {
    $sql .= ' AND (c.title LIKE :q OR c.case_no LIKE :q OR c.respondent_name LIKE :q OR u.full_name LIKE :q)';
    $params[':q'] = "%$q%";
}
$sql .= ' ORDER BY c.created_at DESC';
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

// Evidence + schedules lookup
$evidence = [];
$schedules = [];
if ($rows) {
    $ids = array_map(static fn($r) => (int)$r['id'], $rows);
    $in  = implode(',', $ids);
    foreach ($pdo->query("SELECT * FROM complaint_evidence WHERE complaint_id IN ($in) ORDER BY created_at") as $e) {
        $evidence[(int)$e['complaint_id']][] = $e;
    }
    foreach ($pdo->query("SELECT 'mediation' AS kind, complaint_id, scheduled_at, location FROM mediation_schedule WHERE complaint_id IN ($in)
                         UNION ALL
                         SELECT 'hearing'    AS kind, complaint_id, scheduled_at, location FROM hearing_schedule    WHERE complaint_id IN ($in)
                         ORDER BY scheduled_at") as $s) {
        $schedules[(int)$s['complaint_id']][] = $s;
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <details class="bg-white border border-slate-200 rounded-2xl shadow-sm">
    <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900 flex items-center gap-2">
      <i class="lucide lucide-scale text-rose-600"></i> File a new complaint
    </summary>
    <form method="post" enctype="multipart/form-data" class="p-5 border-t border-slate-200 grid sm:grid-cols-2 gap-4" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="sm:col-span-2">
        <label class="block text-sm font-medium text-slate-700 mb-1">Complaint Title <span class="text-red-600">*</span></label>
        <input name="title" required class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Short summary of the complaint">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Complaint Type <span class="text-red-600">*</span></label>
        <select name="category" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
          <option value="">— select —</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= e($c) ?>"><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Respondent Name <span class="text-red-600">*</span></label>
        <input name="respondent_name" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Incident Date <span class="text-red-600">*</span></label>
        <input name="incident_date" type="datetime-local" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Incident Location <span class="text-red-600">*</span></label>
        <input name="incident_location" required class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Street, purok, landmark">
      </div>
      <div class="sm:col-span-2">
        <label class="block text-sm font-medium text-slate-700 mb-1">Description <span class="text-red-600">*</span></label>
        <textarea name="description" required rows="4" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Describe what happened in detail"></textarea>
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Witness Name</label>
        <input name="witness_name" class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Witness Contact</label>
        <input name="witness_contact" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Phone / email">
      </div>
      <div class="sm:col-span-2">
        <label class="block text-sm font-medium text-slate-700 mb-1">Evidence (JPG, PNG, PDF — up to 5MB each)</label>
        <input type="file" name="evidence[]" multiple accept=".jpg,.jpeg,.png,.pdf" class="w-full text-sm">
        <small class="text-xs text-slate-500">You may attach photos, documents, or screenshots.</small>
      </div>
      <div class="sm:col-span-2 flex justify-end">
        <button class="inline-flex items-center gap-2 rounded-lg bg-rose-600 text-white px-5 py-2 font-medium hover:bg-rose-700">
          <i class="lucide lucide-send"></i> File complaint
        </button>
      </div>
    </form>
  </details>

  <form class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[220px]">
      <label class="block text-sm font-medium text-slate-700 mb-1">Search</label>
      <input name="q" value="<?= e($q) ?>" placeholder="Case no., title, respondent…" class="w-full px-3 py-2 rounded-lg border border-slate-300">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Type</label>
      <select name="cat" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All types</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= e($c) ?>" <?= $catFilter===$c?'selected':'' ?>><?= e($c) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
      <select name="status" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach ($statuses as $k=>$lbl): ?>
          <option value="<?= e($k) ?>" <?= $statusFilter===$k?'selected':'' ?>><?= e($lbl) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="rounded-lg bg-slate-800 text-white px-4 py-2 hover:bg-slate-900"><i class="lucide lucide-search"></i> Filter</button>
  </form>

  <div class="grid gap-4">
    <?php if (!$rows): ?>
      <div class="bg-white border border-slate-200 rounded-2xl p-8 text-center text-slate-500">No complaints found.</div>
    <?php else: foreach ($rows as $r): ?>
      <article class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
        <div class="flex items-start justify-between gap-4 flex-wrap">
          <div>
            <div class="flex items-center gap-2 flex-wrap">
              <span class="font-mono text-xs text-rose-700 bg-rose-50 px-2 py-0.5 rounded-full"><?= e($r['case_no']) ?></span>
              <?= status_badge($r['status']) ?>
              <span class="text-xs px-2 py-0.5 rounded-full bg-slate-100 text-slate-700"><?= e($r['category']) ?></span>
            </div>
            <h3 class="mt-1 font-bold text-slate-900 text-lg"><?= e($r['title']) ?></h3>
            <p class="text-xs text-slate-500 mt-1">Filed by <strong class="text-slate-700"><?= e($r['complainant_name']) ?></strong> · <?= format_dt($r['created_at']) ?></p>
          </div>
          <div class="text-right text-xs text-slate-500">
            <div><i class="lucide lucide-user-x"></i> Respondent: <strong class="text-slate-700"><?= e($r['respondent_name']) ?></strong></div>
            <div><i class="lucide lucide-calendar"></i> <?= format_dt($r['incident_date']) ?></div>
            <div><i class="lucide lucide-map-pin"></i> <?= e($r['incident_location']) ?></div>
          </div>
        </div>

        <p class="mt-3 text-sm text-slate-700 whitespace-pre-wrap"><?= e($r['description']) ?></p>

        <?php if (!empty($evidence[(int)$r['id']])): ?>
          <div class="mt-3 flex flex-wrap gap-2 text-xs">
            <?php foreach ($evidence[(int)$r['id']] as $ev): ?>
              <a class="inline-flex items-center gap-1 rounded-md bg-slate-100 text-slate-700 px-2 py-1 hover:bg-slate-200" target="_blank" href="<?= e(upload_url($ev['file_path'])) ?>">
                <i class="lucide lucide-paperclip"></i> <?= e($ev['original_name'] ?? basename($ev['file_path'])) ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($schedules[(int)$r['id']])): ?>
          <div class="mt-3 grid sm:grid-cols-2 gap-2 text-xs text-slate-600">
            <?php foreach ($schedules[(int)$r['id']] as $sc): ?>
              <div class="rounded-lg border border-slate-200 px-3 py-2 bg-slate-50">
                <div class="font-semibold text-slate-800"><i class="lucide lucide-calendar-clock text-brand-600"></i> <?= e(ucfirst($sc['kind'])) ?></div>
                <div><?= format_dt($sc['scheduled_at']) ?><?php if ($sc['location']): ?> · <?= e($sc['location']) ?><?php endif; ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($isHandler): ?>
          <div class="mt-4 grid md:grid-cols-3 gap-3">
            <details class="rounded-lg border border-slate-200 p-3">
              <summary class="text-xs font-semibold cursor-pointer">Update status</summary>
              <form method="post" class="mt-2 space-y-2">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_status">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <select name="status" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                  <?php foreach ($statuses as $k=>$lbl): ?>
                    <option value="<?= e($k) ?>" <?= $r['status']===$k?'selected':'' ?>><?= e($lbl) ?></option>
                  <?php endforeach; ?>
                </select>
                <textarea name="resolution" rows="2" placeholder="Resolution / notes" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm"><?= e($r['resolution'] ?? '') ?></textarea>
                <button class="w-full text-sm bg-brand-600 text-white rounded py-1.5 font-medium hover:bg-brand-700">Save</button>
              </form>
            </details>
            <details class="rounded-lg border border-slate-200 p-3">
              <summary class="text-xs font-semibold cursor-pointer">Schedule mediation</summary>
              <form method="post" class="mt-2 space-y-2">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="schedule_mediation">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="datetime-local" name="scheduled_at" required class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                <input type="text" name="location" placeholder="Location" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                <button class="w-full text-sm bg-indigo-600 text-white rounded py-1.5 font-medium hover:bg-indigo-700">Schedule</button>
              </form>
            </details>
            <details class="rounded-lg border border-slate-200 p-3">
              <summary class="text-xs font-semibold cursor-pointer">Schedule hearing</summary>
              <form method="post" class="mt-2 space-y-2">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="schedule_hearing">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="datetime-local" name="scheduled_at" required class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                <input type="text" name="location" placeholder="Location" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                <button class="w-full text-sm bg-sky-600 text-white rounded py-1.5 font-medium hover:bg-sky-700">Schedule</button>
              </form>
            </details>
          </div>
          <div class="mt-3">
            <form method="post" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="create_blotter">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="text-xs px-3 py-1.5 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 font-semibold inline-flex items-center gap-1"><i class="lucide lucide-book-open"></i> Record in blotter</button>
            </form>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; endif; ?>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
