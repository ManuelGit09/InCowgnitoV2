<?php
require_once 'includes/config.php';

// Check if user is logged in
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// A suspended or deleted account is logged out at once.
$me_result = mysqli_query($conn, 'SELECT * FROM users WHERE id = ' . (int) $_SESSION['user_id']);
$me_row = mysqli_fetch_assoc($me_result);
if (!$me_row || ($me_row['status'] ?? 'active') !== 'active') {
    session_destroy();
    header("Location: login.php");
    exit();
}
$connected = connectedToApp();
if ($connected) { require_once 'includes/roles.php'; yearlyCheck(); }
$is_team = $connected && $me_row['user_type'] === 'admin'; // Market Officials
$is_server = $is_team && onServerPc(); // the one PC with the AI

// Get current section from URL
$section = isset($_GET['section']) ? $_GET['section'] : 'overview';
$sub_step = isset($_GET['step']) ? $_GET['step'] : '1';
$view_cow_id = isset($_GET['cow_id']) ? (int) $_GET['cow_id'] : null;

// Pages that only some roles may open
if ((in_array($section, ['reviews', 'people', 'messages'], true) && !$is_team) || (in_array($section, ['notices', 'history', 'rejected'], true) && !$connected)) {
    $_SESSION['error'] = 'Your account cannot open that page.';
    header('Location: dashboard.php?section=overview');
    exit();
}

