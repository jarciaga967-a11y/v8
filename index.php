<?php
require_once __DIR__ . '/includes/auth.php';
$pdo = db();

// Public search (q)
$publicSearch = trim($_GET['q'] ?? '');
$searchResults = [];
if ($publicSearch !== '') {
    $kw = "%$publicSearch%";
    // Approved skills/services
    $st = $pdo->prepare(
        'SELECT id, post_type AS type, title, content AS detail, category
           FROM directory_posts
          WHERE approval_status = "approved"
            AND (title LIKE :q OR content LIKE :q OR category LIKE :q OR skills LIKE :q)
          ORDER BY is_featured DESC, created_at DESC LIMIT 10'
    );
    $st->execute([':q'=>$kw]);
    foreach ($st as $r) $searchResults[] = $r + ['kind'=>'directory'];
    // Approved businesses
    $st = $pdo->prepare(
        'SELECT id, "business" AS type, business_name AS title, description AS detail, category
           FROM business_listings
          WHERE approval_status = "approved"
            AND (business_name LIKE :q OR description LIKE :q OR category LIKE :q)
          ORDER BY created_at DESC LIMIT 10'
    );
    $st->execute([':q'=>$kw]);
    foreach ($st as $r) $searchResults[] = $r + ['kind'=>'business'];
    // Announcements
    $st = $pdo->prepare('SELECT id, "announcement" AS type, title, content AS detail, NULL AS category FROM announcements WHERE title LIKE :q OR content LIKE :q ORDER BY created_at DESC LIMIT 10');
    $st->execute([':q'=>$kw]);
    foreach ($st as $r) $searchResults[] = $r + ['kind'=>'announcement'];
}

// Live counters for the hero strip
$counts = [
    'residents'    => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='resident'")->fetchColumn(),
    'businesses'   => (int)$pdo->query("SELECT COUNT(*) FROM business_listings WHERE approval_status='approved'")->fetchColumn(),
    'requests'     => (int)$pdo->query("SELECT COUNT(*) FROM document_requests WHERE status IN ('approved','ready_for_pickup','claimed')")->fetchColumn(),
    'announcements'=> (int)$pdo->query('SELECT COUNT(*) FROM announcements')->fetchColumn(),
];

// Latest 3 announcements for homepage preview
$latestAnn = $pdo->query(
    'SELECT a.*, u.full_name, u.role FROM announcements a
     JOIN users u ON u.id = a.user_id
     ORDER BY a.is_pinned DESC, a.created_at DESC LIMIT 3'
)->fetchAll();

// Approved skills / services preview (max 6)
$approvedSkills = $pdo->query(
    'SELECT d.id, d.post_type, d.title, d.content, d.category, d.custom_category, d.image_path,
            u.full_name AS author, u.id AS author_id
       FROM directory_posts d
       JOIN users u ON u.id = d.user_id
      WHERE d.approval_status = "approved"
      ORDER BY d.is_featured DESC, d.created_at DESC
      LIMIT 6'
)->fetchAll();

// Approved business preview (max 6)
$approvedBiz = $pdo->query(
    'SELECT b.id, b.business_name, b.description, b.category, b.address, b.image_path,
            u.full_name AS owner, u.id AS owner_id
       FROM business_listings b
       JOIN users u ON u.id = b.user_id
      WHERE b.approval_status = "approved"
      ORDER BY b.created_at DESC
      LIMIT 6'
)->fetchAll();

$user = current_user();
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Welcome to PanipOne · Barangay Panipuan Information System</title>
    <meta name="description" content="Official information system of Barangay Panipuan — request documents, post services, get announcements, and stay connected with your community.">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' rx='20' fill='%232563eb'/%3E%3Ctext x='50' y='62' font-family='sans-serif' font-size='52' font-weight='800' fill='white' text-anchor='middle'%3EP%3C/text%3E%3C/svg%3E">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://unpkg.com/lucide-static@latest/font/lucide.css">
    <script>
      tailwind.config = {
        theme: {
          extend: {
            colors: {
              brand: {50:'#eff6ff',100:'#dbeafe',200:'#bfdbfe',300:'#93c5fd',400:'#60a5fa',500:'#3b82f6',600:'#2563eb',700:'#1d4ed8',800:'#1e40af',900:'#1e3a8a'}
            },
            fontFamily: { sans: ['Inter','ui-sans-serif','system-ui'] },
            animation: {
              'float': 'float 6s ease-in-out infinite',
              'fade-up': 'fadeUp 0.7s ease-out both',
              'fade-in': 'fadeIn 0.8s ease-out both',
              'pulse-slow':'pulse 3s cubic-bezier(0.4, 0, 0.6, 1) infinite',
            },
            keyframes: {
              float: { '0%,100%':{transform:'translateY(0)'}, '50%':{transform:'translateY(-10px)'} },
              fadeUp: { '0%':{opacity:'0',transform:'translateY(20px)'},'100%':{opacity:'1',transform:'translateY(0)'} },
              fadeIn:{ '0%':{opacity:'0'},'100%':{opacity:'1'} }
            }
          }
        }
      }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('css/custom.css') ?>">
