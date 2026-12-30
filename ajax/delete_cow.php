<?php
/** My Cows on the website: mark a cow as active or inactive, or take back a registration that is not approved. An approved cow can never be deleted. */
ini_set('display_errors', '0');
session_start();
require_once '../includes/config.php';
header('Content-Type: application/json');

function answer(array $data): void { echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }

if (!isset($_SESSION['user_id'])) answer(['success' => false, 'error' => 'Not logged in']);
if (!$conn || !connectedToApp()) answer(['success' => false, 'error' => 'The database is not ready']);
require_once '../api/lib.php';

$id = trim((string) ($_POST['cow_id'] ?? ''));
$action = trim((string) ($_POST['action'] ?? ''));
try {
    $me = one("SELECT * FROM users WHERE id = ? AND status = 'active'", [$_SESSION['user_id']]) ?? throw new AppError('Please log in again');
    $c = one(COW . ' WHERE c.cow_id = ? AND c.user_id = ?', [$id, $me['id']]) ?? throw new AppError('Cow not found');
    if ($action === 'restore' || $action === 'inactive') {
        $until = setActive($me, $id, $action === 'restore');
        $message = $action === 'restore' ? "$id is active until $until" : "$id is now inactive";
    } elseif ($action === 'permanent_delete') {
        // The approval is checked again while deleting: an official can approve the cow at the same moment.
        if (q("DELETE FROM cow_registrations WHERE id = ? AND user_id = ? AND approval <> 'approved'", [$c['id'], $me['id']]) !== 1) throw new AppError('An approved cow cannot be deleted. You can mark it as inactive.');
        logAction($me, 'cow', 'Withdrew a registration', $id, ownerOf($c), ['Record' => [APPROVALS[$c['approval']] ?? '', 'Deleted']]);
        $message = 'The registration was removed';
    } else throw new AppError('Unknown action');
    answer(['success' => true, 'message' => $message, 'cow_id' => $id, 'action' => $action]);
} catch (AppError $e) {
    answer(['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('InCOWgnito My Cows: ' . $e->getMessage());
    answer(['success' => false, 'error' => 'Something went wrong on the server']);
}
