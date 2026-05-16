<?php
/**
 * PanipOne — Helper functions
 */

require_once __DIR__ . '/../config/database.php';

/* -------------------------------------------------------------------------- */
/*  Output helpers                                                            */
/* -------------------------------------------------------------------------- */
function e(?string $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    $base = rtrim(BASE_URL, '/');
    $path = '/' . ltrim($path, '/');
    return $base . $path;
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function upload_url(string $relativePath): string
{
    return url('uploads/' . ltrim($relativePath, '/'));
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/* -------------------------------------------------------------------------- */
/*  Flash messages                                                            */
/* -------------------------------------------------------------------------- */
function flash(string $key, ?string $message = null)
{
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }
    if (isset($_SESSION['_flash'][$key])) {
        $val = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        return $val;
    }
    return null;
}

function render_flash(): string
{
    $out = '';
    foreach (['success' => 'bg-green-50 text-green-800 border-green-200',
              'error'   => 'bg-red-50 text-red-800 border-red-200',
              'info'    => 'bg-blue-50 text-blue-800 border-blue-200'] as $key => $cls) {
        $msg = flash($key);
        if ($msg) {
            $out .= '<div class="mb-4 rounded-lg border px-4 py-3 text-sm ' . $cls . '">' . e($msg) . '</div>';
        }
    }
    return $out;
}

/* -------------------------------------------------------------------------- */
/*  CSRF                                                                      */
/* -------------------------------------------------------------------------- */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!hash_equals($_SESSION['_csrf'] ?? '', $token)) {
        http_response_code(419);
        die('Invalid CSRF token. Please go back and try again.');
    }
}

/* -------------------------------------------------------------------------- */
/*  Uploads                                                                   */
/* -------------------------------------------------------------------------- */
/**
 * Safely store an uploaded file.
 *
 * @return string|null Relative path under uploads/, or null if no file uploaded.
 * @throws RuntimeException on validation failure.
 */
function handle_upload(string $inputName, string $subfolder, array $allowedExt = ALLOWED_IMG): ?string
{
    if (!isset($_FILES[$inputName]) || $_FILES[$inputName]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$inputName];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload error code ' . $file['error']);
    }
    if ($file['size'] > MAX_UPLOAD_BYTES) {
        throw new RuntimeException('File exceeds the 5MB limit.');
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        throw new RuntimeException('File type not allowed. Allowed: ' . implode(', ', $allowedExt));
    }

    $targetDir = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . trim($subfolder, '/\\');
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
    }

    $filename = bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
    $dest = $targetDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Could not store the uploaded file.');
    }

    return trim($subfolder, '/\\') . '/' . $filename;
}

/* -------------------------------------------------------------------------- */
/*  Formatting helpers                                                        */
/* -------------------------------------------------------------------------- */
function format_dt(?string $dt): string
{
    if (!$dt) return '';
    $t = strtotime($dt);
    return $t ? date('M j, Y g:i A', $t) : e($dt);
}

function format_date(?string $dt): string
{
    if (!$dt) return '';
    $t = strtotime($dt);
    return $t ? date('M j, Y', $t) : e($dt);
}

function role_label(string $role): string
{
    return [
        'admin'     => 'Administrator',
        'secretary' => 'Barangay Secretary',
        'kagawad'   => 'Barangay Kagawad',
        'captain'   => 'Barangay Captain',
        'tanod'     => 'Barangay Tanod',
        'resident'  => 'Resident',
    ][$role] ?? ucfirst($role);
}

function status_badge(string $status): string
{
    $map = [
        'pending'   => 'bg-amber-100 text-amber-800',
        'approved'  => 'bg-green-100 text-green-800',
        'declined'  => 'bg-red-100 text-red-800',
        'new'       => 'bg-blue-100 text-blue-800',
        'reviewed'  => 'bg-indigo-100 text-indigo-800',
        'resolved'  => 'bg-green-100 text-green-800',
        'active'    => 'bg-green-100 text-green-800',
        'suspended' => 'bg-red-100 text-red-800',
        'urgent'    => 'bg-red-100 text-red-800',
        'high'      => 'bg-amber-100 text-amber-800',
        'normal'    => 'bg-slate-100 text-slate-700',
    ];
    $cls = $map[$status] ?? 'bg-slate-100 text-slate-700';
    return '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ' . $cls . '">' . e(ucfirst($status)) . '</span>';
}

/* -------------------------------------------------------------------------- */
/*  Notifications                                                             */
/* -------------------------------------------------------------------------- */
function notify(int $userId, string $message, string $link = ''): void
{
    $stmt = db()->prepare(
        'INSERT INTO notifications (user_id, message, link) VALUES (:u, :m, :l)'
    );
    $stmt->execute([':u' => $userId, ':m' => $message, ':l' => $link]);
}

function unread_notification_count(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :u AND is_read = 0');
    $stmt->execute([':u' => $userId]);
    return (int)$stmt->fetchColumn();
}
