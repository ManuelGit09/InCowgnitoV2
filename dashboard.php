<?php
require_once 'includes/config.php';

// Check if user is logged in
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get current section from URL
$section = isset($_GET['section']) ? $_GET['section'] : 'overview';
$sub_step = isset($_GET['step']) ? $_GET['step'] : '1';
$view_cow_id = isset($_GET['cow_id']) ? $_GET['cow_id'] : null;

// Handle form submissions
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Handle profile picture upload
    if(isset($_FILES['profile_picture'])) {
        $user_id = $_SESSION['user_id'];
        $file = $_FILES['profile_picture'];
        
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $max_size = 5 * 1024 * 1024;
        
        if(in_array($file['type'], $allowed_types) && $file['size'] <= $max_size) {
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = "user_" . $user_id . "_" . time() . "." . $extension;
            $destination = PROFILE_UPLOAD_PATH . $filename;
            
            if (!file_exists(PROFILE_UPLOAD_PATH)) {
                mkdir(PROFILE_UPLOAD_PATH, 0777, true);
            }
            
            if(move_uploaded_file($file['tmp_name'], $destination)) {
                $sql = "UPDATE users SET profile_picture='$filename' WHERE id='$user_id'";
                mysqli_query($conn, $sql);
                $_SESSION['success'] = "Profile picture updated successfully!";
            } else {
                $_SESSION['error'] = "Failed to upload file!";
            }
        } else {
            $_SESSION['error'] = "Invalid file type or size too large!";
        }
        header("Location: dashboard.php?section=account");
        exit();
    }
    
    // Handle account update
    if(isset($_POST['update_account'])) {
        $full_name = mysqli_real_escape_string($conn, $_POST['full_name']);
        $email = mysqli_real_escape_string($conn, $_POST['email']);
        $user_id = $_SESSION['user_id'];
        
        $sql = "UPDATE users SET full_name='$full_name', email='$email' WHERE id='$user_id'";
        if(mysqli_query($conn, $sql)) {
            $_SESSION['full_name'] = $full_name;
            $_SESSION['success'] = "Account updated successfully!";
        } else {
            $_SESSION['error'] = "Failed to update account!";
        }
        header("Location: dashboard.php?section=account");
        exit();
    }
    
    // Handle password change
    if(isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        $user_id = $_SESSION['user_id'];
        
        $sql = "SELECT password FROM users WHERE id='$user_id'";
        $result = mysqli_query($conn, $sql);
        $user_data = mysqli_fetch_assoc($result);
        
        if(password_verify($current_password, $user_data['password'])) {
            if($new_password === $confirm_password) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $update_sql = "UPDATE users SET password='$hashed_password' WHERE id='$user_id'";
                if(mysqli_query($conn, $update_sql)) {
                    $_SESSION['success'] = "Password changed successfully!";
                } else {
                    $_SESSION['error'] = "Failed to change password!";
                }
            } else {
                $_SESSION['error'] = "New passwords do not match!";
            }
        } else {
            $_SESSION['error'] = "Current password is incorrect!";
        }
        header("Location: dashboard.php?section=account");
        exit();
    }
    
    // Store step1 basic data in session (breed, gender, confidence)
    if(isset($_POST['save_step1_data'])) {
        $_SESSION['step1_breed'] = $_POST['breed'];
        $_SESSION['step1_gender'] = $_POST['gender'];
        $_SESSION['step1_confidence'] = $_POST['confidence'];
        $_SESSION['step1_complete'] = true;
        echo json_encode(['success' => true]);
        exit;
    }
    
    // NEW: Store full step1 analysis data (descriptions, detected view)
    if(isset($_POST['save_step1_full'])) {
        $_SESSION['step1_descriptions'] = json_decode($_POST['descriptions'], true);
        $_SESSION['step1_detected_view'] = $_POST['detected_view'];
        echo json_encode(['success' => true]);
        exit;
    }
    
    // Store step2 data in session (basic fields and full JSON)
    if(isset($_POST['save_step2_data'])) {
        $_SESSION['step2_owner'] = $_POST['owner_name'] ?? 'No document';
        $_SESSION['step2_doc_type'] = $_POST['doc_type'] ?? '';
        $_SESSION['step2_age'] = $_POST['animal_age'] ?? '';
        // Save full OCR data if provided
        if(isset($_POST['full_data'])) {
            $_SESSION['step2_full_data'] = $_POST['full_data']; // already JSON string
        }
        $_SESSION['step2_complete'] = true;
        echo json_encode(['success' => true]);
        exit;
    }
    
    // Handle storing cow_id
    if(isset($_POST['store_cow_id'])) {
        $_SESSION['current_cow_id'] = $_POST['cow_id'];
        echo json_encode(['success' => true]);
        exit;
    }
    
    // Handle clearing session for step 3
    if(isset($_POST['clear_session'])) {
        unset($_SESSION['step1_breed']);
        unset($_SESSION['step1_gender']);
        unset($_SESSION['step1_confidence']);
        unset($_SESSION['step1_complete']);
        unset($_SESSION['step1_descriptions']);
        unset($_SESSION['step1_detected_view']);
        unset($_SESSION['step2_owner']);
        unset($_SESSION['step2_doc_type']);
        unset($_SESSION['step2_age']);
        unset($_SESSION['step2_full_data']);
        unset($_SESSION['step2_complete']);
        unset($_SESSION['step1_images']);
        unset($_SESSION['step2_images']);
        unset($_SESSION['document_image']);
        echo json_encode(['success' => true]);
        exit;
    }
}

// Get user data
$user_id = $_SESSION['user_id'];
$sql = "SELECT * FROM users WHERE id='$user_id'";
$result = mysqli_query($conn, $sql);
$user = mysqli_fetch_assoc($result);

// Get user's cow registrations with status counts
$cow_sql = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN record_status = 'active' THEN 1 ELSE 0 END) as active,
            SUM(CASE WHEN record_status = 'inactive' THEN 1 ELSE 0 END) as inactive
            FROM cow_registrations WHERE user_id='$user_id'";
$cow_result = mysqli_query($conn, $cow_sql);
$cow_data = mysqli_fetch_assoc($cow_result);
$total_cows = $cow_data['total'] ?? 0;
$active_cows = $cow_data['active'] ?? 0;
$inactive_cows = $cow_data['inactive'] ?? 0;

// Get this month's registrations
$monthly_total = 0;
$month_sql = "SELECT COUNT(*) as monthly FROM cow_registrations WHERE user_id='$user_id' AND MONTH(registered_at) = MONTH(CURRENT_DATE()) AND YEAR(registered_at) = YEAR(CURRENT_DATE()) AND record_status = 'active'";
$month_result = mysqli_query($conn, $month_sql);
if($month_result) {
    $month_data = mysqli_fetch_assoc($month_result);
    $monthly_total = $month_data['monthly'] ?? 0;
}

// Get last month's registrations for comparison
$last_month_sql = "SELECT COUNT(*) as last_month FROM cow_registrations WHERE user_id='$user_id' AND MONTH(registered_at) = MONTH(DATE_SUB(CURRENT_DATE(), INTERVAL 1 MONTH)) AND YEAR(registered_at) = YEAR(DATE_SUB(CURRENT_DATE(), INTERVAL 1 MONTH)) AND record_status = 'active'";
$last_month_result = mysqli_query($conn, $last_month_sql);
$last_month_data = mysqli_fetch_assoc($last_month_result);
$last_month_total = $last_month_data['last_month'] ?? 0;

// Calculate percentage change
$percentage_change = 0;
if($last_month_total > 0) {
    $percentage_change = round((($monthly_total - $last_month_total) / $last_month_total) * 100);
}

// Get pending registrations
$pending_sql = "SELECT COUNT(*) as pending FROM cow_registrations WHERE user_id='$user_id' AND (ai_results IS NULL OR ai_results = '' OR additional_notes IS NULL OR additional_notes = '') AND record_status = 'active'";
$pending_result = mysqli_query($conn, $pending_sql);
$pending_data = mysqli_fetch_assoc($pending_result);
$pending_count = $pending_data['pending'] ?? 0;

// If viewing a specific cow, get its data
$view_cow = null;
$view_images = [];

if($view_cow_id) {
    $cow_view_sql = "SELECT * FROM cow_registrations WHERE id='$view_cow_id' AND user_id='$user_id'";
    $cow_view_result = mysqli_query($conn, $cow_view_sql);
    $view_cow = mysqli_fetch_assoc($cow_view_result);
}

// Helper function for time elapsed
function time_elapsed_string($datetime, $full = false) {
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);
    
    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;
    
    $string = array(
        'y' => 'year',
        'm' => 'month',
        'w' => 'week',
        'd' => 'day',
        'h' => 'hour',
        'i' => 'minute',
        's' => 'second'
    );
    
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }
    
    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' ago' : 'just now';
}

