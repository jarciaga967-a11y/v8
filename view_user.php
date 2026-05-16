<?php
require_once __DIR__ . '/includes/auth.php';
$me = require_login();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM users WHERE id = :i AND status = "active"');
$stmt->execute([':i'=>$id]);
$profile = $stmt->fetch();

if (!$profile) {
    flash('error','That profile is not available.');
    redirect('directory.php');
}

$pageTitle = $profile['full_name'];

// Handle review submission (only residents can review)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'review' && (int)$profile['id'] !== (int)$me['id']) {
        $rating = (int)($_POST['rating'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');
        if ($rating >= 1 && $rating <= 5) {
            $up = $pdo->prepare(
                'INSERT INTO directory_reviews (provider_id, reviewer_id, rating, comment)
                 VALUES (:p, :r, :rt, :c)
                 ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), created_at = CURRENT_TIMESTAMP'
            );
            $up->execute([':p'=>$profile['id'], ':r'=>$me['id'], ':rt'=>$rating, ':c'=>$comment ?: null]);
            notify((int)$profile['id'], $me['full_name'] . ' left you a ' . $rating . '-star review.', 'view_user.php?id=' . $profile['id']);
            flash('success','Review saved.');
        }
        redirect('view_user.php?id=' . $profile['id']);
    }
}

// Aggregate review stats
$rStats = $pdo->prepare('SELECT COUNT(*) AS c, AVG(rating) AS avg FROM directory_reviews WHERE provider_id = :p');
$rStats->execute([':p'=>$profile['id']]);
$stats = $rStats->fetch();
$reviewsCount = (int)$stats['c'];
$avgRating = $reviewsCount ? round((float)$stats['avg'], 1) : 0;

// Recent reviews
$revStmt = $pdo->prepare(
    'SELECT r.*, u.full_name FROM directory_reviews r
     JOIN users u ON u.id = r.reviewer_id
     WHERE r.provider_id = :p ORDER BY r.created_at DESC LIMIT 10'
);
$revStmt->execute([':p'=>$profile['id']]);
$reviews = $revStmt->fetchAll();

// User's directory posts and business listings
$dp = $pdo->prepare('SELECT * FROM directory_posts WHERE user_id = :u ORDER BY created_at DESC');
$dp->execute([':u'=>$profile['id']]);
$dirPosts = $dp->fetchAll();

$bz = $pdo->prepare('SELECT * FROM business_listings WHERE user_id = :u ORDER BY created_at DESC');
$bz->execute([':u'=>$profile['id']]);
$businesses = $bz->fetchAll();

// Current viewer's existing review
$mine = $pdo->prepare('SELECT * FROM directory_reviews WHERE provider_id = :p AND reviewer_id = :r');
$mine->execute([':p'=>$profile['id'], ':r'=>$me['id']]);
$myReview = $mine->fetch();

include __DIR__ . '/includes/header.php';

function star_row(float $val, int $size = 16): string {
    $out = '<div class="inline-flex items-center gap-0.5">';
    for ($i = 1; $i <= 5; $i++) {
        if ($val >= $i)          $cls = 'text-amber-400';
        elseif ($val >= $i - 0.5) $cls = 'text-amber-400';
        else                      $cls = 'text-slate-300';
        $out .= '<i class="lucide lucide-star ' . $cls . '" style="font-size:'.$size.'px"></i>';
    }
    $out .= '</div>';
    return $out;
}
?>

