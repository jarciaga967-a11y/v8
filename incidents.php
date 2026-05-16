<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_role(['admin','kagawad','tanod','captain']);
$pdo = db();
$pageTitle = 'Incident Reports';

$canSubmit = $user['role'] === 'tanod';
$canReview = in_array($user['role'], ['admin','kagawad','captain'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canSubmit) {
        $type = trim($_POST['incident_type'] ?? '');
        $loc = trim($_POST['location'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $when = $_POST['incident_date'] ?? '';

        if ($type === '' || $loc === '' || $desc === '' || $when === '') {
            flash('error','All fields are required.');
        } else {
            try { $img = handle_upload('image', 'incidents', ALLOWED_IMG); }
            catch (RuntimeException $e) { flash('error',$e->getMessage()); redirect('incidents.php'); }

            $stmt = $pdo->prepare(
                'INSERT INTO incident_reports (tanod_id, incident_type, location, description, image_path, incident_date)
                 VALUES (:t, :ty, :l, :d, :i, :w)'
            );
            $stmt->execute([
                ':t'=>$user['id'], ':ty'=>$type, ':l'=>$loc, ':d'=>$desc,
                ':i'=>$img, ':w'=>$when
            ]);
            // Notify kagawads / admins
            $rec = $pdo->query("SELECT id FROM users WHERE role IN ('kagawad','admin') AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($rec as $rid) {
                notify((int)$rid, 'New incident report: ' . $type, 'incidents.php');
            }
            flash('success','Incident report submitted.');
        }
        redirect('incidents.php');
    }

    if ($action === 'review' && $canReview) {
        $id = (int)($_POST['id'] ?? 0);
        $newStatus = in_array($_POST['status'] ?? '', ['new','reviewed','resolved'], true) ? $_POST['status'] : 'new';
        $notes = trim($_POST['notes'] ?? '');

        $stmt = $pdo->prepare(
            'UPDATE incident_reports
             SET status = :s, notes = :n, reviewed_by = :r, reviewed_at = NOW()
             WHERE id = :i'
        );
        $stmt->execute([':s'=>$newStatus, ':n'=>$notes ?: null, ':r'=>$user['id'], ':i'=>$id]);

        $own = $pdo->prepare('SELECT tanod_id, incident_type FROM incident_reports WHERE id = :i');
        $own->execute([':i'=>$id]);
        if ($row = $own->fetch()) {
            notify((int)$row['tanod_id'],
                'Your report "' . $row['incident_type'] . '" is now ' . ucfirst($newStatus) . '.',
                'incidents.php');
        }
        flash('success','Report updated.');
        redirect('incidents.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $row = $pdo->prepare('SELECT tanod_id, status FROM incident_reports WHERE id = :i');
        $row->execute([':i'=>$id]);
        $r = $row->fetch();
        if ($r && ($user['role'] === 'admin' ||
                   ((int)$r['tanod_id'] === (int)$user['id'] && $r['status'] === 'new'))) {
            $pdo->prepare('DELETE FROM incident_reports WHERE id = :i')->execute([':i'=>$id]);
            flash('success','Report removed.');
        }
        redirect('incidents.php');
    }
}

$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$sql = 'SELECT i.*, u.full_name AS tanod_name, r.full_name AS reviewer_name
        FROM incident_reports i
        JOIN users u ON u.id = i.tanod_id
        LEFT JOIN users r ON r.id = i.reviewed_by
        WHERE 1=1';
$params = [];
if ($user['role'] === 'tanod') { $sql .= ' AND i.tanod_id = :me'; $params[':me'] = $user['id']; }
if (in_array($status, ['new','reviewed','resolved'], true)) {
    $sql .= ' AND i.status = :s'; $params[':s'] = $status;
}
if ($q !== '') {
    $sql .= ' AND (i.incident_type LIKE :q OR i.location LIKE :q OR i.description LIKE :q)';
    $params[':q'] = "%$q%";
}
$sql .= ' ORDER BY i.created_at DESC';
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

$openForm = !empty($_GET['new']);

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <?php if ($canSubmit): ?>
    <details class="bg-white border border-slate-200 rounded-2xl shadow-sm" <?= $openForm ? 'open' : '' ?>>
      <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900 flex items-center gap-2">
        <i class="lucide lucide-shield-alert text-rose-600"></i> File a new incident report
      </summary>
      <form method="post" enctype="multipart/form-data" class="p-5 border-t border-slate-200 grid sm:grid-cols-2 gap-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Incident type *</label>
          <input name="incident_type" required placeholder="e.g. Disturbance, Theft, Vehicular accident" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Date &amp; time *</label>
          <input type="datetime-local" name="incident_date" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Location *</label>
          <input name="location" required class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Purok / Street / Landmark">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Description *</label>
          <textarea name="description" rows="4" required class="w-full px-3 py-2 rounded-lg border border-slate-300"></textarea>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Photo / file (optional)</label>
          <input type="file" name="image" accept="image/*" class="w-full text-sm">
        </div>
        <div class="sm:col-span-2 flex justify-end">
          <button class="inline-flex items-center gap-2 rounded-lg bg-rose-600 text-white px-5 py-2 font-medium hover:bg-rose-700">
            <i class="lucide lucide-send"></i> Submit report
          </button>
        </div>
      </form>
    </details>
  <?php endif; ?>

  <form class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[220px]">
      <label class="block text-sm font-medium text-slate-700 mb-1">Search</label>
      <input name="q" value="<?= e($q) ?>" placeholder="Type, location, description…" class="w-full px-3 py-2 rounded-lg border border-slate-300">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
      <select name="status" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach (['new','reviewed','resolved'] as $s): ?>
          <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="rounded-lg bg-slate-800 text-white px-4 py-2 hover:bg-slate-900"><i class="lucide lucide-search"></i> Filter</button>
  </form>

  <div class="grid lg:grid-cols-2 gap-4">
    <?php if (!$rows): ?>
      <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl p-8 text-center text-slate-500">No reports yet.</div>
    <?php else: foreach ($rows as $r): ?>
      <article class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <?php if (!empty($r['image_path'])): ?>
          <img src="<?= e(upload_url($r['image_path'])) ?>" alt="" class="h-48 w-full object-cover">
        <?php endif; ?>
        <div class="p-5">
          <div class="flex items-center justify-between flex-wrap gap-2">
            <h3 class="font-bold text-slate-900"><?= e($r['incident_type']) ?></h3>
            <?= status_badge($r['status']) ?>
          </div>
          <div class="mt-2 text-xs text-slate-500 flex flex-wrap gap-3">
            <span><i class="lucide lucide-map-pin"></i> <?= e($r['location']) ?></span>
            <span><i class="lucide lucide-clock"></i> <?= format_dt($r['incident_date']) ?></span>
            <span><i class="lucide lucide-user-check"></i> <?= e($r['tanod_name']) ?></span>
          </div>
          <p class="mt-3 text-sm text-slate-700 whitespace-pre-wrap"><?= e($r['description']) ?></p>
          <?php if (!empty($r['notes'])): ?>
            <div class="mt-3 text-xs bg-slate-50 border border-slate-200 rounded-lg p-3 text-slate-600">
              <div class="font-semibold text-slate-700">Review notes:</div>
              <?= nl2br(e($r['notes'])) ?>
              <?php if ($r['reviewer_name']): ?>
                <div class="mt-1 text-slate-500">By <?= e($r['reviewer_name']) ?> · <?= format_dt($r['reviewed_at']) ?></div>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <?php if ($canReview): ?>
            <details class="mt-3">
              <summary class="text-sm font-medium text-brand-600 cursor-pointer hover:underline">Review / update status</summary>
              <form method="post" class="mt-2 bg-slate-50 p-3 rounded-lg border border-slate-200 space-y-2">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="review">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <select name="status" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                  <?php foreach (['new','reviewed','resolved'] as $s): ?>
                    <option value="<?= $s ?>" <?= $r['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                  <?php endforeach; ?>
                </select>
                <textarea name="notes" rows="2" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm" placeholder="Review notes (optional)"><?= e($r['notes'] ?? '') ?></textarea>
                <button class="rounded bg-brand-600 text-white text-sm py-1.5 px-4 font-medium hover:bg-brand-700">Save</button>
              </form>
            </details>
          <?php endif; ?>

          <?php if ($user['role'] === 'admin' || ($user['role'] === 'tanod' && (int)$r['tanod_id'] === (int)$user['id'] && $r['status'] === 'new')): ?>
            <form method="post" class="mt-3" data-confirm="Delete this report?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="text-xs text-red-600 hover:underline"><i class="lucide lucide-trash-2"></i> Delete</button>
            </form>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; endif; ?>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