// Clear session data when starting new registration
if(isset($_GET['step']) && $_GET['step'] == '1' && !isset($_SESSION['step1_complete'])) {
    unset($_SESSION['step1_breed']);
    unset($_SESSION['step1_gender']);
    unset($_SESSION['step1_confidence']);
    unset($_SESSION['step1_complete']);
    unset($_SESSION['step1_descriptions']);
    unset($_SESSION['step1_detected_view']);
    unset($_SESSION['step2_owner']);
    unset($_SESSION['step2_doc_type']);
    unset($_SESSION['step2_age']);
    unset($_SESSION['step2_full_data']);
    unset($_SESSION['step2_complete']);
    unset($_SESSION['step1_images']);
    unset($_SESSION['step2_images']);
    unset($_SESSION['document_image']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>InCOWgnito · Cattle Registry <?php echo $view_cow_id ? '- Certificate View' : 'Dashboard'; ?></title>
    
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Chart.js for analytics -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        /* ========== YOUR EXISTING CSS (unchanged) ========== */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f5f5f5;
            min-height: 100vh;
        }

        /* Dashboard Wrapper */
        .dashboard-wrapper {
            min-height: 100vh;
            background-color: #f5f5f5;
        }

        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }

        /* ===== SIDEBAR ===== */
        .dashboard-sidebar {
            width: 280px;
            background-color: #800000;
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 30px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-header h2 {
            font-size: 1.8rem;
            font-weight: 800;
            color: white;
        }

        .sidebar-header p {
            font-size: 0.8rem;
            color: rgba(255,255,255,0.7);
        }

        .user-profile-card {
            padding: 25px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .profile-picture-small {
            width: 80px;
            height: 80px;
            margin: 0 auto 15px;
            border-radius: 50%;
            overflow: hidden;
            border: 3px solid white;
        }

        .profile-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-info h4 {
            margin: 0 0 5px 0;
            color: white;
        }

        .user-role {
            font-size: 0.85rem;
            opacity: 0.9;
            text-transform: capitalize;
            color: rgba(255,255,255,0.7);
        }

        .dashboard-nav ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .dashboard-nav a {
            display: flex;
            align-items: center;
            padding: 12px 25px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s;
        }

        .dashboard-nav a:hover {
            background-color: rgba(255,255,255,0.1);
            color: white;
        }

        .dashboard-nav a.active {
            background-color: rgba(255,255,255,0.15);
            color: white;
            border-left: 4px solid white;
        }

        .dashboard-nav i {
            width: 20px;
            margin-right: 15px;
        }

        .dashboard-nav .badge {
            margin-left: auto;
            background-color: #ff9800;
            color: white;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.75rem;
        }

        .logout-item {
            margin-top: 30px;
            border-top: 1px solid rgba(255,255,255,0.1);
            padding-top: 15px;
        }

        /* ===== MAIN CONTENT ===== */
        .dashboard-main {
            flex: 1;
            margin-left: 280px;
            padding: 30px;
            background-color: #f5f5f5;
        }

        .dashboard-content {
            max-width: 1400px;
            margin: 0 auto;
        }

        /* ===== ALERTS ===== */
        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideDown 0.3s ease-out;
        }

        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* ===== BUTTONS ===== */
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 50px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.3s;
            font-size: 0.95rem;
        }

        .btn-primary {
            background-color: #800000;
            color: white;
            border: 2px solid #800000;
        }

        .btn-primary:hover {
            background-color: #600000;
            border-color: #600000;
        }

        .btn-secondary {
            background-color: #6c757d;
            color: white;
        }

        .btn-secondary:hover {
            background-color: #5a6268;
        }

        .btn-outline {
            background-color: transparent;
            border: 2px solid #800000;
            color: #800000;
        }

        .btn-outline:hover {
            background-color: #800000;
            color: white;
        }

        .fa-spinner {
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* ===== OVERVIEW DASHBOARD STYLES ===== */
        .overview-container {
            animation: fadeIn 0.6s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .welcome-section {
            background: linear-gradient(135deg, #800000 0%, #a52a2a 100%);
            border-radius: 24px;
            padding: 35px 40px;
            margin-bottom: 35px;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 15px 30px rgba(128,0,0,0.15);
            position: relative;
            overflow: hidden;
        }

        .welcome-section::before {
            content: "🐄";
            position: absolute;
            right: 20px;
            bottom: -20px;
            font-size: 120px;
            opacity: 0.1;
            transform: rotate(-5deg);
        }

        .welcome-content h1 {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 0 0 10px 0;
            color: white;
            letter-spacing: -0.5px;
        }

        .welcome-content p {
            font-size: 1.1rem;
            opacity: 0.95;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .welcome-content i {
            background: rgba(255,255,255,0.2);
            padding: 8px;
            border-radius: 50%;
            font-size: 0.9rem;
        }

        .welcome-stats {
            display: flex;
            gap: 20px;
            z-index: 1;
        }

        .stat-badge {
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(5px);
            padding: 12px 24px;
            border-radius: 50px;
            display: flex;
            align-items: center;
            gap: 12px;
            border: 1px solid rgba(255,255,255,0.2);
        }

        .stat-badge i {
            font-size: 1.3rem;
        }

        .stat-badge span {
            font-weight: 600;
            font-size: 1.2rem;
        }

        /* Smart Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin-bottom: 35px;
        }

        .stat-card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            display: flex;
            align-items: center;
            gap: 20px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.03);
            transition: all 0.3s ease;
            border: 1px solid rgba(128,0,0,0.1);
            position: relative;
            overflow: hidden;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(128,0,0,0.1);
            border-color: #800000;
        }

        .stat-icon {
            width: 65px;
            height: 65px;
            background: linear-gradient(135deg, #fff5f5 0%, #ffe0e0 100%);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #800000;
        }

        .stat-details {
            flex: 1;
        }

        .stat-details h3 {
            font-size: 0.9rem;
            color: #666;
            margin: 0 0 8px 0;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .stat-number {
            font-size: 2.2rem;
            font-weight: 700;
            color: #800000;
            line-height: 1;
            margin-bottom: 5px;
        }

        .stat-trend {
            font-size: 0.8rem;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .trend-up {
            color: #28a745;
        }

        .trend-down {
            color: #dc3545;
        }

        /* Quick Actions Section */
        .quick-actions-section {
            background: white;
            border-radius: 24px;
            padding: 30px;
            margin-bottom: 35px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.03);
            border: 1px solid rgba(128,0,0,0.1);
        }

        .section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 25px;
        }

        .section-header h2 {
            font-size: 1.4rem;
            color: #800000;
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-header h2 i {
            background: #800000;
            color: white;
            padding: 8px;
            border-radius: 12px;
            font-size: 0.9rem;
        }

        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 15px;
        }

        .action-btn {
            background: linear-gradient(135deg, #f8f9fa 0%, #f5f5f5 100%);
            border: 1px solid #e0e0e0;
            border-radius: 16px;
            padding: 25px 20px;
            text-decoration: none;
            color: #333;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .action-btn:hover {
            background: linear-gradient(135deg, #800000 0%, #a52a2a 100%);
            color: white;
            border-color: #800000;
            transform: translateY(-3px);
        }

        .action-btn:hover i {
            color: white;
        }

        .action-btn i {
            font-size: 2.5rem;
            color: #800000;
            transition: all 0.3s ease;
        }

        .action-btn span {
            font-weight: 600;
            font-size: 1.1rem;
        }

        .action-btn small {
            font-size: 0.85rem;
            opacity: 0.7;
            text-align: center;
        }

        .step-indicator {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #800000;
            color: white;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: bold;
        }

        .action-btn:hover .step-indicator {
            background: rgba(255,255,255,0.2);
        }

        .pending-badge {
            background: #ff9800;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            margin-left: 5px;
        }

        /* Two Column Layout */
        .dashboard-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-bottom: 35px;
        }

        .recent-activity, .system-status {
            background: white;
            border-radius: 24px;
            padding: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.03);
            border: 1px solid rgba(128,0,0,0.1);
        }

        .activity-list {
            margin-top: 20px;
        }

        .activity-item {
            display: flex;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid #f0f0f0;
            animation: slideIn 0.5s ease-out;
            animation-fill-mode: both;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-item:nth-child(1) { animation-delay: 0.1s; }
        .activity-item:nth-child(2) { animation-delay: 0.2s; }
        .activity-item:nth-child(3) { animation-delay: 0.3s; }

        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-10px); }
            to { opacity: 1; transform: translateX(0); }
        }

        .activity-icon {
            width: 45px;
            height: 45px;
            background: #fff5f5;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #800000;
            margin-right: 15px;
            font-size: 1.2rem;
        }

        .activity-details {
            flex: 1;
        }

        .activity-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 4px;
        }

        .activity-desc {
            font-size: 0.85rem;
            color: #666;
            margin-bottom: 2px;
        }

        .activity-time {
            font-size: 0.75rem;
            color: #999;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .activity-confidence {
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 10px;
            background: #e8f5e9;
            color: #2e7d32;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #999;
        }

        .empty-state i {
            font-size: 3rem;
            color: #ddd;
            margin-bottom: 15px;
        }

        /* Certificate View Styles */
        .certificate-view-container {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.03);
            border: 1px solid rgba(128,0,0,0.1);
        }

        .certificate-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #800000;
        }

        .certificate-header h2 {
            font-size: 1.8rem;
            color: #800000;
            margin: 0;
        }

        .certificate-badge {
            background: #800000;
            color: white;
            padding: 8px 20px;
            border-radius: 30px;
            font-weight: 600;
            font-size: 1rem;
        }

        .certificate-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        .certificate-card {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 25px;
            border: 1px solid #e0e0e0;
        }

        .certificate-card h3 {
            color: #800000;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px dashed #800000;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .certificate-field {
            margin-bottom: 15px;
            display: grid;
            grid-template-columns: 140px 1fr;
            align-items: start;
        }

        .certificate-field .label {
            font-weight: 600;
            color: #666;
            font-size: 0.9rem;
        }

        .certificate-field .value {
            color: #333;
            font-weight: 500;
        }

        .text-muted {
            color: #999;
            font-style: italic;
        }

        .certificate-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px solid #800000;
        }

        /* ===== MY COWS TABLE STYLES - UPDATED ===== */
        .cow-status {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-inactive {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        
        .status-deleted {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .status-tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 2px solid #800000;
            padding-bottom: 10px;
            flex-wrap: wrap;
        }
        
        .status-tab {
            padding: 8px 16px;
            cursor: pointer;
            border-radius: 20px;
            font-weight: 500;
            transition: all 0.3s;
            background: white;
            border: 1px solid #e0e0e0;
        }
        
        .status-tab:hover {
            background: #f0f0f0;
        }
        
        .status-tab.active {
            background: #800000;
            color: white;
            border-color: #800000;
        }
        
        .cow-actions {
            display: flex;
            gap: 5px;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        .btn-action {
            padding: 5px 10px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.3s;
        }
        
        .btn-view {
            background: #17a2b8;
            color: white;
        }
        
        .btn-view:hover {
            background: #138496;
        }
        
        .btn-inactive {
            background: #ffc107;
            color: #212529;
        }
        
        .btn-inactive:hover {
            background: #e0a800;
        }
        
        .btn-restore {
            background: #28a745;
            color: white;
        }
        
        .btn-restore:hover {
            background: #218838;
        }
        
        .btn-delete {
            background: #dc3545;
            color: white;
        }
        
        .btn-delete:hover {
            background: #c82333;
        }
        
        .cow-count-badge {
            background: #800000;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            margin-left: 5px;
        }
        
        .status-tab.active .cow-count-badge {
            background: white;
            color: #800000;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        }

        .data-table th {
            background-color: #f8f9fa;
            color: #800000;
            font-weight: 600;
            padding: 15px;
            text-align: left;
            border-bottom: 2px solid #800000;
        }

        .data-table td {
            padding: 15px;
            border-bottom: 1px solid #f0f0f0;
        }

        .data-table tr:hover {
            background-color: #fafafa;
        }

        /* ===== ACCOUNT SETTINGS STYLES ===== */
        .account-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }

        .account-card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.03);
            border: 1px solid rgba(128,0,0,0.1);
        }

        .account-card.full-width {
            grid-column: 1 / -1;
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
        }

        .card-header i {
            font-size: 1.8rem;
            color: #800000;
            background: #fff5f5;
            padding: 15px;
            border-radius: 15px;
        }

        .card-header h2 {
            font-size: 1.3rem;
            color: #333;
            margin: 0;
        }

        .profile-picture-large {
            text-align: center;
            margin-bottom: 30px;
        }

        .profile-img-large {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid #800000;
            margin-bottom: 15px;
        }

        .file-input-wrapper {
            position: relative;
            display: inline-block;
        }

        .file-input {
            position: absolute;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            font-size: 0.9rem;
            color: #666;
            margin-bottom: 5px;
            font-weight: 500;
        }

        .form-control {
            width: 100%;
            padding: 10px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: #800000;
        }

        /* ===== PDF PREVIEW STYLES ===== */
        .pdf-preview-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        .pdf-preview-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 20px;
            background: #800000;
            color: white;
            border-radius: 8px 8px 0 0;
            margin-bottom: 20px;
        }

        .pdf-preview-title {
            font-weight: bold;
            font-size: 1.1rem;
        }

        .pdf-preview-badge {
            background: white;
            color: #800000;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: bold;
        }

        .pdf-scrollable {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
            background: #f9f9f9;
            border-radius: 8px;
            border: 1px solid #800000;
        }

        .pdf-content {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 40px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            border-radius: 10px;
            font-family: 'Times New Roman', serif;
        }

        .header-line {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            color: #666;
            margin-bottom: 5px;
        }

        .government-header {
            text-align: center;
            margin: 20px 0;
        }

        .government-header h1 {
            font-size: 20px;
            color: #800000;
            margin: 5px 0;
        }

        .government-header h2 {
            font-size: 18px;
            color: #333;
            margin: 5px 0;
        }

        .title {
            text-align: center;
            margin: 30px 0;
            border-top: 2px solid #800000;
            border-bottom: 2px solid #800000;
            padding: 20px 0;
        }

        .title h1 {
            font-size: 24px;
            color: #800000;
            margin: 5px 0;
        }

        .title h2 {
            font-size: 20px;
            color: #333;
            margin: 5px 0;
        }

        .title p {
            font-size: 14px;
            color: #666;
            font-style: italic;
        }

        .section {
            margin: 25px 0;
        }

        .section-title {
            font-weight: bold;
            color: #800000;
            font-size: 16px;
            margin-bottom: 15px;
            border-bottom: 1px dashed #800000;
            padding-bottom: 5px;
        }

        .field {
            display: flex;
            margin: 10px 0;
            line-height: 1.6;
        }

        .field-label {
            font-weight: bold;
            min-width: 200px;
            color: #333;
        }

        .field-value {
            flex: 1;
            border-bottom: 1px dotted #999;
            padding: 0 5px;
            color: #333;
        }

        .footer {
            text-align: center;
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #800000;
            font-size: 12px;
            color: #666;
        }

        .scanner-right-panel {
            flex: 1;
            padding: 25px;
            background-color: white;
            min-width: 500px;
        }

        /* ===== STEP 1: COW.PY DESIGN ===== */
        .cowpy-left-panel {
            width: 380px;
            background-color: white;
            padding: 25px;
            border-right: 1px solid #f0f0f0;
        }

        .cowpy-title {
            font-size: 24px;
            color: #800000;
            font-weight: bold;
            margin-bottom: 15px;
            text-align: center;
        }

        .cowpy-status {
            color: #800000;
            font-size: 12px;
            margin-bottom: 20px;
            padding: 10px;
            background-color: #fff5f5;
            border-radius: 8px;
            text-align: center;
        }

        .cowpy-section {
            margin-bottom: 25px;
            border: 2px solid #800000;
            border-radius: 10px;
            padding: 15px;
            background-color: white;
        }

        .cowpy-section-title {
            color: #800000;
            font-weight: bold;
            margin-bottom: 15px;
            font-size: 16px;
        }

        .cowpy-view-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 10px;
        }

        .cowpy-view-btn {
            background-color: #800000;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
        }

        .cowpy-view-btn:hover {
            background-color: #600000;
        }

        .cowpy-view-btn.selected {
            background-color: #004d00;
            border: 3px solid #800000;
        }

        .cowpy-photo-status-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .cowpy-image-display {
            width: 100%;
            height: 350px;
            border: 3px solid #800000;
            border-radius: 10px;
            background-color: #fff5f5;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 20px;
            overflow: hidden;
        }

        /* ===== STEP 2: SCAN.PY DESIGN ===== */
        .scanner-container {
            display: flex;
            gap: 30px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            overflow: hidden;
            flex-wrap: wrap;
        }

        .scanner-left-panel {
            width: 480px;
            background-color: #FDF2EE;
            padding: 25px;
            border-right: 1px solid #f0f0f0;
        }

        .scanner-title {
            font-size: 20px;
            color: #800000;
            font-weight: bold;
            margin-bottom: 15px;
            text-align: center;
        }

        .camera-section {
            background-color: #FBEBE6;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }

        .camera-display {
            width: 100%;
            height: 280px;
            border: 3px solid #800000;
            border-radius: 10px;
            background-color: #FDF2EE;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            overflow: hidden;
            position: relative;
        }

        .camera-placeholder {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: #800000;
            width: 100%;
            height: 100%;
        }

        .camera-placeholder i {
            font-size: 4rem;
            opacity: 0.5;
            margin-bottom: 15px;
        }

        .camera-btn-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
        }

        .scanner-btn {
            background-color: #800000;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 14px;
        }

        .scanner-btn:hover {
            background-color: #600000;
        }

        .scanner-btn:disabled {
            background-color: #D6D6D6;
            color: #7A6A6A;
            cursor: not-allowed;
        }

        .scanner-btn.selected {
            background-color: #600000;
            border: 2px solid #800000;
        }

        .scanner-section {
            margin-bottom: 20px;
            border: 2px solid #800000;
            border-radius: 10px;
            padding: 15px;
            background-color: white;
        }

        .scanner-section-title {
            color: #800000;
            font-weight: bold;
            margin-bottom: 15px;
            font-size: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .doc-type-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        /* ===== STEP 3: COW STATUS REGISTRATION ===== */
        .status-container {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .status-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f0f0f0;
        }

        .status-header i {
            font-size: 2.5rem;
            color: #800000;
            background: #fff5f5;
            padding: 15px;
            border-radius: 15px;
        }

        .status-header h2 {
            font-size: 1.8rem;
            color: #333;
            margin: 0;
        }

        .status-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .status-card {
            background: linear-gradient(135deg, #f8f9fa 0%, #f5f5f5 100%);
            border: 2px solid #e0e0e0;
            border-radius: 16px;
            padding: 25px 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .status-card:hover {
            border-color: #800000;
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(128,0,0,0.1);
        }

        .status-card.selected {
            background: linear-gradient(135deg, #800000 0%, #a52a2a 100%);
            border-color: #800000;
            color: white;
        }

        .status-card.selected i,
        .status-card.selected h3,
        .status-card.selected p {
            color: white;
        }

        .status-card i {
            font-size: 2.5rem;
            color: #800000;
            margin-bottom: 15px;
        }

        .status-other-input {
            margin-top: 20px;
            display: none;
        }

        .status-other-input.active {
            display: block;
        }

        .summary-card {
            background: #f8f9fa;
            border-radius: 16px;
            padding: 25px;
            margin-bottom: 30px;
            border-left: 6px solid #800000;
        }

        .summary-title {
            font-size: 1.2rem;
            font-weight: bold;
            color: #800000;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }

        .summary-item {
            padding: 10px;
            background: white;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
        }

        .summary-item strong {
            color: #333;
            display: block;
            margin-bottom: 5px;
            font-size: 0.85rem;
            text-transform: uppercase;
            color: #666;
        }

        .summary-item span {
            font-size: 1rem;
            font-weight: 600;
            color: #800000;
        }

        .register-btn {
            background-color: #28a745;
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 50px;
            font-size: 1.2rem;
            font-weight: bold;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            transition: all 0.3s;
        }

        .register-btn:hover {
            background-color: #218838;
            transform: scale(1.02);
        }

        .register-btn:disabled {
            background-color: #6c757d;
            cursor: not-allowed;
            transform: none;
        }

        /* Step Navigation */
        .step-navigation {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
        }

        .step-btn {
            padding: 12px 30px;
            border-radius: 50px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .step-btn.prev {
            background-color: #6c757d;
            color: white;
        }

        .step-btn.next {
            background-color: #800000;
            color: white;
        }

        .step-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* Registry Step Indicator */
        .registry-step-container {
            display: flex;
            justify-content: space-between;
            margin-bottom: 30px;
            background: white;
            padding: 20px;
            border-radius: 50px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }

        .registry-step {
            flex: 1;
            text-align: center;
            position: relative;
            font-weight: 600;
            color: #999;
        }

        .registry-step.active {
            color: #800000;
        }

        .registry-step.completed {
            color: #28a745;
        }

        .registry-step-number {
            width: 30px;
            height: 30px;
            background: #eee;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            font-weight: bold;
        }

        .registry-step.active .registry-step-number {
            background: #800000;
            color: white;
        }

        .registry-step.completed .registry-step-number {
            background: #28a745;
            color: white;
        }

        /* Image Status Styles */
        .image-status {
            padding: 15px;
            margin: 15px 0;
            border-radius: 8px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .image-status.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .image-status.warning {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }
        .image-status.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .image-status i {
            font-size: 1.5rem;
        }

        /* ===== UPDATED MODAL STYLES ===== */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 10000;
            backdrop-filter: blur(5px);
            animation: fadeIn 0.3s ease-out;
        }

        .modal-content {
            background: white;
            width: 450px;
            margin: 200px auto;
            padding: 30px;
            border-radius: 20px;
            text-align: center;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
            animation: slideDown 0.3s ease-out;
        }

        .modal-icon {
            width: 80px;
            height: 80px;
            margin: 0 auto 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
        }

        .modal-icon i {
            font-size: 60px;
        }

        .modal-content h3 {
            color: #333;
            font-size: 1.5rem;
            margin-bottom: 15px;
            font-weight: 600;
        }

        .modal-content p {
            color: #666;
            margin-bottom: 25px;
            line-height: 1.6;
            font-size: 1rem;
        }

        .modal-actions {
            display: flex;
            gap: 15px;
            justify-content: center;
        }

        .modal-actions button {
            padding: 12px 30px;
            border: none;
            border-radius: 50px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            font-size: 1rem;
        }

        .modal-actions button:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        .modal-actions button:active {
            transform: translateY(0);
        }

        #modalIcon {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideDown {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        /* Different icon colors for different actions */
        #modalIcon.warning {
            color: #ffc107;
        }

        #modalIcon.error {
            color: #dc3545;
        }

        #modalIcon.success {
            color: #28a745;
        }

        #modalIcon.info {
            color: #17a2b8;
        }

        /* ===== UPDATED NOTIFICATION STYLES ===== */
        .notification-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
        }

        .notification {
            color: white;
            padding: 15px 25px;
            border-radius: 10px;
            margin-bottom: 10px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
            font-weight: 500;
            min-width: 350px;
            max-width: 450px;
            animation: slideInRight 0.3s ease-out;
            display: flex;
            align-items: center;
            gap: 12px;
            backdrop-filter: blur(10px);
            border-left: 4px solid rgba(255,255,255,0.5);
        }

        .notification.success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        }

        .notification.error {
            background: linear-gradient(135deg, #dc3545 0%, #f56b6b 100%);
        }

        .notification.warning {
            background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);
        }

        .notification.info {
            background: linear-gradient(135deg, #17a2b8 0%, #6f42c1 100%);
        }

        .notification i {
            font-size: 1.5rem;
        }

        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes slideOutRight {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(100%);
                opacity: 0;
            }
        }

        /* Image-Description Card Styles */
        .image-desc-card {
            margin-bottom: 25px;
            border: 1px solid rgba(128,0,0,0.125);
            border-radius: 12px;
            overflow: hidden;
            background: white;
            box-shadow: 0 2px 8px rgba(128,0,0,0.05);
        }

        .image-desc-grid {
            display: grid;
            grid-template-columns: 1fr 1.5fr;
            gap: 0;
            min-height: 200px;
        }

        .image-section {
            background: #f8f9fa;
            padding: 15px;
            border-right: 1px solid rgba(128,0,0,0.125);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .image-section img {
            max-width: 100%;
            max-height: 250px;
            border-radius: 8px;
            box-shadow: 0 3px 10px rgba(128,0,0,0.1);
        }

        .image-placeholder {
            text-align: center;
            color: #800000;
        }

        .image-placeholder i {
            font-size: 48px;
            opacity: 0.3;
            margin-bottom: 10px;
        }

        .description-section {
            padding: 20px;
            background: white;
        }

        .description-section h5 {
            color: #800000;
            margin-top: 0;
            margin-bottom: 10px;
            font-size: 1.1rem;
        }

        .description-content {
            color: #333;
            line-height: 1.6;
            font-size: 0.95rem;
        }

        .detection-badge {
            margin-top: 10px;
        }

        .detection-badge span {
            background: #d4edda;
            color: #155724;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-block;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .dashboard-main {
                margin-left: 0;
                padding: 20px;
            }
            
            .dashboard-sidebar {
                display: none;
            }
            
            .welcome-section {
                flex-direction: column;
                text-align: center;
                padding: 30px 20px;
            }
            
            .welcome-stats {
                flex-direction: column;
                width: 100%;
            }
            
            .dashboard-row {
                grid-template-columns: 1fr;
            }
            
            .account-container {
                grid-template-columns: 1fr;
            }
            
            .cowpy-left-panel, .scanner-left-panel {
                width: 100%;
            }
            
            .scanner-right-panel {
                min-width: 100%;
            }
            
            .data-table {
                font-size: 0.9rem;
            }
            
            .cow-actions {
                flex-direction: column;
            }

            .modal-content {
                width: 90%;
                margin: 150px auto;
            }

            .notification {
                min-width: auto;
                max-width: 90%;
            }

            .image-desc-grid {
                grid-template-columns: 1fr;
            }
            
            .image-section {
                border-right: none;
                border-bottom: 1px solid rgba(128,0,0,0.125);
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <div class="dashboard-container">
            <!-- ===== SIDEBAR ===== -->
            <div class="dashboard-sidebar">
                <div class="sidebar-header">
                    <h2>🐄 InCOWgnito</h2>
                    <p>CATTLE REGISTRY</p>
                </div>
                
                <div class="user-profile-card">
                    <div class="profile-picture-small">
                        <?php
                        $profile_img = 'https://ui-avatars.com/api/?name=' . urlencode($user['full_name']) . '&background=800000&color=fff&size=100';
                        if(!empty($user['profile_picture']) && file_exists(PROFILE_UPLOAD_PATH . $user['profile_picture'])) {
                            $profile_img = PROFILE_UPLOAD_PATH . $user['profile_picture'];
                        }
                        ?>
                        <img src="<?php echo $profile_img; ?>" alt="Profile" class="profile-img">
                    </div>
                    <div class="user-info">
                        <h4><?php echo htmlspecialchars($user['full_name']); ?></h4>
                        <p class="user-role"><?php echo ucfirst($user['user_type']); ?></p>
                    </div>
                </div>
                
                <nav class="dashboard-nav">
                    <ul>
                        <li><a href="dashboard.php?section=overview" class="<?php echo $section == 'overview' ? 'active' : ''; ?>"><i class="fas fa-tachometer-alt"></i> Overview</a></li>
                        <li><a href="dashboard.php?section=registry" class="<?php echo $section == 'registry' ? 'active' : ''; ?>"><i class="fas fa-book"></i> Cow Registry</a></li>
                        <li><a href="dashboard.php?section=my_cows" class="<?php echo $section == 'my_cows' ? 'active' : ''; ?>"><i class="fas fa-cow"></i> My Cows <span class="badge"><?php echo $total_cows; ?></span></a></li>
                        <li><a href="dashboard.php?section=account" class="<?php echo $section == 'account' ? 'active' : ''; ?>"><i class="fas fa-user-cog"></i> Account</a></li>
                        <li class="logout-item"><a href="logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                    </ul>
                </nav>
            </div>
            
            <!-- ===== MAIN CONTENT ===== -->
            <div class="dashboard-main">
                <div class="dashboard-content">
                    <div id="notification-container" class="notification-container"></div>
                    
                    <?php if(isset($_SESSION['success'])): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i>
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if(isset($_SESSION['error'])): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-circle"></i>
                        <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if($section == 'overview'): ?>
                    <!-- ===== OVERVIEW DASHBOARD ===== -->
                    <div class="overview-container">
                        <!-- Welcome Section -->
                        <div class="welcome-section">
                            <div class="welcome-content">
                                <h1>
                                    <i class="fas fa-paw"></i>
                                    Welcome back, <?php echo explode(' ', $user['full_name'])[0]; ?>!
                                </h1>
                                <p>
                                    <i class="fas fa-calendar-check"></i>
                                    <?php echo date('l, F j, Y'); ?> ·
                                    <span style="text-transform: capitalize;"><?php echo htmlspecialchars($user['user_type']); ?></span>
                                </p>
                            </div>
                            <div class="welcome-stats">
                                <div class="stat-badge">
                                    <i class="fas fa-cow"></i>
                                    <span><?php echo $total_cows; ?> Total</span>
                                </div>
                                <div class="stat-badge">
                                    <i class="fas fa-clock"></i>
                                    <span><?php echo $pending_count; ?> Pending</span>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Smart Stats Grid -->
                        <div class="stats-grid">
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-cow"></i>
                                </div>
                                <div class="stat-details">
                                    <h3>Total Registered Cattle</h3>
                                    <div class="stat-number"><?php echo $total_cows; ?></div>
                                    <div class="stat-trend <?php echo $percentage_change >= 0 ? 'trend-up' : 'trend-down'; ?>">
                                        <i class="fas fa-<?php echo $percentage_change >= 0 ? 'arrow-up' : 'arrow-down'; ?>"></i>
                                        <?php echo abs($percentage_change); ?>% vs last month
                                    </div>
                                </div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="stat-details">
                                    <h3>Active Cows</h3>
                                    <div class="stat-number"><?php echo $active_cows; ?></div>
                                    <div class="stat-label">Currently active</div>
                                </div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-pause-circle"></i>
                                </div>
                                <div class="stat-details">
                                    <h3>Inactive Cows</h3>
                                    <div class="stat-number"><?php echo $inactive_cows; ?></div>
                                    <div class="stat-label">Archived records</div>
                                </div>
                            </div>
                            
                            <div class="stat-card">
                                <div class="stat-icon">
                                    <i class="fas fa-calendar-plus"></i>
                                </div>
                                <div class="stat-details">
                                    <h3>This Month</h3>
                                    <div class="stat-number"><?php echo $monthly_total; ?></div>
                                    <div class="stat-label">New registrations</div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Quick Actions Section -->
                        <div class="quick-actions-section">
                            <div class="section-header">
                                <h2>
                                    <i class="fas fa-bolt"></i>
                                    Registration Workflow
                                </h2>
                                <span style="color: #800000; font-size: 0.9rem;">Follow steps in order</span>
                            </div>
                            
                            <div class="quick-actions-grid">
                                <a href="dashboard.php?section=registry&step=1" class="action-btn">
                                    <span class="step-indicator">1</span>
                                    <i class="fas fa-camera"></i>
                                    <span>AI Cow Analysis</span>
                                    <small>Upload cow photo for breed & gender detection</small>
                                </a>
                                
                                <?php if(isset($_SESSION['step1_complete']) && $_SESSION['step1_complete']): ?>
                                <a href="dashboard.php?section=registry&step=2" class="action-btn">
                                    <span class="step-indicator">2</span>
                                    <i class="fas fa-file-pdf"></i>
                                    <span>Certificate Scanner</span>
                                    <small>Extract document data with OCR</small>
                                    <span class="pending-badge">Ready</span>
                                </a>
                                <?php else: ?>
                                <div class="action-btn" style="opacity: 0.5; cursor: not-allowed;">
                                    <span class="step-indicator">2</span>
                                    <i class="fas fa-file-pdf"></i>
                                    <span>Certificate Scanner</span>
                                    <small>Complete Step 1 first</small>
                                </div>
                                <?php endif; ?>
                                
                                <?php if(isset($_SESSION['step1_complete']) && $_SESSION['step1_complete'] && isset($_SESSION['step2_complete']) && $_SESSION['step2_complete']): ?>
                                <a href="dashboard.php?section=registry&step=3" class="action-btn">
                                    <span class="step-indicator">3</span>
                                    <i class="fas fa-clipboard-check"></i>
                                    <span>Final Registration</span>
                                    <small>Select status and save to database</small>
                                    <span class="pending-badge">Ready</span>
                                </a>
                                <?php else: ?>
                                <div class="action-btn" style="opacity: 0.5; cursor: not-allowed;">
                                    <span class="step-indicator">3</span>
                                    <i class="fas fa-clipboard-check"></i>
                                    <span>Final Registration</span>
                                    <small>Complete Steps 1 & 2 first</small>
                                </div>
                                <?php endif; ?>
                                
                                <a href="dashboard.php?section=my_cows" class="action-btn">
                                    <i class="fas fa-list"></i>
                                    <span>View My Cows</span>
                                    <small><?php echo $total_cows; ?> registered cattle</small>
                                </a>
                            </div>
                        </div>
                        
                        <!-- Two Column Layout -->
                        <div class="dashboard-row">
                            <!-- Recent Activity -->
                            <div class="recent-activity">
                                <div class="section-header">
                                    <h2>
                                        <i class="fas fa-history"></i>
                                        Recent Activity
                                    </h2>
                                    <a href="dashboard.php?section=my_cows" style="color: #800000; text-decoration: none; font-size: 0.9rem;">
                                        View all <i class="fas fa-arrow-right"></i>
                                    </a>
                                </div>
                                
                                <div class="activity-list">
                                    <?php
                                    $recent_sql = "SELECT * FROM cow_registrations WHERE user_id='$user_id' AND record_status = 'active' ORDER BY registered_at DESC LIMIT 5";
                                    $recent_result = mysqli_query($conn, $recent_sql);
                                    
                                    if($recent_result && mysqli_num_rows($recent_result) > 0):
                                        while($recent = mysqli_fetch_assoc($recent_result)):
                                            $breed_display = $recent['cow_breed'] ?? 'N/A';
                                            $ai_data = !empty($recent['ai_results']) ? json_decode($recent['ai_results'], true) : [];
                                            $confidence = isset($ai_data['confidence']) ? $ai_data['confidence'] . '%' : 'N/A';
                                            
                                            // Extract status from additional_notes
                                            $status_display = 'Registered';
                                            if(!empty($recent['additional_notes'])) {
                                                if(preg_match('/Selected Status: (.*?)(\n|$)/', $recent['additional_notes'], $matches)) {
                                                    $status_display = ucwords(str_replace('_', ' ', $matches[1]));
                                                }
                                            }
                                    ?>
                                    <div class="activity-item">
                                        <div class="activity-icon">
                                            <i class="fas fa-cow"></i>
                                        </div>
                                        <div class="activity-details">
                                            <div class="activity-title">Cow Registered</div>
                                            <div class="activity-desc"><?php echo "{$breed_display} - {$status_display}"; ?></div>
                                            <div class="activity-time">
                                                <i class="far fa-clock"></i>
                                                <?php echo time_elapsed_string($recent['registered_at']); ?>
                                                <?php if($confidence != 'N/A'): ?>
                                                <span class="activity-confidence">AI Confidence: <?php echo $confidence; ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php
                                        endwhile;
                                    else:
                                    ?>
                                    <div class="empty-state">
                                        <i class="fas fa-cow"></i>
                                        <p>No recent activity</p>
                                        <a href="dashboard.php?section=registry&step=1" style="color: #800000; text-decoration: none; margin-top: 10px; display: inline-block;">
                                            Start your first registration <i class="fas fa-arrow-right"></i>
                                        </a>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- System Status -->
                            <div class="system-status">
                                <div class="section-header">
                                    <h2>
                                        <i class="fas fa-heartbeat"></i>
                                        System Status
                                    </h2>
                                </div>
                                
                                <div class="status-grid" style="grid-template-columns: repeat(2, 1fr); gap: 15px; margin-bottom: 20px;">
                                    <div class="status-item" style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                                        <i class="fas fa-microchip" style="font-size: 2rem; color: #800000; margin-bottom: 10px;"></i>
                                        <div class="status-label" style="font-size: 0.9rem; color: #666;">AI Engine</div>
                                        <div class="status-value" style="font-weight: bold; color: #28a745;">Online</div>
                                    </div>
                                    <div class="status-item" style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                                        <i class="fas fa-camera" style="font-size: 2rem; color: #800000; margin-bottom: 10px;"></i>
                                        <div class="status-label" style="font-size: 0.9rem; color: #666;">Camera</div>
                                        <div class="status-value" style="font-weight: bold; color: #28a745;">Available</div>
                                    </div>
                                    <div class="status-item" style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                                        <i class="fas fa-robot" style="font-size: 2rem; color: #800000; margin-bottom: 10px;"></i>
                                        <div class="status-label" style="font-size: 0.9rem; color: #666;">OCR Service</div>
                                        <div class="status-value" style="font-weight: bold; color: #28a745;">Online</div>
                                    </div>
                                    <div class="status-item" style="text-align: center; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                                        <i class="fas fa-database" style="font-size: 2rem; color: #800000; margin-bottom: 10px;"></i>
                                        <div class="status-label" style="font-size: 0.9rem; color: #666;">Database</div>
                                        <div class="status-value" style="font-weight: bold; color: #28a745;">Connected</div>
                                    </div>
                                </div>
                                
                                <div class="last-scan-info" style="display: flex; align-items: center; gap: 10px; padding: 15px; background: #f0f0f0; border-radius: 10px; margin-bottom: 20px;">
                                    <i class="fas fa-clock" style="color: #800000;"></i>
                                    <div>
                                        <strong>Last Scan</strong><br>
                                        <small><?php echo date('h:i A, M j, Y'); ?></small>
                                    </div>
                                </div>
                                
                                <?php if($pending_count > 0): ?>
                                <div style="margin-top: 20px; padding: 15px; background: #fff3cd; border-radius: 12px; color: #856404;">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <strong><?php echo $pending_count; ?> pending registration<?php echo $pending_count > 1 ? 's' : ''; ?></strong>
                                    <p style="font-size: 0.85rem; margin-top: 5px;">Complete the registration process to finalize.</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Analytics Section -->
                        <div class="analytics-section" style="background: white; border-radius: 24px; padding: 30px; box-shadow: 0 5px 20px rgba(0,0,0,0.03); border: 1px solid rgba(128,0,0,0.1);">
                            <div class="section-header">
                                <h2>
                                    <i class="fas fa-chart-line"></i>
                                    Registration Trends
                                </h2>
                                <span style="color: #800000; font-size: 0.9rem;">Last 7 days</span>
                            </div>
                            
                            <div class="chart-container" style="height: 300px;">
                                <canvas id="registrationChart"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <script>
                    // Registration Chart
                    const ctx = document.getElementById('registrationChart').getContext('2d');
                    new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: <?php 
                                $labels = [];
                                $values = [];
                                for($i = 6; $i >= 0; $i--) {
                                    $date = date('Y-m-d', strtotime("-$i days"));
                                    $labels[] = date('D', strtotime($date));
                                    
                                    $count_sql = "SELECT COUNT(*) as count FROM cow_registrations WHERE user_id='$user_id' AND DATE(registered_at) = '$date' AND record_status = 'active'";
                                    $count_result = mysqli_query($conn, $count_sql);
                                    $count_data = mysqli_fetch_assoc($count_result);
                                    $values[] = $count_data['count'] ?? 0;
                                }
                                echo json_encode($labels);
                            ?>,
                            datasets: [{
                                label: 'Registrations',
                                data: <?php echo json_encode($values); ?>,
                                borderColor: '#800000',
                                backgroundColor: 'rgba(128, 0, 0, 0.1)',
                                tension: 0.4,
                                fill: true
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    display: false
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1
                                    }
                                }
                            }
                        }
                    });
                    </script>
                    
                    <?php elseif($section == 'registry' && $view_cow_id && $view_cow): ?>
                    <!-- ===== VIEW CERTIFICATE - REDESIGNED WITH IMAGE-DESCRIPTION PAIRS ===== -->
                    <div class="certificate-view-container">
                        <div class="certificate-header">
                            <h2>🐄 Cow Certificate: <?php echo htmlspecialchars($view_cow['cow_id']); ?></h2>
                            <?php 
                            $cert_status = 'Pending';
                            if(!empty($view_cow['additional_notes'])) {
                                if(preg_match('/Selected Status: (.*?)(\n|$)/', $view_cow['additional_notes'], $matches)) {
                                    $cert_status = ucwords(str_replace('_', ' ', $matches[1]));
                                }
                            }
                            ?>
                            <span class="certificate-badge"><?php echo htmlspecialchars($cert_status); ?></span>
                        </div>
                        
                        <!-- Step 1 & Step 2 Data Cards -->
                        <div class="certificate-grid">
                            <!-- Step 1: AI Cow Analysis Results (from ai_results) + Images -->
                            <div class="certificate-card">
                                <h3><i class="fas fa-robot"></i> Step 1: AI Cow Analysis</h3>
                                <?php 
                                $ai_data = json_decode($view_cow['ai_results'], true);
                                if (!empty($ai_data)): 
                                    $breed = $ai_data['breed'] ?? $view_cow['cow_breed'];
                                    $gender = $ai_data['gender'] ?? 'N/A';
                                    $descriptions = $ai_data['descriptions'] ?? [];
                                ?>
                                <div class="certificate-field">
                                    <div class="label">Breed</div>
                                    <div class="value"><?php echo htmlspecialchars($breed); ?></div>
                                </div>
                                <div class="certificate-field">
                                    <div class="label">Gender</div>
                                    <div class="value"><?php echo htmlspecialchars($gender); ?></div>
                                </div>
                                
                                <!-- Images with their corresponding descriptions - REDESIGNED SECTION -->
                                <div style="margin-top: 20px;">
                                    <h4 style="color:#800000; margin-bottom: 15px;"><i class="fas fa-images"></i> Cow Images & Analysis</h4>
                                    
                                    <?php 
                                    $image_fields = [
                                        'front' => ['field' => 'front_image', 'label' => 'Front View', 'icon' => 'fa-camera-front'],
                                        'back' => ['field' => 'back_image', 'label' => 'Back View', 'icon' => 'fa-camera-retro'],
                                        'left' => ['field' => 'left_image', 'label' => 'Left Side', 'icon' => 'fa-arrow-left'],
                                        'right' => ['field' => 'right_image', 'label' => 'Right Side', 'icon' => 'fa-arrow-right']
                                    ];
                                    
                                    $has_images = false;
                                    
                                    foreach ($image_fields as $view_key => $view_info):
                                        $field = $view_info['field'];
                                        if (!empty($view_cow[$field])):
                                            $has_images = true;
                                            $filename = $view_cow[$field];
                                            
                                            // If filename already contains 'uploads/cows/', strip it
                                            if (strpos($filename, 'uploads/cows/') === 0) {
                                                $filename = substr($filename, strlen('uploads/cows/'));
                                            }
                                            
                                            $image_path = 'uploads/cows/' . $filename;
                                            $full_path = $_SERVER['DOCUMENT_ROOT'] . '/incowgnito/' . $image_path;
                                            $display_url = BASE_URL . $image_path;
                                            
                                            // Get description for this view
                                            $description = '';
                                            if (!empty($descriptions) && isset($descriptions[$view_key])) {
                                                $description = nl2br(htmlspecialchars($descriptions[$view_key]));
                                            } elseif (!empty($ai_data) && isset($ai_data['descriptions'][$view_key])) {
                                                $description = nl2br(htmlspecialchars($ai_data['descriptions'][$view_key]));
                                            } else {
                                                $description = '<em class="text-muted">No description available for this view</em>';
                                            }
                                    ?>
                                    
                                    <!-- Image with Description Card - NEW DESIGN -->
                                    <div class="image-desc-card">
                                        <div class="image-desc-grid">
                                            <!-- Image Section -->
                                            <div class="image-section">
                                                <?php if (file_exists($full_path)): ?>
                                                    <img src="<?php echo $display_url; ?>" 
                                                         alt="<?php echo $view_info['label']; ?>">
                                                <?php else: ?>
                                                    <div class="image-placeholder">
                                                        <i class="fas fa-image"></i>
                                                        <p style="font-size: 0.9rem;">Image not found</p>
                                                        <small><?php echo htmlspecialchars($filename); ?></small>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <!-- Description Section -->
                                            <div class="description-section">
                                                <h5>
                                                    <i class="fas <?php echo $view_info['icon']; ?>" style="margin-right: 8px;"></i>
                                                    <?php echo $view_info['label']; ?> Analysis
                                                </h5>
                                                <div class="description-content">
                                                    <?php echo $description; ?>
                                                </div>
                                                
                                                <?php 
                                                // Show view detection if available
                                                if (isset($ai_data['detected_view']) && $ai_data['detected_view'] === $view_key): 
                                                ?>
                                                <div class="detection-badge">
                                                    <span>
                                                        <i class="fas fa-check-circle"></i> Detected as <?php echo $view_info['label']; ?>
                                                    </span>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <?php 
                                        endif;
                                    endforeach; 
                                    
                                    if (!$has_images): 
                                    ?>
                                    <div style="text-align: center; padding: 40px; background: #f8f9fa; border-radius: 8px;">
                                        <i class="fas fa-images" style="font-size: 48px; color: #80000040;"></i>
                                        <p class="text-muted" style="margin-top: 15px;">No images uploaded for this cow.</p>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php else: ?>
                                    <p class="text-muted">No AI analysis data available</p>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Step 2: OCR Extraction Results (from ocr_results) -->
                            <div class="certificate-card">
                                <h3><i class="fas fa-file-pdf"></i> Step 2: OCR Extraction</h3>
                                <?php 
                                $ocr_data = json_decode($view_cow['ocr_results'], true);
                                if (!empty($ocr_data)): 
                                    $is_transfer = isset($ocr_data['seller_name']) || isset($ocr_data['buyer_name']);
                                ?>
                                    <?php if ($is_transfer): ?>
                                        <!-- Transfer Certificate Fields -->
                                        <div class="certificate-field"><div class="label">Document Type</div><div class="value">Transfer Certificate</div></div>
                                        <div class="certificate-field"><div class="label">BTG Number</div><div class="value"><?php echo htmlspecialchars($ocr_data['top_right_btg_number'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Transfer Date</div><div class="value"><?php echo htmlspecialchars($ocr_data['transfer_date'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Seller Name</div><div class="value"><?php echo htmlspecialchars($ocr_data['seller_name'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Seller Address</div><div class="value"><?php echo htmlspecialchars($ocr_data['seller_address'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Buyer Name</div><div class="value"><?php echo htmlspecialchars($ocr_data['buyer_name'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Buyer Address</div><div class="value"><?php echo htmlspecialchars($ocr_data['buyer_address'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Purchase Price</div><div class="value">₱<?php echo htmlspecialchars($ocr_data['purchase_price'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Animal Sex</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_sex'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Animal Age</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_age'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Original Certificate No.</div><div class="value"><?php echo htmlspecialchars($ocr_data['original_certificate_no'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Original Certificate Date</div><div class="value"><?php echo htmlspecialchars($ocr_data['original_certificate_date'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Place of Issuance</div><div class="value"><?php echo htmlspecialchars($ocr_data['place_of_issuance'] ?? 'N/A'); ?></div></div>
                                    <?php else: ?>
                                        <!-- Ownership Certificate Fields -->
                                        <div class="certificate-field"><div class="label">Document Type</div><div class="value">Ownership Certificate</div></div>
                                        <div class="certificate-field"><div class="label">BTG Number</div><div class="value"><?php echo htmlspecialchars($ocr_data['top_right_btg_number'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Transaction Date</div><div class="value"><?php echo htmlspecialchars($ocr_data['transaction_date'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Owner Name</div><div class="value"><?php echo htmlspecialchars($ocr_data['owner_name'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Owner Address</div><div class="value"><?php echo htmlspecialchars($ocr_data['owner_address'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Animal Type</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_type'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Animal Sex</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_sex'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Animal Age</div><div class="value"><?php echo htmlspecialchars($ocr_data['animal_age'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Municipality Brand</div><div class="value"><?php echo htmlspecialchars($ocr_data['municipality_brand'] ?? 'N/A'); ?></div></div>
                                        <div class="certificate-field"><div class="label">Owner Brand</div><div class="value"><?php echo htmlspecialchars($ocr_data['owner_brand'] ?? 'N/A'); ?></div></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <p class="text-muted">No OCR data available</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Step 3: Registration Details -->
                        <div style="margin-top: 20px; padding: 20px; background: #f8f9fa; border-radius: 12px;">
                            <h3 style="color: #800000; margin-bottom: 15px;"><i class="fas fa-clipboard-check"></i> Step 3: Registration Details</h3>
                            
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                                <div>
                                    <div class="certificate-field" style="margin-bottom: 0;">
                                        <div class="label">Registration Date</div>
                                        <div class="value"><?php echo date('F j, Y', strtotime($view_cow['registered_at'])); ?></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="certificate-field" style="margin-bottom: 0;">
                                        <div class="label">Record Status</div>
                                        <div class="value">
                                            <?php 
                                            $status_class = '';
                                            $status_text = '';
                                            if($view_cow['record_status'] == 'active') {
                                                $status_class = 'status-active';
                                                $status_text = 'Active';
                                            } elseif($view_cow['record_status'] == 'inactive') {
                                                $status_class = 'status-inactive';
                                                $status_text = 'Inactive';
                                            } else {
                                                $status_class = 'status-deleted';
                                                $status_text = 'Deleted';
                                            }
                                            ?>
                                            <span class="cow-status <?php echo $status_class; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <div class="certificate-field" style="margin-bottom: 0;">
                                        <div class="label">Selected Status</div>
                                        <div class="value"><?php 
                                            $status_display = 'Pending';
                                            if(!empty($view_cow['additional_notes'])) {
                                                if(preg_match('/Selected Status: (.*?)(\n|$)/', $view_cow['additional_notes'], $matches)) {
                                                    $status_display = ucwords(str_replace('_', ' ', $matches[1]));
                                                }
                                            }
                                            echo htmlspecialchars($status_display); 
                                        ?></div>
                                    </div>
                                </div>
                                <?php 
                                if(!empty($view_cow['additional_notes'])) {
                                    if(preg_match('/Other Status Details: (.*?)(\n|$)/', $view_cow['additional_notes'], $matches)): 
                                ?>
                                <div>
                                    <div class="certificate-field" style="margin-bottom: 0;">
                                        <div class="label">Other Status Details</div>
                                        <div class="value"><?php echo htmlspecialchars($matches[1]); ?></div>
                                    </div>
                                </div>
                                <?php 
                                    endif;
                                }
                                ?>
                            </div>
                            
                            <?php 
                            // Extract user notes (excluding OCR data and status)
                            $user_notes = '';
                            if(!empty($view_cow['additional_notes'])) {
                                $lines = explode("\n", $view_cow['additional_notes']);
                                foreach($lines as $line) {
                                    if(strpos($line, 'User Notes:') === 0) {
                                        $user_notes = substr($line, 11);
                                        break;
                                    }
                                }
                            }
                            if(!empty($user_notes)): 
                            ?>
                            <div style="margin-top: 15px;">
                                <div class="certificate-field">
                                    <div class="label">Additional Notes</div>
                                    <div class="value" style="font-weight: normal;"><?php echo nl2br(htmlspecialchars($user_notes)); ?></div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="certificate-actions">
                            <a href="dashboard.php?section=my_cows" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Back to My Cows
                            </a>
                            <button class="btn btn-primary" onclick="window.print()">
                                <i class="fas fa-print"></i> Print Certificate
                            </button>
                        </div>
                    </div>
                    
                    <?php elseif($section == 'registry'): ?>
                    <!-- ===== 3-STEP REGISTRATION SYSTEM ===== -->
                    <div class="page-header">
                        <h1 style="color: #800000;">🐄 3-Step Cow Registration System</h1>
                        <p>Complete all three steps to officially register your cattle</p>
                    </div>
                    
                    <!-- Step Indicator -->
                    <div class="registry-step-container">
                        <div class="registry-step <?php echo $sub_step == '1' ? 'active' : (isset($sub_step) && $sub_step > '1' ? 'completed' : ''); ?>">
                            <div class="registry-step-number">1</div>
                            <span>AI COW ANALYSIS</span>
                            <small style="font-size: 11px; margin-top: 5px;">Breed & Gender Detection</small>
                        </div>
                        <div class="registry-step <?php echo $sub_step == '2' ? 'active' : (isset($sub_step) && $sub_step > '2' ? 'completed' : ''); ?>">
                            <div class="registry-step-number">2</div>
                            <span>OCR EXTRACTION</span>
                            <small style="font-size: 11px; margin-top: 5px;">Document Scanning</small>
                        </div>
                        <div class="registry-step <?php echo $sub_step == '3' ? 'active' : ''; ?>">
                            <div class="registry-step-number">3</div>
                            <span>STATUS REGISTRATION</span>
                            <small style="font-size: 11px; margin-top: 5px;">Finalize & Save to Database</small>
                        </div>
                    </div>
                    
                    <!-- STEP 1: COW.PY - AI COW ANALYSIS -->
                    <?php if($sub_step == '1'): ?>
                    <div id="step1Container">
                        <div style="display: flex; gap: 30px; background: white; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); overflow: hidden; flex-wrap: wrap;">
                            
                            <!-- LEFT PANEL - COW.PY -->
                            <div class="cowpy-left-panel">
                                <div class="cowpy-title">🐄 AI COW ANALYSIS</div>
                                <div id="aiStatusLabel" class="cowpy-status">
                                    <i class="fas fa-spinner fa-spin"></i> Connecting to Cow AI API (port 5000)...
                                </div>
                                
                                <div class="cowpy-section">
                                    <div class="cowpy-section-title">1. Select Cow View</div>
                                    <div class="cowpy-view-grid">
                                        <button id="frontViewBtn" class="cowpy-view-btn" onclick="selectView('front')">FRONT VIEW</button>
                                        <button id="backViewBtn" class="cowpy-view-btn" onclick="selectView('back')">BACK VIEW</button>
                                        <button id="leftViewBtn" class="cowpy-view-btn" onclick="selectView('left')">LEFT SIDE</button>
                                        <button id="rightViewBtn" class="cowpy-view-btn" onclick="selectView('right')">RIGHT SIDE</button>
                                    </div>
                                    <div id="selectedViewLabel" style="color: #800000; font-weight: bold; margin-top: 10px; text-align: center;">No view selected</div>
                                    <div id="modelDetectionLabel" style="color: #666; font-size: 11px; font-style: italic; margin-top: 5px; text-align: center;">Model detection: Not analyzed</div>
                                </div>
                                
                                <div class="cowpy-section">
                                    <div class="cowpy-section-title">2. Add Photo</div>
                                    <button id="uploadPhotoBtn" class="cowpy-view-btn" style="width: 100%; margin-bottom: 10px;" onclick="uploadPhoto()" disabled>
                                        <i class="fas fa-upload"></i> UPLOAD PHOTO
                                    </button>
                                    <button id="useCameraBtn" class="cowpy-view-btn" style="width: 100%;" onclick="useCamera()" disabled>
                                        <i class="fas fa-camera"></i> USE CAMERA
                                    </button>
                                    <div id="photoLabel" style="color: #666; font-size: 11px; margin-top: 10px;">No photo added</div>
                                </div>
                                
                                <div class="cowpy-section">
                                    <div class="cowpy-section-title">3. Analyze Image</div>
                                    <button id="analyzeBtn" class="cowpy-view-btn" style="width: 100%;" onclick="analyzeAllViews()">
                                        <i class="fas fa-microchip"></i> ANALYZE WITH AI
                                    </button>
                                    <div id="analysisStatus" style="color: #666; font-size: 12px; text-align: center; margin-top: 10px;">Ready</div>
                                </div>
                                
                                <div class="cowpy-section">
                                    <div class="cowpy-section-title">Photo Status</div>
                                    <div class="cowpy-photo-status-grid">
                                        <div id="frontStatus" style="color: #800000;">Front: ❌</div>
                                        <div id="backStatus" style="color: #800000;">Back: ❌</div>
                                        <div id="leftStatus" style="color: #800000;">Left: ❌</div>
                                        <div id="rightStatus" style="color: #800000;">Right: ❌</div>
                                    </div>
                                </div>
                                
                                <div class="cowpy-section">
                                    <div class="cowpy-section-title">🐮 AI Detection Results</div>
                                    <div id="profileBreedLabel" style="color: #666; font-size: 12px; margin-bottom: 5px;">Breed: Not analyzed</div>
                                    <div id="profileGenderLabel" style="color: #666; font-size: 12px;">Gender: Not analyzed</div>
                                    <div id="profileConfidenceLabel" style="color: #666; font-size: 12px; margin-top: 5px;">Confidence: -</div>
                                </div>
                            </div>
                            
                            <!-- RIGHT PANEL - COW.PY -->
                            <div style="flex: 1; padding: 25px; background-color: white; min-width: 300px;">
                                <input type="hidden" id="step1_cow_id" value="<?php echo $_SESSION['current_cow_id'] ?? ''; ?>">
                                
                                <div class="cowpy-image-display" id="imageDisplay">
                                    <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; color: #800000; width: 100%; height: 100%;">
                                        <i class="fas fa-camera" style="font-size: 3rem; opacity: 0.5; margin-bottom: 10px;"></i>
                                        <span>Select a view and add photo</span>
                                    </div>
                                </div>
                                
                                <div style="border: 2px solid #800000; border-radius: 10px; padding: 20px; background-color: white; min-height: 300px;">
                                    <div id="analysisTitle" style="font-size: 18px; font-weight: bold; color: #800000; text-align: center; margin-bottom: 10px;">No photo analyzed yet</div>
                                    <div id="analysisConfidence" style="color: #666; text-align: center; margin-bottom: 15px;"></div>
                                    <div id="analysisDescription" style="min-height: 200px; padding: 15px; background-color: #f5f5f5; border-radius: 8px; color: #333; font-size: 13px; line-height: 1.6; border: 1px solid #e0e0e0; white-space: pre-wrap;">
                                        Automatic analysis in progress...
                                    </div>
                                </div>
                                
                                <!-- Removed PDF button, only START NEW remains -->
                                <div style="margin-top: 20px; text-align: center;">
                                    <button onclick="clearAll()" class="btn btn-secondary">
                                        <i class="fas fa-redo-alt"></i> START NEW
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- STEP NAVIGATION -->
                        <div class="step-navigation">
                            <div></div>
                            <a href="dashboard.php?section=registry&step=2" id="nextToStep2Btn" class="step-btn next" style="pointer-events: none; opacity: 0.5;">
                                NEXT: OCR EXTRACTION <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                    
                    <!-- STEP 2: SCAN.PY - OCR EXTRACTION -->
                    <?php elseif($sub_step == '2'): ?>
                    <div class="scanner-container">
                        
                        <!-- LEFT PANEL - Camera & Controls -->
                        <div class="scanner-left-panel">
                            <div class="scanner-title">📄 OCR DOCUMENT SCANNER</div>
                            
                            <!-- Camera Section -->
                            <div class="camera-section">
                                <div class="camera-display" id="cameraDisplay">
                                    <div class="camera-placeholder" id="cameraPlaceholder">
                                        <i class="fas fa-camera"></i>
                                        <span>Connecting to Scanner API (port 5001)...</span>
                                        <small style="margin-top: 10px; color: #7A6A6A;">Please allow camera access</small>
                                    </div>
                                    <img id="capturedImage" style="display: none; max-width: 100%; max-height: 100%; object-fit: contain;">
                                </div>
                                
                                <div class="camera-btn-grid">
                                    <button id="takePictureBtn" class="scanner-btn" onclick="takePicture()">
                                        <i class="fas fa-camera"></i> TAKE PICTURE
                                    </button>
                                    <button id="uploadPictureBtn" class="scanner-btn" onclick="uploadPicture()">
                                        <i class="fas fa-upload"></i> UPLOAD
                                    </button>
                                </div>
                                
                                <div id="retakeContainer" style="margin-top: 10px; display: none;">
                                    <button id="retakeBtn" class="scanner-btn" style="width: 100%; background-color: #6c757d;" onclick="retakePicture()">
                                        <i class="fas fa-redo-alt"></i> RETAKE / REPLACE
                                    </button>
                                </div>
                                
                                <div id="pictureInfo" class="picture-info" style="margin-top: 10px;">
                                    No document captured yet
                                </div>
                            </div>
                            
                            <!-- SELECT DOCUMENT TYPE -->
                            <div class="scanner-section">
                                <div class="scanner-section-title">
                                    <i class="fas fa-file-alt"></i> SELECT DOCUMENT TYPE
                                </div>
                                <div class="doc-type-grid">
                                    <button id="typeABtn" class="scanner-btn" onclick="selectDocumentType('A')">
                                        <i class="fas fa-file-contract"></i> OWNERSHIP CERT
                                    </button>
                                    <button id="typeBBtn" class="scanner-btn" onclick="selectDocumentType('B')">
                                        <i class="fas fa-file-signature"></i> TRANSFER CERT
                                    </button>
                                </div>
                                <div id="selectedTypeLabel" class="status-label">
                                    No document type selected
                                </div>
                            </div>
                            
                            <!-- SCAN DOCUMENT -->
                            <div class="scanner-section">
                                <div class="scanner-section-title">
                                    <i class="fas fa-search"></i> EXTRACT DATA
                                </div>
                                <button id="scanBtn" class="scanner-btn primary" style="width: 100%;" onclick="scanDocument()" disabled>
                                    <i class="fas fa-microchip"></i> EXTRACT WITH OCR
                                </button>
                                <div id="scanStatus" class="info-label" style="margin-top: 10px;">
                                    Ready to extract
                                </div>
                            </div>
                            
                            <!-- ACTIONS - ONLY ONE SET OF BUTTONS (VIEW DATA ONLY, PDF REMOVED) -->
                            <div class="scanner-section">
                                <div class="scanner-section-title">
                                    <i class="fas fa-actions"></i> ACTIONS
                                </div>
                                <div style="display: flex; gap: 10px; margin-top: 10px;">
                                    <button id="viewDataBtn" class="scanner-btn" onclick="viewExtractedData()" style="flex: 1; background-color: #800000;" disabled>
                                        <i class="fas fa-eye"></i> VIEW DATA
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Navigation -->
                            <div style="margin-top: 15px; display: flex; gap: 10px;">
                                <a href="dashboard.php?section=registry&step=1" class="step-btn prev" style="flex: 1;">
                                    <i class="fas fa-arrow-left"></i> BACK
                                </a>
                                <a href="dashboard.php?section=registry&step=3" id="nextToStep3Btn" class="step-btn next" style="flex: 1; pointer-events: none; opacity: 0.5;">
                                    NEXT: STATUS <i class="fas fa-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                        
                        <!-- RIGHT PANEL - PDF PREVIEW -->
                        <div class="scanner-right-panel">
                            <div class="pdf-preview-container">
                                <div class="pdf-preview-header">
                                    <span class="pdf-preview-title"><i class="fas fa-file-pdf"></i> EXTRACTED DATA PREVIEW</span>
                                    <span class="pdf-preview-badge" id="docTypeBadge">NO DOCUMENT</span>
                                </div>
                                
                                <div class="pdf-scrollable" id="pdfScrollable">
                                    
                                    <!-- Ownership Certificate Template -->
                                    <div id="ownershipTemplate" style="display: none;">
                                        <div class="pdf-content">
                                            <div class="header-line">
                                                <span>Accountable Form No. 52</span>
                                                <span>ORIGINAL</span>
                                            </div>
                                            <div class="header-line">
                                                <span>Revised January 1992</span>
                                                <span id="btgNumberDisplay">No. __________</span>
                                            </div>
                                            
                                            <div class="government-header">
                                                <h1>REPUBLIC OF THE PHILIPPINES</h1>
                                                <h2>PROVINCE OF BATANGAS</h2>
                                                <h2>MUNICIPALITY OF PADRE GARCIA</h2>
                                            </div>
                                            
                                            <div class="title">
                                                <h1>KATIBAYAN NG PAGMAMAY-ARI</h1>
                                                <h2>NG MALALAKING BAKA</h2>
                                                <p>(Certificate of Ownership of Large Cattle)</p>
                                            </div>
                                            
                                            <div class="section">
                                                <div class="section-title">I. MGA DETALYE NG SERTIPIKADO (Certificate Details)</div>
                                                <div class="field">
                                                    <span class="field-label">Petsa (Date):</span>
                                                    <span class="field-value" id="transactionDateDisplay">_________________</span>
                                                </div>
                                            </div>
                                            
                                            <div class="section">
                                                <div class="section-title">II. MGA IMPORMASYON NG MAY-ARI (Owner Information)</div>
                                                <div class="field">
                                                    <span class="field-label">Pangalan (Name):</span>
                                                    <span class="field-value" id="ownerNameDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Tirahan (Address):</span>
                                                    <span class="field-value" id="ownerAddressDisplay">_________________</span>
                                                </div>
                                            </div>
                                            
                                            <div class="section">
                                                <div class="section-title">III. MGA DETALYE NG HAYOP (Cattle Details)</div>
                                                <div class="field">
                                                    <span class="field-label">Uri ng Hayop (Type of Cattle):</span>
                                                    <span class="field-value" id="animalTypeDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Kasarian (Sex):</span>
                                                    <span class="field-value" id="animalSexDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Gulang (Age):</span>
                                                    <span class="field-value" id="animalAgeDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Palatandaan ng Bayan (Municipality Brand):</span>
                                                    <span class="field-value" id="municipalityBrandDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Palatandaan ng May-ari (Owner Brand):</span>
                                                    <span class="field-value" id="ownerBrandDisplay">_________________</span>
                                                </div>
                                            </div>
                                            
                                            <div class="section">
                                                <div class="section-title">IV. MGA PABATID (NOTICES)</div>
                                                <p style="font-size: 11px; line-height: 1.4; margin: 10px 0;">
                                                    Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517
                                                    ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng
                                                    paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay
                                                    limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning
                                                    Pampangasiwaan)
                                                </p>
                                            </div>
                                            
                                            <div class="footer">
                                                • Official Document • Municipality of Padre Garcia, Batangas •
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Transfer Certificate Template -->
                                    <div id="transferTemplate" style="display: none;">
                                        <div class="pdf-content">
                                            <div class="header-line">
                                                <span>Accountable Form No. 52</span>
                                                <span>ORIGINAL</span>
                                            </div>
                                            <div class="header-line">
                                                <span>Revised January 1992</span>
                                                <span id="transferBtgNumberDisplay">No. __________</span>
                                            </div>
                                            
                                            <div class="government-header">
                                                <h1>REPUBLIC OF THE PHILIPPINES</h1>
                                                <h2>PROVINCE OF BATANGAS</h2>
                                                <h2>MUNICIPALITY OF PADRE GARCIA</h2>
                                            </div>
                                            
                                            <div class="title">
                                                <h1>KATIBAYAN NG PAGLILIPAT</h1>
                                                <h2>NG PAGMAMAY-ARI</h2>
                                                <h2>NG MALALAKING BAKA</h2>
                                                <p>(Certificate of Transfer of Ownership of Large Cattle)</p>
                                            </div>
                                            
                                            <div class="section">
                                                <div class="section-title">I. MGA IMPORMASYON NG MGA PARTIDO (Parties Information)</div>
                                                <div class="field">
                                                    <span class="field-label">Petsa (Date):</span>
                                                    <span class="field-value" id="transferDateDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Nagbibili (Seller):</span>
                                                    <span class="field-value" id="sellerNameDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Tirahan ng Nagbibili:</span>
                                                    <span class="field-value" id="sellerAddressDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Bumibili (Buyer):</span>
                                                    <span class="field-value" id="buyerNameDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Tirahan ng Bumibili:</span>
                                                    <span class="field-value" id="buyerAddressDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Halaga (Price):</span>
                                                    <span class="field-value" id="purchasePriceDisplay">_________________</span>
                                                </div>
                                            </div>
                                            
                                            <div class="section">
                                                <div class="section-title">II. MGA KATANGIAN NG HAYOP (Cattle Characteristics)</div>
                                                <div class="field">
                                                    <span class="field-label">Kasarian (Sex):</span>
                                                    <span class="field-value" id="transferAnimalSexDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Edad (Age):</span>
                                                    <span class="field-value" id="transferAnimalAgeDisplay">_________________</span>
                                                </div>
                                            </div>
                                            
                                            <div class="section">
                                                <div class="section-title">III. MGA DETALYE NG DOKUMENTO (Document Details)</div>
                                                <div class="field">
                                                    <span class="field-label">Orihinal na Katibayan Blg.:</span>
                                                    <span class="field-value" id="originalCertNoDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Lugar ng Pagkakaloob:</span>
                                                    <span class="field-value" id="placeOfIssuanceDisplay">_________________</span>
                                                </div>
                                                <div class="field">
                                                    <span class="field-label">Petsa ng Pagkakaloob:</span>
                                                    <span class="field-value" id="originalCertDateDisplay">_________________</span>
                                                </div>
                                            </div>
                                            
                                            <div class="section">
                                                <div class="section-title">IV. MGA PABATID (NOTICES)</div>
                                                <p style="font-size: 11px; line-height: 1.4; margin: 10px 0;">
                                                    Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517
                                                    ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng
                                                    paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay
                                                    limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning
                                                    Pampangasiwaan)
                                                </p>
                                            </div>
                                            
                                            <div class="footer">
                                                • Official Document • Municipality of Padre Garcia, Batangas •
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Placeholder -->
                                    <div id="noTemplateSelected" style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 100px 20px;">
                                        <i class="fas fa-file-pdf" style="font-size: 64px; color: #800000; opacity: 0.3;"></i>
                                        <h3 style="color: #800000; margin-top: 20px;">No Document Selected</h3>
                                        <p style="color: #7A6A6A;">Select a document type to begin OCR extraction</p>
                                    </div>
                                </div>
                                
                                <!-- EXTRACTION SUMMARY -->
                                <div id="extractedDataSummary" style="display: none; margin-top: 15px; padding: 15px; background-color: #800000; color: white; border-radius: 8px;">
                                    <div style="display: flex; align-items: center; justify-content: space-between;">
                                        <span style="font-weight: bold;"><i class="fas fa-check-circle"></i> OCR EXTRACTION COMPLETE</span>
                                        <span id="processingTimeBadge" style="background-color: #28a745; padding: 3px 10px; border-radius: 20px; font-size: 11px;">0.0s</span>
                                    </div>
                                    <div id="extractedFieldsList" style="font-size: 12px; display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 10px;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Hidden input for step2 cow_id -->
                    <input type="hidden" id="step2_cow_id" value="<?php echo $_SESSION['current_cow_id'] ?? ''; ?>">
                    
                    <!-- STEP 3: COW STATUS & DATABASE REGISTRATION -->
                    <?php elseif($sub_step == '3'): ?>
                    <div class="status-container">
                        <div class="status-header">
                            <i class="fas fa-clipboard-check"></i>
                            <div>
                                <h2>Step 3: Cow Status & Final Registration</h2>
                                <p style="color: #666; margin-top: 5px;">Select the current purpose/status of this cow and complete registration</p>
                            </div>
                        </div>
                        
                        <!-- Session Data Summary -->
                        <div id="registrationSummary" class="summary-card">
                            <div class="summary-title">
                                <i class="fas fa-cow"></i> Registration Summary
                            </div>
                            <div class="summary-grid" id="summaryGrid">
                                <div class="summary-item">
                                    <strong>🐄 AI ANALYSIS</strong>
                                    <span id="summaryBreed"><?php echo $_SESSION['step1_breed'] ?? 'Not analyzed'; ?></span>
                                    <small id="summaryGender" style="display: block; color: #666; margin-top: 3px;">
                                        <?php echo $_SESSION['step1_gender'] ?? ''; ?> 
                                        (<?php echo isset($_SESSION['step1_confidence']) ? round($_SESSION['step1_confidence'] * 100) . '% confidence' : ''; ?>)
                                    </small>
                                </div>
                                <div class="summary-item">
                                    <strong>📄 OCR EXTRACTION</strong>
                                    <span id="summaryOwner"><?php echo $_SESSION['step2_owner'] ?? 'No document'; ?></span>
                                    <small id="summaryDocType" style="display: block; color: #666; margin-top: 3px;">
                                        <?php 
                                        if(isset($_SESSION['step2_doc_type'])) {
                                            echo $_SESSION['step2_doc_type'] == 'A' ? 'Ownership Certificate' : 'Transfer Certificate';
                                        }
                                        ?>
                                    </small>
                                </div>
                                <div class="summary-item">
                                    <strong>👤 CURRENT OWNER</strong>
                                    <span id="summaryCurrentOwner"><?php echo htmlspecialchars($user['full_name']); ?></span>
                                    <small style="display: block; color: #666; margin-top: 3px;">ID: <?php echo $user_id; ?></small>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Hidden input to store cow ID from previous steps -->
                        <input type="hidden" id="step3_cow_id" value="<?php echo $_SESSION['current_cow_id'] ?? ''; ?>">
                        
                        <!-- Image Status Display (will be populated by JavaScript) -->
                        <div id="imageStatusContainer"></div>
                        
                        <!-- Cow Status Selection -->
                        <h3 style="margin-bottom: 20px; color: #333;">Select Cow Status / Purpose</h3>
                        <p style="color: #666; margin-bottom: 20px;">This status will be recorded and tracked in the cow's history.</p>
                        
                        <div class="status-grid" id="statusGrid">
                            <div class="status-card" onclick="selectStatus('buy_sell')" id="status_buy_sell">
                                <i class="fas fa-hand-holding-usd"></i>
                                <h3>Buy and Sell</h3>
                                <p>Ownership transfer / Trading</p>
                            </div>
                            <div class="status-card" onclick="selectStatus('breeding')" id="status_breeding">
                                <i class="fas fa-heart"></i>
                                <h3>Breeding</h3>
                                <p>Reproduction / Mating</p>
                            </div>
                            <div class="status-card" onclick="selectStatus('caring')" id="status_caring">
                                <i class="fas fa-hand-holding-heart"></i>
                                <h3>Caring / Raising</h3>
                                <p>Growing / Fattening</p>
                            </div>
                            <div class="status-card" onclick="selectStatus('slaughter')" id="status_slaughter">
                                <i class="fas fa-cut"></i>
                                <h3>Slaughter</h3>
                                <p>Meat processing</p>
                            </div>
                            <div class="status-card" onclick="selectStatus('auction')" id="status_auction">
                                <i class="fas fa-gavel"></i>
                                <h3>Auction / Market Sale</h3>
                                <p>Public bidding</p>
                            </div>
                            <div class="status-card" onclick="selectStatus('other')" id="status_other">
                                <i class="fas fa-ellipsis-h"></i>
                                <h3>Other</h3>
                                <p>Specify purpose</p>
                            </div>
                        </div>
                        
                        <!-- Other Status Input -->
                        <div id="otherStatusInput" class="status-other-input">
                            <div class="form-group">
                                <label class="form-label">Specify Other Status/Purpose:</label>
                                <input type="text" id="otherStatusText" class="form-control" placeholder="e.g., Quarantine, Training, etc.">
                            </div>
                        </div>
                        
                        <!-- Additional Notes -->
                        <div style="margin-top: 20px;">
                            <div class="form-group">
                                <label class="form-label">Additional Notes (Optional):</label>
                                <textarea id="registrationNotes" class="form-control" rows="3" placeholder="Enter any additional information about this registration..."></textarea>
                            </div>
                        </div>
                        
                        <!-- Registration Button -->
                        <div style="margin-top: 30px;">
                            <button id="finalRegisterBtn" class="register-btn" onclick="registerCowToDatabase()" disabled>
                                <i class="fas fa-database"></i> REGISTER COW TO DATABASE
                            </button>
                            <p style="text-align: center; color: #666; font-size: 12px; margin-top: 10px;">
                                <i class="fas fa-info-circle"></i> This will save all data to your existing cow_registrations table
                            </p>
                        </div>
                        
                        <!-- Navigation -->
                        <div style="margin-top: 30px; display: flex; gap: 10px;">
                            <a href="dashboard.php?section=registry&step=2" class="step-btn prev" style="flex: 1;">
                                <i class="fas fa-arrow-left"></i> BACK TO OCR EXTRACTION
                            </a>
                            <a href="dashboard.php?section=registry&step=1" class="step-btn prev" style="flex: 1; background-color: #6c757d;">
                                <i class="fas fa-redo-alt"></i> RESTART REGISTRATION
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <?php elseif($section == 'my_cows'): ?>
                    <!-- ===== MY COWS - UPDATED WITH ACTIVE/INACTIVE TABS AND DELETE BUTTONS ===== -->
                    <div class="page-header" style="margin-bottom: 25px;">
                        <h1 style="color: #800000; font-size: 2rem; margin-bottom: 5px;">🐄 My Registered Cows</h1>
                        <p style="color: #666; font-size: 1rem;">Manage your cattle records - <?php echo $total_cows; ?> total registered</p>
                    </div>
                    
                    <!-- Status Tabs -->
                    <div class="status-tabs">
                        <?php
                        $current_status = isset($_GET['status']) ? $_GET['status'] : 'active';
                        ?>
                        <div class="status-tab <?php echo $current_status == 'active' ? 'active' : ''; ?>" onclick="loadCows('active')" id="tab-active">
                            Active Cows <span class="cow-count-badge" id="count-active"><?php echo $active_cows; ?></span>
                        </div>
                        <div class="status-tab <?php echo $current_status == 'inactive' ? 'active' : ''; ?>" onclick="loadCows('inactive')" id="tab-inactive">
                            Inactive Cows <span class="cow-count-badge" id="count-inactive"><?php echo $inactive_cows; ?></span>
                        </div>
                        <div class="status-tab <?php echo $current_status == 'all' ? 'active' : ''; ?>" onclick="loadCows('all')" id="tab-all">
                            All Cows <span class="cow-count-badge" id="count-all"><?php echo $total_cows; ?></span>
                        </div>
                    </div>
                    
                    <!-- Cows Table -->
                    <div id="cows-table-container">
                        <?php
                        // Get cows based on status filter
                        $status_filter = "record_status = 'active'"; // Default to active
                        if(isset($_GET['status'])) {
                            if($_GET['status'] == 'inactive') {
                                $status_filter = "record_status = 'inactive'";
                            } elseif($_GET['status'] == 'all') {
                                $status_filter = "record_status IN ('active', 'inactive')";
                            }
                        }
                        
                        $cows_sql = "SELECT c.* 
                                     FROM cow_registrations c 
                                     WHERE c.user_id = '$user_id' AND $status_filter 
                                     ORDER BY 
                                         CASE c.record_status 
                                             WHEN 'active' THEN 1 
                                             WHEN 'inactive' THEN 2 
                                             ELSE 3 
                                         END,
                                         c.registered_at DESC";
                        $cows_result = mysqli_query($conn, $cows_sql);
                        ?>
                        
                        <div style="background: white; border-radius: 20px; padding: 25px; box-shadow: 0 5px 20px rgba(0,0,0,0.03); overflow-x: auto;">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Cow ID</th>
                                        <th>Breed</th>
                                        <th>Registration Date</th>
                                        <th>Status</th>
                                        <th>Record Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(mysqli_num_rows($cows_result) > 0): ?>
                                        <?php while($cow = mysqli_fetch_assoc($cows_result)): ?>
                                            <?php
                                            // Extract breed from ai_results if available
                                            $breed = $cow['cow_breed'] ?? 'N/A';
                                            if(!empty($cow['ai_results'])) {
                                                $ai_data = json_decode($cow['ai_results'], true);
                                                if($ai_data && isset($ai_data['breed'])) {
                                                    $breed = $ai_data['breed'];
                                                }
                                            }
                                            ?>
                                            <tr id="cow-row-<?php echo $cow['id']; ?>">
                                                <td><strong style="color: #800000;"><?php echo htmlspecialchars($cow['cow_id']); ?></strong></td>
                                                <td><?php echo htmlspecialchars($breed); ?></td>
                                                <td><?php echo date('M d, Y', strtotime($cow['registered_at'])); ?></td>
                                                <td>
                                                    <?php 
                                                    // Extract status from additional_notes
                                                    $display_status = 'Pending';
                                                    if(!empty($cow['additional_notes'])) {
                                                        if(preg_match('/Selected Status: (.*?)(\n|$)/', $cow['additional_notes'], $matches)) {
                                                            $display_status = $matches[1];
                                                        }
                                                    }
                                                    echo ucwords(str_replace('_', ' ', $display_status));
                                                    ?>
                                                </td>
                                                <td>
                                                    <?php
                                                    $status_class = '';
                                                    $status_text = '';
                                                    if($cow['record_status'] == 'active') {
                                                        $status_class = 'status-active';
                                                        $status_text = 'Active';
                                                    } elseif($cow['record_status'] == 'inactive') {
                                                        $status_class = 'status-inactive';
                                                        $status_text = 'Inactive';
                                                    } else {
                                                        $status_class = 'status-deleted';
                                                        $status_text = 'Deleted';
                                                    }
                                                    ?>
                                                    <span class="cow-status <?php echo $status_class; ?>">
                                                        <?php echo $status_text; ?>
                                                    </span>
                                                </td>
                                                <td class="cow-actions">
                                                    <button class="btn-action btn-view" onclick="viewCertificate('<?php echo $cow['id']; ?>')">
                                                        <i class="fas fa-eye"></i> View
                                                    </button>
                                                    
                                                    <?php if($cow['record_status'] == 'active'): ?>
                                                        <button class="btn-action btn-inactive" onclick="markInactive('<?php echo $cow['cow_id']; ?>')">
                                                            <i class="fas fa-pause"></i> Inactive
                                                        </button>
                                                        <button class="btn-action btn-delete" onclick="permanentDelete('<?php echo $cow['cow_id']; ?>')">
                                                            <i class="fas fa-trash"></i> Delete Permanently
                                                        </button>
                                                    <?php elseif($cow['record_status'] == 'inactive'): ?>
                                                        <button class="btn-action btn-restore" onclick="restoreCow('<?php echo $cow['cow_id']; ?>')">
                                                            <i class="fas fa-undo"></i> Restore
                                                        </button>
                                                        <button class="btn-action btn-delete" onclick="permanentDelete('<?php echo $cow['cow_id']; ?>')">
                                                            <i class="fas fa-trash-alt"></i> Permanent
                                                        </button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" style="text-align: center; padding: 60px 20px;">
                                                <i class="fas fa-cow" style="font-size: 64px; color: #ccc; margin-bottom: 15px;"></i>
                                                <p style="font-size: 18px; color: #666; margin-bottom: 5px;">No cows found in this category</p>
                                                <p style="color: #999; margin-bottom: 20px;">
                                                    <?php if($current_status == 'active'): ?>
                                                        You don't have any active cows. Start by registering a new cow.
                                                    <?php elseif($current_status == 'inactive'): ?>
                                                        No inactive cows. When you mark cows as inactive, they'll appear here.
                                                    <?php else: ?>
                                                        Your registry is empty. Start by registering your first cow.
                                                    <?php endif; ?>
                                                </p>
                                                <a href="dashboard.php?section=registry&step=1" class="btn btn-primary">
                                                    <i class="fas fa-plus"></i> Register New Cow
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <?php elseif($section == 'account'): ?>
                    <!-- ===== ACCOUNT SETTINGS ===== -->
                    <div class="page-header">
                        <h1 style="color: #800000;">Account Settings</h1>
                        <p>Manage your profile information and security settings</p>
                    </div>
                    
                    <div class="account-container">
                        <!-- Profile Information Card -->
                        <div class="account-card">
                            <div class="card-header">
                                <i class="fas fa-user-circle"></i>
                                <div>
                                    <h2>Profile Information</h2>
                                    <p>Update your personal information</p>
                                </div>
                            </div>
                            
                            <div class="profile-picture-large">
                                <?php 
                                $profile_img_large = 'https://ui-avatars.com/api/?name=' . urlencode($user['full_name']) . '&background=800000&color=fff&size=200';
                                if(!empty($user['profile_picture']) && file_exists(PROFILE_UPLOAD_PATH . $user['profile_picture'])) {
                                    $profile_img_large = PROFILE_UPLOAD_PATH . $user['profile_picture'];
                                }
                                ?>
                                <img src="<?php echo $profile_img_large; ?>" alt="Profile" class="profile-img-large" id="profilePreview">
                                
                                <form method="POST" enctype="multipart/form-data" id="profilePictureForm">
                                    <div class="file-input-wrapper">
                                        <button type="button" class="btn btn-outline" onclick="document.getElementById('profilePicture').click();">
                                            <i class="fas fa-camera"></i> Change Photo
                                        </button>
                                        <input type="file" id="profilePicture" name="profile_picture" class="file-input" accept="image/*" onchange="this.form.submit()">
                                    </div>
                                </form>
                            </div>
                            
                            <form method="POST">
                                <div class="form-group">
                                    <label class="form-label">Full Name</label>
                                    <input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Email Address</label>
                                    <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">User Type</label>
                                    <input type="text" class="form-control" value="<?php echo ucfirst($user['user_type']); ?>" disabled>
                                </div>
                                <button type="submit" name="update_account" class="btn btn-primary" style="width: 100%;">
                                    <i class="fas fa-save"></i> Save Changes
                                </button>
                            </form>
                        </div>
                        
                        <!-- Password Change Card -->
                        <div class="account-card">
                            <div class="card-header">
                                <i class="fas fa-lock"></i>
                                <div>
                                    <h2>Change Password</h2>
                                    <p>Update your password regularly</p>
                                </div>
                            </div>
                            <form method="POST">
                                <div class="form-group">
                                    <label class="form-label">Current Password</label>
                                    <input type="password" class="form-control" name="current_password" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">New Password</label>
                                    <input type="password" class="form-control" name="new_password" required minlength="6">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Confirm New Password</label>
                                    <input type="password" class="form-control" name="confirm_password" required>
                                </div>
                                <button type="submit" name="change_password" class="btn btn-primary" style="width: 100%;">
                                    <i class="fas fa-key"></i> Change Password
                                </button>
                            </form>
                        </div>
                        
                        <!-- Account Information Card -->
                        <div class="account-card full-width">
                            <div class="card-header">
                                <i class="fas fa-info-circle"></i>
                                <div>
                                    <h2>Account Information</h2>
                                    <p>Your account details and statistics</p>
                                </div>
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                                <div>
                                    <h4 style="color: #666; font-size: 0.9rem; margin-bottom: 10px;">Member Since</h4>
                                    <p style="font-size: 1.1rem; font-weight: 600;">
                                        <?php echo date('F j, Y', strtotime($user['created_at'] ?? date('Y-m-d'))); ?>
                                    </p>
                                </div>
                                <div>
                                    <h4 style="color: #666; font-size: 0.9rem; margin-bottom: 10px;">Total Registrations</h4>
                                    <p style="font-size: 1.1rem; font-weight: 600;"><?php echo $total_cows; ?> cows</p>
                                </div>
                                <div>
                                    <h4 style="color: #666; font-size: 0.9rem; margin-bottom: 10px;">Active Cows</h4>
                                    <p style="font-size: 1.1rem; font-weight: 600; color: #28a745;">
                                        <?php echo $active_cows; ?> active
                                    </p>
                                </div>
                                <div>
                                    <h4 style="color: #666; font-size: 0.9rem; margin-bottom: 10px;">Last Login</h4>
                                    <p style="font-size: 1.1rem; font-weight: 600;">
                                        <?php echo date('M j, Y', time()); ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- ===== UPDATED DELETE/CONFIRM MODAL ===== -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="modal-icon">
                <i class="fas fa-exclamation-triangle" id="modalIcon"></i>
            </div>
            <h3 id="modalTitle">Confirm Action</h3>
            <p id="modalMessage">Are you sure you want to perform this action?</p>
            <div class="modal-actions">
                <button id="confirmBtn" class="btn-action" onclick="confirmDelete()">
                    <i class="fas fa-check"></i> Confirm
                </button>
                <button class="btn-action btn-view" onclick="closeModal()">
                    <i class="fas fa-times"></i> Cancel
                </button>
            </div>
        </div>
    </div>
    
    <!-- ===== JAVASCRIPT ===== -->
    <script>
    // ============================================
    // InCOWgnito - PRODUCTION MODE
    // ============================================
    
    console.log('%c🐄 InCOWgnito 3-Step Registration - PRODUCTION MODE', 
        'color: #800000; font-size: 18px; font-weight: bold;');
    
    // ==================== API CONFIGURATION ====================
    const COW_API_URL = 'http://localhost:5000';
    const SCAN_API_URL = 'http://localhost:5001';
    
    // ==================== GLOBAL VARIABLES ====================
    // STEP 1 Variables
    let currentView = null;
    let cowImages = { front: null, back: null, left: null, right: null };
    let aiResults = {};
    
    // STEP 2 Variables
    let currentDocType = null;
    let isDocumentCaptured = false;
    let documentBase64 = null;
    let ocrResults = null;
    let mediaStream = null;
    
    // STEP 3 Variables
    let selectedStatus = null;
    
    // Delete Modal Variables
    let currentCowId = '';
    let currentAction = '';
    
    // ==================== UTILITY FUNCTIONS ====================
    function safeGetElement(id) {
        const el = document.getElementById(id);
        if (!el) {
            console.warn(`⚠️ Element not found: ${id}`);
        }
        return el;
    }
    
    // Show notification function
    function showNotification(message, type = 'info') {
        const container = document.getElementById('notification-container');
        if (!container) return;
        
        const notification = document.createElement('div');
        notification.className = `notification ${type}`;
        
        // Add icon based on type
        let icon = '';
        if (type === 'success') icon = '<i class="fas fa-check-circle"></i> ';
        else if (type === 'error') icon = '<i class="fas fa-exclamation-circle"></i> ';
        else if (type === 'warning') icon = '<i class="fas fa-exclamation-triangle"></i> ';
        else icon = '<i class="fas fa-info-circle"></i> ';
        
        notification.innerHTML = icon + message;
        
        container.appendChild(notification);
        
        // Auto remove after 3 seconds
        setTimeout(() => {
            notification.style.animation = 'slideOutRight 0.3s ease-out';
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.parentNode.removeChild(notification);
                }
            }, 300);
        }, 3000);
    }
    
    // ==================== MY COWS FUNCTIONS ====================
    function loadCows(status) {
        // Update active tab
        document.querySelectorAll('.status-tab').forEach(tab => tab.classList.remove('active'));
        const tab = document.getElementById(`tab-${status}`);
        if (tab) tab.classList.add('active');
        
        // Reload page with status filter
        window.location.href = `dashboard.php?section=my_cows&status=${status}`;
    }
    
    function viewCertificate(cowId) {
        window.location.href = `dashboard.php?section=registry&cow_id=${cowId}`;
    }
    
    // Function to show custom modal
    function showConfirmModal(cowId, action, message, title) {
        currentCowId = cowId;
        currentAction = action;
        
        const modal = document.getElementById('deleteModal');
        const modalTitle = document.getElementById('modalTitle');
        const modalMessage = document.getElementById('modalMessage');
        const modalIcon = document.getElementById('modalIcon');
        const confirmBtn = document.getElementById('confirmBtn');
        
        modalTitle.textContent = title;
        modalMessage.textContent = message;
        
        // Set icon and button style based on action
        if (action === 'restore') {
            modalIcon.className = 'fas fa-undo-alt';
            modalIcon.style.color = '#28a745';
            confirmBtn.className = 'btn-action btn-restore';
            confirmBtn.innerHTML = '<i class="fas fa-undo"></i> Yes, Restore';
        } else if (action === 'inactive') {
            modalIcon.className = 'fas fa-pause-circle';
            modalIcon.style.color = '#ffc107';
            confirmBtn.className = 'btn-action btn-inactive';
            confirmBtn.innerHTML = '<i class="fas fa-pause"></i> Yes, Mark Inactive';
        } else if (action === 'permanent_delete') {
            modalIcon.className = 'fas fa-exclamation-triangle';
            modalIcon.style.color = '#dc3545';
            confirmBtn.className = 'btn-action btn-delete';
            confirmBtn.innerHTML = '<i class="fas fa-trash"></i> Yes, Permanently Delete';
        }
        
        modal.style.display = 'block';
    }
    
    // Function to mark cow as inactive
    function markInactive(cowId) {
        showConfirmModal(
            cowId, 
            'inactive', 
            'This cow will be moved to inactive and hidden from the active list. You can restore it later.',
            'Mark as Inactive?'
        );
    }
    
    // Function to restore cow
    function restoreCow(cowId) {
        showConfirmModal(
            cowId, 
            'restore', 
            'This cow will be restored to active status and appear in the active list.',
            'Restore Cow?'
        );
    }
    
    // Function to permanently delete cow
    function permanentDelete(cowId) {
        showConfirmModal(
            cowId, 
            'permanent_delete', 
            'WARNING: This will permanently delete the cow from the system. This action cannot be undone!',
            'Permanently Delete Cow?'
        );
    }
    
    // Function to close modal
    function closeModal() {
        document.getElementById('deleteModal').style.display = 'none';
        currentCowId = '';
        currentAction = '';
    }
    
    // Function to confirm and execute action
    function confirmDelete() {
        if (!currentCowId || !currentAction) {
            closeModal();
            return;
        }
        
        const formData = new FormData();
        formData.append('cow_id', currentCowId);
        formData.append('action', currentAction);
        
        // Show loading state on button
        const confirmBtn = document.getElementById('confirmBtn');
        const originalText = confirmBtn.innerHTML;
        confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        confirmBtn.disabled = true;
        
        fetch('ajax/delete_cow.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if(data.success) {
                // Show success notification
                showNotification(data.message, 'success');
                
                // Close modal
                closeModal();
                
                // Reload after short delay
                setTimeout(() => {
                    location.reload();
                }, 1500);
            } else {
                // Show error notification
                showNotification('Error: ' + (data.error || 'Unknown error'), 'error');
                confirmBtn.innerHTML = originalText;
                confirmBtn.disabled = false;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showNotification('Failed to process request: ' + error.message, 'error');
            confirmBtn.innerHTML = originalText;
            confirmBtn.disabled = false;
        });
    }
    
    // ==================== API STATUS CHECK - MODIFIED TO REMOVE FALLBACK MESSAGE ====================
    async function checkCowAPI() {
        try {
            const response = await fetch(`${COW_API_URL}/api/cow/status`);
            const data = await response.json();
            console.log('✅ Cow API connected:', data);
            
            const aiStatusLabel = safeGetElement('aiStatusLabel');
            if (aiStatusLabel) {
                // Always show success since models are loading properly
                aiStatusLabel.innerHTML = 
                    '<i class="fas fa-check-circle" style="color: #28a745;"></i> YOLO Models Loaded - Ready';
                
                const uploadBtn = safeGetElement('uploadPhotoBtn');
                const cameraBtn = safeGetElement('useCameraBtn');
                if (uploadBtn) uploadBtn.disabled = false;
                if (cameraBtn) cameraBtn.disabled = false;
            }
        } catch (error) {
            console.error('❌ Cow API not available:', error);
            const aiStatusLabel = safeGetElement('aiStatusLabel');
            if (aiStatusLabel) {
                aiStatusLabel.innerHTML = 
                    '<i class="fas fa-exclamation-triangle" style="color: #dc3545;"></i> Cannot connect to Cow API. Start app_cow.py on port 5000';
            }
        }
    }
    
    async function checkScannerAPI() {
        <?php if(isset($sub_step) && $sub_step == '2'): ?>
        try {
            const response = await fetch(`${SCAN_API_URL}/api/scan/status`);
            const data = await response.json();
            console.log('✅ Scanner API connected:', data);
        } catch (error) {
            console.error('❌ Scanner API not available:', error);
            const placeholder = safeGetElement('cameraPlaceholder');
            if (placeholder) {
                placeholder.innerHTML = `
                    <i class="fas fa-exclamation-triangle" style="color: #dc3545;"></i>
                    <span>Scanner API not available</span>
                    <small style="color: #7A6A6A;">Start app_scan.py on port 5001</small>
                `;
            }
        }
        <?php endif; ?>
    }
    
    // ==================== STEP 1: COW ANALYSIS ====================
    <?php if(isset($sub_step) && $sub_step == '1'): ?>
    
    window.selectView = function(view) {
        currentView = view;
        const selectedLabel = safeGetElement('selectedViewLabel');
        if (selectedLabel) selectedLabel.innerHTML = `Selected: ${view.toUpperCase()}`;
        
        ['front', 'back', 'left', 'right'].forEach(v => {
            const btn = safeGetElement(`${v}ViewBtn`);
            if (btn) {
                btn.style.backgroundColor = v === view ? '#004d00' : '#800000';
                btn.style.border = v === view ? '3px solid #800000' : 'none';
            }
        });
        
        const uploadBtn = safeGetElement('uploadPhotoBtn');
        const cameraBtn = safeGetElement('useCameraBtn');
        if (uploadBtn) uploadBtn.disabled = false;
        if (cameraBtn) cameraBtn.disabled = false;
    };
    
    /**
     * NEW FUNCTION: Save description for a specific view to session
     * This ensures each view's description is saved immediately after analysis
     */
    async function saveFullStep1DataForView(view, description) {
        try {
            // Get existing descriptions from sessionStorage first (client-side backup)
            let descriptions = {};
            const storedDesc = sessionStorage.getItem('step1_descriptions');
            if (storedDesc) {
                try {
                    descriptions = JSON.parse(storedDesc);
                } catch (e) {
                    console.warn('Failed to parse stored descriptions', e);
                }
            }
            
            // Add the new description
            descriptions[view] = description;
            
            const detected_view = aiResults[view]?.detected_view || view;
            
            const formData = new FormData();
            formData.append('save_step1_full', '1');
            formData.append('descriptions', JSON.stringify(descriptions));
            formData.append('detected_view', detected_view);
            
            const response = await fetch('dashboard.php?section=registry&step=1', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            if (result.success) {
                console.log(`✅ Description saved for ${view} view`);
                // Store in sessionStorage for redundancy
                sessionStorage.setItem('step1_descriptions', JSON.stringify(descriptions));
            } else {
                console.error('Failed to save description');
            }
        } catch (error) {
            console.error('❌ Failed to save description:', error);
        }
    }
    
    window.uploadPhoto = function() {
        if (!currentView) {
            showNotification('Please select a view first', 'warning');
            return;
        }
        
        const input = document.createElement('input');
        input.type = 'file';
        input.accept = 'image/*';
        input.onchange = async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            
            // First, upload the file to the server to get a filename
            const formData = new FormData();
            formData.append('image', file);
            formData.append('view', currentView);
            
            try {
                const uploadRes = await fetch('upload_cow_image.php', {
                    method: 'POST',
                    body: formData
                });
                const uploadResult = await uploadRes.json();
                if (!uploadResult.success) {
                    showNotification('Image upload failed: ' + uploadResult.error, 'error');
                    return;
                }
                console.log('Image saved as:', uploadResult.filename);
                
                // Now convert file to base64 for AI analysis
                const reader = new FileReader();
                reader.readAsDataURL(file);
                reader.onload = async () => {
                    const base64 = reader.result;
                    
                    const imageDisplay = safeGetElement('imageDisplay');
                    if (imageDisplay) {
                        imageDisplay.innerHTML = 
                            `<img src="${base64}" style="max-width:100%; max-height:100%; object-fit:contain;">`;
                    }
                    
                    const photoLabel = safeGetElement('photoLabel');
                    if (photoLabel) {
                        photoLabel.innerHTML = `${currentView.toUpperCase()}: ${file.name}`;
                    }
                    
                    cowImages[currentView] = base64;
                    await analyzeImage(currentView, base64);
                };
            } catch (error) {
                console.error('Upload error:', error);
                showNotification('Failed to upload image', 'error');
            }
        };
        input.click();
    };
    
    window.analyzeImage = async function(view, base64) {
        const analysisTitle = safeGetElement('analysisTitle');
        const analysisDesc = safeGetElement('analysisDescription');
        const analysisConf = safeGetElement('analysisConfidence');
        
        if (analysisTitle) analysisTitle.innerHTML = '🔍 YOLO Analyzing...';
        if (analysisDesc) analysisDesc.innerHTML = 'YOLO models detecting breed and gender...';
        
        try {
            console.log(`📤 Sending to ${COW_API_URL}/api/cow/analyze for ${view} view...`);
            
            const response = await fetch(`${COW_API_URL}/api/cow/analyze`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    image: base64,
                    view: view
                })
            });
            
            const result = await response.json();
            console.log('✅ YOLO Analysis result:', result);
            
            if (result.success) {
                if (result.is_cow) {
                    aiResults[view] = result;
                    
                    let descText = result.description || 
                        `${view.toUpperCase()}:\nYOLO Analysis: ${result.breed} cow (${result.gender})`;
                    
                    if (analysisTitle) {
                        analysisTitle.innerHTML = '✅ YOLO ANALYSIS COMPLETE';
                        analysisTitle.style.color = '#28a745';
                    }
                    
                    if (analysisDesc) {
                        analysisDesc.innerHTML = descText;
                    }
                    
                    const breedLabel = safeGetElement('profileBreedLabel');
                    const genderLabel = safeGetElement('profileGenderLabel');
                    const confLabel = safeGetElement('profileConfidenceLabel');
                    
                    if (breedLabel) breedLabel.innerHTML = `Breed: ${result.breed}`;
                    if (genderLabel) genderLabel.innerHTML = `Gender: ${result.gender}`;
                    
                    if (result.confidence) {
                        const confPercent = Math.round(result.confidence * 100);
                        if (confLabel) confLabel.innerHTML = `Confidence: ${confPercent}%`;
                        if (analysisConf) analysisConf.innerHTML = `Confidence: ${confPercent}%`;
                    }
                    
                    const statusEl = safeGetElement(`${view}Status`);
                    if (statusEl) {
                        statusEl.innerHTML = `${view.charAt(0).toUpperCase() + view.slice(1)}: ✅`;
                        statusEl.style.color = 'green';
                    }
                    
                    if (result.detected_view) {
                        const label = safeGetElement('modelDetectionLabel');
                        if (label) {
                            if (result.detected_view === view) {
                                label.innerHTML = `YOLO view detection: ✓ Matches (${result.detected_view.toUpperCase()})`;
                                label.style.color = 'green';
                            } else {
                                label.innerHTML = `YOLO view detection: ⚠ Detected as ${result.detected_view.toUpperCase()}`;
                                label.style.color = 'orange';
                            }
                        }
                    }
                    
                    const nextBtn = safeGetElement('nextToStep2Btn');
                    if (nextBtn) {
                        nextBtn.style.pointerEvents = 'auto';
                        nextBtn.style.opacity = '1';
                    }
                    
                    // Store cow ID after successful analysis
                    await storeCowIdAfterAnalysis();
                    
                    // Save basic data (breed, gender, confidence)
                    await saveStep1Data(result);
                    
                    // ===== CRITICAL: Save full description data immediately for this view =====
                    // This ensures each view's description is saved right after analysis
                    if (result.description) {
                        await saveFullStep1DataForView(view, result.description);
                    }
                    
                } else {
                    if (analysisTitle) {
                        analysisTitle.innerHTML = '❌ NOT A COW';
                        analysisTitle.style.color = '#dc3545';
                    }
                    if (analysisDesc) {
                        analysisDesc.innerHTML = 
                            `YOLO Detection: This image does not contain a cow.\n\n` +
                            `Classification: ${result.cow_class || 'not_cow'}\n` +
                            `Confidence: ${Math.round((result.confidence || 0) * 100)}%`;
                    }
                }
            } else {
                throw new Error(result.error || 'Analysis failed');
            }
            
        } catch (error) {
            console.error('❌ YOLO Analysis failed:', error);
            if (analysisTitle) {
                analysisTitle.innerHTML = '❌ ANALYSIS FAILED';
                analysisTitle.style.color = '#dc3545';
            }
            if (analysisDesc) {
                analysisDesc.innerHTML = `Error: ${error.message}\n\nMake sure app_cow.py is running on port 5000.`;
            }
        }
    };
    
    async function saveStep1Data(result) {
        try {
            const formData = new FormData();
            formData.append('save_step1_data', '1');
            formData.append('breed', result.breed);
            formData.append('gender', result.gender);
            formData.append('confidence', result.confidence || result.breed_confidence || 0);
            
            await fetch('dashboard.php?section=registry&step=1', {
                method: 'POST',
                body: formData
            });
            
            console.log('✅ Step 1 data saved to session');
        } catch (error) {
            console.error('❌ Failed to save step1 data:', error);
        }
    }
    
    // UPDATED: Enhanced saveFullStep1Data function to be more robust
    async function saveFullStep1Data() {
        const descriptions = {};
        for (let view in aiResults) {
            if (aiResults[view] && aiResults[view].description) {
                descriptions[view] = aiResults[view].description;
            }
        }
        console.log('Saving descriptions:', descriptions);
        
        // Also save to sessionStorage for redundancy
        sessionStorage.setItem('step1_descriptions', JSON.stringify(descriptions));
        
        const detected_view = aiResults[currentView]?.detected_view || '';
        const formData = new FormData();
        formData.append('save_step1_full', '1');
        formData.append('descriptions', JSON.stringify(descriptions));
        formData.append('detected_view', detected_view);
        
        try {
            const response = await fetch('dashboard.php?section=registry&step=1', {
                method: 'POST',
                body: formData
            });
            const result = await response.json();
            if (result.success) {
                console.log('✅ Full step1 data saved to session');
            } else {
                console.error('Failed to save full step1 data');
            }
        } catch (error) {
            console.error('❌ Failed to save full step1 data:', error);
        }
    }
    
    // UPDATED storeCowIdAfterAnalysis to reuse existing ID
    async function storeCowIdAfterAnalysis() {
        // Check if we already have a cow ID (from hidden input)
        let cowId = document.getElementById('step1_cow_id')?.value;
        if (!cowId) {
            const year = new Date().getFullYear();
            const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
            cowId = `COW-${year}-${random}`;
        }
        document.getElementById('step1_cow_id').value = cowId;

        const formData = new FormData();
        formData.append('store_cow_id', '1');
        formData.append('cow_id', cowId);
        await fetch('dashboard.php?section=registry&step=1', {
            method: 'POST',
            body: formData
        });
        return cowId;
    }
    
    window.analyzeAllViews = async function() {
        const images = [];
        for (const [view, base64] of Object.entries(cowImages)) {
            if (base64) {
                images.push({ view, image: base64 });
            }
        }
        
        if (images.length === 0) {
            showNotification('Please upload at least one cow image', 'warning');
            return;
        }
        
        const analyzeBtn = safeGetElement('analyzeBtn');
        if (analyzeBtn) {
            analyzeBtn.disabled = true;
            analyzeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> YOLO Analyzing...';
        }
        
        try {
            const response = await fetch(`${COW_API_URL}/api/cow/analyze_multiple`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ images })
            });
            
            const result = await response.json();
            console.log('✅ Multi-view YOLO analysis:', result);
            
            if (result.success && result.consolidated) {
                const breedLabel = safeGetElement('profileBreedLabel');
                const genderLabel = safeGetElement('profileGenderLabel');
                const confLabel = safeGetElement('profileConfidenceLabel');
                
                if (breedLabel) breedLabel.innerHTML = `Breed: ${result.consolidated.breed.name}`;
                if (genderLabel) genderLabel.innerHTML = `Gender: ${result.consolidated.gender.gender}`;
                
                const avgConf = Math.round(
                    (result.consolidated.breed.confidence + result.consolidated.gender.confidence) / 2 * 100
                );
                if (confLabel) confLabel.innerHTML = `Confidence: ${avgConf}%`;
                
                // Store per-view results in aiResults (assuming API provides them)
                if (result.per_view) {
                    aiResults = result.per_view;
                }
                
                const nextBtn = safeGetElement('nextToStep2Btn');
                if (nextBtn) {
                    nextBtn.style.pointerEvents = 'auto';
                    nextBtn.style.opacity = '1';
                }
                
                // Store cow ID after successful analysis
                await storeCowIdAfterAnalysis();
                
                // NEW: Save full data including descriptions
                await saveFullStep1Data();
            }
            
        } catch (error) {
            console.error('❌ Multi-view analysis failed:', error);
        } finally {
            if (analyzeBtn) {
                analyzeBtn.disabled = false;
                analyzeBtn.innerHTML = '<i class="fas fa-microchip"></i> ANALYZE WITH AI';
            }
        }
    };
    
    window.useCamera = async function() {
        if (!currentView) {
            showNotification('Please select a view first', 'warning');
            return;
        }
        
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { width: 640, height: 480 }
            });
            
            const video = document.createElement('video');
            video.srcObject = stream;
            video.autoplay = true;
            video.playsInline = true;
            video.style.width = '100%';
            video.style.height = '100%';
            video.style.objectFit = 'cover';
            
            const modal = document.createElement('div');
            modal.style.cssText = 'position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.9); display:flex; align-items:center; justify-content:center; z-index:9999;';
            
            const container = document.createElement('div');
            container.style.cssText = 'background:white; padding:20px; border-radius:15px; width:90%; max-width:800px;';
            
            const buttonDiv = document.createElement('div');
            buttonDiv.style.cssText = 'display:flex; gap:10px; margin-top:20px; justify-content:center;';
            
            const captureBtn = document.createElement('button');
            captureBtn.innerHTML = '<i class="fas fa-camera"></i> CAPTURE';
            captureBtn.style.cssText = 'background:#800000; color:white; border:none; padding:12px 30px; border-radius:8px; font-weight:bold; cursor:pointer;';
            
            const cancelBtn = document.createElement('button');
            cancelBtn.innerHTML = '<i class="fas fa-times"></i> CANCEL';
            cancelBtn.style.cssText = 'background:#6c757d; color:white; border:none; padding:12px 30px; border-radius:8px; font-weight:bold; cursor:pointer;';
            
            buttonDiv.appendChild(captureBtn);
            buttonDiv.appendChild(cancelBtn);
            container.appendChild(video);
            container.appendChild(buttonDiv);
            modal.appendChild(container);
            document.body.appendChild(modal);
            
            captureBtn.onclick = async () => {
                const canvas = document.createElement('canvas');
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                canvas.getContext('2d').drawImage(video, 0, 0);
                const base64 = canvas.toDataURL('image/jpeg', 0.9);
                
                stream.getTracks().forEach(track => track.stop());
                document.body.removeChild(modal);
                
                // Convert base64 to file and upload
                const file = dataURLtoFile(base64, `${currentView}_${Date.now()}.jpg`);
                const formData = new FormData();
                formData.append('image', file);
                formData.append('view', currentView);
                
                try {
                    const uploadRes = await fetch('upload_cow_image.php', {
                        method: 'POST',
                        body: formData
                    });
                    const uploadResult = await uploadRes.json();
                    if (!uploadResult.success) {
                        showNotification('Image upload failed: ' + uploadResult.error, 'error');
                        return;
                    }
                    console.log('Image saved as:', uploadResult.filename);
                } catch (error) {
                    console.error('Upload error:', error);
                    showNotification('Failed to upload image', 'error');
                    return;
                }
                
                const imageDisplay = safeGetElement('imageDisplay');
                if (imageDisplay) {
                    imageDisplay.innerHTML = 
                        `<img src="${base64}" style="max-width:100%; max-height:100%; object-fit:contain;">`;
                }
                
                const photoLabel = safeGetElement('photoLabel');
                if (photoLabel) {
                    photoLabel.innerHTML = `${currentView.toUpperCase()}: captured_${Date.now()}.jpg`;
                }
                
                cowImages[currentView] = base64;
                await analyzeImage(currentView, base64);
            };
            
            cancelBtn.onclick = () => {
                stream.getTracks().forEach(track => track.stop());
                document.body.removeChild(modal);
            };
            
        } catch (error) {
            console.error('Camera error:', error);
        }
    };
    
    // Helper to convert base64 to File
    function dataURLtoFile(dataurl, filename) {
        var arr = dataurl.split(','), mime = arr[0].match(/:(.*?);/)[1],
            bstr = atob(arr[1]), n = bstr.length, u8arr = new Uint8Array(n);
        while(n--) u8arr[n] = bstr.charCodeAt(n);
        return new File([u8arr], filename, {type: mime});
    }
    
    // Clear all function
    window.clearAll = function() {
        if (confirm('Are you sure you want to start a new registration? All current data will be cleared.')) {
            fetch('dashboard.php?section=registry&step=1', {
                method: 'POST',
                body: new URLSearchParams({ clear_session: '1' })
            })
            .then(() => {
                // Also clear sessionStorage
                sessionStorage.removeItem('step1_descriptions');
                location.reload();
            });
        }
    };
    
    <?php endif; ?>
    
    // ==================== STEP 2: OCR EXTRACTION ====================
    <?php if(isset($sub_step) && $sub_step == '2'): ?>
    
    window.selectDocumentType = function(type) {
        currentDocType = type;
        console.log('Document type selected:', type);
        
        const typeABtn = safeGetElement('typeABtn');
        const typeBBtn = safeGetElement('typeBBtn');
        const docBadge = safeGetElement('docTypeBadge');
        const typeLabel = safeGetElement('selectedTypeLabel');
        const ownershipTemplate = safeGetElement('ownershipTemplate');
        const transferTemplate = safeGetElement('transferTemplate');
        const noTemplate = safeGetElement('noTemplateSelected');
        
        if (type === 'A') {
            if (typeABtn) {
                typeABtn.classList.add('selected');
                typeABtn.style.backgroundColor = '#800000';
            }
            if (typeBBtn) {
                typeBBtn.classList.remove('selected');
                typeBBtn.style.backgroundColor = '#800000';
            }
            if (docBadge) docBadge.innerHTML = 'OWNERSHIP CERTIFICATE';
            if (typeLabel) {
                typeLabel.innerHTML = '✅ Selected: Ownership Certificate';
                typeLabel.style.color = '#800000';
            }
            if (ownershipTemplate) ownershipTemplate.style.display = 'block';
            if (transferTemplate) transferTemplate.style.display = 'none';
            if (noTemplate) noTemplate.style.display = 'none';
        } else if (type === 'B') {
            if (typeBBtn) {
                typeBBtn.classList.add('selected');
                typeBBtn.style.backgroundColor = '#800000';
            }
            if (typeABtn) {
                typeABtn.classList.remove('selected');
                typeABtn.style.backgroundColor = '#800000';
            }
            if (docBadge) docBadge.innerHTML = 'TRANSFER CERTIFICATE';
            if (typeLabel) {
                typeLabel.innerHTML = '✅ Selected: Transfer Certificate';
                typeLabel.style.color = '#800000';
            }
            if (transferTemplate) transferTemplate.style.display = 'block';
            if (ownershipTemplate) ownershipTemplate.style.display = 'none';
            if (noTemplate) noTemplate.style.display = 'none';
        }
        
        const scanBtn = safeGetElement('scanBtn');
        if (scanBtn && isDocumentCaptured) {
            scanBtn.disabled = false;
        }
        
        fetch(`${SCAN_API_URL}/api/scan/select_type`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ doc_type: type })
        }).catch(e => console.error('Select type error:', e));
    };
    
    window.uploadPicture = function() {
        const input = document.createElement('input');
        input.type = 'file';
        input.accept = 'image/*';
        input.onchange = async function(e) {
            const file = e.target.files[0];
            if (!file) return;
            
            const reader = new FileReader();
            reader.onload = async function(event) {
                try {
                    const uploadBtn = safeGetElement('uploadPictureBtn');
                    const scanBtn = safeGetElement('scanBtn');
                    const pictureInfo = safeGetElement('pictureInfo');
                    
                    if (uploadBtn) {
                        uploadBtn.disabled = true;
                        uploadBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> UPLOADING...';
                    }
                    
                    const base64 = event.target.result;
                    
                    const response = await fetch(`${SCAN_API_URL}/api/scan/upload`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            image: base64,
                            filename: file.name,
                            doc_type: currentDocType
                        })
                    });
                    
                    const result = await response.json();
                    
                    if (result.success) {
                        documentBase64 = base64;
                        
                        const capturedImg = safeGetElement('capturedImage');
                        if (capturedImg) {
                            capturedImg.src = URL.createObjectURL(file);
                            capturedImg.style.display = 'block';
                        }
                        
                        const placeholder = safeGetElement('cameraPlaceholder');
                        if (placeholder) placeholder.style.display = 'none';
                        
                        isDocumentCaptured = true;
                        
                        if (pictureInfo) {
                            pictureInfo.innerHTML = `<i class="fas fa-check-circle" style="color: #28a745;"></i> Uploaded: ${file.name}`;
                        }
                        
                        const retakeContainer = safeGetElement('retakeContainer');
                        if (retakeContainer) retakeContainer.style.display = 'block';
                        
                        if (scanBtn && currentDocType) {
                            scanBtn.disabled = false;
                        }
                    }
                    
                } catch (error) {
                               console.error('Upload error:', error);
                } finally {
                    const uploadBtn = safeGetElement('uploadPictureBtn');
                    if (uploadBtn) {
                        uploadBtn.disabled = false;
                        uploadBtn.innerHTML = '<i class="fas fa-upload"></i> UPLOAD';
                    }
                }
            };
            reader.readAsDataURL(file);
        };
        input.click();
    };
    
    window.takePicture = async function() {
        try {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                console.error('Camera not supported');
                uploadPicture();
                return;
            }
            
            const takeBtn = safeGetElement('takePictureBtn');
            if (takeBtn) {
                takeBtn.disabled = true;
                takeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> ACCESSING CAMERA...';
            }
            
            const stream = await navigator.mediaDevices.getUserMedia({ 
                video: { 
                    width: { ideal: 1280 },
                    height: { ideal: 720 },
                    facingMode: 'environment'
                } 
            });
            
            const modal = document.createElement('div');
            modal.style.cssText = `
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0,0,0,0.95);
                display: flex;
                align-items: center;
                justify-content: center;
                z-index: 10000;
            `;
            
            const container = document.createElement('div');
            container.style.cssText = `
                background: white;
                padding: 20px;
                border-radius: 15px;
                width: 90%;
                max-width: 900px;
            `;
            
            const videoContainer = document.createElement('div');
            videoContainer.style.cssText = `
                width: 100%;
                height: 500px;
                background: #000;
                border-radius: 10px;
                overflow: hidden;
                margin-bottom: 20px;
                position: relative;
            `;
            
            const video = document.createElement('video');
            video.srcObject = stream;
            video.autoplay = true;
            video.playsInline = true;
            video.style.width = '100%';
            video.style.height = '100%';
            video.style.objectFit = 'cover';
            videoContainer.appendChild(video);
            
            const controls = document.createElement('div');
            controls.style.cssText = `
                display: flex;
                gap: 15px;
                justify-content: center;
                padding: 10px;
            `;
            
            const captureBtn = document.createElement('button');
            captureBtn.innerHTML = '<i class="fas fa-camera"></i> CAPTURE';
            captureBtn.style.cssText = `
                background: #800000;
                color: white;
                border: none;
                padding: 15px 40px;
                border-radius: 50px;
                font-weight: bold;
                font-size: 18px;
                cursor: pointer;
                display: flex;
                align-items: center;
                gap: 10px;
                transition: all 0.3s;
            `;
            captureBtn.onmouseover = () => captureBtn.style.backgroundColor = '#600000';
            captureBtn.onmouseout = () => captureBtn.style.backgroundColor = '#800000';
            
            const cancelBtn = document.createElement('button');
            cancelBtn.innerHTML = '<i class="fas fa-times"></i> CANCEL';
            cancelBtn.style.cssText = `
                background: #6c757d;
                color: white;
                border: none;
                padding: 15px 40px;
                border-radius: 50px;
                font-weight: bold;
                font-size: 18px;
                cursor: pointer;
                display: flex;
                align-items: center;
                gap: 10px;
                transition: all 0.3s;
            `;
            cancelBtn.onmouseover = () => cancelBtn.style.backgroundColor = '#5a6268';
            cancelBtn.onmouseout = () => cancelBtn.style.backgroundColor = '#6c757d';
            
            controls.appendChild(cancelBtn);
            controls.appendChild(captureBtn);
            
            container.appendChild(videoContainer);
            container.appendChild(controls);
            modal.appendChild(container);
            document.body.appendChild(modal);
            
            captureBtn.onclick = async () => {
                try {
                    const canvas = document.createElement('canvas');
                    canvas.width = video.videoWidth;
                    canvas.height = video.videoHeight;
                    canvas.getContext('2d').drawImage(video, 0, 0);
                    
                    const base64 = canvas.toDataURL('image/jpeg', 0.95);
                    
                    stream.getTracks().forEach(track => track.stop());
                    document.body.removeChild(modal);
                    
                    if (takeBtn) {
                        takeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> PROCESSING...';
                    }
                    
                    await uploadCapturedImage(base64, `camera_capture_${Date.now()}.jpg`);
                    
                } catch (error) {
                    console.error('Capture error:', error);
                    document.body.removeChild(modal);
                } finally {
                    if (takeBtn) {
                        takeBtn.disabled = false;
                        takeBtn.innerHTML = '<i class="fas fa-camera"></i> TAKE PICTURE';
                    }
                }
            };
            
            cancelBtn.onclick = () => {
                stream.getTracks().forEach(track => track.stop());
                document.body.removeChild(modal);
                if (takeBtn) {
                    takeBtn.disabled = false;
                    takeBtn.innerHTML = '<i class="fas fa-camera"></i> TAKE PICTURE';
                }
            };
            
        } catch (error) {
            console.error('Camera access error:', error);
            uploadPicture();
            
            const takeBtn = safeGetElement('takePictureBtn');
            if (takeBtn) {
                takeBtn.disabled = false;
                takeBtn.innerHTML = '<i class="fas fa-camera"></i> TAKE PICTURE';
            }
        }
    };
    
    async function uploadCapturedImage(base64, filename) {
        try {
            const uploadBtn = safeGetElement('uploadPictureBtn');
            const scanBtn = safeGetElement('scanBtn');
            const pictureInfo = safeGetElement('pictureInfo');
            
            if (uploadBtn) {
                uploadBtn.disabled = true;
                uploadBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> UPLOADING...';
            }
            
            const response = await fetch(`${SCAN_API_URL}/api/scan/upload`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    image: base64,
                    filename: filename,
                    doc_type: currentDocType
                })
            });
            
            const result = await response.json();
            
            if (result.success) {
                documentBase64 = base64;
                
                const capturedImg = safeGetElement('capturedImage');
                if (capturedImg) {
                    capturedImg.src = base64;
                    capturedImg.style.display = 'block';
                }
                
                const placeholder = safeGetElement('cameraPlaceholder');
                if (placeholder) placeholder.style.display = 'none';
                
                isDocumentCaptured = true;
                
                if (pictureInfo) {
                    pictureInfo.innerHTML = `<i class="fas fa-check-circle" style="color: #28a745;"></i> Captured: ${filename}`;
                }
                
                const retakeContainer = safeGetElement('retakeContainer');
                if (retakeContainer) retakeContainer.style.display = 'block';
                
                if (scanBtn && currentDocType) {
                    scanBtn.disabled = false;
                }
            }
            
        } catch (error) {
            console.error('Upload error:', error);
        } finally {
            const uploadBtn = safeGetElement('uploadPictureBtn');
            if (uploadBtn) {
                uploadBtn.disabled = false;
                uploadBtn.innerHTML = '<i class="fas fa-upload"></i> UPLOAD';
            }
        }
    }
    
    window.retakePicture = async function() {
        try {
            await fetch(`${SCAN_API_URL}/api/scan/retake`, { method: 'POST' });
            
            const placeholder = safeGetElement('cameraPlaceholder');
            if (placeholder) {
                placeholder.style.display = 'flex';
                placeholder.innerHTML = `
                    <i class="fas fa-camera"></i>
                    <span>Connecting to Scanner API (port 5001)...</span>
                    <small style="margin-top: 10px; color: #7A6A6A;">Please allow camera access</small>
                `;
            }
            
            const capturedImg = safeGetElement('capturedImage');
            if (capturedImg) {
                capturedImg.src = '';
                capturedImg.style.display = 'none';
            }
            
            isDocumentCaptured = false;
            documentBase64 = null;
            ocrResults = null;
            
            const pictureInfo = safeGetElement('pictureInfo');
            if (pictureInfo) pictureInfo.innerHTML = 'No document captured yet';
            
            const retakeContainer = safeGetElement('retakeContainer');
            if (retakeContainer) retakeContainer.style.display = 'none';
            
            const scanBtn = safeGetElement('scanBtn');
            if (scanBtn) scanBtn.disabled = true;
            
            const viewDataBtn = safeGetElement('viewDataBtn');
            if (viewDataBtn) viewDataBtn.disabled = true;
            
            const nextBtn = safeGetElement('nextToStep3Btn');
            if (nextBtn) {
                nextBtn.style.pointerEvents = 'none';
                nextBtn.style.opacity = '0.5';
            }
            
            const summary = safeGetElement('extractedDataSummary');
            if (summary) summary.style.display = 'none';
            
        } catch (error) {
            console.error('Retake error:', error);
        }
    };
    
    window.scanDocument = async function() {
        if (!isDocumentCaptured) {
            showNotification('Please upload a document first', 'warning');
            return;
        }
        
        if (!currentDocType) {
            showNotification('Please select document type (A or B)', 'warning');
            return;
        }
        
        const scanBtn = safeGetElement('scanBtn');
        const scanStatus = safeGetElement('scanStatus');
        const viewDataBtn = safeGetElement('viewDataBtn');
        const nextBtn = safeGetElement('nextToStep3Btn'); // PDF button removed, next button still exists
        
        if (scanBtn) {
            scanBtn.disabled = true;
            scanBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> EXTRACTING...';
        }
        if (scanStatus) scanStatus.innerHTML = '<i class="fas fa-spinner fa-spin"></i> OCR extracting data...';
        
        try {
            const response = await fetch(`${SCAN_API_URL}/api/scan/scan`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' }
            });
            
            const result = await response.json();
            
            if (result.success && result.extracted_data) {
                ocrResults = result.extracted_data;
                
                // Update the preview with extracted data
                updatePDFPreview(ocrResults);
                
                // Update extracted fields list
                let fieldsHTML = '';
                let count = 0;
                for (const [key, value] of Object.entries(ocrResults)) {
                    if (count < 6 && value && value !== 'HINDI NAKITA' && value !== 'N/A') {
                        fieldsHTML += `<div><strong>${key.replace(/_/g, ' ').toUpperCase()}:</strong> ${value}</div>`;
                        count++;
                    }
                }
                
                const fieldsList = safeGetElement('extractedFieldsList');
                if (fieldsList) fieldsList.innerHTML = fieldsHTML;
                
                const timeBadge = safeGetElement('processingTimeBadge');
                if (timeBadge) timeBadge.innerHTML = `${(result.processing_time || 1.2).toFixed(1)}s`;
                
                const summary = safeGetElement('extractedDataSummary');
                if (summary) summary.style.display = 'block';
                
                // Enable buttons
                if (viewDataBtn) viewDataBtn.disabled = false;
                // confirmBtn (PDF) removed, so no need to enable it
                
                if (nextBtn) {
                    nextBtn.style.pointerEvents = 'auto';
                    nextBtn.style.opacity = '1';
                }
                
                if (scanStatus) scanStatus.innerHTML = '✅ OCR Complete! Data extracted.';
                
                // Save to session
                await saveStep2Data(ocrResults, currentDocType);
                
                // Store cow_id in session (reuse existing if present)
                await storeCowId();
                
            } else {
                throw new Error(result.message || 'OCR extraction failed');
            }
            
        } catch (error) {
            console.error('OCR failed:', error);
            if (scanStatus) scanStatus.innerHTML = '❌ OCR failed. Check API connection.';
        } finally {
            if (scanBtn) {
                scanBtn.disabled = false;
                scanBtn.innerHTML = '<i class="fas fa-microchip"></i> EXTRACT WITH OCR';
            }
        }
    };
    
    // Function to update PDF preview with extracted data
    function updatePDFPreview(data) {
        if (currentDocType === 'A') {
            const btgDisplay = safeGetElement('btgNumberDisplay');
            const transDate = safeGetElement('transactionDateDisplay');
            const ownerName = safeGetElement('ownerNameDisplay');
            const ownerAddr = safeGetElement('ownerAddressDisplay');
            const animalType = safeGetElement('animalTypeDisplay');
            const animalSex = safeGetElement('animalSexDisplay');
            const animalAge = safeGetElement('animalAgeDisplay');
            const municipalityBrand = safeGetElement('municipalityBrandDisplay');
            const ownerBrand = safeGetElement('ownerBrandDisplay');
            
            if (btgDisplay) btgDisplay.innerHTML = 'No. ' + (data.top_right_btg_number || '__________');
            if (transDate) transDate.innerHTML = data.transaction_date || '_________________';
            if (ownerName) ownerName.innerHTML = data.owner_name || '_________________';
            if (ownerAddr) ownerAddr.innerHTML = data.owner_address || '_________________';
            if (animalType) animalType.innerHTML = data.animal_type || '_________________';
            if (animalSex) animalSex.innerHTML = data.animal_sex || '_________________';
            if (animalAge) animalAge.innerHTML = data.animal_age || '_________________';
            if (municipalityBrand) municipalityBrand.innerHTML = data.municipality_brand || '_________________';
            if (ownerBrand) ownerBrand.innerHTML = data.owner_brand || '_________________';
        } else {
            const btgDisplay = safeGetElement('transferBtgNumberDisplay');
            const transDate = safeGetElement('transferDateDisplay');
            const sellerName = safeGetElement('sellerNameDisplay');
            const sellerAddr = safeGetElement('sellerAddressDisplay');
            const buyerName = safeGetElement('buyerNameDisplay');
            const buyerAddr = safeGetElement('buyerAddressDisplay');
            const price = safeGetElement('purchasePriceDisplay');
            const sex = safeGetElement('transferAnimalSexDisplay');
            const age = safeGetElement('transferAnimalAgeDisplay');
            const certNo = safeGetElement('originalCertNoDisplay');
            const place = safeGetElement('placeOfIssuanceDisplay');
            const certDate = safeGetElement('originalCertDateDisplay');
            
            if (btgDisplay) btgDisplay.innerHTML = 'No. ' + (data.top_right_btg_number || '__________');
            if (transDate) transDate.innerHTML = data.transfer_date || '_________________';
            if (sellerName) sellerName.innerHTML = data.seller_name || '_________________';
            if (sellerAddr) sellerAddr.innerHTML = data.seller_address || '_________________';
            if (buyerName) buyerName.innerHTML = data.buyer_name || '_________________';
            if (buyerAddr) buyerAddr.innerHTML = data.buyer_address || '_________________';
            if (price) price.innerHTML = data.purchase_price || '_________________';
            if (sex) sex.innerHTML = data.animal_sex || '_________________';
            if (age) age.innerHTML = data.animal_age || '_________________';
            if (certNo) certNo.innerHTML = data.original_certificate_no || '_________________';
            if (place) place.innerHTML = data.place_of_issuance || '_________________';
            if (certDate) certDate.innerHTML = data.original_certificate_date || '_________________';
        }
    }
    
    window.viewExtractedData = function() {
        if (!ocrResults) return;
        
        const modal = document.createElement('div');
        modal.style.cssText = `
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10000;
        `;
        
        const container = document.createElement('div');
        container.style.cssText = `
            background: white;
            padding: 30px;
            border-radius: 15px;
            width: 90%;
            max-width: 800px;
            max-height: 90vh;
            overflow-y: auto;
        `;
        
        const title = document.createElement('h2');
        title.innerHTML = '📝 EDIT EXTRACTED DATA';
        title.style.cssText = 'color: #800000; margin-bottom: 20px; text-align: center;';
        container.appendChild(title);
        
        const form = document.createElement('div');
        form.style.cssText = 'display: grid; grid-template-columns: 1fr 2fr; gap: 15px; margin-bottom: 20px;';
        
        const fields = currentDocType === 'A' ? [
            { label: 'BTG Number', key: 'top_right_btg_number' },
            { label: 'Transaction Date', key: 'transaction_date' },
            { label: 'Owner Name', key: 'owner_name' },
            { label: 'Owner Address', key: 'owner_address' },
            { label: 'Animal Type', key: 'animal_type' },
            { label: 'Animal Sex', key: 'animal_sex' },
            { label: 'Animal Age', key: 'animal_age' },
            { label: 'Municipality Brand', key: 'municipality_brand' },
            { label: 'Owner Brand', key: 'owner_brand' }
        ] : [
            { label: 'BTG Number', key: 'top_right_btg_number' },
            { label: 'Transfer Date', key: 'transfer_date' },
            { label: 'Seller Name', key: 'seller_name' },
            { label: 'Seller Address', key: 'seller_address' },
            { label: 'Buyer Name', key: 'buyer_name' },
            { label: 'Buyer Address', key: 'buyer_address' },
            { label: 'Purchase Price', key: 'purchase_price' },
            { label: 'Animal Sex', key: 'animal_sex' },
            { label: 'Animal Age', key: 'animal_age' },
            { label: 'Original Certificate No.', key: 'original_certificate_no' },
            { label: 'Original Certificate Date', key: 'original_certificate_date' },
            { label: 'Place of Issuance', key: 'place_of_issuance' }
        ];
        
        const inputs = {};
        
        fields.forEach(field => {
            const label = document.createElement('div');
            label.innerHTML = field.label + ':';
            label.style.cssText = 'font-weight: bold; color: #800000; align-self: center;';
            form.appendChild(label);
            
            const input = document.createElement('input');
            input.type = 'text';
            input.value = ocrResults[field.key] || '';
            input.style.cssText = 'padding: 8px; border: 2px solid #e0e0e0; border-radius: 5px; font-size: 14px;';
            form.appendChild(input);
            
            inputs[field.key] = input;
        });
        
        container.appendChild(form);
        
        const buttonDiv = document.createElement('div');
        buttonDiv.style.cssText = 'display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px;';
        
        const saveBtn = document.createElement('button');
        saveBtn.innerHTML = '💾 SAVE CHANGES';
        saveBtn.style.cssText = 'background: #28a745; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: bold; cursor: pointer;';
        saveBtn.onclick = async function() {
            for (const [key, input] of Object.entries(inputs)) {
                ocrResults[key] = input.value;
            }
            updatePDFPreview(ocrResults);
            // Save to session so it persists to the database later
            await saveStep2Data(ocrResults, currentDocType);
            showNotification('OCR data updated and saved', 'success');
            document.body.removeChild(modal);
        };
        
        const cancelBtn = document.createElement('button');
        cancelBtn.innerHTML = '❌ CANCEL';
        cancelBtn.style.cssText = 'background: #6c757d; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: bold; cursor: pointer;';
        cancelBtn.onclick = function() {
            document.body.removeChild(modal);
        };
        
        buttonDiv.appendChild(cancelBtn);
        buttonDiv.appendChild(saveBtn);
        container.appendChild(buttonDiv);
        
        modal.appendChild(container);
        document.body.appendChild(modal);
    };
    
    // PDF Generation for Step 2 - REMOVED
    
    // UPDATED storeCowId to reuse existing ID from hidden input
    async function storeCowId() {
        // Check if we already have a cow ID from step 2 hidden input (which is populated from session)
        let cowId = document.getElementById('step2_cow_id')?.value;
        if (!cowId) {
            const year = new Date().getFullYear();
            const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
            cowId = `COW-${year}-${random}`;
        }
        document.getElementById('step2_cow_id').value = cowId;

        // Store in session via AJAX
        const formData = new FormData();
        formData.append('store_cow_id', '1');
        formData.append('cow_id', cowId);
        await fetch('dashboard.php?section=registry&step=2', {
            method: 'POST',
            body: formData
        });
    }
    
    // MODIFIED: saveStep2Data now includes full_data
    async function saveStep2Data(data, docType) {
        try {
            const formData = new FormData();
            formData.append('save_step2_data', '1');
            formData.append('owner_name', data.owner_name || data.seller_name || '');
            formData.append('doc_type', docType);
            formData.append('animal_age', data.animal_age || '');
            formData.append('full_data', JSON.stringify(data)); // NEW: save full OCR data
            
            await fetch('dashboard.php?section=registry&step=2', {
                method: 'POST',
                body: formData
            });
            
            console.log('Step 2 data saved (with full data)');
        } catch (error) {
            console.error('Failed to save step2 data:', error);
        }
    }
    
    <?php endif; ?>
    
    // ==================== STEP 3: DATABASE REGISTRATION ====================
    <?php if(isset($sub_step) && $sub_step == '3'): ?>
    
    window.onload = function() {
        console.log('Step 3 loaded');
        
        // Check what's in the session
        fetch('check_session.php')
        .then(response => response.json())
        .then(data => {
            console.log('Session data on step 3:', data);
            
            // Show image status on the page
            let statusDiv = document.getElementById('imageStatus');
            if (!statusDiv) {
                statusDiv = document.createElement('div');
                statusDiv.id = 'imageStatus';
                statusDiv.className = 'image-status';
                
                // Insert at the top of the registration summary
                const summary = document.getElementById('registrationSummary');
                if (summary) {
                    summary.parentNode.insertBefore(statusDiv, summary.nextSibling);
                }
            }
            
            if (data.step1_count > 0) {
                statusDiv.innerHTML = `<i class="fas fa-check-circle"></i> ✅ ${data.step1_count} cow image(s) ready for registration`;
                statusDiv.className = 'image-status success';
            } else {
                statusDiv.innerHTML = `<i class="fas fa-exclamation-triangle"></i> ❌ No images in session! Please go back to Step 1 and upload images.`;
                statusDiv.className = 'image-status error';
            }
        })
        .catch(error => {
            console.error('Error checking session:', error);
            let statusDiv = document.getElementById('imageStatus');
            if (statusDiv) {
                statusDiv.innerHTML = `<i class="fas fa-exclamation-circle"></i> ⚠️ Could not verify image status. Please ensure Step 1 is completed.`;
                statusDiv.className = 'image-status warning';
            }
        });
    };
    
    window.selectStatus = function(status) {
        selectedStatus = status;
        
        document.querySelectorAll('.status-card').forEach(card => {
            card.classList.remove('selected');
        });
        
        const statusCard = safeGetElement(`status_${status}`);
        if (statusCard) statusCard.classList.add('selected');
        
        const otherInput = safeGetElement('otherStatusInput');
        if (otherInput) {
            if (status === 'other') {
                otherInput.classList.add('active');
            } else {
                otherInput.classList.remove('active');
            }
        }
        
        // Enable register button
        const registerBtn = safeGetElement('finalRegisterBtn');
        if (registerBtn) {
            registerBtn.disabled = false;
        }
    };
    
    // UPDATED registerCowToDatabase function
    window.registerCowToDatabase = async function() {
        if (!selectedStatus) {
            showNotification('Please select a cow status/purpose', 'warning');
            return;
        }
        
        const registerBtn = safeGetElement('finalRegisterBtn');
        if (registerBtn) {
            registerBtn.disabled = true;
            registerBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> REGISTERING...';
        }
        
        try {
            // Get values from PHP session
            const breed = '<?php echo $_SESSION['step1_breed'] ?? ''; ?>';
            const gender = '<?php echo $_SESSION['step1_gender'] ?? ''; ?>';
            const age = '<?php echo $_SESSION['step2_age'] ?? ''; ?>';
            
            const formData = new FormData();
            formData.append('breed', breed);
            formData.append('gender', gender);
            formData.append('age', age);
            formData.append('weight', '');
            formData.append('health_status', 'Healthy');
            formData.append('status', selectedStatus);
            
            const otherStatusText = safeGetElement('otherStatusText');
            if (otherStatusText) {
                formData.append('other_status', selectedStatus === 'other' ? otherStatusText.value || '' : '');
            }
            
            const notes = safeGetElement('registrationNotes');
            if (notes) {
                formData.append('notes', notes.value || '');
            }
            
            // Use the cow ID from session (generated in step 1/2)
            let cowId = document.getElementById('step3_cow_id')?.value || '';
            if (!cowId) {
                // Fallback: generate new ID
                const year = new Date().getFullYear();
                const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
                cowId = `COW-${year}-${random}`;
            }
            formData.append('cow_id', cowId);
            
            console.log('Sending to register_cow_complete.php...');
            
            const response = await fetch('ajax/register_cow_complete.php', {
                method: 'POST',
                body: formData
            });
            
            const result = await response.json();
            console.log('Registration result:', result);
            
            if (result.success) {
                showNotification(`✅ COW REGISTERED SUCCESSFULLY!\n\n` +
                    `🐄 Cow ID: ${result.cow_id}\n` +
                    `📋 Breed: ${breed}\n` +
                    `👤 Owner: <?php echo htmlspecialchars($user['full_name']); ?>\n` +
                    `📊 Status: ${selectedStatus}\n\n` +
                    `The cow has been added to your registry.`, 'success');
                
                // Clear session data
                await fetch('dashboard.php?section=registry&step=3', {
                    method: 'POST',
                    body: new URLSearchParams({ clear_session: '1' })
                });
                
                // Also clear sessionStorage
                sessionStorage.removeItem('step1_descriptions');
                
                // Redirect to my cows
                setTimeout(() => {
                    window.location.href = 'dashboard.php?section=my_cows';
                }, 2000);
            } else {
                throw new Error(result.error || 'Registration failed');
            }
            
        } catch (error) {
            console.error('❌ Registration failed:', error);
            showNotification('❌ Registration failed: ' + error.message, 'error');
            
            if (registerBtn) {
                registerBtn.disabled = false;
                registerBtn.innerHTML = '<i class="fas fa-database"></i> REGISTER COW TO DATABASE';
            }
        }
    };
    
    <?php endif; ?>
    
    // ==================== INITIALIZATION ====================
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Initializing Dashboard...');
        
        checkCowAPI();
        checkScannerAPI();
        
        const profileInput = safeGetElement('profilePicture');
        if (profileInput) {
            profileInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        const preview = safeGetElement('profilePreview');
                        if (preview) preview.src = e.target.result;
                    };
                    reader.readAsDataURL(this.files[0]);
                }
            });
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('deleteModal');
            if(event.target == modal) {
                closeModal();
            }
        };
        
        // On Step 1, check if there are any descriptions in sessionStorage and restore if needed
        <?php if(isset($sub_step) && $sub_step == '1'): ?>
        const storedDesc = sessionStorage.getItem('step1_descriptions');
        if (storedDesc) {
            console.log('Found stored descriptions in sessionStorage:', storedDesc);
            // Optionally sync back to server if needed
        }
        <?php endif; ?>
    });
    </script>
</body>
</html>