<?php
session_start();
require_once 'db.php';
require_once 'mail_helper.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = $_POST['action'] ?? '';
$user_id = $_SESSION['user_id'];

global $pdo, $conn, $db_type;

// 1. Ensure personal_notes table exists dynamically
$create_table = "CREATE TABLE IF NOT EXISTS personal_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    details TEXT,
    reminder_time DATETIME DEFAULT NULL,
    is_reminded TINYINT(1) DEFAULT 0,
    recurrence VARCHAR(20) DEFAULT 'none',
    color VARCHAR(20) DEFAULT '#ffffff',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";

try {
    if ($db_type === 'pdo') {
        $pdo->exec($create_table);
        try { $pdo->exec("ALTER TABLE personal_notes ADD COLUMN recurrence VARCHAR(20) DEFAULT 'none'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE personal_notes ADD COLUMN color VARCHAR(20) DEFAULT '#ffffff'"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE personal_notes ADD COLUMN lead_id INT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE personal_notes ADD COLUMN lead_name VARCHAR(255) DEFAULT NULL"); } catch (Exception $e) {}
    } else {
        $conn->query($create_table);
        $conn->query("ALTER TABLE personal_notes ADD COLUMN recurrence VARCHAR(20) DEFAULT 'none'");
        $conn->query("ALTER TABLE personal_notes ADD COLUMN color VARCHAR(20) DEFAULT '#ffffff'");
        $conn->query("ALTER TABLE personal_notes ADD COLUMN lead_id INT NULL");
        $conn->query("ALTER TABLE personal_notes ADD COLUMN lead_name VARCHAR(255) DEFAULT NULL");
    }
} catch (Exception $e) {}

if ($action === 'create_note') {
    $title = trim($_POST['title'] ?? '');
    $details = trim($_POST['details'] ?? '');
    $reminder_time = $_POST['reminder_time'] ?? null;
    $recurrence = $_POST['recurrence'] ?? 'none';
    $color = $_POST['color'] ?? '#ffffff';
    $lead_id = (int)($_POST['lead_id'] ?? 0);
    $lead_name = trim($_POST['lead_name'] ?? '');
    $lead = null;
    
    if (empty($title)) {
        echo json_encode(['success' => false, 'message' => 'Title is required.']);
        exit;
    }

    if ($lead_id > 0 && $lead_name === '') {
        $lead = getLeadById($lead_id);
        $lead_name = $lead['name'] ?? '';
    }
    
    if ($reminder_time) {
        // Format HTML datetime-local picker to MySQL DATETIME
        $reminder_time = date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', $reminder_time)));
    }
    
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("INSERT INTO personal_notes (user_id, title, details, reminder_time, recurrence, color, lead_id, lead_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $result = $stmt->execute([$user_id, $title, $details, $reminder_time, $recurrence, $color, $lead_id ?: null, $lead_name ?: null]);
        } else {
            $stmt = $conn->prepare("INSERT INTO personal_notes (user_id, title, details, reminder_time, recurrence, color, lead_id, lead_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $lead_id_param = $lead_id ?: null;
                $lead_name_param = $lead_name ?: null;
                $stmt->bind_param("isssssis", $user_id, $title, $details, $reminder_time, $recurrence, $color, $lead_id_param, $lead_name_param);
                $result = $stmt->execute();
            } else {
                $result = false;
            }
        }
        
        if ($result) {
            // Get user's contact info for notifications
            $user_info = null;
            if ($db_type === 'pdo') {
                $ustmt = $pdo->prepare("SELECT email, phone FROM users WHERE id = ?");
                $ustmt->execute([$user_id]);
                $user_info = $ustmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $ustmt = $conn->prepare("SELECT email, phone FROM users WHERE id = ?");
                $ustmt->bind_param("i", $user_id);
                $ustmt->execute();
                $ures = $ustmt->get_result();
                if ($ures) $user_info = $ures->fetch_assoc();
            }
            
            // Build WhatsApp link
            $whatsapp_url = "";
            if ($user_info && !empty($user_info['phone'])) {
                $phone = preg_replace('/[^0-9]/', '', $user_info['phone']);
                $msg = urlencode("🗓 Reminder Set: $title\nDetails: $details\nDue: $reminder_time");
                $whatsapp_url = "https://wa.me/$phone?text=$msg";
            }
            
            // Send Email Notification
            if ($user_info && !empty($user_info['email'])) {
                $subject = 'Personal Note/Reminder: ' . $title;
                $body = "Hello,<br><br>You have successfully set a new personal note and reminder in the CRM.<br><br>Title: $title<br>Details: " . nl2br(htmlspecialchars($details)) . "<br>Due Time: $reminder_time<br><br>Regards,<br>Infinite Vision CRM";
                send_crm_email($user_info['email'], $subject, $body, null, $user_id, [], 'note_reminder');
            }

            if (function_exists('addNotification')) {
                if ($lead_id > 0 && !$lead) {
                    $lead = getLeadById($lead_id);
                }
                $notification_message = $lead_name !== ''
                    ? 'A note/reminder was saved for lead "' . $lead_name . '".'
                    : 'Your note/reminder "' . $title . '" was saved successfully.';
                addNotification(
                    $user_id,
                    'Lead Note Saved',
                    $notification_message,
                    $lead_id > 0
                        ? (function_exists('getLeadNotificationLinkForUser')
                            ? getLeadNotificationLinkForUser($user_id, (int)($lead['campaign_id'] ?? 0))
                            : ('leads_advanced.php?campaign_id=' . (int)($lead['campaign_id'] ?? 0)))
                        : 'personal_notes.php'
                );

                if ($lead_id > 0) {
                    $lead = $lead ?: getLeadById($lead_id);
                    $lead_recipients = array_values(array_unique(array_filter([
                        (int)($lead['assigned_to'] ?? 0),
                        (int)($lead['created_by'] ?? 0)
                    ])));
                    foreach ($lead_recipients as $recipient_id) {
                        if ($recipient_id === (int)$user_id) {
                            continue;
                        }
                        addNotification(
                            $recipient_id,
                            'Lead Note Added',
                            ($_SESSION['username'] ?? 'CRM user') . ' added a note on lead "' . ($lead_name ?: ($lead['name'] ?? ('Lead #' . $lead_id))) . '".',
                            function_exists('getLeadNotificationLinkForUser')
                                ? getLeadNotificationLinkForUser($recipient_id, (int)($lead['campaign_id'] ?? 0))
                                : 'leads_user.php'
                        );
                    }
                }
            }

            echo json_encode(['success' => true, 'whatsapp_url' => $whatsapp_url]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Database insert failed.']);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} elseif ($action === 'get_notes') {
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT * FROM personal_notes WHERE user_id = ? ORDER BY created_at DESC");
            $stmt->execute([$user_id]);
            echo json_encode(['success' => true, 'notes' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } else {
            $stmt = $conn->prepare("SELECT * FROM personal_notes WHERE user_id = ? ORDER BY created_at DESC");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $notes = [];
            while ($r = $res->fetch_assoc()) $notes[] = $r;
            echo json_encode(['success' => true, 'notes' => $notes]);
        }
    } catch (Exception $e) { echo json_encode(['success' => false, 'message' => $e->getMessage()]); }
} elseif ($action === 'delete_note') {
    $note_id = (int)($_POST['note_id'] ?? 0);
    if ($db_type === 'pdo') { $stmt = $pdo->prepare("DELETE FROM personal_notes WHERE id = ? AND user_id = ?"); $res = $stmt->execute([$note_id, $user_id]); }
    else { $stmt = $conn->prepare("DELETE FROM personal_notes WHERE id = ? AND user_id = ?"); $stmt->bind_param("ii", $note_id, $user_id); $res = $stmt->execute(); }
    echo json_encode(['success' => $res]);
}
?>
