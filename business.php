<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Business Listings';

$canPost    = $user['role'] === 'resident';
$canApprove = in_array($user['role'], ['admin','secretary','kagawad','captain'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canPost) {
        $name = trim($_POST['business_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $addr = trim($_POST['address'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $hours = trim($_POST['hours'] ?? '');
        $permitNo = trim($_POST['permit_no'] ?? '');

        $errors = [];
        if ($name === '' || $desc === '') $errors[] = 'Business name and description are required.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email is not valid.';
        $contactNorm = $contact === '' ? null : valid_ph_phone($contact);
        if ($contact !== '' && !$contactNorm) $errors[] = 'Phone is not a valid Philippine number.';

        if ($errors) { flash('error', implode(' ', $errors)); redirect('business.php'); }

        try { $img = handle_upload('image', 'business', ALLOWED_IMG); }
        catch (RuntimeException $e) { flash('error',$e->getMessage()); redirect('business.php'); }

        $stmt = $pdo->prepare(
            'INSERT INTO business_listings
              (user_id, business_name, permit_no, category, description, address,
               contact, email, hours, image_path, approval_status)
             VALUES (:u,:n,:pn,:c,:d,:a,:ct,:em,:h,:i,"pending")'
        );
        $stmt->execute([
            ':u'=>$user['id'], ':n'=>$name, ':pn'=>$permitNo ?: null,
            ':c'=>$category ?: null, ':d'=>$desc, ':a'=>$addr ?: null,
            ':ct'=>$contactNorm, ':em'=>$email ?: null,
            ':h'=>$hours ?: null, ':i'=>$img
        ]);
        $newId = (int)$pdo->lastInsertId();

        $sec = $pdo->query("SELECT id FROM users WHERE role='secretary' AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($sec as $sid) notify((int)$sid, 'New business pending approval: ' . $name, 'business.php?status=pending');
        audit_log((int)$user['id'], 'business_create', 'business_listings', $newId);

        flash('success','Business submitted. It will become public after Secretary → Kagawad → Captain approval.');
        redirect('business.php');
    }

    if ($action === 'approve' && $canApprove) {
        $id = (int)($_POST['id'] ?? 0);
        $cur = $pdo->prepare('SELECT * FROM business_listings WHERE id = :i');
        $cur->execute([':i'=>$id]); $row = $cur->fetch();
        if (!$row) { flash('error','Listing not found.'); redirect('business.php'); }

        $next = next_approval_state($row['approval_status'], $user['role']);
        if (!$next) { flash('error','You cannot approve at this stage.'); redirect('business.php'); }

        $col = $user['role'] === 'admin'      ? 'approved_by_captain'
             : ($user['role'] === 'secretary' ? 'approved_by_secretary'
             : ($user['role'] === 'kagawad'   ? 'approved_by_kagawad' : 'approved_by_captain'));
        $pdo->prepare("UPDATE business_listings SET approval_status=:s, {$col}=:u WHERE id=:i")
            ->execute([':s'=>$next, ':u'=>$user['id'], ':i'=>$id]);

        if ($next === 'approved') {
            notify_all_channels((int)$row['user_id'], 'Your business "' . $row['business_name'] . '" is now publicly listed.', 'business.php');
        } else {
            notify((int)$row['user_id'], 'Business "' . $row['business_name'] . '" → ' . approval_progress_label($next), 'business.php');
        }
        audit_log((int)$user['id'], 'business_approve', 'business_listings', $id, ['next'=>$next]);
        flash('success','Approval recorded.');
        redirect('business.php?status=pending');
    }

    if ($action === 'schedule_inspection' && $canApprove) {
        $id = (int)($_POST['id'] ?? 0);
        $at = $_POST['next_inspection_at'] ?? '';
        if ($at === '') { flash('error','Inspection date required.'); redirect('business.php'); }
        $pdo->prepare('UPDATE business_listings SET next_inspection_at=:a WHERE id=:i')
            ->execute([':a'=>date('Y-m-d H:i:s', strtotime($at)), ':i'=>$id]);
        $cur = $pdo->prepare('SELECT user_id, business_name FROM business_listings WHERE id=:i');
        $cur->execute([':i'=>$id]); $row = $cur->fetch();
        if ($row) notify_all_channels((int)$row['user_id'], 'Inspection scheduled for ' . $row['business_name'] . ' on ' . date('M j, Y g:i A', strtotime($at)), 'business.php');
        audit_log((int)$user['id'], 'business_inspection', 'business_listings', $id);
        flash('success','Inspection scheduled.');
        redirect('business.php');
    }

    if ($action === 'update_permit' && $canApprove) {
        $id = (int)($_POST['id'] ?? 0);
        $permit = trim($_POST['permit_no'] ?? '');
        $st = $_POST['permit_status'] ?? 'not_filed';
        $issued = $_POST['permit_issued_at'] ?? '';
        $expires = $_POST['permit_expires_at'] ?? '';
        if (!in_array($st, ['not_filed','filed','renewed','expired'], true)) $st = 'not_filed';
        $pdo->prepare(
            'UPDATE business_listings
                SET permit_no = :pn, permit_status = :ps,
                    permit_issued_at = :pi, permit_expires_at = :pe
              WHERE id = :i'
        )->execute([
            ':pn'=>$permit ?: null, ':ps'=>$st,
            ':pi'=>$issued ?: null, ':pe'=>$expires ?: null,
            ':i'=>$id,
        ]);
        audit_log((int)$user['id'], 'business_permit', 'business_listings', $id, ['status'=>$st]);
        flash('success','Permit info updated.');
        redirect('business.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT user_id FROM business_listings WHERE id = :i');
        $stmt->execute([':i'=>$id]);
        $row = $stmt->fetch();
        if ($row && ($user['role'] === 'admin' || (int)$row['user_id'] === (int)$user['id'])) {
            $pdo->prepare('DELETE FROM business_listings WHERE id = :i')->execute([':i'=>$id]);
            audit_log((int)$user['id'], 'business_delete', 'business_listings', $id);
            flash('success','Listing deleted.');
        }
        redirect('business.php');
    }
}

$q = trim($_GET['q'] ?? '');
$cat = trim($_GET['cat'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$sql = 'SELECT b.*, u.full_name FROM business_listings b
        JOIN users u ON u.id = b.user_id WHERE b.deleted_at IS NULL';
$params = [];

if ($statusFilter === 'pending' && $canApprove) {
    $sql .= ' AND b.approval_status <> "approved" AND b.approval_status <> "rejected"';
} elseif ($statusFilter === 'mine') {
    $sql .= ' AND b.user_id = :me'; $params[':me'] = $user['id'];
} else {
    $sql .= ' AND (b.approval_status = "approved" OR b.user_id = :me)';
    $params[':me'] = $user['id'];
}

if ($q !== '') { $sql .= ' AND (b.business_name LIKE :q OR b.description LIKE :q)'; $params[':q'] = "%$q%"; }
if ($cat !== ''){ $sql .= ' AND b.category = :c'; $params[':c'] = $cat; }
$sql .= ' ORDER BY b.created_at DESC';
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

$categories = $pdo->query("SELECT DISTINCT category FROM business_listings WHERE category IS NOT NULL AND category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
$openForm = !empty($_GET['new']);

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <?php if ($canPost): ?>
    <details class="bg-white border border-slate-200 rounded-2xl shadow-sm" <?= $openForm ? 'open' : '' ?>>
      <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900 flex items-center gap-2">
        <i class="lucide lucide-store text-amber-600"></i> List a business
      </summary>
      <form method="post" enctype="multipart/form-data" class="p-5 border-t border-slate-200 grid sm:grid-cols-2 gap-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Business name <span class="text-red-600">*</span></label>
          <input name="business_name" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Category</label>
          <input name="category" list="biz-cats" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Food, Retail, Services…">
          <datalist id="biz-cats">
            <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?>
          </datalist>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Description <span class="text-red-600">*</span></label>
          <textarea name="description" required rows="3" class="w-full px-3 py-2 rounded-lg border border-slate-300"></textarea>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Address</label>
          <input name="address" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Permit No.</label>
          <input name="permit_no" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="If already issued">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Phone</label>
          <input name="contact" pattern="^(09\d{9}|\+639\d{9})$" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="09XXXXXXXXX">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
          <input name="email" type="email" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Hours</label>
          <input name="hours" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="e.g. Mon-Sat 8AM–6PM">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Photo</label>
          <input type="file" name="image" accept="image/*" class="w-full text-sm">
        </div>
        <div class="sm:col-span-2 flex justify-end">
          <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700">
            <i class="lucide lucide-send"></i> Submit for approval
          </button>
        </div>
      </form>
    </details>
  <?php endif; ?>

  <form class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[220px]">
      <label class="block text-sm font-medium text-slate-700 mb-1">Search</label>
      <input name="q" value="<?= e($q) ?>" placeholder="Business name or description…" class="w-full px-3 py-2 rounded-lg border border-slate-300">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Category</label>
      <select name="cat" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= e($c) ?>" <?= $cat===$c?'selected':'' ?>><?= e($c) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($canApprove): ?>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">View</label>
      <select name="status" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">Approved</option>
        <option value="pending" <?= $statusFilter==='pending'?'selected':'' ?>>Pending approvals</option>
        <option value="mine"    <?= $statusFilter==='mine'?'selected':'' ?>>My listings</option>
      </select>
    </div>
    <?php endif; ?>
    <button class="rounded-lg bg-slate-800 text-white px-4 py-2 hover:bg-slate-900"><i class="lucide lucide-search"></i> Filter</button>
  </form>

  <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php if (!$rows): ?>
      <div class="sm:col-span-2 lg:col-span-3 bg-white border border-slate-200 rounded-2xl p-8 text-center text-slate-500">No businesses listed yet.</div>
    <?php else: foreach ($rows as $r): ?>
      <article class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden flex flex-col">
        <?php if (!empty($r['image_path'])): ?>
          <img src="<?= e(upload_url($r['image_path'])) ?>" alt="" class="h-40 w-full object-cover">
        <?php else: ?>
          <div class="h-40 w-full bg-gradient-to-br from-amber-100 to-amber-200 flex items-center justify-center text-amber-700">
            <i class="lucide lucide-store text-5xl"></i>
          </div>
        <?php endif; ?>
        <div class="p-5 flex-1 flex flex-col">
          <div class="flex items-center gap-1.5 flex-wrap">
            <?php if (!empty($r['category'])): ?>
              <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-semibold uppercase tracking-wide"><?= e($r['category']) ?></span>
            <?php endif; ?>
            <?php if ($r['approval_status'] !== 'approved'): ?>
              <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-semibold"><?= e(approval_progress_label($r['approval_status'])) ?></span>
            <?php endif; ?>
            <?php if (!empty($r['permit_status'])): ?>
              <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-full <?= $r['permit_status']==='renewed'||$r['permit_status']==='filed' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' ?> font-semibold">Permit: <?= e(ucfirst(str_replace('_',' ',$r['permit_status']))) ?></span>
            <?php endif; ?>
          </div>
          <h3 class="mt-2 font-bold text-slate-900"><?= e($r['business_name']) ?></h3>
          <p class="text-sm text-slate-600 mt-1 whitespace-pre-wrap"><?= e($r['description']) ?></p>
          <div class="mt-3 space-y-1 text-xs text-slate-500">
            <?php if (!empty($r['address'])): ?><div class="flex items-center gap-2"><i class="lucide lucide-map-pin"></i> <?= e($r['address']) ?></div><?php endif; ?>
            <?php if (!empty($r['contact'])): ?><div class="flex items-center gap-2"><i class="lucide lucide-phone"></i> <?= e($r['contact']) ?></div><?php endif; ?>
            <?php if (!empty($r['email'])): ?><div class="flex items-center gap-2"><i class="lucide lucide-mail"></i> <?= e($r['email']) ?></div><?php endif; ?>
            <?php if (!empty($r['hours'])): ?><div class="flex items-center gap-2"><i class="lucide lucide-clock"></i> <?= e($r['hours']) ?></div><?php endif; ?>
            <?php if ($r['permit_expires_at']): ?><div class="flex items-center gap-2"><i class="lucide lucide-shield-alert"></i> Permit expires: <?= format_date($r['permit_expires_at']) ?></div><?php endif; ?>
            <?php if ($r['next_inspection_at']): ?><div class="flex items-center gap-2 text-amber-700"><i class="lucide lucide-calendar-clock"></i> Inspection: <?= format_dt($r['next_inspection_at']) ?></div><?php endif; ?>
            <a href="<?= url('view_user.php?id=' . (int)$r['user_id']) ?>" class="flex items-center gap-2 hover:text-brand-700 font-medium text-slate-700">
              <i class="lucide lucide-user"></i> <?= e($r['full_name']) ?>
            </a>
          </div>
          <div class="mt-4 flex gap-2 flex-wrap">
            <?php if ((int)$r['user_id'] !== (int)$user['id'] && $r['approval_status'] === 'approved'): ?>
              <a href="<?= url('messages.php?to=' . (int)$r['user_id'] . '&related_type=business&related_id=' . (int)$r['id'] . '&subject=' . urlencode('Inquiry: ' . $r['business_name'])) ?>" class="inline-flex items-center gap-1 rounded-lg bg-brand-600 text-white px-3 py-1.5 text-xs font-semibold hover:bg-brand-700 shadow shadow-brand-500/30">
                <i class="lucide lucide-message-circle"></i> Contact
              </a>
            <?php endif; ?>
            <?php if ($canApprove && next_approval_state($r['approval_status'], $user['role'])): ?>
              <form method="post" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="text-xs text-green-700 bg-green-50 hover:bg-green-100 px-2 py-1 rounded font-semibold"><i class="lucide lucide-check"></i> Approve</button>
              </form>
            <?php endif; ?>
            <?php if ($canApprove): ?>
              <details class="inline">
                <summary class="text-xs cursor-pointer text-amber-700">Inspection</summary>
                <form method="post" class="mt-1 flex gap-1">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="schedule_inspection">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <input type="datetime-local" name="next_inspection_at" required class="px-2 py-1 text-xs rounded border border-slate-300">
                  <button class="text-xs text-white bg-amber-600 px-2 py-1 rounded">Set</button>
                </form>
              </details>
              <details class="inline">
                <summary class="text-xs cursor-pointer text-slate-700">Permit</summary>
                <form method="post" class="mt-1 space-y-1 bg-slate-50 p-2 rounded border border-slate-200">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update_permit">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <input name="permit_no" value="<?= e($r['permit_no']) ?>" placeholder="Permit #" class="w-full px-2 py-1 text-xs rounded border border-slate-300">
                  <select name="permit_status" class="w-full px-2 py-1 text-xs rounded border border-slate-300">
                    <?php foreach (['not_filed','filed','renewed','expired'] as $ps): ?>
                      <option value="<?= $ps ?>" <?= $r['permit_status']===$ps?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$ps)) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <input type="date" name="permit_issued_at"  value="<?= e($r['permit_issued_at']) ?>"  class="w-full px-2 py-1 text-xs rounded border border-slate-300">
                  <input type="date" name="permit_expires_at" value="<?= e($r['permit_expires_at']) ?>" class="w-full px-2 py-1 text-xs rounded border border-slate-300">
                  <button class="text-xs text-white bg-brand-600 px-2 py-1 rounded w-full">Save permit</button>
                </form>
              </details>
            <?php endif; ?>
            <?php if ($user['role'] === 'admin' || (int)$r['user_id'] === (int)$user['id']): ?>
              <form method="post" class="ml-auto" data-confirm="Delete this listing?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="text-xs text-red-600 hover:underline inline-flex items-center gap-1"><i class="lucide lucide-trash-2"></i></button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; endif; ?>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
