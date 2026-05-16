<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Appointments';

$isStaff = in_array($user['role'], ['admin','secretary','captain'], true);

$services = [
    'Document Pickup',
    'Barangay Clearance Interview',
    'Business Permit Inspection',
    'Complaint Mediation',
    'General Consultation',
    'Senior / PWD Assistance',
    'Solo Parent Assistance',
    'Others',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'book') {
        $service = trim($_POST['service'] ?? '');
        $purpose = trim($_POST['purpose'] ?? '');
        $scheduled = $_POST['scheduled_at'] ?? '';
        if (!in_array($service, $services, true)) {
            flash('error','Choose a valid service.'); redirect('appointments.php');
        }
        if ($scheduled === '' || !strtotime($scheduled)) {
            flash('error','Pick a valid date/time.'); redirect('appointments.php');
        }
        if (strtotime($scheduled) < time()) {
            flash('error','Date/time must be in the future.'); redirect('appointments.php');
        }
        $stmt = $pdo->prepare(
            'INSERT INTO appointments (user_id, service, purpose, scheduled_at)
             VALUES (:u,:s,:p,:dt)'
        );
        $stmt->execute([
            ':u'=>$user['id'], ':s'=>$service, ':p'=>$purpose ?: null,
            ':dt'=>date('Y-m-d H:i:s', strtotime($scheduled))
        ]);
        $newId = (int)$pdo->lastInsertId();

        $recipients = $pdo->query("SELECT id FROM users WHERE role IN ('secretary','admin') AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($recipients as $rid) notify((int)$rid, 'New appointment request: ' . $service, 'appointments.php');
        audit_log((int)$user['id'], 'appointment_book', 'appointments', $newId);
        flash('success','Appointment requested. You will be notified once approved.');
        redirect('appointments.php');
    }

    if ($action === 'cancel') {
        $id = (int)($_POST['id'] ?? 0);
        $own = $pdo->prepare('SELECT user_id, status FROM appointments WHERE id=:i');
        $own->execute([':i'=>$id]); $row = $own->fetch();
        if ($row && ((int)$row['user_id'] === (int)$user['id'] || $isStaff)) {
            $pdo->prepare('UPDATE appointments SET status="cancelled" WHERE id=:i')->execute([':i'=>$id]);
            audit_log((int)$user['id'], 'appointment_cancel', 'appointments', $id);
            flash('success','Appointment cancelled.');
        }
        redirect('appointments.php');
    }

    if ($action === 'process' && $isStaff) {
        $id = (int)($_POST['id'] ?? 0);
        $allowed = ['pending','approved','rejected','completed','cancelled','no_show'];
        $status = in_array($_POST['status'] ?? '', $allowed, true) ? $_POST['status'] : 'pending';
        $notes = trim($_POST['notes'] ?? '');

        $queueNo = null;
        if ($status === 'approved') {
            // Generate queue # for the same day
            $cur = $pdo->prepare('SELECT scheduled_at FROM appointments WHERE id=:i');
            $cur->execute([':i'=>$id]); $row = $cur->fetch();
            $day = $row ? date('Ymd', strtotime($row['scheduled_at'])) : date('Ymd');
            $cnt = $pdo->prepare(
                'SELECT COUNT(*) FROM appointments
                  WHERE status = "approved"
                    AND DATE(scheduled_at) = :d'
            );
            $cnt->execute([':d'=>date('Y-m-d', strtotime($row['scheduled_at'] ?? 'now'))]);
            $queueNo = 'Q' . $day . '-' . str_pad((string)((int)$cnt->fetchColumn() + 1), 3, '0', STR_PAD_LEFT);
        }

        $pdo->prepare(
            'UPDATE appointments
                SET status = :s, queue_no = COALESCE(:q, queue_no), notes = :n,
                    processed_by = :pb, processed_at = NOW()
              WHERE id = :i'
        )->execute([
            ':s'=>$status, ':q'=>$queueNo, ':n'=>$notes ?: null,
            ':pb'=>$user['id'], ':i'=>$id
        ]);

        $own = $pdo->prepare('SELECT user_id, service, scheduled_at FROM appointments WHERE id=:i');
        $own->execute([':i'=>$id]); $row = $own->fetch();
        if ($row) {
            $msg = 'Appointment for ' . $row['service'] . ' on ' . date('M j, Y g:i A', strtotime($row['scheduled_at'])) . ' is now ' . ucwords(str_replace('_',' ',$status));
            if ($queueNo) $msg .= ' (Queue: ' . $queueNo . ')';
            notify_all_channels((int)$row['user_id'], $msg, 'appointments.php');
        }
        audit_log((int)$user['id'], 'appointment_process', 'appointments', $id, ['status'=>$status,'queue'=>$queueNo]);
        flash('success','Appointment updated.');
        redirect('appointments.php');
    }
}

// Listing
$statusFilter = $_GET['status'] ?? '';
$sql = 'SELECT a.*, u.full_name, u.email, u.phone
          FROM appointments a JOIN users u ON u.id = a.user_id
         WHERE a.deleted_at IS NULL';
$params = [];
if (!$isStaff) { $sql .= ' AND a.user_id = :me'; $params[':me'] = $user['id']; }
if (in_array($statusFilter, ['pending','approved','rejected','completed','cancelled','no_show'], true)) {
    $sql .= ' AND a.status = :s'; $params[':s'] = $statusFilter;
}
$sql .= ' ORDER BY a.scheduled_at DESC';
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

