<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = $_POST['action'] ?? '';
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

header('Content-Type: application/json');

function userCanAccessLeadForActions($lead_id, $user_id, $role) {
    global $pdo, $conn, $db_type;
    $lead = getLeadById((int)$lead_id);
    if (!$lead) return false;

    if ($role !== 'user') {
        return $lead;
    }

    if (!empty($lead['assigned_to']) && (int)$lead['assigned_to'] === (int)$user_id) {
        return $lead;
    }

    try {
        if ($db_type === 'pdo') {
            $stmt = $conn->prepare("SELECT 1 FROM lead_assignments WHERE lead_id = ? AND user_id = ? LIMIT 1");
            $stmt->execute([(int)$lead_id, (int)$user_id]);
            if ($stmt->fetchColumn()) {
                return $lead;
            }
        } else {
            $stmt = $conn->prepare("SELECT 1 FROM lead_assignments WHERE lead_id = ? AND user_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("ii", $lead_id, $user_id);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->fetch_assoc()) {
                    return $lead;
                }
            }
        }
    } catch (Exception $e) {
        return false;
    }

    return false;
}

function notifyLeadUsers($lead, $actor_id, $title, $message, $link = 'leads_user.php', $include_actor = false) {
    if (!function_exists('addNotification') || !is_array($lead)) {
        return;
    }

    $recipient_ids = [];
    if (!empty($lead['assigned_to'])) {
        $recipient_ids[] = (int)$lead['assigned_to'];
    }
    if (!empty($lead['created_by'])) {
        $recipient_ids[] = (int)$lead['created_by'];
    }

    $recipient_ids = array_values(array_unique(array_filter($recipient_ids)));
    foreach ($recipient_ids as $recipient_id) {
        if (!$include_actor && $recipient_id === (int)$actor_id) {
            continue;
        }
        $notification_link = $link;
        if ((empty($notification_link) || $notification_link === 'leads_user.php') && function_exists('getLeadNotificationLinkForUser')) {
            $notification_link = getLeadNotificationLinkForUser($recipient_id, (int)($lead['campaign_id'] ?? 0));
        }
        addNotification($recipient_id, $title, $message, $notification_link);
    }
}

