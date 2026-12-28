<?php
/** For officials with the website open: cows the server PC finished checking. Asked by js/ready-cows.js. */
ini_set('display_errors', '0');
require_once '../includes/config.php';
require_once '../api/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $me = isset($_SESSION['user_id']) ? one("SELECT * FROM users WHERE id = ? AND status = 'active'", [$_SESSION['user_id']]) : null;
    if (!$me) throw new AppError('Please log in');
    session_write_close();
    echo json_encode(['success' => true] + readyCows($me), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    if (!$e instanceof AppError) error_log('Ready cows: ' . $e->getMessage());
    echo json_encode(['success' => false]);
}
