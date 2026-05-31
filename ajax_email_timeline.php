<?php
session_start();
require_once 'db.php';
require_once 'mail_helper.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$lead_id = (int)($_GET['lead_id'] ?? 0);
if ($lead_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid lead id']);
    exit();
}

$lead = getLeadById($lead_id);
if (!$lead) {
    echo json_encode(['success' => false, 'message' => 'Lead not found']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$role = (string)$_SESSION['role'];
if ($role === 'user' && (int)($lead['assigned_to'] ?? 0) !== $user_id) {
    echo json_encode(['success' => false, 'message' => 'Permission denied']);
    exit();
}

$timeline = get_email_timeline_for_lead($lead_id, 100);
echo json_encode(['success' => true, 'timeline' => $timeline]);
