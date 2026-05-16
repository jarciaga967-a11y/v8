<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_role('admin');
$pdo = db();
$pageTitle = 'Manage Users';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $username = trim($_POST['username'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role = $_POST['role'] ?? '';
        $password = $_POST['password'] ?? '';

        $allowedRoles = ['secretary','kagawad','captain','tanod','resident'];
        if (!in_array($role, $allowedRoles, true)) {
            flash('error','Invalid role.');
        } elseif (!preg_match('/^[a-zA-Z0-9_.]{3,30}$/', $username)) {
            flash('error','Username must be 3–30 chars (letters, digits, _ or .).');
        } elseif ($fullName === '') {
            flash('error','Full name is required.');
        } elseif (strlen($password) < 6) {
            flash('error','Password must be at least 6 characters.');
        } else {
            $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :u');
            $check->execute([':u'=>$username]);
            if ((int)$check->fetchColumn() > 0) {
                flash('error','That username is already taken.');
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'INSERT INTO users (username, password_hash, full_name, email, phone, role, status)
                     VALUES (:u, :h, :n, :e, :p, :r, "active")'
                );
                $stmt->execute([
                    ':u'=>$username, ':h'=>$hash, ':n'=>$fullName,
                    ':e'=>$email ?: null, ':p'=>$phone ?: null, ':r'=>$role
                ]);
                $newId = (int)$pdo->lastInsertId();
                notify($newId, 'Your account was created. Welcome to PanipOne!', 'profile.php');
                flash('success','Account created successfully.');
            }
        }
        redirect('users.php');
    }

    if ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$user['id']) {
            flash('error','You cannot suspend your own account.');
        } else {
            $pdo->prepare(
                'UPDATE users SET status = IF(status="active","suspended","active") WHERE id = :i'
            )->execute([':i'=>$id]);
            flash('success','User status updated.');
        }
        redirect('users.php');
    }

    if ($action === 'reset_password') {
        $id = (int)($_POST['id'] ?? 0);
        $newPw = $_POST['new_password'] ?? '';
        if (strlen($newPw) < 6) {
            flash('error','New password must be at least 6 characters.');
        } else {
            $hash = password_hash($newPw, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :i')
                ->execute([':h'=>$hash, ':i'=>$id]);
            flash('success','Password reset.');
        }
        redirect('users.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$user['id']) {
            flash('error','You cannot delete your own account.');
        } else {
            $pdo->prepare('DELETE FROM users WHERE id = :i')->execute([':i'=>$id]);
            flash('success','User deleted.');
        }
        redirect('users.php');
    }
}

