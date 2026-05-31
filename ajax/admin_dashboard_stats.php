<?php
session_start();
require_once dirname(__DIR__) . '/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'], $_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$scopedLeads = getLeadsAdvanced($user_id, 'admin', []);

$scopedCounts = [
    'total' => count($scopedLeads),
    'contacted' => 0,
    'qualified' => 0,
    'proposal_sent' => 0,
    'hot' => 0,
    'warm' => 0,
    'cold' => 0,
    'converted' => 0,
    'lost' => 0,
];

foreach ($scopedLeads as $lead) {
    $status = (string)($lead['status'] ?? 'new');
    if (array_key_exists($status, $scopedCounts)) {
        $scopedCounts[$status]++;
    }
}

$overallStatusCounts = getLeadStatusCounts();
$overallCounts = [
    'total' => (int)(getDashboardStats()['total_leads'] ?? 0),
    'contacted' => (int)($overallStatusCounts['contacted'] ?? 0),
    'qualified' => (int)($overallStatusCounts['qualified'] ?? 0),
    'proposal_sent' => (int)($overallStatusCounts['proposal_sent'] ?? 0),
    'hot' => (int)($overallStatusCounts['hot'] ?? 0),
    'warm' => (int)($overallStatusCounts['warm'] ?? 0),
    'cold' => (int)($overallStatusCounts['cold'] ?? 0),
    'converted' => (int)($overallStatusCounts['converted'] ?? 0),
    'lost' => (int)($overallStatusCounts['lost'] ?? 0),
];

echo json_encode([
    'success' => true,
    'scoped' => $scopedCounts,
    'overall' => $overallCounts,
]);

