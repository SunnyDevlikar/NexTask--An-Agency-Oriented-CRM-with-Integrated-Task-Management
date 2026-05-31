<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$role = (string)$_SESSION['role'];
$action = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));

function ensureLeadMarksTable() {
    global $pdo, $conn, $db_type;
    $sql = "CREATE TABLE IF NOT EXISTS lead_marks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        lead_id INT NOT NULL,
        marked_by INT NOT NULL,
        message TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_lead_marks_lead (lead_id),
        KEY idx_lead_marks_user (marked_by),
        KEY idx_lead_marks_created (created_at)
    )";
    try {
        if ($db_type === 'pdo') {
            $pdo->exec($sql);
        } else {
            $conn->query($sql);
        }
    } catch (Exception $e) {
    }
}

function canAccessMarkedLead($lead, $user_id, $role) {
    if (!$lead) {
        return false;
    }
    if ($role === 'superadmin') {
        return true;
    }
    if ($role === 'admin') {
        return in_array((int)($lead['id'] ?? 0), getAccessibleAdminLeadIdsForMarks((int)$user_id), true);
    }
    return (int)($lead['assigned_to'] ?? 0) === (int)$user_id
        || (int)($lead['created_by'] ?? 0) === (int)$user_id
        || isLeadExplicitlyAssignedToUser((int)$lead['id'], (int)$user_id);
}

function getAccessibleAdminLeadIdsForMarks($user_id) {
    $campaign_ids = getCampaignIdsAssignedToUser((int)$user_id, 'admin');
    if (empty($campaign_ids)) {
        return [];
    }

    $lead_ids = [];
    foreach ($campaign_ids as $campaign_id) {
        $lead_ids = array_merge($lead_ids, getLeadIdsByCampaign((int)$campaign_id));
    }

    $lead_ids = array_values(array_unique(array_map('intval', $lead_ids)));
    sort($lead_ids);
    return $lead_ids;
}

function isLeadExplicitlyAssignedToUser($lead_id, $user_id) {
    global $pdo, $conn, $db_type;
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT 1 FROM lead_assignments WHERE lead_id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([(int)$lead_id, (int)$user_id]);
            return (bool)$stmt->fetchColumn();
        }
        $stmt = $conn->prepare("SELECT 1 FROM lead_assignments WHERE lead_id = ? AND user_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("ii", $lead_id, $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            return $res && $res->fetch_assoc() ? true : false;
        }
    } catch (Exception $e) {
    }
    return false;
}

