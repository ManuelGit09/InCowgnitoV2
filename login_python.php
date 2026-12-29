<?php
require_once 'python_auth_bridge.php';

// Initialize Python Auth Bridge
$pythonAuth = new PythonAuthBridge('http://localhost:5000'); // Change to your API URL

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
    
    // Try Python authentication first
    $result = $pythonAuth->login($username, $password);
    
    if($result['success']) {
        // Successfully logged in via Python auth
        header("Location: dashboard.php");
        exit();
    } else {
        $error = $result['message'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/icon.php'; ?>
    <title>Login - InCOWgnito</title>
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
            max-width: 450px;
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
            transform: translateY(0);
            transition: all 0.3s ease;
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

        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 0.85rem;
            font-weight: 700;
            color: #444;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: color 0.3s;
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

        .auth-form input:focus + i {
            color: var(--maroon);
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
                        <h2 class="auth-title">Welcome Back</h2>
                        <p class="auth-subtitle">Login to your livestock registry account</p>
                    </div>
                    
                    <?php if($error): ?>
                        <div class="alert alert-error">
                            <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if($success): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="login_python.php" class="auth-form" id="loginForm">
                        <div class="form-group">
                            <label for="username">USERNAME</label>
                            <div class="form-control-wrapper">
                                <i class="fas fa-user"></i>
                                <input type="text" id="username" name="username" placeholder="Enter your username" required>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="password">PASSWORD</label>
                            <div class="form-control-wrapper">
                                <i class="fas fa-lock"></i>
                                <input type="password" id="password" name="password" placeholder="Enter your password" required>
                                <span class="toggle-password" onclick="togglePassword()">
                                    <i class="fas fa-eye"></i>
                                </span>
                            </div>
                        </div>
                        
                        <div style="text-align: right; margin-bottom: 20px;">
                            <a href="#" style="color: #666; font-size: 0.85rem; text-decoration: none;">Forgot password?</a>
                        </div>
                        
                        <button type="submit" class="btn-auth" id="loginBtn">
                            SIGN IN <i class="fas fa-arrow-right"></i>
                        </button>
                        
                        <div class="auth-footer">
                            Don't have an account? <a href="register_python.php">Create one now</a>
                        </div>
                    </form>
                </div>
                
                <div style="text-align: center; margin-top: 20px; color: rgba(255,255,255,0.7); font-size: 0.85rem;">
                    <i class="fas fa-info-circle"></i> Using unified Python authentication system
                </div>
            </div>
        </section>
    </main>
    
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

        document.getElementById('loginForm').addEventListener('submit', function() {
            const btn = document.getElementById('loginBtn');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> SIGNING IN...';
            btn.disabled = true;
        });
    </script>
</body>
</html>
