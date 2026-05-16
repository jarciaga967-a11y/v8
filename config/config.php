<?php
/**
 * PanipOne — Global configuration
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Force strict error reporting during development
error_reporting(E_ALL);
ini_set('display_errors', '1');

// Base paths and URLs
define('APP_NAME', 'PanipOne');
define('APP_TAGLINE', 'Barangay Panipuan Information System');
define('APP_ROOT', dirname(__DIR__));
define('UPLOAD_DIR', APP_ROOT . DIRECTORY_SEPARATOR . 'uploads');

// Determine BASE_URL automatically (works under XAMPP localhost subfolder)
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
// If we are inside /pages/<role>/ or /actions/, climb out
$scriptDir = preg_replace('#/(pages|actions)(/[^/]+)?$#', '', $scriptDir);
define('BASE_URL', rtrim($scriptDir, '/') ?: '/');

// Allowed file uploads
define('ALLOWED_IMG', ['jpg','jpeg','png','gif','webp']);
define('ALLOWED_DOC', ['jpg','jpeg','png','pdf','webp']);
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB

// Default Admin credentials (only used by setup.php for first-time hash repair)
define('DEFAULT_ADMIN_USER', 'admin');
define('DEFAULT_ADMIN_PASS', 'admin123');
