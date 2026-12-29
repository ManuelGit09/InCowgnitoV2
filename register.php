<?php
require_once 'includes/config.php';

if(isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error = '';
$success = '';
$email = $full_name = $user_type = $place_code = $street = '';
require_once 'api/places.php';
$email_error = $password_error = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Sanitize and validate inputs
    $email = mb_strtolower(trim($_POST['email']));
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $full_name = trim($_POST['full_name']);
    // A new Market Official waits until another official approves the account.
    $user_type = ($_POST['user_type'] ?? '') === 'admin' ? 'admin' : 'user';
    $place_code = trim((string) ($_POST['place_code'] ?? ''));
    $street = mb_substr(trim((string) ($_POST['street'] ?? '')), 0, 90);
    $place = addressText($place_code, $street);
    $terms_accepted = isset($_POST['terms']) ? true : false;
    
    // Validation flags
    $valid = true;
    
    // Validate full name (2-100 characters, letters and spaces only)
    if(!preg_match("/^[\p{L}\s.'\-]{2,100}$/u", $full_name)) {
        $error = "Full name must be 2-100 characters and contain only letters";
        $valid = false;
    }
    
    // The barangay puts the cows of this person on the map
    if($place === null) {
        $error = "Choose the province, municipality and barangay of your permanent address";
        $valid = false;
    }
    
    // Validate email
    if(!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email_error = "Please enter a valid email address";
        $valid = false;
    }
    
    // Validate password strength
    $password_errors = [];
    if(strlen($password) < 8) {
        $password_errors[] = "At least 8 characters";
    }
    if(!preg_match("/[A-Z]/", $password)) {
        $password_errors[] = "At least one uppercase letter";
    }
    if(!preg_match("/[a-z]/", $password)) {
        $password_errors[] = "At least one lowercase letter";
    }
    if(!preg_match("/[0-9]/", $password)) {
        $password_errors[] = "At least one number";
    }
    if(!preg_match("/[!@#$%^&*()\-_=+{};:,<.>]/", $password)) {
        $password_errors[] = "At least one special character (!@#$%^&* etc.)";
    }
    
    if(count($password_errors) > 0) {
        $password_error = "Password requirements: " . implode(", ", $password_errors);
        $valid = false;
    }
    
    // Check if passwords match
    if($password !== $confirm_password) {
        $error = "Passwords do not match!";
        $valid = false;
    }
    
    // Check terms acceptance
    if(!$terms_accepted) {
        $error = "You must accept the Terms of Service and Privacy Policy";
        $valid = false;
    }
    
    if($valid) {
        // Check if email already exists
        $check = mysqli_prepare($conn, 'SELECT id FROM users WHERE email = ?');
        mysqli_stmt_bind_param($check, 's', $email);
        $check_result = mysqli_stmt_execute($check) ? mysqli_stmt_get_result($check) : false;
        
        if(!$check_result) {
            $error = "Database error: " . mysqli_error($conn);
        } elseif(mysqli_num_rows($check_result) > 0) {
            $error = "An account with this email already exists. Please try logging in or use a different email.";
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Set default profile picture
            $profile_picture = 'default.jpg';
            
            // Insert user - match your database columns (no username field)
            // A new Market Official waits until another Market Official approves the account.
            $waits = $user_type === 'admin';
            if ($waits && !connectedToApp()) {
                $error = 'Market Official accounts cannot be made yet. Contact the municipal office.';
            } else {
                $extra = connectedToApp() ? [', status', $waits ? ", 'pending'" : ", 'active'"] : ['', ''];
                $insert = mysqli_prepare($conn, "INSERT INTO users (full_name, email, password, profile_picture, user_type, created_at$extra[0]) VALUES (?, ?, ?, ?, ?, NOW()$extra[1])");
                mysqli_stmt_bind_param($insert, 'sssss', $full_name, $email, $hashed_password, $profile_picture, $user_type);
            }
            
            if($error) {
                // shown above the form
            } elseif(mysqli_stmt_execute($insert)) {
                $user_id = mysqli_insert_id($conn);
                if (connectedToApp()) { require_once 'api/lib.php'; q('UPDATE users SET place = ?, place_code = ?, street = ? WHERE id = ?', [$place, $place_code, $street ?: null, $user_id]); tellNewAccount((int) $user_id); }
                
                // Success message
                $success = $waits
                    ? 'Request sent. A Market Official must approve this account before you can log in.'
                    : "Registration successful! You can now <a href='login.php'>log in</a> to your account.";
                
                // Clear form data
                $email = $full_name = $user_type = $place_code = $street = '';
                
            } else {
                $error = "Registration failed: " . mysqli_error($conn);
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/icon.php'; ?>
    <title>Register - InCOWgnito</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    .password-input-container {
        position: relative;
    }
    
    .toggle-password {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        cursor: pointer;
        color: #666;
        z-index: 10;
    }
    
    .required {
        color: #ff0000;
    }
    
    .checkbox-label {
        display: flex;
        align-items: flex-start;
        cursor: pointer;
    }
    
    .checkbox-label input {
        margin-right: 10px;
        margin-top: 3px;
    }
    
    .input-error {
        color: #dc3545;
        font-size: 12px;
        margin-top: 5px;
    }
    
    .form-text {
        font-size: 12px;
        color: #666;
        margin-top: 5px;
        display: block;
    }
    
    .password-strength {
        height: 5px;
        border-radius: 3px;
        margin-top: 5px;
        background-color: #eee;
        overflow: hidden;
    }
    
    .strength-bar {
        height: 100%;
        width: 0%;
        transition: width 0.3s, background-color 0.3s;
    }
    
    .auth-card {
        max-width: 500px;
        margin: 0 auto;
    }
    </style>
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
                        <div class="auth-header">
                            <h2 class="auth-title">Create Account</h2>
                            <p class="auth-subtitle">Join InCOWgnito - Secure Livestock Management System</p>
                        </div>
                        
                        <?php if($error): ?>
                            <div class="alert alert-error">
                                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($success): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="register.php" class="auth-form" id="registerForm">
                            <div class="form-group">
                                <label for="full_name"><i class="fas fa-user"></i> Full Name <span class="required">*</span></label>
                                <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($full_name); ?>" 
                                       placeholder="Enter your full name" required>
                                <small class="form-text">Your name as it appears on official documents</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="email"><i class="fas fa-envelope"></i> Email Address <span class="required">*</span></label>
                                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" 
                                       placeholder="Enter your email address" required>
                                <?php if($email_error): ?>
                                    <div class="input-error"><?php echo $email_error; ?></div>
                                <?php endif; ?>
                                <small class="form-text">This will be used to login to your account</small>
                            </div>
                            
                            <?php addressFields($place_code, $street); ?>
                            
                            <div class="form-group">
                                <label for="user_type"><i class="fas fa-user-tie"></i> Account Type <span class="required">*</span></label>
                                <select id="user_type" name="user_type" required>
                                    <option value="" disabled selected>Select your role</option>
                                    <option value="user" <?php echo ($user_type == 'user') ? 'selected' : ''; ?>>Farmer / Livestock Owner</option>
                                    <option value="admin" <?php echo ($user_type == 'admin') ? 'selected' : ''; ?>>Market Official</option>
                                </select>
                                <small class="form-text">Select your primary role in the livestock industry</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="password"><i class="fas fa-lock"></i> Password <span class="required">*</span></label>
                                <div class="password-input-container">
                                    <input type="password" id="password" name="password" 
                                           placeholder="Create a strong password" required>
                                    <button type="button" class="toggle-password" aria-label="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                                </div>
                                <?php if($password_error): ?>
                                    <div class="input-error"><?php echo $password_error; ?></div>
                                <?php endif; ?>
                                <div class="password-strength">
                                    <div class="strength-bar" id="strengthBar"></div>
                                </div>
                                <small class="form-text">Minimum 8 characters with uppercase, lowercase, number, and special character</small>
                            </div>
                            
                            <div class="form-group">
                                <label for="confirm_password"><i class="fas fa-lock"></i> Confirm Password <span class="required">*</span></label>
                                <div class="password-input-container">
                                    <input type="password" id="confirm_password" name="confirm_password" 
                                           placeholder="Re-enter your password" required>
                                    <button type="button" class="toggle-password" aria-label="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                                </div>
                            </div>
                            
                            <div class="form-group checkbox-group">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="terms" id="terms" required>
                                    <span>I agree to the <a href="terms.php" target="_blank">Terms of Service</a> and <a href="privacy.php" target="_blank">Privacy Policy</a> <span class="required">*</span></span>
                                </label>
                            </div>
                            
                            <div class="form-group">
                                <button type="submit" class="btn btn-primary btn-block" id="submitBtn">
                                    <i class="fas fa-user-plus"></i> Create Account
                                </button>
                            </div>
                            
                            <div class="auth-links">
                                <p>Already have an account? <a href="login.php">Login here</a></p>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </main>
    
    <script src="<?php echo fresh('js/script.js'); ?>"></script>
    <script>
    // Password strength indicator
    document.getElementById('password').addEventListener('input', function(e) {
        const password = e.target.value;
        const strengthBar = document.getElementById('strengthBar');
        
        let strength = 0;
        let color = '#f44336'; // Red
        
        // Check criteria
        if (password.length >= 8) strength += 20;
        if (password.length >= 12) strength += 10;
        if (/[A-Z]/.test(password)) strength += 20;
        if (/[a-z]/.test(password)) strength += 20;
        if (/[0-9]/.test(password)) strength += 20;
        if (/[!@#$%^&*()\-_=+{};:,<.>]/.test(password)) strength += 20;
        
        // Cap at 100
        strength = Math.min(strength, 100);
        
        // Determine color
        if (strength >= 80) {
            color = '#4CAF50'; // Green
        } else if (strength >= 50) {
            color = '#ff9800'; // Orange
        } else {
            color = '#f44336'; // Red
        }
        
        strengthBar.style.width = strength + '%';
        strengthBar.style.backgroundColor = color;
    });
    
    // Form validation
    document.getElementById('registerForm').addEventListener('submit', function(e) {
        const password = document.getElementById('password').value;
        const confirmPassword = document.getElementById('confirm_password').value;
        const terms = document.getElementById('terms').checked;
        
        if (!terms) {
            e.preventDefault();
            alert('You must agree to the Terms of Service and Privacy Policy');
            return false;
        }
        
        if (password !== confirmPassword) {
            e.preventDefault();
            alert('Passwords do not match!');
            return false;
        }
        
        // Password strength check (simplified - only length check)
        if (password.length < 8) {
            e.preventDefault();
            alert('Password must be at least 8 characters long');
            return false;
        }
        
        // Show loading state
        const submitBtn = document.getElementById('submitBtn');
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creating Account...';
        submitBtn.disabled = true;
    });
    </script>
</body>
</html>