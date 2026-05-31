<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false]);
    exit;
}

$user_id = $_SESSION['user_id'];
$action = $_GET['action'] ?? 'get';

global $pdo, $conn, $db_type;

function buildReminderNotificationLink($recipient_id, $lead_id = 0, $campaign_id = 0) {
    if ($lead_id > 0 && function_exists('getLeadNotificationLinkForUser')) {
        return getLeadNotificationLinkForUser((int)$recipient_id, (int)$campaign_id);
    }
    return 'personal_notes.php';
}

if ($action === 'mark_read') {
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($id > 0) {
            if (isset($db_type) && $db_type === 'pdo') {
                $pdo->exec("UPDATE notifications SET is_read = 1 WHERE id = $id AND user_id = $user_id");
            } else {
                $conn->query("UPDATE notifications SET is_read = 1 WHERE id = $id AND user_id = $user_id");
            }
        } else {
            if (isset($db_type) && $db_type === 'pdo') {
                $pdo->exec("UPDATE notifications SET is_read = 1 WHERE user_id = $user_id");
            } else {
                $conn->query("UPDATE notifications SET is_read = 1 WHERE user_id = $user_id");
            }
        }
    } catch (Throwable $e) {}
    echo json_encode(['success' => true]);
    exit;
}

// Auto-patch schema
try {
    if (isset($db_type) && $db_type === 'pdo') {
        $pdo->exec("ALTER TABLE personal_notes ADD COLUMN recurrence VARCHAR(20) DEFAULT 'none', ADD COLUMN color VARCHAR(20) DEFAULT '#ffffff'");
    } else {
        $conn->query("ALTER TABLE personal_notes ADD COLUMN recurrence VARCHAR(20) DEFAULT 'none'");
        $conn->query("ALTER TABLE personal_notes ADD COLUMN color VARCHAR(20) DEFAULT '#ffffff'");
    }
} catch (Throwable $e) {}
try {
    if (isset($db_type) && $db_type === 'pdo') {
        try { $pdo->exec("ALTER TABLE personal_notes ADD COLUMN lead_id INT NULL"); } catch (Throwable $e) {}
        try { $pdo->exec("ALTER TABLE personal_notes ADD COLUMN lead_name VARCHAR(255) DEFAULT NULL"); } catch (Throwable $e) {}
    } else {
        @$conn->query("ALTER TABLE personal_notes ADD COLUMN lead_id INT NULL");
        @$conn->query("ALTER TABLE personal_notes ADD COLUMN lead_name VARCHAR(255) DEFAULT NULL");
    }
} catch (Throwable $e) {}

