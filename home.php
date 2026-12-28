<?php 
// Try to include config, but don't break if it fails
@include 'includes/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home - InCOWgnito</title>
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
                    <li><a href="home.php" class="nav-link active"><i class="fas fa-home"></i> Home</a></li>
                    <li><a href="about.php" class="nav-link"><i class="fas fa-info-circle"></i> About</a></li>
                    <li><a href="contact.php" class="nav-link"><i class="fas fa-envelope"></i> Contact</a></li>
                    
                    <?php 
                    // Check if session is available
                    if(session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user_id'])): 
                    ?>
                        <li><a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                        <li><a href="logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                        <li class="user-welcome">
                            <i class="fas fa-user"></i> Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>
                        </li>
                    <?php else: ?>
                        <li><a href="login.php" class="nav-link"><i class="fas fa-sign-in-alt"></i> Login</a></li>
                        <li><a href="register.php" class="nav-link"><i class="fas fa-user-plus"></i> Register</a></li>
                    <?php endif; ?>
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
        <!-- Hero Section -->
        <section class="hero">
            <div class="container">
                <div class="hero-content">
                    <h1>InCOWgnito</h1>
                    <h2>Cattle registry of Padre Garcia, Batangas</h2>
                    <p>Register your cow with four photos and its ownership certificate. A Market Official checks it, then your certificate is ready to print.</p>
                    
                    <?php 
                    // Check if session is available
                    if(session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user_id'])): 
                    ?>
                        <div class="hero-buttons">
                            <a href="dashboard.php" class="btn btn-primary">Go to dashboard</a>
                            <a href="dashboard.php?section=registry" class="btn btn-secondary">Register a cow</a>
                        </div>
                    <?php else: ?>
                        <div class="hero-buttons">
                            <a href="register.php" class="btn btn-primary">Sign up</a>
                            <a href="login.php" class="btn btn-secondary">Log in</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
        <div class="container home-links">
            <a class="home-link" href="verify.php"><i class="fas fa-shield-alt"></i><span><strong>Verify ownership</strong><small>Check a reference number. No account needed.</small></span></a>
            <a class="home-link" href="get-app.php"><i class="fas fa-download"></i><span><strong>Download the app</strong><small>For Android phones. Register cows, even without internet.</small></span></a>
            <a class="home-link" href="app/"><i class="fas fa-mobile-alt"></i><span><strong>Open the app here</strong><small>Use it in this browser, without installing.</small></span></a>
            <a class="home-link" href="contact.php"><i class="fas fa-envelope"></i><span><strong>Ask a question</strong><small>Send a message to the Market Officials.</small></span></a>
        </div>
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
</body>
</html>