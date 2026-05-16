<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'My Profile';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update') {
        $full = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $addr = trim($_POST['address'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        $birth = $_POST['birthdate'] ?? '';
        $gender = $_POST['gender'] ?? '';

        if ($full === '') {
            flash('error','Full name is required.');
            redirect('profile.php');
        }
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error','Email is not valid.');
            redirect('profile.php');
        }

        try { $img = handle_upload('profile_image', 'profiles', ALLOWED_IMG); }
        catch (RuntimeException $e) { flash('error',$e->getMessage()); redirect('profile.php'); }

        $sql = 'UPDATE users SET full_name = :n, email = :e, phone = :p, address = :a, bio = :bio, birthdate = :b, gender = :g';
        $params = [
            ':n'=>$full, ':e'=>$email ?: null, ':p'=>$phone ?: null,
            ':a'=>$addr ?: null, ':bio'=>$bio ?: null, ':b'=>$birth ?: null,
            ':g'=>in_array($gender,['male','female','other'],true) ? $gender : null,
            ':id'=>$user['id']
        ];
        if ($img) {
            $sql .= ', profile_image = :img';
            $params[':img'] = $img;
        }
        $sql .= ' WHERE id = :id';
        $pdo->prepare($sql)->execute($params);
        flash('success','Profile updated.');
        redirect('profile.php');
    }

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['new_password_confirm'] ?? '';

        if (!password_verify($current, $user['password_hash'])) {
            flash('error','Current password is incorrect.');
        } elseif (strlen($new) < 6) {
            flash('error','New password must be at least 6 characters.');
        } elseif ($new !== $confirm) {
            flash('error','New passwords do not match.');
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
                ->execute([':h'=>$hash, ':id'=>$user['id']]);
            flash('success','Password changed.');
        }
        redirect('profile.php');
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="grid lg:grid-cols-3 gap-6">
  <!-- Profile card -->
  <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
    <div class="flex flex-col items-center text-center">
      <?php if (!empty($user['profile_image'])): ?>
        <img src="<?= e(upload_url($user['profile_image'])) ?>" alt="" class="h-24 w-24 rounded-full object-cover border-4 border-brand-100">
      <?php else: ?>
        <div class="h-24 w-24 rounded-full bg-brand-100 text-brand-700 inline-flex items-center justify-center text-3xl font-extrabold">
          <?= e(strtoupper(substr($user['full_name'],0,1))) ?>
        </div>
      <?php endif; ?>
      <h2 class="mt-4 font-bold text-slate-900 text-lg"><?= e($user['full_name']) ?></h2>
      <div class="text-sm text-slate-500"><?= e(role_label($user['role'])) ?></div>
      <div class="text-xs text-slate-400 mt-1">Member since <?= format_date($user['created_at']) ?></div>
    </div>
    <dl class="mt-6 space-y-3 text-sm">
      <div class="flex justify-between gap-2"><dt class="text-slate-500">Username</dt><dd class="font-medium text-slate-800"><?= e($user['username']) ?></dd></div>
      <?php if ($user['email']): ?><div class="flex justify-between gap-2"><dt class="text-slate-500">Email</dt><dd class="text-slate-800"><?= e($user['email']) ?></dd></div><?php endif; ?>
      <?php if ($user['phone']): ?><div class="flex justify-between gap-2"><dt class="text-slate-500">Phone</dt><dd class="text-slate-800"><?= e($user['phone']) ?></dd></div><?php endif; ?>
      <?php if ($user['address']): ?><div class="flex justify-between gap-2"><dt class="text-slate-500">Address</dt><dd class="text-slate-800 text-right"><?= e($user['address']) ?></dd></div><?php endif; ?>
      <?php if ($user['birthdate']): ?><div class="flex justify-between gap-2"><dt class="text-slate-500">Birthdate</dt><dd class="text-slate-800"><?= format_date($user['birthdate']) ?></dd></div><?php endif; ?>
    </dl>
  </div>

  <!-- Edit profile -->
  <div class="lg:col-span-2 space-y-6">
    <form method="post" enctype="multipart/form-data" class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6 space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <h3 class="font-bold text-slate-900">Edit profile</h3>
      <div class="grid sm:grid-cols-2 gap-4">
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Full name *</label>
          <input name="full_name" value="<?= e($user['full_name']) ?>" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
          <input name="email" type="email" value="<?= e($user['email']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Phone</label>
          <input name="phone" value="<?= e($user['phone']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Address</label>
          <input name="address" value="<?= e($user['address']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Short bio</label>
          <textarea name="bio" rows="3" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="Tell the community about yourself, your skills, what you do…"><?= e($user['bio'] ?? '') ?></textarea>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Birthdate</label>
          <input name="birthdate" type="date" value="<?= e($user['birthdate']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Gender</label>
          <select name="gender" class="w-full px-3 py-2 rounded-lg border border-slate-300">
            <option value="">— select —</option>
            <?php foreach (['male'=>'Male','female'=>'Female','other'=>'Other'] as $v=>$lbl): ?>
              <option value="<?= $v ?>" <?= $user['gender']===$v?'selected':'' ?>><?= $lbl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">Profile photo</label>
          <input type="file" name="profile_image" accept="image/*" class="w-full text-sm">
        </div>
      </div>
      <div class="flex justify-end">
        <button class="inline-flex items-center gap-2 rounded-lg bg-brand-600 text-white px-5 py-2 font-medium hover:bg-brand-700"><i class="lucide lucide-save"></i> Save changes</button>
      </div>
    </form>

    <form method="post" class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6 space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <h3 class="font-bold text-slate-900">Change password</h3>
      <div class="grid sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Current password</label>
          <input name="current_password" type="password" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">New password</label>
          <input name="new_password" type="password" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Confirm new password</label>
          <input name="new_password_confirm" type="password" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
      </div>
      <div class="flex justify-end">
        <button class="inline-flex items-center gap-2 rounded-lg bg-slate-800 text-white px-5 py-2 font-medium hover:bg-slate-900"><i class="lucide lucide-lock"></i> Update password</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
