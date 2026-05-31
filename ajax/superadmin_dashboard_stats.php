<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'], $_SESSION['role']) || $_SESSION['role'] !== 'superadmin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    exit;
}

$stats = getDashboardStats();
$statusCounts = getLeadStatusCounts();

echo json_encode([
    'success' => true,
    'stats' => [
        'total_leads' => (int)($stats['total_leads'] ?? 0),
        'new_leads' => (int)($stats['new_leads'] ?? 0),
        'hot_leads' => (int)($stats['hot_leads'] ?? 0),
        'converted_leads' => (int)($stats['converted_leads'] ?? 0)
    ],
    'status_counts' => [
        'contacted' => (int)($statusCounts['contacted'] ?? 0),
        'qualified' => (int)($statusCounts['qualified'] ?? 0),
        'proposal_sent' => (int)($statusCounts['proposal_sent'] ?? 0),
        'converted' => (int)($statusCounts['converted'] ?? 0),
        'lost' => (int)($statusCounts['lost'] ?? 0)
    ]
]);
