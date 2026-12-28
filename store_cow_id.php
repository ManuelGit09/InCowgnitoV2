<?php
session_start();
require_once 'includes/config.php';

if(isset($_POST['cow_id'])) {
    $_SESSION['current_cow_id'] = $_POST['cow_id'];
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false]);
}
?>