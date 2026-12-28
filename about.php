<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About - InCOWgnito</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Additional team styles */
        .team-section {
            margin-top: 60px;
            padding-top: 40px;
            border-top: 1px solid #e0e0e0;
        }
        
        .section-subtitle {
            color: #651c32;
            margin-bottom: 30px;
            text-align: center;
            font-size: 1.8rem;
        }
        
        .team-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
            margin-top: 30px;
        }
        
        .team-member {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            border: 1px solid #e0e0e0;
        }
        
        .team-member:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        
        .member-photo {
            width: 180px;
            height: 180px;
            margin: 0 auto 20px;
            border-radius: 50%;
            overflow: hidden;
            border: 5px solid #651c32;
        }
        
        .member-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .team-member h4 {
            color: #651c32;
            margin-bottom: 8px;
            font-size: 1.3rem;
        }
        
        .member-role {
            color: #666;
            margin-bottom: 10px;
            font-weight: 500;
        }
        
        .member-email {
            color: #333;
            margin-bottom: 5px;
            font-size: 0.9rem;
        }
        
        @media (max-width: 768px) {
            .team-grid {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
                gap: 20px;
            }
            
            .member-photo {
                width: 150px;
                height: 150px;
            }
        }
        
        @media (max-width: 480px) {
            .team-grid {
                grid-template-columns: 1fr;
                max-width: 300px;
                margin-left: auto;
                margin-right: auto;
            }
        }

        .about-content { margin: 40px 0; }
        .about-text h3 {
            color: #651c32;
            margin: 30px 0 15px 0;
            font-size: 1.5rem;
        }
        .about-text p {
            color: #555;
            line-height: 1.6;
            margin-bottom: 20px;
            font-size: 1.1rem;
        }

        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }

        .feature-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            text-align: center;
            border: 1px solid #e0e0e0;
            transition: transform 0.3s ease;
        }

        .feature-card:hover {
            transform: translateY(-5px);
        }

        .feature-card i {
            font-size: 2.5rem;
            color: #651c32;
            margin-bottom: 15px;
        }

        .feature-card h4 {
            color: #651c32;
            margin-bottom: 10px;
            font-size: 1.2rem;
        }

        .feature-card p {
            color: #666;
            font-size: 0.95rem;
            line-height: 1.5;
        }
    </style>
    <link rel="stylesheet" href="css/app-theme.css?v=3">
</head>
<body>

<header>
    <nav class="navbar">
        <div class="container nav-container">
            <a href="home.php" class="logo">
                <img src="images/app-logo.svg" alt="" style="height: 38px; margin-right: 10px;">
                <span>InCOWgnito</span>
            </a>

            <ul class="nav-menu">
                <li><a href="home.php" class="nav-link"><i class="fas fa-home"></i> Home</a></li>
                <li><a href="about.php" class="nav-link active"><i class="fas fa-info-circle"></i> About</a></li>
                <li><a href="contact.php" class="nav-link"><i class="fas fa-envelope"></i> Contact</a></li>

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

<main>
    <section class="section">
        <div class="container">
            <h2 class="section-title">About InCOWgnito</h2>

            <div class="about-content">
                <div class="about-text">

                    <h3>Our Mission</h3>
                    <p>To develop a practical AI-based cow recognition and digital ownership system that helps farmers and livestock traders in Padre Garcia.</p>

                    <h3>Our Vision</h3>
                    <p>To support the cow trading community of Padre Garcia by introducing a simple and effective digital approach to cow identification and ownership tracking, contributing to safer transactions and improved local livestock management in the future.</p>

                    <h3>Key Features</h3>
                    <div class="features-grid">
                        <div class="feature-card">
                            <i class="fas fa-cow"></i>
                            <h4>Cow identification</h4>
                            <p>The server PC finds the breed, gender and side of the cow in each photo</p>
                        </div>

                        <div class="feature-card">
                            <i class="fas fa-file-contract"></i>
                            <h4>Ownership records</h4>
                            <p>Each approved cow has a certificate and a list of its owners</p>
                        </div>

                        <div class="feature-card">
                            <i class="fas fa-camera"></i>
                            <h4>Four photos</h4>
                            <p>Front, back, left and right, so an official can compare the cow</p>
                        </div>

                        <div class="feature-card">
                            <i class="fas fa-search"></i>
                            <h4>Certificate reading</h4>
                            <p>The number, name and sex are read from a photo of the paper certificate</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Team -->
            <div class="team-section">
                <h3 class="section-subtitle">Development Team</h3>
                <div class="team-grid">

                    <!-- 1. QUEENIE -->
                    <div class="team-member">
                        <div class="member-photo">
                            <img src="images/team/queenie.jpg" alt="Queenie Marie O. Magcawas">
                        </div>
                        <h4>Queenie Marie O. Magcawas</h4>
                        <p class="member-role"><strong>Lead Developer (AI & Web Systems)</strong></p>
                        <p class="member-email">
                            <i class="fas fa-envelope"></i> 2321197@ub.edu.ph
                        </p>
                    </div>

                    <!-- 2. ARREL -->
                    <div class="team-member">
                        <div class="member-photo">
                            <img src="images/team/arrel.jpeg" alt="Jon Arrel R. Rojas">
                        </div>
                        <h4>Jon Arrel R. Rojas</h4>
                        <p class="member-role"><strong>OCR Systems Developer</strong></p>
                        <p class="member-email">
                            <i class="fas fa-envelope"></i> 2220556@ub.edu.ph
                        </p>
                    </div>

                    <!-- 3. DENISE -->
                    <div class="team-member">
                        <div class="member-photo">
                            <img src="images/team/denise.jpg" alt="Denise Anne P. Matanguihan">
                        </div>
                        <h4>Denise Anne P. Matanguihan</h4>
                        <p class="member-role"><strong>Research Analyst</strong></p>
                        <p class="member-email">
                            <i class="fas fa-envelope"></i> 2220553@ub.edu.ph
                        </p>
                    </div>

                    <!-- 4. JOSEPH -->
                    <div class="team-member">
                        <div class="member-photo">
                            <img src="images/team/joseph.png" alt="Joseph W. Bacroya">
                        </div>
                        <h4>Joseph W. Bacroya</h4>
                        <p class="member-role"><strong>System Design Support</strong></p>
                        <p class="member-email">
                            <i class="fas fa-envelope"></i> 2220700@ub.edu.ph
                        </p>
                    </div>

                </div>
            </div>

        </div>
    </section>
</main>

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