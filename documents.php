<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Document Requests';

$isStaff   = in_array($user['role'], ['admin','secretary'], true);
$canRequest = $user['role'] === 'resident';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canRequest) {
        $type = trim($_POST['document_type'] ?? '');
        $purpose = trim($_POST['purpose'] ?? '');
        if ($type === '' || $purpose === '') {
            flash('error','Document type and purpose are required.');
        } else {
            try { $vid = handle_upload('valid_id', 'documents', ALLOWED_DOC); }
            catch (RuntimeException $ex) { flash('error',$ex->getMessage()); redirect('documents.php'); }

            $tracking = gen_code('DOC', 6);
            $stmt = $pdo->prepare(
                'INSERT INTO document_requests (user_id, document_type, purpose, valid_id_path, tracking_code)
                 VALUES (:u,:t,:p,:v,:tk)'
            );
            $stmt->execute([
                ':u'=>$user['id'], ':t'=>$type, ':p'=>$purpose,
                ':v'=>$vid, ':tk'=>$tracking
            ]);
            $newId = (int)$pdo->lastInsertId();
            audit_log((int)$user['id'], 'document_request', 'document_requests', $newId, ['type'=>$type]);

            $rec = $pdo->query("SELECT id FROM users WHERE role IN ('secretary','admin') AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($rec as $rid) {
                notify((int)$rid, 'New document request: ' . $type . ' (tracking ' . $tracking . ')', 'documents.php');
            }
            flash('success','Request submitted. Tracking code: ' . $tracking . '. The secretary will review it shortly.');
        }
        redirect('documents.php');
    }

    if ($action === 'process' && $isStaff) {
        $id = (int)($_POST['id'] ?? 0);
        $allowed = ['pending','approved','ready_for_pickup','claimed','declined'];
        $status = in_array($_POST['status'] ?? '', $allowed, true) ? $_POST['status'] : 'pending';
        $remarks = trim($_POST['remarks'] ?? '');
        $pickupDate = $_POST['pickup_date'] ?? '';
        $pickupTime = $_POST['pickup_time'] ?? '';
        $pickupItems = trim($_POST['pickup_items'] ?? '');

        // Validate pickup details for approval / ready states
        if (in_array($status, ['approved','ready_for_pickup'], true) && $pickupDate === '') {
            flash('error','Pickup date is required when approving the request.');
            redirect('documents.php');
        }

        $sql = 'UPDATE document_requests
                 SET status = :s, remarks = :r,
                     pickup_date = :pd, pickup_time = :pt, pickup_items = :pi,
                     processed_by = :pb, processed_at = NOW()';
        $params = [
            ':s'=>$status, ':r'=>$remarks ?: null,
            ':pd'=>$pickupDate ?: null, ':pt'=>$pickupTime ?: null,
            ':pi'=>$pickupItems ?: null,
            ':pb'=>$user['id'], ':i'=>$id
        ];
        if ($status === 'claimed') { $sql .= ', claimed_at = NOW()'; }
        $sql .= ' WHERE id = :i';
        $pdo->prepare($sql)->execute($params);

        $own = $pdo->prepare('SELECT user_id, document_type, tracking_code FROM document_requests WHERE id = :i');
        $own->execute([':i'=>$id]);
        if ($row = $own->fetch()) {
            $msg = 'Your "' . $row['document_type'] . '" request is now ' . ucwords(str_replace('_',' ',$status)) . '.';
            if (in_array($status, ['approved','ready_for_pickup'], true) && $pickupDate) {
                $msg .= ' Pickup: ' . $pickupDate . ($pickupTime ? ' ' . $pickupTime : '') . '.';
                if ($pickupItems) $msg .= ' Bring: ' . $pickupItems;
            }
            notify_all_channels((int)$row['user_id'], $msg, 'documents.php');
        }
        audit_log((int)$user['id'], 'document_process', 'document_requests', $id, ['status'=>$status]);
        flash('success','Request updated.');
        redirect('documents.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $own = $pdo->prepare('SELECT user_id, status FROM document_requests WHERE id = :i');
        $own->execute([':i'=>$id]);
        $row = $own->fetch();
        if ($row && ($user['role'] === 'admin' ||
                     ((int)$row['user_id'] === (int)$user['id'] && $row['status'] === 'pending'))) {
            $pdo->prepare('DELETE FROM document_requests WHERE id = :i')->execute([':i'=>$id]);
            audit_log((int)$user['id'], 'document_delete', 'document_requests', $id);
            flash('success','Request removed.');
        } else {
            flash('error','You cannot remove this request.');
        }
        redirect('documents.php');
    }
}

