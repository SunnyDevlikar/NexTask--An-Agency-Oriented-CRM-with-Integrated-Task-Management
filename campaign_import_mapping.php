<?php
session_start();
require_once 'db.php';
require_role(['admin', 'superadmin']);

$campaign_id = isset($_GET['campaign_id']) ? (int)$_GET['campaign_id'] : 0;
$filename = isset($_GET['file']) ? $_GET['file'] : '';
$filepath = __DIR__ . '/uploads/imports/' . basename($filename);

if (!$campaign_id || !file_exists($filepath)) {
    $_SESSION['error_message'] = "File not found or invalid campaign.";
    header('Location: campaign_manager.php');
    exit;
}

$campaign = getCampaignById($campaign_id);

function detectImportDelimiter($filepath) {
    $sample = @file($filepath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $line = $sample[0] ?? '';
    $candidates = ["," , "\t", "|", ";"];
    $best = ",";
    $bestCount = -1;

    foreach ($candidates as $candidate) {
        $count = substr_count($line, $candidate);
        if ($count > $bestCount) {
            $best = $candidate;
            $bestCount = $count;
        }
    }

    return $best;
}

function readImportPreview($filepath, $ext, $limit = 5) {
    $headers = [];
    $preview_rows = [];

    if (in_array($ext, ['csv', 'txt', 'tsv', 'tab', 'psv'], true)) {
        $delimiter = detectImportDelimiter($filepath);
        if (($handle = fopen($filepath, "r")) !== false) {
            $headers = fgetcsv($handle, 0, $delimiter) ?: [];
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false && count($preview_rows) < $limit) {
                $preview_rows[] = $row;
            }
            fclose($handle);
        }
    } elseif ($ext === 'xlsx' || $ext === 'xls') {
        require_once 'lib/SimpleXLSX.php';
        if ($xlsx = SimpleXLSX::parse($filepath)) {
            $rows = $xlsx->rows();
            $headers = $rows[0] ?? [];
            $preview_rows = array_slice($rows, 1, $limit);
        }
    }

    return [$headers, $preview_rows];
}

[$headers, $preview_rows] = readImportPreview($filepath, strtolower(pathinfo($filepath, PATHINFO_EXTENSION)));
$all_users = array_values(array_filter(getAllUsers(), function ($user) {
    return ($user['status'] ?? 'active') === 'active';
}));

if (empty($headers)) {
    $_SESSION['error_message'] = "Could not read headers from file.";
    header("Location: campaign_import_upload.php?campaign_id=$campaign_id");
    exit;
}

// Get CRM Fields
$crm_fields = [
    'name' => 'Full Name',
    'email' => 'Email',
    'phone' => 'Phone',
    'company' => 'Company',
    'service' => 'Service',
    'status' => 'Status',
    'source' => 'Source',
    'priority' => 'Priority',
    'notes' => 'Notes',
    'estimated_value' => 'Estimated Value'
];

// Get Dynamic Fields
$custom_fields = getCampaignFields($campaign_id);
foreach ($custom_fields as $field) {
    $crm_fields['custom_' . $field['id']] = $field['field_name'] . ' (Custom)';
}

function normalize_import_header($value) {
    return strtolower(trim((string)preg_replace('/[^a-z0-9]+/', '_', (string)$value), '_'));
}

