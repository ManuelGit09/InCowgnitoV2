<?php
require_once 'vendor/autoload.php';
require_once 'includes/config.php';
session_start();

header('Content-Type: application/json');

if(!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$user_id = $_SESSION['user_id'];
$cow_id = isset($_POST['cow_id']) ? trim($_POST['cow_id']) : '';

if(empty($cow_id)) {
    echo json_encode(['success' => false, 'error' => 'Cow ID is required']);
    exit();
}

// Get cow data
$sql = "SELECT * FROM cow_registrations WHERE cow_id = '$cow_id' AND user_id = '$user_id'";
$result = mysqli_query($conn, $sql);
$cow = mysqli_fetch_assoc($result);

if(!$cow) {
    echo json_encode(['success' => false, 'error' => 'Cow not found']);
    exit();
}

// Parse AI description
$ai_data = json_decode($cow['ai_description'], true);
if (!$ai_data) {
    $ai_data = [
        'breed' => $cow['cow_breed'],
        'gender' => 'N/A',
        'age' => 'N/A',
        'images' => [],
        'analysis_date' => date('Y-m-d H:i:s')
    ];
}

// Parse OCR data from additional_notes
$ocr_data = ['document_type' => 'N/A', 'extracted_text' => ''];
$additional_notes = $cow['additional_notes'];
if (preg_match('/OCR Data: (.*?)(\n|$)/s', $additional_notes, $matches)) {
    $ocr_json = trim($matches[1]);
    $parsed_ocr = json_decode($ocr_json, true);
    if ($parsed_ocr) {
        $ocr_data = $parsed_ocr;
    }
}

// Extract status
$selected_status = 'Pending';
if (preg_match('/Selected Status: (.*?)(\n|$)/', $additional_notes, $matches)) {
    $selected_status = trim($matches[1]);
}

// Create PDF filename
$timestamp = date('Ymd_His');
$cow_display_id = str_replace(['COW-', '-'], ['', '_'], $cow['cow_id']);
$pdf_filename = "cow_profile_{$cow_display_id}_{$timestamp}.pdf";
$pdf_path = __DIR__ . "/uploads/pdfs/" . $pdf_filename;

// Ensure directory exists
if (!file_exists(__DIR__ . '/uploads/pdfs')) {
    mkdir(__DIR__ . '/uploads/pdfs', 0777, true);
}

// Create new PDF document
$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

// Set document information
$pdf->SetCreator('InCOWgnito');
$pdf->SetAuthor($_SESSION['full_name']);
$pdf->SetTitle('Cow Profile - ' . $cow['cow_id']);
$pdf->SetSubject('Cattle Registration Certificate');

// Remove default header/footer
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);

// Add a page
$pdf->AddPage();

// Set font
$pdf->SetFont('helvetica', '', 12);

// ==================== COW PROFILE PDF ====================

// Title
$pdf->SetFont('helvetica', 'B', 24);
$pdf->SetTextColor(128, 0, 0); // Maroon
$pdf->Cell(0, 20, '🐄 COW IDENTIFICATION PROFILE', 0, 1, 'C');
$pdf->SetFont('helvetica', '', 10);
$pdf->SetTextColor(0, 0, 0);
$pdf->Cell(0, 10, 'Generated: ' . date('Y-m-d H:i:s'), 0, 1, 'C');
$pdf->Ln(10);

// Draw line
$pdf->SetDrawColor(128, 0, 0);
$pdf->SetLineWidth(0.5);
$pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
$pdf->Ln(10);

// 1. IDENTIFICATION RESULTS
$pdf->SetFont('helvetica', 'B', 16);
$pdf->SetTextColor(128, 0, 0);
$pdf->Cell(0, 10, '1. IDENTIFICATION RESULTS', 0, 1);
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(5);

// Create table for identification
$html = '<table border="1" cellpadding="5" style="border-color: #800000;">
    <tr>
        <td width="150" style="background-color: #f5f5f5;"><strong>Breed:</strong></td>
        <td>' . htmlspecialchars($ai_data['breed'] ?? $cow['cow_breed']) . '</td>
    </tr>
    <tr>
        <td style="background-color: #f5f5f5;"><strong>Gender:</strong></td>
        <td>' . htmlspecialchars($ai_data['gender'] ?? 'N/A') . '</td>
    </tr>
    <tr>
        <td style="background-color: #f5f5f5;"><strong>Age:</strong></td>
        <td>' . htmlspecialchars($ai_data['age'] ?? 'N/A') . '</td>
    </tr>
    <tr>
        <td style="background-color: #f5f5f5;"><strong>Views Analyzed:</strong></td>
        <td>' . count($ai_data['images'] ?? []) . '</td>
    </tr>
</table>';

$pdf->writeHTML($html, true, false, false, false, '');
$pdf->Ln(10);

