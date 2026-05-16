<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'Messages';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'send') {
        $recipientId = (int)($_POST['recipient_id'] ?? 0);
        $subject = trim($_POST['subject'] ?? '');
        $body = trim($_POST['body'] ?? '');
        $relatedType = in_array($_POST['related_type'] ?? '', ['directory','business','general','complaint','appointment'], true) ? $_POST['related_type'] : 'general';
        $relatedId = (int)($_POST['related_id'] ?? 0) ?: null;
        $parentId  = (int)($_POST['parent_id'] ?? 0) ?: null;

        if ($recipientId <= 0 || $recipientId === (int)$user['id']) {
            flash('error','Invalid recipient.');
            redirect('messages.php');
        }
        if ($body === '') {
            flash('error','Message body is required.');
            redirect('messages.php');
        }

        // Verify recipient exists
        $chk = $pdo->prepare('SELECT id, full_name FROM users WHERE id = :i AND status = "active"');
        $chk->execute([':i'=>$recipientId]);
        if (!$row = $chk->fetch()) {
            flash('error','Recipient not found.');
            redirect('messages.php');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO messages (sender_id, recipient_id, subject, body, related_type, related_id, parent_id)
             VALUES (:s, :r, :sub, :b, :rt, :rid, :pid)'
        );
        $stmt->execute([
            ':s'=>$user['id'], ':r'=>$recipientId,
            ':sub'=>$subject ?: null, ':b'=>$body,
            ':rt'=>$relatedType, ':rid'=>$relatedId, ':pid'=>$parentId
        ]);
        notify($recipientId, 'New message from ' . $user['full_name'], 'messages.php?box=inbox');
        flash('success','Message sent.');
        redirect('messages.php?box=sent');
    }

    if ($action === 'mark_read') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE messages SET is_read = 1 WHERE id = :i AND recipient_id = :u')
            ->execute([':i'=>$id, ':u'=>$user['id']]);
        redirect('messages.php?box=inbox&open=' . $id);
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM messages WHERE id = :i AND (sender_id = :u OR recipient_id = :u)')
            ->execute([':i'=>$id, ':u'=>$user['id']]);
        flash('success','Message deleted.');
        redirect('messages.php');
    }
}

$box = $_GET['box'] ?? 'inbox';
$openId = (int)($_GET['open'] ?? 0);
$composeTo = (int)($_GET['to'] ?? 0);
$composeRelType = $_GET['related_type'] ?? 'general';
$composeRelId = (int)($_GET['related_id'] ?? 0);
$composeSubject = $_GET['subject'] ?? '';

// Unread badge count
$cnt = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE recipient_id = :u AND is_read = 0');
$cnt->execute([':u'=>$user['id']]);
$unreadCount = (int)$cnt->fetchColumn();

// List messages
if ($box === 'sent') {
    $sql = 'SELECT m.*, u.full_name AS other_name, u.role AS other_role, u.profile_image AS other_pic
            FROM messages m JOIN users u ON u.id = m.recipient_id
            WHERE m.sender_id = :u ORDER BY m.created_at DESC';
} else {
    $box = 'inbox';
    $sql = 'SELECT m.*, u.full_name AS other_name, u.role AS other_role, u.profile_image AS other_pic
            FROM messages m JOIN users u ON u.id = m.sender_id
            WHERE m.recipient_id = :u ORDER BY m.created_at DESC';
}
$stmt = $pdo->prepare($sql);
$stmt->execute([':u'=>$user['id']]);
$messages = $stmt->fetchAll();