</head>
<body class="font-sans antialiased text-slate-800 bg-white">

<!-- NAV -->
<header id="topnav" class="fixed top-0 inset-x-0 z-40 transition-all duration-300 bg-white/80 backdrop-blur-lg border-b border-slate-200/60">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
    <a href="#top" class="flex items-center gap-2.5 group">
      <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white font-extrabold shadow-md shadow-brand-500/30 group-hover:scale-105 transition">P</span>
      <span class="font-extrabold text-lg text-slate-900 tracking-tight">PanipOne</span>
    </a>
    <nav class="hidden md:flex items-center gap-7 text-sm font-medium text-slate-600">
      <a href="#features" class="hover:text-brand-700 transition">Features</a>
      <a href="#how" class="hover:text-brand-700 transition">How it works</a>
      <a href="#announcements" class="hover:text-brand-700 transition">Announcements</a>
      <a href="#about" class="hover:text-brand-700 transition">About</a>
      <a href="#contact" class="hover:text-brand-700 transition">Contact</a>
    </nav>
    <div class="flex items-center gap-2">
      <?php if ($user): ?>
        <a href="<?= url('dashboard.php') ?>" class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-white text-sm font-semibold hover:bg-brand-700 shadow shadow-brand-500/30">
          <i class="lucide lucide-layout-dashboard"></i> Dashboard
        </a>
      <?php else: ?>
        <a href="<?= url('login.php') ?>" class="hidden sm:inline-flex rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100">Login</a>
        <a href="<?= url('register.php') ?>" class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-4 py-2 text-white text-sm font-semibold hover:bg-brand-700 shadow shadow-brand-500/30">
          <i class="lucide lucide-user-plus"></i> Get started
        </a>
      <?php endif; ?>
      <button id="mobMenuBtn" class="md:hidden h-9 w-9 inline-flex items-center justify-center rounded-lg border border-slate-300 text-slate-700">
        <i class="lucide lucide-menu"></i>
      </button>
    </div>
  </div>
  <div id="mobMenu" class="md:hidden hidden border-t border-slate-200 bg-white">
    <nav class="px-4 py-3 space-y-1 text-sm font-medium text-slate-700">
      <a href="#features" class="block px-3 py-2 rounded hover:bg-slate-100">Features</a>
      <a href="#how" class="block px-3 py-2 rounded hover:bg-slate-100">How it works</a>
      <a href="#announcements" class="block px-3 py-2 rounded hover:bg-slate-100">Announcements</a>
      <a href="#about" class="block px-3 py-2 rounded hover:bg-slate-100">About</a>
      <a href="#contact" class="block px-3 py-2 rounded hover:bg-slate-100">Contact</a>
      <a href="<?= url('login.php') ?>" class="block px-3 py-2 rounded hover:bg-slate-100">Login</a>
    </nav>
  </div>
</header>

<a id="top"></a>

