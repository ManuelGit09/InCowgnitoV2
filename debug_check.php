<?php
session_start();
require_once 'includes/config.php';

echo "<h1>Debug Information</h1>";

// Check session
echo "<h2>Session Data</h2>";
echo "<pre>";
echo "Session ID: " . session_id() . "\n";
echo "User ID: " . ($_SESSION['user_id'] ?? 'Not set') . "\n";
echo "Step 1 Complete: " . ($_SESSION['step1_complete'] ? 'Yes' : 'No') . "\n";
echo "Step 2 Complete: " . ($_SESSION['step2_complete'] ? 'Yes' : 'No') . "\n";
echo "\n--- Step 1 Data ---\n";
echo "Breed: " . ($_SESSION['step1_breed'] ?? 'Not set') . "\n";
echo "Gender: " . ($_SESSION['step1_gender'] ?? 'Not set') . "\n";
echo "Confidence: " . ($_SESSION['step1_confidence'] ?? 'Not set') . "\n";
echo "\n--- Step 1 Images ---\n";
print_r($_SESSION['step1_images'] ?? []);
echo "\n--- Step 2 Data ---\n";
echo "Owner: " . ($_SESSION['step2_owner'] ?? 'Not set') . "\n";
echo "Doc Type: " . ($_SESSION['step2_doc_type'] ?? 'Not set') . "\n";
echo "Age: " . ($_SESSION['step2_age'] ?? 'Not set') . "\n";
echo "\n--- Step 2 Images ---\n";
print_r($_SESSION['step2_images'] ?? []);
echo "</pre>";

// Check the latest cow registration
echo "<h2>Latest Cow Registration</h2>";
$user_id = $_SESSION['user_id'] ?? 0;
$sql = "SELECT * FROM cow_registrations WHERE user_id = '$user_id' ORDER BY id DESC LIMIT 1";
$result = mysqli_query($conn, $sql);
if ($row = mysqli_fetch_assoc($result)) {
    echo "<pre>";
    echo "Cow ID: " . $row['cow_id'] . "\n";
    echo "Breed: " . $row['cow_breed'] . "\n";
    echo "AI Description: " . $row['ai_description'] . "\n";
    echo "Additional Notes: " . $row['additional_notes'] . "\n";
    echo "</pre>";
    
    // Parse and display AI description
    echo "<h3>Parsed AI Description:</h3>";
    $ai_data = json_decode($row['ai_description'], true);
    echo "<pre>";
    print_r($ai_data);
    echo "</pre>";
} else {
    echo "No registrations found";
}

// Check if images exist in uploads folder
echo "<h2>Check Uploaded Images</h2>";
$upload_dirs = [
    'uploads/cow_analysis/',
    'uploads/ocr_extractions/'
];

foreach ($upload_dirs as $dir) {
    echo "<h3>$dir</h3>";
    if (file_exists($dir)) {
        $files = scandir($dir);
        $files = array_diff($files, ['.', '..']);
        if (count($files) > 0) {
            echo "Files found: " . count($files) . "<br>";
            foreach ($files as $file) {
                echo "- <a href='$dir$file' target='_blank'>$file</a><br>";
            }
        } else {
            echo "No files in directory<br>";
        }
    } else {
        echo "Directory does not exist<br>";
    }
}
?>