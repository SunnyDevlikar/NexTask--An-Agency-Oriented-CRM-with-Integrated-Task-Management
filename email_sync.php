<?php
session_start();
require_once 'db.php';
require_once 'mail_helper.php';

if (!isset($_SESSION['user_id'])) {
    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    } else {
        header("Location: login.php");
    }
    exit();
}

$summary = crm_sync_user_email_accounts((int)$_SESSION['user_id'], (string)($_SESSION['role'] ?? 'user'), !empty($_GET['force']));

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    echo json_encode($summary);
    exit();
}

$_SESSION['success_message'] = implode(' | ', $summary['messages']);
header('Location: email_inbox.php');
exit();
