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

// Define variables for temporary ID generation
$year = date('Y');
$random = rand(1000, 9999);

if(empty($cow_id)) {
    $cow_id = "COW-{$year}-{$random}";
}

// Try to get cow data if it exists
$cow = null;
if (!empty($cow_id) && $cow_id != "COW-{$year}-{$random}") {
    $sql = "SELECT * FROM cow_registrations WHERE cow_id = '$cow_id' AND user_id = '$user_id'";
    $result = mysqli_query($conn, $sql);
    if ($result) {
        $cow = mysqli_fetch_assoc($result);
    }
}

// Get OCR data from session or database
$ocr_data = [];

if ($cow) {
    // Parse OCR data from additional_notes
    $additional_notes = $cow['additional_notes'];
    if (preg_match('/OCR Data: (.*?)(\n|$)/s', $additional_notes, $matches)) {
        $ocr_json = trim($matches[1]);
        $parsed_ocr = json_decode($ocr_json, true);
        if ($parsed_ocr) {
            $ocr_data = $parsed_ocr;
        }
    }
} else {
    // Use session data for preview – try to get from a saved session variable
    $ocr_data = $_SESSION['ocr_data'] ?? [
        'top_right_btg_number' => $_SESSION['btg_number'] ?? '0246806',
        'transaction_date' => $_SESSION['transaction_date'] ?? date('m-d-Y'),
        'owner_name' => $_SESSION['step2_owner'] ?? $_SESSION['full_name'] ?? 'Owner Name',
        'owner_address' => $_SESSION['owner_address'] ?? 'Address',
        'animal_type' => $_SESSION['step1_breed'] ?? 'Cow',
        'animal_sex' => $_SESSION['step1_gender'] ?? 'Male',
        'animal_age' => $_SESSION['step2_age'] ?? '2 years',
        'municipality_brand' => 'N/A',
        'owner_brand' => 'N/A'
    ];
}

