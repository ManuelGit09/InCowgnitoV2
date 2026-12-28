<?php
// Turn on error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 0); // Set to 0 to prevent HTML errors from breaking JSON

session_start();
require_once 'includes/config.php';

// Set JSON header
header('Content-Type: application/json');

try {
    // Initialize response
    $response = [
        'success' => true,
        'session_id' => session_id(),
        'user_id' => $_SESSION['user_id'] ?? null,
        'step1_images' => $_SESSION['step1_images'] ?? [],
        'step2_images' => $_SESSION['step2_images'] ?? [],
        'extracted_text' => $_SESSION['extracted_text'] ?? null,
        'step1_count' => 0,
        'step2_count' => 0
    ];

    // Count step1 images
    if (isset($_SESSION['step1_images']) && is_array($_SESSION['step1_images'])) {
        $response['step1_count'] = count($_SESSION['step1_images']);
    }

    // Count step2 images
    if (isset($_SESSION['step2_images']) && is_array($_SESSION['step2_images'])) {
        $response['step2_count'] = count($_SESSION['step2_images']);
    }

    // Also check for individual image session variables (for backward compatibility)
    $image_vars = ['cow_images', 'step1_image', 'front_image', 'back_image', 'left_image', 'right_image'];
    foreach ($image_vars as $var) {
        if (isset($_SESSION[$var]) && !empty($_SESSION[$var])) {
            $response['step1_count']++;
        }
    }

    // Check if step1 is marked complete
    if (isset($_SESSION['step1_complete']) && $_SESSION['step1_complete'] === true) {
        // Ensure at least 1 if no images found
        if ($response['step1_count'] === 0) {
            $response['step1_count'] = 1;
        }
    }

    // Check if step2 is marked complete
    if (isset($_SESSION['step2_complete']) && $_SESSION['step2_complete'] === true) {
        if ($response['step2_count'] === 0) {
            $response['step2_count'] = 1;
        }
    }

    // Add step completion status
    $response['step1_complete'] = $_SESSION['step1_complete'] ?? false;
    $response['step2_complete'] = $_SESSION['step2_complete'] ?? false;
    $response['step1_breed'] = $_SESSION['step1_breed'] ?? null;
    $response['step1_gender'] = $_SESSION['step1_gender'] ?? null;

    echo json_encode($response, JSON_PRETTY_PRINT);

} catch (Exception $e) {
    // Return error as JSON
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'step1_count' => 0,
        'step2_count' => 0
    ]);
}
?>