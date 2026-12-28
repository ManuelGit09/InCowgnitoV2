<?php
/**
 * register_cow_complete.php
 * Final registration script – inserts cow data into the database.
 * Handles duplicate cow_id by retrying with a new ID.
 */

// Start output buffering to catch any unwanted output
ob_start();

// Enable error reporting for debugging (disable in production)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

// Correct path to config.php (one level up from ajax folder)
require_once '../includes/config.php';

// Clear any output from the include
ob_end_clean();

// Set content type to JSON
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit;
}

$user_id = $_SESSION['user_id'];
$cow_id = $_POST['cow_id'] ?? '';
$breed = $_POST['breed'] ?? '';
$gender = $_POST['gender'] ?? '';
$status = $_POST['status'] ?? '';
$other_status = $_POST['other_status'] ?? '';
$notes = $_POST['notes'] ?? '';

// Basic validation
if (empty($cow_id) || empty($breed) || empty($status)) {
    echo json_encode(['success' => false, 'error' => 'Missing required fields']);
    exit;
}

// Build additional_notes
$additional = "Selected Status: $status\n";
if ($status == 'other' && !empty($other_status)) {
    $additional .= "Other Status Details: $other_status\n";
}
if (!empty($notes)) {
    $additional .= "User Notes: $notes\n";
}

// Prepare AI description (simple breed/gender)
$ai_description = json_encode([
    'breed' => $_SESSION['step1_breed'] ?? '',
    'gender' => $_SESSION['step1_gender'] ?? '',
    'confidence' => $_SESSION['step1_confidence'] ?? 0
]);

// Detailed AI results (per-view descriptions)
$descriptions = $_SESSION['step1_descriptions'] ?? [];
if (empty($descriptions)) {
    error_log("Warning: step1_descriptions is empty for cow_id: $cow_id");
    // Optionally, you could try to reconstruct from something else here
}
$ai_results = json_encode([
    'breed' => $_SESSION['step1_breed'] ?? '',
    'gender' => $_SESSION['step1_gender'] ?? '',
    'confidence' => $_SESSION['step1_confidence'] ?? 0,
    'descriptions' => $descriptions,
    'detected_view' => $_SESSION['step1_detected_view'] ?? ''
]);

// OCR results
$ocr_results = $_SESSION['step2_full_data'] ?? '{}';

// Image filenames from session
$front_image = $_SESSION['cow_images']['front'] ?? null;
$back_image = $_SESSION['cow_images']['back'] ?? null;
$left_image = $_SESSION['cow_images']['left'] ?? null;
$right_image = $_SESSION['cow_images']['right'] ?? null;

// Prepare the SQL statement
$sql = "INSERT INTO cow_registrations 
        (cow_id, user_id, cow_breed, ai_description, ai_results, ocr_results, additional_notes, status, record_status, front_image, back_image, left_image, right_image, registered_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?, NOW())";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    echo json_encode(['success' => false, 'error' => 'Database prepare failed: ' . mysqli_error($conn)]);
    exit;
}

// Bind parameters (13 placeholders)
mysqli_stmt_bind_param($stmt, 'sissssssssss', 
    $cow_id,
    $user_id,
    $breed,
    $ai_description,
    $ai_results,
    $ocr_results,
    $additional,
    $status,
    $front_image,
    $back_image,
    $left_image,
    $right_image
);

// Attempt to execute, retry if duplicate key
$max_retries = 5;
$attempt = 0;
$inserted = false;

while (!$inserted && $attempt < $max_retries) {
    if ($attempt > 0) {
        // Generate a new cow_id by appending a random number
        $cow_id = $_POST['cow_id'] . '-' . rand(100, 999);
        // Re-bind the new cow_id
        mysqli_stmt_bind_param($stmt, 'sissssssssss', 
            $cow_id,
            $user_id,
            $breed,
            $ai_description,
            $ai_results,
            $ocr_results,
            $additional,
            $status,
            $front_image,
            $back_image,
            $left_image,
            $right_image
        );
    }
    
    if (mysqli_stmt_execute($stmt)) {
        $inserted = true;
        break;
    } else {
        $error = mysqli_stmt_error($stmt);
        if (strpos($error, 'Duplicate entry') !== false) {
            $attempt++;
            // Log duplicate attempt
            error_log("Duplicate cow_id $cow_id, retry $attempt");
        } else {
            break;
        }
    }
}

if ($inserted) {
    // Clear all registration-related session data
    unset($_SESSION['step1_breed'], $_SESSION['step1_gender'], $_SESSION['step1_confidence'], $_SESSION['step1_descriptions'], $_SESSION['step1_detected_view']);
    unset($_SESSION['step2_owner'], $_SESSION['step2_doc_type'], $_SESSION['step2_age'], $_SESSION['step2_full_data']);
    unset($_SESSION['cow_images'], $_SESSION['current_cow_id']);
    
    echo json_encode(['success' => true, 'cow_id' => $cow_id]);
} else {
    echo json_encode(['success' => false, 'error' => 'Database insert failed: ' . mysqli_stmt_error($stmt)]);
}

mysqli_stmt_close($stmt);
mysqli_close($conn);