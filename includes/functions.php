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
            $out .= '<div class="mb-4 rounded-lg border px-4 py-3 text-sm flash-toast ' . $cls . '" data-toast="' . e($key) . '" data-toast-message="' . e($msg) . '">' . e($msg) . '</div>';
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
/*  Validation helpers                                                        */
/* -------------------------------------------------------------------------- */

/** Normalise + validate a Philippine phone number.
 *  Accepts: 09XXXXXXXXX, +639XXXXXXXXX, 639XXXXXXXXX. Returns digits-only
 *  09XXXXXXXXX form or null when invalid. */
function valid_ph_phone(?string $raw): ?string
{
    if (!$raw) return null;
    $d = preg_replace('/[^\d+]/', '', $raw);
    if (preg_match('/^09\d{9}$/', $d)) return $d;
    if (preg_match('/^\+639\d{9}$/', $d)) return '0' . substr($d, 3);
    if (preg_match('/^639\d{9}$/', $d))   return '0' . substr($d, 2);
    return null;
}

/** Strong-password requirements: 8+ chars, upper, lower, digit, special. */
function password_problems(string $pw): array
{
    $problems = [];
    if (strlen($pw) < 8)                    $problems[] = 'Must be at least 8 characters.';
    if (!preg_match('/[A-Z]/', $pw))        $problems[] = 'Must contain an uppercase letter.';
    if (!preg_match('/[a-z]/', $pw))        $problems[] = 'Must contain a lowercase letter.';
    if (!preg_match('/\d/', $pw))           $problems[] = 'Must contain a number.';
    if (!preg_match('/[^A-Za-z0-9]/', $pw)) $problems[] = 'Must contain a special character.';
    return $problems;
}

function build_full_name(string $first, ?string $middle, string $last, ?string $suffix): string
{
    $parts = array_filter([
        trim($first),
        $middle ? trim($middle) : '',
        trim($last),
        $suffix ? trim($suffix) : '',
    ], static fn($v) => $v !== '');
    return implode(' ', $parts);
}

/* -------------------------------------------------------------------------- */
/*  Address dropdown data (Province → City → Barangay → Purok)                */
/* -------------------------------------------------------------------------- */
function address_data(): array
{
    // Hierarchical data for dependent dropdowns.  Easily extensible.
    return [
        'Pampanga' => [
            'City of San Fernando' => [
                'Panipuan' => ['Purok 1','Purok 2','Purok 3','Purok 4','Purok 5','Purok 6','Purok 7'],
                'Del Pilar' => ['Purok 1','Purok 2','Purok 3'],
                'Telabastagan' => ['Purok 1','Purok 2','Purok 3','Purok 4'],
                'San Agustin' => ['Purok 1','Purok 2','Purok 3','Purok 4','Purok 5'],
            ],
            'Mabalacat City' => [
                'Dau' => ['Purok 1','Purok 2','Purok 3','Purok 4'],
                'Mabiga' => ['Purok 1','Purok 2','Purok 3'],
            ],
        ],
        'Bulacan' => [
            'Malolos City' => [
                'Bagna' => ['Purok 1','Purok 2','Purok 3'],
                'Bulihan' => ['Purok 1','Purok 2','Purok 3'],
            ],
        ],
        'Metro Manila' => [
            'Quezon City' => [
                'Bagong Pag-asa' => ['Purok 1','Purok 2','Purok 3'],
                'Holy Spirit' => ['Purok 1','Purok 2','Purok 3','Purok 4'],
            ],
            'Manila' => [
                'Tondo' => ['Purok 1','Purok 2','Purok 3'],
                'Sta. Cruz' => ['Purok 1','Purok 2','Purok 3'],
            ],
        ],
    ];
}

/* -------------------------------------------------------------------------- */
/*  Skill / service categories (resident directory)                           */
/* -------------------------------------------------------------------------- */
function skill_categories(): array
{
    return [
        'Plumbing','Electrical Repair','Carpentry','Welding','Masonry',
        'House Cleaning','Gardening','Painting','Appliance Repair',
        'Automotive Repair','Driving Services','Delivery Services',
        'Laundry Services','Tutoring','Computer Repair','Technical Support',
        'Tailoring','Haircutting','Cooking','Photography','Others',
    ];
}