<!-- Hero card -->
<div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
  <div class="h-32 bg-gradient-to-br from-brand-500 via-brand-600 to-indigo-700 relative">
    <div class="absolute inset-0 opacity-30" style="background-image:radial-gradient(circle at 20% 20%, white 1px, transparent 1px);background-size:24px 24px"></div>
  </div>
  <div class="p-6 pt-0">
    <div class="flex flex-col sm:flex-row items-start sm:items-end justify-between gap-4 -mt-12">
      <div class="flex items-end gap-4">
        <?php if (!empty($profile['profile_image'])): ?>
          <img src="<?= e(upload_url($profile['profile_image'])) ?>" alt="" class="h-24 w-24 rounded-2xl object-cover border-4 border-white shadow-lg">
        <?php else: ?>
          <div class="h-24 w-24 rounded-2xl bg-brand-100 text-brand-700 inline-flex items-center justify-center text-4xl font-extrabold border-4 border-white shadow-lg"><?= e(strtoupper(substr($profile['full_name'],0,1))) ?></div>
        <?php endif; ?>
        <div>
          <h1 class="text-2xl font-extrabold text-slate-900"><?= e($profile['full_name']) ?></h1>
          <div class="text-sm text-slate-500"><?= e(role_label($profile['role'])) ?> · Member since <?= format_date($profile['created_at']) ?></div>
          <div class="mt-2 flex items-center gap-2 flex-wrap text-sm text-slate-600">
            <?php echo star_row($avgRating, 18); ?>
            <span class="font-semibold text-slate-800"><?= $reviewsCount ? $avgRating : '—' ?></span>
            <span class="text-slate-500">(<?= $reviewsCount ?> review<?= $reviewsCount===1?'':'s' ?>)</span>
          </div>
        </div>
      </div>
      <?php if ((int)$profile['id'] !== (int)$me['id']): ?>
        <div class="flex gap-2 flex-wrap">
          <a href="<?= url('messages.php?to=' . $profile['id'] . '&subject=' . urlencode('Hello ' . explode(' ',$profile['full_name'])[0])) ?>" class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-4 py-2 font-semibold hover:bg-brand-700 shadow shadow-brand-500/30">
            <i class="lucide lucide-message-circle"></i> Send message
          </a>
          <?php if (!empty($profile['phone'])): ?>
            <a href="tel:<?= e($profile['phone']) ?>" class="inline-flex items-center gap-2 rounded-lg bg-slate-100 text-slate-800 px-4 py-2 font-medium hover:bg-slate-200">
              <i class="lucide lucide-phone"></i> Call
            </a>
          <?php endif; ?>
          <?php if (!empty($profile['email'])): ?>
            <a href="mailto:<?= e($profile['email']) ?>" class="inline-flex items-center gap-2 rounded-lg bg-slate-100 text-slate-800 px-4 py-2 font-medium hover:bg-slate-200">
              <i class="lucide lucide-mail"></i> Email
            </a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!empty($profile['bio'])): ?>
      <p class="mt-5 text-slate-700 leading-relaxed whitespace-pre-wrap"><?= e($profile['bio']) ?></p>
    <?php endif; ?>

    <dl class="mt-5 grid sm:grid-cols-3 gap-3 text-sm">
      <?php if (!empty($profile['address'])): ?>
        <div class="rounded-lg bg-slate-50 px-3 py-2"><dt class="text-xs text-slate-500">Address</dt><dd class="text-slate-800"><?= e($profile['address']) ?></dd></div>
      <?php endif; ?>
      <?php if (!empty($profile['phone'])): ?>
        <div class="rounded-lg bg-slate-50 px-3 py-2"><dt class="text-xs text-slate-500">Phone</dt><dd class="text-slate-800"><?= e($profile['phone']) ?></dd></div>
      <?php endif; ?>
      <?php if (!empty($profile['email'])): ?>
        <div class="rounded-lg bg-slate-50 px-3 py-2"><dt class="text-xs text-slate-500">Email</dt><dd class="text-slate-800 truncate"><?= e($profile['email']) ?></dd></div>
      <?php endif; ?>
    </dl>
  </div>
</div>

