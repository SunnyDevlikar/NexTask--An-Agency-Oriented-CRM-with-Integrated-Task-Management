<?php
session_start();
require_once 'db.php';

// Ensure admins and superadmins can perform these actions
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'superadmin'])) {
    $_SESSION['error_message'] = "You do not have permission to perform this action.";
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'dashboard_advanced.php'));
    exit();
}

$action = $_POST['action'] ?? '';

switch ($action) {
    case 'create_campaign':
        $name = trim($_POST['campaign_name'] ?? '');
        if (empty($name)) {
            $_SESSION['error_message'] = "Campaign name cannot be empty.";
            header('Location: campaign_manager.php');
            exit();
        }

        $campaignId = createCampaign($name, $_SESSION['user_id']);
        if ($campaignId) {
            if (function_exists('logSystemActivity')) {
                logSystemActivity($_SESSION['user_id'], 'create_campaign', "Created campaign: $name");
            }
            $_SESSION['success_message'] = "Campaign '{$name}' created successfully! Now, define its custom fields.";
            header("Location: campaign_edit.php?id={$campaignId}");
        } else {
            $_SESSION['error_message'] = "Failed to create campaign.";
            header('Location: campaign_manager.php');
        }
        break;

    case 'add_field':
        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $field_name = trim($_POST['field_name'] ?? '');
        $field_type = trim($_POST['field_type'] ?? 'text');

        if ($campaign_id > 0 && !empty($field_name)) {
            if (addCampaignField($campaign_id, $field_name, $field_type)) {
                if (function_exists('logSystemActivity')) {
                    logSystemActivity($_SESSION['user_id'], 'update_campaign', "Added field '$field_name' to campaign ID: $campaign_id");
                }
                $_SESSION['success_message'] = "Field '{$field_name}' added.";
            } else {
                $_SESSION['error_message'] = "Failed to add field. A field with a similar name might already exist.";
            }
        } else {
            $_SESSION['error_message'] = "Invalid data provided for new field.";
        }
        header("Location: campaign_edit.php?id={$campaign_id}");
        break;

    case 'update_campaign':
        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $name = trim($_POST['campaign_name'] ?? '');
        $status = trim($_POST['status'] ?? 'active');

        if ($campaign_id <= 0 || !getCampaignById($campaign_id)) {
            $_SESSION['error_message'] = "Invalid campaign selected.";
            header('Location: campaign_manager.php');
            exit();
        }

        if ($name === '') {
            $_SESSION['error_message'] = "Campaign name cannot be empty.";
            header("Location: campaign_edit.php?id={$campaign_id}");
            exit();
        }

        if (!in_array($status, ['active', 'inactive'], true)) {
            $status = 'active';
        }

        if (updateCampaign($campaign_id, ['name' => $name, 'status' => $status])) {
            if (function_exists('logSystemActivity')) {
                logSystemActivity($_SESSION['user_id'], 'update_campaign', "Updated campaign #{$campaign_id} to '{$name}' ({$status})");
            }
            $_SESSION['success_message'] = "Campaign updated successfully.";
        } else {
            $_SESSION['error_message'] = "Failed to update campaign.";
        }

        header("Location: campaign_edit.php?id={$campaign_id}");
        break;

    case 'delete_campaign':
        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $campaign = $campaign_id > 0 ? getCampaignById($campaign_id) : null;

        if (!$campaign) {
            $_SESSION['error_message'] = "Campaign not found.";
            header('Location: campaign_manager.php');
            exit();
        }

        if (deleteCampaign($campaign_id)) {
            if (function_exists('logSystemActivity')) {
                logSystemActivity($_SESSION['user_id'], 'delete_campaign', "Deleted campaign: " . ($campaign['name'] ?? ('#' . $campaign_id)));
            }
            $_SESSION['success_message'] = "Campaign deleted successfully.";
        } else {
            $_SESSION['error_message'] = "Failed to delete campaign.";
        }

        header('Location: campaign_manager.php');
        break;

    case 'delete_field':
        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $field_id = (int)($_POST['field_id'] ?? 0);

        if (deleteCampaignField($field_id, $campaign_id)) {
            if (function_exists('logSystemActivity')) {
                logSystemActivity($_SESSION['user_id'], 'update_campaign', "Deleted field ID: $field_id from campaign ID: $campaign_id");
            }
            $_SESSION['success_message'] = "Field deleted successfully.";
        } else {
            $_SESSION['error_message'] = "Failed to delete field.";
        }
        header("Location: campaign_edit.php?id={$campaign_id}");
        break;

    case 'save_assignment_targets':
        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $user_ids = $_POST['assignment_user_id'] ?? [];
        $lead_targets = $_POST['lead_target'] ?? [];
        $targets = [];
        $selected_users = [];
        $total_targets = 0;

        if ($campaign_id <= 0 || !getCampaignById($campaign_id)) {
            $_SESSION['error_message'] = "Invalid campaign selected.";
            header('Location: campaign_manager.php');
            exit();
        }

        foreach ($user_ids as $index => $raw_user_id) {
            $user_id = (int)$raw_user_id;
            $lead_target = (int)($lead_targets[$index] ?? 0);

            if ($user_id <= 0 && $lead_target <= 0) {
                continue;
            }

            if ($user_id <= 0 || $lead_target <= 0) {
                $_SESSION['error_message'] = "Each lead assignment row must include a user and a target greater than zero.";
                header("Location: campaign_edit.php?id={$campaign_id}");
                exit();
            }

            if (in_array($user_id, $selected_users, true)) {
                $_SESSION['error_message'] = "Duplicate users are not allowed in lead assignment configuration.";
                header("Location: campaign_edit.php?id={$campaign_id}");
                exit();
            }

            $selected_users[] = $user_id;
            $total_targets += $lead_target;
            $targets[] = [
                'user_id' => $user_id,
                'lead_target' => $lead_target
            ];
        }

        if (!empty($targets) && $total_targets <= 0) {
            $_SESSION['error_message'] = "Total target leads must be greater than zero.";
            header("Location: campaign_edit.php?id={$campaign_id}");
            exit();
        }

        if (saveCampaignUserTargets($campaign_id, $targets)) {
            if (function_exists('logSystemActivity')) {
                $summary = empty($targets) ? 'Cleared lead assignment configuration' : ('Saved lead assignment configuration with total target ' . $total_targets);
                logSystemActivity($_SESSION['user_id'], 'update_campaign', $summary . " for campaign ID: $campaign_id");
            }
            $_SESSION['success_message'] = empty($targets)
                ? "Lead assignment configuration cleared. Future imports will remain unassigned unless configured again."
                : "Lead assignment configuration saved successfully.";
        } else {
            $_SESSION['error_message'] = "Failed to save lead assignment configuration.";
        }

        header("Location: campaign_edit.php?id={$campaign_id}");
        break;

    case 'assign_campaign_to_admin':
        if (($_SESSION['role'] ?? '') !== 'superadmin') {
            $_SESSION['error_message'] = "Only superadmin can assign campaigns to admins.";
            header('Location: superadmin_dashboard.php');
            exit();
        }

        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $target_admin_id = (int)($_POST['admin_user_id'] ?? 0);
        $campaign = $campaign_id > 0 ? getCampaignById($campaign_id) : null;
        $admin_user = $target_admin_id > 0 ? getUserById($target_admin_id) : null;

        if (!$campaign || !$admin_user || ($admin_user['role'] ?? '') !== 'admin') {
            $_SESSION['error_message'] = "Choose a valid campaign and admin.";
            header('Location: superadmin_dashboard.php#campaign-admin-allocation');
            exit();
        }

        if (assignCampaignToAdmin($campaign_id, $target_admin_id, (int)($_SESSION['user_id'] ?? 0))) {
            if (function_exists('logSystemActivity')) {
                logSystemActivity((int)$_SESSION['user_id'], 'assign_campaign_admin', "Assigned campaign #{$campaign_id} to admin #{$target_admin_id}");
            }
            addNotification(
                $target_admin_id,
                'Campaign Assigned',
                'Campaign "' . ($campaign['name'] ?? ('#' . $campaign_id)) . '" has been assigned to you.',
                'campaign_manager.php'
            );
            $_SESSION['success_message'] = 'Campaign assigned to admin successfully.';
        } else {
            $_SESSION['error_message'] = 'Failed to assign campaign to admin.';
        }

        header('Location: superadmin_dashboard.php#campaign-admin-allocation');
        break;

    case 'unassign_campaign_from_admin':
        if (($_SESSION['role'] ?? '') !== 'superadmin') {
            $_SESSION['error_message'] = "Only superadmin can remove campaign assignments from admins.";
            header('Location: superadmin_dashboard.php');
            exit();
        }

        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $target_admin_id = (int)($_POST['admin_user_id'] ?? 0);
        $campaign = $campaign_id > 0 ? getCampaignById($campaign_id) : null;
        $admin_user = $target_admin_id > 0 ? getUserById($target_admin_id) : null;

        if (!$campaign || !$admin_user || ($admin_user['role'] ?? '') !== 'admin') {
            $_SESSION['error_message'] = "Choose a valid campaign and admin.";
            header('Location: superadmin_dashboard.php#campaign-admin-allocation');
            exit();
        }

        if (unassignCampaignFromAdmin($campaign_id, $target_admin_id)) {
            if (function_exists('logSystemActivity')) {
                logSystemActivity((int)$_SESSION['user_id'], 'unassign_campaign_admin', "Removed campaign #{$campaign_id} from admin #{$target_admin_id}");
            }
            $_SESSION['success_message'] = 'Campaign removed from admin successfully.';
        } else {
            $_SESSION['error_message'] = 'Failed to remove campaign from admin.';
        }

        header('Location: superadmin_dashboard.php#campaign-admin-allocation');
        break;

    case 'assign_existing_leads':
        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $target_user_id = (int)($_POST['user_id'] ?? 0);
        $lead_count = !empty($_POST['lead_count']) ? (int)$_POST['lead_count'] : 0;

        if ($campaign_id <= 0 || $target_user_id <= 0) {
            $_SESSION['error_message'] = "Invalid campaign or user selected.";
            header("Location: campaign_edit.php?id={$campaign_id}");
            exit();
        }

        global $pdo, $conn, $db_type;
        $assigned_count = 0;
        $success = false;
        $newly_assigned_ids = [];

        try {
            // Get all lead IDs for this campaign
            $campaign_lead_ids = [];
            if ($db_type === 'pdo') {
                try {
                    $stmt = $pdo->prepare("SELECT id FROM leads WHERE campaign_id = ?");
                    $stmt->execute([$campaign_id]);
                    $res = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    if (is_array($res)) $campaign_lead_ids = array_merge($campaign_lead_ids, $res);
                } catch (\Throwable $e) {}

                try {
                    $stmt2 = $pdo->prepare("SELECT lead_id FROM lead_campaigns WHERE campaign_id = ?");
                    $stmt2->execute([$campaign_id]);
                    $res2 = $stmt2->fetchAll(PDO::FETCH_COLUMN);
                    if (is_array($res2)) $campaign_lead_ids = array_merge($campaign_lead_ids, $res2);
                } catch(\Throwable $e) {}
            } else {
                try {
                    $stmt = $conn->prepare("SELECT id FROM leads WHERE campaign_id = ?");
                    if ($stmt) {
                        $stmt->bind_param("i", $campaign_id);
                        $stmt->execute();
                        $res = $stmt->get_result();
                        while ($row = $res->fetch_assoc()) $campaign_lead_ids[] = $row['id'];
                    }
                } catch (\Throwable $e) {}

                try {
                    $stmt2 = $conn->prepare("SELECT lead_id FROM lead_campaigns WHERE campaign_id = ?");
                    if ($stmt2) {
                        $stmt2->bind_param("i", $campaign_id);
                        $stmt2->execute();
                        $res2 = $stmt2->get_result();
                        while ($row = $res2->fetch_assoc()) $campaign_lead_ids[] = $row['lead_id'];
                    }
                } catch(\Throwable $e) {}
            }

            $campaign_lead_ids = array_unique(array_map('intval', $campaign_lead_ids));
            $campaign_lead_ids = array_filter($campaign_lead_ids, function($id) { return $id > 0; });

            if (!empty($campaign_lead_ids)) {
                $leads_to_assign = [];
                $in_marks = implode(',', $campaign_lead_ids);
                if ($db_type === 'pdo') {
                    $assigned_already = [];
                    try {
                        $stmt = $pdo->prepare("SELECT lead_id FROM lead_assignments WHERE user_id = ? AND lead_id IN ($in_marks)");
                        $stmt->execute([$target_user_id]);
                        $res = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        if (is_array($res)) $assigned_already = array_merge($assigned_already, $res);
                    } catch(\Throwable $e) {}
                    
                    try {
                        $stmt = $pdo->prepare("SELECT id FROM leads WHERE assigned_to = ? AND id IN ($in_marks)");
                        $stmt->execute([$target_user_id]);
                        $fetched = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        if (is_array($fetched)) $assigned_already = array_merge($assigned_already, $fetched);
                    } catch(\Throwable $e) {}
                    $assigned_already = array_unique(array_map('intval', $assigned_already));
                    $leads_to_assign = array_diff($campaign_lead_ids, $assigned_already);
                } else {
                    $assigned_already = [];
                    try {
                        $stmt = $conn->prepare("SELECT lead_id FROM lead_assignments WHERE user_id = ? AND lead_id IN ($in_marks)");
                        if ($stmt) {
                            $stmt->bind_param("i", $target_user_id);
                            $stmt->execute();
                            $res = $stmt->get_result();
                            while ($row = $res->fetch_assoc()) $assigned_already[] = $row['lead_id'];
                        }
                    } catch(\Throwable $e) {}
                    
                    try {
                        $stmt = $conn->prepare("SELECT id FROM leads WHERE assigned_to = ? AND id IN ($in_marks)");
                        if ($stmt) {
                            $stmt->bind_param("i", $target_user_id);
                            $stmt->execute();
                            $res = $stmt->get_result();
                            while ($row = $res->fetch_assoc()) $assigned_already[] = $row['id'];
                        }
                    } catch(\Throwable $e) {}
                    $assigned_already = array_unique(array_map('intval', $assigned_already));
                    $leads_to_assign = array_diff($campaign_lead_ids, $assigned_already);
                }
                
                $leads_to_assign = array_values($leads_to_assign);
                if ($lead_count > 0 && count($leads_to_assign) > $lead_count) {
                    $leads_to_assign = array_slice($leads_to_assign, 0, $lead_count);
                }

                if (!empty($leads_to_assign)) {
                    $assigner_id = $_SESSION['user_id'];
                    $assign_in_marks = implode(',', $leads_to_assign);
                    if ($db_type === 'pdo') {
                        try {
                            $stmt = $pdo->prepare("INSERT IGNORE INTO lead_assignments (lead_id, user_id, assigned_by) VALUES (?, ?, ?)");
                            foreach ($leads_to_assign as $lid) $stmt->execute([$lid, $target_user_id, $assigner_id]);
                        } catch(\Throwable $e) {}
                        try {
                            $stmt = $pdo->prepare("UPDATE leads SET assigned_to = ? WHERE (assigned_to IS NULL OR assigned_to = 0) AND id IN ($assign_in_marks)");
                            $stmt->execute([$target_user_id]);
                        } catch(\Throwable $e) {}
                    } else {
                        try {
                            $stmt = $conn->prepare("INSERT IGNORE INTO lead_assignments (lead_id, user_id, assigned_by) VALUES (?, ?, ?)");
                            if ($stmt) {
                                foreach ($leads_to_assign as $lid) { 
                                    $stmt->bind_param("iii", $lid, $target_user_id, $assigner_id); 
                                    $stmt->execute(); 
                                }
                            }
                        } catch(\Throwable $e) {}
                        try {
                            $stmt = $conn->prepare("UPDATE leads SET assigned_to = ? WHERE (assigned_to IS NULL OR assigned_to = 0) AND id IN ($assign_in_marks)");
                            if ($stmt) { $stmt->bind_param("i", $target_user_id); $stmt->execute(); }
                        } catch(\Throwable $e) {}
                    }
                    $assigned_count = count($leads_to_assign);
                    $newly_assigned_ids = $leads_to_assign;
                }
                $success = true;
            } else {
                $success = true;
            }
        } catch (\Throwable $e) { $success = false; }

        if ($success && !empty($newly_assigned_ids) && $target_user_id != $_SESSION['user_id'] && function_exists('addNotification')) {
            addNotification($target_user_id, "Campaign Leads Assigned", "You have been assigned " . $assigned_count . " leads from a campaign.", "leads_advanced.php?campaign_id=" . $campaign_id);
        }

        if (!$success) {
            $_SESSION['error_message'] = "Failed to assign campaign leads to the selected user.";
        } elseif ($assigned_count === 0) {
            $_SESSION['success_message'] = "No additional campaign leads were available to assign to the selected user.";
        } else {
            $_SESSION['success_message'] = "Successfully assigned " . $assigned_count . " leads to the selected user.";
        }
        header("Location: campaign_edit.php?id={$campaign_id}");
        break;

    case 'assign_lead_ranges':
        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $range_user_ids = $_POST['range_user_id'] ?? [];
        $range_starts = $_POST['range_start'] ?? [];
        $range_ends = $_POST['range_end'] ?? [];

        if ($campaign_id <= 0) {
            $_SESSION['error_message'] = "Invalid campaign selected.";
            header("Location: campaign_edit.php?id={$campaign_id}");
            exit();
        }

        $ranges = [];
        $occupied_rows = [];
        foreach ($range_user_ids as $index => $raw_user_id) {
            $target_user_id = (int)$raw_user_id;
            $start_row = (int)($range_starts[$index] ?? 0);
            $end_row = (int)($range_ends[$index] ?? 0);

            if ($target_user_id <= 0 && $start_row <= 0 && $end_row <= 0) {
                continue;
            }

            if ($target_user_id <= 0 || $start_row <= 0 || $end_row <= 0 || $end_row < $start_row) {
                $_SESSION['error_message'] = "Each range row needs a user, a valid start row, and an end row greater than or equal to the start row.";
                header("Location: campaign_edit.php?id={$campaign_id}");
                exit();
            }

            for ($row_number = $start_row; $row_number <= $end_row; $row_number++) {
                if (isset($occupied_rows[$row_number])) {
                    $_SESSION['error_message'] = "Lead row ranges cannot overlap. Row {$row_number} is repeated.";
                    header("Location: campaign_edit.php?id={$campaign_id}");
                    exit();
                }
                $occupied_rows[$row_number] = true;
            }

            $ranges[] = [
                'user_id' => $target_user_id,
                'start_row' => $start_row,
                'end_row' => $end_row
            ];
        }

        if (empty($ranges)) {
            $_SESSION['error_message'] = "Add at least one lead range to transfer.";
            header("Location: campaign_edit.php?id={$campaign_id}");
            exit();
        }

        $ordered_lead_ids = getOrderedLeadIdsByCampaign($campaign_id);
        if (empty($ordered_lead_ids)) {
            $_SESSION['error_message'] = "No leads found in this campaign.";
            header("Location: campaign_edit.php?id={$campaign_id}");
            exit();
        }

        $total_rows = count($ordered_lead_ids);
        $assignment_counts = [];
        $success = true;

        foreach ($ranges as $range) {
            if ($range['start_row'] > $total_rows) {
                $_SESSION['error_message'] = "Start row {$range['start_row']} is outside this campaign. Total rows: {$total_rows}.";
                $success = false;
                break;
            }

            $slice_start = $range['start_row'] - 1;
            $slice_length = $range['end_row'] - $range['start_row'] + 1;
            $lead_ids_for_range = array_slice($ordered_lead_ids, $slice_start, $slice_length);

            if (empty($lead_ids_for_range)) {
                continue;
            }

            foreach ($lead_ids_for_range as $lead_id) {
                if (!updateLeadAssignee((int)$lead_id, (int)$range['user_id'], $_SESSION['user_id'], 'manual')) {
                    $success = false;
                    $_SESSION['error_message'] = "Failed to transfer one or more leads for the selected ranges.";
                    break 2;
                }
                $assignment_counts[(int)$range['user_id']] = ($assignment_counts[(int)$range['user_id']] ?? 0) + 1;
            }
        }

        if ($success) {
            foreach ($assignment_counts as $target_user_id => $assigned_count) {
                if ($target_user_id !== (int)$_SESSION['user_id'] && function_exists('addNotification')) {
                    addNotification(
                        $target_user_id,
                        'Campaign Leads Reassigned',
                        'You have received ' . $assigned_count . ' leads from campaign #' . $campaign_id . '.',
                        'leads_user.php'
                    );
                }
            }

            $_SESSION['success_message'] = "Lead ranges transferred successfully using campaign row order (1 to {$total_rows}).";
        }

        header("Location: campaign_edit.php?id={$campaign_id}");
        break;

    case 'unassign_existing_leads':
        $campaign_id = (int)($_POST['campaign_id'] ?? 0);
        $target_user_id = (int)($_POST['user_id'] ?? 0);
        $lead_count = !empty($_POST['lead_count']) ? (int)$_POST['lead_count'] : 0;

        if ($campaign_id <= 0 || $target_user_id <= 0) {
            $_SESSION['error_message'] = "Invalid campaign or user selected.";
            header("Location: campaign_edit.php?id={$campaign_id}");
            exit();
        }

        global $pdo, $conn, $db_type;
        $unassigned_count = 0;
        $success = false;

        try {
            $campaign_lead_ids = [];
            if ($db_type === 'pdo') {
                try {
                    $stmt = $pdo->prepare("SELECT id FROM leads WHERE campaign_id = ?");
                    $stmt->execute([$campaign_id]);
                    $res = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    if (is_array($res)) $campaign_lead_ids = array_merge($campaign_lead_ids, $res);
                } catch(\Throwable $e) {}

                try {
                    $stmt2 = $pdo->prepare("SELECT lead_id FROM lead_campaigns WHERE campaign_id = ?");
                    $stmt2->execute([$campaign_id]);
                    $res2 = $stmt2->fetchAll(PDO::FETCH_COLUMN);
                    if (is_array($res2)) $campaign_lead_ids = array_merge($campaign_lead_ids, $res2);
                } catch(\Throwable $e) {}
            } else {
                try {
                    $stmt = $conn->prepare("SELECT id FROM leads WHERE campaign_id = ?");
                    if ($stmt) { $stmt->bind_param("i", $campaign_id); $stmt->execute(); $res = $stmt->get_result(); while ($row = $res->fetch_assoc()) $campaign_lead_ids[] = $row['id']; }
                } catch(\Throwable $e) {}

                try {
                    $stmt2 = $conn->prepare("SELECT lead_id FROM lead_campaigns WHERE campaign_id = ?");
                    if ($stmt2) { $stmt2->bind_param("i", $campaign_id); $stmt2->execute(); $res2 = $stmt2->get_result(); while ($row = $res2->fetch_assoc()) $campaign_lead_ids[] = $row['lead_id']; }
                } catch(\Throwable $e) {}
            }

            $campaign_lead_ids = array_unique(array_map('intval', $campaign_lead_ids));
            $campaign_lead_ids = array_filter($campaign_lead_ids, function($id) { return $id > 0; });

            if (!empty($campaign_lead_ids)) {
                $leads_to_unassign = [];
                $in_marks = implode(',', $campaign_lead_ids);
                
                if ($db_type === 'pdo') {
                    try {
                        $stmt = $pdo->prepare("SELECT lead_id FROM lead_assignments WHERE user_id = ? AND lead_id IN ($in_marks)");
                        $stmt->execute([$target_user_id]);
                        $res = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        if (is_array($res)) $leads_to_unassign = array_merge($leads_to_unassign, $res);
                    } catch(\Throwable $e) {}
                    
                    try {
                        $stmt = $pdo->prepare("SELECT id FROM leads WHERE assigned_to = ? AND id IN ($in_marks)");
                        $stmt->execute([$target_user_id]);
                        $fetched = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        if (is_array($fetched)) $leads_to_unassign = array_merge($leads_to_unassign, $fetched);
                    } catch(\Throwable $e) {}
                } else {
                    try {
                        $stmt = $conn->prepare("SELECT lead_id FROM lead_assignments WHERE user_id = ? AND lead_id IN ($in_marks)");
                        if ($stmt) { $stmt->bind_param("i", $target_user_id); $stmt->execute(); $res = $stmt->get_result(); while ($row = $res->fetch_assoc()) $leads_to_unassign[] = $row['lead_id']; }
                    } catch(\Throwable $e) {}
                    
                    try {
                        $stmt = $conn->prepare("SELECT id FROM leads WHERE assigned_to = ? AND id IN ($in_marks)");
                        if ($stmt) { $stmt->bind_param("i", $target_user_id); $stmt->execute(); $res = $stmt->get_result(); while ($row = $res->fetch_assoc()) $leads_to_unassign[] = $row['id']; }
                    } catch(\Throwable $e) {}
                }
                
                $leads_to_unassign = array_unique(array_map('intval', $leads_to_unassign));
                $leads_to_unassign = array_filter($leads_to_unassign, function($id) { return $id > 0; });
                $leads_to_unassign = array_values($leads_to_unassign);
                
                if ($lead_count > 0 && count($leads_to_unassign) > $lead_count) {
                    $leads_to_unassign = array_slice($leads_to_unassign, 0, $lead_count);
                }

                if (!empty($leads_to_unassign)) {
                    $unassign_in_marks = implode(',', $leads_to_unassign);
                    if ($db_type === 'pdo') {
                        try {
                            $stmt = $pdo->prepare("DELETE FROM lead_assignments WHERE user_id = ? AND lead_id IN ($unassign_in_marks)");
                            $stmt->execute([$target_user_id]);
                        } catch(\Throwable $e) {}
                        
                        try {
                            $stmt = $pdo->prepare("UPDATE leads SET assigned_to = NULL WHERE assigned_to = ? AND id IN ($unassign_in_marks)");
                            $stmt->execute([$target_user_id]);
                        } catch(\Throwable $e) {
                            try {
                                $stmt = $pdo->prepare("UPDATE leads SET assigned_to = 0 WHERE assigned_to = ? AND id IN ($unassign_in_marks)");
                                $stmt->execute([$target_user_id]);
                            } catch(\Throwable $e2) {}
                        }
                    } else {
                        try {
                            $stmt = $conn->prepare("DELETE FROM lead_assignments WHERE user_id = ? AND lead_id IN ($unassign_in_marks)");
                            if ($stmt) { $stmt->bind_param("i", $target_user_id); $stmt->execute(); }
                        } catch(\Throwable $e) {}
                        
                        $update_success = false;
                        try {
                            $stmt = $conn->prepare("UPDATE leads SET assigned_to = NULL WHERE assigned_to = ? AND id IN ($unassign_in_marks)");
                            if ($stmt) { 
                                $stmt->bind_param("i", $target_user_id); 
                                $update_success = $stmt->execute(); 
                            }
                        } catch(\Throwable $e) {}

                        if (!$update_success) {
                            try {
                                $stmt = $conn->prepare("UPDATE leads SET assigned_to = 0 WHERE assigned_to = ? AND id IN ($unassign_in_marks)");
                                if ($stmt) { 
                                    $stmt->bind_param("i", $target_user_id); 
                                    $stmt->execute(); 
                                }
                            } catch(\Throwable $e2) {}
                        }
                    }
                    $unassigned_count = count($leads_to_unassign);
                }
                $success = true;
            } else {
                $success = true; 
            }
        } catch (\Throwable $e) { $success = false; }

        if (!$success) {
            $_SESSION['error_message'] = "Failed to revoke access to campaign leads for the selected user.";
        } elseif ($unassigned_count === 0) {
            $_SESSION['success_message'] = "No campaign leads were assigned to this user.";
        } else {
            $_SESSION['success_message'] = "Successfully revoked access for " . $unassigned_count . " campaign leads from the selected user.";
        }

        header("Location: campaign_edit.php?id={$campaign_id}");
        break;

    default:
        $_SESSION['error_message'] = "Invalid action.";
        header('Location: campaign_manager.php');
        break;
}

exit();