// Opened message
$opened = null;
if ($openId) {
    $q = $pdo->prepare(
        'SELECT m.*, s.full_name AS sender_name, s.role AS sender_role, s.id AS sender_id,
                r.full_name AS recipient_name
         FROM messages m
         JOIN users s ON s.id = m.sender_id
         JOIN users r ON r.id = m.recipient_id
         WHERE m.id = :i AND (m.sender_id = :u OR m.recipient_id = :u)'
    );
    $q->execute([':i'=>$openId, ':u'=>$user['id']]);
    $opened = $q->fetch() ?: null;
    if ($opened && (int)$opened['recipient_id'] === (int)$user['id'] && !$opened['is_read']) {
        $pdo->prepare('UPDATE messages SET is_read = 1 WHERE id = :i')->execute([':i'=>$openId]);
        $opened['is_read'] = 1;
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="grid lg:grid-cols-12 gap-6">
  <!-- Sidebar -->
  <aside class="lg:col-span-3 space-y-4">
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4">
      <a href="<?= url('messages.php?compose=1') ?>" class="block w-full text-center rounded-lg bg-brand-600 text-white py-2.5 font-semibold hover:bg-brand-700 shadow shadow-brand-500/30">
        <i class="lucide lucide-pen-square"></i> Compose
      </a>
      <nav class="mt-4 space-y-1 text-sm">
        <a href="<?= url('messages.php?box=inbox') ?>" class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg <?= $box==='inbox'?'bg-brand-50 text-brand-700 font-semibold':'text-slate-700 hover:bg-slate-100' ?>">
          <span><i class="lucide lucide-inbox"></i> Inbox</span>
          <?php if ($unreadCount): ?><span class="inline-flex items-center justify-center min-w-5 px-1.5 h-5 text-[10px] font-bold rounded-full bg-rose-600 text-white"><?= $unreadCount ?></span><?php endif; ?>
        </a>
        <a href="<?= url('messages.php?box=sent') ?>" class="flex items-center gap-2 px-3 py-2 rounded-lg <?= $box==='sent'?'bg-brand-50 text-brand-700 font-semibold':'text-slate-700 hover:bg-slate-100' ?>">
          <i class="lucide lucide-send"></i> Sent
        </a>
      </nav>
    </div>
    <div class="bg-gradient-to-br from-brand-600 to-indigo-700 text-white rounded-2xl p-5 shadow-lg">
      <i class="lucide lucide-info text-2xl text-blue-200"></i>
      <p class="mt-2 text-sm leading-relaxed">
        Use messages to inquire about services, hire skilled residents, or follow up on
        a request. Be polite and respectful — this is our community.
      </p>
    </div>
  </aside>

  <!-- Main -->
  <main class="lg:col-span-9">
    <?php if (!empty($_GET['compose']) || $composeTo): ?>
      <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
        <h2 class="font-bold text-slate-900 text-lg flex items-center gap-2"><i class="lucide lucide-pen-square text-brand-600"></i> New message</h2>
        <form method="post" class="mt-4 space-y-4">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="send">
          <input type="hidden" name="related_type" value="<?= e($composeRelType) ?>">
          <input type="hidden" name="related_id" value="<?= (int)$composeRelId ?>">
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Recipient *</label>
            <?php
              if ($composeTo) {
                  $rs = $pdo->prepare('SELECT id, full_name, role FROM users WHERE id = :i');
                  $rs->execute([':i'=>$composeTo]);
                  $rcp = $rs->fetch();
              } else { $rcp = null; }
            ?>
            <?php if ($rcp): ?>
              <input type="hidden" name="recipient_id" value="<?= (int)$rcp['id'] ?>">
              <div class="inline-flex items-center gap-2 px-3 py-2 rounded-lg bg-brand-50 border border-brand-100">
                <div class="h-8 w-8 rounded-full bg-brand-200 text-brand-800 inline-flex items-center justify-center font-bold"><?= e(strtoupper(substr($rcp['full_name'],0,1))) ?></div>
                <div>
                  <div class="font-semibold text-slate-900 text-sm"><?= e($rcp['full_name']) ?></div>
                  <div class="text-xs text-slate-500"><?= e(role_label($rcp['role'])) ?></div>
                </div>
              </div>
            <?php else: ?>
              <select name="recipient_id" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
                <option value="">— choose a community member —</option>
                <?php
                $users = $pdo->prepare('SELECT id, full_name, role FROM users WHERE id <> :me AND status = "active" ORDER BY full_name');
                $users->execute([':me'=>$user['id']]);
                foreach ($users as $u): ?>
                  <option value="<?= (int)$u['id'] ?>"><?= e($u['full_name']) ?> · <?= e(role_label($u['role'])) ?></option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Subject</label>
            <input name="subject" value="<?= e($composeSubject) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="e.g. Inquiry about your welding service">
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Message *</label>
            <textarea name="body" rows="6" required class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Type your message here…"></textarea>
          </div>
          <div class="flex items-center justify-between">
            <a href="<?= url('messages.php') ?>" class="text-sm text-slate-500 hover:underline">Cancel</a>
            <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2.5 font-semibold hover:bg-brand-700">
              <i class="lucide lucide-send"></i> Send message
            </button>
          </div>
        </form>
      </div>

    <?php elseif ($opened): ?>
      <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
          <a href="<?= url('messages.php?box=' . $box) ?>" class="text-sm text-slate-600 hover:text-brand-700 inline-flex items-center gap-1"><i class="lucide lucide-arrow-left"></i> Back to <?= e(ucfirst($box)) ?></a>
          <form method="post" data-confirm="Delete this message?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$opened['id'] ?>">
            <button class="text-sm text-red-600 hover:underline inline-flex items-center gap-1"><i class="lucide lucide-trash-2"></i> Delete</button>
          </form>
        </div>
        <div class="px-6 py-5">
          <h2 class="text-xl font-bold text-slate-900"><?= e($opened['subject'] ?: '(no subject)') ?></h2>
          <div class="mt-2 flex items-center gap-3 text-sm text-slate-500">
            <a href="<?= url('view_user.php?id=' . (int)$opened['sender_id']) ?>" class="inline-flex items-center gap-2 group">
              <span class="h-8 w-8 rounded-full bg-brand-100 text-brand-700 inline-flex items-center justify-center font-bold"><?= e(strtoupper(substr($opened['sender_name'],0,1))) ?></span>
              <span class="font-medium text-slate-800 group-hover:text-brand-700"><?= e($opened['sender_name']) ?></span>
              <span class="text-xs text-slate-500">· <?= e(role_label($opened['sender_role'])) ?></span>
            </a>
            <span>·</span>
            <span><?= format_dt($opened['created_at']) ?></span>
          </div>
          <div class="mt-6 prose max-w-none whitespace-pre-wrap text-slate-800 leading-relaxed"><?= e($opened['body']) ?></div>

          <?php if ((int)$opened['sender_id'] !== (int)$user['id']): ?>
            <div class="mt-8 pt-6 border-t border-slate-200">
              <h3 class="font-semibold text-slate-900 mb-3 flex items-center gap-2"><i class="lucide lucide-reply text-brand-600"></i> Quick reply</h3>
              <form method="post" class="space-y-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="send">
                <input type="hidden" name="recipient_id" value="<?= (int)$opened['sender_id'] ?>">
                <input type="hidden" name="parent_id" value="<?= (int)$opened['id'] ?>">
                <input type="hidden" name="subject" value="Re: <?= e($opened['subject']) ?>">
                <textarea name="body" rows="4" required class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Write your reply…"></textarea>
                <div class="flex justify-end">
                  <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700">
                    <i class="lucide lucide-send"></i> Send reply
                  </button>
                </div>
              </form>
            </div>
          <?php endif; ?>
        </div>
      </div>

    <?php else: ?>
      <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
          <h2 class="font-bold text-slate-900"><?= $box === 'sent' ? 'Sent messages' : 'Inbox' ?></h2>
          <span class="text-xs text-slate-500"><?= count($messages) ?> message<?= count($messages)===1?'':'s' ?></span>
        </div>
        <ul class="divide-y divide-slate-100">
          <?php if (!$messages): ?>
            <li class="p-10 text-center text-slate-500">
              <i class="lucide lucide-inbox text-4xl text-slate-300"></i>
              <div class="mt-3">No messages yet.</div>
            </li>
          <?php else: foreach ($messages as $m): ?>
            <li class="<?= ($box==='inbox' && !$m['is_read']) ? 'bg-brand-50/40' : '' ?>">
              <a href="<?= url('messages.php?box=' . $box . '&open=' . (int)$m['id']) ?>" class="flex items-start gap-4 p-4 hover:bg-slate-50 transition">
                <div class="h-10 w-10 rounded-full bg-brand-100 text-brand-700 inline-flex items-center justify-center font-bold flex-shrink-0"><?= e(strtoupper(substr($m['other_name'],0,1))) ?></div>
                <div class="flex-1 min-w-0">
                  <div class="flex items-baseline justify-between gap-2">
                    <div class="font-semibold <?= ($box==='inbox' && !$m['is_read']) ? 'text-slate-900' : 'text-slate-700' ?> truncate"><?= e($m['other_name']) ?></div>
                    <div class="text-xs text-slate-500 flex-shrink-0"><?= format_dt($m['created_at']) ?></div>
                  </div>
                  <div class="text-sm <?= ($box==='inbox' && !$m['is_read']) ? 'font-semibold text-slate-800' : 'text-slate-700' ?> truncate"><?= e($m['subject'] ?: '(no subject)') ?></div>
                  <div class="text-xs text-slate-500 truncate"><?= e(mb_strimwidth($m['body'], 0, 110, '…')) ?></div>
                </div>
                <?php if ($box==='inbox' && !$m['is_read']): ?>
                  <span class="h-2.5 w-2.5 rounded-full bg-brand-600 mt-1.5 flex-shrink-0"></span>
                <?php endif; ?>
              </a>
            </li>
          <?php endforeach; endif; ?>
        </ul>
      </div>
    <?php endif; ?>
  </main>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
