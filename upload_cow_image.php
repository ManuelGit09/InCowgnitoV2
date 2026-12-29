<?php
/**
 * upload_cow_image.php
 * Handles uploading cow images from Step 1.
 * Returns JSON response with only the filename.
 */

// Start output buffering to catch any unwanted output
ob_start();

// Enable error reporting for debugging (remove in production)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

// Include database configuration
require_once 'includes/config.php';

// Clear any output from the include
ob_end_clean();

// Set content type to JSON
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Define upload path (adjust if your config doesn't define it)
if (!defined('COW_UPLOAD_PATH')) {
    define('COW_UPLOAD_PATH', 'uploads/cows/');
}

$response = ['success' => false];

// "Remove all photos": the next registration starts without photos
if (isset($_POST['clear'])) {
    unset($_SESSION['cow_images']);
    echo json_encode(['success' => true]);
    exit;
}

// Check if file and view are present
if (!isset($_FILES['image']) || !isset($_POST['view'])) {
    $response['error'] = 'Missing image or view parameter';
    echo json_encode($response);
    exit;
}

$user_id = $_SESSION['user_id'];
$view = $_POST['view'];
$file = $_FILES['image'];

// Validate view
$allowed_views = ['front', 'back', 'left', 'right'];
if (!in_array($view, $allowed_views)) {
    $response['error'] = 'Invalid view';
    echo json_encode($response);
    exit;
}

// Validate file type
$allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
if (!in_array($file['type'], $allowed_types)) {
    $response['error'] = 'Invalid file type. Only JPG, PNG, and GIF are allowed.';
    echo json_encode($response);
    exit;
}

// Validate file size (max 5MB)
$max_size = 5 * 1024 * 1024;
if ($file['size'] > $max_size) {
    $response['error'] = 'File size exceeds 5 MB.';
    echo json_encode($response);
    exit;
}

// Use absolute path for saving (from config)
$upload_dir = COW_UPLOAD_ABSOLUTE;  // defined in config.php
if (!file_exists($upload_dir)) {
    if (!mkdir($upload_dir, 0755, true)) {
        $response['error'] = 'Failed to create upload directory. Check permissions.';
        echo json_encode($response);
        exit;
    }
} elseif (!is_writable($upload_dir)) {
    $response['error'] = 'Upload directory is not writable. Check permissions.';
    echo json_encode($response);
    exit;
}

$extension = pathinfo($file['name'], PATHINFO_EXTENSION);
$filename = "user_{$user_id}_{$view}_" . time() . '.' . $extension;
$destination = $upload_dir . $filename;

if (move_uploaded_file($file['tmp_name'], $destination)) {
    // Store ONLY the filename in session (no path)
    if (!isset($_SESSION['cow_images'])) {
        $_SESSION['cow_images'] = [];
    }
    $_SESSION['cow_images'][$view] = $filename;   // <-- only the filename

    $response['success'] = true;
    $response['filename'] = $filename;             // return just the filename
    error_log("Image uploaded successfully: $destination");
} else {
    $response['error'] = 'Failed to move uploaded file. Check directory permissions.';
    error_log("Upload failed: " . print_r(error_get_last(), true));
}

echo json_encode($response);