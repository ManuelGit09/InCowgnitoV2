<?php
if (session_status() === PHP_SESSION_NONE) session_start();

// Database connection
require_once __DIR__ . '/db.php';

// Check connection
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// Set timezone
date_default_timezone_set('Asia/Manila');

// Relative upload paths
define('PROFILE_UPLOAD_PATH', 'uploads/profile_pictures/');
define('COW_UPLOAD_PATH', 'uploads/cows/');
define('DOCUMENT_UPLOAD_PATH', 'uploads/documents/');

// Absolute paths for file operations. They start at this project folder, however the website was opened.
define('PROFILE_UPLOAD_ABSOLUTE', dirname(__DIR__) . '/' . PROFILE_UPLOAD_PATH);
define('COW_UPLOAD_ABSOLUTE', dirname(__DIR__) . '/' . COW_UPLOAD_PATH);
define('DOCUMENT_UPLOAD_ABSOLUTE', dirname(__DIR__) . '/' . DOCUMENT_UPLOAD_PATH);

// Base URL for absolute links
define('BASE_URL', 'http://localhost/incowgnito/');

/** True after database/migrate.php has run: approvals, app accounts and transfers exist. */
function connectedToApp(): bool
{
    global $conn;
    static $yes = null;
    return $yes ??= (bool) mysqli_num_rows(mysqli_query($conn, "SHOW COLUMNS FROM cow_registrations LIKE 'approval'"));
}
/** Address of a CSS or JS file. It changes when the file changes, so browsers load the newest one. */
function fresh(string $file): string { return $file . '?v=' . filemtime(__DIR__ . '/../' . $file); }

/** The person's photo, or their initials. Names are never sent to another website. */
function avatar(array $user, string $class, string $id = ''): string
{
    $photo = $user['profile_picture'] ?? '';
    if ($photo && strpos($photo, 'default') !== 0 && is_file(__DIR__ . '/../' . PROFILE_UPLOAD_PATH . $photo)) {
        return '<img src="' . htmlspecialchars(PROFILE_UPLOAD_PATH . $photo) . '" alt="Profile" class="' . $class . '"' . ($id ? " id=\"$id\"" : '') . '>';
    }
    $words = array_slice(preg_split('/\s+/u', trim($user['full_name']), -1, PREG_SPLIT_NO_EMPTY), 0, 2);
    return '<span class="avatar">' . htmlspecialchars(implode('', array_map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)), $words))) . '</span>';
}

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>