<!-- Tabs -->
<div class="mt-6 grid lg:grid-cols-3 gap-6">
  <!-- Directory posts & businesses -->
  <div class="lg:col-span-2 space-y-6">
    <section>
      <h2 class="text-lg font-bold text-slate-900 mb-3 flex items-center gap-2"><i class="lucide lucide-users-round text-indigo-600"></i> Directory posts</h2>
      <?php if (!$dirPosts): ?>
        <div class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-slate-500 text-sm">No directory posts yet.</div>
      <?php else: ?>
        <div class="grid sm:grid-cols-2 gap-4">
          <?php foreach ($dirPosts as $p): ?>
            <article class="bg-white border border-slate-200 rounded-xl p-4 hover:shadow-md transition">
              <span class="inline-flex w-fit text-[10px] px-2 py-0.5 rounded-full bg-brand-50 text-brand-700 font-bold uppercase"><?= e($p['post_type']) ?></span>
              <h3 class="mt-2 font-bold text-slate-900"><?= e($p['title']) ?></h3>
              <p class="text-sm text-slate-600 mt-1 line-clamp-3"><?= e($p['content']) ?></p>
              <?php if ($p['skills']): ?>
                <div class="mt-2 flex flex-wrap gap-1">
                  <?php foreach (array_filter(array_map('trim', explode(',', $p['skills']))) as $t): ?>
                    <span class="text-[10px] bg-slate-100 text-slate-700 px-2 py-0.5 rounded-full"><?= e($t) ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if ((int)$profile['id'] !== (int)$me['id']): ?>
                <a href="<?= url('messages.php?to=' . $profile['id'] . '&related_type=directory&related_id=' . (int)$p['id'] . '&subject=' . urlencode('Inquiry: ' . $p['title'])) ?>" class="mt-3 inline-flex items-center gap-1 text-xs text-brand-700 font-semibold hover:underline">
                  <i class="lucide lucide-message-circle"></i> Send inquiry
                </a>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section>
      <h2 class="text-lg font-bold text-slate-900 mb-3 flex items-center gap-2"><i class="lucide lucide-store text-amber-600"></i> Businesses</h2>
      <?php if (!$businesses): ?>
        <div class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-slate-500 text-sm">No businesses listed.</div>
      <?php else: ?>
        <div class="grid sm:grid-cols-2 gap-4">
          <?php foreach ($businesses as $b): ?>
            <article class="bg-white border border-slate-200 rounded-xl overflow-hidden hover:shadow-md transition">
              <?php if (!empty($b['image_path'])): ?>
                <img src="<?= e(upload_url($b['image_path'])) ?>" alt="" class="h-32 w-full object-cover">
              <?php else: ?>
                <div class="h-32 bg-gradient-to-br from-amber-100 to-amber-200 flex items-center justify-center text-amber-700"><i class="lucide lucide-store text-4xl"></i></div>
              <?php endif; ?>
              <div class="p-4">
                <?php if (!empty($b['category'])): ?><span class="inline-flex text-[10px] px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-bold uppercase"><?= e($b['category']) ?></span><?php endif; ?>
                <h3 class="mt-1 font-bold text-slate-900"><?= e($b['business_name']) ?></h3>
                <p class="text-sm text-slate-600 mt-1 line-clamp-3"><?= e($b['description']) ?></p>
                <?php if ((int)$profile['id'] !== (int)$me['id']): ?>
                  <a href="<?= url('messages.php?to=' . $profile['id'] . '&related_type=business&related_id=' . (int)$b['id'] . '&subject=' . urlencode('Inquiry: ' . $b['business_name'])) ?>" class="mt-3 inline-flex items-center gap-1 text-xs text-brand-700 font-semibold hover:underline">
                    <i class="lucide lucide-message-circle"></i> Send inquiry
                  </a>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <!-- Reviews -->
  <aside class="space-y-4">
    <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-sm">
      <h2 class="font-bold text-slate-900 flex items-center gap-2 mb-4"><i class="lucide lucide-star text-amber-500"></i> Ratings &amp; reviews</h2>

      <?php if ((int)$profile['id'] !== (int)$me['id']): ?>
        <form method="post" class="space-y-3 mb-5 bg-slate-50 p-4 rounded-xl border border-slate-200">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="review">
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Your rating</label>
            <div class="flex gap-1 text-2xl">
              <?php for ($i = 1; $i <= 5; $i++): ?>
                <label class="cursor-pointer">
                  <input type="radio" name="rating" value="<?= $i ?>" class="peer sr-only" <?= ($myReview && (int)$myReview['rating']===$i) ? 'checked' : '' ?>>
                  <i class="lucide lucide-star text-slate-300 peer-checked:text-amber-400 hover:text-amber-400 transition"></i>
                </label>
              <?php endfor; ?>
            </div>
          </div>
          <div>
            <textarea name="comment" rows="3" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm" placeholder="Share your experience (optional)"><?= e($myReview['comment'] ?? '') ?></textarea>
          </div>
          <button class="w-full rounded-lg bg-brand-600 text-white py-2 font-medium hover:bg-brand-700">
            <?= $myReview ? 'Update review' : 'Submit review' ?>
          </button>
        </form>
      <?php endif; ?>

      <?php if (!$reviews): ?>
        <p class="text-sm text-slate-500">No reviews yet — be the first!</p>
      <?php else: ?>
        <ul class="space-y-4">
          <?php foreach ($reviews as $r): ?>
            <li class="border-b border-slate-100 pb-3 last:border-0 last:pb-0">
              <div class="flex items-center gap-2">
                <div class="h-8 w-8 rounded-full bg-slate-100 text-slate-700 inline-flex items-center justify-center text-sm font-bold"><?= e(strtoupper(substr($r['full_name'],0,1))) ?></div>
                <div>
                  <div class="text-sm font-semibold text-slate-800"><?= e($r['full_name']) ?></div>
                  <div class="text-xs text-slate-500"><?= format_date($r['created_at']) ?></div>
                </div>
                <div class="ml-auto"><?= star_row((float)$r['rating'], 14) ?></div>
              </div>
              <?php if (!empty($r['comment'])): ?>
                <p class="mt-2 text-sm text-slate-700 whitespace-pre-wrap"><?= e($r['comment']) ?></p>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </aside>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
