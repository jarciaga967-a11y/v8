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
    // Block sign-in for residents that aren't fully approved yet
    if ($row['role'] === 'resident' && ($row['account_status'] ?? 'approved') !== 'approved') {
        unset($_SESSION['user_id']);
        $_SESSION['_pending_account'] = $row;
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

/**
 * Login by EMAIL (primary) or USERNAME (admin/legacy).
 * Returns 'ok' | 'invalid' | 'pending' | 'rejected' | 'suspended'
 */
function attempt_login(string $identifier, string $password): string
{
    $identifier = trim($identifier);
    $stmt = db()->prepare(
        'SELECT * FROM users
          WHERE (email = :id OR username = :id)
          LIMIT 1'
    );
    $stmt->execute([':id' => $identifier]);
    $u = $stmt->fetch();
    if (!$u) return 'invalid';
    if (!password_verify($password, $u['password_hash'])) return 'invalid';

    if ($u['status'] !== 'active') return 'suspended';

    // Residents must complete the sequential approval workflow.
    if ($u['role'] === 'resident') {
        $st = $u['account_status'] ?? 'approved';
        if ($st === 'rejected')               return 'rejected';
        if ($st !== 'approved' && $st !== '') return 'pending';
    }

    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
            ->execute([':h' => $newHash, ':id' => $u['id']]);
    }

    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')
        ->execute([':id' => $u['id']]);

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$u['id'];
    audit_log((int)$u['id'], 'login', 'user', (int)$u['id']);
    return 'ok';
}

function logout(): void
{
    if (!empty($_SESSION['user_id'])) {
        audit_log((int)$_SESSION['user_id'], 'logout', 'user', (int)$_SESSION['user_id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Idle session timeout (30 min). Call from each page. */
function enforce_session_timeout(int $maxIdleSec = 1800): void
{
    if (!empty($_SESSION['user_id'])) {
        $last = $_SESSION['_last_seen'] ?? time();
        if ((time() - $last) > $maxIdleSec) {
            logout();
            flash('error', 'You have been signed out due to inactivity.');
            redirect('login.php');
        }
        $_SESSION['_last_seen'] = time();
    }
}
enforce_session_timeout();