<!-- HERO -->
<section class="relative overflow-hidden pt-28 pb-24 lg:pt-36 lg:pb-32 bg-gradient-to-b from-slate-50 via-white to-brand-50/40">
  <!-- Decorative blobs -->
  <div class="absolute -top-32 -right-24 w-96 h-96 rounded-full bg-brand-300/30 blur-3xl animate-pulse-slow"></div>
  <div class="absolute -bottom-32 -left-24 w-[28rem] h-[28rem] rounded-full bg-indigo-300/30 blur-3xl"></div>

  <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid lg:grid-cols-12 gap-12 items-center">
    <div class="lg:col-span-7 animate-fade-up">
      <span class="inline-flex items-center gap-2 rounded-full bg-white border border-brand-200 text-brand-700 text-xs font-semibold px-3 py-1.5 shadow-sm">
        <span class="h-2 w-2 rounded-full bg-green-500 animate-pulse"></span>
        Official Barangay Information System
      </span>
      <h1 class="mt-6 text-4xl sm:text-5xl lg:text-6xl font-black tracking-tight text-slate-900 leading-[1.05]">
        One platform for<br>
        <span class="bg-gradient-to-r from-brand-600 via-brand-500 to-indigo-600 bg-clip-text text-transparent">Barangay Panipuan</span>
      </h1>
      <p class="mt-6 text-lg sm:text-xl text-slate-600 max-w-2xl leading-relaxed">
        Request documents, promote your skills or business, get the latest community
        announcements, and report incidents — all in one secure, mobile-friendly portal
        made for our residents and officials.
      </p>
      <!-- Public search bar -->
      <form method="get" action="#search" class="mt-8 flex items-center bg-white border border-slate-200 rounded-2xl shadow-sm overflow-hidden max-w-xl">
        <i class="lucide lucide-search text-slate-400 ml-4"></i>
        <input name="q" value="<?= e($publicSearch) ?>" placeholder="Search services, businesses, or announcements…" class="flex-1 px-3 py-3 outline-none text-sm">
        <button class="bg-brand-600 text-white font-semibold px-5 py-3 hover:bg-brand-700">Search</button>
      </form>

      <div class="mt-6 flex flex-wrap gap-3">
        <a href="<?= url('register.php') ?>" class="group inline-flex items-center gap-2 rounded-xl bg-brand-600 px-5 py-3 text-white font-semibold hover:bg-brand-700 shadow-lg shadow-brand-500/30 transition-transform hover:-translate-y-0.5">
          <i class="lucide lucide-rocket"></i> Get started
          <i class="lucide lucide-arrow-right transition group-hover:translate-x-1"></i>
        </a>
        <a href="<?= url('login.php') ?>" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-5 py-3 text-slate-800 font-semibold hover:border-brand-400 hover:text-brand-700 transition">
          <i class="lucide lucide-log-in"></i> Sign in
        </a>
        <a href="<?= url($user ? 'documents.php?new=1' : 'register.php') ?>" class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-5 py-3 text-white font-semibold hover:bg-slate-800 transition">
          <i class="lucide lucide-file-text"></i> Request documents
        </a>
        <a href="<?= url($user ? 'complaints.php' : 'register.php') ?>" class="inline-flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 text-rose-700 px-5 py-3 font-semibold hover:bg-rose-100 transition">
          <i class="lucide lucide-scale"></i> File a complaint
        </a>
        <a href="<?= url($user ? 'appointments.php' : 'register.php') ?>" class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700 px-5 py-3 font-semibold hover:bg-emerald-100 transition">
          <i class="lucide lucide-calendar-check"></i> Book appointment
        </a>
      </div>

      <!-- Trust strip -->
      <div class="mt-10 grid grid-cols-2 sm:grid-cols-4 gap-4 max-w-2xl">
        <?php
        $strip = [
          ['residents',$counts['residents'],'users','Residents'],
          ['businesses',$counts['businesses'],'store','Businesses'],
          ['requests',$counts['requests'],'check-check','Docs issued'],
          ['announcements',$counts['announcements'],'megaphone','Announcements'],
        ];
        foreach ($strip as [$k,$v,$icon,$lbl]): ?>
          <div class="rounded-xl bg-white/70 backdrop-blur border border-slate-200 px-4 py-3 shadow-sm">
            <div class="flex items-center gap-2 text-slate-500 text-xs"><i class="lucide lucide-<?= e($icon) ?>"></i><?= e($lbl) ?></div>
            <div class="mt-1 text-2xl font-extrabold text-slate-900"><?= number_format($v) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Hero illustration: stylized cards over an SVG cityscape -->
    <div class="lg:col-span-5 relative animate-fade-in">
      <div class="absolute inset-0 -z-10 bg-gradient-to-br from-brand-200/40 via-transparent to-indigo-200/40 rounded-[2.5rem] blur-3xl"></div>
      <div class="relative rounded-[2rem] overflow-hidden bg-gradient-to-br from-brand-600 to-indigo-700 p-1 shadow-2xl shadow-brand-500/30">
        <div class="rounded-[1.75rem] overflow-hidden bg-white">
          <!-- Inline SVG illustration of a friendly barangay scene -->
          <svg viewBox="0 0 600 380" class="w-full h-auto" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid slice">
            <defs>
              <linearGradient id="sky" x1="0" x2="0" y1="0" y2="1">
                <stop offset="0%" stop-color="#dbeafe"/><stop offset="100%" stop-color="#eff6ff"/>
              </linearGradient>
              <linearGradient id="hall" x1="0" x2="0" y1="0" y2="1">
                <stop offset="0%" stop-color="#2563eb"/><stop offset="100%" stop-color="#1d4ed8"/>
              </linearGradient>
            </defs>
            <rect width="600" height="380" fill="url(#sky)"/>
            <!-- sun -->
            <circle cx="500" cy="80" r="45" fill="#fde68a"/>
            <circle cx="500" cy="80" r="30" fill="#fbbf24"/>
            <!-- clouds -->
            <g fill="#ffffff" opacity=".85">
              <ellipse cx="120" cy="70" rx="40" ry="14"/>
              <ellipse cx="160" cy="62" rx="30" ry="12"/>
              <ellipse cx="320" cy="50" rx="36" ry="12"/>
            </g>
            <!-- distant hills -->
            <path d="M0 250 Q150 180 300 240 T600 230 V380 H0 Z" fill="#bfdbfe"/>
            <path d="M0 280 Q200 220 380 270 T600 260 V380 H0 Z" fill="#93c5fd"/>
            <!-- barangay hall -->
            <g>
              <polygon points="200,210 300,160 400,210" fill="#1e3a8a"/>
              <rect x="210" y="210" width="180" height="120" fill="url(#hall)"/>
              <rect x="245" y="240" width="30" height="50" fill="#fbbf24"/>
              <rect x="325" y="240" width="30" height="50" fill="#fbbf24"/>
              <rect x="285" y="240" width="30" height="90" fill="#fef3c7"/>
              <rect x="290" y="245" width="20" height="35" fill="#1e3a8a"/>
              <!-- flagpole -->
              <line x1="300" y1="160" x2="300" y2="100" stroke="#1e293b" stroke-width="2"/>
              <polygon points="300,100 330,108 300,116" fill="#dc2626"/>
            </g>
            <!-- people silhouettes -->
            <g fill="#1e293b">
              <circle cx="140" cy="310" r="8"/><rect x="132" y="318" width="16" height="22" rx="3"/>
              <circle cx="170" cy="310" r="8"/><rect x="162" y="318" width="16" height="22" rx="3"/>
              <circle cx="460" cy="305" r="8"/><rect x="452" y="313" width="16" height="24" rx="3"/>
              <circle cx="430" cy="312" r="7"/><rect x="423" y="319" width="14" height="20" rx="3"/>
            </g>
            <!-- ground -->
            <rect y="335" width="600" height="45" fill="#e2e8f0"/>
            <line x1="0" y1="345" x2="600" y2="345" stroke="#94a3b8" stroke-dasharray="6 6"/>
          </svg>
        </div>
      </div>

      <!-- Floating cards -->
      <div class="hidden sm:block absolute -left-6 top-12 w-56 rounded-2xl bg-white border border-slate-200 shadow-xl p-4 animate-float">
        <div class="flex items-center gap-2 text-xs font-semibold text-green-700"><i class="lucide lucide-check-check"></i> Approved</div>
        <div class="mt-1 font-bold text-slate-900">Barangay Clearance</div>
        <div class="text-xs text-slate-500 mt-1">Ready for pick-up · 2 hrs ago</div>
      </div>
      <div class="hidden sm:block absolute -right-4 -bottom-6 w-60 rounded-2xl bg-white border border-slate-200 shadow-xl p-4 animate-float" style="animation-delay:1.5s">
        <div class="flex items-center gap-2 text-xs font-semibold text-brand-700"><i class="lucide lucide-megaphone"></i> Announcement</div>
        <div class="mt-1 font-bold text-slate-900">Brgy. clean-up drive</div>
        <div class="text-xs text-slate-500 mt-1">Saturday · 6:00 AM</div>
      </div>
    </div>
  </div>
