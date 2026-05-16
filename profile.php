<?php
require_once __DIR__ . '/includes/auth.php';
$user = require_login();
$pdo = db();
$pageTitle = 'My Profile';
$addressData = address_data();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update') {
        $first  = trim($_POST['first_name']  ?? '');
        $middle = trim($_POST['middle_name'] ?? '');
        $last   = trim($_POST['last_name']   ?? '');
        $suffix = trim($_POST['suffix']      ?? '');
        $email  = trim($_POST['email'] ?? '');
        $phoneRaw = trim($_POST['phone'] ?? '');
        $province = trim($_POST['province'] ?? '');
        $city     = trim($_POST['city']     ?? '');
        $barangay = trim($_POST['barangay'] ?? '');
        $purok    = trim($_POST['purok']    ?? '');
        $addr   = trim($_POST['address'] ?? '');
        $bio    = trim($_POST['bio'] ?? '');
        $birth  = $_POST['birthdate'] ?? '';
        $gender = $_POST['gender'] ?? '';

        $errors = [];
        if ($first === '') $errors[] = 'First name is required.';
        if ($last  === '') $errors[] = 'Last name is required.';
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email is not valid.';
        $phone = $phoneRaw === '' ? null : valid_ph_phone($phoneRaw);
        if ($phoneRaw !== '' && !$phone) $errors[] = 'Phone must be a valid Philippine number.';

        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect('profile.php');
        }

        try { $img = handle_upload('profile_image', 'profiles', ALLOWED_IMG); }
        catch (RuntimeException $e) { flash('error',$e->getMessage()); redirect('profile.php'); }

        $fullName = build_full_name($first, $middle, $last, $suffix);

        $sql = 'UPDATE users SET
                  first_name = :fn, middle_name = :mn, last_name = :ln, suffix = :sf,
                  full_name = :nm, email = :e, phone = :p, address = :a,
                  province = :pr, city = :ci, barangay = :br, purok = :pu,
                  bio = :bio, birthdate = :b, gender = :g';
        $params = [
            ':fn'=>$first, ':mn'=>$middle ?: null, ':ln'=>$last, ':sf'=>$suffix ?: null,
            ':nm'=>$fullName,
            ':e'=>$email ?: null, ':p'=>$phone,
            ':a'=>$addr ?: null,
            ':pr'=>$province ?: null, ':ci'=>$city ?: null,
            ':br'=>$barangay ?: null, ':pu'=>$purok ?: null,
            ':bio'=>$bio ?: null, ':b'=>$birth ?: null,
            ':g'=>in_array($gender,['male','female','other'],true) ? $gender : null,
            ':id'=>$user['id']
        ];
        if ($img) { $sql .= ', profile_image = :img'; $params[':img'] = $img; }
        $sql .= ' WHERE id = :id';
        $pdo->prepare($sql)->execute($params);

        audit_log((int)$user['id'], 'profile_update', 'user', (int)$user['id']);
        flash('success','Profile updated.');
        redirect('profile.php');
    }

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $confirm = $_POST['new_password_confirm'] ?? '';

        if (!password_verify($current, $user['password_hash'])) {
            flash('error','Current password is incorrect.');
        } elseif ($new !== $confirm) {
            flash('error','New passwords do not match.');
        } elseif ($problems = password_problems($new)) {
            flash('error','Password requirements not met: ' . implode(' ', $problems));
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
                ->execute([':h'=>$hash, ':id'=>$user['id']]);
            audit_log((int)$user['id'], 'password_change', 'user', (int)$user['id']);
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
      <?php if ($user['email']): ?><div class="flex justify-between gap-2"><dt class="text-slate-500">Email</dt><dd class="text-slate-800"><?= e($user['email']) ?></dd></div><?php endif; ?>
      <?php if ($user['phone']): ?><div class="flex justify-between gap-2"><dt class="text-slate-500">Phone</dt><dd class="text-slate-800"><?= e($user['phone']) ?></dd></div><?php endif; ?>
      <?php if ($user['address']): ?><div class="flex justify-between gap-2"><dt class="text-slate-500">Address</dt><dd class="text-slate-800 text-right"><?= e($user['address']) ?></dd></div><?php endif; ?>
      <?php $loc = array_filter([$user['purok'] ?? '', $user['barangay'] ?? '', $user['city'] ?? '', $user['province'] ?? '']); ?>
      <?php if ($loc): ?><div class="flex justify-between gap-2"><dt class="text-slate-500">Location</dt><dd class="text-slate-800 text-right text-xs"><?= e(implode(', ', $loc)) ?></dd></div><?php endif; ?>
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
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">First name <span class="text-red-600">*</span></label>
          <input name="first_name" value="<?= e($user['first_name'] ?? '') ?>" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Middle name</label>
          <input name="middle_name" value="<?= e($user['middle_name'] ?? '') ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Last name <span class="text-red-600">*</span></label>
          <input name="last_name" value="<?= e($user['last_name'] ?? '') ?>" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Suffix</label>
          <select name="suffix" class="w-full px-3 py-2 rounded-lg border border-slate-300">
            <option value="">— none —</option>
            <?php foreach (['Jr.','Sr.','II','III','IV','V'] as $sf): ?>
              <option value="<?= e($sf) ?>" <?= ($user['suffix'] ?? '')===$sf?'selected':'' ?>><?= e($sf) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
          <input name="email" type="email" value="<?= e($user['email']) ?>" class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Phone</label>
          <input name="phone" value="<?= e($user['phone']) ?>" pattern="^(09\d{9}|\+639\d{9})$" class="w-full px-3 py-2 rounded-lg border border-slate-300" placeholder="09XXXXXXXXX">
        </div>

        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Province</label>
          <select id="pProv" name="province" class="w-full px-3 py-2 rounded-lg border border-slate-300">
            <option value="">— select —</option>
            <?php foreach (array_keys($addressData) as $prov): ?>
              <option value="<?= e($prov) ?>" <?= ($user['province'] ?? '')===$prov?'selected':'' ?>><?= e($prov) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">City / Municipality</label>
          <select id="pCity" name="city" class="w-full px-3 py-2 rounded-lg border border-slate-300"></select>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Barangay</label>
          <select id="pBrgy" name="barangay" class="w-full px-3 py-2 rounded-lg border border-slate-300"></select>
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Purok</label>
          <select id="pPurok" name="purok" class="w-full px-3 py-2 rounded-lg border border-slate-300"></select>
        </div>

        <div class="sm:col-span-2">
          <label class="block text-sm font-medium text-slate-700 mb-1">House No. / Street / Sitio</label>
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
      <p class="text-xs text-slate-500">Must include uppercase, lowercase, number, special character; 8+ chars.</p>
      <div class="grid sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Current password <span class="text-red-600">*</span></label>
          <input name="current_password" type="password" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">New password <span class="text-red-600">*</span></label>
          <input name="new_password" type="password" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">Confirm new password <span class="text-red-600">*</span></label>
          <input name="new_password_confirm" type="password" required class="w-full px-3 py-2 rounded-lg border border-slate-300">
        </div>
      </div>
      <div class="flex justify-end">
        <button class="inline-flex items-center gap-2 rounded-lg bg-slate-800 text-white px-5 py-2 font-medium hover:bg-slate-900"><i class="lucide lucide-lock"></i> Update password</button>
      </div>
    </form>
  </div>
</div>

<script>
const ADDRESS_DATA = <?= json_encode($addressData) ?>;
const preset = {
  province: <?= json_encode($user['province'] ?? '') ?>,
  city:     <?= json_encode($user['city']     ?? '') ?>,
  barangay: <?= json_encode($user['barangay'] ?? '') ?>,
  purok:    <?= json_encode($user['purok']    ?? '') ?>,
};
function fill(sel, opts, placeholder, selected) {
  sel.innerHTML = '<option value="">' + placeholder + '</option>';
  opts.forEach(o => {
    const opt = document.createElement('option');
    opt.value = o; opt.textContent = o;
    if (o === selected) opt.selected = true;
    sel.appendChild(opt);
  });
}
const prov = document.getElementById('pProv'),
      city = document.getElementById('pCity'),
      brgy = document.getElementById('pBrgy'),
      purok= document.getElementById('pPurok');
function onProv(){ const p = prov.value; const c = p && ADDRESS_DATA[p] ? Object.keys(ADDRESS_DATA[p]) : []; fill(city, c, '— select city —', preset.city); preset.city=''; onCity(); }
function onCity(){ const p=prov.value,c=city.value; const b=(p&&c&&ADDRESS_DATA[p]&&ADDRESS_DATA[p][c])?Object.keys(ADDRESS_DATA[p][c]):[]; fill(brgy,b,'— select barangay —', preset.barangay); preset.barangay=''; onBrgy(); }
function onBrgy(){ const p=prov.value,c=city.value,b=brgy.value; const pk=(p&&c&&b&&ADDRESS_DATA[p]&&ADDRESS_DATA[p][c]&&ADDRESS_DATA[p][c][b])?ADDRESS_DATA[p][c][b]:[]; fill(purok,pk,'— select purok —', preset.purok); preset.purok=''; }
prov.addEventListener('change', onProv);
city.addEventListener('change', onCity);
brgy.addEventListener('change', onBrgy);
onProv();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
