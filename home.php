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
</head>
<body>
    <!-- Navigation -->
    <header>
        <nav class="navbar">
            <div class="container nav-container">
                <a href="home.php" class="logo">
                    <img src="images/logo.png" alt="InCOWgnito Logo" style="height: 40px; margin-right: 10px;">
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
                    <h1>Welcome to <span class="highlight">InCOWgnito</span></h1>
                    <h2>AI-Powered Cow Recognition & Digital Ownership Registry</h2>
                    <p>Transforming livestock management in Padre Garcia, Batangas through artificial intelligence and secure digital documentation.</p>
                    
                    <?php 
                    // Check if session is available
                    if(session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user_id'])): 
                    ?>
                        <div class="hero-buttons">
                            <a href="dashboard.php" class="btn btn-primary">Go to Dashboard</a>
                            <a href="dashboard.php?section=registry" class="btn btn-secondary">Register New Cow</a>
                        </div>
                    <?php else: ?>
                        <div class="hero-buttons">
                            <a href="register.php" class="btn btn-primary">Get Started</a>
                            <a href="login.php" class="btn btn-secondary">Login</a>
                        </div>
                    <?php endif; ?>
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
</body>
</html>