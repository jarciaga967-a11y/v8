<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Notifications';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_all_read') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :u')
            ->execute([':u'=>$user['id']]);
    }
    if ($action === 'delete_all') {
        $pdo->prepare('DELETE FROM notifications WHERE user_id = :u')
            ->execute([':u'=>$user['id']]);
    }
    if ($action === 'mark_read') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :i AND user_id = :u')
            ->execute([':i'=>$id, ':u'=>$user['id']]);
    }
    redirect('notifications.php');
}

// Mark all visible as read on view (UX choice)
$stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = :u ORDER BY created_at DESC LIMIT 200');
$stmt->execute([':u'=>$user['id']]);
$items = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>
<div class="space-y-4">
  <div class="flex justify-between items-center">
    <p class="text-sm text-slate-600">All your activity in one place.</p>
    <div class="flex gap-2">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="mark_all_read">
        <button class="rounded-lg bg-slate-100 text-slate-700 px-3 py-1.5 text-sm hover:bg-slate-200"><i class="lucide lucide-check-check"></i> Mark all read</button>
      </form>
      <form method="post" data-confirm="Delete all notifications?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete_all">
        <button class="rounded-lg bg-red-50 text-red-700 px-3 py-1.5 text-sm hover:bg-red-100"><i class="lucide lucide-trash-2"></i> Clear all</button>
      </form>
    </div>
  </div>

  <div class="bg-white border border-slate-200 rounded-2xl shadow-sm divide-y divide-slate-100">
    <?php if (!$items): ?>
      <div class="p-8 text-center text-slate-500">No notifications yet.</div>
    <?php else: foreach ($items as $n): ?>
      <div class="p-4 flex items-start gap-3 <?= $n['is_read'] ? '' : 'bg-brand-50/40' ?>">
        <div class="h-9 w-9 rounded-full <?= $n['is_read'] ? 'bg-slate-100 text-slate-500' : 'bg-brand-100 text-brand-700' ?> inline-flex items-center justify-center">
          <i class="lucide lucide-bell"></i>
        </div>
        <div class="flex-1">
          <div class="text-sm text-slate-800"><?= e($n['message']) ?></div>
          <div class="text-xs text-slate-500 mt-0.5"><?= format_dt($n['created_at']) ?></div>
        </div>
        <div class="flex items-center gap-2">
          <?php if (!empty($n['link'])): ?>
            <a href="<?= url($n['link']) ?>" class="text-xs text-brand-600 font-medium hover:underline">Open</a>
          <?php endif; ?>
          <?php if (!$n['is_read']): ?>
            <form method="post" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="mark_read">
              <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
              <button class="text-xs text-slate-500 hover:text-slate-800">Mark read</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
