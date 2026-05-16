<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Document Requests';

// Permissions: resident submits; secretary/admin manage
$isStaff = in_array($user['role'], ['admin','secretary'], true);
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
            try {
                $vid = handle_upload('valid_id', 'documents', ALLOWED_DOC);
                $proof = handle_upload('proof_residency', 'documents', ALLOWED_DOC);
            } catch (RuntimeException $ex) {
                flash('error',$ex->getMessage()); redirect('documents.php');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO document_requests (user_id, document_type, purpose, valid_id_path, proof_residency_path)
                 VALUES (:u,:t,:p,:v,:r)'
            );
            $stmt->execute([
                ':u'=>$user['id'], ':t'=>$type, ':p'=>$purpose,
                ':v'=>$vid, ':r'=>$proof
            ]);
            // Notify secretaries / admins
            $rec = $pdo->query("SELECT id FROM users WHERE role IN ('secretary','admin') AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($rec as $rid) {
                notify((int)$rid, 'New document request: ' . $type, 'documents.php');
            }
            flash('success','Request submitted. The secretary will review it shortly.');
        }
        redirect('documents.php');
    }

    if ($action === 'process' && $isStaff) {
        $id = (int)($_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['pending','approved','declined'], true) ? $_POST['status'] : 'pending';
        $remarks = trim($_POST['remarks'] ?? '');

        $stmt = $pdo->prepare(
            'UPDATE document_requests
             SET status = :s, remarks = :r, processed_by = :pb, processed_at = NOW()
             WHERE id = :i'
        );
        $stmt->execute([':s'=>$status, ':r'=>$remarks ?: null, ':pb'=>$user['id'], ':i'=>$id]);

        // Notify the requester
        $own = $pdo->prepare('SELECT user_id, document_type FROM document_requests WHERE id = :i');
        $own->execute([':i'=>$id]);
        if ($row = $own->fetch()) {
            notify((int)$row['user_id'],
                'Your "' . $row['document_type'] . '" request is now ' . ucfirst($status) . '.',
                'documents.php');
        }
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
            flash('success','Request removed.');
        } else {
            flash('error','You cannot remove this request.');
        }
        redirect('documents.php');
    }
}

// Listing
$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$sql = 'SELECT r.*, u.full_name, u.email, u.phone, p.full_name AS processor_name
        FROM document_requests r
        JOIN users u ON u.id = r.user_id
        LEFT JOIN users p ON p.id = r.processed_by
        WHERE 1=1';
$params = [];
if (!$isStaff) { $sql .= ' AND r.user_id = :me'; $params[':me'] = $user['id']; }
if (in_array($status, ['pending','approved','declined'], true)) {
    $sql .= ' AND r.status = :s'; $params[':s'] = $status;
}
if ($q !== '') {
    $sql .= ' AND (r.document_type LIKE :q OR r.purpose LIKE :q OR u.full_name LIKE :q)';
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
          <label class="block text-sm font-medium text-slate-700 mb-1">Document type *</label>
          <select name="document_type" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
            <option value="">— select —</option>
            <?php foreach ($documentTypes as $t): ?>
              <option value="<?= e($t) ?>"><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Purpose *</label>
          <textarea name="purpose" required rows="3" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="State the purpose of this request"></textarea>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Upload valid ID (jpg/png/pdf)</label>
          <input type="file" name="valid_id" accept=".jpg,.jpeg,.png,.pdf,.webp" class="w-full text-sm">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Proof of residency</label>
          <input type="file" name="proof_residency" accept=".jpg,.jpeg,.png,.pdf,.webp" class="w-full text-sm">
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
      <input name="q" value="<?= e($q) ?>" placeholder="Document, purpose<?= $isStaff ? ', name' : '' ?>…" class="w-full px-3 py-2 rounded-lg border border-slate-300">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
      <select name="status" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach (['pending','approved','declined'] as $s): ?>
          <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="rounded-lg bg-slate-800 text-white px-4 py-2 hover:bg-slate-900"><i class="lucide lucide-search"></i> Filter</button>
  </form>

  <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead>
        <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <th class="px-4 py-3">#</th>
          <th class="px-4 py-3">Document</th>
          <?php if ($isStaff): ?><th class="px-4 py-3">Requester</th><?php endif; ?>
          <th class="px-4 py-3">Purpose</th>
          <th class="px-4 py-3">Files</th>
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
            <td class="px-4 py-3 align-top font-mono text-slate-500">#<?= (int)$r['id'] ?></td>
            <td class="px-4 py-3 align-top font-medium text-slate-900"><?= e($r['document_type']) ?></td>
            <?php if ($isStaff): ?>
              <td class="px-4 py-3 align-top">
                <div class="font-medium text-slate-800"><?= e($r['full_name']) ?></div>
                <div class="text-xs text-slate-500"><?= e($r['email'] ?: $r['phone'] ?: '') ?></div>
              </td>
            <?php endif; ?>
            <td class="px-4 py-3 align-top max-w-xs"><?= nl2br(e($r['purpose'])) ?></td>
            <td class="px-4 py-3 align-top space-y-1">
              <?php if ($r['valid_id_path']): ?><a target="_blank" href="<?= e(upload_url($r['valid_id_path'])) ?>" class="text-brand-600 text-xs hover:underline block"><i class="lucide lucide-id-card"></i> Valid ID</a><?php endif; ?>
              <?php if ($r['proof_residency_path']): ?><a target="_blank" href="<?= e(upload_url($r['proof_residency_path'])) ?>" class="text-brand-600 text-xs hover:underline block"><i class="lucide lucide-home"></i> Proof of residency</a><?php endif; ?>
              <?php if (!$r['valid_id_path'] && !$r['proof_residency_path']): ?><span class="text-xs text-slate-400">No files</span><?php endif; ?>
            </td>
            <td class="px-4 py-3 align-top"><?= status_badge($r['status']) ?></td>
            <td class="px-4 py-3 align-top text-slate-500 text-xs"><?= format_dt($r['created_at']) ?></td>
            <td class="px-4 py-3 align-top text-right">
              <?php if ($isStaff): ?>
                <details>
                  <summary class="cursor-pointer text-brand-600 text-sm font-medium hover:underline">Process</summary>
                  <form method="post" class="mt-2 space-y-2 bg-slate-50 p-3 rounded-lg border border-slate-200 w-64 text-left">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="process">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <select name="status" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                      <?php foreach (['pending','approved','declined'] as $s): ?>
                        <option value="<?= $s ?>" <?= $r['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <textarea name="remarks" rows="2" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm" placeholder="Remarks (optional)"><?= e($r['remarks'] ?? '') ?></textarea>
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
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
