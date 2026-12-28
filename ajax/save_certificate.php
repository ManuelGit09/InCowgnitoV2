<?php
/** Keeps the certificate photo of the registration being made, so a Market Official can check it. */
ini_set('display_errors', '0');
require_once '../includes/config.php';
require_once '../api/lib.php';
header('Content-Type: application/json');
if (!isset($_SESSION['user_id'])) exit(json_encode(['success' => false, 'error' => 'Not logged in']));
try {
    $_SESSION['document_image'] = savePhoto(is_string($_POST['image'] ?? null) ? $_POST['image'] : '', 'documents');
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e instanceof AppError ? $e->getMessage() : 'The certificate photo was not saved']);
}
