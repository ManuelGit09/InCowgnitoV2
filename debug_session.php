<?php
session_start();
require_once 'includes/config.php';

echo "<h1>🔍 Session Debug Tool</h1>";

echo "<h2>Session Information</h2>";
echo "<pre>";
echo "Session ID: " . session_id() . "\n";
echo "Session Name: " . session_name() . "\n";
echo "Session Status: " . session_status() . "\n";
echo "User ID: " . ($_SESSION['user_id'] ?? 'Not set') . "\n";
echo "</pre>";

echo "<h2>Step 1 Images</h2>";
if (isset($_SESSION['step1_images']) && !empty($_SESSION['step1_images'])) {
    echo "<pre>";
    print_r($_SESSION['step1_images']);
    echo "</pre>";
    
    echo "<h3>Image Previews:</h3>";
    foreach ($_SESSION['step1_images'] as $view => $img) {
        $url = $img['url'] ?? '';
        echo "<div style='margin-bottom: 20px;'>";
        echo "<strong>" . ucfirst($view) . " View</strong><br>";
        echo "<img src='$url' style='max-width: 300px; border: 2px solid #800000;' onerror='this.style.display=\"none\"; this.nextElementSibling.style.display=\"block\";'>";
        echo "<div style='color: red; display: none;'>❌ Image not found at: $url</div>";
        echo "<div>URL: $url</div>";
        echo "</div>";
    }
} else {
    echo "<p style='color: red;'>❌ No step1_images found in session!</p>";
}

echo "<h2>Step 2 Images</h2>";
if (isset($_SESSION['step2_images']) && !empty($_SESSION['step2_images'])) {
    echo "<pre>";
    print_r($_SESSION['step2_images']);
    echo "</pre>";
} else {
    echo "<p style='color: red;'>❌ No step2_images found in session!</p>";
}

echo "<h2>Extracted Text</h2>";
if (isset($_SESSION['extracted_text']) && !empty($_SESSION['extracted_text'])) {
    echo "<pre style='background: #f0f0f0; padding: 10px;'>";
    echo htmlspecialchars($_SESSION['extracted_text']);
    echo "</pre>";
} else {
    echo "<p style='color: red;'>❌ No extracted_text found in session!</p>";
}

echo "<h2>Actions</h2>";
echo "<button onclick='window.location.href=\"test_upload.php\"'>Go to Test Upload</button> ";
echo "<button onclick='window.location.href=\"dashboard.php?section=registry&step=1\"'>Go to Step 1</button> ";
echo "<button onclick='window.location.href=\"dashboard.php?section=registry&step=2\"'>Go to Step 2</button> ";
echo "<button onclick='window.location.href=\"dashboard.php?section=registry&step=3\"'>Go to Step 3</button> ";
?>