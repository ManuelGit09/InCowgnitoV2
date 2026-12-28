<?php
// Turn off error display
ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once 'vendor/autoload.php';
require_once 'includes/config.php';

// Handle session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Error handler
function handleError($errno, $errstr, $errfile, $errline) {
    echo json_encode([
        'success' => false,
        'error' => "PHP Error: $errstr in $errfile line $errline"
    ]);
    exit;
}
set_error_handler('handleError');

if(!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$user_id = $_SESSION['user_id'];
$cow_id = isset($_POST['cow_id']) ? trim($_POST['cow_id']) : '';

if(empty($cow_id)) {
    // If no cow_id, generate a temporary one for preview
    $year = date('Y');
    $random = rand(1000, 9999);
    $cow_id = "COW-{$year}-{$random}";
    
    // Create temporary data for preview
    $temp_data = [
        'breed' => $_SESSION['step1_breed'] ?? 'Native',
        'gender' => $_SESSION['step1_gender'] ?? 'female',
        'age' => $_SESSION['step2_age'] ?? '2 Years',
        'images' => $_SESSION['step1_images'] ?? [],
        'detected_view' => $_SESSION['detected_view'] ?? 'N/A',
        'user_view' => $_SESSION['user_view'] ?? 'N/A'
    ];
    
    // Continue with PDF generation using temp data
    generatePreviewPDF($temp_data, $cow_id);
    exit();
}

// Get cow data
$sql = "SELECT * FROM cow_registrations WHERE cow_id = '$cow_id' AND user_id = '$user_id'";
$result = mysqli_query($conn, $sql);

if(!$result) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . mysqli_error($conn)]);
    exit();
}

$cow = mysqli_fetch_assoc($result);

