<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$form = [
    'first_name'  => '',
    'middle_name' => '',
    'last_name'   => '',
    'suffix'      => '',
    'email'       => '',
    'phone'       => '',
    'province'    => '',
    'city'        => '',
    'barangay'    => '',
    'purok'       => '',
    'address'     => '',
    'birthdate'   => '',
    'gender'      => '',
];
$errors = [];
$addressData = address_data();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($form as $k => $_) {
        $form[$k] = trim($_POST[$k] ?? '');
    }
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    if ($form['first_name'] === '')                           $errors[] = 'First name is required.';
    if ($form['last_name']  === '')                           $errors[] = 'Last name is required.';
    if ($form['email'] === '')                                $errors[] = 'Email is required.';
    elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL))$errors[] = 'Email is not valid.';
    if ($form['phone'] === '')                                $errors[] = 'Phone number is required.';
    $phoneOk = $form['phone'] === '' ? null : valid_ph_phone($form['phone']);
    if ($form['phone'] !== '' && !$phoneOk)                   $errors[] = 'Phone must be a valid Philippine number (09XXXXXXXXX or +639XXXXXXXXX).';
    if ($form['province'] === '')                             $errors[] = 'Province is required.';
    if ($form['city']     === '')                             $errors[] = 'City / municipality is required.';
    if ($form['barangay'] === '')                             $errors[] = 'Barangay is required.';
    if ($form['purok']    === '')                             $errors[] = 'Purok is required.';
    if ($form['address']  === '')                             $errors[] = 'Address (house no./street) is required.';

    // Validate dropdown chain
    if (!isset($addressData[$form['province']])) {
        $errors[] = 'Selected province is not in the registry.';
    } elseif (!isset($addressData[$form['province']][$form['city']])) {
        $errors[] = 'Selected city/municipality is not in the registry.';
    } elseif (!isset($addressData[$form['province']][$form['city']][$form['barangay']])) {
        $errors[] = 'Selected barangay is not in the registry.';
    } elseif (!in_array($form['purok'], $addressData[$form['province']][$form['city']][$form['barangay']], true)) {
        $errors[] = 'Selected purok is not in the registry for that barangay.';
    }

    foreach (password_problems($password) as $pp) $errors[] = $pp;
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';

    // Unique email
    if (!$errors) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE email = :e');
        $stmt->execute([':e' => $form['email']]);
        if ((int)$stmt->fetchColumn() > 0) {
            $errors[] = 'That email is already registered.';
        }
    }

    if (!$errors) {
        $fullName = build_full_name($form['first_name'], $form['middle_name'], $form['last_name'], $form['suffix']);
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = db()->prepare(
            'INSERT INTO users (
               first_name, middle_name, last_name, suffix, full_name,
               password_hash, email, phone, address,
               province, city, barangay, purok,
               birthdate, gender, role, status, account_status
             ) VALUES (
               :fn, :mn, :ln, :sf, :nm,
               :h, :e, :p, :a,
               :pr, :ci, :br, :pu,
               :b, :g, "resident", "active", "pending"
             )'
        );
        $stmt->execute([
            ':fn' => $form['first_name'],
            ':mn' => $form['middle_name'] ?: null,
            ':ln' => $form['last_name'],
            ':sf' => $form['suffix']      ?: null,
            ':nm' => $fullName,
            ':h'  => $hash,
            ':e'  => $form['email'],
            ':p'  => $phoneOk,
            ':a'  => $form['address']  ?: null,
            ':pr' => $form['province'] ?: null,
            ':ci' => $form['city']     ?: null,
            ':br' => $form['barangay'] ?: null,
            ':pu' => $form['purok']    ?: null,
            ':b'  => $form['birthdate'] ?: null,
            ':g'  => $form['gender'] ?: null,
        ]);
        $newId = (int)db()->lastInsertId();

        notify($newId,
            'Your account was submitted for verification. The Secretary, Kagawad, and Captain must approve it before you can sign in.',
            'login.php');

        // Notify secretaries to start the approval queue
        $sec = db()->query("SELECT id FROM users WHERE role='secretary' AND status='active'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($sec as $sid) {
            notify((int)$sid, 'New resident pending verification: ' . $fullName, 'users.php?tab=pending');
        }
        audit_log($newId, 'register', 'user', $newId, ['email' => $form['email']]);

        flash('success', 'Your registration has been received. You will be notified once Secretary, Kagawad, and Captain approve your account.');
        redirect('login.php');
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register · <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = { theme: { extend: { colors: { brand: {50:'#eff6ff',100:'#dbeafe',200:'#bfdbfe',300:'#93c5fd',400:'#60a5fa',500:'#3b82f6',600:'#2563eb',700:'#1d4ed8',800:'#1e40af',900:'#1e3a8a'} }, fontFamily: { sans: ['Inter','ui-sans-serif','system-ui'] } } } }
    </script>
    <link rel="stylesheet" href="https://unpkg.com/lucide-static@latest/font/lucide.css">
    <link rel="stylesheet" href="<?= asset('css/custom.css') ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>body { font-family: Inter, ui-sans-serif, system-ui, sans-serif; } .req::after { content:' *'; color:#dc2626; font-weight:700; }</style>
