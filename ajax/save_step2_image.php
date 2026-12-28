<?php
session_start();
require_once '../includes/config.php';

header('Content-Type: application/json');

if(!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$doc_type = $_POST['doc_type'] ?? 'A';
$extracted_text = $_POST['extracted_text'] ?? '';

// Check if file was uploaded
if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $uploaded_file = $_FILES['image']['tmp_name'];
    $image_data = file_get_contents($uploaded_file);
    $image_base64 = 'data:image/jpeg;base64,' . base64_encode($image_data);
} else {
    $image_base64 = $_POST['image'] ?? '';
}

if(empty($image_base64)) {
    echo json_encode(['success' => false, 'error' => 'No image provided']);
    exit();
}

// Initialize session array if not exists
if(!isset($_SESSION['step2_images'])) {
    $_SESSION['step2_images'] = [];
}

// Store extracted text in session
if (!empty($extracted_text)) {
    $_SESSION['extracted_text'] = $extracted_text;
}

// Create directory if not exists
$upload_dir = '../uploads/ocr_extractions/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Save the image to permanent storage
$filename = 'ocr_' . time() . '_' . uniqid() . '.jpg';
$filepath = $upload_dir . $filename;

// Decode and save image
$image_data = base64_decode(preg_replace('#^data:image/\w+;base64,#i', '', $image_base64));
$bytes_written = file_put_contents($filepath, $image_data);

if ($bytes_written === false) {
    echo json_encode(['success' => false, 'error' => 'Failed to save image']);
    exit();
}

// Use relative path without leading slash
$image_url = 'uploads/ocr_extractions/' . $filename;

// Save to session
$_SESSION['step2_images'][] = [
    'url' => $image_url,
    'doc_type' => $doc_type,
    'timestamp' => time()
];

echo json_encode([
    'success' => true,
    'url' => $image_url,
    'message' => 'Document uploaded successfully',
    'session_count' => count($_SESSION['step2_images']),
    'has_text' => !empty($extracted_text)
]);
?>