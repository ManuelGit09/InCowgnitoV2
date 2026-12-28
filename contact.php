<?php
require_once 'includes/config.php';

// A message goes to "Reports and messages" of the Market Officials.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $field = fn ($key, $max) => mb_substr(trim((string) ($_POST[$key] ?? '')), 0, $max);
    [$name, $email, $subject, $message] = [$field('name', 100), $field('email', 150), $field('subject', 180), $field('message', 3000)];
    if (!$name || !$subject || !$message || !filter_var($email, FILTER_VALIDATE_EMAIL)) exit(json_encode(['success' => false, 'message' => 'Please fill in all fields with a valid email.']));
    if (!connectedToApp()) exit(json_encode(['success' => false, 'message' => 'Messages are not ready yet. Please use the email address on this page.']));
    if (time() - ($_SESSION['last_message'] ?? 0) < 60) exit(json_encode(['success' => false, 'message' => 'Please wait a minute before sending another message.']));
    $detail = $message . "\n\nFrom: $name, $email";
    $by = $_SESSION['user_id'] ?? null;
    $st = mysqli_prepare($conn, "INSERT INTO reports (kind, title, detail, by_id) VALUES ('Message', ?, ?, ?)");
    mysqli_stmt_bind_param($st, 'ssi', $subject, $detail, $by);
    $sent = mysqli_stmt_execute($st);
    if ($sent) $_SESSION['last_message'] = time();
    exit(json_encode(['success' => $sent, 'message' => $sent ? 'Thank you. Your message was sent to the Market Officials.' : 'The message was not sent. Please try again.']));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact - InCOWgnito</title>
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
                    <li><a href="contact.php" class="nav-link active"><i class="fas fa-envelope"></i> Contact</a></li>
                    
                    <?php if(isset($_SESSION['user_id'])): ?>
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
        <!-- Contact Section -->
        <section class="section contact-section">
            <div class="container">
                <h2 class="section-title">Contact Us</h2>
                
                <div class="contact-content">
                    <div class="contact-info">
                        <h3>Get in Touch</h3>
                        <p>Have questions or need support with the InCOWgnito system? Contact our team!</p>
                        
                        <div class="contact-details">
                            <div class="contact-item">
                                <i class="fas fa-map-marker-alt"></i>
                                <div>
                                    <h4>Address</h4>
                                    <p>Garcia - Rosario - San Juan - Candelaria Rd<br>Padre Garcia, 4224 Batangas, Philippines</p>
                                </div>
                            </div>
                            
                            <div class="contact-item">
                                <i class="fas fa-envelope"></i>
                                <div>
                                    <h4>Email</h4>
                                    <p>incowgnito.official@gmail.com</p>
                                </div>
                            </div>
                            
                            <div class="contact-item">
                                <i class="fas fa-clock"></i>
                                <div>
                                    <h4>Operating Hours</h4>
                                    <p>Always Open Monday-Sunday</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="contact-form">
                        <h3>Send us a Message</h3>
                        <form id="contactForm">
                            <div class="form-group">
                                <input type="text" id="contact_name" placeholder="Your Name" required>
                            </div>
                            <div class="form-group">
                                <input type="email" id="contact_email" placeholder="Your Email" required>
                            </div>
                            <div class="form-group">
                                <input type="text" id="contact_subject" placeholder="Subject" required>
                            </div>
                            <div class="form-group">
                                <textarea id="contact_message" placeholder="Your Message" rows="5" required></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Send Message</button>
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
        // Contact form submission
        document.addEventListener('DOMContentLoaded', function() {
            const contactForm = document.getElementById('contactForm');
            if (contactForm) {
                contactForm.addEventListener('submit', function(e) {
                    e.preventDefault();
                    
                    // Get form values
                    const name = document.getElementById('contact_name').value;
                    const email = document.getElementById('contact_email').value;
                    const subject = document.getElementById('contact_subject').value;
                    const message = document.getElementById('contact_message').value;
                    
                    // Simple validation
                    if (!name || !email || !subject || !message) {
                        alert('Please fill in all fields.');
                        return;
                    }
                    
                    fetch('contact.php', { method: 'POST', body: new URLSearchParams({ name, email, subject, message }) })
                        .then(r => r.json())
                        .then(a => { alert(a.message); if (a.success) contactForm.reset(); })
                        .catch(() => alert('The message was not sent. Please try again.'));
                });
            }
        });
    </script>
</body>
</html> 