</head>
<body class="hero-gradient min-h-screen flex items-center justify-center p-4">
<div class="w-full max-w-3xl fade-up">
    <a href="<?= url('index.php') ?>" class="flex items-center justify-center gap-2 mb-6">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-brand-600 text-white font-extrabold shadow-lg shadow-brand-500/30">P</span>
        <span class="text-xl font-extrabold text-slate-900"><?= e(APP_NAME) ?></span>
    </a>
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 p-8">
        <div class="flex items-center gap-3 mb-2">
          <div class="h-10 w-10 rounded-xl bg-brand-100 text-brand-700 inline-flex items-center justify-center"><i class="lucide lucide-user-plus"></i></div>
          <div>
            <h1 class="text-2xl font-black text-slate-900">Create a resident account</h1>
            <p class="text-slate-500 text-sm mt-0.5">Accounts require Secretary, Kagawad, and Captain approval before sign-in.</p>
          </div>
        </div>

        <?php if ($errors): ?>
            <div class="mt-4 rounded-xl border border-red-200 bg-red-50 text-red-700 px-4 py-3 text-sm" role="alert">
                <ul class="list-disc pl-5 space-y-1">
                    <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" id="registerForm" class="mt-6 grid sm:grid-cols-2 gap-4" novalidate>
            <?= csrf_field() ?>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1 req">First Name</label>
                <input name="first_name" value="<?= e($form['first_name']) ?>" required pattern="[A-Za-z .\-]{2,}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" placeholder="Juan">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Middle Name</label>
                <input name="middle_name" value="<?= e($form['middle_name']) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" placeholder="Dela">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1 req">Last Name</label>
                <input name="last_name" value="<?= e($form['last_name']) ?>" required pattern="[A-Za-z .\-]{2,}" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" placeholder="Cruz">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Suffix</label>
                <select name="suffix" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
                    <option value="">— none —</option>
                    <?php foreach (['Jr.','Sr.','II','III','IV','V'] as $sf): ?>
                        <option value="<?= e($sf) ?>" <?= $form['suffix']===$sf?'selected':'' ?>><?= e($sf) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1 req">Email</label>
                <input name="email" type="email" required value="<?= e($form['email']) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" placeholder="name@example.com">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1 req">Phone Number</label>
                <input id="phoneInput" name="phone" required value="<?= e($form['phone']) ?>" inputmode="tel" pattern="^(09\d{9}|\+639\d{9})$" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" placeholder="09XXXXXXXXX or +639XXXXXXXXX">
                <small id="phoneHelp" class="text-xs text-slate-500">Philippine mobile format: 09XXXXXXXXX or +639XXXXXXXXX.</small>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1 req">Province</label>
                <select id="provinceSel" name="province" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
                    <option value="">— select —</option>
                    <?php foreach (array_keys($addressData) as $prov): ?>
                        <option value="<?= e($prov) ?>" <?= $form['province']===$prov?'selected':'' ?>><?= e($prov) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1 req">City / Municipality</label>
                <select id="citySel" name="city" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" disabled>
                    <option value="">— select province first —</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1 req">Barangay</label>
                <select id="brgySel" name="barangay" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" disabled>
                    <option value="">— select city first —</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1 req">Purok</label>
                <select id="purokSel" name="purok" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" disabled>
                    <option value="">— select barangay first —</option>
                </select>
            </div>

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700 mb-1 req">House No. / Street / Sitio</label>
                <input name="address" required value="<?= e($form['address']) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" placeholder="Block 5, Lot 12, Sampaguita St.">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Birthdate</label>
                <input name="birthdate" type="date" value="<?= e($form['birthdate']) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Gender</label>
                <select name="gender" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
                    <option value="">— select —</option>
                    <?php foreach (['male'=>'Male','female'=>'Female','other'=>'Other'] as $v=>$lbl): ?>
                        <option value="<?= $v ?>" <?= $form['gender']===$v?'selected':'' ?>><?= $lbl ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="sm:col-span-2 border-t border-slate-200 pt-4">
                <label class="block text-sm font-medium text-slate-700 mb-1 req">Password</label>
                <div class="relative">
                    <input id="pw" name="password" type="password" required class="w-full pr-10 px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" autocomplete="new-password">
                    <button type="button" id="togglePw" class="absolute right-2 top-1/2 -translate-y-1/2 h-8 w-8 inline-flex items-center justify-center text-slate-400 hover:text-slate-700" aria-label="Show password">
                        <i class="lucide lucide-eye"></i>
                    </button>
                </div>
                <div class="mt-2 h-1.5 w-full bg-slate-100 rounded overflow-hidden">
                    <div id="pwBar" class="h-full bg-slate-300 rounded transition-all" style="width: 0%"></div>
                </div>
                <div id="pwLabel" class="mt-1 text-xs text-slate-500">Use 8+ characters with upper, lower, number, and a special character.</div>
                <ul id="pwChecklist" class="mt-2 text-xs grid grid-cols-2 gap-1 text-slate-500">
                    <li data-rule="length">• 8+ characters</li>
                    <li data-rule="upper">• Uppercase letter</li>
                    <li data-rule="lower">• Lowercase letter</li>
                    <li data-rule="digit">• Number</li>
                    <li data-rule="special">• Special character</li>
                </ul>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700 mb-1 req">Confirm Password</label>
                <div class="relative">
                    <input id="pw2" name="password_confirm" type="password" required class="w-full pr-10 px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500" autocomplete="new-password">
                    <button type="button" id="togglePw2" class="absolute right-2 top-1/2 -translate-y-1/2 h-8 w-8 inline-flex items-center justify-center text-slate-400 hover:text-slate-700" aria-label="Show password">
                        <i class="lucide lucide-eye"></i>
                    </button>
                </div>
                <div id="pwMatch" class="mt-1 text-xs"></div>
            </div>

            <div class="sm:col-span-2 flex items-center justify-between mt-2">
                <a href="<?= url('login.php') ?>" class="text-sm text-brand-600 font-medium hover:underline">Already have an account? Sign in</a>
                <button class="inline-flex items-center gap-2 rounded-xl bg-brand-600 text-white font-semibold px-5 py-2.5 hover:bg-brand-700 shadow-lg shadow-brand-500/30 transition-transform hover:-translate-y-0.5">
                    <i class="lucide lucide-user-plus"></i> Create account
                </button>
            </div>
        </form>
    </div>
