<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Local Directory';

$canPost     = $user['role'] === 'resident';
$canApprove  = in_array($user['role'], ['admin','secretary','kagawad','captain'], true);
$categories  = skill_categories();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canPost) {
        $type = in_array($_POST['post_type'] ?? '', ['skill','service','other'], true) ? $_POST['post_type'] : 'skill';
        $category = trim($_POST['category'] ?? '');
        $customCategory = trim($_POST['custom_category'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $skills = trim($_POST['skills'] ?? '');
        $contactEmail = trim($_POST['contact_email'] ?? '');
        $contactPhone = trim($_POST['contact_phone'] ?? '');

        $errors = [];
        if ($title === '' || $content === '') $errors[] = 'Title and description are required.';
        if (!in_array($category, $categories, true)) $errors[] = 'Please choose a valid category.';
        if ($category === 'Others' && $customCategory === '') $errors[] = 'Please specify your custom category.';
        if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Contact email is not valid.';
        $contactPhoneNorm = $contactPhone === '' ? null : valid_ph_phone($contactPhone);
        if ($contactPhone !== '' && !$contactPhoneNorm) $errors[] = 'Contact phone is not a valid Philippine number.';

        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect('directory.php');
        }

        try { $img = handle_upload('image', 'directory', ALLOWED_IMG); }
        catch (RuntimeException $e) { flash('error',$e->getMessage()); redirect('directory.php'); }

        $stmt = $pdo->prepare(
            'INSERT INTO directory_posts
              (user_id, post_type, category, custom_category, title, content,
               skills, contact_email, contact_phone, contact_info, image_path, approval_status)
             VALUES (:u,:tp,:cat,:ccat,:t,:c,:s,:ce,:cp,:ci,:i,"pending")'
        );
        $combined = trim(implode(' / ', array_filter([$contactEmail, $contactPhoneNorm])));
        $stmt->execute([
            ':u'=>$user['id'], ':tp'=>$type,
            ':cat'=>$category, ':ccat'=>$category==='Others' ? $customCategory : null,
            ':t'=>$title, ':c'=>$content,
            ':s'=>$skills ?: null,
            ':ce'=>$contactEmail ?: null, ':cp'=>$contactPhoneNorm,
            ':ci'=>$combined ?: null,
            ':i'=>$img
        ]);
        $newId = (int)$pdo->lastInsertId();

        // Notify secretaries to start the approval queue
        $sec = $pdo->query("SELECT id FROM users WHERE role='secretary' AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($sec as $sid) notify((int)$sid, 'New directory post pending approval: ' . $title, 'directory.php?status=pending');
        audit_log((int)$user['id'], 'directory_post', 'directory_posts', $newId);

        flash('success','Your post was submitted. It will become public after Secretary → Kagawad → Captain approval.');
        redirect('directory.php');
    }

    if ($action === 'approve' && $canApprove) {
        $id = (int)($_POST['id'] ?? 0);
        $cur = $pdo->prepare('SELECT * FROM directory_posts WHERE id = :i');
        $cur->execute([':i'=>$id]); $row = $cur->fetch();
        if (!$row) { flash('error','Post not found.'); redirect('directory.php'); }

        $next = next_approval_state($row['approval_status'], $user['role']);
        if (!$next) { flash('error','You cannot approve at this stage.'); redirect('directory.php'); }

        $col = $user['role'] === 'admin' ? 'approved_by_captain'
             : ($user['role'] === 'secretary' ? 'approved_by_secretary'
             : ($user['role'] === 'kagawad'   ? 'approved_by_kagawad'
             : 'approved_by_captain'));
        $pdo->prepare("UPDATE directory_posts SET approval_status=:s, {$col}=:u WHERE id=:i")
            ->execute([':s'=>$next, ':u'=>$user['id'], ':i'=>$id]);

        if ($next === 'approved') {
            notify_all_channels((int)$row['user_id'], 'Your directory post "' . $row['title'] . '" is now public.', 'directory.php');
        } else {
            notify((int)$row['user_id'], 'Your post "' . $row['title'] . '" moved to: ' . approval_progress_label($next), 'directory.php');
        }
        audit_log((int)$user['id'], 'directory_approve', 'directory_posts', $id, ['next'=>$next]);
        flash('success','Approval recorded.');
        redirect('directory.php?status=pending');
    }

    if ($action === 'reject' && $canApprove) {
        $id = (int)($_POST['id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        $pdo->prepare('UPDATE directory_posts SET approval_status="rejected", rejection_reason=:r WHERE id=:i')
            ->execute([':r'=>$reason ?: null, ':i'=>$id]);
        $cur = $pdo->prepare('SELECT user_id, title FROM directory_posts WHERE id=:i');
        $cur->execute([':i'=>$id]); $row = $cur->fetch();
        if ($row) notify_all_channels((int)$row['user_id'], 'Your post "' . $row['title'] . '" was rejected: ' . ($reason ?: 'no reason given'), 'directory.php');
        audit_log((int)$user['id'], 'directory_reject', 'directory_posts', $id);
        flash('success','Post rejected.');
        redirect('directory.php?status=pending');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT user_id FROM directory_posts WHERE id = :i');
        $stmt->execute([':i'=>$id]);
        $row = $stmt->fetch();
        if ($row && ($user['role'] === 'admin' || (int)$row['user_id'] === (int)$user['id'])) {
            $pdo->prepare('DELETE FROM directory_posts WHERE id = :i')->execute([':i'=>$id]);
            audit_log((int)$user['id'], 'directory_delete', 'directory_posts', $id);
            flash('success','Post deleted.');
        }
        redirect('directory.php');
    }
}

$q = trim($_GET['q'] ?? '');
$typeFilter = $_GET['type'] ?? '';
$catFilter  = $_GET['cat']  ?? '';
$statusFilter = $_GET['status'] ?? '';
$sql = 'SELECT d.*, u.full_name, u.profile_image FROM directory_posts d
        JOIN users u ON u.id = d.user_id WHERE d.deleted_at IS NULL';
$params = [];

// Default visibility: only approved unless the viewer is the author, an
// approver, or filters explicitly request pending.
if ($statusFilter === 'pending' && $canApprove) {
    $sql .= ' AND d.approval_status <> "approved" AND d.approval_status <> "rejected"';
} elseif ($statusFilter === 'mine') {
    $sql .= ' AND d.user_id = :me'; $params[':me'] = $user['id'];
} else {
    $sql .= ' AND (d.approval_status = "approved" OR d.user_id = :me)';
    $params[':me'] = $user['id'];
}

if ($q !== '') {
    $sql .= ' AND (d.title LIKE :q OR d.content LIKE :q OR d.skills LIKE :q OR u.full_name LIKE :q OR d.category LIKE :q)';
    $params[':q'] = "%$q%";
}
if (in_array($typeFilter, ['skill','service','other'], true)) {
    $sql .= ' AND d.post_type = :tp'; $params[':tp'] = $typeFilter;
}
if (in_array($catFilter, $categories, true)) {
    $sql .= ' AND d.category = :ct'; $params[':ct'] = $catFilter;
}
$sql .= ' ORDER BY d.is_featured DESC, d.created_at DESC';
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

$openForm = !empty($_GET['new']);

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <?php if ($canPost): ?>
    <details class="bg-white border border-slate-200 rounded-2xl shadow-sm" <?= $openForm ? 'open' : '' ?>>
      <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900 flex items-center gap-2">
        <i class="lucide lucide-plus-circle text-brand-600"></i> Share your skills or service
      </summary>
      <form method="post" enctype="multipart/form-data" class="p-5 border-t border-slate-200 grid sm:grid-cols-2 gap-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Post type <span class="text-red-600">*</span></label>
          <select name="post_type" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
            <option value="skill">Skill</option>
            <option value="service">Service</option>
            <option value="other">Other</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Category <span class="text-red-600">*</span></label>
          <select id="catSel" name="category" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
            <option value="">— select —</option>
            <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div id="customCatWrap" class="sm:col-span-2 hidden">
          <label class="block text-sm font-medium text-slate-700 mb-1">Specify your category <span class="text-red-600">*</span></label>
          <input name="custom_category" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="e.g. Event Styling">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Contact Email</label>
          <input name="contact_email" type="email" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="name@example.com">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Contact Phone</label>
          <input name="contact_phone" pattern="^(09\d{9}|\+639\d{9})$" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="09XXXXXXXXX">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Title <span class="text-red-600">*</span></label>
          <input name="title" required class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="e.g. Reliable Welder available">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Description <span class="text-red-600">*</span></label>
          <textarea name="content" required rows="4" class="w-full px-3 py-2 rounded-lg border border-slate-300"></textarea>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Tags (comma-separated)</label>
          <input name="skills" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="welding, fabrication, roof repair">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Image (optional)</label>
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
      <input name="q" value="<?= e($q) ?>" placeholder="Skill, service, person…" class="w-full px-3 py-2 rounded-lg border border-slate-300">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Type</label>
      <select name="type" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach (['skill','service','other'] as $t): ?>
          <option value="<?= $t ?>" <?= $typeFilter===$t?'selected':'' ?>><?= ucfirst($t) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Category</label>
      <select name="cat" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= e($c) ?>" <?= $catFilter===$c?'selected':'' ?>><?= e($c) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($canApprove): ?>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">View</label>
      <select name="status" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">Approved</option>
        <option value="pending" <?= $statusFilter==='pending'?'selected':'' ?>>Pending approvals</option>
        <option value="mine"    <?= $statusFilter==='mine'?'selected':'' ?>>My posts</option>
      </select>
    </div>
    <?php endif; ?>
    <button class="rounded-lg bg-slate-800 text-white px-4 py-2 hover:bg-slate-900"><i class="lucide lucide-search"></i> Filter</button>
  </form>

  <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php if (!$rows): ?>
      <div class="sm:col-span-2 lg:col-span-3 bg-white border border-slate-200 rounded-2xl p-8 text-center text-slate-500">No posts yet.</div>
    <?php else: foreach ($rows as $r): ?>
      <article class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden flex flex-col">
        <?php if (!empty($r['image_path'])): ?>
          <img src="<?= e(upload_url($r['image_path'])) ?>" alt="" class="h-40 w-full object-cover">
        <?php endif; ?>
        <div class="p-5 flex-1 flex flex-col">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-full bg-brand-50 text-brand-700 font-semibold uppercase tracking-wide"><?= e($r['post_type']) ?></span>
            <?php if (!empty($r['category'])): ?>
              <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-semibold"><?= e($r['category'] === 'Others' ? ($r['custom_category'] ?: 'Other') : $r['category']) ?></span>
            <?php endif; ?>
            <?php if ($r['approval_status'] !== 'approved'): ?>
              <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-semibold"><?= e(approval_progress_label($r['approval_status'])) ?></span>
            <?php endif; ?>
          </div>
          <h3 class="mt-2 font-bold text-slate-900"><?= e($r['title']) ?></h3>
          <p class="text-sm text-slate-600 mt-1 whitespace-pre-wrap"><?= e($r['content']) ?></p>
          <?php if (!empty($r['skills'])): ?>
            <div class="mt-2 flex flex-wrap gap-1">
              <?php foreach (array_filter(array_map('trim', explode(',', $r['skills']))) as $tag): ?>
                <span class="text-[11px] bg-slate-100 text-slate-700 px-2 py-0.5 rounded-full"><?= e($tag) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <div class="mt-3 text-xs text-slate-500">
            <a href="<?= url('view_user.php?id=' . (int)$r['user_id']) ?>" class="flex items-center gap-2 hover:text-brand-700 font-medium text-slate-700">
              <i class="lucide lucide-user"></i> <?= e($r['full_name']) ?>
            </a>
            <?php if (!empty($r['contact_email'])): ?>
              <div class="flex items-center gap-2 mt-1"><i class="lucide lucide-mail"></i> <?= e($r['contact_email']) ?></div>
            <?php endif; ?>
            <?php if (!empty($r['contact_phone'])): ?>
              <div class="flex items-center gap-2 mt-1"><i class="lucide lucide-phone"></i> <?= e($r['contact_phone']) ?></div>
            <?php endif; ?>
            <div class="flex items-center gap-2 mt-1"><i class="lucide lucide-clock"></i> <?= format_dt($r['created_at']) ?></div>
          </div>
          <div class="mt-4 flex gap-2 flex-wrap">
            <a href="<?= url('view_user.php?id=' . (int)$r['user_id']) ?>" class="inline-flex items-center gap-1 rounded-lg bg-slate-100 text-slate-700 px-3 py-1.5 text-xs font-semibold hover:bg-slate-200">
              <i class="lucide lucide-user"></i> View profile
            </a>
            <?php if ((int)$r['user_id'] !== (int)$user['id'] && $r['approval_status'] === 'approved'): ?>
              <a href="<?= url('messages.php?to=' . (int)$r['user_id'] . '&related_type=directory&related_id=' . (int)$r['id'] . '&subject=' . urlencode('Inquiry: ' . $r['title'])) ?>" class="inline-flex items-center gap-1 rounded-lg bg-brand-600 text-white px-3 py-1.5 text-xs font-semibold hover:bg-brand-700 shadow shadow-brand-500/30">
                <i class="lucide lucide-message-circle"></i> Send inquiry
              </a>
            <?php endif; ?>
            <?php if ($canApprove && next_approval_state($r['approval_status'], $user['role'])): ?>
              <form method="post" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="text-xs text-green-700 bg-green-50 hover:bg-green-100 px-2 py-1 rounded font-semibold"><i class="lucide lucide-check"></i> Approve</button>
              </form>
              <details class="inline">
                <summary class="text-xs text-red-700 cursor-pointer">Reject</summary>
                <form method="post" class="mt-1 flex gap-1">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reject">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <input name="reason" placeholder="Reason" class="px-2 py-1 text-xs rounded border border-slate-300">
                  <button class="text-xs text-white bg-red-600 px-2 py-1 rounded">Confirm</button>
                </form>
              </details>
            <?php endif; ?>
            <?php if ($user['role'] === 'admin' || (int)$r['user_id'] === (int)$user['id']): ?>
              <form method="post" class="ml-auto" data-confirm="Delete this post?">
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

<script>
const catSel = document.getElementById('catSel');
const customWrap = document.getElementById('customCatWrap');
if (catSel) {
  catSel.addEventListener('change', () => {
    customWrap.classList.toggle('hidden', catSel.value !== 'Others');
  });
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
