<?php
/** Runs the AI on one photo, or reads the certificate. Only for a Market Official at the server PC. */
ini_set('display_errors', '0');
set_time_limit(240);
require_once '../includes/config.php';
require_once '../includes/roles.php';
header('Content-Type: application/json');
$in = fn (string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
try {
    $me = isset($_SESSION['user_id']) ? one('SELECT * FROM users WHERE id = ?', [$_SESSION['user_id']]) : null;
    if (!$me) throw new AppError('Please log in');
    if (!hash_equals($_SESSION['form_key'] ?? random_bytes(8), $in('form_key'))) throw new AppError('This page was open too long. Please reload it.');
    session_write_close(); // the AI is slow; other pages of this person must not wait for it
    serverCheck($me, $in('id'), $in('part'), $in('again') === '1');
    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    if (!$e instanceof AppError) error_log('Server check: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e instanceof AppError ? $e->getMessage() : 'The check stopped. Please try again.']);
}
