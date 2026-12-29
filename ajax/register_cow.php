<?php
require_once '../includes/config.php';

// Set header to return JSON
header('Content-Type: application/json');

// Check if user is logged in
if(!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

// Check if it's a POST request
if($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['full_name'] ?? 'Unknown';

// Get POST data
$breed = isset($_POST['breed']) ? mysqli_real_escape_string($conn, trim($_POST['breed'])) : '';
$gender = isset($_POST['gender']) ? mysqli_real_escape_string($conn, trim($_POST['gender'])) : '';
$age = isset($_POST['age']) ? mysqli_real_escape_string($conn, trim($_POST['age'])) : '';
$weight = isset($_POST['weight']) ? mysqli_real_escape_string($conn, trim($_POST['weight'])) : '';
$health_status = isset($_POST['health_status']) ? mysqli_real_escape_string($conn, trim($_POST['health_status'])) : 'Healthy';
$status = isset($_POST['status']) ? mysqli_real_escape_string($conn, trim($_POST['status'])) : '';
$other_status = isset($_POST['other_status']) ? mysqli_real_escape_string($conn, trim($_POST['other_status'])) : '';
$notes = isset($_POST['notes']) ? mysqli_real_escape_string($conn, trim($_POST['notes'])) : '';
$cow_id = isset($_POST['cow_id']) ? mysqli_real_escape_string($conn, trim($_POST['cow_id'])) : '';

// Get images from session
$step1_images = $_SESSION['step1_images'] ?? [];
$step2_images = $_SESSION['step2_images'] ?? [];
$extracted_text = $_SESSION['extracted_text'] ?? '';

// Debug log
error_log("Registration attempt - User: $user_id, Cow: $cow_id");
error_log("Step1 images count: " . count($step1_images));
error_log("Step2 images count: " . count($step2_images));
error_log("Extracted text length: " . strlen($extracted_text));

// Validate required fields
if(empty($breed) || empty($gender) || empty($status) || empty($cow_id)) {
    echo json_encode([
        'success' => false, 
        'error' => 'Missing required fields',
        'debug' => [
            'breed' => empty($breed),
            'gender' => empty($gender),
            'status' => empty($status),
            'cow_id' => empty($cow_id)
        ]
    ]);
    exit();
}

// Extract individual view images for database columns
$front_image = '';
$left_image = '';
$right_image = '';
$back_image = '';

if (!empty($step1_images)) {
    foreach ($step1_images as $view => $img_data) {
        $image_url = is_array($img_data) ? ($img_data['url'] ?? '') : $img_data;
        $image_url = ltrim($image_url, '/');
        
        switch(strtolower($view)) {
            case 'front':
                $front_image = $image_url;
                break;
            case 'left':
                $left_image = $image_url;
                break;
            case 'right':
                $right_image = $image_url;
                break;
            case 'back':
                $back_image = $image_url;
                break;
        }
    }
}

// Get document image for OCR
$document_image = '';
if (!empty($step2_images) && is_array($step2_images)) {
    $first_doc = reset($step2_images);
    $document_image = is_array($first_doc) ? ($first_doc['url'] ?? '') : $first_doc;
    $document_image = ltrim($document_image, '/');
}

// Parse extracted text into structured data
$ocr_fields = [
    'document_type' => 'Ownership Certificate',
    'btg_number' => 'N/A',
    'transaction_date' => 'N/A',
    'owner_name' => $user_name,
    'owner_address' => 'N/A',
    'animal_type' => $breed,
    'animal_sex' => $gender,
    'animal_age' => $age,
    'municipality_brand' => 'N/A',
    'owner_brand' => 'N/A'
];

// Try to parse extracted text if it exists
if (!empty($extracted_text)) {
    // Parse the formatted text from your OCR
    $lines = explode("\n", $extracted_text);
    foreach ($lines as $line) {
        $line = trim($line);
        if (strpos($line, 'Document Type:') !== false) {
            $ocr_fields['document_type'] = trim(str_replace('Document Type:', '', $line));
        } elseif (strpos($line, 'BTG Number:') !== false) {
            $ocr_fields['btg_number'] = trim(str_replace('BTG Number:', '', $line));
        } elseif (strpos($line, 'Transaction Date:') !== false) {
            $ocr_fields['transaction_date'] = trim(str_replace('Transaction Date:', '', $line));
        } elseif (strpos($line, 'Owner Name:') !== false) {
            $ocr_fields['owner_name'] = trim(str_replace('Owner Name:', '', $line));
        } elseif (strpos($line, 'Owner Address:') !== false) {
            $ocr_fields['owner_address'] = trim(str_replace('Owner Address:', '', $line));
        } elseif (strpos($line, 'Animal Type:') !== false) {
            $ocr_fields['animal_type'] = trim(str_replace('Animal Type:', '', $line));
        } elseif (strpos($line, 'Animal Sex:') !== false) {
            $ocr_fields['animal_sex'] = trim(str_replace('Animal Sex:', '', $line));
        } elseif (strpos($line, 'Animal Age:') !== false) {
            $ocr_fields['animal_age'] = trim(str_replace('Animal Age:', '', $line));
        } elseif (strpos($line, 'Municipality Brand:') !== false) {
            $ocr_fields['municipality_brand'] = trim(str_replace('Municipality Brand:', '', $line));
        } elseif (strpos($line, 'Owner Brand:') !== false) {
            $ocr_fields['owner_brand'] = trim(str_replace('Owner Brand:', '', $line));
        }
    }
}

// Build AI description with images
$ai_data = [
    'breed' => $breed,
    'gender' => $gender,
    'age' => $age,
    'weight' => $weight,
    'health_status' => $health_status,
    'images' => $step1_images,
    'analysis_date' => date('Y-m-d H:i:s')
];
$ai_description = json_encode($ai_data);

// Build OCR data with all fields
$ocr_data = json_encode([
    'document_type' => $ocr_fields['document_type'],
    'btg_number' => $ocr_fields['btg_number'],
    'transaction_date' => $ocr_fields['transaction_date'],
    'owner_name' => $ocr_fields['owner_name'],
    'owner_address' => $ocr_fields['owner_address'],
    'animal_type' => $ocr_fields['animal_type'],
    'animal_sex' => $ocr_fields['animal_sex'],
    'animal_age' => $ocr_fields['animal_age'],
    'municipality_brand' => $ocr_fields['municipality_brand'],
    'owner_brand' => $ocr_fields['owner_brand'],
    'images' => $step2_images,
    'extraction_date' => date('Y-m-d H:i:s'),
    'raw_text' => $extracted_text
]);

// Build additional notes with formatted OCR data
$additional_notes = "Selected Status: $status\n";
if($status === 'other' && !empty($other_status)) {
    $additional_notes .= "Other Status Details: $other_status\n";
}
if(!empty($notes)) {
    $additional_notes .= "User Notes: $notes\n";
}
$additional_notes .= "OCR Data: " . json_encode($ocr_fields, JSON_PRETTY_PRINT) . "\n";

// Format extracted text nicely for display
$formatted_extracted = "============================================================\n";
$formatted_extracted .= "🔍 SCANNED DOCUMENT - " . strtoupper($ocr_fields['document_type']) . "\n";
$formatted_extracted .= "============================================================\n";
$formatted_extracted .= "BTG Number: " . $ocr_fields['btg_number'] . "\n";
$formatted_extracted .= "Transaction Date: " . $ocr_fields['transaction_date'] . "\n";
$formatted_extracted .= "Owner Name: " . $ocr_fields['owner_name'] . "\n";
$formatted_extracted .= "Owner Address: " . $ocr_fields['owner_address'] . "\n";
$formatted_extracted .= "Animal Type: " . $ocr_fields['animal_type'] . "\n";
$formatted_extracted .= "Animal Sex: " . $ocr_fields['animal_sex'] . "\n";
$formatted_extracted .= "Animal Age: " . $ocr_fields['animal_age'] . "\n";
$formatted_extracted .= "Municipality Brand: " . $ocr_fields['municipality_brand'] . "\n";
$formatted_extracted .= "Owner Brand: " . $ocr_fields['owner_brand'] . "\n";
$formatted_extracted .= "============================================================\n";

if (connectedToApp()) {
    exit(json_encode(['success' => false, 'error' => 'This page is no longer used. Open Register again.'])); // it skipped the checks and the history
    require_once '../api/lib.php';
    if (one("SELECT 1 AS x FROM cow_registrations WHERE cow_id = ? AND approval = 'approved'", [$cow_id])) {
        echo json_encode(['success' => false, 'error' => 'An approved cow cannot be changed here']);
        exit;
    }
}

// First check if this cow_id already exists
$check_sql = "SELECT id FROM cow_registrations WHERE cow_id = '$cow_id'";
$check_result = mysqli_query($conn, $check_sql);

if (mysqli_num_rows($check_result) > 0) {
    // Update existing record
    $update_sql = "UPDATE cow_registrations SET 
                   cow_breed = '$breed',
                   ai_description = '$ai_description',
                   additional_notes = '$additional_notes',
                   front_image = '$front_image',
                   left_image = '$left_image',
                   right_image = '$right_image',
                   back_image = '$back_image',
                   document_image = '$document_image',
                   extracted_text = '$formatted_extracted',
                   registered_at = NOW()
                   WHERE cow_id = '$cow_id' AND user_id = '$user_id'";
    
    if(mysqli_query($conn, $update_sql)) {
        // Clear session images
        unset($_SESSION['step1_images']);
        unset($_SESSION['step2_images']);
        unset($_SESSION['extracted_text']);
        
        echo json_encode([
            'success' => true,
            'cow_id' => $cow_id,
            'message' => 'Cow updated successfully',
            'images_saved' => [
                'front' => !empty($front_image),
                'left' => !empty($left_image),
                'right' => !empty($right_image),
                'back' => !empty($back_image),
                'document' => !empty($document_image)
            ],
            'ocr_fields' => $ocr_fields
        ]);
    } else {
        echo json_encode([
            'success' => false, 
            'error' => 'Database error: ' . mysqli_error($conn)
        ]);
    }
} else {
    // Insert new record
    $insert_sql = "INSERT INTO cow_registrations (
        user_id, cow_id, cow_name, cow_breed, ai_description, additional_notes,
        front_image, left_image, right_image, back_image, document_image, extracted_text,
        status, registered_at
    ) VALUES (
        '$user_id', '$cow_id', '$breed', '$breed', '$ai_description', '$additional_notes',
        '$front_image', '$left_image', '$right_image', '$back_image', '$document_image', '$formatted_extracted',
        'pending', NOW()
    )";
    
    if(mysqli_query($conn, $insert_sql)) {
        $new_id = mysqli_insert_id($conn);
        
        // Add to ownership history
        $history_sql = "INSERT INTO ownership_history 
                       (cow_registration_id, user_id, owner_name, transfer_type, start_date, is_current) 
                       VALUES ('$new_id', '$user_id', '$user_name', 'initial_registration', NOW(), 1)";
        mysqli_query($conn, $history_sql);
        
        // Clear session images
        unset($_SESSION['step1_images']);
        unset($_SESSION['step2_images']);
        unset($_SESSION['extracted_text']);
        
        echo json_encode([
            'success' => true,
            'cow_id' => $cow_id,
            'id' => $new_id,
            'message' => 'Cow registered successfully',
            'images_saved' => [
                'front' => !empty($front_image),
                'left' => !empty($left_image),
                'right' => !empty($right_image),
                'back' => !empty($back_image),
                'document' => !empty($document_image)
            ],
            'ocr_fields' => $ocr_fields
        ]);
    } else {
        echo json_encode([
            'success' => false, 
            'error' => 'Database error: ' . mysqli_error($conn)
        ]);
    }
}
?>