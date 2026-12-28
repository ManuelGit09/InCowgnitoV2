<?php
session_start();

// Database configuration
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'new_thesis_db';

// Create connection
$conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);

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

// Absolute paths for file operations
define('PROFILE_UPLOAD_ABSOLUTE', $_SERVER['DOCUMENT_ROOT'] . '/incowgnito/' . PROFILE_UPLOAD_PATH);
define('COW_UPLOAD_ABSOLUTE', $_SERVER['DOCUMENT_ROOT'] . '/incowgnito/' . COW_UPLOAD_PATH);
define('DOCUMENT_UPLOAD_ABSOLUTE', $_SERVER['DOCUMENT_ROOT'] . '/incowgnito/' . DOCUMENT_UPLOAD_PATH);

// Base URL for absolute links
define('BASE_URL', 'http://localhost/incowgnito/');

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>