<?php
session_start();
require_once 'db.php';
require_role(['admin', 'superadmin']);

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: campaign_manager.php');
    exit();
}

$campaign_id = (int)$_GET['id'];
$campaign = getCampaignById($campaign_id);

if (!$campaign) {
    $_SESSION['error_message'] = "Campaign not found.";
    header('Location: campaign_manager.php');
    exit();
}

if (($_SESSION['role'] ?? '') === 'admin') {
    $allowed_campaign_ids = getCampaignIdsAssignedToUser((int)($_SESSION['user_id'] ?? 0), 'admin');
    if (!in_array($campaign_id, $allowed_campaign_ids, true)) {
        $_SESSION['error_message'] = "You can only manage campaigns assigned to you by the superadmin.";
        header('Location: campaign_manager.php');
        exit();
    }
}

$fields = getCampaignFields($campaign_id);
$all_users = array_values(array_filter(getAllUsers(), function ($user) {
    return ($user['status'] ?? 'active') === 'active';
}));
$assignment_targets = getCampaignUserTargets($campaign_id);
$assignment_overview = getCampaignAssignmentOverview($campaign_id);
$flash_success_message = $_SESSION['success_message'] ?? '';
$flash_error_message = $_SESSION['error_message'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Campaign: <?php echo htmlspecialchars($campaign['name']); ?> - Infinite Vision CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">
    <style>
        .assignment-row .select2-container {
            width: 100% !important;
        }

        .toast-container {
            z-index: 1095;
        }
    </style>
</head>
<body>

<?php
if (($_SESSION['role'] ?? '') === 'admin') {
    include 'components/admin_sidebar.php';
} else {
    include 'components/superadmin_sidebar.php';
}
?>

<div class="container-fluid">
    <div class="row">
        <main class="col-12 px-md-4 pt-3">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <div>
                    <h1 class="h2">Edit Campaign</h1>
                    <h3 class="h5 text-muted"><?php echo htmlspecialchars($campaign['name']); ?></h3>
                </div>
                 <a href="campaign_manager.php" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Back to All Campaigns
                </a>
            </div>

            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="alert alert-success" role="alert">
                    <?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?>
                </div>
            <?php endif; ?>
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="alert alert-danger" role="alert">
                    <?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?>
                </div>
            <?php endif; ?>

            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-sliders-h"></i> Campaign Settings
                </div>
                <div class="card-body">
                    <form action="campaign_actions.php" method="POST" class="row g-3 align-items-end">
                        <input type="hidden" name="action" value="update_campaign">
                        <input type="hidden" name="campaign_id" value="<?php echo $campaign_id; ?>">
                        <div class="col-lg-6">
                            <label class="form-label">Campaign Name</label>
                            <input type="text" class="form-control" name="campaign_name" value="<?php echo htmlspecialchars($campaign['name']); ?>" required>
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status">
                                <option value="active" <?php echo (($campaign['status'] ?? 'active') === 'active') ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo (($campaign['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                        <div class="col-lg-3 d-flex gap-2">
                            <button type="submit" class="btn btn-primary flex-grow-1">
                                <i class="fas fa-save"></i> Save
                            </button>
                            <a href="leads_advanced.php?campaign_id=<?php echo $campaign_id; ?>" class="btn btn-outline-info">
                                <i class="fas fa-list"></i> Leads
                            </a>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Define Custom Fields -->
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-list-alt"></i> Define Custom Input Fields for this Campaign
                </div>
                <div class="card-body">
                    <p>These fields will become the columns in your Excel/CSV import file. Standard fields like `name`, `email`, and `phone` are always included.</p>
                    
                    <!-- List existing fields -->
                    <h5>Current Custom Fields:</h5>
                    <?php if (empty($fields)): ?>
                        <p class="text-muted">No custom fields defined yet.</p>
                    <?php else: ?>
                        <ul class="list-group mb-3">
                            <?php foreach ($fields as $field): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                    <span>
                                        <strong><?php echo htmlspecialchars($field['field_name']); ?></strong>
                                        <small class="text-muted">(Type: <?php echo $field['field_type']; ?>, Key: `<?php echo $field['field_key']; ?>`)</small>
                                    </span>
                                    <form action="campaign_actions.php" method="POST" class="d-inline">
                                        <input type="hidden" name="action" value="delete_field">
                                        <input type="hidden" name="field_id" value="<?php echo $field['id']; ?>">
                                        <input type="hidden" name="campaign_id" value="<?php echo $campaign_id; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this field?');">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <!-- Add new field form -->
                    <hr>
                    <h5>Add New Field:</h5>
                    <form action="campaign_actions.php" method="POST" class="row g-3 align-items-end">
                        <input type="hidden" name="action" value="add_field">
                        <input type="hidden" name="campaign_id" value="<?php echo $campaign_id; ?>">
                        <div class="col-md-6">
                            <label for="fieldName" class="form-label">Field Name</label>
                            <input type="text" class="form-control" id="fieldName" name="field_name" placeholder="e.g., Ad Source" required>
                        </div>
                        <div class="col-md-4">
                            <label for="fieldType" class="form-label">Field Type</label>
                            <select id="fieldType" name="field_type" class="form-select">
                                <option value="text" selected>Text</option>
                                <option value="number">Number</option>
                                <option value="date">Date</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary w-100">Add Field</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-user-check"></i> Lead Assignment Configuration
                </div>
                <div class="card-body">
                    <p class="mb-3">Assignment is optional. Configure sequential campaign import assignment by user target. If this section is left empty, imported leads remain unassigned.</p>

                    <form action="campaign_actions.php" method="POST" id="leadAssignmentConfigForm">
                        <input type="hidden" name="action" value="save_assignment_targets">
                        <input type="hidden" name="campaign_id" value="<?php echo $campaign_id; ?>">

                        <div class="table-responsive">
                            <table class="table table-bordered align-middle" id="assignmentConfigTable">
                                <thead class="table-light">
                                    <tr>
                                        <th style="min-width: 280px;">User Dropdown</th>
                                        <th style="min-width: 180px;">Target Leads Input</th>
                                        <th style="width: 100px;">Remove</th>
                                    </tr>
                                </thead>
                                <tbody id="assignmentRows">
                                    <?php if (empty($assignment_targets)): ?>
                                        <tr class="assignment-row">
                                            <td>
                                                <select class="form-select assignment-user-select" name="assignment_user_id[]">
                                                    <option value="">Select user...</option>
                                                    <?php foreach ($all_users as $user): ?>
                                                        <option value="<?php echo (int)$user['id']; ?>">
                                                            <?php echo htmlspecialchars(($user['full_name'] ?: $user['username']) . ' (' . ucfirst($user['role']) . ')'); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td>
                                                <input type="number" class="form-control assignment-target-input" name="lead_target[]" min="1" placeholder="e.g. 50">
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-outline-danger remove-assignment-row">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($assignment_targets as $target): ?>
                                            <tr class="assignment-row">
                                                <td>
                                                    <select class="form-select assignment-user-select" name="assignment_user_id[]">
                                                        <option value="">Select user...</option>
                                                        <?php foreach ($all_users as $user): ?>
                                                            <option value="<?php echo (int)$user['id']; ?>" <?php echo ((int)$target['user_id'] === (int)$user['id']) ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars(($user['full_name'] ?: $user['username']) . ' (' . ucfirst($user['role']) . ')'); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </td>
                                                <td>
                                                    <input type="number" class="form-control assignment-target-input" name="lead_target[]" min="1" value="<?php echo (int)$target['lead_target']; ?>" placeholder="e.g. 50">
                                                </td>
                                                <td class="text-center">
                                                    <button type="button" class="btn btn-outline-danger remove-assignment-row">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-primary" id="addAssignmentRow">
                                <i class="fas fa-plus"></i> Add Row
                            </button>
                            <div class="text-end">
                                <div class="small text-muted">Total configured target leads</div>
                                <div class="fw-bold" id="assignmentTargetTotal">0</div>
                            </div>
                        </div>

                        <div class="alert alert-danger mt-3 d-none" id="assignmentValidationMessage"></div>

                        <div class="mt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Save Lead Assignment Configuration
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Manage Existing Leads Access Section -->
            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-users-cog"></i> Manage Access to Existing Leads
                </div>
                <div class="card-body">
                    <p>Grant or revoke access to all leads currently existing in this campaign for a specific user.</p>
                    <div class="mb-4">
                        <h6 class="fw-bold mb-3">Currently Assigned Users</h6>
                        <?php if (empty($assignment_overview)): ?>
                            <div class="text-muted">No users are currently assigned leads in this campaign.</div>
                        <?php else: ?>
                            <div class="row g-3">
                                <?php foreach ($assignment_overview as $assigned_user): ?>
                                    <div class="col-md-4">
                                        <div class="border rounded p-3 h-100 bg-light">
                                            <div class="fw-bold"><?php echo htmlspecialchars(($assigned_user['full_name'] ?: $assigned_user['username'])); ?></div>
                                            <div class="small text-muted mb-2"><?php echo htmlspecialchars(ucfirst($assigned_user['role'])); ?></div>
                                            <span class="badge bg-primary"><?php echo (int)$assigned_user['assigned_lead_count']; ?> leads assigned</span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="row g-4">
                        <div class="col-md-6 border-end border-md-0 pb-3 pb-md-0">
                            <h6 class="fw-bold text-primary mb-3">Grant Access</h6>
                            <form action="campaign_actions.php" method="POST" class="d-flex flex-column gap-3">
                                <input type="hidden" name="action" value="assign_existing_leads">
                                <input type="hidden" name="campaign_id" value="<?php echo $campaign_id; ?>">
                                <select name="user_id" class="form-select" required>
                                    <option value="">Choose a user...</option>
                                    <?php foreach ($all_users as $user): ?><option value="<?php echo (int)$user['id']; ?>"><?php echo htmlspecialchars(($user['full_name'] ?: $user['username']) . ' (' . ucfirst($user['role']) . ')'); ?></option><?php endforeach; ?>
                                </select>
                                <input type="number" name="lead_count" class="form-control" placeholder="No. of leads (leave empty for ALL)" min="1">
                                <button type="submit" class="btn btn-primary" onclick="return confirm('This will assign leads in this campaign to the selected user. Continue?');"><i class="fas fa-user-plus me-2"></i>Assign Leads</button>
                            </form>
                        </div>
                        <div class="col-md-6">
                            <h6 class="fw-bold text-danger mb-3">Revoke Access</h6>
                            <form action="campaign_actions.php" method="POST" class="d-flex flex-column gap-3">
                                <input type="hidden" name="action" value="unassign_existing_leads">
                                <input type="hidden" name="campaign_id" value="<?php echo $campaign_id; ?>">
                                <select name="user_id" class="form-select" required>
                                    <option value="">Choose a user...</option>
                                    <?php foreach ($all_users as $user): ?><option value="<?php echo (int)$user['id']; ?>"><?php echo htmlspecialchars(($user['full_name'] ?: $user['username']) . ' (' . ucfirst($user['role']) . ')'); ?></option><?php endforeach; ?>
                                </select>
                                <input type="number" name="lead_count" class="form-control" placeholder="No. of leads (leave empty for ALL)" min="1">
                                <button type="submit" class="btn btn-outline-danger" onclick="return confirm('This will REMOVE access to leads in this campaign for the selected user. Continue?');"><i class="fas fa-user-minus me-2"></i>Unassign Leads</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <i class="fas fa-random"></i> Transfer Leads By Range
                </div>
                <div class="card-body">
                    <p class="mb-3">Split the same campaign between multiple users by row range. Example: rows 4 to 50 to one user, rows 60 to 100 to another. Row positions follow this campaign's lead order from oldest to newest.</p>
                    <form action="campaign_actions.php" method="POST" id="leadRangeAssignmentForm">
                        <input type="hidden" name="action" value="assign_lead_ranges">
                        <input type="hidden" name="campaign_id" value="<?php echo $campaign_id; ?>">

                        <div class="table-responsive">
                            <table class="table table-bordered align-middle" id="leadRangeTable">
                                <thead class="table-light">
                                    <tr>
                                        <th style="min-width: 280px;">User</th>
                                        <th style="width: 170px;">Start Row</th>
                                        <th style="width: 170px;">End Row</th>
                                        <th style="width: 100px;">Remove</th>
                                    </tr>
                                </thead>
                                <tbody id="leadRangeRows">
                                    <tr class="lead-range-row">
                                        <td>
                                            <select class="form-select lead-range-user-select" name="range_user_id[]">
                                                <option value="">Select user...</option>
                                                <?php foreach ($all_users as $user): ?>
                                                    <option value="<?php echo (int)$user['id']; ?>">
                                                        <?php echo htmlspecialchars(($user['full_name'] ?: $user['username']) . ' (' . ucfirst($user['role']) . ')'); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="number" class="form-control lead-range-start-input" name="range_start[]" min="1" placeholder="e.g. 4">
                                        </td>
                                        <td>
                                            <input type="number" class="form-control lead-range-end-input" name="range_end[]" min="1" placeholder="e.g. 50">
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-outline-danger remove-lead-range-row">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <button type="button" class="btn btn-outline-primary" id="addLeadRangeRow">
                                <i class="fas fa-plus"></i> Add Range
                            </button>
                            <div class="small text-muted">Ranges are 1-based and inclusive.</div>
                        </div>

                        <div class="alert alert-danger mt-3 d-none" id="leadRangeValidationMessage"></div>

                        <div class="mt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-share"></i> Transfer Lead Ranges
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Import Leads Section (Placeholder for Phase 2) -->
            <div class="card">
                <div class="card-header">
                    <i class="fas fa-upload"></i> Import Leads for this Campaign
                </div>
                <div class="card-body">
                    <p>Import CSV, TXT, TSV, TAB, PSV, XLS, or XLSX leads for this campaign. The next step shows the top row, preview data, field mapping, and upload-time user assignment.</p>
                    <a href="campaign_import_upload.php?campaign_id=<?php echo $campaign_id; ?>" class="btn btn-success">
                        <i class="fas fa-upload"></i> Import Leads Now
                    </a>
                </div>
            </div>

        </main>
    </div>
</div>

<?php include 'components/import_modal.php'; ?>

<div class="toast-container position-fixed top-0 end-0 p-3">
    <div id="campaignActionToast" class="toast align-items-center text-bg-success border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body" id="campaignActionToastMessage">Action completed.</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    function showCampaignToast(message, type) {
        const toastEl = document.getElementById('campaignActionToast');
        const toastMessage = document.getElementById('campaignActionToastMessage');
        if (!toastEl || !toastMessage || !message) {
            return;
        }

        toastMessage.textContent = message;
        toastEl.className = 'toast align-items-center border-0 text-bg-' + (type === 'error' ? 'danger' : 'success');
        bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 4000 }).show();
    }

    function preselectCampaign(campaignId) {
        // When the import modal is opened from this page, pre-select the current campaign.
        const campaignSelect = document.getElementById('campaign_id');
        if (campaignSelect) {
            campaignSelect.value = campaignId;
        }
    }

    const userOptionsHtml = <?php echo json_encode(trim(preg_replace('/\s+/', ' ', implode('', array_map(function ($user) {
        $label = htmlspecialchars(($user['full_name'] ?: $user['username']) . ' (' . ucfirst($user['role']) . ')', ENT_QUOTES);
        return '<option value="' . (int)$user['id'] . '">' . $label . '</option>';
    }, $all_users))))); ?>;

    function createAssignmentRow() {
        return `
            <tr class="assignment-row">
                <td>
                    <select class="form-select assignment-user-select" name="assignment_user_id[]">
                        <option value="">Select user...</option>
                        ${userOptionsHtml}
                    </select>
                </td>
                <td>
                    <input type="number" class="form-control assignment-target-input" name="lead_target[]" min="1" placeholder="e.g. 50">
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-outline-danger remove-assignment-row">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
    }

    function createLeadRangeRow() {
        return `
            <tr class="lead-range-row">
                <td>
                    <select class="form-select lead-range-user-select" name="range_user_id[]">
                        <option value="">Select user...</option>
                        ${userOptionsHtml}
                    </select>
                </td>
                <td>
                    <input type="number" class="form-control lead-range-start-input" name="range_start[]" min="1" placeholder="e.g. 4">
                </td>
                <td>
                    <input type="number" class="form-control lead-range-end-input" name="range_end[]" min="1" placeholder="e.g. 50">
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-outline-danger remove-lead-range-row">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;
    }

    function initializeAssignmentSelect(context) {
        $(context).find('.assignment-user-select, .lead-range-user-select').select2({
            theme: 'bootstrap-5',
            width: '100%',
            placeholder: 'Select user...'
        });
    }

    function getSelectedAssignmentUsers() {
        const selected = [];
        document.querySelectorAll('.assignment-user-select').forEach((select) => {
            if (select.value) {
                selected.push(select.value);
            }
        });
        return selected;
    }

    function refreshDuplicateUserState() {
        const selectedUsers = getSelectedAssignmentUsers();
        document.querySelectorAll('.assignment-user-select').forEach((select) => {
            const currentValue = select.value;
            Array.from(select.options).forEach((option) => {
                if (!option.value) {
                    option.disabled = false;
                    return;
                }
                option.disabled = option.value !== currentValue && selectedUsers.includes(option.value);
            });
            $(select).trigger('change.select2');
        });
    }

    function updateAssignmentTargetTotal() {
        let total = 0;
        document.querySelectorAll('.assignment-target-input').forEach((input) => {
            total += parseInt(input.value || '0', 10);
        });
        document.getElementById('assignmentTargetTotal').textContent = total;
    }

    function setAssignmentValidation(message) {
        const box = document.getElementById('assignmentValidationMessage');
        if (!message) {
            box.classList.add('d-none');
            box.textContent = '';
            return;
        }
        box.textContent = message;
        box.classList.remove('d-none');
    }

    function validateAssignmentConfig() {
        const rows = Array.from(document.querySelectorAll('#assignmentRows .assignment-row'));
        let total = 0;
        const selectedUsers = new Set();
        let hasConfiguredRow = false;

        for (const row of rows) {
            const user = row.querySelector('.assignment-user-select').value;
            const targetValue = row.querySelector('.assignment-target-input').value;
            const target = parseInt(targetValue || '0', 10);

            if (!user && !targetValue) {
                continue;
            }

            hasConfiguredRow = true;

            if (!user || !targetValue || target <= 0) {
                return 'Each assignment row requires a user and a target greater than zero.';
            }

            if (selectedUsers.has(user)) {
                return 'Duplicate users are not allowed in lead assignment configuration.';
            }

            selectedUsers.add(user);
            total += target;
        }

        if (hasConfiguredRow && total <= 0) {
            return 'Total target leads must be greater than zero.';
        }

        return '';
    }

    function validateLeadRangeConfig() {
        const rows = Array.from(document.querySelectorAll('#leadRangeRows .lead-range-row'));
        const occupiedRows = new Set();

        for (const row of rows) {
            const user = row.querySelector('.lead-range-user-select').value;
            const startValue = row.querySelector('.lead-range-start-input').value;
            const endValue = row.querySelector('.lead-range-end-input').value;
            const start = parseInt(startValue || '0', 10);
            const end = parseInt(endValue || '0', 10);

            if (!user && !startValue && !endValue) {
                continue;
            }

            if (!user || start <= 0 || end <= 0 || end < start) {
                return 'Each range needs a user, a valid start row, and an end row greater than or equal to the start row.';
            }

            for (let i = start; i <= end; i++) {
                if (occupiedRows.has(i)) {
                    return 'Lead row ranges cannot overlap. Row ' + i + ' is repeated.';
                }
                occupiedRows.add(i);
            }
        }

        return occupiedRows.size === 0 ? 'Add at least one lead range to transfer.' : '';
    }

    $(function () {
        initializeAssignmentSelect(document);
        refreshDuplicateUserState();
        updateAssignmentTargetTotal();

        <?php if ($flash_success_message !== ''): ?>
        showCampaignToast(<?php echo json_encode($flash_success_message); ?>, 'success');
        <?php endif; ?>

        <?php if ($flash_error_message !== ''): ?>
        showCampaignToast(<?php echo json_encode($flash_error_message); ?>, 'error');
        <?php endif; ?>

        $('#addAssignmentRow').on('click', function () {
            $('#assignmentRows').append(createAssignmentRow());
            const newRow = $('#assignmentRows .assignment-row').last();
            initializeAssignmentSelect(newRow);
            refreshDuplicateUserState();
        });

        $('#addLeadRangeRow').on('click', function () {
            $('#leadRangeRows').append(createLeadRangeRow());
            const newRow = $('#leadRangeRows .lead-range-row').last();
            initializeAssignmentSelect(newRow);
        });

        $(document).on('change', '.assignment-user-select', function () {
            refreshDuplicateUserState();
            setAssignmentValidation('');
        });

        $(document).on('input', '.assignment-target-input', function () {
            updateAssignmentTargetTotal();
            setAssignmentValidation('');
        });

        $(document).on('click', '.remove-assignment-row', function () {
            if ($('#assignmentRows .assignment-row').length === 1) {
                $(this).closest('tr').find('.assignment-user-select').val('').trigger('change');
                $(this).closest('tr').find('.assignment-target-input').val('');
            } else {
                $(this).closest('tr').remove();
            }
            refreshDuplicateUserState();
            updateAssignmentTargetTotal();
            setAssignmentValidation('');
        });

        $(document).on('click', '.remove-lead-range-row', function () {
            if ($('#leadRangeRows .lead-range-row').length === 1) {
                $(this).closest('tr').find('.lead-range-user-select').val('').trigger('change');
                $(this).closest('tr').find('.lead-range-start-input, .lead-range-end-input').val('');
            } else {
                $(this).closest('tr').remove();
            }
            $('#leadRangeValidationMessage').addClass('d-none').text('');
        });

        $('#leadAssignmentConfigForm').on('submit', function (event) {
            updateAssignmentTargetTotal();
            const validationMessage = validateAssignmentConfig();
            if (validationMessage) {
                event.preventDefault();
                setAssignmentValidation(validationMessage);
            }
        });

        $('#leadRangeAssignmentForm').on('submit', function (event) {
            const validationMessage = validateLeadRangeConfig();
            if (validationMessage) {
                event.preventDefault();
                $('#leadRangeValidationMessage').removeClass('d-none').text(validationMessage);
            } else {
                $('#leadRangeValidationMessage').addClass('d-none').text('');
            }
        });
    });
</script>
</body>
</html>