</section>

<!-- FEATURES -->
<section id="features" class="py-20 lg:py-28 bg-white">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="text-center max-w-2xl mx-auto">
      <span class="inline-block text-xs font-bold uppercase tracking-widest text-brand-600">Features</span>
      <h2 class="mt-3 text-3xl sm:text-4xl lg:text-5xl font-black text-slate-900">Everything the barangay needs</h2>
      <p class="mt-4 text-lg text-slate-600">One role-aware portal for residents, secretaries, kagawads, the captain, tanod and admins.</p>
    </div>
    <div class="mt-14 grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
      <?php
      $features = [
        ['file-text','Document Requests','Apply for Barangay Clearance, Certificates of Residency, Indigency, and more. Track status in real time.','text-brand-700 bg-brand-50'],
        ['megaphone','Community Announcements','Get real-time updates straight from the Barangay Captain and Kagawad. Priority and pinned posts highlighted.','text-amber-700 bg-amber-50'],
        ['users-round','Local Directory','LinkedIn-style profiles where residents promote their skills and services to the community.','text-indigo-700 bg-indigo-50'],
        ['store','Business Listings','Local entrepreneurs can list their shops, services and hours — discoverable by every neighbour.','text-emerald-700 bg-emerald-50'],
        ['shield-alert','Incident Reporting','Barangay Tanod files reports with photos. Kagawad review and resolve them with full audit trail.','text-rose-700 bg-rose-50'],
        ['message-circle','Direct Messaging','Inquire about services, hire skilled residents, or follow up on requests — all inside the portal.','text-cyan-700 bg-cyan-50'],
      ];
      foreach ($features as $i => [$icon,$title,$desc,$cls]): ?>
        <article class="group relative rounded-2xl border border-slate-200 bg-white p-7 hover:border-brand-300 hover:shadow-xl hover:shadow-brand-500/10 transition-all duration-300 hover:-translate-y-1">
          <div class="absolute inset-x-0 -top-px h-px bg-gradient-to-r from-transparent via-brand-500 to-transparent opacity-0 group-hover:opacity-100 transition"></div>
          <div class="inline-flex h-12 w-12 items-center justify-center rounded-xl <?= $cls ?> text-xl">
            <i class="lucide lucide-<?= e($icon) ?>"></i>
          </div>
          <h3 class="mt-5 text-xl font-bold text-slate-900"><?= e($title) ?></h3>
          <p class="mt-2 text-slate-600 leading-relaxed"><?= e($desc) ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- HOW IT WORKS -->
