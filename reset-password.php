<?php
/** Forgotten password on the website. The link in the email, or a log-in with a one-time password, opens this page with ?key= (api/password.php). */
require_once 'includes/config.php';
require_once 'api/lib.php';
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$in = fn (string $name) => is_string($_REQUEST[$name] ?? null) ? $_REQUEST[$name] : '';
$key = $in('key');
$error = $done = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ($key !== '') { setPasswordWithLink($key, $in('password'), $in('again')); $done = 'password'; }
        elseif (!filter_var(trim($in('email')), FILTER_VALIDATE_EMAIL)) throw new AppError('Enter a valid email address');
        elseif ($in('way') === 'official') { askOfficialForPassword($in('email')); $done = 'official'; }
        else { sendResetLink($in('email')); $done = 'email'; }
    } catch (AppError $e) { $error = $e->getMessage(); }
}
$account = $key !== '' && !$done ? accountOfLink($key) : null;
$title = $done === 'password' ? 'Password changed' : ($done ? 'Request sent' : ($account ? 'Choose a new password' : ($key !== '' ? 'This link does not work' : 'Forgot your password?')));
$safe = fn (string $text) => htmlspecialchars($text, ENT_QUOTES);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="referrer" content="no-referrer">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/icon.php'; ?>
    <title>New password - InCOWgnito</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?php echo fresh('css/app-theme.css'); ?>">
</head>
<body>
    <?php include __DIR__ . '/includes/public-nav.php'; ?>
    
    <!-- Main Content -->
    <main>
        <section class="auth-section">
            <div class="container">
                <div class="auth-container">
                    <div class="auth-card">
                        <p class="eyebrow">Account recovery</p>
                        <h2 class="auth-title"><?php echo $done === 'email' ? 'Email sent' : $title; ?></h2>
                        <?php if ($error && ($account || $key === '')): ?><div class="alert alert-error" role="alert"><?php echo $safe($error); ?></div><?php endif; ?>

                        <?php if ($done === 'password'): ?>
                        <p class="auth-subtitle">You can now log in on the website and in the app with your new password.</p>
                        <?php elseif ($done === 'email'): ?>
                        <p class="auth-subtitle">We sent a link to <b><?php echo $safe(trim($in('email'))); ?></b>. It can take a few minutes. Look in Spam too.</p>
                        <p class="note">The link works once, for one hour. No email? Ask a Market Official at the municipal office and bring your ID.</p>
                        <?php elseif ($done === 'official'): ?>
                        <p class="auth-subtitle">The Market Officials were told. Bring your ID to the municipal office to get a new password.</p>
                        <?php elseif ($account): ?>
                        <p class="auth-subtitle"><?php echo $account['way'] === 'official' ? 'You used a one-time password. Choose your own password to continue. ' : ''; ?>For the account <?php echo $safe($account['email']); ?></p>
                        <form method="POST" action="reset-password.php" class="auth-form">
                            <input type="hidden" name="key" value="<?php echo $safe($key); ?>">
                            <div class="form-group">
                                <label for="password"><i class="fas fa-lock"></i> New password</label>
                                <div style="position: relative;">
                                    <input type="password" id="password" name="password" autocomplete="new-password" required>
                                    <button type="button" class="toggle-password" aria-label="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="again"><i class="fas fa-lock"></i> New password again</label>
                                <div style="position: relative;">
                                    <input type="password" id="again" name="again" autocomplete="new-password" required>
                                    <button type="button" class="toggle-password" aria-label="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                                </div>
                            </div>
                            <p class="note">At least 8 characters, with a capital letter, a small letter, a number and a symbol.</p>
                            <div class="form-group"><button type="submit" class="btn btn-primary btn-block">Save new password</button></div>
                        </form>
                        <?php elseif ($key !== ''): ?>
                        <p class="auth-subtitle">It was already used, it is older than one hour, or a newer one was made. With a one-time password: log in with it again.</p>
                        <a class="btn btn-primary btn-block" href="reset-password.php">Ask for a new link</a>
                        <?php else: ?>
                        <p class="auth-subtitle">Enter the email of your account. We send a link to it, so you can choose a new password.</p>
                        <form method="POST" action="reset-password.php" class="auth-form">
                            <div class="form-group">
                                <label for="email"><i class="fas fa-envelope"></i> Email Address</label>
                                <input type="email" id="email" name="email" value="<?php echo $safe($in('email')); ?>" placeholder="Enter your email" autocomplete="email" required>
                            </div>
                            <div class="form-group"><button type="submit" name="way" value="email" class="btn btn-primary btn-block">Send the link to my email</button></div>
                            <div class="form-group"><button type="submit" name="way" value="official" class="btn btn-secondary btn-block">Ask a Market Official instead</button></div>
                            <p class="note">The official checks your ID and gives you a one-time password in person.</p>
                        </form>
                        <?php endif; ?>
                        <div class="auth-links"><p><a href="login.php">Back to log in</a></p></div>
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
                    <p><i class="fas fa-envelope"></i> incowgnitov2@gmail.com</p>
                    <p><i class="fas fa-clock"></i> Always Open Monday-Sunday</p>
                </div>
            </div>
            
            <div class="footer-bottom">
                <p>&copy; <?php echo date('Y'); ?> InCOWgnito - All Rights Reserved</p>
                <p>Bachelor of Science in Computer Engineering - University of Batangas - Lipa City</p>
            </div>
        </div>
    </footer>
    
    <script src="<?php echo fresh('js/script.js'); ?>"></script>
</body>
</html>