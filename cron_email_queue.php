<?php
require_once 'db.php';
require_once 'mail_helper.php';
init_email_module_tables();

global $pdo, $conn, $db_type;
$queueRows = [];

try {
    if ($db_type === 'pdo') {
        $stmt = $pdo->query("SELECT * FROM email_scheduled_queue WHERE status = 'pending' AND scheduled_for <= NOW() ORDER BY scheduled_for ASC LIMIT 25");
        $queueRows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } else {
        $res = $conn->query("SELECT * FROM email_scheduled_queue WHERE status = 'pending' AND scheduled_for <= NOW() ORDER BY scheduled_for ASC LIMIT 25");
        if ($res) while ($row = $res->fetch_assoc()) $queueRows[] = $row;
    }
} catch (Exception $e) {}

foreach ($queueRows as $row) {
    $payload = json_decode((string)$row['payload'], true) ?: [];
    $result = send_crm_email(
        $payload['to_email'] ?? '',
        $payload['subject'] ?? '',
        $payload['body'] ?? '',
        $payload['lead_id'] ?? null,
        $row['user_id'] ?? null,
        $payload['attachments'] ?? [],
        $payload['log_type'] ?? 'compose',
        [
            'provider_account_id' => $payload['provider_account_id'] ?? null,
            'respect_unsubscribe' => $payload['respect_unsubscribe'] ?? true
        ]
    );

    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("UPDATE email_scheduled_queue SET status = ?, last_error = ?, processed_at = NOW() WHERE id = ?");
            $stmt->execute([$result['success'] ? 'processed' : 'failed', $result['success'] ? '' : ($result['error'] ?? ''), $row['id']]);
            $pdo->prepare("UPDATE email_logs SET status = ? WHERE id = ?")->execute([$result['success'] ? 'sent' : 'failed', $row['email_log_id']]);
        } else {
            $stmt = $conn->prepare("UPDATE email_scheduled_queue SET status = ?, last_error = ?, processed_at = NOW() WHERE id = ?");
            if ($stmt) {
                $status = $result['success'] ? 'processed' : 'failed';
                $err = $result['success'] ? '' : ($result['error'] ?? '');
                $stmt->bind_param("ssi", $status, $err, $row['id']);
                $stmt->execute();
            }
            $upd = $conn->prepare("UPDATE email_logs SET status = ? WHERE id = ?");
            if ($upd) {
                $status = $result['success'] ? 'sent' : 'failed';
                $upd->bind_param("si", $status, $row['email_log_id']);
                $upd->execute();
            }
        }
    } catch (Exception $e) {}
}

echo "Processed " . count($queueRows) . " scheduled emails.\n";