<section id="how" class="py-20 lg:py-28 bg-slate-50 relative">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="text-center max-w-2xl mx-auto">
      <span class="inline-block text-xs font-bold uppercase tracking-widest text-brand-600">How it works</span>
      <h2 class="mt-3 text-3xl sm:text-4xl lg:text-5xl font-black text-slate-900">Three simple steps</h2>
      <p class="mt-4 text-lg text-slate-600">From registration to receiving your document — all online.</p>
    </div>

    <div class="mt-16 grid md:grid-cols-3 gap-6 relative">
      <!-- connecting line (desktop) -->
      <div class="hidden md:block absolute top-12 left-[15%] right-[15%] h-0.5 bg-gradient-to-r from-brand-300 via-brand-500 to-brand-300"></div>

      <?php
      $steps = [
        ['1','user-plus','Create your account','Sign up as a resident in minutes. Officials are issued accounts by the admin.'],
        ['2','file-edit','Submit your request','Fill out a digital form, upload your valid ID and proof of residency.'],
        ['3','check-circle','Get notified instantly','The Secretary reviews and approves your request. You\'ll receive a notification immediately.'],
      ];
      foreach ($steps as [$n,$icon,$title,$desc]): ?>
        <div class="relative bg-white rounded-2xl border border-slate-200 p-7 text-center shadow-sm hover:shadow-lg transition">
          <div class="mx-auto inline-flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-lg shadow-brand-500/30 relative">
            <i class="lucide lucide-<?= e($icon) ?> text-2xl"></i>
            <span class="absolute -top-2 -right-2 h-7 w-7 rounded-full bg-white border-2 border-brand-500 text-brand-700 inline-flex items-center justify-center text-xs font-extrabold"><?= $n ?></span>
          </div>
          <h3 class="mt-5 text-xl font-bold text-slate-900"><?= e($title) ?></h3>
          <p class="mt-2 text-slate-600"><?= e($desc) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ANNOUNCEMENTS PREVIEW -->
<section id="announcements" class="py-20 lg:py-28 bg-white">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4 mb-12">
      <div>
        <span class="inline-block text-xs font-bold uppercase tracking-widest text-brand-600">From the barangay hall</span>
        <h2 class="mt-3 text-3xl sm:text-4xl lg:text-5xl font-black text-slate-900">Latest announcements</h2>
        <p class="mt-3 text-slate-600 max-w-xl">Updates from the Barangay Captain and Kagawads — visible to the whole community.</p>
      </div>
      <a href="<?= url($user ? 'announcements.php' : 'login.php') ?>" class="inline-flex items-center gap-2 text-brand-700 font-semibold hover:underline">
        View all <i class="lucide lucide-arrow-right"></i>
      </a>
    </div>

    <?php if (!$latestAnn): ?>
      <div class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500">No announcements have been posted yet. Check back soon.</div>
    <?php else: ?>
      <div class="grid md:grid-cols-3 gap-6">
        <?php foreach ($latestAnn as $a):
          $palette = $a['priority'] === 'urgent' ? 'from-rose-500 to-rose-700'
                   : ($a['priority'] === 'high' ? 'from-amber-500 to-orange-600'
                                                : 'from-brand-500 to-indigo-600'); ?>
          <article class="group rounded-2xl overflow-hidden border border-slate-200 bg-white hover:shadow-xl transition">
            <?php if (!empty($a['image_path'])): ?>
              <div class="aspect-[16/9] overflow-hidden">
                <img src="<?= e(upload_url($a['image_path'])) ?>" alt="" class="w-full h-full object-cover group-hover:scale-105 transition duration-500">
              </div>
            <?php else: ?>
              <div class="aspect-[16/9] bg-gradient-to-br <?= $palette ?> flex items-center justify-center text-white">
                <i class="lucide lucide-megaphone text-6xl opacity-30"></i>
              </div>
            <?php endif; ?>
            <div class="p-6">
              <div class="flex items-center gap-2 flex-wrap mb-3">
                <?php if ($a['is_pinned']): ?>
                  <span class="text-xs font-semibold inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-brand-100 text-brand-800"><i class="lucide lucide-pin"></i> Pinned</span>
                <?php endif; ?>
                <?= status_badge($a['priority']) ?>
              </div>
              <h3 class="text-lg font-bold text-slate-900 line-clamp-2"><?= e($a['title']) ?></h3>
              <p class="mt-2 text-sm text-slate-600 line-clamp-3"><?= e($a['content']) ?></p>
              <div class="mt-4 flex items-center justify-between text-xs text-slate-500">
                <span>By <span class="font-medium text-slate-700"><?= e($a['full_name']) ?></span></span>
                <span><?= format_date($a['created_at']) ?></span>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($publicSearch !== ''): ?>