// Check for due personal notes and convert them to notifications
try {
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare("SELECT id, title, details, reminder_time, recurrence, lead_id, lead_name FROM personal_notes WHERE user_id = ? AND is_reminded = 0 AND reminder_time IS NOT NULL AND reminder_time <= NOW()");
        $stmt->execute([$user_id]);
        $due_notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach($due_notes as $note) {
            $lead = !empty($note['lead_id']) ? getLeadById((int)$note['lead_id']) : null;
            $lead_name = trim((string)($note['lead_name'] ?? ''));
            if ($lead_name === '' && $lead) {
                $lead_name = (string)($lead['name'] ?? '');
            }
            $campaign_id = (int)($lead['campaign_id'] ?? 0);
            $title = !empty($note['lead_id']) ? 'Lead Reminder Due' : ("🔔 " . $note['title']);
            $msg = !empty($note['lead_id'])
                ? ('Reminder due for lead "' . ($lead_name !== '' ? $lead_name : ('Lead #' . (int)$note['lead_id'])) . '": ' . $note['details'])
                : ('Reminder due: ' . $note['details']);

            $recipient_ids = [(int)$user_id];
            if ($lead) {
                $recipient_ids[] = (int)($lead['assigned_to'] ?? 0);
                $recipient_ids[] = (int)($lead['created_by'] ?? 0);
            }
            $recipient_ids = array_values(array_unique(array_filter($recipient_ids)));

            foreach ($recipient_ids as $recipient_id) {
                $ins = $pdo->prepare("INSERT INTO notifications (user_id, title, message, is_read, link) VALUES (?, ?, ?, 0, ?)");
                $ins->execute([
                    $recipient_id,
                    $title,
                    $msg,
                    buildReminderNotificationLink($recipient_id, (int)($note['lead_id'] ?? 0), $campaign_id)
                ]);
            }
            
            if (!empty($note['recurrence']) && $note['recurrence'] !== 'none') {
                $interval = ($note['recurrence'] === 'daily') ? '+1 day' : (($note['recurrence'] === 'weekly') ? '+1 week' : '+1 month');
                $next_time = date('Y-m-d H:i:s', strtotime($interval, strtotime($note['reminder_time'])));
                $upd = $pdo->prepare("UPDATE personal_notes SET reminder_time = ? WHERE id = ?");
                $upd->execute([$next_time, $note['id']]);
            } else {
                $upd = $pdo->prepare("UPDATE personal_notes SET is_reminded = 1 WHERE id = ?");
                $upd->execute([$note['id']]);
            }
        }
    } else {
        $stmt = $conn->prepare("SELECT id, title, details, reminder_time, recurrence, lead_id, lead_name FROM personal_notes WHERE user_id = ? AND is_reminded = 0 AND reminder_time IS NOT NULL AND reminder_time <= NOW()");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while($note = $res->fetch_assoc()) {
                $lead = !empty($note['lead_id']) ? getLeadById((int)$note['lead_id']) : null;
                $lead_name = trim((string)($note['lead_name'] ?? ''));
                if ($lead_name === '' && $lead) {
                    $lead_name = (string)($lead['name'] ?? '');
                }
                $campaign_id = (int)($lead['campaign_id'] ?? 0);
                $title = !empty($note['lead_id']) ? 'Lead Reminder Due' : ("🔔 " . $note['title']);
                $msg = !empty($note['lead_id'])
                    ? ('Reminder due for lead "' . ($lead_name !== '' ? $lead_name : ('Lead #' . (int)$note['lead_id'])) . '": ' . $note['details'])
                    : ('Reminder due: ' . $note['details']);

                $recipient_ids = [(int)$user_id];
                if ($lead) {
                    $recipient_ids[] = (int)($lead['assigned_to'] ?? 0);
                    $recipient_ids[] = (int)($lead['created_by'] ?? 0);
                }
                $recipient_ids = array_values(array_unique(array_filter($recipient_ids)));

                foreach ($recipient_ids as $recipient_id) {
                    $ins = $conn->prepare("INSERT INTO notifications (user_id, title, message, is_read, link) VALUES (?, ?, ?, 0, ?)");
                    if ($ins) {
                        $link = buildReminderNotificationLink($recipient_id, (int)($note['lead_id'] ?? 0), $campaign_id);
                        $ins->bind_param("isss", $recipient_id, $title, $msg, $link);
                        $ins->execute();
                    }
                }
                
                if (!empty($note['recurrence']) && $note['recurrence'] !== 'none') {
                    $interval = ($note['recurrence'] === 'daily') ? '+1 day' : (($note['recurrence'] === 'weekly') ? '+1 week' : '+1 month');
                    $next_time = date('Y-m-d H:i:s', strtotime($interval, strtotime($note['reminder_time'])));
                    $upd = $conn->prepare("UPDATE personal_notes SET reminder_time = ? WHERE id = ?");
                    $upd->bind_param("si", $next_time, $note['id']);
                    $upd->execute();
                } else {
                    $upd = $conn->prepare("UPDATE personal_notes SET is_reminded = 1 WHERE id = ?");
                    $upd->bind_param("i", $note['id']);
                    $upd->execute();
                }
            }
        }
    }
} catch (Throwable $e) {}

// Get unread
$notifications = [];
try {
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 15");
        $stmt->execute([$user_id]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 15");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $notifications[] = $row;
        }
    }
} catch (Throwable $e) {}

$unread_count = 0;
foreach ($notifications as $n) {
    if (!$n['is_read']) $unread_count++;
}

echo json_encode([
    'success' => true,
    'unread_count' => $unread_count,
    'notifications' => $notifications
]);