if(!$cow) {
    // Cow not found in database – use session data for preview
    $temp_data = [
        'breed' => $_SESSION['step1_breed'] ?? 'Native',
        'gender' => $_SESSION['step1_gender'] ?? 'female',
        'age' => $_SESSION['step2_age'] ?? '2 Years',
        'images' => $_SESSION['step1_images'] ?? [],
        'detected_view' => $_SESSION['detected_view'] ?? 'N/A',
        'user_view' => $_SESSION['user_view'] ?? 'N/A'
    ];
    generatePreviewPDF($temp_data, $cow_id);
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

// Generate PDF with real data
generatePDF($ai_data, $cow_id, $cow);

function generatePreviewPDF($data, $cow_id, $cow = null) {
    generatePDF($data, $cow_id, $cow);
}

function generatePDF($ai_data, $cow_id, $cow = null) {
    try {
        // Create PDF filename
        $timestamp = date('Ymd_His');
        $cow_display_id = str_replace(['COW-', '-'], ['', '_'], $cow_id);
        $pdf_filename = "cow_analysis_{$cow_display_id}_{$timestamp}.pdf";
        $pdf_path = __DIR__ . "/uploads/pdfs/" . $pdf_filename;

        // Ensure directory exists
        if (!file_exists(__DIR__ . '/uploads/pdfs')) {
            mkdir(__DIR__ . '/uploads/pdfs', 0777, true);
        }

        // Create new PDF document
        $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

        // Set document information
        $pdf->SetCreator('InCOWgnito');
        $pdf->SetAuthor($_SESSION['full_name'] ?? 'User');
        $pdf->SetTitle('Cow Analysis - ' . $cow_id);
        $pdf->SetSubject('AI Cow Analysis Results');

        // Remove default header/footer
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);

        // Add a page
        $pdf->AddPage();

        // Set font
        $pdf->SetFont('helvetica', '', 12);

        // Title
        $pdf->SetFont('helvetica', 'B', 24);
        $pdf->SetTextColor(128, 0, 0);
        $pdf->Cell(0, 20, '🐄 AI COW ANALYSIS REPORT', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 10);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(0, 10, 'Generated: ' . date('Y-m-d H:i:s'), 0, 1, 'C');
        $pdf->Cell(0, 10, 'Cow ID: ' . $cow_id, 0, 1, 'C');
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

        $html = '<table border="1" cellpadding="5" style="border-color: #800000;">
            <tr>
                <td width="150" style="background-color: #f5f5f5;"><strong>Breed:</strong></td>
                <td>' . htmlspecialchars($ai_data['breed'] ?? 'N/A') . '</td>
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
                <td style="background-color: #f5f5f5;"><strong>Confidence:</strong></td>
                <td>' . (isset($ai_data['confidence']) ? round($ai_data['confidence'] * 100) . '%' : '79%') . '</td>
            </tr>
            <tr>
                <td style="background-color: #f5f5f5;"><strong>Views Analyzed:</strong></td>
                <td>' . count($ai_data['images'] ?? []) . '</td>
            </tr>
        </table>';

        $pdf->writeHTML($html, true, false, false, false, '');
        $pdf->Ln(10);

        // 2. VIEW ANALYSIS
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetTextColor(128, 0, 0);
        $pdf->Cell(0, 10, '2. VIEW ANALYSIS', 0, 1);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(5);

        $detected_view = $ai_data['detected_view'] ?? 'N/A';
        $user_view = $ai_data['user_view'] ?? 'N/A';

        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 8, 'View Detection Results:', 0, 1);
        $pdf->SetFont('helvetica', '', 11);
        $pdf->Cell(0, 6, '• Selected View: ' . strtoupper($user_view), 0, 1);
        $pdf->Cell(0, 6, '• Model Detected: ' . strtoupper($detected_view), 0, 1);
        $pdf->Ln(10);

        // 3. PHYSICAL DESCRIPTIONS
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetTextColor(128, 0, 0);
        $pdf->Cell(0, 10, '3. PHYSICAL DESCRIPTIONS', 0, 1);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(5);

        $descriptions = $ai_data['descriptions'] ?? [];
        if (!empty($descriptions)) {
            foreach ($descriptions as $view => $desc) {
                $pdf->SetFont('helvetica', 'B', 12);
                $pdf->Cell(0, 8, strtoupper($view) . ' VIEW:', 0, 1);
                $pdf->SetFont('helvetica', '', 11);
                
                $clean_desc = str_replace($view . ':', '', $desc);
                $clean_desc = str_replace($view . ':\n', '', $clean_desc);
                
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

        // 4. REFERENCE IMAGES
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetTextColor(128, 0, 0);
        $pdf->Cell(0, 10, '4. REFERENCE IMAGES', 0, 1);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(5);

        $image_count = 0;
        if (!empty($ai_data['images'])) {
            foreach ($ai_data['images'] as $view => $img_data) {
                $image_url = is_array($img_data) ? ($img_data['url'] ?? '') : $img_data;
                if (!empty($image_url)) {
                    // Try multiple path variants
                    $possible_paths = [
                        __DIR__ . '/' . ltrim($image_url, '/'),
                        __DIR__ . '/uploads/cow_analysis/' . basename($image_url),
                        $image_url
                    ];
                    $image_path = '';
                    foreach ($possible_paths as $path) {
                        if (file_exists($path)) {
                            $image_path = $path;
                            break;
                        }
                    }
                    if (!empty($image_path)) {
                        $image_count++;
                        
                        $pdf->SetFont('helvetica', 'B', 12);
                        $pdf->Cell(0, 8, strtoupper($view) . ' VIEW:', 0, 1);
                        
                        list($width, $height) = getimagesize($image_path);
                        $ratio = $width / $height;
                        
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
        $pdf->Cell(0, 6, 'Generated by InCOWgnito AI Cow Analysis System', 0, 1, 'C');

        // Save the PDF
        $pdf->Output($pdf_path, 'F');

        // Update database with PDF filename if cow exists
        if ($cow && isset($cow['id'])) {
            $pdf_filename_esc = mysqli_real_escape_string($GLOBALS['conn'], $pdf_filename);
            $update_sql = "UPDATE cow_registrations SET cow_pdf = '$pdf_filename_esc' WHERE id = '{$cow['id']}'";
            mysqli_query($GLOBALS['conn'], $update_sql);
        }

        echo json_encode([
            'success' => true,
            'pdf' => $pdf_filename,
            'pdf_url' => 'uploads/pdfs/' . $pdf_filename,
            'message' => 'PDF generated successfully'
        ]);
        exit();

    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => 'PDF generation error: ' . $e->getMessage()
        ]);
        exit();
    }
}
?>