<?php
/**
 * Sidebar navigation — items depend on the logged-in user's role.
 */
$user = current_user();
if (!$user) return;

$role = $user['role'];
$currentPage = basename($_SERVER['PHP_SELF']);

$items = [
    ['label' => 'Dashboard',         'icon' => 'layout-dashboard',  'href' => 'dashboard.php',    'roles' => ['admin','secretary','kagawad','captain','tanod','resident']],
    ['label' => 'Announcements',     'icon' => 'megaphone',         'href' => 'announcements.php','roles' => ['admin','secretary','kagawad','captain','tanod','resident']],
    ['label' => 'Local Directory',   'icon' => 'users-round',       'href' => 'directory.php',    'roles' => ['admin','secretary','kagawad','captain','tanod','resident']],
    ['label' => 'Business Listings', 'icon' => 'store',             'href' => 'business.php',     'roles' => ['admin','secretary','kagawad','captain','tanod','resident']],
    ['label' => 'Messages',          'icon' => 'message-circle',    'href' => 'messages.php',     'roles' => ['admin','secretary','kagawad','captain','tanod','resident']],
    ['label' => 'Document Requests', 'icon' => 'file-text',         'href' => 'documents.php',    'roles' => ['admin','secretary','resident']],
    ['label' => 'Complaints & Blotter','icon' => 'scale',           'href' => 'complaints.php',   'roles' => ['admin','secretary','kagawad','captain','tanod','resident']],
    ['label' => 'Appointments',      'icon' => 'calendar-check',    'href' => 'appointments.php', 'roles' => ['admin','secretary','captain','resident']],
    ['label' => 'Incident Reports',  'icon' => 'shield-alert',      'href' => 'incidents.php',    'roles' => ['admin','kagawad','tanod','captain']],
    ['label' => 'Users & Approvals', 'icon' => 'user-cog',          'href' => 'users.php',        'roles' => ['admin','secretary','kagawad','captain']],
    ['label' => 'Analytics',         'icon' => 'bar-chart-3',       'href' => 'analytics.php',    'roles' => ['admin','captain']],
    ['label' => 'My Profile',        'icon' => 'user',              'href' => 'profile.php',      'roles' => ['admin','secretary','kagawad','captain','tanod','resident']],
];

// Unread message count for badge
$pdo = db();
$umsg = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE recipient_id = :u AND is_read = 0');
$umsg->execute([':u'=>$user['id']]);
$unreadMsgs = (int)$umsg->fetchColumn();

// Pending residents (for approver badge)
$pendingResidents = 0;
if (in_array($role, ['admin','secretary','kagawad','captain'], true)) {
    $stateFilter = $role === 'secretary' ? 'pending'
                 : ($role === 'kagawad'   ? 'secretary_approved'
                 : ($role === 'captain'   ? 'kagawad_approved' : null));
    if ($stateFilter) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role='resident' AND account_status = :s AND status='active'");
        $q->execute([':s'=>$stateFilter]);
        $pendingResidents = (int)$q->fetchColumn();
    } else {
        $pendingResidents = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='resident' AND account_status IN ('pending','secretary_approved','kagawad_approved') AND status='active'")->fetchColumn();
    }
}
?>
<aside id="sidebar" class="fixed inset-y-0 left-0 z-30 w-64 bg-gradient-to-b from-brand-800 via-brand-900 to-indigo-950 text-white transform -translate-x-full md:translate-x-0 transition-transform duration-200 ease-in-out flex flex-col shadow-2xl">
    <div class="relative h-16 flex items-center gap-2.5 px-5 border-b border-white/10 bg-dots">
        <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-white to-blue-100 text-brand-700 font-extrabold shadow-md">P</span>
        <div class="leading-tight">
            <div class="font-extrabold tracking-tight text-base"><?= e(APP_NAME) ?></div>
            <div class="text-[11px] text-blue-100/70">Barangay Panipuan</div>
        </div>
    </div>
    <nav class="flex-1 overflow-y-auto py-4 px-3 space-y-0.5">
        <?php foreach ($items as $it):
            if (!in_array($role, $it['roles'], true)) continue;
            $active = ($currentPage === $it['href']);
            $cls = $active
                ? 'bg-white text-brand-700 shadow-lg shadow-brand-900/40'
                : 'text-blue-100/90 hover:bg-white/10 hover:text-white';
            $iconCls = $active ? 'text-brand-600' : 'text-blue-200/80 group-hover:text-white';
        ?>
            <a href="<?= url($it['href']) ?>" class="group relative flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold <?= $cls ?> transition">
                <i class="lucide lucide-<?= e($it['icon']) ?> text-lg <?= $iconCls ?>"></i>
                <span class="flex-1"><?= e($it['label']) ?></span>
                <?php if ($it['href'] === 'messages.php' && $unreadMsgs > 0): ?>
                    <span class="inline-flex items-center justify-center min-w-5 h-5 px-1.5 rounded-full text-[10px] font-bold <?= $active ? 'bg-rose-600 text-white' : 'bg-rose-500 text-white' ?>"><?= $unreadMsgs ?></span>
                <?php elseif ($it['href'] === 'users.php' && $pendingResidents > 0): ?>
                    <span class="inline-flex items-center justify-center min-w-5 h-5 px-1.5 rounded-full text-[10px] font-bold bg-amber-500 text-white"><?= $pendingResidents ?></span>
                <?php elseif ($active): ?>
                    <i class="lucide lucide-chevron-right text-brand-500"></i>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="p-3 border-t border-white/10">
        <a href="<?= url('profile.php') ?>" class="block px-3 py-2 rounded-xl hover:bg-white/10 transition">
            <div class="flex items-center gap-3">
                <?php if (!empty($user['profile_image'])): ?>
                    <img src="<?= e(upload_url($user['profile_image'])) ?>" class="h-9 w-9 rounded-full object-cover" alt="">
                <?php else: ?>
                    <div class="h-9 w-9 rounded-full bg-white/20 inline-flex items-center justify-center font-bold"><?= e(strtoupper(substr($user['full_name'],0,1))) ?></div>
                <?php endif; ?>
                <div class="leading-tight min-w-0">
                    <div class="font-semibold text-white truncate text-sm"><?= e($user['full_name']) ?></div>
                    <div class="text-[11px] text-blue-100/70"><?= e(role_label($user['role'])) ?></div>
                </div>
            </div>
        </a>
        <a href="<?= url('logout.php') ?>" class="mt-2 flex items-center justify-center gap-2 px-3 py-2 rounded-xl text-sm font-semibold bg-white/10 hover:bg-rose-500/90 hover:text-white transition">
            <i class="lucide lucide-log-out"></i>
            Sign out
        </a>
    </div>
</aside>
<div id="sidebarBackdrop" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-20 hidden md:hidden"></div>
