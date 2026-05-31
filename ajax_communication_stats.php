<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = (string)$_SESSION['role'];
$user_id = (int)$_SESSION['user_id'];
$stats = getLeadCommunicationActivityCounts($role, $user_id);
$global_stats = null;
if ($role === 'admin') {
    $global_stats = getLeadCommunicationActivityCounts('superadmin', 0);
}

echo json_encode([
    'success' => true,
    'stats' => [
        'calls_done' => (int)($stats['calls_done'] ?? 0),
        'google_meets_done' => (int)($stats['google_meets_done'] ?? 0),
    ],
    'global_stats' => [
        'calls_done' => (int)($global_stats['calls_done'] ?? 0),
        'google_meets_done' => (int)($global_stats['google_meets_done'] ?? 0),
    ],
]);
