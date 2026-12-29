<?php
/**
 * register_cow_complete.php
 * Final registration script – inserts cow data into the database.
 * Handles duplicate cow_id by retrying with a new ID.
 */

// Start output buffering to catch any unwanted output
ob_start();

// Enable error reporting for debugging (disable in production)
ini_set('display_errors', 0);
error_reporting(E_ALL);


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
// Without a breed it is a simple registration: the server PC identifies the cow later.
$simple = connectedToApp() && empty($breed);
if ($simple) {
    $missing = array_filter(['front', 'back', 'left', 'right'], fn ($v) => empty($_SESSION['cow_images'][$v]));
    if ($missing) exit(json_encode(['success' => false, 'error' => 'Add all four photos first']));
    if (in_array($_POST['cert_type'] ?? '', ['A', 'B'], true)) $_SESSION['step2_doc_type'] = $_POST['cert_type'];
    unset($_SESSION['step1_breed'], $_SESSION['step1_gender'], $_SESSION['step1_confidence'], $_SESSION['step1_descriptions'], $_SESSION['step1_detected_view'], $_SESSION['step2_full_data']);
}
if (!in_array($status, ['buy_sell', 'breeding', 'caring', 'slaughter', 'auction', 'dairy', 'other'], true) || (!$simple && (empty($cow_id) || empty($breed)))) {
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
if (empty($descriptions) && !$simple) {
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

// With the app connected, every number comes from one place, so a phone and the website never use the same one.
$connected = connectedToApp();
if ($connected) {
    require_once '../api/lib.php';
    $me = one('SELECT * FROM users WHERE id = ?', [$user_id]);
    if (!$me || $me['status'] !== 'active') exit(json_encode(['success' => false, 'error' => 'This account cannot register cows']));
    $free = fn ($id) => preg_match('/^COW-\d{4}-\d{4}$/', $id)
        && !one('SELECT 1 AS x FROM cow_registrations WHERE cow_id = ? UNION SELECT 1 FROM reserved_numbers WHERE cow_id = ?', [$id, $id]);
    if (!$free($cow_id)) $cow_id = newReference(); // bound by reference above

    // A farmer registers only their own cow. A Market Official first chose whose cow it is.
    $entered_by = $user_id;
    $owner = $me['user_type'] === 'user' ? ['self' => true] : ($_SESSION['reg_owner'] ?? null);
    if (!$owner) exit(json_encode(['success' => false, 'error' => 'Choose the owner of the cow first']));
    try {
        $paper = json_decode($ocr_results, true) ?: [];
        refuseSecondTime(array_filter(['front' => $front_image, 'back' => $back_image, 'left' => $left_image, 'right' => $right_image]), (string) ($paper['top_right_btg_number'] ?? ''),
            isset($owner['self']) ? (int) $user_id : ($owner['id'] ? (int) $owner['id'] : null), (string) ($owner['name'] ?? ''), $me['user_type'] === 'admin', 0, ['by' => $me, 'email' => $owner['email'] ?? null, 'phone' => $owner['phone'] ?? null]);
    } catch (AppError $e) { exit(json_encode(['success' => false, 'error' => $e->getMessage()])); }
    if (!isset($owner['self'])) $user_id = $owner['id']; // bound by reference; empty for a farmer without an account
    mysqli_begin_transaction($conn); // the cow and its owner are saved together, or not at all
}

// Attempt to execute, retry if duplicate key
$max_retries = 5;
$attempt = 0;
$inserted = false;

while (!$inserted && $attempt < $max_retries) {
    if ($attempt > 0) {
        // Generate a new cow_id by appending a random number
        $cow_id = $connected ? newReference() : $_POST['cow_id'] . '-' . rand(100, 999);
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
    if ($connected) {
        // New cows wait for a Market Official (approval is 'pending' by default).
        $g = ucfirst(strtolower($gender ?: ($_SESSION['step1_gender'] ?? '')));
        try {
            q('UPDATE cow_registrations SET approval = ?, entered_by = ?, gender = ?, document_image = ?, certificate_type = ?, owner_name = ?, owner_place = ?, owner_place_code = ?, owner_phone = ?, owner_email = ? WHERE cow_id = ?', [
                'pending', $entered_by, in_array($g, ['Male', 'Female']) ? $g : null, $_SESSION['document_image'] ?? null,
                ['A' => 'Type A', 'B' => 'Type B'][$_SESSION['step2_doc_type'] ?? ''] ?? null,
                $user_id ? null : $owner['name'], $owner['place'] ?? (isset($owner['self']) ? $me['place'] : null), $user_id ? null : ($owner['place_code'] ?? null), ($owner['phone'] ?? '') ?: null, ($owner['email'] ?? '') ?: null, $cow_id]);
            tellRegistered($me, $cow_id);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            error_log('Registration failed: ' . $e->getMessage());
            exit(json_encode(['success' => false, 'error' => 'The registration was not saved. Please try again.']));
        }
        unset($_SESSION['document_image'], $_SESSION['reg_owner']);
    }
    // Clear all registration-related session data
    unset($_SESSION['step1_breed'], $_SESSION['step1_gender'], $_SESSION['step1_confidence'], $_SESSION['step1_descriptions'], $_SESSION['step1_detected_view']);
    unset($_SESSION['step2_owner'], $_SESSION['step2_doc_type'], $_SESSION['step2_age'], $_SESSION['step2_full_data']);
    unset($_SESSION['cow_images'], $_SESSION['current_cow_id']);
    
    echo json_encode(['success' => true, 'cow_id' => $cow_id, 'pending' => $connected]);
} else {
    echo json_encode(['success' => false, 'error' => 'Database insert failed: ' . mysqli_stmt_error($stmt)]);
}

mysqli_stmt_close($stmt);
mysqli_close($conn);