</div>

<script>
const ADDRESS_DATA = <?= json_encode($addressData) ?>;
const preset = {
  province: <?= json_encode($form['province']) ?>,
  city:     <?= json_encode($form['city']) ?>,
  barangay: <?= json_encode($form['barangay']) ?>,
  purok:    <?= json_encode($form['purok']) ?>,
};

function fill(sel, options, placeholder, selected) {
  sel.innerHTML = '<option value="">' + placeholder + '</option>';
  options.forEach(o => {
    const opt = document.createElement('option');
    opt.value = o; opt.textContent = o;
    if (o === selected) opt.selected = true;
    sel.appendChild(opt);
  });
  sel.disabled = options.length === 0;
}

const provinceSel = document.getElementById('provinceSel');
const citySel = document.getElementById('citySel');
const brgySel = document.getElementById('brgySel');
const purokSel= document.getElementById('purokSel');

function onProvince() {
  const p = provinceSel.value;
  const cities = p && ADDRESS_DATA[p] ? Object.keys(ADDRESS_DATA[p]) : [];
  fill(citySel, cities, '— select city —', preset.city);
  preset.city = ''; // only honour once
  onCity();
}
function onCity() {
  const p = provinceSel.value, c = citySel.value;
  const brgys = (p && c && ADDRESS_DATA[p] && ADDRESS_DATA[p][c]) ? Object.keys(ADDRESS_DATA[p][c]) : [];
  fill(brgySel, brgys, '— select barangay —', preset.barangay);
  preset.barangay = '';
  onBrgy();
}
function onBrgy() {
  const p = provinceSel.value, c = citySel.value, b = brgySel.value;
  const puroks = (p && c && b && ADDRESS_DATA[p] && ADDRESS_DATA[p][c] && ADDRESS_DATA[p][c][b]) ? ADDRESS_DATA[p][c][b] : [];
  fill(purokSel, puroks, '— select purok —', preset.purok);
  preset.purok = '';
}
provinceSel.addEventListener('change', onProvince);
citySel.addEventListener('change', onCity);
brgySel.addEventListener('change', onBrgy);
if (preset.province) onProvince();