function get_import_mapping_suggestion($header, $crm_fields, $custom_fields) {
    $normalized = normalize_import_header($header);
    if ($normalized === '') {
        return ['field' => '', 'mode' => '0', 'label' => 'No match'];
    }

    $standard_aliases = [
        'name' => ['name', 'full_name', 'fullname', 'first_name', 'firstname', 'lead_name', 'candidate_name', 'applicant_name'],
        'email' => ['email', 'email_address', 'mail', 'email_id'],
        'phone' => ['phone', 'phone_number', 'mobile', 'mobile_number', 'contact_number', 'number', 'whatsapp_number', 'work_phone_number'],
        'company' => ['company', 'company_name', 'organization', 'organisation', 'business_name'],
        'service' => ['service', 'service_interest', 'course', 'campaign_service', 'post_applied', 'for_which_post_do_you_want_to_apply'],
        'status' => ['status', 'lead_status', 'leadstatus'],
        'source' => ['source', 'lead_source', 'utm_source'],
        'priority' => ['priority', 'lead_priority'],
        'notes' => ['notes', 'note', 'remark', 'remarks', 'message', 'comment', 'comments'],
        'estimated_value' => ['estimated_value', 'value', 'budget', 'amount', 'expected_value']
    ];

    foreach ($standard_aliases as $field_key => $aliases) {
        if (in_array($normalized, $aliases, true)) {
            return ['field' => $field_key, 'mode' => '1', 'label' => 'Auto-mapped'];
        }
    }

    foreach ($custom_fields as $field) {
        $field_id = (int)($field['id'] ?? 0);
        if ($field_id <= 0) {
            continue;
        }

        $field_key = normalize_import_header($field['field_key'] ?? '');
        $field_name = normalize_import_header($field['field_name'] ?? '');
        if ($normalized === $field_key || $normalized === $field_name) {
            return ['field' => 'custom_' . $field_id, 'mode' => '1', 'label' => 'Matched custom field'];
        }
    }

    return ['field' => '', 'mode' => '0', 'label' => 'Needs review'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Map Fields - <?php echo htmlspecialchars($campaign['name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">
    <style>
        .mapping-select,
        .import-mode-select,
        .assignment-user-select {
            min-height: 46px;
        }

        .mapping-table td,
        .mapping-table th {
            vertical-align: middle;
        }

        .select2-container--bootstrap-5 .select2-selection--multiple {
            min-height: 46px;
            border-radius: 0.5rem;
        }

        .select2-container {
            width: 100% !important;
        }

        .field-preview-note {
            font-size: 0.875rem;
            color: #6c757d;
        }

        .mapping-status-badge {
            display: inline-block;
            margin-top: 0.35rem;
            padding: 0.2rem 0.55rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .mapping-status-badge.auto {
            background: #dcfce7;
            color: #166534;
        }

        .mapping-status-badge.review {
            background: #fef3c7;
            color: #92400e;
        }

        .mapping-select.is-invalid,
        .import-mode-select.is-invalid {
            border-color: #dc3545;
        }

        #mappingValidationMessage:empty {
            display: none;
        }
    </style>
</head>
<body class="bg-light">
<div class="container mt-5">
    <div class="card shadow-sm">
        <div class="card-header bg-info text-white">
            <h4 class="mb-0"><i class="fas fa-exchange-alt"></i> Map Columns</h4>
        </div>
        <div class="card-body">
            <p>Map the columns from your file to CRM fields, choose what to skip, and optionally share imported leads with multiple users.</p>
            
            <form action="campaign_import_process.php" method="POST" id="campaignImportMappingForm">
                <input type="hidden" name="campaign_id" value="<?php echo $campaign_id; ?>">
                <input type="hidden" name="file" value="<?php echo htmlspecialchars($filename); ?>">
                <?php foreach ($headers as $index => $header): ?>
                    <input type="hidden" name="header_names[<?php echo $index; ?>]" value="<?php echo htmlspecialchars((string)$header); ?>">
                <?php endforeach; ?>

                <div class="row g-3 mb-4">
                    <div class="col-lg-8">
                        <label class="form-label fw-bold">Users To Assign On Upload</label>
                        <select class="form-select assignment-user-select" name="assignment_user_ids[]" multiple data-placeholder="Select users to receive these leads">
                            <?php foreach ($all_users as $user): ?>
                                <option value="<?php echo (int)$user['id']; ?>">
                                    <?php echo htmlspecialchars(($user['full_name'] ?: $user['username']) . ' (' . ucfirst($user['role']) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">If you select users here, every imported lead will be visible to those users. The first selected user becomes the primary assignee.</div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label fw-bold">Import Preview</label>
                        <div class="border rounded p-3 bg-light h-100">
                            <div><strong>Campaign:</strong> <?php echo htmlspecialchars($campaign['name']); ?></div>
                            <div><strong>Columns Found:</strong> <?php echo count($headers); ?></div>
                            <div><strong>Preview Rows:</strong> <?php echo count($preview_rows); ?></div>
                        </div>
                    </div>
                </div>

                <div class="alert alert-warning py-2" id="mappingValidationMessage"></div>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle mapping-table">
                        <thead class="table-light">
                            <tr>
                                <th width="40%">File Column Header</th>
                                <th width="20%">Action</th>
                                <th width="40%">Map to CRM Field</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($headers as $index => $header): 
                                $suggestion = get_import_mapping_suggestion($header, $crm_fields, $custom_fields);
                                $suggested = $suggestion['field'];
                                $default_mode = $suggestion['mode'];
                                $suggestion_label = $suggestion['label'];
                                $is_auto = $default_mode === '1' && $suggested !== '';
                            ?>
                            <tr>
                                <td class="fw-bold">
                                    <?php echo htmlspecialchars($header); ?>
                                    <div class="field-preview-note">
                                        Column <?php echo $index + 1; ?>
                                    </div>
                                    <span class="mapping-status-badge <?php echo $is_auto ? 'auto' : 'review'; ?>">
                                        <?php echo htmlspecialchars($suggestion_label); ?>
                                    </span>
                                </td>
                                <td>
                                    <select name="import_mode[<?php echo $index; ?>]" class="form-select import-mode-select" data-target="mapping_<?php echo $index; ?>">
                                        <option value="1" <?php echo $default_mode === '1' ? 'selected' : ''; ?>>Import</option>
                                        <option value="0" <?php echo $default_mode !== '1' ? 'selected' : ''; ?>>Do Not Import</option>
                                    </select>
                                </td>
                                <td>
                                    <select name="mapping[<?php echo $index; ?>]" class="form-select mapping-select" id="mapping_<?php echo $index; ?>">
                                        <option value="">-- Select CRM Field --</option>
                                        <optgroup label="Standard Fields">
                                            <?php foreach ($crm_fields as $key => $label): 
                                                if (strpos($key, 'custom_') === false): ?>
                                                <option value="<?php echo $key; ?>" <?php echo ($suggested === $key) ? 'selected' : ''; ?>>
                                                    <?php echo $label; ?>
                                                </option>
                                            <?php endif; endforeach; ?>
                                        </optgroup>
                                        <optgroup label="Create On Import">
                                            <option value="new_custom__<?php echo $index; ?>">
                                                Create New Custom Field: <?php echo htmlspecialchars((string)$header); ?>
                                            </option>
                                        </optgroup>
                                        <optgroup label="Custom Fields">
                                            <?php foreach ($crm_fields as $key => $label): 
                                                if (strpos($key, 'custom_') !== false): ?>
                                                <option value="<?php echo $key; ?>" <?php echo ($suggested === $key) ? 'selected' : ''; ?>>
                                                    <?php echo $label; ?>
                                                </option>
                                            <?php endif; endforeach; ?>
                                        </optgroup>
                                    </select>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($preview_rows)): ?>
                    <div class="mt-4">
                        <h5 class="mb-3">Top Rows Preview</h5>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <?php foreach ($headers as $header): ?>
                                            <th><?php echo htmlspecialchars((string)$header); ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($preview_rows as $preview_row): ?>
                                        <tr>
                                            <?php foreach ($headers as $index => $header): ?>
                                                <td><?php echo htmlspecialchars((string)($preview_row[$index] ?? '')); ?></td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

                <button type="submit" class="btn btn-success w-100 btn-lg">Start Import <i class="fas fa-check"></i></button>
            </form>
        </div>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    $(function () {
        $('.assignment-user-select').select2({
            theme: 'bootstrap-5',
            width: '100%',
            closeOnSelect: false,
            placeholder: $('.assignment-user-select').data('placeholder')
        });

        function syncMappingState(selectElement) {
            const row = $(selectElement).closest('tr');
            const mappingSelect = row.find('.mapping-select');
            const shouldImport = $(selectElement).val() === '1';
            const statusBadge = row.find('.mapping-status-badge');
            const hasSuggestedValue = mappingSelect.find('option:selected').val();

            mappingSelect.prop('disabled', !shouldImport);
            mappingSelect.toggleClass('bg-light', !shouldImport);

            if (!shouldImport) {
                mappingSelect.val('');
            } else if (!mappingSelect.val()) {
                const createOption = mappingSelect.find('option[value^="new_custom__"]').first().val() || '';
                if (createOption) {
                    mappingSelect.val(createOption);
                    statusBadge.removeClass('auto').addClass('review').text('Will create custom field');
                }
            }

            mappingSelect.removeClass('is-invalid');
            $(selectElement).removeClass('is-invalid');
        }

        $('.import-mode-select').each(function () {
            syncMappingState(this);
        });

        $(document).on('change', '.import-mode-select', function () {
            syncMappingState(this);
        });

        $(document).on('change', '.mapping-select', function () {
            const row = $(this).closest('tr');
            const statusBadge = row.find('.mapping-status-badge');
            const selectedValue = $(this).val();
            if (selectedValue && selectedValue.indexOf('new_custom__') === 0) {
                statusBadge.removeClass('auto').addClass('review').text('Will create custom field');
            }
            $(this).removeClass('is-invalid');
            $('#mappingValidationMessage').text('');
        });

        $('#campaignImportMappingForm').on('submit', function (event) {
            let hasError = false;
            let firstInvalidField = null;

            $('.import-mode-select').each(function () {
                const row = $(this).closest('tr');
                const mappingSelect = row.find('.mapping-select');
                const shouldImport = $(this).val() === '1';

                $(this).removeClass('is-invalid');
                mappingSelect.removeClass('is-invalid');

                if (shouldImport && !mappingSelect.val()) {
                    hasError = true;
                    $(this).addClass('is-invalid');
                    mappingSelect.addClass('is-invalid');
                    if (!firstInvalidField) {
                        firstInvalidField = mappingSelect;
                    }
                }
            });

            if (hasError) {
                event.preventDefault();
                $('#mappingValidationMessage').text('Every row marked as Import must be mapped to a CRM field.');
                if (firstInvalidField) {
                    firstInvalidField.focus();
                }
            } else {
                $('#mappingValidationMessage').text('');
            }
        });
    });
</script>
</body>
</html>