// Queue summary (today)
$today = date('Y-m-d');
$queueToday = $pdo->prepare(
    'SELECT id, queue_no, service, full_name, scheduled_at
       FROM appointments a JOIN users u ON u.id=a.user_id
      WHERE DATE(scheduled_at)=:d AND status="approved"
      ORDER BY scheduled_at'
);
$queueToday->execute([':d'=>$today]);
$queueRows = $queueToday->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <details class="bg-white border border-slate-200 rounded-2xl shadow-sm">
    <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900 flex items-center gap-2">
      <i class="lucide lucide-calendar-plus text-brand-600"></i> Book an appointment
    </summary>
    <form method="post" class="p-5 border-t border-slate-200 grid sm:grid-cols-2 gap-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="book">
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Service <span class="text-red-600">*</span></label>
        <select name="service" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
          <option value="">— select —</option>
          <?php foreach ($services as $s): ?>
            <option value="<?= e($s) ?>"><?= e($s) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Date & Time <span class="text-red-600">*</span></label>
        <input name="scheduled_at" type="datetime-local" required min="<?= date('Y-m-d\TH:i') ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div class="sm:col-span-2">
        <label class="block text-sm font-medium text-slate-700 mb-1">Purpose / details</label>
        <textarea name="purpose" rows="3" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Briefly describe why you need this appointment"></textarea>
      </div>
      <div class="sm:col-span-2 flex justify-end">
        <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700"><i class="lucide lucide-send"></i> Submit request</button>
      </div>
    </form>
  </details>

  <?php if ($isStaff && $queueRows): ?>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-5">
      <h3 class="font-bold text-slate-900 flex items-center gap-2"><i class="lucide lucide-list-ordered text-brand-600"></i> Today's queue (<?= e(date('M j, Y')) ?>)</h3>
      <div class="mt-3 grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
        <?php foreach ($queueRows as $qr): ?>
          <div class="rounded-lg border border-slate-200 px-3 py-2 flex items-center justify-between bg-slate-50">
            <div>
              <div class="font-mono text-sm font-bold text-brand-700"><?= e($qr['queue_no'] ?: '—') ?></div>
              <div class="text-xs text-slate-600"><?= e($qr['full_name']) ?> · <?= e($qr['service']) ?></div>
            </div>
            <div class="text-xs text-slate-500"><?= e(date('g:i A', strtotime($qr['scheduled_at']))) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <form class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4 flex flex-wrap gap-3 items-end">
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Status</label>
      <select name="status" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach (['pending','approved','rejected','completed','cancelled','no_show'] as $s): ?>
          <option value="<?= $s ?>" <?= $statusFilter===$s?'selected':'' ?>><?= ucwords(str_replace('_',' ',$s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="rounded-lg bg-slate-800 text-white px-4 py-2 hover:bg-slate-900"><i class="lucide lucide-search"></i> Filter</button>
  </form>

  <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead>
        <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <th class="px-4 py-3">When</th>
          <th class="px-4 py-3">Service</th>
          <?php if ($isStaff): ?><th class="px-4 py-3">Resident</th><?php endif; ?>
          <th class="px-4 py-3">Purpose</th>
          <th class="px-4 py-3">Queue</th>
          <th class="px-4 py-3">Status</th>
          <th class="px-4 py-3 text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">No appointments yet.</td></tr>
        <?php else: foreach ($rows as $r): ?>
          <tr class="border-t border-slate-100">
            <td class="px-4 py-3 align-top text-xs text-slate-600"><?= format_dt($r['scheduled_at']) ?></td>
            <td class="px-4 py-3 align-top font-medium text-slate-900"><?= e($r['service']) ?></td>
            <?php if ($isStaff): ?>
              <td class="px-4 py-3 align-top">
                <div class="font-medium text-slate-800"><?= e($r['full_name']) ?></div>
                <div class="text-xs text-slate-500"><?= e($r['email'] ?: $r['phone'] ?: '') ?></div>
              </td>
            <?php endif; ?>
            <td class="px-4 py-3 align-top max-w-xs text-slate-600 text-xs"><?= nl2br(e($r['purpose'] ?? '')) ?></td>
            <td class="px-4 py-3 align-top font-mono text-brand-700"><?= e($r['queue_no'] ?? '—') ?></td>
            <td class="px-4 py-3 align-top"><?= status_badge($r['status']) ?></td>
            <td class="px-4 py-3 align-top text-right">
              <?php if ($isStaff): ?>
                <details>
                  <summary class="cursor-pointer text-brand-600 text-sm font-medium hover:underline">Manage</summary>
                  <form method="post" class="mt-2 space-y-2 bg-slate-50 p-3 rounded-lg border border-slate-200 w-60 text-left">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="process">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <select name="status" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                      <?php foreach (['pending','approved','rejected','completed','cancelled','no_show'] as $s): ?>
                        <option value="<?= $s ?>" <?= $r['status']===$s?'selected':'' ?>><?= ucwords(str_replace('_',' ',$s)) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <textarea name="notes" rows="2" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm" placeholder="Notes"><?= e($r['notes'] ?? '') ?></textarea>
                    <button class="w-full rounded bg-brand-600 text-white text-sm py-1.5 font-medium hover:bg-brand-700">Save</button>
                  </form>
                </details>
              <?php elseif (in_array($r['status'], ['pending','approved'], true)): ?>
                <form method="post" class="inline" data-confirm="Cancel this appointment?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="cancel">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="text-xs text-red-600 hover:underline">Cancel</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