switch ($action) {
    case 'add_lead':
    case 'add':
        $lead_data = [
            'name' => $_POST['name'],
            'email' => $_POST['email'],
            'phone' => $_POST['phone'],
            'status' => 'new',
            'created_by' => $user_id,
            'assigned_to' => ($role !== 'user' && !empty($_POST['assigned_to'])) ? $_POST['assigned_to'] : $user_id,
            'company' => $_POST['company'] ?? '',
            'service' => !empty($_POST['service']) ? $_POST['service'] : ($_POST['lead_type'] ?? 'service'),
            'source' => $_POST['source'] ?? 'manual',
            'priority' => $_POST['priority'] ?? 'medium',
            'notes' => $_POST['message'] ?? ($_POST['notes'] ?? ''),
            'estimated_value' => $_POST['estimated_value'] ?? 0.00,
            'campaign_id' => !empty($_POST['campaign_id']) ? (int)$_POST['campaign_id'] : null
        ];
        $lead_id = addLead($lead_data);
        if ($lead_id) {
            // Handle custom fields
            $custom_data = [];
            foreach ($_POST as $key => $value) {
                if (strpos($key, 'custom_') === 0) {
                    $field_id = (int)str_replace('custom_', '', $key);
                    $custom_data[] = ['field_id' => $field_id, 'value' => $value];
                }
            }
            if (!empty($custom_data) && function_exists('saveLeadCustomData')) {
                saveLeadCustomData($lead_id, $custom_data);
            }

            // Send notification for lead assignment
            if ($lead_data['assigned_to'] != $user_id && function_exists('addNotification')) {
                addNotification(
                    $lead_data['assigned_to'], 
                    "New Lead Assigned", 
                    "You have been assigned a new lead: " . $lead_data['name'], 
                    function_exists('getLeadNotificationLinkForUser')
                        ? getLeadNotificationLinkForUser($lead_data['assigned_to'], (int)($lead_data['campaign_id'] ?? 0))
                        : "leads_user.php"
                );
            }

            logLeadActivity($lead_id, $user_id, 'created', "Lead created by " . $_SESSION['username']);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to create lead.']);
        }
        break;

    case 'update_lead':
    case 'update':
        $lead_id = (int)($_POST['lead_id'] ?? 0);
        $lead = userCanAccessLeadForActions($lead_id, $user_id, $role);

        if (!$lead) {
            echo json_encode(['success' => false, 'message' => 'Permission denied.']);
            exit;
        }

        $update_data = [
            'name' => $_POST['name'],
            'phone' => $_POST['phone'],
            'service' => !empty($_POST['service']) ? $_POST['service'] : ($_POST['lead_type'] ?? $lead['service']),
            'status' => $_POST['status'] ?? $lead['status'],
            'source' => $_POST['source'] ?? $lead['source'],
            'priority' => $_POST['priority'] ?? $lead['priority'],
            'notes' => $_POST['message'] ?? ($_POST['notes'] ?? $lead['notes']),
            'estimated_value' => $_POST['estimated_value'] ?? $lead['estimated_value'],
            'campaign_id' => !empty($_POST['campaign_id']) ? (int)$_POST['campaign_id'] : $lead['campaign_id']
        ];
        $requested_assigned_to = ($role !== 'user' && !empty($_POST['assigned_to'])) ? (int)$_POST['assigned_to'] : null;
        $followups_per_day = max(0, (int)($_POST['followups_per_day'] ?? 0));

        // Force legacy column update so dashboards don't lose track
        if ($requested_assigned_to !== null) {
            $update_data['assigned_to'] = $requested_assigned_to;
        }

        if (!beginDbTransaction()) {
            echo json_encode(['success' => false, 'message' => 'Failed to start update transaction.']);
            exit;
        }

        if (updateLead($lead_id, $update_data)) {
            if ($requested_assigned_to !== null) {
                if (!updateLeadAssignee($lead_id, $requested_assigned_to, $user_id, 'manual', false)) {
                    rollbackDbTransaction();
                    echo json_encode(['success' => false, 'message' => 'Failed to update lead assignment.']);
                    exit;
                } else if ($requested_assigned_to != $user_id && function_exists('addNotification')) {
                    addNotification(
                        $requested_assigned_to, 
                        "Lead Reassigned", 
                        "A lead has been reassigned to you: " . $update_data['name'], 
                        function_exists('getLeadNotificationLinkForUser')
                            ? getLeadNotificationLinkForUser($requested_assigned_to, (int)($update_data['campaign_id'] ?? $lead['campaign_id'] ?? 0))
                            : "leads_user.php"
                    );
                }
            }

            // Handle custom fields
            $custom_data = [];
            foreach ($_POST as $key => $value) {
                if (strpos($key, 'custom_') === 0) {
                    $field_id = (int)str_replace('custom_', '', $key);
                    $custom_data[] = ['field_id' => $field_id, 'value' => $value];
                }
            }
            if (!empty($custom_data) && function_exists('saveLeadCustomData') && !saveLeadCustomData($lead_id, $custom_data)) {
                rollbackDbTransaction();
                echo json_encode(['success' => false, 'message' => 'Failed to save custom field data.']);
                exit;
            }

            commitDbTransaction();
            logLeadActivity($lead_id, $user_id, 'updated', "Lead details updated.");

            if (($lead['status'] ?? '') !== ($update_data['status'] ?? $lead['status'])) {
                notifyLeadUsers(
                    array_merge($lead, $update_data),
                    $user_id,
                    'Lead Status Updated',
                    'Lead "' . ($update_data['name'] ?? $lead['name']) . '" status changed to ' . ($update_data['status'] ?? $lead['status']) . '.',
                    'leads_advanced.php?campaign_id=' . (int)($update_data['campaign_id'] ?? $lead['campaign_id'] ?? 0)
                );
            }

            if ($followups_per_day > 0) {
                $message = $followups_per_day . ' follow-up' . ($followups_per_day > 1 ? 's' : '') . ' logged for lead "' . ($update_data['name'] ?? $lead['name']) . '" by ' . ($_SESSION['username'] ?? 'CRM user') . '.';
                addNotification($user_id, 'Lead Follow-up Logged', $message, 'leads_advanced.php');
                notifyLeadUsers(
                    array_merge($lead, $update_data),
                    $user_id,
                    'Lead Follow-up Updated',
                    $message,
                    'leads_advanced.php?campaign_id=' . (int)($update_data['campaign_id'] ?? $lead['campaign_id'] ?? 0)
                );
                logLeadActivity($lead_id, $user_id, 'follow_up', $message);
            }

            echo json_encode(['success' => true]);
        } else {
            rollbackDbTransaction();
            echo json_encode(['success' => false, 'message' => 'Failed to update lead.']);
        }
        break;

    case 'update_status':
        $lead_id = (int)($_POST['lead_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $lead = userCanAccessLeadForActions($lead_id, $user_id, $role);
        if (!$lead) {
            echo json_encode(['success' => false, 'message' => 'Permission denied.']);
            exit;
        }
        if (updateLead($lead_id, ['status' => $status])) {
            logLeadActivity($lead_id, $user_id, 'status_change', "Status changed to $status.");
            notifyLeadUsers(
                $lead,
                $user_id,
                'Lead Status Updated',
                'Lead "' . ($lead['name'] ?? ('#' . $lead_id)) . '" status changed to ' . $status . '.',
                'leads_advanced.php?campaign_id=' . (int)($lead['campaign_id'] ?? 0)
            );
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to update status.']);
        }
        break;

    case 'log_communication':
        $lead_id = (int)($_POST['lead_id'] ?? 0);
        $communication_type = trim((string)($_POST['communication_type'] ?? ''));
        $lead = userCanAccessLeadForActions($lead_id, $user_id, $role);
        if (!$lead) {
            echo json_encode(['success' => false, 'message' => 'Permission denied.']);
            exit;
        }

        $allowed_types = ['call', 'google_meet'];
        if (!in_array($communication_type, $allowed_types, true)) {
            echo json_encode(['success' => false, 'message' => 'Invalid communication type.']);
            exit;
        }

        $lead_name = $lead['name'] ?? ('Lead #' . $lead_id);
        $actor_name = $_SESSION['username'] ?? 'CRM user';
        $communication_note = trim((string)($_POST['communication_note'] ?? ''));
        $meet_link = trim((string)($_POST['meet_link'] ?? ''));
        $whatsapp_number = trim((string)($_POST['whatsapp_number'] ?? ($lead['phone'] ?? '')));
        $whatsapp_digits = preg_replace('/[^0-9]/', '', $whatsapp_number);

        if ($communication_type === 'call') {
            $message = 'Call logged for lead "' . $lead_name . '" by ' . $actor_name . '.';
            $title = 'Lead Call Logged';
        } else {
            $message = 'Google Meet logged for lead "' . $lead_name . '" by ' . $actor_name . '.';
            $title = 'Lead Google Meet Logged';
            if ($meet_link !== '') {
                $message .= ' Meet link: ' . $meet_link . '.';
            }
        }

        if ($communication_note !== '') {
            $message .= ' Update: ' . $communication_note;
        }

        logLeadActivity($lead_id, $user_id, $communication_type, $message);
        notifyLeadUsers(
            $lead,
            $user_id,
            $title,
            $message,
            'leads_advanced.php?campaign_id=' . (int)($lead['campaign_id'] ?? 0),
            true
        );

        $whatsapp_url = null;
        if ($communication_type === 'google_meet' && $meet_link !== '' && $whatsapp_digits !== '') {
            $wa_message = 'Hello ' . $lead_name . ', Google Meet link: ' . $meet_link;
            if ($communication_note !== '') {
                $wa_message .= ' | Update: ' . $communication_note;
            }
            $whatsapp_url = 'https://wa.me/' . $whatsapp_digits . '?text=' . rawurlencode($wa_message);
        }

        echo json_encode([
            'success' => true,
            'message' => $communication_type === 'call' ? 'Call logged successfully.' : 'Google Meet logged successfully.',
            'whatsapp_url' => $whatsapp_url
        ]);
        break;

    case 'log_proposal_sent':
        $lead_id = (int)($_POST['lead_id'] ?? 0);
        $lead = userCanAccessLeadForActions($lead_id, $user_id, $role);
        if (!$lead) {
            echo json_encode(['success' => false, 'message' => 'Permission denied.']);
            exit;
        }

        $proposal_note = trim((string)($_POST['proposal_note'] ?? ''));
        $proposal_link = trim((string)($_POST['proposal_link'] ?? ''));
        $proposal_mode = trim((string)($_POST['proposal_mode'] ?? 'sent'));
        $proposal_value = isset($_POST['proposal_value']) && $_POST['proposal_value'] !== ''
            ? (float)$_POST['proposal_value']
            : (float)($lead['estimated_value'] ?? 0);

        $update_payload = ['status' => 'proposal_sent'];
        if ($proposal_value >= 0) {
            $update_payload['estimated_value'] = $proposal_value;
        }

        if (!updateLead($lead_id, $update_payload)) {
            echo json_encode(['success' => false, 'message' => 'Failed to mark proposal as sent.']);
            exit;
        }

        $lead_name = $lead['name'] ?? ('Lead #' . $lead_id);
        $actor_name = $_SESSION['username'] ?? 'CRM user';
        $is_revamp = (($lead['status'] ?? '') === 'proposal_sent') || $proposal_mode === 'revamp';
        $message = ($is_revamp ? 'Proposal revamped' : 'Proposal sent') . ' for lead "' . $lead_name . '" by ' . $actor_name . '.';
        if ($proposal_link !== '') {
            $message .= ' Link: ' . $proposal_link . '.';
        }
        if ($proposal_note !== '') {
            $message .= ' Update: ' . $proposal_note;
        }

        logLeadActivity($lead_id, $user_id, $is_revamp ? 'proposal_revamp' : 'proposal_sent', $message);
        notifyLeadUsers(
            array_merge($lead, $update_payload),
            $user_id,
            $is_revamp ? 'Lead Proposal Revamped' : 'Lead Proposal Sent',
            $message,
            'leads_advanced.php?campaign_id=' . (int)($lead['campaign_id'] ?? 0),
            true
        );

        echo json_encode([
            'success' => true,
            'message' => $is_revamp ? 'Proposal revamp saved successfully.' : 'Proposal update saved successfully.'
        ]);
        break;

    case 'delete_lead':
    case 'delete':
        $lead_id = (int)($_POST['lead_id'] ?? 0);
        $lead = userCanAccessLeadForActions($lead_id, $user_id, $role);
        if (!$lead) {
            echo json_encode(['success' => false, 'message' => 'Permission denied.']);
            exit;
        }
        if (deleteLead($lead_id)) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to delete lead.']);
        }
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action.']);
        break;
}
?>
