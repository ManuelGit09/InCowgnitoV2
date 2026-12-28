<?php
/**
 * ajax/update_ocr.php
 * Updates ocr_results for a specific cow.
 */

session_start();
require_once '../includes/config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit;
}

$user_id = $_SESSION['user_id'];
$cow_id = $_POST['cow_id'] ?? '';
$ocr_json = $_POST['ocr_data'] ?? '';

if (empty($cow_id) || empty($ocr_json)) {
    echo json_encode(['success' => false, 'error' => 'Missing data']);
    exit;
}

// Validate JSON
json_decode($ocr_json);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode(['success' => false, 'error' => 'Invalid JSON']);
    exit;
}

if (connectedToApp()) {
    require_once '../api/lib.php';
    if (one("SELECT 1 AS x FROM cow_registrations WHERE cow_id = ? AND approval = 'approved'", [$cow_id])) {
        echo json_encode(['success' => false, 'error' => 'An approved cow cannot be changed here']);
        exit;
    }
}

$sql = "UPDATE cow_registrations SET ocr_results = ? WHERE cow_id = ? AND user_id = ?";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ssi', $ocr_json, $cow_id, $user_id);

if (mysqli_stmt_execute($stmt)) {
    error_log("OCR updated for cow_id: $cow_id by user: $user_id");
    echo json_encode(['success' => true]);
} else {
    error_log("OCR update failed: " . mysqli_error($conn));
    echo json_encode(['success' => false, 'error' => mysqli_error($conn)]);
}