$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$sql = 'SELECT r.*, u.full_name, u.email, u.phone, p.full_name AS processor_name
        FROM document_requests r
        JOIN users u ON u.id = r.user_id
        LEFT JOIN users p ON p.id = r.processed_by
        WHERE r.deleted_at IS NULL';
$params = [];
if (!$isStaff) { $sql .= ' AND r.user_id = :me'; $params[':me'] = $user['id']; }
if (in_array($status, ['pending','approved','ready_for_pickup','claimed','declined'], true)) {
    $sql .= ' AND r.status = :s'; $params[':s'] = $status;
}
if ($q !== '') {
    $sql .= ' AND (r.document_type LIKE :q OR r.purpose LIKE :q OR r.tracking_code LIKE :q OR u.full_name LIKE :q)';
    $params[':q'] = "%$q%";
}
$sql .= ' ORDER BY r.created_at DESC';
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

$openForm = !empty($_GET['new']);
$documentTypes = [
    'Barangay Clearance',
    'Certificate of Residency',
    'Certificate of Indigency',
    'Business Clearance',
    'Business Permit Endorsement',
    'Barangay ID',
    'Other',
];

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <?php if ($canRequest): ?>
    <details class="bg-white border border-slate-200 rounded-2xl shadow-sm" <?= $openForm ? 'open' : '' ?>>
      <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900 flex items-center gap-2">
        <i class="lucide lucide-file-plus text-brand-600"></i> Request a new document
      </summary>
      <form method="post" enctype="multipart/form-data" class="p-5 border-t border-slate-200 grid sm:grid-cols-2 gap-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Document type <span class="text-red-600">*</span></label>
          <select name="document_type" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
            <option value="">— select —</option>
            <?php foreach ($documentTypes as $t): ?>
              <option value="<?= e($t) ?>"><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Valid ID (jpg/png/pdf)</label>
          <input type="file" name="valid_id" accept=".jpg,.jpeg,.png,.pdf,.webp" class="w-full text-sm">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Purpose <span class="text-red-600">*</span></label>
          <textarea name="purpose" required rows="3" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="State the purpose of this request"></textarea>
        </div>
        <div class="sm:col-span-2 flex justify-end">
          <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700">
            <i class="lucide lucide-send"></i> Submit request
          </button>
        </div>
      </form>
    </details>
  <?php endif; ?>

  <form class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[220px]">
      <label class="block text-sm font-medium text-slate-700 mb-1">Search</label>
      <input name="q" value="<?= e($q) ?>" placeholder="Tracking code, document<?= $isStaff ? ', name' : '' ?>…" class="w-full px-3 py-2 rounded-lg border border-slate-300">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
      <select name="status" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach (['pending','approved','ready_for_pickup','claimed','declined'] as $s): ?>
          <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= ucwords(str_replace('_',' ',$s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="rounded-lg bg-slate-800 text-white px-4 py-2 hover:bg-slate-900"><i class="lucide lucide-search"></i> Filter</button>
  </form>

  <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead>
        <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <th class="px-4 py-3">Tracking</th>
          <th class="px-4 py-3">Document</th>
          <?php if ($isStaff): ?><th class="px-4 py-3">Requester</th><?php endif; ?>
          <th class="px-4 py-3">Purpose</th>
          <th class="px-4 py-3">Pickup</th>
          <th class="px-4 py-3">Status</th>
          <th class="px-4 py-3">Submitted</th>
          <th class="px-4 py-3 text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" class="px-4 py-6 text-center text-slate-500">No requests found.</td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr class="border-t border-slate-100">
            <td class="px-4 py-3 align-top font-mono text-xs text-brand-700"><?= e($r['tracking_code'] ?? ('#' . $r['id'])) ?></td>
            <td class="px-4 py-3 align-top font-medium text-slate-900"><?= e($r['document_type']) ?></td>
            <?php if ($isStaff): ?>
              <td class="px-4 py-3 align-top">
                <div class="font-medium text-slate-800"><?= e($r['full_name']) ?></div>
                <div class="text-xs text-slate-500"><?= e($r['email'] ?: $r['phone'] ?: '') ?></div>
              </td>
            <?php endif; ?>
            <td class="px-4 py-3 align-top max-w-xs"><?= nl2br(e($r['purpose'])) ?></td>
            <td class="px-4 py-3 align-top text-xs text-slate-600">
              <?php if ($r['pickup_date']): ?>
                <div class="flex items-center gap-1"><i class="lucide lucide-calendar text-brand-600"></i> <?= e(format_date($r['pickup_date'])) ?></div>
                <?php if ($r['pickup_time']): ?><div class="flex items-center gap-1"><i class="lucide lucide-clock text-brand-600"></i> <?= e(substr($r['pickup_time'],0,5)) ?></div><?php endif; ?>
                <?php if ($r['pickup_items']): ?><div class="text-slate-500 mt-1"><i class="lucide lucide-package text-amber-600"></i> <?= e($r['pickup_items']) ?></div><?php endif; ?>
              <?php else: ?>
                <span class="text-slate-400">—</span>
              <?php endif; ?>
            </td>
            <td class="px-4 py-3 align-top"><?= status_badge($r['status']) ?></td>
            <td class="px-4 py-3 align-top text-slate-500 text-xs"><?= format_dt($r['created_at']) ?></td>
            <td class="px-4 py-3 align-top text-right">
              <?php if ($isStaff): ?>
                <details>
                  <summary class="cursor-pointer text-brand-600 text-sm font-medium hover:underline">Process</summary>
                  <form method="post" class="mt-2 space-y-2 bg-slate-50 p-3 rounded-lg border border-slate-200 w-72 text-left">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="process">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <label class="block text-xs text-slate-500">Status</label>
                    <select name="status" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                      <?php foreach (['pending','approved','ready_for_pickup','claimed','declined'] as $s): ?>
                        <option value="<?= $s ?>" <?= $r['status']===$s?'selected':'' ?>><?= ucwords(str_replace('_',' ',$s)) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <div class="grid grid-cols-2 gap-2">
                      <div>
                        <label class="block text-xs text-slate-500">Pickup date</label>
                        <input type="date" name="pickup_date" value="<?= e($r['pickup_date']) ?>" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                      </div>
                      <div>
                        <label class="block text-xs text-slate-500">Pickup time</label>
                        <input type="time" name="pickup_time" value="<?= e(substr($r['pickup_time'] ?? '',0,5)) ?>" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                      </div>
                    </div>
                    <label class="block text-xs text-slate-500">Items / fees to bring</label>
                    <textarea name="pickup_items" rows="2" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm" placeholder="e.g. 1 valid ID, ₱50 fee"><?= e($r['pickup_items'] ?? '') ?></textarea>
                    <label class="block text-xs text-slate-500">Remarks</label>
                    <textarea name="remarks" rows="2" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm" placeholder="Notes for requester"><?= e($r['remarks'] ?? '') ?></textarea>
                    <button class="w-full rounded bg-brand-600 text-white text-sm py-1.5 font-medium hover:bg-brand-700">Save</button>
                  </form>
                </details>
                <?php if (!empty($r['remarks'])): ?>
                  <div class="text-xs text-slate-500 mt-2 text-right">Remarks: <?= e($r['remarks']) ?></div>
                <?php endif; ?>
              <?php else: ?>
                <?php if ($r['status'] === 'pending'): ?>
                  <form method="post" class="inline" data-confirm="Cancel this request?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button class="text-xs text-red-600 hover:underline">Cancel</button>
                  </form>
                <?php endif; ?>
                <?php if (!empty($r['remarks'])): ?>
                  <div class="text-xs text-slate-500 mt-1">Note: <?= e($r['remarks']) ?></div>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ($r['valid_id_path']): ?>
                <a target="_blank" href="<?= e(upload_url($r['valid_id_path'])) ?>" class="text-brand-600 text-xs hover:underline block mt-1"><i class="lucide lucide-id-card"></i> Valid ID</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
