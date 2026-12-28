<?php
require_once 'includes/config.php';

// After scanning a QR code, the owner returns to that cow.
$cow = is_string($_REQUEST['cow'] ?? null) && preg_match('/^COW-\d{4}-\d{3,}$/', $_REQUEST['cow']) ? $_REQUEST['cow'] : '';
$next = $cow ? "verify.php?id=$cow" : 'dashboard.php';

if(isset($_SESSION['user_id'])) {
    header("Location: $next");
    exit();
}

$error = '';
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (connectedToApp()) {
        // Same check as the app: approval, suspension and too many wrong tries.
        require_once 'api/lib.php';
        try { $user = checkLogin((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? '')); }
        catch (AppError $e) { $user = null; $error = $e->getMessage(); }
    } else {
        $email = trim($_POST['username'] ?? '');
        $st = mysqli_prepare($conn, 'SELECT * FROM users WHERE email = ?');
        mysqli_stmt_bind_param($st, 's', $email);
        mysqli_stmt_execute($st);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        if (!$user || !password_verify($_POST['password'] ?? '', $user['password'])) { $user = null; $error = 'Wrong email or password'; }
    }
    if ($user) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['email']; // Store email as username for compatibility
        $_SESSION['user_type'] = $user['user_type'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['email'] = $user['email'];
        header("Location: $next");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - InCOWgnito</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/app-theme.css?v=3">
</head>
<body>
    <!-- Navigation -->
    <header>
        <nav class="navbar">
            <div class="container nav-container">
                <a href="home.php" class="logo">
                    <img src="images/app-logo.svg" alt="" style="height: 38px; margin-right: 10px;">
                    <span>InCOWgnito</span>
                </a>
                
                <ul class="nav-menu">
                    <li><a href="home.php" class="nav-link"><i class="fas fa-home"></i> Home</a></li>
                    <li><a href="about.php" class="nav-link"><i class="fas fa-info-circle"></i> About</a></li>
                    <li><a href="contact.php" class="nav-link"><i class="fas fa-envelope"></i> Contact</a></li>
                    <li><a href="login.php" class="nav-link active"><i class="fas fa-sign-in-alt"></i> Login</a></li>
                    <li><a href="register.php" class="nav-link"><i class="fas fa-user-plus"></i> Register</a></li>
                </ul>
                
                <div class="hamburger">
                    <span class="bar"></span>
                    <span class="bar"></span>
                    <span class="bar"></span>
                </div>
            </div>
        </nav>
    </header>
    
    <!-- Main Content -->
    <main>
        <section class="auth-section">
            <div class="container">
                <div class="auth-container">
                    <a class="back-link" href="home.php"><i class="fas fa-arrow-left"></i> Home</a>
                    <div class="auth-card">
                        <p class="eyebrow">Digital cattle registry</p>
                        <h2 class="auth-title">Welcome back</h2>
                        <p class="auth-subtitle">Log in to manage your cattle and certificates.</p>
                        
                        <?php if($error): ?>
                            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
                        <?php endif; ?>
                        
                        <form method="POST" action="login.php" class="auth-form">
                            <?php if ($cow): ?><input type="hidden" name="cow" value="<?php echo $cow; ?>"><p class="note">Log in to open the certificate of <?php echo $cow; ?>.</p><?php endif; ?>
                            <div class="form-group">
                                <label for="username"><i class="fas fa-user"></i> Email Address</label>
                                <input type="email" id="username" name="username" placeholder="Enter your email" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="password"><i class="fas fa-lock"></i> Password</label>
                                <div style="position: relative;">
                                    <input type="password" id="password" name="password" required>
                                    <span class="toggle-password" onclick="togglePassword()" style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer;">
                                        <i class="fas fa-eye"></i>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <button type="submit" class="btn btn-primary btn-block">Log in</button>
                            </div>
                            
                            <div class="auth-links">
                                <p>Don't have an account? <a href="register.php">Register here</a></p>
                                <p><a href="app/#/reset-password">Forgot password?</a></p>
                                <p><a href="get-app.php">Download the app for Android</a></p>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </main>
    
    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3><i class="fas fa-cow"></i> InCOWgnito</h3>
                    <p>AI-Powered Cow Recognition and Digital Ownership Registry System for Secure Livestock Management</p>
                    <p>Padre Garcia Livestock Auction Market</p>
                </div>
                
                <div class="footer-section">
                    <h3>Development Team</h3>
                    <ul>
                        <li>Queenie Marie O. Magcawas</li>
                        <li>Jon Arrel R. Rojas</li>
                        <li>Denise Anne P. Matanguihan</li>
                        <li>Joseph W. Bacroya</li>
                    </ul>
                </div>
                
                <div class="footer-section">
                    <h3>Contact Info</h3>
                    <p><i class="fas fa-map-marker-alt"></i> Garcia - Rosario - San Juan - Candelaria Rd, Padre Garcia, 4224 Batangas</p>
                    <p><i class="fas fa-envelope"></i> incowgnito.official@gmail.com</p>
                    <p><i class="fas fa-clock"></i> Always Open Monday-Sunday</p>
                </div>
            </div>
            
            <div class="footer-bottom">
                <p>&copy; <?php echo date('Y'); ?> InCOWgnito - All Rights Reserved</p>
                <p>Bachelor of Science in Computer Engineering - University of Batangas - Lipa City</p>
            </div>
        </div>
    </footer>
    
    <script src="js/script.js"></script>
    <script>
        function togglePassword() {
            const passwordField = document.getElementById('password');
            const toggleIcon = document.querySelector('.toggle-password i');
            
            if(passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }
        
        // Mobile menu toggle
        document.addEventListener('DOMContentLoaded', function() {
            const hamburger = document.querySelector('.hamburger');
            if(hamburger) {
                hamburger.addEventListener('click', function() {
                    const navMenu = document.querySelector('.nav-menu');
                    this.classList.toggle('active');
                    navMenu.classList.toggle('active');
                });
                
                // Close menu when clicking on a link
                document.querySelectorAll('.nav-menu a').forEach(n => {
                    n.addEventListener('click', () => {
                        hamburger.classList.remove('active');
                        navMenu.classList.remove('active');
                    });
                });
            }
        });
    </script>
</body>
</html>