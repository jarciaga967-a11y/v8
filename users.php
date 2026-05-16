<?php
require_once __DIR__ . '/includes/auth.php';
// admins manage all; secretary/kagawad/captain see the resident-approval queue
$user = require_role(['admin','secretary','kagawad','captain']);
$pdo = db();
$pageTitle = 'Users & Approvals';

$tab = $_GET['tab'] ?? 'all';
$canManageAll = $user['role'] === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' && $canManageAll) {
        $username = trim($_POST['username'] ?? '');
        $first = trim($_POST['first_name'] ?? '');
        $last = trim($_POST['last_name'] ?? '');
        $middle = trim($_POST['middle_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $role  = $_POST['role'] ?? '';
        $password = $_POST['password'] ?? '';

        $allowedRoles = ['secretary','kagawad','captain','tanod','resident'];
        $errors = [];
        if (!in_array($role, $allowedRoles, true)) $errors[] = 'Invalid role.';
        if ($username !== '' && !preg_match('/^[a-zA-Z0-9_.]{3,30}$/', $username)) $errors[] = 'Username must be 3–30 chars (letters, digits, _ or .).';
        if ($first === '' || $last === '') $errors[] = 'First and last name are required.';
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email is not valid.';
        if ($problems = password_problems($password)) {
            $errors = array_merge($errors, $problems);
        }
        $phoneNorm = $phone === '' ? null : valid_ph_phone($phone);
        if ($phone !== '' && !$phoneNorm) $errors[] = 'Phone is not a valid Philippine number.';

        if (!$errors && $username !== '') {
            $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = :u');
            $check->execute([':u'=>$username]);
            if ((int)$check->fetchColumn() > 0) $errors[] = 'That username is already taken.';
        }
        if (!$errors && $email !== '') {
            $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :e');
            $check->execute([':e'=>$email]);
            if ((int)$check->fetchColumn() > 0) $errors[] = 'That email is already in use.';
        }

        if ($errors) {
            flash('error', implode(' ', $errors));
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $fullName = build_full_name($first, $middle, $last, '');
            $stmt = $pdo->prepare(
                'INSERT INTO users (username, password_hash, first_name, middle_name, last_name, full_name, email, phone, role, status, account_status)
                 VALUES (:u, :h, :fn, :mn, :ln, :nm, :e, :p, :r, "active", "approved")'
            );
            $stmt->execute([
                ':u'=>$username ?: null, ':h'=>$hash,
                ':fn'=>$first, ':mn'=>$middle ?: null, ':ln'=>$last, ':nm'=>$fullName,
                ':e'=>$email ?: null, ':p'=>$phoneNorm, ':r'=>$role
            ]);
            $newId = (int)$pdo->lastInsertId();
            notify($newId, 'Your account was created. Welcome to PanipOne!', 'profile.php');
            audit_log((int)$user['id'], 'user_create', 'user', $newId, ['role'=>$role]);
            flash('success','Account created successfully.');
        }
        redirect('users.php');
    }

    if ($action === 'approve_resident') {
        $id = (int)($_POST['id'] ?? 0);
        $cur = $pdo->prepare('SELECT * FROM users WHERE id = :i');
        $cur->execute([':i'=>$id]); $row = $cur->fetch();
        if (!$row || $row['role'] !== 'resident') { flash('error','Resident not found.'); redirect('users.php?tab=pending'); }

        $next = next_approval_state($row['account_status'], $user['role']);
        if (!$next) { flash('error','You cannot approve this account at this stage.'); redirect('users.php?tab=pending'); }

        $col = $user['role'] === 'admin'      ? 'approved_by_captain'
             : ($user['role'] === 'secretary' ? 'approved_by_secretary'
             : ($user['role'] === 'kagawad'   ? 'approved_by_kagawad' : 'approved_by_captain'));
        $atCol = $user['role'] === 'admin'      ? 'captain_approved_at'
              : ($user['role'] === 'secretary' ? 'secretary_approved_at'
              : ($user['role'] === 'kagawad'   ? 'kagawad_approved_at' : 'captain_approved_at'));
        $pdo->prepare("UPDATE users SET account_status=:s, {$col}=:u, {$atCol}=NOW() WHERE id=:i")
            ->execute([':s'=>$next, ':u'=>$user['id'], ':i'=>$id]);

        if ($next === 'approved') {
            notify_all_channels($id, 'Your account has been fully approved! You can now sign in.', 'login.php');
        } else {
            notify($id, 'Your account moved to: ' . approval_progress_label($next), 'login.php');
            // notify the next approver group
            $nextRole = $next === 'secretary_approved' ? 'kagawad' : ($next === 'kagawad_approved' ? 'captain' : null);
            if ($nextRole) {
                foreach ($pdo->query("SELECT id FROM users WHERE role='{$nextRole}' AND status='active'") as $nr) {
                    notify((int)$nr['id'], 'Resident pending your approval: ' . $row['full_name'], 'users.php?tab=pending');
                }
            }
        }
        audit_log((int)$user['id'], 'resident_approve', 'user', $id, ['next'=>$next]);
        flash('success','Approval recorded.');
        redirect('users.php?tab=pending');
    }

    if ($action === 'reject_resident') {
        $id = (int)($_POST['id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        $pdo->prepare('UPDATE users SET account_status="rejected", rejection_reason=:r WHERE id=:i AND role="resident"')
            ->execute([':r'=>$reason ?: null, ':i'=>$id]);
        notify_all_channels($id, 'Your account application was rejected. Reason: ' . ($reason ?: 'not specified'), 'login.php');
        audit_log((int)$user['id'], 'resident_reject', 'user', $id);
        flash('success','Resident rejected.');
        redirect('users.php?tab=pending');
    }

    if ($canManageAll) {
        if ($action === 'toggle_status') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id === (int)$user['id']) {
                flash('error','You cannot suspend your own account.');
            } else {
                $pdo->prepare('UPDATE users SET status = IF(status="active","suspended","active") WHERE id = :i')
                    ->execute([':i'=>$id]);
                audit_log((int)$user['id'], 'user_toggle_status', 'user', $id);
                flash('success','User status updated.');
            }
            redirect('users.php');
        }
        if ($action === 'reset_password') {
            $id = (int)($_POST['id'] ?? 0);
            $newPw = $_POST['new_password'] ?? '';
            if ($problems = password_problems($newPw)) {
                flash('error', 'Password requirements not met: ' . implode(' ', $problems));
            } else {
                $hash = password_hash($newPw, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :i')->execute([':h'=>$hash, ':i'=>$id]);
                audit_log((int)$user['id'], 'user_reset_password', 'user', $id);
                flash('success','Password reset.');
            }
            redirect('users.php');
        }
        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id === (int)$user['id']) { flash('error','You cannot delete your own account.'); }
            else {
                $pdo->prepare('DELETE FROM users WHERE id = :i')->execute([':i'=>$id]);
                audit_log((int)$user['id'], 'user_delete', 'user', $id);
                flash('success','User deleted.');
            }
            redirect('users.php');
        }
    }
}