/* -------------------------------------------------------------------------- */
/*  Complaint categories                                                      */
/* -------------------------------------------------------------------------- */
function complaint_categories(): array
{
    return [
        'Noise Complaint','Physical Altercation','Property Dispute',
        'Public Disturbance','Harassment','Theft','Vandalism',
        'Domestic Concern','Community Conflict','Others',
    ];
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

    // Sniff mime type (lightweight defence)
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        $okMimes = [
            'image/jpeg','image/png','image/gif','image/webp',
            'application/pdf',
        ];
        if ($mime && !in_array($mime, $okMimes, true) && in_array($ext, ['jpg','jpeg','png','gif','webp','pdf'], true)) {
            throw new RuntimeException('Uploaded file does not match an allowed type.');
        }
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
        'pending'             => 'bg-amber-100 text-amber-800',
        'pending_review'      => 'bg-amber-100 text-amber-800',
        'secretary_approved'  => 'bg-indigo-100 text-indigo-800',
        'kagawad_approved'    => 'bg-sky-100 text-sky-800',
        'approved'            => 'bg-green-100 text-green-800',
        'declined'            => 'bg-red-100 text-red-800',
        'rejected'            => 'bg-red-100 text-red-800',
        'ready_for_pickup'    => 'bg-emerald-100 text-emerald-800',
        'claimed'             => 'bg-green-100 text-green-800',
        'new'                 => 'bg-blue-100 text-blue-800',
        'reviewed'            => 'bg-indigo-100 text-indigo-800',
        'resolved'            => 'bg-green-100 text-green-800',
        'dismissed'           => 'bg-slate-100 text-slate-700',
        'escalated'           => 'bg-rose-100 text-rose-800',
        'under_investigation' => 'bg-blue-100 text-blue-800',
        'scheduled_mediation' => 'bg-indigo-100 text-indigo-800',
        'scheduled_hearing'   => 'bg-sky-100 text-sky-800',
        'active'              => 'bg-green-100 text-green-800',
        'suspended'           => 'bg-red-100 text-red-800',
        'urgent'              => 'bg-red-100 text-red-800',
        'high'                => 'bg-amber-100 text-amber-800',
        'normal'              => 'bg-slate-100 text-slate-700',
        'completed'           => 'bg-green-100 text-green-800',
        'cancelled'           => 'bg-slate-100 text-slate-700',
        'no_show'             => 'bg-rose-100 text-rose-800',
    ];
    $cls = $map[$status] ?? 'bg-slate-100 text-slate-700';
    $label = ucwords(str_replace('_', ' ', $status));
    return '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ' . $cls . '">' . e($label) . '</span>';
}

/* -------------------------------------------------------------------------- */
/*  Notifications (in-system + email/SMS stubs)                               */
/* -------------------------------------------------------------------------- */
function notify(int $userId, string $message, string $link = '', string $channel = 'in_system'): void
{
    $stmt = db()->prepare(
        'INSERT INTO notifications (user_id, channel, message, link) VALUES (:u, :ch, :m, :l)'
    );
    $stmt->execute([':u' => $userId, ':ch' => $channel, ':m' => $message, ':l' => $link]);
}

/** Send all three channels for important transactional events. */
function notify_all_channels(int $userId, string $message, string $link = ''): void
{
    notify($userId, $message, $link, 'in_system');
    // Email + SMS rows are queued for an external worker.  Logging only inside
    // the demo environment — no real send is performed.
    notify($userId, $message, $link, 'email');
    notify($userId, $message, $link, 'sms');
}

function unread_notification_count(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :u AND is_read = 0 AND channel = "in_system"');
    $stmt->execute([':u' => $userId]);
    return (int)$stmt->fetchColumn();
}

/* -------------------------------------------------------------------------- */
/*  Audit logging                                                             */
/* -------------------------------------------------------------------------- */
function audit_log(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, $details = null): void
{
    try {
        if (is_array($details)) {
            $details = json_encode($details, JSON_UNESCAPED_UNICODE);
        }
        $stmt = db()->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address, user_agent)
             VALUES (:u, :a, :t, :i, :d, :ip, :ua)'
        );
        $stmt->execute([
            ':u'  => $userId ?: null,
            ':a'  => $action,
            ':t'  => $entityType,
            ':i'  => $entityId,
            ':d'  => $details,
            ':ip' => substr($_SERVER['REMOTE_ADDR']      ?? '', 0, 45),
            ':ua' => substr($_SERVER['HTTP_USER_AGENT']  ?? '', 0, 255),
        ]);
    } catch (Throwable $e) {
        // never let logging break a user action
    }
}

/* -------------------------------------------------------------------------- */
/*  Sequential approval helpers                                               */
/*                                                                            */
/*  Used for resident accounts, directory posts, business listings.  The flow:*/
/*    pending → secretary_approved → kagawad_approved → approved              */
/* -------------------------------------------------------------------------- */
function next_approval_state(string $current, string $approverRole): ?string
{
    if ($approverRole === 'admin') return 'approved'; // admin shortcut
    if ($current === 'pending'              && $approverRole === 'secretary') return 'secretary_approved';
    if ($current === 'secretary_approved'   && $approverRole === 'kagawad')   return 'kagawad_approved';
    if ($current === 'kagawad_approved'     && $approverRole === 'captain')   return 'approved';
    return null;
}

function approval_progress_label(string $status): string
{
    return [
        'pending'             => 'Awaiting Secretary',
        'secretary_approved'  => 'Awaiting Kagawad',
        'kagawad_approved'    => 'Awaiting Captain',
        'approved'            => 'Fully Approved',
        'rejected'            => 'Rejected',
    ][$status] ?? ucfirst($status);
}

/* -------------------------------------------------------------------------- */
/*  Misc                                                                      */
/* -------------------------------------------------------------------------- */
function gen_code(string $prefix = 'BRG', int $randLen = 6): string
{
    return strtoupper($prefix) . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(max(2, (int)ceil($randLen / 2)))));
}
