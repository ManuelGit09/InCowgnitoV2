<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/config.php';

if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$cow_id = $_GET['cow_id'] ?? '';
$user_id = $_SESSION['user_id'];

// Get main cow record
$cow_sql = "SELECT * FROM cow_registrations WHERE cow_id = '$cow_id' AND user_id = '$user_id'";
$cow_result = mysqli_query($conn, $cow_sql);

if (!$cow_result) {
    die("Query failed: " . mysqli_error($conn));
}

$cow = mysqli_fetch_assoc($cow_result);

if(!$cow) {
    header("Location: dashboard.php?section=my_cows");
    exit();
}

// Parse AI description - FIXED: Properly decode JSON
$ai_data = json_decode($cow['ai_description'], true);
if (!$ai_data) {
    // If it's not JSON, try to parse the old format
    $ai_data = [
        'breed' => $cow['cow_breed'],
        'gender' => 'N/A',
        'age' => 'N/A',
        'images' => []
    ];
}

// Parse additional notes to extract status and OCR data
$additional_notes = $cow['additional_notes'];
$selected_status = 'Auction'; // Default
$ocr_data = ['images' => [], 'extracted_text' => ''];

// Parse the additional notes
if (!empty($additional_notes)) {
    // Extract status
    if (preg_match('/Selected Status: (.*?)(\n|$)/', $additional_notes, $matches)) {
        $selected_status = trim($matches[1]);
    }
    
    // Extract OCR data
    if (preg_match('/OCR Data: (.*?)(\n|$)/s', $additional_notes, $matches)) {
        $ocr_json = trim($matches[1]);
        $parsed_ocr = json_decode($ocr_json, true);
        if ($parsed_ocr) {
            $ocr_data = $parsed_ocr;
        }
    }
}

// Get ownership history with error checking
$history_sql = "SELECT oh.*, u.full_name as user_name 
                FROM ownership_history oh
                JOIN users u ON oh.user_id = u.id
                WHERE oh.cow_registration_id = '{$cow['id']}'
                ORDER BY oh.start_date DESC";
$history_result = mysqli_query($conn, $history_sql);

// Get analysis history with images
$analysis_sql = "SELECT * FROM cow_analysis 
                 WHERE cow_registration_id = '{$cow['id']}'
                 ORDER BY analysis_date DESC";
$analysis_result = mysqli_query($conn, $analysis_sql);

// Get OCR history with images
$ocr_sql = "SELECT * FROM ocr_extractions 
            WHERE cow_registration_id = '{$cow['id']}'
            ORDER BY extraction_date DESC";
$ocr_result = mysqli_query($conn, $ocr_sql);

// Function to fix image URLs
function fixImageUrl($url) {
    if (empty($url)) return '';
    
    // Remove leading slash if present
    $url = ltrim($url, '/');
    
    // If it's already a full URL, return as is
    if (strpos($url, 'http') === 0) {
        return $url;
    }
    
    // Make sure it starts with uploads/
    if (strpos($url, 'uploads/') !== 0) {
        // Extract just the filename if it's a full path
        $filename = basename($url);
        
        // Determine if it's cow_analysis or ocr_extractions
        if (strpos($url, 'cow_analysis') !== false) {
            $url = 'uploads/cow_analysis/' . $filename;
        } elseif (strpos($url, 'ocr_extractions') !== false) {
            $url = 'uploads/ocr_extractions/' . $filename;
        } else {
            // Default to cow_analysis if can't determine
            $url = 'uploads/cow_analysis/' . $filename;
        }
    }
    
    return $url;
}

