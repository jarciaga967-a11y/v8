<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Local Directory';

// Only residents may post
$canPost = $user['role'] === 'resident';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canPost) {
        $type = in_array($_POST['post_type'] ?? '', ['skill','service','other'], true) ? $_POST['post_type'] : 'skill';
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $skills = trim($_POST['skills'] ?? '');
        $contact = trim($_POST['contact_info'] ?? '');

        if ($title === '' || $content === '') {
            flash('error','Title and content are required.');
        } else {
            try { $img = handle_upload('image', 'directory', ALLOWED_IMG); }
            catch (RuntimeException $e) { flash('error',$e->getMessage()); redirect('directory.php'); }

            $stmt = $pdo->prepare(
                'INSERT INTO directory_posts (user_id, post_type, title, content, skills, contact_info, image_path)
                 VALUES (:u, :tp, :t, :c, :s, :ci, :i)'
            );
            $stmt->execute([
                ':u'=>$user['id'], ':tp'=>$type, ':t'=>$title, ':c'=>$content,
                ':s'=>$skills ?: null, ':ci'=>$contact ?: null, ':i'=>$img
            ]);
            flash('success','Your post is live.');
        }
        redirect('directory.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT user_id FROM directory_posts WHERE id = :i');
        $stmt->execute([':i'=>$id]);
        $row = $stmt->fetch();
        if ($row && ($user['role'] === 'admin' || (int)$row['user_id'] === (int)$user['id'])) {
            $pdo->prepare('DELETE FROM directory_posts WHERE id = :i')->execute([':i'=>$id]);
            flash('success','Post deleted.');
        }
        redirect('directory.php');
    }
}

$q = trim($_GET['q'] ?? '');
$typeFilter = $_GET['type'] ?? '';
$sql = 'SELECT d.*, u.full_name, u.profile_image FROM directory_posts d
        JOIN users u ON u.id = d.user_id WHERE 1=1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (d.title LIKE :q OR d.content LIKE :q OR d.skills LIKE :q OR u.full_name LIKE :q)';
    $params[':q'] = "%$q%";
}
if (in_array($typeFilter, ['skill','service','other'], true)) {
    $sql .= ' AND d.post_type = :tp'; $params[':tp'] = $typeFilter;
}
$sql .= ' ORDER BY d.created_at DESC';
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
          <label class="block text-sm font-medium text-slate-700 mb-1">Post type</label>
          <select name="post_type" class="w-full px-3 py-2 rounded-lg border border-slate-300">
            <option value="skill">Skill</option>
            <option value="service">Service</option>
            <option value="other">Other</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Contact (phone/email)</label>
          <input name="contact_info" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Title *</label>
          <input name="title" required class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="e.g. Reliable Welder available">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Description *</label>
          <textarea name="content" required rows="4" class="w-full px-3 py-2 rounded-lg border border-slate-300"></textarea>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Skills (comma-separated)</label>
          <input name="skills" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="welding, fabrication, roof repair">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Image (optional)</label>
          <input type="file" name="image" accept="image/*" class="w-full text-sm">
        </div>
        <div class="sm:col-span-2 flex justify-end">
          <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700">
            <i class="lucide lucide-send"></i> Post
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
          <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-full bg-brand-50 text-brand-700 font-semibold uppercase tracking-wide"><?= e($r['post_type']) ?></span>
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
            <?php if (!empty($r['contact_info'])): ?>
              <div class="flex items-center gap-2 mt-1"><i class="lucide lucide-phone"></i> <?= e($r['contact_info']) ?></div>
            <?php endif; ?>
            <div class="flex items-center gap-2 mt-1"><i class="lucide lucide-clock"></i> <?= format_dt($r['created_at']) ?></div>
          </div>
          <div class="mt-4 flex gap-2 flex-wrap">
            <a href="<?= url('view_user.php?id=' . (int)$r['user_id']) ?>" class="inline-flex items-center gap-1 rounded-lg bg-slate-100 text-slate-700 px-3 py-1.5 text-xs font-semibold hover:bg-slate-200">
              <i class="lucide lucide-user"></i> View profile
            </a>
            <?php if ((int)$r['user_id'] !== (int)$user['id']): ?>
              <a href="<?= url('messages.php?to=' . (int)$r['user_id'] . '&related_type=directory&related_id=' . (int)$r['id'] . '&subject=' . urlencode('Inquiry: ' . $r['title'])) ?>" class="inline-flex items-center gap-1 rounded-lg bg-brand-600 text-white px-3 py-1.5 text-xs font-semibold hover:bg-brand-700 shadow shadow-brand-500/30">
                <i class="lucide lucide-message-circle"></i> Send inquiry
              </a>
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

<?php include __DIR__ . '/includes/footer.php'; ?>
