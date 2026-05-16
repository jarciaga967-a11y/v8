<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Announcements';

$canPost = in_array($user['role'], ['admin','kagawad','captain'], true);

// Handle create / update / delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canPost) {
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $priority = in_array($_POST['priority'] ?? 'normal', ['normal','high','urgent'], true) ? $_POST['priority'] : 'normal';
        $isPinned = (!empty($_POST['is_pinned']) && in_array($user['role'], ['admin','captain'], true)) ? 1 : 0;

        if ($title === '' || $content === '') {
            flash('error','Title and content are required.');
        } else {
            try {
                $img = handle_upload('image', 'announcements', ALLOWED_IMG);
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
                redirect('announcements.php');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO announcements (user_id, title, content, image_path, priority, is_pinned)
                 VALUES (:u, :t, :c, :i, :p, :pin)'
            );
            $stmt->execute([
                ':u'=>$user['id'], ':t'=>$title, ':c'=>$content,
                ':i'=>$img, ':p'=>$priority, ':pin'=>$isPinned
            ]);
            flash('success','Announcement posted.');
        }
        redirect('announcements.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT user_id FROM announcements WHERE id = :i');
        $stmt->execute([':i'=>$id]);
        $row = $stmt->fetch();
        if ($row && ($user['role'] === 'admin' || (int)$row['user_id'] === (int)$user['id'])) {
            $pdo->prepare('DELETE FROM announcements WHERE id = :i')->execute([':i'=>$id]);
            flash('success','Announcement deleted.');
        } else {
            flash('error','You cannot delete that announcement.');
        }
        redirect('announcements.php');
    }
}

$q = trim($_GET['q'] ?? '');
$priorityFilter = $_GET['priority'] ?? '';
$sql = 'SELECT a.*, u.full_name, u.role FROM announcements a JOIN users u ON u.id = a.user_id WHERE 1=1';
$params = [];
if ($q !== '') { $sql .= ' AND (a.title LIKE :q OR a.content LIKE :q)'; $params[':q'] = "%$q%"; }
if (in_array($priorityFilter, ['normal','high','urgent'], true)) {
    $sql .= ' AND a.priority = :p'; $params[':p'] = $priorityFilter;
}
$sql .= ' ORDER BY a.is_pinned DESC, a.created_at DESC';
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <?php if ($canPost): ?>
    <details class="bg-white border border-slate-200 rounded-2xl shadow-sm">
      <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900 flex items-center gap-2">
        <i class="lucide lucide-plus-circle text-brand-600"></i> Post a new announcement
      </summary>
      <form method="post" enctype="multipart/form-data" class="p-5 border-t border-slate-200 grid sm:grid-cols-2 gap-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Title *</label>
          <input name="title" required class="w-full px-3 py-2 rounded-lg border border-slate-300 focus:ring-2 focus:ring-brand-500/40 focus:border-brand-500">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Content *</label>
          <textarea name="content" required rows="4" class="w-full px-3 py-2 rounded-lg border border-slate-300 focus:ring-2 focus:ring-brand-500/40 focus:border-brand-500"></textarea>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Priority</label>
          <select name="priority" class="w-full px-3 py-2 rounded-lg border border-slate-300">
            <option value="normal">Normal</option>
            <option value="high">High</option>
            <option value="urgent">Urgent</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Image (optional)</label>
          <input type="file" name="image" accept="image/*" class="w-full text-sm">
        </div>
        <?php if (in_array($user['role'], ['admin','captain'], true)): ?>
          <label class="sm:col-span-2 inline-flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="is_pinned" value="1" class="rounded border-slate-300 text-brand-600">
            Pin this announcement to the top
          </label>
        <?php endif; ?>
        <div class="sm:col-span-2 flex justify-end">
          <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700">
            <i class="lucide lucide-send"></i> Publish
          </button>
        </div>
      </form>
    </details>
  <?php endif; ?>

  <form class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
      <label class="block text-sm font-medium text-slate-700 mb-1">Search</label>
      <input name="q" value="<?= e($q) ?>" placeholder="Title or content…" class="w-full px-3 py-2 rounded-lg border border-slate-300">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Priority</label>
      <select name="priority" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach (['normal','high','urgent'] as $p): ?>
          <option value="<?= $p ?>" <?= $priorityFilter===$p?'selected':'' ?>><?= ucfirst($p) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="rounded-lg bg-slate-800 text-white px-4 py-2 hover:bg-slate-900"><i class="lucide lucide-search"></i> Filter</button>
  </form>

  <div class="grid lg:grid-cols-2 gap-4">
    <?php if (!$rows): ?>
      <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl p-8 text-center text-slate-500">No announcements found.</div>
    <?php else: foreach ($rows as $r): ?>
      <article class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden flex flex-col">
        <?php if (!empty($r['image_path'])): ?>
          <img src="<?= e(upload_url($r['image_path'])) ?>" alt="" class="h-44 w-full object-cover">
        <?php endif; ?>
        <div class="p-5 flex-1 flex flex-col">
          <div class="flex items-center flex-wrap gap-2 mb-2">
            <?php if ($r['is_pinned']): ?><span class="text-xs px-2 py-0.5 rounded-full bg-brand-100 text-brand-700 font-semibold"><i class="lucide lucide-pin text-xs"></i> Pinned</span><?php endif; ?>
            <?= status_badge($r['priority']) ?>
          </div>
          <h3 class="font-bold text-lg text-slate-900"><?= e($r['title']) ?></h3>
          <p class="mt-2 text-sm text-slate-700 whitespace-pre-wrap"><?= e($r['content']) ?></p>
          <div class="mt-4 flex items-center justify-between text-xs text-slate-500">
            <div>By <span class="font-medium text-slate-700"><?= e($r['full_name']) ?></span> · <?= e(role_label($r['role'])) ?></div>
            <div><?= format_dt($r['created_at']) ?></div>
          </div>
          <?php if ($user['role'] === 'admin' || (int)$r['user_id'] === (int)$user['id']): ?>
            <form method="post" class="mt-4 self-end" data-confirm="Delete this announcement?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="text-sm text-red-600 hover:underline inline-flex items-center gap-1"><i class="lucide lucide-trash-2"></i> Delete</button>
            </form>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; endif; ?>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
