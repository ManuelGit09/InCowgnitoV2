<?php
/**
 * Logout for Python Authentication System
 */

require_once 'python_auth_bridge.php';

// Initialize Python Auth Bridge
$pythonAuth = new PythonAuthBridge('http://localhost:5000');

// Logout
$pythonAuth->logout();

// Redirect to login
header("Location: login_python.php");
exit();
?>