<!-- SEARCH RESULTS -->
<section id="search" class="py-16 bg-slate-50 border-y border-slate-200">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Results for "<?= e($publicSearch) ?>"</h2>
    <p class="mt-2 text-slate-600">Only approved listings are publicly visible.</p>
    <?php if (!$searchResults): ?>
      <div class="mt-6 rounded-xl border border-slate-200 bg-white p-8 text-center text-slate-500">No results found.</div>
    <?php else: ?>
      <div class="mt-6 grid md:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($searchResults as $r): ?>
          <article class="rounded-xl border border-slate-200 bg-white p-5">
            <span class="text-xs px-2 py-0.5 rounded-full bg-brand-50 text-brand-700 font-semibold uppercase"><?= e($r['kind']) ?></span>
            <h3 class="mt-2 font-bold text-slate-900"><?= e($r['title']) ?></h3>
            <p class="text-sm text-slate-600 mt-1 line-clamp-3"><?= e($r['detail']) ?></p>
            <?php if (!empty($r['category'])): ?><div class="mt-2 text-xs text-slate-500">Category: <?= e($r['category']) ?></div><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="mt-6 text-sm"><a href="<?= url('login.php') ?>" class="text-brand-700 font-semibold hover:underline">Sign in</a> to message providers and book services.</p>
  </div>
</section>
<?php endif; ?>

<!-- APPROVED SKILLS & SERVICES -->
<?php if ($approvedSkills): ?>
<section id="services" class="py-20 lg:py-24 bg-white">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4 mb-10">
      <div>
        <span class="inline-block text-xs font-bold uppercase tracking-widest text-indigo-600">Community services</span>
        <h2 class="mt-3 text-3xl sm:text-4xl font-black text-slate-900">Skilled neighbours, ready to help</h2>
        <p class="mt-3 text-slate-600 max-w-xl">Browse approved skills and services offered by our residents.</p>
      </div>
      <a href="<?= url($user ? 'directory.php' : 'login.php') ?>" class="inline-flex items-center gap-2 text-indigo-700 font-semibold hover:underline">Browse all <i class="lucide lucide-arrow-right"></i></a>
    </div>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
      <?php foreach ($approvedSkills as $s): ?>
        <article class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden hover:shadow-lg transition">
          <?php if (!empty($s['image_path'])): ?>
            <img src="<?= e(upload_url($s['image_path'])) ?>" alt="" class="h-32 w-full object-cover">
          <?php else: ?>
            <div class="h-32 bg-gradient-to-br from-indigo-100 to-indigo-300 flex items-center justify-center text-indigo-700"><i class="lucide lucide-users-round text-4xl"></i></div>
          <?php endif; ?>
          <div class="p-5">
            <div class="flex items-center gap-1 flex-wrap">
              <span class="text-xs px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 font-semibold uppercase"><?= e($s['post_type']) ?></span>
              <?php if ($s['category']): ?><span class="text-xs px-2 py-0.5 rounded-full bg-slate-100 text-slate-700"><?= e($s['category'] === 'Others' ? ($s['custom_category'] ?: 'Other') : $s['category']) ?></span><?php endif; ?>
            </div>
            <h3 class="mt-2 font-bold text-slate-900"><?= e($s['title']) ?></h3>
            <p class="mt-1 text-sm text-slate-600 line-clamp-3"><?= e($s['content']) ?></p>
            <div class="mt-3 text-xs text-slate-500"><i class="lucide lucide-user"></i> <?= e($s['author']) ?></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- APPROVED BUSINESSES -->
<?php if ($approvedBiz): ?>
<section id="businesses" class="py-20 lg:py-24 bg-slate-50">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4 mb-10">
      <div>
        <span class="inline-block text-xs font-bold uppercase tracking-widest text-amber-600">Local businesses</span>
        <h2 class="mt-3 text-3xl sm:text-4xl font-black text-slate-900">Featured businesses</h2>
        <p class="mt-3 text-slate-600 max-w-xl">Approved shops and services in the barangay.</p>
      </div>
      <a href="<?= url($user ? 'business.php' : 'login.php') ?>" class="inline-flex items-center gap-2 text-amber-700 font-semibold hover:underline">Browse all <i class="lucide lucide-arrow-right"></i></a>
    </div>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
      <?php foreach ($approvedBiz as $b): ?>
        <article class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden hover:shadow-lg transition">
          <?php if (!empty($b['image_path'])): ?>
            <img src="<?= e(upload_url($b['image_path'])) ?>" alt="" class="h-32 w-full object-cover">
          <?php else: ?>
            <div class="h-32 bg-gradient-to-br from-amber-100 to-orange-300 flex items-center justify-center text-amber-700"><i class="lucide lucide-store text-4xl"></i></div>
          <?php endif; ?>
          <div class="p-5">
            <?php if ($b['category']): ?><span class="text-xs px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-semibold uppercase"><?= e($b['category']) ?></span><?php endif; ?>
            <h3 class="mt-2 font-bold text-slate-900"><?= e($b['business_name']) ?></h3>
            <p class="mt-1 text-sm text-slate-600 line-clamp-3"><?= e($b['description']) ?></p>
            <div class="mt-3 text-xs text-slate-500"><i class="lucide lucide-user"></i> <?= e($b['owner']) ?></div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ABOUT -->
