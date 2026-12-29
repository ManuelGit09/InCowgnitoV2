<?php
require_once 'python_auth_bridge.php';

// Initialize Python Auth Bridge
$pythonAuth = new PythonAuthBridge('http://localhost:5000');

// Check if already logged in
if($pythonAuth->isLoggedIn()) {
    header("Location: dashboard.php");
    exit();
}

$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $email = trim($_POST['email']);
    $full_name = trim($_POST['full_name']);
    
    // Validation
    if(empty($username) || empty($password)) {
        $error = "Username and password are required";
    } elseif(strlen($password) < 6) {
        $error = "Password must be at least 6 characters";
    } elseif($password !== $confirm_password) {
        $error = "Passwords do not match";
    } else {
        // Try to register
        $result = $pythonAuth->register($username, $password, $email, $full_name);
        
        if($result['success']) {
            // Successfully registered and auto-logged in
            header("Location: dashboard.php");
            exit();
        } else {
            $error = $result['message'];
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
        :root {
            --maroon: #800000;
            --maroon-dark: #4a0000;
            --glass-bg: rgba(255, 255, 255, 0.9);
            --glass-border: rgba(255, 255, 255, 0.2);
        }

        body {
            background-color: #f8f9fa;
        }

        .auth-section {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--maroon) 0%, #5d0000 50%, var(--maroon-dark) 100%);
            padding: 60px 20px;
            position: relative;
        }

        .auth-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('https://www.transparenttextures.com/patterns/cubes.png');
            opacity: 0.1;
        }

        .auth-container {
            width: 100%;
            max-width: 550px;
            z-index: 1;
        }

        .auth-logo {
            text-align: center;
            margin-bottom: 30px;
        }

        .auth-logo img {
            height: 60px;
            filter: drop-shadow(0 4px 8px rgba(0,0,0,0.3));
        }

        .auth-logo h1 {
            color: white;
            font-size: 2.2rem;
            font-weight: 800;
            letter-spacing: -1px;
            margin-top: 10px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }

        .auth-card {
            background: var(--glass-bg);
            backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            padding: 40px;
            box-shadow: 0 25px 50px rgba(0,0,0,0.4);
        }

        .auth-header {
            text-align: center;
            margin-bottom: 35px;
        }

        .auth-title {
            font-size: 1.8rem;
            color: var(--maroon);
            margin-bottom: 8px;
            font-weight: 700;
        }

        .auth-subtitle {
            font-size: 0.95rem;
            color: #666;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 0.85rem;
            font-weight: 700;
            color: #444;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-control-wrapper {
            position: relative;
        }

        .form-control-wrapper i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #aaa;
            transition: color 0.3s;
        }

        .auth-form input {
            width: 100%;
            padding: 12px 15px 12px 42px;
            border: 2px solid #eee;
            border-radius: 12px;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            background: #fff;
        }

        .auth-form input:focus {
            outline: none;
            border-color: var(--maroon);
            background: white;
            box-shadow: 0 0 0 4px rgba(128, 0, 0, 0.1);
        }

        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #aaa;
            z-index: 10;
        }

        .btn-auth {
            width: 100%;
            padding: 15px;
            background: var(--maroon);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1.1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .btn-auth:hover {
            background: var(--maroon-dark);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(128, 0, 0, 0.3);
        }

        .btn-auth:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
        }

        .auth-footer {
            margin-top: 30px;
            text-align: center;
            font-size: 0.95rem;
            color: #666;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }

        .auth-footer a {
            color: var(--maroon);
            font-weight: 700;
            text-decoration: none;
        }

        .auth-footer a:hover {
            text-decoration: underline;
        }

        .alert {
            padding: 12px 15px;
            border-radius: 12px;
            margin-bottom: 25px;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-error {
            background: #fff5f5;
            color: #e53e3e;
            border: 1px solid #fed7d7;
        }

        .alert-success {
            background: #f0fff4;
            color: #38a169;
            border: 1px solid #c6f6d5;
        }

        .password-strength {
            margin-top: 5px;
            font-size: 0.8rem;
            color: #666;
        }

        .strength-bar {
            height: 4px;
            background: #eee;
            border-radius: 2px;
            margin-top: 5px;
            overflow: hidden;
        }

        .strength-bar-fill {
            height: 100%;
            width: 0%;
            transition: all 0.3s ease;
        }

        .auth-badge {
            display: inline-block;
            padding: 4px 10px;
            background: rgba(128, 0, 0, 0.1);
            color: var(--maroon);
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
    <main>
        <section class="auth-section">
            <div class="auth-container">
                <div class="auth-logo">
                    <a href="home.php" style="text-decoration: none;">
                        <img src="images/logo.png" alt="InCOWgnito Logo">
                        <h1>InCOWgnito</h1>
                    </a>
                </div>

                <div class="auth-card">
                    <div class="auth-header">
                        <span class="auth-badge">
                            <i class="fas fa-shield-alt"></i> Python Auth System
                        </span>
                        <h2 class="auth-title">Create Account</h2>
                        <p class="auth-subtitle">Join our livestock registry system</p>
                    </div>
                    
                    <?php if($error): ?>
                        <div class="alert alert-error">
                            <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="register_python.php" class="auth-form" id="registerForm">
                        <div class="form-group">
                            <label for="full_name">FULL NAME</label>
                            <div class="form-control-wrapper">
                                <i class="fas fa-user"></i>
                                <input type="text" id="full_name" name="full_name" placeholder="Enter your full name" required>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="username">USERNAME</label>
                                <div class="form-control-wrapper">
                                    <i class="fas fa-user-circle"></i>
                                    <input type="text" id="username" name="username" placeholder="Choose username" required>
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="email">EMAIL</label>
                                <div class="form-control-wrapper">
                                    <i class="fas fa-envelope"></i>
                                    <input type="email" id="email" name="email" placeholder="your@email.com" required>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="password">PASSWORD</label>
                            <div class="form-control-wrapper">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="password" name="password" placeholder="Create password (min. 6 characters)" required>
                                <span class="toggle-password" onclick="togglePassword('password')">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                            <div class="strength-bar">
                                <div class="strength-bar-fill" id="strengthBar"></div>
                            </div>
                            <div class="password-strength" id="strengthText"></div>
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm_password">CONFIRM PASSWORD</label>
                            <div class="form-control-wrapper">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password" required>
                                <span class="toggle-password" onclick="togglePassword('confirm_password')">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn-auth" id="registerBtn">
                            CREATE ACCOUNT <i class="fas fa-arrow-right"></i>
                        </button>
                        
                        <div class="auth-footer">
                            Already have an account? <a href="login_python.php">Sign in here</a>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </main>
    
    <script>
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const icon = field.parentElement.querySelector('.toggle-password i');
            
            if(field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // Password strength checker
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const strengthBar = document.getElementById('strengthBar');
            const strengthText = document.getElementById('strengthText');
            
            let strength = 0;
            if(password.length >= 6) strength++;
            if(password.length >= 10) strength++;
            if(/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
            if(/\d/.test(password)) strength++;
            if(/[^a-zA-Z\d]/.test(password)) strength++;
            
            const width = (strength / 5) * 100;
            strengthBar.style.width = width + '%';
            
            if(strength <= 1) {
                strengthBar.style.background = '#e53e3e';
                strengthText.textContent = 'Weak password';
                strengthText.style.color = '#e53e3e';
            } else if(strength <= 3) {
                strengthBar.style.background = '#dd6b20';
                strengthText.textContent = 'Medium password';
                strengthText.style.color = '#dd6b20';
            } else {
                strengthBar.style.background = '#38a169';
                strengthText.textContent = 'Strong password';
                strengthText.style.color = '#38a169';
            }
        });

        document.getElementById('registerForm').addEventListener('submit', function() {
            const btn = document.getElementById('registerBtn');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> CREATING ACCOUNT...';
            btn.disabled = true;
        });
    </script>
</body>
</html>