// Password strength meter
const pw = document.getElementById('pw');
const pw2 = document.getElementById('pw2');
const bar = document.getElementById('pwBar');
const lbl = document.getElementById('pwLabel');
const checklist = document.getElementById('pwChecklist');
function scorePw(p) {
  const rules = {
    length: p.length >= 8,
    upper:  /[A-Z]/.test(p),
    lower:  /[a-z]/.test(p),
    digit:  /\d/.test(p),
    special:/[^A-Za-z0-9]/.test(p),
  };
  let score = Object.values(rules).filter(Boolean).length;
  return { score, rules };
}
pw.addEventListener('input', () => {
  const { score, rules } = scorePw(pw.value);
  const pct = (score / 5) * 100;
  const colors = ['#e2e8f0','#ef4444','#f97316','#eab308','#22c55e','#16a34a'];
  const labels = ['','Very weak','Weak','Fair','Strong','Very strong'];
  bar.style.width = pct + '%';
  bar.style.background = colors[score];
  lbl.textContent = labels[score] || '';
  checklist.querySelectorAll('li').forEach(li => {
    const ok = rules[li.dataset.rule];
    li.style.color = ok ? '#16a34a' : '#64748b';
    li.style.fontWeight = ok ? 600 : 400;
  });
});
function syncMatch() {
  const out = document.getElementById('pwMatch');
  if (!pw2.value) { out.textContent = ''; return; }
  if (pw.value === pw2.value) { out.textContent = '✓ Passwords match'; out.style.color = '#16a34a'; }
  else { out.textContent = '✗ Passwords do not match'; out.style.color = '#dc2626'; }
}
pw2.addEventListener('input', syncMatch);
pw.addEventListener('input', syncMatch);

// Show / hide password toggles
function attachToggle(btnId, fieldId){
  const btn = document.getElementById(btnId);
  const fld = document.getElementById(fieldId);
  btn.addEventListener('click', () => {
    fld.type = fld.type === 'password' ? 'text' : 'password';
    btn.innerHTML = '<i class="lucide ' + (fld.type === 'password' ? 'lucide-eye' : 'lucide-eye-off') + '"></i>';
  });
}
attachToggle('togglePw', 'pw');
attachToggle('togglePw2', 'pw2');

// Real-time phone validation
const phone = document.getElementById('phoneInput');
const phoneHelp = document.getElementById('phoneHelp');
phone.addEventListener('input', () => {
  const v = phone.value.trim();
  const ok = /^(09\d{9}|\+639\d{9})$/.test(v);
  phoneHelp.style.color = v === '' ? '#64748b' : (ok ? '#16a34a' : '#dc2626');
  phoneHelp.textContent = v === '' ? 'Philippine mobile format: 09XXXXXXXXX or +639XXXXXXXXX.' :
                          (ok ? '✓ Valid Philippine number' : '✗ Use 09XXXXXXXXX or +639XXXXXXXXX');
});

// Final guard on submit
document.getElementById('registerForm').addEventListener('submit', (ev) => {
  const { score } = scorePw(pw.value);
  if (score < 5) { ev.preventDefault(); alert('Password does not meet all requirements.'); return; }
  if (pw.value !== pw2.value) { ev.preventDefault(); alert('Passwords do not match.'); return; }
});
</script>
</body>
</html>
