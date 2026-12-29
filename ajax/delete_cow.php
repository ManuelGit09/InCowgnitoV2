<?php
// Turn off error display to prevent HTML output
ini_set('display_errors', 0);
error_reporting(E_ALL);

session_start();
require_once '../includes/config.php';

// Set JSON header
header('Content-Type: application/json');

// Error handler to catch any PHP errors
function handleError($errno, $errstr, $errfile, $errline) {
    echo json_encode([
        'success' => false,
        'error' => "PHP Error: $errstr in $errfile line $errline"
    ]);
    exit;
}
set_error_handler('handleError');

// Check login
if(!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = mysqli_real_escape_string($conn, $_SESSION['full_name'] ?? 'Unknown');

// Get POST data
$input_id = isset($_POST['cow_id']) ? trim($_POST['cow_id']) : '';
$action = isset($_POST['action']) ? trim($_POST['action']) : 'delete';

// Validate
if(empty($input_id)) {
    echo json_encode(['success' => false, 'error' => 'Cow ID is required']);
    exit();
}

// Validate action
$valid_actions = ['delete', 'inactive', 'restore', 'permanent_delete'];
if(!in_array($action, $valid_actions)) {
    echo json_encode(['success' => false, 'error' => 'Invalid action']);
    exit();
}

// Check database connection
if (!$conn) {
    echo json_encode(['success' => false, 'error' => 'Database connection failed']);
    exit();
}

// Escape values
$user_id_esc = mysqli_real_escape_string($conn, $user_id);
$input_id_esc = mysqli_real_escape_string($conn, $input_id);

// Try to find the cow - check if input is numeric (database ID) or string (cow_id)
if(is_numeric($input_id)) {
    // It's a database ID
    $check_sql = "SELECT id, cow_id, record_status FROM cow_registrations WHERE id = '$input_id_esc' AND user_id = '$user_id_esc'";
} else {
    // It's a cow_id (COW-2026-XXXX format)
    $check_sql = "SELECT id, cow_id, record_status FROM cow_registrations WHERE cow_id = '$input_id_esc' AND user_id = '$user_id_esc'";
}

$check_result = mysqli_query($conn, $check_sql);

if(!$check_result) {
    echo json_encode(['success' => false, 'error' => 'Database query failed: ' . mysqli_error($conn)]);
    exit();
}

if(mysqli_num_rows($check_result) == 0) {
    echo json_encode(['success' => false, 'error' => 'Cow not found or you do not have permission']);
    exit();
}

$cow = mysqli_fetch_assoc($check_result);
$cow_registration_id = $cow['id'];
$cow_display_id = $cow['cow_id'];
$current_status = $cow['record_status'] ?? 'active';

// The same rules as in the app
if (connectedToApp()) {
    require_once '../api/lib.php';
    $rules = one('SELECT id, approval FROM cow_registrations WHERE id = ?', [$cow_registration_id]);
    $problem = null;
    if ($rules['approval'] !== 'approved' && $action !== 'permanent_delete') $problem = 'This cow is not approved yet. You can only withdraw it.';
    elseif ($action !== 'restore' && openTransfer($rules)) $problem = 'Cancel the transfer first';
    if ($problem) {
        echo json_encode(['success' => false, 'error' => $problem]);
        exit();
    }
    $actor = one('SELECT * FROM users WHERE id = ?', [$user_id]);
    $done = fn (string $what, string $old, string $new) => logAction($actor, 'cow', $what, $cow_display_id, $actor['full_name'], ['Record' => [$old, $new]]);
    if ($action !== 'restore') q('UPDATE listings SET active = 0 WHERE cow_registration_id = ?', [$cow_registration_id]);
}

// Perform action based on $action
switch($action) {
    case 'delete':
    case 'inactive':
        $new_status = 'inactive';
        $message = "Cow moved to inactive successfully";
        $history_note = "Cow marked as inactive";
        break;
        
    case 'restore':
        $new_status = 'active';
        $message = "Cow restored successfully";
        $history_note = "Cow restored to active";
        break;
        
    case 'permanent_delete':
        // Permanently delete
        $delete_sql = "DELETE FROM cow_registrations WHERE id = '$cow_registration_id' AND user_id = '$user_id_esc'";
        if(mysqli_query($conn, $delete_sql)) {
            if (isset($done)) $done($rules['approval'] === 'approved' ? 'Deleted a cow' : 'Withdrew a registration', $rules['approval'] === 'approved' ? 'Approved' : APPROVALS[$rules['approval']], 'Deleted');
            echo json_encode([
                'success' => true,
                'message' => 'Cow permanently deleted from system',
                'cow_id' => $cow_display_id,
                'action' => 'permanent_delete'
            ]);
            exit();
        } else {
            echo json_encode(['success' => false, 'error' => 'Delete failed: ' . mysqli_error($conn)]);
            exit();
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        exit();
}

// For soft delete and restore, update the status
if(isset($new_status)) {
    $update_sql = "UPDATE cow_registrations SET 
                   record_status = '$new_status', 
                   deleted_at = " . ($new_status == 'inactive' ? "NOW()" : "NULL") . "
                   WHERE id = '$cow_registration_id' AND user_id = '$user_id_esc'";
    
    if(mysqli_query($conn, $update_sql)) {
        // Add to history
        $history_sql = "INSERT INTO ownership_history 
                       (cow_registration_id, user_id, owner_name, transfer_type, start_date, is_current, notes) 
                       VALUES (
                           '$cow_registration_id', 
                           '$user_id_esc', 
                           '$user_name', 
                           'status_change', 
                           NOW(), 
                           1, 
                           '$history_note'
                       )";
        mysqli_query($conn, $history_sql);
        if (isset($done)) $done("Changed a cow to $new_status", ucfirst($current_status), ucfirst($new_status));
        
        echo json_encode([
            'success' => true,
            'message' => $message,
            'cow_id' => $cow_display_id,
            'action' => $action,
            'new_status' => $new_status
        ]);
        exit();
    } else {
        echo json_encode([
            'success' => false, 
            'error' => 'Database error: ' . mysqli_error($conn)
        ]);
        exit();
    }
}
?>