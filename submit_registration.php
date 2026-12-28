<?php
require_once 'includes/config.php';

// Check if user is logged in
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $user_id = $_SESSION['user_id'];
    
    // Sanitize inputs
    $breed = mysqli_real_escape_string($conn, $_POST['breed']);
    $gender = mysqli_real_escape_string($conn, $_POST['gender']);
    $cow_id = mysqli_real_escape_string($conn, $_POST['cow_id']);
    $registration_number = mysqli_real_escape_string($conn, $_POST['registration_number']);
    $birth_date = mysqli_real_escape_string($conn, $_POST['birth_date']);
    $weight = mysqli_real_escape_string($conn, $_POST['weight']);
    $height = mysqli_real_escape_string($conn, $_POST['height']);
    $color_marking = mysqli_real_escape_string($conn, $_POST['color_marking']);
    $health_status = mysqli_real_escape_string($conn, $_POST['health_status']);
    $ownership_details = mysqli_real_escape_string($conn, $_POST['ownership_details']);
    
    // JSON data from AI/OCR
    $ai_results = mysqli_real_escape_string($conn, $_POST['ai_results']);
    $ocr_results = mysqli_real_escape_string($conn, $_POST['ocr_results']);

    // Insert into database
    $sql = "INSERT INTO cow_registrations (
                user_id, breed, gender, cow_id, registration_number, 
                birth_date, weight, height, color_marking, 
                health_status, ownership_details, ai_results, ocr_results,
                created_at
            ) VALUES (
                '$user_id', '$breed', '$gender', '$cow_id', '$registration_number', 
                '$birth_date', '$weight', '$height', '$color_marking', 
                '$health_status', '$ownership_details', '$ai_results', '$ocr_results',
                NOW()
            )";

    if(mysqli_query($conn, $sql)) {
        $_SESSION['success'] = "Cow registration submitted successfully!";
        header("Location: dashboard.php?section=my_cows");
    } else {
        $_SESSION['error'] = "Failed to submit registration: " . mysqli_error($conn);
        header("Location: dashboard.php?section=registry&step=details");
    }
    exit();
} else {
    header("Location: dashboard.php");
    exit();
}
?>
