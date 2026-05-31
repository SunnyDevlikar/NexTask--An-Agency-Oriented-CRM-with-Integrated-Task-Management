<?php
session_start();
require_once 'db.php';
require_once 'collections_reporting.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'save_project_revenue':
        $result = saveProjectRevenueEntry(
            (int)$_SESSION['user_id'],
            (string)$_SESSION['role'],
            $_POST
        );
        echo json_encode($result);
        exit;

    case 'update_due_payment':
        $result = updateSalesCollectionDue(
            (int)$_SESSION['user_id'],
            (string)$_SESSION['role'],
            $_POST
        );
        echo json_encode($result);
        exit;

    case 'delete_revenue_entry':
        $result = deleteSalesCollectionEntry(
            (int)$_SESSION['user_id'],
            (string)$_SESSION['role'],
            $_POST
        );
        echo json_encode($result);
        exit;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        exit;
}