<section id="about" class="py-20 lg:py-28 bg-gradient-to-br from-slate-50 via-white to-brand-50/40">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid lg:grid-cols-2 gap-12 items-center">
    <div>
      <span class="inline-block text-xs font-bold uppercase tracking-widest text-brand-600">About PanipOne</span>
      <h2 class="mt-3 text-3xl sm:text-4xl lg:text-5xl font-black text-slate-900">Built for our community</h2>
      <p class="mt-5 text-lg text-slate-600 leading-relaxed">
        PanipOne is the official information system for Barangay Panipuan. It modernises
        the way our residents access services, while giving officials clear tools to
        manage requests, announcements, and incidents — all in one secure, professional platform.
      </p>
      <ul class="mt-6 space-y-3">
        <?php foreach ([
          ['shield-check','Secure by design — encrypted passwords, CSRF protection, role guards'],
          ['smartphone','Works beautifully on phones, tablets and desktops'],
          ['layers','Six dedicated roles: Resident, Secretary, Kagawad, Captain, Tanod, Admin'],
          ['globe','Powered by PHP and MySQL — easy to host on XAMPP or any LAMP server'],
        ] as [$icon,$text]): ?>
          <li class="flex items-start gap-3">
            <span class="mt-0.5 inline-flex h-7 w-7 items-center justify-center rounded-full bg-brand-100 text-brand-700"><i class="lucide lucide-<?= e($icon) ?>"></i></span>
            <span class="text-slate-700"><?= e($text) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <!-- Right column with imagery-style SVG -->
    <div class="relative">
      <div class="absolute -inset-6 bg-brand-200/30 blur-3xl rounded-full"></div>
      <div class="relative grid grid-cols-2 gap-4">
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-sm">
          <div class="h-32 rounded-xl bg-gradient-to-br from-brand-500 to-indigo-700 flex items-center justify-center text-white">
            <i class="lucide lucide-landmark text-5xl"></i>
          </div>
          <div class="mt-3 font-bold text-slate-900">Barangay Hall</div>
          <p class="text-sm text-slate-500 mt-1">Heart of our community services.</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-sm translate-y-6">
          <div class="h-32 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-700 flex items-center justify-center text-white">
            <i class="lucide lucide-trees text-5xl"></i>
          </div>
          <div class="mt-3 font-bold text-slate-900">Green Living</div>
          <p class="text-sm text-slate-500 mt-1">Tree-lined streets and parks.</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-sm">
          <div class="h-32 rounded-xl bg-gradient-to-br from-amber-500 to-orange-600 flex items-center justify-center text-white">
            <i class="lucide lucide-utensils text-5xl"></i>
          </div>
          <div class="mt-3 font-bold text-slate-900">Local Eateries</div>
          <p class="text-sm text-slate-500 mt-1">Discover home-grown businesses.</p>
        </div>
        <div class="rounded-2xl bg-white border border-slate-200 p-5 shadow-sm translate-y-6">
          <div class="h-32 rounded-xl bg-gradient-to-br from-rose-500 to-pink-600 flex items-center justify-center text-white">
            <i class="lucide lucide-handshake text-5xl"></i>
          </div>
          <div class="mt-3 font-bold text-slate-900">Bayanihan</div>
          <p class="text-sm text-slate-500 mt-1">Working together, every day.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- CTA -->
