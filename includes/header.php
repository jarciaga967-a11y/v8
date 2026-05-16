<?php
/**
 * Common HTML head + top bar. Expects $pageTitle, optional $publicPage.
 */
if (!isset($pageTitle)) $pageTitle = APP_NAME;
$publicPage = $publicPage ?? false;
$user = current_user();
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' rx='20' fill='%232563eb'/%3E%3Ctext x='50' y='62' font-family='sans-serif' font-size='52' font-weight='800' fill='white' text-anchor='middle'%3EP%3C/text%3E%3C/svg%3E">
    <!-- Bootstrap 5 (compat) + Tailwind (utility) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://unpkg.com/lucide-static@latest/font/lucide.css">
    <script>
      tailwind.config = {
        theme: {
          extend: {
            colors: {
              brand: {
                50:'#eff6ff',100:'#dbeafe',200:'#bfdbfe',300:'#93c5fd',
                400:'#60a5fa',500:'#3b82f6',600:'#2563eb',700:'#1d4ed8',
                800:'#1e40af',900:'#1e3a8a',
              }
            },
            fontFamily: { sans: ['Inter','ui-sans-serif','system-ui'] }
          }
        }
      }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('css/custom.css') ?>">
    <style>
      /* Toast pop-in */
      .toast-stack { position: fixed; top: 1rem; right: 1rem; z-index: 60; display: flex; flex-direction: column; gap: .5rem; }
      .toast-pop { animation: toastIn .25s ease-out both; }
      @keyframes toastIn { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 font-sans antialiased">

<?php if ($publicPage): ?>
  <header class="bg-white/80 backdrop-blur border-b border-slate-200 sticky top-0 z-30">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
      <a href="<?= url('index.php') ?>" class="flex items-center gap-2">
        <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-brand-600 text-white font-extrabold">P</span>
        <span class="font-extrabold text-lg text-slate-900"><?= e(APP_NAME) ?></span>
      </a>
      <nav class="hidden md:flex items-center gap-6 text-sm font-medium text-slate-600">
        <a href="<?= url('index.php') ?>" class="hover:text-brand-600">Home</a>
        <a href="<?= url('index.php#features') ?>" class="hover:text-brand-600">Features</a>
        <a href="<?= url('index.php#about') ?>" class="hover:text-brand-600">About</a>
        <a href="<?= url('index.php#contact') ?>" class="hover:text-brand-600">Contact</a>
      </nav>
      <div class="flex items-center gap-2">
        <?php if ($user): ?>
          <a href="<?= url('dashboard.php') ?>" class="rounded-lg bg-brand-600 px-4 py-2 text-white text-sm font-medium hover:bg-brand-700">Dashboard</a>
        <?php else: ?>
          <a href="<?= url('login.php') ?>" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium hover:bg-slate-100">Login</a>
          <a href="<?= url('register.php') ?>" class="rounded-lg bg-brand-600 px-4 py-2 text-white text-sm font-medium hover:bg-brand-700">Register</a>
        <?php endif; ?>
      </div>
    </div>
  </header>
<?php else: ?>
  <?php require __DIR__ . '/sidebar.php'; ?>
  <main class="md:pl-64 min-h-screen">
    <div class="sticky top-0 z-20 flex items-center justify-between gap-4 bg-white/90 backdrop-blur border-b border-slate-200 px-4 sm:px-6 lg:px-8 h-16">
      <div class="flex items-center gap-3">
        <button id="sidebarToggle" class="md:hidden inline-flex items-center justify-center h-9 w-9 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100" aria-label="Open menu">
          <i class="lucide lucide-menu"></i>
        </button>
        <h1 class="text-lg font-bold text-slate-900"><?= e($pageTitle) ?></h1>
      </div>
      <div class="flex items-center gap-3">
        <a href="<?= url('notifications.php') ?>" class="relative inline-flex items-center justify-center h-9 w-9 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100">
          <i class="lucide lucide-bell"></i>
          <?php $n = unread_notification_count((int)$user['id']); if ($n > 0): ?>
            <span class="absolute -top-1 -right-1 inline-flex h-4 min-w-4 px-1 items-center justify-center rounded-full bg-red-600 text-[10px] font-bold text-white"><?= $n ?></span>
          <?php endif; ?>
        </a>
        <div class="hidden sm:flex flex-col text-right leading-tight">
          <span class="text-sm font-semibold text-slate-900"><?= e($user['full_name']) ?></span>
          <span class="text-xs text-slate-500"><?= e(role_label($user['role'])) ?></span>
        </div>
        <a href="<?= url('profile.php') ?>" class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-brand-100 text-brand-700 font-bold">
          <?= e(strtoupper(substr($user['full_name'],0,1))) ?>
        </a>
      </div>
    </div>
    <div id="toastStack" class="toast-stack"></div>
    <div class="px-4 sm:px-6 lg:px-8 py-6">
      <?= render_flash() ?>
<?php endif; ?>