function fetchVisibleLeadMarks($user_id, $role) {
    global $pdo, $conn, $db_type;
    ensureLeadMarksTable();
    $rows = [];
    try {
        $baseSql = "SELECT lm.*, l.name AS lead_name, u.full_name AS marked_by_name
                    FROM lead_marks lm
                    INNER JOIN leads l ON l.id = lm.lead_id
                    LEFT JOIN users u ON u.id = lm.marked_by";

        if ($role === 'superadmin') {
            $sql = $baseSql . " ORDER BY lm.created_at DESC";
            if ($db_type === 'pdo') {
                $stmt = $pdo->query($sql);
                return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            }
            $res = $conn->query($sql);
            if ($res) while ($row = $res->fetch_assoc()) $rows[] = $row;
            return $rows;
        }

        if ($role === 'admin') {
            $lead_ids = getAccessibleAdminLeadIdsForMarks((int)$user_id);
            if (empty($lead_ids)) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($lead_ids), '?'));
            $sql = $baseSql . " WHERE lm.lead_id IN ($placeholders) ORDER BY lm.created_at DESC";
            if ($db_type === 'pdo') {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($lead_ids);
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            $stmt = $conn->prepare($sql);
            $types = str_repeat('i', count($lead_ids));
            $bind_params = [$types];
            foreach ($lead_ids as $key => $value) {
                $bind_params[] = &$lead_ids[$key];
            }
            call_user_func_array([$stmt, 'bind_param'], $bind_params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $rows[] = $row;
            return $rows;
        }

        $sql = $baseSql . " WHERE (
                    l.assigned_to = ?
                    OR l.created_by = ?
                    OR EXISTS (
                        SELECT 1 FROM lead_assignments la
                        WHERE la.lead_id = l.id AND la.user_id = ?
                    )
                )
                ORDER BY lm.created_at DESC";
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([(int)$user_id, (int)$user_id, (int)$user_id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iii", $user_id, $user_id, $user_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) $rows[] = $row;
    } catch (Exception $e) {
    }
    return $rows;
}

ensureLeadMarksTable();

if ($action === 'create_mark') {
    $lead_id = (int)($_POST['lead_id'] ?? 0);
    $message = trim((string)($_POST['message'] ?? ''));
    if ($lead_id <= 0 || $message === '') {
        echo json_encode(['success' => false, 'message' => 'Lead and message are required.']);
        exit;
    }

    $lead = getLeadById($lead_id);
    if (!canAccessMarkedLead($lead, $user_id, $role)) {
        echo json_encode(['success' => false, 'message' => 'You do not have access to this lead.']);
        exit;
    }

    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("INSERT INTO lead_marks (lead_id, marked_by, message) VALUES (?, ?, ?)");
            $ok = $stmt->execute([$lead_id, $user_id, $message]);
        } else {
            $stmt = $conn->prepare("INSERT INTO lead_marks (lead_id, marked_by, message) VALUES (?, ?, ?)");
            $stmt->bind_param("iis", $lead_id, $user_id, $message);
            $ok = $stmt->execute();
        }

        if (!$ok) {
            throw new Exception('Failed to save mark.');
        }

        if (function_exists('addNotification')) {
            addNotification(
                $user_id,
                'Lead Mark Saved',
                'Your mark was saved for lead "' . ($lead['name'] ?? ('Lead #' . $lead_id)) . '".',
                'lead_marks.php'
            );

            $recipients = array_values(array_unique(array_filter([
                (int)($lead['assigned_to'] ?? 0),
                (int)($lead['created_by'] ?? 0)
            ])));
            foreach ($recipients as $recipient_id) {
                if ($recipient_id === $user_id) {
                    continue;
                }
                addNotification(
                    $recipient_id,
                    'Lead Mark Added',
                    ($_SESSION['username'] ?? 'CRM user') . ' marked lead "' . ($lead['name'] ?? ('Lead #' . $lead_id)) . '".',
                    function_exists('getLeadNotificationLinkForUser')
                        ? getLeadNotificationLinkForUser($recipient_id, (int)($lead['campaign_id'] ?? 0))
                        : 'lead_marks.php'
                );
            }
        }

        echo json_encode(['success' => true, 'message' => 'Lead mark saved successfully.']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

if ($action === 'get_marks') {
    $marks = fetchVisibleLeadMarks($user_id, $role);
    foreach ($marks as &$mark) {
        $lead = getLeadById((int)($mark['lead_id'] ?? 0));
        $mark['can_delete'] = $role === 'superadmin'
            || (int)($mark['marked_by'] ?? 0) === $user_id
            || ($role === 'admin' && canAccessMarkedLead($lead, $user_id, $role));
        $mark['lead_link'] = function_exists('getLeadNotificationLinkByLeadId')
            ? getLeadNotificationLinkByLeadId($user_id, (int)($mark['lead_id'] ?? 0))
            : 'leads_user.php';
        $created_at = trim((string)($mark['created_at'] ?? ''));
        $timestamp = $created_at !== '' ? strtotime($created_at) : false;
        $mark['created_date'] = $timestamp ? date('M j, Y', $timestamp) : '';
        $mark['created_time'] = $timestamp ? date('g:i A', $timestamp) : '';
        if (empty($mark['lead_name'])) {
            $mark['lead_name'] = 'Lead #' . (int)($mark['lead_id'] ?? 0);
        }
        if (empty($mark['marked_by_name'])) {
            $mark['marked_by_name'] = 'CRM user';
        }
    }
    unset($mark);
    echo json_encode(['success' => true, 'marks' => $marks]);
    exit;
}

if ($action === 'delete_mark') {
    $mark_id = (int)($_POST['mark_id'] ?? 0);
    if ($mark_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid mark.']);
        exit;
    }

    try {
        $mark = null;
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT * FROM lead_marks WHERE id = ?");
            $stmt->execute([$mark_id]);
            $mark = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $stmt = $conn->prepare("SELECT * FROM lead_marks WHERE id = ?");
            $stmt->bind_param("i", $mark_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $mark = $res ? $res->fetch_assoc() : null;
        }

        if (!$mark) {
            throw new Exception('Mark not found.');
        }

        $lead = getLeadById((int)$mark['lead_id']);
        $canDelete = $role === 'superadmin'
            || (int)$mark['marked_by'] === $user_id
            || ($role === 'admin' && canAccessMarkedLead($lead, $user_id, $role));

        if (!$canDelete) {
            throw new Exception('You do not have permission to delete this mark.');
        }

        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("DELETE FROM lead_marks WHERE id = ?");
            $ok = $stmt->execute([$mark_id]);
        } else {
            $stmt = $conn->prepare("DELETE FROM lead_marks WHERE id = ?");
            $stmt->bind_param("i", $mark_id);
            $ok = $stmt->execute();
        }

        echo json_encode(['success' => (bool)$ok]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action.']);