<section id="contact" class="py-20 lg:py-28 bg-gradient-to-br from-brand-700 via-brand-800 to-indigo-900 text-white relative overflow-hidden">
  <div class="absolute -top-32 -right-24 w-96 h-96 rounded-full bg-white/10 blur-3xl"></div>
  <div class="absolute -bottom-32 -left-24 w-[28rem] h-[28rem] rounded-full bg-indigo-400/20 blur-3xl"></div>
  <div class="relative max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
    <h2 class="text-3xl sm:text-4xl lg:text-5xl font-black">Ready to get started?</h2>
    <p class="mt-4 text-lg text-blue-100/90 max-w-2xl mx-auto">
      Join your neighbours on PanipOne — register as a resident in under a minute, or
      sign in with the account issued to you by the barangay administrator.
    </p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
      <a href="<?= url('register.php') ?>" class="inline-flex items-center gap-2 rounded-xl bg-white text-brand-700 px-7 py-3.5 font-semibold hover:bg-brand-50 shadow-lg transition-transform hover:-translate-y-0.5">
        <i class="lucide lucide-user-plus"></i> Register as resident
      </a>
      <a href="<?= url('login.php') ?>" class="inline-flex items-center gap-2 rounded-xl border border-white/30 px-7 py-3.5 font-semibold hover:bg-white/10 transition">
        <i class="lucide lucide-log-in"></i> Sign in
      </a>
    </div>

    <div class="mt-14 grid sm:grid-cols-3 gap-4 text-left max-w-3xl mx-auto">
      <div class="rounded-xl bg-white/10 backdrop-blur border border-white/10 p-5">
        <i class="lucide lucide-mail text-2xl text-blue-200"></i>
        <div class="mt-2 font-semibold">Email</div>
        <div class="text-sm text-blue-100/80">info@panipuan.gov.ph</div>
      </div>
      <div class="rounded-xl bg-white/10 backdrop-blur border border-white/10 p-5">
        <i class="lucide lucide-phone text-2xl text-blue-200"></i>
        <div class="mt-2 font-semibold">Hotline</div>
        <div class="text-sm text-blue-100/80">(046) 000-0000</div>
      </div>
      <div class="rounded-xl bg-white/10 backdrop-blur border border-white/10 p-5">
        <i class="lucide lucide-map-pin text-2xl text-blue-200"></i>
        <div class="mt-2 font-semibold">Barangay Hall</div>
        <div class="text-sm text-blue-100/80">Brgy. Panipuan, Philippines</div>
      </div>
    </div>
  </div>
</section>

<!-- FOOTER -->
<footer class="bg-slate-900 text-slate-300">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 grid md:grid-cols-4 gap-8">
    <div class="md:col-span-2">
      <div class="flex items-center gap-2.5">
        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white font-extrabold">P</span>
        <span class="font-extrabold text-lg text-white">PanipOne</span>
      </div>
      <p class="mt-4 text-sm leading-relaxed max-w-md">
        The official information portal of Barangay Panipuan — modern, secure and
        community-first. Built with PHP, MySQL, and Tailwind CSS.
      </p>
    </div>
    <div>
      <div class="font-semibold text-white">Quick links</div>
      <ul class="mt-3 space-y-2 text-sm">
        <li><a href="#features" class="hover:text-white">Features</a></li>
        <li><a href="#how" class="hover:text-white">How it works</a></li>
        <li><a href="#announcements" class="hover:text-white">Announcements</a></li>
        <li><a href="<?= url('login.php') ?>" class="hover:text-white">Sign in</a></li>
      </ul>
    </div>
    <div>
      <div class="font-semibold text-white">Get in touch</div>
      <ul class="mt-3 space-y-2 text-sm">
        <li class="flex items-center gap-2"><i class="lucide lucide-mail"></i> info@panipuan.gov.ph</li>
        <li class="flex items-center gap-2"><i class="lucide lucide-phone"></i> (046) 000-0000</li>
        <li class="flex items-center gap-2"><i class="lucide lucide-map-pin"></i> Brgy. Panipuan</li>
      </ul>
    </div>
  </div>
  <div class="border-t border-white/10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 text-sm text-slate-400 flex flex-col sm:flex-row justify-between items-center gap-3">
      <div>&copy; <?= date('Y') ?> PanipOne — Barangay Panipuan. All rights reserved.</div>
      <div>Made with <i class="lucide lucide-heart text-rose-400"></i> for our community.</div>
    </div>
  </div>
</footer>

<script>
  // Sticky nav shadow on scroll
  const nav = document.getElementById('topnav');
  window.addEventListener('scroll', () => {
    nav.classList.toggle('shadow-lg', window.scrollY > 8);
    nav.classList.toggle('shadow-brand-500/5', window.scrollY > 8);
  });
  // Mobile menu
  const btn = document.getElementById('mobMenuBtn');
  const menu = document.getElementById('mobMenu');
  btn.addEventListener('click', () => menu.classList.toggle('hidden'));
  document.querySelectorAll('#mobMenu a').forEach(a => a.addEventListener('click', () => menu.classList.add('hidden')));

  // Reveal-on-scroll
  const io = new IntersectionObserver((entries) => {
    entries.forEach(en => {
      if (en.isIntersecting) {
        en.target.classList.add('animate-fade-up');
        io.unobserve(en.target);
      }
    });
  }, { threshold: 0.1 });
  document.querySelectorAll('section h2, section p, article, .grid > div').forEach(el => io.observe(el));
</script>
</body>
</html>