// Handle form submissions
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Approving, accounts and choosing the owner: the role is checked again inside
    if ($connected && ($next = rolesPost($me_row)) !== null) {
        header('Location: dashboard.php?section=' . $next);
        exit();
    }

    // Handle profile picture upload
    if(isset($_FILES['profile_picture'])) {
        $user_id = $_SESSION['user_id'];
        $file = $_FILES['profile_picture'];
        
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $max_size = 5 * 1024 * 1024;
        
        if(in_array($file['type'], $allowed_types) && $file['size'] <= $max_size) {
            // The real picture type decides the file name, not the name that was sent.
            $extension = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'][@getimagesize($file['tmp_name'])[2] ?? 0] ?? null;
            $filename = "user_" . $user_id . "_" . time() . "." . $extension;
            $destination = PROFILE_UPLOAD_PATH . $filename;
            
            if (!file_exists(PROFILE_UPLOAD_PATH)) {
                mkdir(PROFILE_UPLOAD_PATH, 0777, true);
            }
            
            if($extension && move_uploaded_file($file['tmp_name'], $destination)) {
                $sql = "UPDATE users SET profile_picture='$filename' WHERE id='$user_id'";
                mysqli_query($conn, $sql);
                if ($connected) logAction($me_row, 'account', 'Changed their profile', null, '', ['Photo' => ['', 'New photo']]);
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
        // Decisions are sent to this email, so it must be a complete address that nobody else uses.
        $new = ['Name' => mb_substr(trim((string) $_POST['full_name']), 0, 100), 'Email' => mb_strtolower(trim((string) $_POST['email']))];
        $email = mysqli_real_escape_string($conn, $new['Email']);
        $full_name = mysqli_real_escape_string($conn, $new['Name']);
        $used = mysqli_num_rows(mysqli_query($conn, "SELECT id FROM users WHERE email = '$email' AND id <> " . (int) $me_row['id'])) > 0;
        if ($new['Name'] === '' || $used || !filter_var($new['Email'], FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = $used ? 'Another account uses this email' : 'Write your full name and a complete email address';
            header("Location: dashboard.php?section=account");
            exit();
        }
        [$code, $street] = [trim((string) ($_POST['place_code'] ?? '')), mb_substr(trim((string) ($_POST['street'] ?? '')), 0, 90)];
        $place = $connected ? addressText($code, $street) : null;
        if ($connected && $place === null) {
            $_SESSION['error'] = 'Choose the province, municipality and barangay of your permanent address';
            header("Location: dashboard.php?section=account");
            exit();
        }
        $user_id = $_SESSION['user_id'];
        
        $sql = "UPDATE users SET full_name='$full_name', email='$email' WHERE id='$user_id'";
        if(mysqli_query($conn, $sql)) {
            $_SESSION['full_name'] = $new['Name'];
            if ($connected) q('UPDATE users SET place = ?, place_code = ?, street = ? WHERE id = ?', [$place, $code, $street ?: null, $me_row['id']]);
            if ($connected) logAction($me_row, 'account', 'Changed their profile', null, '', ['Address' => [$me_row['place'], $place], 'Name' => [$me_row['full_name'], $new['Name']], 'Email' => [$me_row['email'], $new['Email']]]);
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
                try { // the same rules as in the app
                    savePassword($me_row, (string) $new_password);
                    logAction($me_row, 'account', 'Changed their password');
                    $_SESSION['success'] = "Password changed successfully!";
                } catch (AppError $e) { $_SESSION['error'] = $e->getMessage(); }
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

$type_name = ['user' => 'Farmer / Livestock Owner', 'admin' => 'Market Official'][$user['user_type']] ?? 'User';
// These pages are shared with the app. "?web=1" opens them with the same log-in.
$app_pages = !$connected ? [] : [
    'user' => [['/market', 'fa-store', 'Marketplace'], ['/chats', 'fa-comments', 'Messages', unreadChats((int) $user_id) ?: null], ['/transfers', 'fa-exchange-alt', 'Transfers'], ['/claim', 'fa-receipt', 'Add a cow by receipt'], ['/verify/reference', 'fa-shield-alt', 'Verify ownership']],
    'admin' => [['/trends', 'fa-chart-line', 'Trends and charts'], ['/transfers', 'fa-exchange-alt', 'Transfers'], ['/registry', 'fa-search', 'All cattle'], ['/registry/map', 'fa-map-marker-alt', 'Cattle map'], ['/owners', 'fa-users', 'Owners'], ['/reports', 'fa-flag', 'Reports and messages'], ['/verify/reference', 'fa-shield-alt', 'Verify ownership']],
][$user['user_type']] ?? [];
/** Approval shown the same way as in the app */
function approvalChip(array $cow): string
{
    [$tone, $text] = ['pending' => ['warn', 'Pending review'], 'correction' => ['warn', 'Needs correction'], 'rejected' => ['no', 'Rejected']][$cow['approval'] ?? 'approved'] ?? ['ok', 'Approved'];
    return "<span class=\"chip $tone\">$text</span>";
}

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
$pending_sql = $connected ? "SELECT COUNT(*) as pending FROM cow_registrations WHERE user_id='$user_id' AND approval IN ('pending','correction')"
    : "SELECT COUNT(*) as pending FROM cow_registrations WHERE user_id='$user_id' AND (ai_results IS NULL OR ai_results = '' OR additional_notes IS NULL OR additional_notes = '') AND record_status = 'active'";
$pending_result = mysqli_query($conn, $pending_sql);
$pending_data = mysqli_fetch_assoc($pending_result);
$pending_count = $pending_data['pending'] ?? 0;
// A cow counts as registered only after it is approved.
$registered_cows = $connected ? (int) one("SELECT COUNT(*) AS n FROM cow_registrations WHERE user_id = ? AND approval = 'approved' AND record_status = 'active'", [$user_id])['n'] : (int) $active_cows;

// The menu follows the role. Officials see My Cows only when they own cows themselves.
$waiting = $is_team ? waitingCount() : 0;
$menu = ['overview' => ['fa-home', 'Overview', 'Home', null]];
if ($is_team) $menu['reviews'] = ['fa-clipboard-check', 'Cows to approve', 'Approve', $waiting];
$menu['registry'] = $is_team ? ['fa-plus-circle', 'Register for a farmer', 'Register', null] : ['fa-plus-circle', $connected ? 'Pre-register a cow' : 'Cow Registry', 'Register', null];
if (!$is_team || $total_cows > 0) $menu['my_cows'] = ['fa-cow', 'My Cows', 'My Cows', $total_cows];
if ($connected) $menu['notices'] = ['fa-bell', 'Notifications', 'News', unreadCount((int) $user_id) ?: null];
if ($is_team) $menu['messages'] = ['fa-envelope', 'Messages to owners', 'Texts', todoCount() ?: null];
if ($connected) $menu['history'] = ['fa-history', 'Action history', 'History', null];
if ($is_team) $menu['people'] = ['fa-user-shield', 'Accounts', 'Accounts', null];
$menu['account'] = ['fa-user-cog', $is_team ? 'My account' : 'Account', $is_team ? 'Me' : 'Account', null];

$open_line = $section === 'registry' && $view_cow_id ? 'my_cows' : ($section === 'rejected' ? 'overview' : $section); // a cow record belongs to My Cows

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
    <?php include __DIR__ . '/includes/icon.php'; ?>
    <title>InCOWgnito · Cattle Registry <?php echo $view_cow_id ? '- Certificate View' : 'Dashboard'; ?></title>
    
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js for analytics -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="<?php echo fresh('js/photo-choice.js'); ?>" data-checker="<?php echo fresh('app/photo-check.js'); ?>"></script>
    
    <link rel="stylesheet" href="<?php echo fresh('css/dashboard.css'); ?>">
    <link rel="stylesheet" href="<?php echo fresh('css/app-theme.css'); ?>">
</head>
<body>
    <div class="dashboard-wrapper">
        <div class="dashboard-container">
            <!-- ===== SIDEBAR ===== -->
            <div class="dashboard-sidebar">
                <div class="sidebar-header">
                    <img src="images/app-logo.svg" alt="">
                    <div>
                        <h2>InCOWgnito</h2>
                        <p>Cattle registry</p>
                    </div>
                </div>
                
                <div class="user-profile-card">
                    <div class="profile-picture-small">
                        <?php echo avatar($user, 'profile-img'); ?>
                    </div>
                    <div class="user-info">
                        <h4><?php echo htmlspecialchars($user['full_name']); ?></h4>
                        <p class="user-role"><?php echo $type_name; ?></p>
                    </div>
                </div>
                
                <nav class="dashboard-nav">
                    <ul>
                        <?php foreach($menu as $to => [$icon, $label, $_, $count]): ?>
                        <li><a href="dashboard.php?section=<?php echo $to; ?>" class="<?php echo $open_line === $to ? 'active' : ''; ?>"><i class="fas <?php echo $icon; ?>"></i> <?php echo $label; ?><?php if($count !== null): ?> <span class="badge"><?php echo $count; ?></span><?php endif; ?></a></li>
                        <?php endforeach; ?>
                        <?php if($app_pages): ?>
                        <li class="nav-label"><?php echo $user['user_type'] === 'user' ? 'Buy, sell and check' : 'Office work'; ?></li>
                        <?php foreach($app_pages as $page): [$to, $icon, $label] = $page; ?>
                        <li><a href="app/?web=1#<?php echo $to; ?>"><i class="fas <?php echo $icon; ?>"></i> <?php echo $label; ?><?php if(!empty($page[3])): ?> <span class="badge"><?php echo $page[3]; ?></span><?php endif; ?></a></li>
                        <?php endforeach; endif; ?>
                        <li class="logout-item"><a href="logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                    </ul>
                </nav>
            </div>
            
            <!-- Bottom menu on phones, like the app -->
            <nav class="bottom-nav" aria-label="Main">
                <?php foreach(array_diff_key($menu, ['history' => 1, 'messages' => 1] + ($is_team ? ['my_cows' => 1] : [])) as $to => [$icon, $_, $label]): // officials open their own cows from Home ?>
                <a href="dashboard.php?section=<?php echo $to; ?>" class="<?php echo $open_line === $to ? 'active' : ''; ?>"><i class="fas <?php echo $icon; ?>"></i><?php echo $label; ?><?php if($to === 'notices' && $menu['notices'][3]): ?><span class="dot"><?php echo $menu['notices'][3]; ?></span><?php endif; ?></a>
                <?php endforeach; ?>
                <?php if($connected): ?><a href="app/?web=1#/"><i class="fas fa-mobile-alt"></i>App</a><?php endif; ?>
            </nav>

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
                    
                    <?php if($is_team): ?><p id="readyCows" class="note" role="status" hidden></p><?php endif; ?>
                    <?php // Only inner pages have a back link. The menu opens all other pages.
                    [$back_to, $back_name] = $section == 'registry' && $view_cow_id ? ['my_cows', 'My Cows'] : ($section == 'reviews' && isset($_GET['id']) ? ['reviews', 'Cows to approve'] : ($section == 'rejected' ? ['overview', 'Overview'] : ['', '']));
                    if($back_to): ?>
                    <a class="back-link no-print" href="dashboard.php?section=<?php echo $back_to; ?>"><i class="fas fa-arrow-left"></i> <?php echo $back_name; ?></a>
                    <?php endif; ?>
                    
                    <?php if($is_team && $section == 'overview'): teamHome($me_row, (int) $total_cows); ?>
                    <?php elseif($section == 'reviews'): is_string($_GET['id'] ?? null) ? reviewPage($me_row, $_GET['id']) : reviewsPage($me_row); ?>
                    <?php elseif($section == 'people'): peoplePage($me_row); ?>
                    <?php elseif($section == 'notices'): noticesPage($me_row); ?>
                    <?php elseif($section == 'history'): historyPage($me_row); ?>
                    <?php elseif($section == 'rejected'): rejectedPage($me_row); ?>
                    <?php elseif($section == 'messages'): messagesPage(); ?>
                    <?php elseif($is_team && $section == 'registry' && !$view_cow && (isset($_GET['owner']) || empty($_SESSION['reg_owner']))): ownerPage($me_row); ?>
                    <?php elseif($section == 'overview'): require 'includes/dashboard/overview.php'; ?>
                    <?php elseif($section == 'registry' && $view_cow_id && $view_cow): require 'includes/dashboard/cow.php'; ?>
                    <?php elseif($connected && !$is_server && $section == 'registry'): simpleRegister($me_row); ?>
                    <?php elseif($section == 'registry'): require 'includes/dashboard/registry.php'; ?>
                    <?php elseif($section == 'my_cows'): require 'includes/dashboard/my-cows.php'; ?>
                    <?php elseif($section == 'account'): require 'includes/dashboard/account.php'; ?>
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
        const PAGE = <?php echo json_encode(['step' => (string) ($sub_step ?? ''), 'breed' => (string) ($_SESSION['step1_breed'] ?? ''), 'gender' => (string) ($_SESSION['step1_gender'] ?? ''), 'age' => (string) ($_SESSION['step2_age'] ?? '')], JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    </script>
    <script src="<?php echo fresh('js/registry/common.js'); ?>"></script>
    <?php if($is_team): ?><script src="<?php echo fresh('js/ready-cows.js'); ?>"></script><?php endif; ?>
    <?php if(in_array($sub_step ?? '', ['1', '2', '3'], true)): ?><script src="<?php echo fresh("js/registry/step$sub_step.js"); ?>"></script><?php endif; ?>
</body>
</html>