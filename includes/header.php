<?php
// includes/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Determine the correct base path for CSS
$base_path = dirname(dirname($_SERVER['SCRIPT_NAME']));
$css_path = rtrim($base_path, '/') . '/css/style.css';

// Check if CSS file exists
$css_file = dirname(dirname(__FILE__)) . '/css/style.css';
if (!file_exists($css_file)) {
    error_log("CSS file not found: " . $css_file);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cow Registry System - Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?php echo $css_path; ?>">
</head>
<body>
    <!-- Simple navigation for dashboard -->
    <div class="dashboard-header-bar" style="background-color: #800000; color: white; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center;">
        <div class="logo">
            <a href="home.php" style="color: white; text-decoration: none; font-weight: bold; font-size: 1.2rem;">
                <i class="fas fa-cow"></i> InCOWgnito
            </a>
        </div>
        <div class="user-menu">
            <span style="margin-right: 15px;">Welcome, <?php echo isset($_SESSION['full_name']) ? htmlspecialchars($_SESSION['full_name']) : 'User'; ?></span>
            <a href="logout.php" style="color: white; text-decoration: none;">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>