// Function to show notification (for JavaScript)
function showNotificationJs($message, $type = 'info') {
    // This is just a placeholder - the actual function is in JavaScript
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complete Cow History - <?php echo $cow_id; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }
        body {
            background: #f5f5f5;
            padding: 30px;
        }
        .history-container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        .header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #800000;
        }
        .header h1 {
            color: #800000;
        }
        .cow-id {
            background: #800000;
            color: white;
            padding: 10px 20px;
            border-radius: 50px;
            font-weight: bold;
        }
        .section {
            margin-bottom: 40px;
        }
        .section-title {
            color: #800000;
            font-size: 1.5rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .section-title i {
            background: #800000;
            color: white;
            padding: 10px;
            border-radius: 50%;
            font-size: 1rem;
        }
        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }
        .image-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 15px;
        }
        .image-card {
            border: 2px solid #800000;
            border-radius: 10px;
            overflow: hidden;
            background: #f9f9f9;
        }
        .image-card img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            display: block;
        }
        .image-card .label {
            background: #800000;
            color: white;
            padding: 8px;
            text-align: center;
            font-size: 0.9rem;
            font-weight: bold;
        }
        .image-card .timestamp {
            padding: 5px;
            text-align: center;
            font-size: 0.8rem;
            color: #666;
            background: #f0f0f0;
        }
        .no-images {
            grid-column: 1 / -1;
            text-align: center;
            padding: 40px;
            background: #f9f9f9;
            border-radius: 10px;
            color: #666;
            font-style: italic;
        }
        .history-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        .history-table th {
            background: #800000;
            color: white;
            padding: 10px;
            text-align: left;
        }
        .history-table td {
            padding: 10px;
            border-bottom: 1px solid #e0e0e0;
        }
        .history-table tr:hover {
            background: #fff5f5;
        }
        .badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            display: inline-block;
        }
        .badge.current {
            background: #28a745;
            color: white;
        }
        .badge.past {
            background: #6c757d;
            color: white;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 50px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
        }
        .btn-primary {
            background: #800000;
            color: white;
        }
        .btn-primary:hover {
            background: #600000;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(128,0,0,0.3);
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        .action-bar {
            display: flex;
            gap: 15px;
            margin-top: 30px;
            justify-content: flex-end;
            flex-wrap: wrap;
        }
        .info-box {
            background: #f8f9fa;
            border-left: 4px solid #800000;
            padding: 15px;
            margin: 10px 0;
            border-radius: 0 8px 8px 0;
        }
        .debug-info {
            background: #f0f0f0;
            padding: 10px;
            border-radius: 5px;
            font-family: monospace;
            font-size: 12px;
            margin-top: 10px;
            display: none;
        }
        .placeholder-img {
            background: #f0f0f0;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 200px;
            color: #999;
            font-size: 14px;
        }
        pre {
            white-space: pre-wrap;
            font-family: 'Courier New', monospace;
            background: #f5f5f5;
            padding: 15px;
            border-radius: 5px;
            border: 1px solid #e0e0e0;
            max-height: 300px;
            overflow-y: auto;
            font-size: 13px;
            line-height: 1.5;
        }
        
        /* Notification Container */
        .notification-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
        }
        
        .notification {
            color: white;
            padding: 15px 25px;
            border-radius: 10px;
            margin-bottom: 10px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
            font-weight: 500;
            min-width: 350px;
            max-width: 450px;
            animation: slideInRight 0.3s ease-out;
            display: flex;
            align-items: center;
            gap: 12px;
            backdrop-filter: blur(10px);
            border-left: 4px solid rgba(255,255,255,0.5);
        }
        
        .notification.success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        }
        
        .notification.error {
            background: linear-gradient(135deg, #dc3545 0%, #f56b6b 100%);
        }
        
        .notification.warning {
            background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);
        }
        
        .notification.info {
            background: linear-gradient(135deg, #17a2b8 0%, #6f42c1 100%);
        }
        
        .notification i {
            font-size: 1.5rem;
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        @keyframes slideOutRight {
            from {
                transform: translateX(0);
                opacity: 1;
            }
            to {
                transform: translateX(100%);
                opacity: 0;
            }
        }
    </style>
</head>
<body>
    <div class="history-container">
        <!-- Notification Container -->
        <div id="notification-container" class="notification-container"></div>
        
        <div class="header">
            <h1><i class="fas fa-history"></i> Complete Cow History</h1>
            <div class="cow-id"><?php echo $cow_id; ?></div>
        </div>
        
        <!-- Cow Information Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-cow"></i> Cow Information
            </div>
            <div class="grid-2">
                <div>
                    <p><strong>Breed:</strong> <?php echo htmlspecialchars($ai_data['breed'] ?? $cow['cow_breed']); ?></p>
                    <p><strong>Gender:</strong> <?php echo htmlspecialchars($ai_data['gender'] ?? 'N/A'); ?></p>
                    <p><strong>Age:</strong> <?php echo htmlspecialchars($ai_data['age'] ?? 'N/A'); ?> years</p>
                    <?php if (!empty($cow['weight'])): ?>
                    <p><strong>Weight:</strong> <?php echo htmlspecialchars($cow['weight']); ?> kg</p>
                    <?php endif; ?>
                </div>
                <div>
                    <p><strong>Registration Date:</strong> <?php echo date('F j, Y', strtotime($cow['registered_at'])); ?></p>
                    <p><strong>Current Owner:</strong> <?php echo htmlspecialchars($_SESSION['full_name']); ?></p>
                    <p><strong>Status:</strong> 
                        <span class="badge" style="background:#800000; color:white;"><?php echo htmlspecialchars($selected_status); ?></span>
                    </p>
                    
                    <!-- Record Status -->
                    <p><strong>Record Status:</strong> 
                        <?php 
                        $record_status = $cow['record_status'] ?? 'active';
                        $status_color = '';
                        $status_text = '';
                        
                        if($record_status == 'active') {
                            $status_color = '#28a745';
                            $status_text = 'Active';
                        } elseif($record_status == 'inactive') {
                            $status_color = '#ffc107';
                            $status_text = 'Inactive';
                        } else {
                            $status_color = '#dc3545';
                            $status_text = 'Deleted';
                        }
                        ?>
                        <span class="badge" style="background: <?php echo $status_color; ?>; color: white;">
                            <?php echo $status_text; ?>
                        </span>
                    </p>
                    <?php if(!empty($cow['deleted_at'])): ?>
                    <p><small>Deleted on: <?php echo date('F j, Y', strtotime($cow['deleted_at'])); ?></small></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- OCR Extracted Text Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-file-alt"></i> OCR Extracted Information
            </div>
            <div class="info-box">
                <?php 
                // Try to get extracted text from various sources
                $display_text = 'No OCR data available';
                
                // Check in ocr_data
                if (!empty($ocr_data['extracted_text'])) {
                    $display_text = $ocr_data['extracted_text'];
                } 
                // Check in additional notes for OCR Data with extracted_text
                elseif (preg_match('/OCR Data:.*?"extracted_text":"(.*?)"/s', $additional_notes, $matches)) {
                    $display_text = str_replace('\\n', "\n", stripslashes($matches[1]));
                }
                // Check the cow_registrations extracted_text column
                elseif (!empty($cow['extracted_text'])) {
                    $display_text = $cow['extracted_text'];
                }
                // If we have OCR data but no extracted_text, try to format the OCR data nicely
                elseif (!empty($ocr_data) && is_array($ocr_data) && count($ocr_data) > 0) {
                    $formatted_text = "EXTRACTED DOCUMENT DATA:\n\n";
                    foreach ($ocr_data as $key => $value) {
                        if ($key !== 'images' && !is_array($value) && !empty($value)) {
                            $formatted_text .= strtoupper(str_replace('_', ' ', $key)) . ": " . $value . "\n";
                        }
                    }
                    if ($formatted_text !== "EXTRACTED DOCUMENT DATA:\n\n") {
                        $display_text = $formatted_text;
                    }
                }
                
                echo '<pre>';
                echo htmlspecialchars($display_text);
                echo '</pre>';
                ?>
            </div>
        </div>
        
        <!-- AI Analysis Images Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-robot"></i> AI Analysis Images
            </div>
            <div class="image-gallery">
                <?php 
                $has_ai_images = false;
                
                // First try to get images from the database columns
                $db_images = [
                    'front' => $cow['front_image'],
                    'left' => $cow['left_image'],
                    'right' => $cow['right_image'],
                    'back' => $cow['back_image']
                ];
                
                foreach ($db_images as $view => $image_url) {
                    if (!empty($image_url)) {
                        $has_ai_images = true;
                        $fixed_url = fixImageUrl($image_url);
                        
                        echo '<div class="image-card">';
                        echo '<img src="' . htmlspecialchars($fixed_url) . '" alt="' . $view . ' view" onerror="this.style.display=\'none\'; this.parentElement.innerHTML+=\'<div class=\\\'placeholder-img\\\'>Image not found<br>' . basename($fixed_url) . '</div>\';">';
                        echo '<div class="label">' . ucfirst($view) . ' View</div>';
                        echo '</div>';
                    }
                }
                
                // If no images in database columns, try to get from ai_data
                if (!$has_ai_images && !empty($ai_data['images']) && is_array($ai_data['images'])) {
                    foreach($ai_data['images'] as $view => $img) {
                        $image_url = '';
                        $timestamp = '';
                        
                        if (is_array($img)) {
                            $image_url = $img['url'] ?? '';
                            $timestamp = isset($img['timestamp']) ? date('M d, Y H:i', $img['timestamp']) : '';
                        } else if (is_string($img)) {
                            $image_url = $img;
                        }
                        
                        if (!empty($image_url)) {
                            $has_ai_images = true;
                            $fixed_url = fixImageUrl($image_url);
                            
                            echo '<div class="image-card">';
                            echo '<img src="' . htmlspecialchars($fixed_url) . '" alt="' . htmlspecialchars($view) . ' view" onerror="this.style.display=\'none\'; this.parentElement.innerHTML+=\'<div class=\\\'placeholder-img\\\'>Image not found<br>' . basename($fixed_url) . '</div>\';">';
                            echo '<div class="label">' . htmlspecialchars(ucfirst($view)) . ' View</div>';
                            if (!empty($timestamp)) {
                                echo '<div class="timestamp">' . htmlspecialchars($timestamp) . '</div>';
                            }
                            echo '</div>';
                        }
                    }
                }
                
                // If still no images, try to get from analysis_result
                if (!$has_ai_images && $analysis_result && mysqli_num_rows($analysis_result) > 0) {
                    while($analysis = mysqli_fetch_assoc($analysis_result)) {
                        $analysis_images = json_decode($analysis['images'], true);
                        if (!empty($analysis_images) && is_array($analysis_images)) {
                            foreach($analysis_images as $view => $img) {
                                $image_url = is_array($img) ? ($img['url'] ?? '') : $img;
                                if (!empty($image_url)) {
                                    $has_ai_images = true;
                                    $fixed_url = fixImageUrl($image_url);
                                    
                                    echo '<div class="image-card">';
                                    echo '<img src="' . htmlspecialchars($fixed_url) . '" alt="Analysis image" onerror="this.style.display=\'none\'; this.parentElement.innerHTML+=\'<div class=\\\'placeholder-img\\\'>Image not found<br>' . basename($fixed_url) . '</div>\';">';
                                    echo '<div class="label">AI Analysis - ' . date('M d, Y', strtotime($analysis['analysis_date'])) . '</div>';
                                    echo '</div>';
                                }
                            }
                        }
                    }
                    mysqli_data_seek($analysis_result, 0);
                }
                
                if (!$has_ai_images) {
                    echo '<div class="no-images">';
                    echo '<i class="fas fa-image" style="font-size: 48px; color: #ccc; margin-bottom: 10px;"></i>';
                    echo '<p>No AI analysis images available</p>';
                    echo '</div>';
                }
                ?>
            </div>
        </div>
        
        <!-- OCR Extraction Images Section -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-file-image"></i> OCR Document Images
            </div>
            <div class="image-gallery">
                <?php 
                $has_ocr_images = false;
                
                // First try database column
                if (!empty($cow['document_image'])) {
                    $has_ocr_images = true;
                    $fixed_url = fixImageUrl($cow['document_image']);
                    
                    echo '<div class="image-card">';
                    echo '<img src="' . htmlspecialchars($fixed_url) . '" alt="OCR Document" onerror="this.style.display=\'none\'; this.parentElement.innerHTML+=\'<div class=\\\'placeholder-img\\\'>Image not found<br>' . basename($fixed_url) . '</div>\';">';
                    echo '<div class="label">Document Image</div>';
                    echo '</div>';
                }
                
                // Try to get images from ocr_data
                if (!$has_ocr_images && !empty($ocr_data['images']) && is_array($ocr_data['images'])) {
                    foreach($ocr_data['images'] as $img) {
                        $image_url = '';
                        $doc_type = '';
                        $timestamp = '';
                        
                        if (is_array($img)) {
                            $image_url = $img['url'] ?? '';
                            $doc_type = $img['doc_type'] ?? '';
                            $timestamp = isset($img['timestamp']) ? date('M d, Y H:i', $img['timestamp']) : '';
                        }
                        
                        if (!empty($image_url)) {
                            $has_ocr_images = true;
                            $fixed_url = fixImageUrl($image_url);
                            
                            echo '<div class="image-card">';
                            echo '<img src="' . htmlspecialchars($fixed_url) . '" alt="OCR Document" onerror="this.style.display=\'none\'; this.parentElement.innerHTML+=\'<div class=\\\'placeholder-img\\\'>Image not found<br>' . basename($fixed_url) . '</div>\';">';
                            echo '<div class="label">' . ($doc_type == 'A' ? 'Ownership Document' : 'Transfer Document') . '</div>';
                            if (!empty($timestamp)) {
                                echo '<div class="timestamp">' . htmlspecialchars($timestamp) . '</div>';
                            }
                            echo '</div>';
                        }
                    }
                }
                
                // If no images in ocr_data, try to get from ocr_result
                if (!$has_ocr_images && $ocr_result && mysqli_num_rows($ocr_result) > 0) {
                    while($ocr = mysqli_fetch_assoc($ocr_result)) {
                        $ocr_images = json_decode($ocr['images'], true);
                        if (!empty($ocr_images) && is_array($ocr_images)) {
                            foreach($ocr_images as $img) {
                                $image_url = is_array($img) ? ($img['url'] ?? '') : $img;
                                if (!empty($image_url)) {
                                    $has_ocr_images = true;
                                    $fixed_url = fixImageUrl($image_url);
                                    
                                    echo '<div class="image-card">';
                                    echo '<img src="' . htmlspecialchars($fixed_url) . '" alt="OCR Document" onerror="this.style.display=\'none\'; this.parentElement.innerHTML+=\'<div class=\\\'placeholder-img\\\'>Image not found<br>' . basename($fixed_url) . '</div>\';">';
                                    echo '<div class="label">OCR - ' . date('M d, Y', strtotime($ocr['extraction_date'])) . '</div>';
                                    echo '</div>';
                                }
                            }
                        }
                    }
                    mysqli_data_seek($ocr_result, 0);
                }
                
                if (!$has_ocr_images) {
                    echo '<div class="no-images">';
                    echo '<i class="fas fa-file-image" style="font-size: 48px; color: #ccc; margin-bottom: 10px;"></i>';
                    echo '<p>No OCR document images available</p>';
                    echo '</div>';
                }
                ?>
            </div>
        </div>
        
        <!-- Debug Section (Hidden by default) -->
        <div class="debug-info" id="debugInfo">
            <h4>Debug Information:</h4>
            <p><strong>AI Data:</strong> <?php echo htmlspecialchars(print_r($ai_data, true)); ?></p>
            <p><strong>OCR Data:</strong> <?php echo htmlspecialchars(print_r($ocr_data, true)); ?></p>
            <p><strong>Record Status:</strong> <?php echo $cow['record_status'] ?? 'not set'; ?></p>
            <p><strong>Database Images:</strong> 
                Front: <?php echo $cow['front_image'] ? '✅' : '❌'; ?>,
                Left: <?php echo $cow['left_image'] ? '✅' : '❌'; ?>,
                Right: <?php echo $cow['right_image'] ? '✅' : '❌'; ?>,
                Back: <?php echo $cow['back_image'] ? '✅' : '❌'; ?>,
                Document: <?php echo $cow['document_image'] ? '✅' : '❌'; ?>
            </p>
            <p><strong>PDF Files (disabled):</strong> PDF generation removed.</p>
        </div>
        
        <!-- Ownership History Section - FIXED WITH ERROR CHECKING -->
        <div class="section">
            <div class="section-title">
                <i class="fas fa-exchange-alt"></i> Ownership History
            </div>
            <?php 
            // Check if query was successful and has rows
            if ($history_result && mysqli_num_rows($history_result) > 0): 
            ?>
            <table class="history-table">
                <thead>
                    <tr>
                        <th>Owner Name</th>
                        <th>Transfer Type</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($history = mysqli_fetch_assoc($history_result)): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($history['owner_name'] ?? $history['user_name']); ?></td>
                        <td><?php echo ucwords(str_replace('_', ' ', $history['transfer_type'])); ?></td>
                        <td><?php echo date('M d, Y', strtotime($history['start_date'])); ?></td>
                        <td><?php echo $history['end_date'] ? date('M d, Y', strtotime($history['end_date'])) : 'Present'; ?></td>
                        <td>
                            <?php if($history['is_current']): ?>
                            <span class="badge current">Current Owner</span>
                            <?php else: ?>
                            <span class="badge past">Previous Owner</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            <?php 
            elseif ($history_result === false): 
                // Query failed
                echo "<p style='color: orange;'>Error loading ownership history: " . mysqli_error($conn) . "</p>";
            else: 
                // Query succeeded but no rows
                echo "<p>No ownership history available</p>";
            endif; 
            ?>
        </div>
        
        <!-- Action Buttons -->
        <div class="action-bar">
            <button class="btn btn-secondary" onclick="toggleDebug()">
                <i class="fas fa-bug"></i> Toggle Debug
            </button>
            <button class="btn btn-secondary" onclick="window.location.href='dashboard.php?section=my_cows'">
                <i class="fas fa-arrow-left"></i> Back to My Cows
            </button>
            <button class="btn btn-primary" onclick="window.print()">
                <i class="fas fa-print"></i> Print Complete History
            </button>
        </div>
    </div>
    
    <script>
    // Notification function
    function showNotification(message, type = 'info') {
        const container = document.getElementById('notification-container');
        if (!container) return;
        
        const notification = document.createElement('div');
        notification.className = `notification ${type}`;
        
        // Add icon based on type
        let icon = '';
        if (type === 'success') icon = '<i class="fas fa-check-circle"></i> ';
        else if (type === 'error') icon = '<i class="fas fa-exclamation-circle"></i> ';
        else if (type === 'warning') icon = '<i class="fas fa-exclamation-triangle"></i> ';
        else icon = '<i class="fas fa-info-circle"></i> ';
        
        notification.innerHTML = icon + message;
        
        container.appendChild(notification);
        
        // Auto remove after 3 seconds
        setTimeout(() => {
            notification.style.animation = 'slideOutRight 0.3s ease-out';
            setTimeout(() => {
                if (notification.parentNode) {
                    notification.parentNode.removeChild(notification);
                }
            }, 300);
        }, 3000);
    }
    
    function toggleDebug() {
        const debugInfo = document.getElementById('debugInfo');
        if (debugInfo.style.display === 'none' || debugInfo.style.display === '') {
            debugInfo.style.display = 'block';
        } else {
            debugInfo.style.display = 'none';
        }
    }
    
    // Check image loading and log URLs
    document.querySelectorAll('img').forEach(img => {
        img.onerror = function() {
            console.log('Failed to load image:', this.src);
        };
    });
    </script>
</body>
</html>