// Create PDF
try {
    $timestamp = date('Ymd_His');
    $cow_display_id = str_replace(['COW-', '-'], ['', '_'], $cow_id);
    $pdf_filename = "document_{$cow_display_id}_{$timestamp}.pdf";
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
    $pdf->SetTitle('Document - ' . $cow_id);
    $pdf->SetSubject('OCR Extracted Document');

    // Remove default header/footer
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);

    // Add a page
    $pdf->AddPage();

    // Set font
    $pdf->SetFont('helvetica', '', 10);

    // Header
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(128, 0, 0);
    $pdf->Cell(0, 6, 'Accountable Form No. 52', 0, 1);
    $pdf->Cell(0, 6, 'Revised January 1992', 0, 1);
    $pdf->SetTextColor(0, 0, 0);

    // Top right BTG number
    $btg_number = $ocr_data['top_right_btg_number'] ?? '__________';
    $pdf->SetXY(170, 15);
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 6, 'No. ' . $btg_number, 0, 1);

    // Title
    $pdf->Ln(10);
    $pdf->SetFont('helvetica', 'B', 20);
    $pdf->SetTextColor(128, 0, 0);
    $pdf->Cell(0, 15, 'REPUBLIC OF THE PHILIPPINES', 0, 1, 'C');
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 10, 'PROVINCE OF BATANGAS', 0, 1, 'C');
    $pdf->Cell(0, 10, 'MUNICIPALITY OF PADRE GARCIA', 0, 1, 'C');
    $pdf->Ln(10);

    // Certificate title
    $doc_type = isset($ocr_data['document_type']) ? $ocr_data['document_type'] : 'Ownership Certificate';
    if ($doc_type == 'A' || strpos($doc_type, 'Ownership') !== false) {
        $pdf->SetFont('helvetica', 'B', 18);
        $pdf->Cell(0, 12, 'KATIBAYAN NG PAGMAMAY-ARI', 0, 1, 'C');
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'NG MALALAKING BAKA', 0, 1, 'C');
        $pdf->SetFont('helvetica', 'I', 11);
        $pdf->Cell(0, 8, '(Certificate of Ownership of Large Cattle)', 0, 1, 'C');
    } else {
        $pdf->SetFont('helvetica', 'B', 18);
        $pdf->Cell(0, 12, 'KATIBAYAN NG PAGLILIPAT', 0, 1, 'C');
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'NG PAGMAMAY-ARI', 0, 1, 'C');
        $pdf->Cell(0, 10, 'NG MALALAKING BAKA', 0, 1, 'C');
        $pdf->SetFont('helvetica', 'I', 11);
        $pdf->Cell(0, 8, '(Certificate of Transfer of Ownership of Large Cattle)', 0, 1, 'C');
    }

    $pdf->Ln(15);

    // Draw line
    $pdf->SetDrawColor(128, 0, 0);
    $pdf->SetLineWidth(0.5);
    $pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
    $pdf->Ln(10);

    // Build HTML for document data
    $html = '<table border="0" cellpadding="5" cellspacing="0">';

    if ($doc_type == 'A' || strpos($doc_type, 'Ownership') !== false) {
        // Ownership Certificate fields
        $html .= '<tr><td colspan="2"><strong>I. MGA DETALYE NG SERTIPIKADO (Certificate Details)</strong></td></tr>';
        $html .= '<tr><td width="150">Petsa (Date):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['transaction_date'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td colspan="2"><br></td></tr>';
        
        $html .= '<tr><td colspan="2"><strong>II. MGA IMPORMASYON NG MAY-ARI (Owner Information)</strong></td></tr>';
        $html .= '<tr><td>Pangalan (Name):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['owner_name'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Tirahan (Address):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['owner_address'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td colspan="2"><br></td></tr>';
        
        $html .= '<tr><td colspan="2"><strong>III. MGA DETALYE NG HAYOP (Cattle Details)</strong></td></tr>';
        $html .= '<tr><td>Uri ng Hayop (Type of Cattle):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['animal_type'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Kasarian (Sex):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['animal_sex'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Gulang (Age):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['animal_age'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Palatandaan ng Bayan (Municipality Brand):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['municipality_brand'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Palatandaan ng May-ari (Owner Brand):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['owner_brand'] ?? '_________________') . '</td></tr>';
    } else {
        // Transfer Certificate fields
        $html .= '<tr><td colspan="2"><strong>I. MGA IMPORMASYON NG MGA PARTIDO (Parties Information)</strong></td></tr>';
        $html .= '<tr><td>Petsa (Date):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['transfer_date'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Nagbibili (Seller):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['seller_name'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Tirahan ng Nagbibili:</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['seller_address'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Bumibili (Buyer):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['buyer_name'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Tirahan ng Bumibili:</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['buyer_address'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Halaga (Price):</td><td style="border-bottom: 1px solid #800000;">₱' . htmlspecialchars($ocr_data['purchase_price'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td colspan="2"><br></td></tr>';
        
        $html .= '<tr><td colspan="2"><strong>II. MGA KATANGIAN NG HAYOP (Cattle Characteristics)</strong></td></tr>';
        $html .= '<tr><td>Kasarian (Sex):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['animal_sex'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Edad (Age):</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['animal_age'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td colspan="2"><br></td></tr>';
        
        $html .= '<tr><td colspan="2"><strong>III. MGA DETALYE NG DOKUMENTO (Document Details)</strong></td></tr>';
        $html .= '<tr><td>Orihinal na Katibayan Blg.:</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['original_certificate_no'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Lugar ng Pagkakaloob:</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['place_of_issuance'] ?? '_________________') . '</td></tr>';
        $html .= '<tr><td>Petsa ng Pagkakaloob:</td><td style="border-bottom: 1px solid #800000;">' . htmlspecialchars($ocr_data['original_certificate_date'] ?? '_________________') . '</td></tr>';
    }

    $html .= '</table>';

    $pdf->writeHTML($html, true, false, false, false, '');

    // Notice text
    $pdf->Ln(20);
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetTextColor(128, 0, 0);
    $pdf->Cell(0, 8, 'IV. MGA PABATID (NOTICES)', 0, 1);
    $pdf->SetTextColor(0, 0, 0);
    $pdf->SetFont('helvetica', '', 9);
    $pdf->MultiCell(0, 5, 'Ang katibayang ito ay inilalathala sa ilalim ng pagtatadhana ng Seksiyon 517 ng Alituntuning Pampangasiwaan. Ang halaga ng paglalathala at ng lahat ng paglilingkod ng mga pinuno at kawani ng bayan na may kaugnayan dito ay limang piso (₱5.00) at hindi hihigit dito. (Seksyon 519, Alituntuning Pampangasiwaan)', 0, 'L');

    // Footer
    $pdf->Ln(20);
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(128, 128, 128);
    $pdf->Cell(0, 4, '• Official Document • Municipality of Padre Garcia, Batangas •', 0, 1, 'C');
    $pdf->Cell(0, 4, 'Digitized: ' . date('Y-m-d H:i:s'), 0, 1, 'R');

    // Save the PDF
    $pdf->Output($pdf_path, 'F');

    // Update database with PDF filename if cow exists
    if ($cow && isset($cow['id'])) {
        $pdf_filename_esc = mysqli_real_escape_string($conn, $pdf_filename);
        $update_sql = "UPDATE cow_registrations SET document_pdf = '$pdf_filename_esc' WHERE id = '{$cow['id']}'";
        mysqli_query($conn, $update_sql);
    }

    echo json_encode([
        'success' => true,
        'pdf' => $pdf_filename,
        'pdf_url' => 'uploads/pdfs/' . $pdf_filename,
        'message' => 'Document PDF generated successfully'
    ]);
    exit();

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'PDF generation error: ' . $e->getMessage()
    ]);
    exit();
}
?>