// 2. PHYSICAL DESCRIPTIONS
$pdf->SetFont('helvetica', 'B', 16);
$pdf->SetTextColor(128, 0, 0);
$pdf->Cell(0, 10, '2. PHYSICAL DESCRIPTIONS', 0, 1);
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(5);

// Add descriptions from AI data
$descriptions = $ai_data['descriptions'] ?? [];
if (!empty($descriptions)) {
    foreach ($descriptions as $view => $desc) {
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 8, strtoupper($view) . ' VIEW:', 0, 1);
        $pdf->SetFont('helvetica', '', 11);
        
        // Clean up description
        $clean_desc = str_replace($view . ':', '', $desc);
        $clean_desc = str_replace($view . ':\n', '', $clean_desc);
        
        // Split into lines
        $lines = explode("\n", wordwrap($clean_desc, 90));
        foreach ($lines as $line) {
            $pdf->Cell(0, 6, trim($line), 0, 1);
        }
        $pdf->Ln(5);
    }
} else {
    $views = ['front', 'back', 'left', 'right'];
    foreach ($views as $view) {
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 8, strtoupper($view) . ' VIEW:', 0, 1);
        $pdf->SetFont('helvetica', '', 11);
        $pdf->Cell(0, 6, "Physical characteristics documented for $view view.", 0, 1);
        $pdf->Ln(5);
    }
}

// 3. ANALYSIS SUMMARY
$pdf->AddPage();
$pdf->SetFont('helvetica', 'B', 16);
$pdf->SetTextColor(128, 0, 0);
$pdf->Cell(0, 10, '3. ANALYSIS SUMMARY', 0, 1);
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(5);

// Calculate confidence
$confidence = isset($ai_data['confidence']) ? $ai_data['confidence'] * 100 : 79;
$confidence_text = "Overall Confidence: " . number_format($confidence, 1) . "%";
if ($confidence > 70) {
    $confidence_text .= " (High)";
} elseif ($confidence > 40) {
    $confidence_text .= " (Moderate)";
} else {
    $confidence_text .= " (Low)";
}

$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, $confidence_text, 0, 1);
$pdf->Ln(5);

$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, 'Key Identified Features:', 0, 1);
$pdf->SetFont('helvetica', '', 11);
$pdf->Cell(0, 6, '• Physical characteristics documented in descriptions', 0, 1);
$pdf->Ln(10);

// 4. REFERENCE IMAGES
$pdf->SetFont('helvetica', 'B', 16);
$pdf->SetTextColor(128, 0, 0);
$pdf->Cell(0, 10, '4. REFERENCE IMAGES', 0, 1);
$pdf->SetTextColor(0, 0, 0);
$pdf->Ln(5);

// Add images if they exist
$image_count = 0;
if (!empty($ai_data['images'])) {
    foreach ($ai_data['images'] as $view => $img_data) {
        $image_url = is_array($img_data) ? ($img_data['url'] ?? '') : $img_data;
        if (!empty($image_url)) {
            // Convert URL to file path
            $image_path = __DIR__ . '/' . str_replace('uploads/', 'uploads/', $image_url);
            if (file_exists($image_path)) {
                $image_count++;
                
                $pdf->SetFont('helvetica', 'B', 12);
                $pdf->Cell(0, 8, strtoupper($view) . ' VIEW:', 0, 1);
                
                // Get image dimensions
                list($width, $height) = getimagesize($image_path);
                $ratio = $width / $height;
                
                // Set max width
                $max_width = 150;
                $img_width = $max_width;
                $img_height = $max_width / $ratio;
                
                $pdf->Image($image_path, 30, $pdf->GetY(), $img_width, $img_height);
                $pdf->SetY($pdf->GetY() + $img_height + 10);
                $pdf->Ln(5);
            }
        }
    }
}

if ($image_count == 0) {
    $pdf->SetFont('helvetica', '', 11);
    $pdf->Cell(0, 6, 'No reference images available', 0, 1);
}

// Footer
$pdf->Ln(20);
$pdf->SetFont('helvetica', 'I', 9);
$pdf->SetTextColor(128, 128, 128);
$pdf->Cell(0, 6, 'Generated by InCOWgnito Cow Identification System', 0, 1, 'C');

// Save the PDF
$pdf->Output($pdf_path, 'F');

// Update database with PDF filename
$pdf_filename_esc = mysqli_real_escape_string($conn, $pdf_filename);
$update_sql = "UPDATE cow_registrations SET cow_pdf = '$pdf_filename_esc' WHERE id = '{$cow['id']}'";
mysqli_query($conn, $update_sql);

echo json_encode([
    'success' => true,
    'pdf' => $pdf_filename,
    'pdf_url' => 'uploads/pdfs/' . $pdf_filename,
    'message' => 'PDF generated successfully'
]);
?>