<?php
/**
 * PanipOne — Database connection (PDO)
 *
 * Adjust the credentials below to match your local XAMPP / MySQL setup.
 */

require_once __DIR__ . '/config.php';

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'panipone';
const DB_USER = 'root';
const DB_PASS = '';
const DB_CHARSET = 'utf8mb4';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        http_response_code(500);
        echo '<h2 style="font-family:sans-serif;color:#b91c1c">Database connection failed</h2>';
        echo '<p style="font-family:sans-serif">' . htmlspecialchars($e->getMessage()) . '</p>';
        echo '<p style="font-family:sans-serif">Make sure XAMPP\'s MySQL service is running and that you have imported <code>database/panipone.sql</code> via phpMyAdmin.</p>';
        exit;
    }

    return $pdo;
}
