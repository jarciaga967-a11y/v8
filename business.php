<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Business Listings';

$canPost = $user['role'] === 'resident';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canPost) {
        $name = trim($_POST['business_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $addr = trim($_POST['address'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        $hours = trim($_POST['hours'] ?? '');

        if ($name === '' || $desc === '') {
            flash('error','Business name and description are required.');
        } else {
            try { $img = handle_upload('image', 'business', ALLOWED_IMG); }
            catch (RuntimeException $e) { flash('error',$e->getMessage()); redirect('business.php'); }

            $stmt = $pdo->prepare(
                'INSERT INTO business_listings (user_id, business_name, category, description, address, contact, hours, image_path)
                 VALUES (:u, :n, :c, :d, :a, :ct, :h, :i)'
            );
            $stmt->execute([
                ':u'=>$user['id'], ':n'=>$name, ':c'=>$category ?: null,
                ':d'=>$desc, ':a'=>$addr ?: null, ':ct'=>$contact ?: null,
                ':h'=>$hours ?: null, ':i'=>$img
            ]);
            flash('success','Business listing published.');
        }
        redirect('business.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('SELECT user_id FROM business_listings WHERE id = :i');
        $stmt->execute([':i'=>$id]);
        $row = $stmt->fetch();
        if ($row && ($user['role'] === 'admin' || (int)$row['user_id'] === (int)$user['id'])) {
            $pdo->prepare('DELETE FROM business_listings WHERE id = :i')->execute([':i'=>$id]);
            flash('success','Listing deleted.');
        }
        redirect('business.php');
    }
}

$q = trim($_GET['q'] ?? '');
$cat = trim($_GET['cat'] ?? '');

$sql = 'SELECT b.*, u.full_name FROM business_listings b
        JOIN users u ON u.id = b.user_id WHERE 1=1';
$params = [];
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
          <label class="block text-sm font-medium text-slate-700 mb-1">Business name *</label>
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
          <label class="block text-sm font-medium text-slate-700 mb-1">Description *</label>
          <textarea name="description" required rows="3" class="w-full px-3 py-2 rounded-lg border border-slate-300"></textarea>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Address</label>
          <input name="address" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Contact</label>
          <input name="contact" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Hours</label>
          <input name="hours" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="e.g. Mon-Sat 8AM–6PM">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Photo (optional)</label>
          <input type="file" name="image" accept="image/*" class="w-full text-sm">
        </div>
        <div class="sm:col-span-2 flex justify-end">
          <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700">
            <i class="lucide lucide-send"></i> Publish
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
          <?php if (!empty($r['category'])): ?>
            <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-semibold uppercase tracking-wide"><?= e($r['category']) ?></span>
          <?php endif; ?>
          <h3 class="mt-2 font-bold text-slate-900"><?= e($r['business_name']) ?></h3>
          <p class="text-sm text-slate-600 mt-1 whitespace-pre-wrap"><?= e($r['description']) ?></p>
          <div class="mt-3 space-y-1 text-xs text-slate-500">
            <?php if (!empty($r['address'])): ?><div class="flex items-center gap-2"><i class="lucide lucide-map-pin"></i> <?= e($r['address']) ?></div><?php endif; ?>
            <?php if (!empty($r['contact'])): ?><div class="flex items-center gap-2"><i class="lucide lucide-phone"></i> <?= e($r['contact']) ?></div><?php endif; ?>
            <?php if (!empty($r['hours'])): ?><div class="flex items-center gap-2"><i class="lucide lucide-clock"></i> <?= e($r['hours']) ?></div><?php endif; ?>
            <a href="<?= url('view_user.php?id=' . (int)$r['user_id']) ?>" class="flex items-center gap-2 hover:text-brand-700 font-medium text-slate-700">
              <i class="lucide lucide-user"></i> <?= e($r['full_name']) ?>
            </a>
          </div>
          <div class="mt-4 flex gap-2 flex-wrap">
            <a href="<?= url('view_user.php?id=' . (int)$r['user_id']) ?>" class="inline-flex items-center gap-1 rounded-lg bg-slate-100 text-slate-700 px-3 py-1.5 text-xs font-semibold hover:bg-slate-200">
              <i class="lucide lucide-user"></i> View owner
            </a>
            <?php if ((int)$r['user_id'] !== (int)$user['id']): ?>
              <a href="<?= url('messages.php?to=' . (int)$r['user_id'] . '&related_type=business&related_id=' . (int)$r['id'] . '&subject=' . urlencode('Inquiry: ' . $r['business_name'])) ?>" class="inline-flex items-center gap-1 rounded-lg bg-brand-600 text-white px-3 py-1.5 text-xs font-semibold hover:bg-brand-700 shadow shadow-brand-500/30">
                <i class="lucide lucide-message-circle"></i> Contact
              </a>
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