if ($tab === 'pending') {
    $sql = "SELECT * FROM users WHERE role='resident' AND account_status IN ('pending','secretary_approved','kagawad_approved') AND status='active' ORDER BY created_at DESC";
    $users = $pdo->query($sql)->fetchAll();
} elseif ($tab === 'audit' && $canManageAll) {
    $audit = $pdo->query("SELECT a.*, u.full_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 500")->fetchAll();
} else {
    $roleFilter = $_GET['role'] ?? '';
    $q = trim($_GET['q'] ?? '');
    $sql = 'SELECT * FROM users WHERE deleted_at IS NULL';
    $params = [];
    if (in_array($roleFilter, ['admin','secretary','kagawad','captain','tanod','resident'], true)) {
        $sql .= ' AND role = :r'; $params[':r'] = $roleFilter;
    }
    if ($q !== '') {
        $sql .= ' AND (username LIKE :q OR full_name LIKE :q OR email LIKE :q)';
        $params[':q'] = "%$q%";
    }
    $sql .= ' ORDER BY role, full_name';
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
    $users = $stmt->fetchAll();
}

include __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-2 flex gap-1 flex-wrap">
    <a href="?tab=all"     class="px-4 py-2 rounded-xl text-sm font-semibold <?= $tab==='all'?'bg-brand-600 text-white':'text-slate-700 hover:bg-slate-100' ?>"><i class="lucide lucide-users"></i> All users</a>
    <a href="?tab=pending" class="px-4 py-2 rounded-xl text-sm font-semibold <?= $tab==='pending'?'bg-brand-600 text-white':'text-slate-700 hover:bg-slate-100' ?>"><i class="lucide lucide-user-check"></i> Pending approvals</a>
    <?php if ($canManageAll): ?>
      <a href="?tab=audit" class="px-4 py-2 rounded-xl text-sm font-semibold <?= $tab==='audit'?'bg-brand-600 text-white':'text-slate-700 hover:bg-slate-100' ?>"><i class="lucide lucide-shield-check"></i> Audit logs</a>
    <?php endif; ?>
  </div>

  <?php if ($tab === 'audit' && $canManageAll): ?>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <th class="px-4 py-3">When</th><th class="px-4 py-3">User</th><th class="px-4 py-3">Action</th>
            <th class="px-4 py-3">Entity</th><th class="px-4 py-3">Details</th><th class="px-4 py-3">IP</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($audit as $a): ?>
          <tr class="border-t border-slate-100">
            <td class="px-4 py-2 text-xs text-slate-500"><?= format_dt($a['created_at']) ?></td>
            <td class="px-4 py-2 text-sm text-slate-800"><?= e($a['full_name'] ?? 'System') ?></td>
            <td class="px-4 py-2 text-sm font-mono text-brand-700"><?= e($a['action']) ?></td>
            <td class="px-4 py-2 text-xs text-slate-600"><?= e($a['entity_type'] ?? '') ?><?= $a['entity_id'] ? ' #' . (int)$a['entity_id'] : '' ?></td>
            <td class="px-4 py-2 text-xs text-slate-600 max-w-md truncate" title="<?= e($a['details'] ?? '') ?>"><?= e($a['details'] ?? '') ?></td>
            <td class="px-4 py-2 text-xs font-mono text-slate-500"><?= e($a['ip_address'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$audit): ?>
          <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No audit entries yet.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  <?php elseif ($tab === 'pending'): ?>
    <div class="bg-white border border-slate-200 rounded-2xl shadow-sm overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
            <th class="px-4 py-3">Resident</th>
            <th class="px-4 py-3">Contact</th>
            <th class="px-4 py-3">Address</th>
            <th class="px-4 py-3">Stage</th>
            <th class="px-4 py-3">Registered</th>
            <th class="px-4 py-3 text-right">Action</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$users): ?>
          <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No residents pending approval.</td></tr>
        <?php endif; ?>
        <?php foreach ($users as $u): ?>
          <tr class="border-t border-slate-100">
            <td class="px-4 py-3">
              <div class="font-medium text-slate-900"><?= e($u['full_name']) ?></div>
              <div class="text-xs text-slate-500"><?= e($u['email']) ?></div>
            </td>
            <td class="px-4 py-3 text-xs text-slate-600">
              <?php if ($u['phone']): ?><div><i class="lucide lucide-phone"></i> <?= e($u['phone']) ?></div><?php endif; ?>
            </td>
            <td class="px-4 py-3 text-xs text-slate-600">
              <?= e(implode(', ', array_filter([$u['purok'], $u['barangay'], $u['city'], $u['province']]))) ?>
            </td>
            <td class="px-4 py-3"><?= status_badge($u['account_status']) ?><div class="text-xs text-slate-500 mt-1"><?= e(approval_progress_label($u['account_status'])) ?></div></td>
            <td class="px-4 py-3 text-xs text-slate-500"><?= format_dt($u['created_at']) ?></td>
            <td class="px-4 py-3 text-right">
              <?php if (next_approval_state($u['account_status'], $user['role'])): ?>
                <form method="post" class="inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="approve_resident">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <button class="text-xs bg-green-600 text-white px-3 py-1.5 rounded hover:bg-green-700 inline-flex items-center gap-1"><i class="lucide lucide-check"></i> Approve as <?= e(ucfirst($user['role'])) ?></button>
                </form>
              <?php else: ?>
                <span class="text-xs text-slate-400">Awaiting another role</span>
              <?php endif; ?>
              <details class="inline-block ml-1">
                <summary class="text-xs cursor-pointer text-red-600">Reject</summary>
                <form method="post" class="mt-1 flex gap-1">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="reject_resident">
                  <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                  <input name="reason" placeholder="Reason" class="px-2 py-1 text-xs rounded border border-slate-300">
                  <button class="text-xs text-white bg-red-600 px-2 py-1 rounded">Confirm</button>
                </form>
              </details>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  <?php else: ?>
    <?php if ($canManageAll): ?>
      <details class="bg-white border border-slate-200 rounded-2xl shadow-sm">
        <summary class="cursor-pointer px-5 py-4 font-semibold text-slate-900 flex items-center gap-2">
          <i class="lucide lucide-user-plus text-brand-600"></i> Create a staff / officer account
        </summary>
        <form method="post" class="p-5 border-t border-slate-200 grid sm:grid-cols-2 gap-4">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create">
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">First name <span class="text-red-600">*</span></label>
            <input name="first_name" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Last name <span class="text-red-600">*</span></label>
            <input name="last_name" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Middle name</label>
            <input name="middle_name" class="w-full px-3 py-2 rounded-lg border border-slate-300">
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Role <span class="text-red-600">*</span></label>
            <select name="role" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
              <?php foreach (['secretary'=>'Barangay Secretary','kagawad'=>'Barangay Kagawad','captain'=>'Barangay Captain','tanod'=>'Barangay Tanod','resident'=>'Resident'] as $v=>$lbl): ?>
                <option value="<?= $v ?>"><?= $lbl ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Username</label>
            <input name="username" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="optional, for officers">
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Password <span class="text-red-600">*</span></label>
            <input name="password" type="text" required class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="8+ chars, upper, lower, number, special">
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
            <input name="email" type="email" class="w-full px-3 py-2 rounded-lg border border-slate-300">
          </div>
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Phone</label>
            <input name="phone" pattern="^(09\d{9}|\+639\d{9})$" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="09XXXXXXXXX">
          </div>
          <div class="sm:col-span-2 flex justify-end">
            <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700">
              <i class="lucide lucide-user-plus"></i> Create account
            </button>
          </div>
        </form>
      </details>
    <?php endif; ?>

    <form class="bg-white border border-slate-200 rounded-2xl shadow-sm p-4 flex flex-wrap gap-3 items-end">
      <div class="flex-1 min-w-[220px]">
        <label class="block text-sm font-medium text-slate-700 mb-1">Search</label>
        <input name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Name, username, email…" class="w-full px-3 py-2 rounded-lg border border-slate-300">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Role</label>
        <select name="role" class="px-3 py-2 rounded-lg border border-slate-300">
          <option value="">All</option>
          <?php foreach (['admin','secretary','kagawad','captain','tanod','resident'] as $rr): ?>
            <option value="<?= $rr ?>" <?= ($_GET['role'] ?? '')===$rr?'selected':'' ?>><?= role_label($rr) ?></option>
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
            <th class="px-4 py-3">Role</th>
            <th class="px-4 py-3">Contact</th>
            <th class="px-4 py-3">Account</th>
            <th class="px-4 py-3">Joined</th>
            <?php if ($canManageAll): ?><th class="px-4 py-3 text-right">Actions</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (!$users): ?>
            <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No users found.</td></tr>
          <?php else: foreach ($users as $u): ?>
            <tr class="border-t border-slate-100">
              <td class="px-4 py-3">
                <div class="flex items-center gap-3">
                  <div class="h-9 w-9 rounded-full bg-brand-100 text-brand-700 font-bold inline-flex items-center justify-center"><?= e(strtoupper(substr($u['full_name'],0,1))) ?></div>
                  <div>
                    <div class="font-medium text-slate-900"><?= e($u['full_name']) ?></div>
                    <div class="text-xs text-slate-500"><?= e($u['username'] ?? '') ?></div>
                  </div>
                </div>
              </td>
              <td class="px-4 py-3"><span class="text-xs px-2 py-1 rounded-full bg-brand-50 text-brand-700 font-semibold"><?= e(role_label($u['role'])) ?></span></td>
              <td class="px-4 py-3 text-slate-700">
                <?php if ($u['email']): ?><div class="text-xs"><i class="lucide lucide-mail"></i> <?= e($u['email']) ?></div><?php endif; ?>
                <?php if ($u['phone']): ?><div class="text-xs"><i class="lucide lucide-phone"></i> <?= e($u['phone']) ?></div><?php endif; ?>
              </td>
              <td class="px-4 py-3">
                <?= status_badge($u['status']) ?>
                <?php if ($u['role'] === 'resident' && ($u['account_status'] ?? 'approved') !== 'approved'): ?>
                  <div class="text-xs text-slate-500 mt-1"><?= e(approval_progress_label($u['account_status'])) ?></div>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 text-xs text-slate-500"><?= format_date($u['created_at']) ?></td>
              <?php if ($canManageAll): ?>
              <td class="px-4 py-3 text-right">
                <?php if ((int)$u['id'] !== (int)$user['id']): ?>
                  <form method="post" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button class="text-xs text-amber-600 hover:underline mr-2" data-confirm="Toggle account status?"><?= $u['status'] === 'active' ? 'Suspend' : 'Activate' ?></button>
                  </form>
                  <details class="inline-block align-top relative">
                    <summary class="cursor-pointer text-xs text-brand-600 hover:underline">Reset password</summary>
                    <form method="post" class="absolute right-0 mt-1 bg-white border border-slate-200 rounded-lg p-3 shadow-md z-10 w-60 text-left">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="reset_password">
                      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                      <input name="new_password" type="text" required placeholder="new password" class="w-full px-2 py-1.5 rounded border border-slate-300 text-sm">
                      <small class="text-[10px] text-slate-500">Must meet strong password rules.</small>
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
              <?php endif; ?>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
