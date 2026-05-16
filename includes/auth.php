<?php
/**
 * PanipOne — Authentication & access-control helpers
 */

require_once __DIR__ . '/functions.php';

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $user = null;
    if ($user !== null && (int)$user['id'] === (int)$_SESSION['user_id']) {
        return $user;
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $_SESSION['user_id']]);
    $row = $stmt->fetch();
    if (!$row) {
        unset($_SESSION['user_id']);
        return null;
    }
    if ($row['status'] !== 'active') {
        unset($_SESSION['user_id']);
        return null;
    }
    $user = $row;
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('error', 'Please sign in to continue.');
        redirect('login.php');
    }
    return $u;
}

function require_role(string|array $roles): array
{
    $u = require_login();
    $roles = is_array($roles) ? $roles : [$roles];
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        flash('error', 'You do not have permission to access that page.');
        redirect('dashboard.php');
    }
    return $u;
}

function attempt_login(string $username, string $password): bool
{
    $stmt = db()->prepare('SELECT * FROM users WHERE username = :u AND status = "active" LIMIT 1');
    $stmt->execute([':u' => $username]);
    $u = $stmt->fetch();
    if (!$u) return false;
    if (!password_verify($password, $u['password_hash'])) return false;
    // Re-hash if needed (e.g. algorithm upgrades)
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upd = db()->prepare('UPDATE users SET password_hash = :h WHERE id = :id');
        $upd->execute([':h' => $newHash, ':id' => $u['id']]);
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$u['id'];
    return true;
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
