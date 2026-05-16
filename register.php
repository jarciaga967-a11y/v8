<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$form = [
    'full_name'=>'','username'=>'','email'=>'','phone'=>'',
    'address'=>'','birthdate'=>'','gender'=>'',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($form as $k => $_) {
        $form[$k] = trim($_POST[$k] ?? '');
    }
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    if ($form['full_name'] === '')          $errors[] = 'Full name is required.';
    if (!preg_match('/^[a-zA-Z0-9_.]{3,30}$/', $form['username']))
                                            $errors[] = 'Username must be 3–30 characters (letters, digits, _ or .).';
    if ($form['email'] && !filter_var($form['email'], FILTER_VALIDATE_EMAIL))
                                            $errors[] = 'Email is not valid.';
    if (strlen($password) < 6)              $errors[] = 'Password must be at least 6 characters.';
    if ($password !== $confirm)             $errors[] = 'Passwords do not match.';

    if (!$errors) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE username = :u');
        $stmt->execute([':u' => $form['username']]);
        if ((int)$stmt->fetchColumn() > 0) {
            $errors[] = 'That username is already taken.';
        }
    }

    if (!$errors) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = db()->prepare(
            'INSERT INTO users (username, password_hash, full_name, email, phone, address, birthdate, gender, role, status)
             VALUES (:u, :h, :n, :e, :p, :a, :b, :g, "resident", "active")'
        );
        $stmt->execute([
            ':u' => $form['username'],
            ':h' => $hash,
            ':n' => $form['full_name'],
            ':e' => $form['email'] ?: null,
            ':p' => $form['phone'] ?: null,
            ':a' => $form['address'] ?: null,
            ':b' => $form['birthdate'] ?: null,
            ':g' => $form['gender'] ?: null,
        ]);
        $newId = (int)db()->lastInsertId();
        notify($newId, 'Welcome to PanipOne! Complete your profile to get started.', 'profile.php');

        flash('success', 'Your account has been created. Please sign in.');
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
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = { theme: { extend: { colors: { brand: {50:'#eff6ff',100:'#dbeafe',200:'#bfdbfe',300:'#93c5fd',400:'#60a5fa',500:'#3b82f6',600:'#2563eb',700:'#1d4ed8',800:'#1e40af',900:'#1e3a8a'} }, fontFamily: { sans: ['Inter','ui-sans-serif','system-ui'] } } } }
    </script>
    <link rel="stylesheet" href="https://unpkg.com/lucide-static@latest/font/lucide.css">
    <link rel="stylesheet" href="<?= asset('css/custom.css') ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>body { font-family: Inter, ui-sans-serif, system-ui, sans-serif; }</style>
</head>
<body class="hero-gradient min-h-screen flex items-center justify-center p-4">
<div class="w-full max-w-2xl fade-up">
    <a href="<?= url('index.php') ?>" class="flex items-center justify-center gap-2 mb-6">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-brand-600 text-white font-extrabold shadow-lg shadow-brand-500/30">P</span>
        <span class="text-xl font-extrabold text-slate-900"><?= e(APP_NAME) ?></span>
    </a>
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 p-8">
        <div class="flex items-center gap-3 mb-2">
          <div class="h-10 w-10 rounded-xl bg-brand-100 text-brand-700 inline-flex items-center justify-center"><i class="lucide lucide-user-plus"></i></div>
          <div>
            <h1 class="text-2xl font-black text-slate-900">Create a resident account</h1>
            <p class="text-slate-500 text-sm mt-0.5">Only Barangay Panipuan residents may register here. Officials' accounts are issued by the administrator.</p>
          </div>
        </div>

        <?php if ($errors): ?>
            <div class="mt-4 rounded-xl border border-red-200 bg-red-50 text-red-700 px-4 py-3 text-sm">
                <ul class="list-disc pl-5 space-y-1">
                    <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" class="mt-6 grid sm:grid-cols-2 gap-4">
            <?= csrf_field() ?>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700 mb-1">Full Name *</label>
                <input name="full_name" value="<?= e($form['full_name']) ?>" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Username *</label>
                <input name="username" value="<?= e($form['username']) ?>" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
                <input name="email" type="email" value="<?= e($form['email']) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Phone</label>
                <input name="phone" value="<?= e($form['phone']) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Birthdate</label>
                <input name="birthdate" type="date" value="<?= e($form['birthdate']) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700 mb-1">Address</label>
                <input name="address" value="<?= e($form['address']) ?>" placeholder="Purok / Street / Sitio" class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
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
            <div></div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Password *</label>
                <input name="password" type="password" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Confirm Password *</label>
                <input name="password_confirm" type="password" required class="w-full px-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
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
</body>
</html>
