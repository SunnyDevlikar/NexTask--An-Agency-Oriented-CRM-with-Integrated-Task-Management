<?php
require_once 'db.php';
require_once 'mail_helper.php';
init_email_module_tables();

$token = trim((string)($_GET['token'] ?? ''));
if ($token !== '') {
    global $pdo, $conn, $db_type;
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT id, open_count FROM email_logs WHERE tracking_token = ? LIMIT 1");
            $stmt->execute([$token]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $newCount = ((int)$row['open_count']) + 1;
                $upd = $pdo->prepare("UPDATE email_logs SET open_count = ?, opened_at = COALESCE(opened_at, NOW()) WHERE id = ?");
                $upd->execute([$newCount, $row['id']]);
                $ev = $pdo->prepare("INSERT INTO email_tracking_events (email_log_id, event_type, ip_address, user_agent) VALUES (?, 'open', ?, ?)");
                $ev->execute([$row['id'], $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_USER_AGENT'] ?? '']);
            }
        } else {
            $stmt = $conn->prepare("SELECT id, open_count FROM email_logs WHERE tracking_token = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $token);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                if ($row) {
                    $newCount = ((int)$row['open_count']) + 1;
                    $upd = $conn->prepare("UPDATE email_logs SET open_count = ?, opened_at = COALESCE(opened_at, NOW()) WHERE id = ?");
                    if ($upd) { $upd->bind_param("ii", $newCount, $row['id']); $upd->execute(); }
                    $ev = $conn->prepare("INSERT INTO email_tracking_events (email_log_id, event_type, ip_address, user_agent) VALUES (?, 'open', ?, ?)");
                    if ($ev) { $ip = $_SERVER['REMOTE_ADDR'] ?? ''; $ua = $_SERVER['HTTP_USER_AGENT'] ?? ''; $ev->bind_param("iss", $row['id'], $ip, $ua); $ev->execute(); }
                }
            }
        }
    } catch (Exception $e) {}
}

header('Content-Type: image/gif');
echo base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