$role = $_GET['role'] ?? '';
$q = trim($_GET['q'] ?? '');
$sql = 'SELECT * FROM users WHERE 1=1';
$params = [];
if (in_array($role, ['admin','secretary','kagawad','captain','tanod','resident'], true)) {
    $sql .= ' AND role = :r'; $params[':r'] = $role;
}
if ($q !== '') {
    $sql .= ' AND (username LIKE :q OR full_name LIKE :q OR email LIKE :q)';
    $params[':q'] = "%$q%";
}
$sql .= ' ORDER BY role, full_name';
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$users = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <details class="bg-white border border-slate-200 rounded-2xl shadow-sm">
    <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900 flex items-center gap-2">
      <i class="lucide lucide-user-plus text-brand-600"></i> Create a staff / officer account
    </summary>
    <form method="post" class="p-5 border-t border-slate-200 grid sm:grid-cols-2 gap-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Full name *</label>
        <input name="full_name" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Role *</label>
        <select name="role" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
          <?php foreach (['secretary'=>'Barangay Secretary','kagawad'=>'Barangay Kagawad','captain'=>'Barangay Captain','tanod'=>'Barangay Tanod','resident'=>'Resident'] as $v=>$lbl): ?>
            <option value="<?= $v ?>"><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Username *</label>
        <input name="username" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Password *</label>
        <input name="password" type="text" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
        <input name="email" type="email" class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Phone</label>
        <input name="phone" class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div class="sm:col-span-2 flex justify-end">
        <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700">
          <i class="lucide lucide-user-plus"></i> Create account
        </button>
      </div>
    </form>
  </details>

  <form class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[220px]">
      <label class="block text-sm font-medium text-slate-700 mb-1">Search</label>
      <input name="q" value="<?= e($q) ?>" placeholder="Username, name, email…" class="w-full px-3 py-2 rounded-lg border border-slate-300">
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700 mb-1">Role</label>
      <select name="role" class="px-3 py-2 rounded-lg border border-slate-300">
        <option value="">All</option>
        <?php foreach (['admin','secretary','kagawad','captain','tanod','resident'] as $rr): ?>
          <option value="<?= $rr ?>" <?= $role===$rr?'selected':'' ?>><?= role_label($rr) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="rounded-lg bg-slate-800 text-white px-4 py-2 hover:bg-slate-900"><i class="lucide lucide-search"></i> Filter</button>
  </form>

  <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
      <thead>
        <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
          <th class="px-4 py-3">User</th>
          <th class="px-4 py-3">Username</th>
          <th class="px-4 py-3">Role</th>
          <th class="px-4 py-3">Contact</th>
          <th class="px-4 py-3">Status</th>
          <th class="px-4 py-3">Joined</th>
          <th class="px-4 py-3 text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$users): ?>
          <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">No users found.</td></tr>
        <?php else: foreach ($users as $u): ?>
          <tr class="border-t border-slate-100">
            <td class="px-4 py-3">
              <div class="flex items-center gap-3">
                <div class="h-9 w-9 rounded-full bg-brand-100 text-brand-700 font-bold inline-flex items-center justify-center"><?= e(strtoupper(substr($u['full_name'],0,1))) ?></div>
                <div>
                  <div class="font-medium text-slate-900"><?= e($u['full_name']) ?></div>
                  <div class="text-xs text-slate-500"><?= e($u['address'] ?? '') ?></div>
                </div>
              </div>
            </td>
            <td class="px-4 py-3 font-mono text-slate-700"><?= e($u['username']) ?></td>
            <td class="px-4 py-3"><span class="text-xs px-2 py-1 rounded-full bg-brand-50 text-brand-700 font-semibold"><?= e(role_label($u['role'])) ?></span></td>
            <td class="px-4 py-3 text-slate-700">
              <?php if ($u['email']): ?><div class="text-xs"><i class="lucide lucide-mail"></i> <?= e($u['email']) ?></div><?php endif; ?>
              <?php if ($u['phone']): ?><div class="text-xs"><i class="lucide lucide-phone"></i> <?= e($u['phone']) ?></div><?php endif; ?>
            </td>
            <td class="px-4 py-3"><?= status_badge($u['status']) ?></td>
            <td class="px-4 py-3 text-xs text-slate-500"><?= format_date($u['created_at']) ?></td>
            <td class="px-4 py-3 text-right">
              <?php if ((int)$u['id'] !== (int)$user['id']): ?>
                <form method="post" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_status">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="text-xs text-amber-600 hover:underline mr-2" data-confirm="Toggle account status?">
                    <?= $u['status'] === 'active' ? 'Suspend' : 'Activate' ?>
                  </button>
                </form>
                <details class="inline-block align-top relative">
                  <summary class="cursor-pointer text-xs text-brand-600 hover:underline">Reset password</summary>
                  <form method="post" class="absolute right-0 mt-1 bg-white border border-slate-200 rounded-lg p-3 shadow-md z-10 w-56 text-left">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <input name="new_password" type="text" required placeholder="new password" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                    <button class="mt-2 w-full rounded bg-brand-600 text-white text-sm py-1.5 font-medium hover:bg-brand-700">Update</button>
                  </form>
                </details>
                <form method="post" class="inline" data-confirm="Permanently delete this user?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="text-xs text-red-600 hover:underline ml-2"><i class="lucide lucide-trash-2"></i></button>
                </form>
              <?php else: ?>
                <span class="text-xs text-slate-400">(you)</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
