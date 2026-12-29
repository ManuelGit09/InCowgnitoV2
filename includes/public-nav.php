<?php // Top bar of every public page. The logo opens the first page. Needs js/script.js for the menu on phones. ?>
    <header>
        <nav class="navbar">
            <div class="container nav-container">
                <a href="home.php" class="logo"><img src="images/app-logo.svg" alt="" style="height: 38px; margin-right: 10px;"><span>InCOWgnito</span></a>
                <ul class="nav-menu">
                    <?php $links = ['about.php' => ['fa-info-circle', 'About'], 'contact.php' => ['fa-envelope', 'Contact'], 'verify.php' => ['fa-shield-alt', 'Verify'], 'get-app.php' => ['fa-download', 'Get the app']]
                        + (isset($_SESSION['user_id']) ? ['dashboard.php' => ['fa-tachometer-alt', 'Dashboard'], 'logout.php' => ['fa-sign-out-alt', 'Logout']] : ['login.php' => ['fa-sign-in-alt', 'Login'], 'register.php' => ['fa-user-plus', 'Register']]);
                    foreach ($links as $to => [$icon, $label]): ?>
                    <li><a href="<?php echo $to; ?>" class="nav-link<?php echo basename($_SERVER['SCRIPT_NAME']) === $to ? ' active' : ''; ?>"><i class="fas <?php echo $icon; ?>"></i> <?php echo $label; ?></a></li>
                    <?php endforeach; ?>
                </ul>
                <div class="hamburger"><span class="bar"></span><span class="bar"></span><span class="bar"></span></div>
            </div>
        </nav>
    </header>
