<?php
/**
 * PanipOne — One-time setup utility
 *
 * Run once in a browser after importing database/panipone.sql.
 * It (re)hashes the default admin password with your local PHP version.
 *
 *   http://localhost/panipone_v1/setup.php
 *
 * DELETE this file after the first successful run for security.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = db();

$hash = password_hash(DEFAULT_ADMIN_PASS, PASSWORD_DEFAULT);
$stmt = $pdo->prepare(
    'INSERT INTO users (username, password_hash, first_name, last_name, full_name, email, role, status, account_status)
     VALUES (:u, :h, :fn, :ln, :nm, :e, "admin", "active", "approved")
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), status = "active", account_status = "approved"'
);
$stmt->execute([
    ':u'  => DEFAULT_ADMIN_USER,
    ':h'  => $hash,
    ':fn' => 'System',
    ':ln' => 'Administrator',
    ':nm' => 'System Administrator',
    ':e'  => 'admin@panipone.local',
]);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>PanipOne setup</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 flex items-center justify-center p-6">
<div class="max-w-lg w-full bg-white shadow-lg rounded-2xl p-8 border border-slate-200">
    <h1 class="text-2xl font-bold text-blue-700">PanipOne setup complete</h1>
    <p class="mt-2 text-slate-600">The default administrator account is ready:</p>
    <div class="mt-4 rounded-lg bg-slate-100 p-4 font-mono text-sm">
        <div><strong>Email:</strong> admin@panipone.local</div>
        <div><strong>Username:</strong> admin</div>
        <div><strong>Password:</strong> admin123</div>
    </div>
    <p class="mt-4 text-sm text-red-600">
        For security, delete <code>setup.php</code> from your XAMPP <code>htdocs</code> folder
        before going to production.
    </p>
    <a href="<?= url('login.php') ?>" class="mt-6 inline-block rounded-lg bg-blue-600 px-5 py-2.5 text-white font-medium hover:bg-blue-700">Go to login</a>
</div>
</body>
</html>
