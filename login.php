<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($identifier === '' || $password === '') {
        flash('error', 'Please enter your email/username and password.');
    } else {
        $result = attempt_login($identifier, $password);
        switch ($result) {
            case 'ok':
                flash('success', 'Welcome back!');
                redirect('dashboard.php');
                break;
            case 'pending':
                flash('error', 'Your account is still awaiting approval (Secretary → Kagawad → Captain). You will be notified once your account is fully approved.');
                break;
            case 'rejected':
                flash('error', 'Your account application was rejected. Please contact the Barangay office.');
                break;
            case 'suspended':
                flash('error', 'This account is suspended. Please contact the administrator.');
                break;
            default:
                flash('error', 'Invalid credentials. Please try again.');
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = { theme: { extend: { colors: { brand: {50:'#eff6ff',100:'#dbeafe',200:'#bfdbfe',300:'#93c5fd',400:'#60a5fa',500:'#3b82f6',600:'#2563eb',700:'#1d4ed8',800:'#1e40af',900:'#1e3a8a'} }, fontFamily: { sans: ['Inter','ui-sans-serif','system-ui'] } } } }
    </script>
    <link rel="stylesheet" href="https://unpkg.com/lucide-static@latest/font/lucide.css">
    <link rel="stylesheet" href="<?= asset('css/custom.css') ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>body { font-family: Inter, ui-sans-serif, system-ui, sans-serif; }</style>
</head>
<body class="min-h-screen bg-slate-50 flex">
<!-- LEFT: branding panel -->
<div class="hidden lg:flex lg:w-1/2 relative overflow-hidden bg-gradient-to-br from-brand-700 via-brand-800 to-indigo-900 text-white">
    <div class="absolute -top-24 -right-24 w-96 h-96 rounded-full bg-white/10 blur-3xl"></div>
    <div class="absolute -bottom-32 -left-24 w-[28rem] h-[28rem] rounded-full bg-indigo-400/30 blur-3xl"></div>
    <div class="relative flex flex-col justify-between p-12 w-full">
      <a href="<?= url('index.php') ?>" class="flex items-center gap-2.5">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-white text-brand-700 font-extrabold shadow-lg">P</span>
        <span class="font-extrabold text-xl">PanipOne</span>
      </a>
      <div>
        <h2 class="text-4xl font-black leading-tight">Welcome back to<br>your barangay portal.</h2>
        <p class="mt-4 text-blue-100/90 text-lg max-w-md">Manage requests, file complaints, book appointments, and connect with the community — all in one place.</p>
        <div class="mt-8 grid grid-cols-2 gap-4 max-w-md">
          <?php foreach ([['file-text','Documents'],['scale','Complaints'],['calendar-check','Appointments'],['shield-check','Secure']] as [$i,$t]): ?>
            <div class="flex items-center gap-2 text-sm text-blue-100/90"><i class="lucide lucide-<?= e($i) ?>"></i> <?= e($t) ?></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="text-xs text-blue-200/70">&copy; <?= date('Y') ?> PanipOne — Barangay Panipuan.</div>
    </div>
</div>

<!-- RIGHT: form -->
<div class="flex-1 flex items-center justify-center p-6">
  <div class="w-full max-w-md fade-up">
    <a href="<?= url('index.php') ?>" class="lg:hidden flex items-center justify-center gap-2 mb-6">
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-brand-600 text-white font-extrabold">P</span>
        <span class="text-xl font-extrabold text-slate-900"><?= e(APP_NAME) ?></span>
    </a>
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 p-8">
        <h1 class="text-2xl font-black text-slate-900">Sign in to your account</h1>
        <p class="text-slate-500 text-sm mt-1">Use your registered email address.</p>

        <?= render_flash() ?>

        <form method="post" class="mt-6 space-y-4" autocomplete="off" novalidate>
            <?= csrf_field() ?>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Email <span class="text-slate-400 font-normal">(or admin username)</span></label>
                <div class="relative">
                    <i class="lucide lucide-mail absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input name="identifier" type="text" required autofocus
                           value="<?= e($_POST['identifier'] ?? '') ?>"
                           class="w-full pl-10 pr-3 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500"
                           placeholder="name@example.com">
                </div>
            </div>
            <div>
                <div class="flex items-center justify-between mb-1">
                  <label class="block text-sm font-medium text-slate-700">Password</label>
                </div>
                <div class="relative">
                    <i class="lucide lucide-lock absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input id="loginPw" name="password" type="password" required
                           class="w-full pl-10 pr-10 py-2.5 rounded-xl border border-slate-300 focus:border-brand-500">
                    <button type="button" id="loginPwToggle"
                            class="absolute right-2 top-1/2 -translate-y-1/2 h-8 w-8 inline-flex items-center justify-center text-slate-400 hover:text-slate-700">
                        <i class="lucide lucide-eye"></i>
                    </button>
                </div>
            </div>
            <button class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 text-white font-semibold py-2.5 hover:bg-brand-700 shadow-lg shadow-brand-500/30 transition-transform hover:-translate-y-0.5">
                <i class="lucide lucide-log-in"></i> Sign in
            </button>
        </form>

        <div class="my-6 flex items-center gap-3 text-xs text-slate-400">
          <div class="h-px flex-1 bg-slate-200"></div> OR <div class="h-px flex-1 bg-slate-200"></div>
        </div>

        <a href="<?= url('register.php') ?>" class="block w-full text-center rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
          New resident? Create an account
        </a>

        <p class="mt-4 text-center text-[11px] text-slate-400">
            Default admin · <code>admin</code> / <code>admin123</code>
        </p>
    </div>
  </div>
</div>

<script>
document.getElementById('loginPwToggle').addEventListener('click', function () {
  const f = document.getElementById('loginPw');
  f.type = f.type === 'password' ? 'text' : 'password';
  this.innerHTML = '<i class="lucide ' + (f.type === 'password' ? 'lucide-eye' : 'lucide-eye-off') + '"></i>';
});
</script>
</body>
</html>
