<?php
session_start();
require_once 'db.php';
require_once 'mail_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
init_email_module_tables();

$lead_id = isset($_GET['lead_id']) ? (int)$_GET['lead_id'] : 0;
$lead = null;

if ($lead_id > 0) {
    $lead = getLeadById($lead_id);
    if (!$lead) die("Lead not found.");
    if (!can_access_lead_email_record((int)$user_id, (string)$role, (int)$lead_id)) {
        die("Permission denied. You cannot email this lead from your current login.");
    }
}

$default_back = 'user_dashboard.php';
if ($role === 'superadmin') {
    $default_back = 'superadmin_dashboard.php';
} elseif ($role === 'admin') {
    $default_back = 'dashboard_advanced.php';
}
$back_url = isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'email_') === false ? $_SERVER['HTTP_REFERER'] : $default_back;
$provider_accounts = get_email_provider_accounts($user_id, $role);
$email_templates = get_email_templates($user_id, $role);
$signatures = get_email_signatures($user_id);
$default_signature = get_default_email_signature($user_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Compose Email - CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-bs4.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; }
        .page-shell { padding: 32px 20px; }
        .compose-wrapper { max-width: 980px; margin: 0 auto; }
        .helper-card, .compose-card {
            border-radius: 14px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
            border: 1px solid #e5e7eb;
            overflow: hidden;
            background: #fff;
        }
        .helper-card { padding: 18px; margin-bottom: 16px; }
        .compose-header {
            background-color: #f2f6fc;
            color: #1f1f1f;
            padding: 12px 20px;
            font-weight: 600;
        }
        .compose-input-group {
            display: flex;
            align-items: center;
            padding: 4px 20px;
            border-bottom: 1px solid #f1f3f4;
        }
        .compose-input-group label {
            color: #5f6368;
            font-weight: 500;
            width: 82px;
            margin: 0;
        }
        .compose-input {
            border: none;
            border-radius: 0;
            box-shadow: none !important;
            flex: 1;
            padding: 10px 0;
            background: transparent;
        }
        .compose-input:focus { background: transparent; }
        .note-editor.note-frame {
            border: none !important;
            border-bottom: 1px solid #f1f3f4 !important;
        }
        .note-toolbar {
            background: #fff !important;
            border-bottom: 1px solid #f1f3f4 !important;
            padding: 5px 20px !important;
        }
        .note-editable { padding: 20px !important; }
        .btn-send {
            background-color: #0b57d0;
            color: white;
            border-radius: 24px;
            padding: 10px 28px;
            font-weight: 600;
            border: none;
            transition: all 0.2s;
        }
        .btn-send:hover { background-color: #0842a0; color: white; }
        .merge-tag {
            display: inline-block;
            padding: 0.25rem 0.65rem;
            border-radius: 999px;
            background: #eef2ff;
            color: #4338ca;
            font-size: 0.82rem;
            margin: 0 0.4rem 0.4rem 0;
            cursor: pointer;
        }
        @media (max-width: 991.98px) {
            .page-shell { padding: 20px 14px; }
        }
    </style>
</head>
<body>
<?php
if ($role === 'superadmin') {
    include 'components/superadmin_sidebar.php';
} elseif ($role === 'admin') {
    include 'components/admin_sidebar.php';
}
?>

<div class="page-shell">
    <div class="compose-wrapper">
        <div class="helper-card">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Email Account</label>
                    <select class="form-select" id="provider_account_id" form="emailForm" name="provider_account_id">
                        <option value="">Default Account</option>
                        <?php foreach ($provider_accounts as $account): ?>
                            <option value="<?php echo (int)$account['id']; ?>">
                                <?php echo htmlspecialchars($account['account_name'] . ' - ' . $account['email_address']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Template</label>
                    <select class="form-select" id="templateSelect">
                        <option value="">Choose Template</option>
                        <?php foreach ($email_templates as $template): ?>
                            <option value="<?php echo (int)$template['id']; ?>"
                                    data-subject="<?php echo htmlspecialchars($template['subject'], ENT_QUOTES); ?>"
                                    data-body="<?php echo htmlspecialchars($template['body_html'], ENT_QUOTES); ?>">
                                <?php echo htmlspecialchars($template['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Signature</label>
                    <select class="form-select" id="signatureSelect">
                        <option value="">No Signature</option>
                        <?php foreach ($signatures as $signature): ?>
                            <option value="<?php echo (int)$signature['id']; ?>"
                                    data-signature="<?php echo htmlspecialchars($signature['html_content'], ENT_QUOTES); ?>"
                                    <?php echo ($default_signature && (int)$default_signature['id'] === (int)$signature['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($signature['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <span class="text-muted small me-2">Merge Tags:</span>
                <?php foreach (['{{first_name}}', '{{full_name}}', '{{company_name}}', '{{email}}', '{{phone}}', '{{service}}'] as $tag): ?>
                    <span class="merge-tag" data-tag="<?php echo htmlspecialchars($tag); ?>"><?php echo htmlspecialchars($tag); ?></span>
                <?php endforeach; ?>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="email_templates.php" class="btn btn-outline-secondary btn-sm">Manage Templates</a>
                <a href="email_settings.php" class="btn btn-outline-secondary btn-sm">Email Settings</a>
                <a href="email_logs.php" class="btn btn-outline-secondary btn-sm">Email History</a>
            </div>
        </div>

        <div class="compose-card">
            <div class="compose-header d-flex justify-content-between align-items-center">
                <span class="mb-0"><i class="fas fa-pen me-2 text-primary"></i> New Message</span>
                <a href="<?php echo htmlspecialchars($back_url); ?>" class="text-secondary text-decoration-none" title="Close"><i class="fas fa-times fs-5"></i></a>
            </div>
            <div class="card-body p-0">
                <form id="emailForm" enctype="multipart/form-data">
                    <input type="hidden" name="lead_id" value="<?php echo $lead_id; ?>">
                    <input type="hidden" name="template_subject" id="template_subject" value="">
                    <input type="hidden" name="template_body" id="template_body" value="">
                    <input type="hidden" name="signature_html" id="signature_html" value="<?php echo htmlspecialchars($default_signature['html_content'] ?? '', ENT_QUOTES); ?>">

                    <div class="compose-input-group">
                        <label>To</label>
                        <input type="email" class="form-control compose-input" name="to_email" value="<?php echo htmlspecialchars($lead['email'] ?? ''); ?>" required>
                        <?php if($lead): ?><span class="badge bg-light text-dark border ms-2 rounded-pill px-3 py-2"><i class="fas fa-user-circle text-primary me-1"></i> <?php echo htmlspecialchars($lead['name']); ?></span><?php endif; ?>
                    </div>

                    <div class="compose-input-group">
                        <label>Subject</label>
                        <input type="text" class="form-control compose-input" name="subject" required>
                    </div>

                    <div class="p-0 border-bottom">
                        <textarea class="form-control border-0" name="body" id="emailBody" required></textarea>
                    </div>

                    <div class="row g-3 p-3 border-bottom bg-light">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Send Later</label>
                            <input type="datetime-local" class="form-control" name="scheduled_at">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Time Zone</label>
                            <input type="text" class="form-control" name="schedule_timezone" value="Asia/Kolkata">
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="respect_unsubscribe" value="1" id="respectUnsubscribe" checked>
                                <label class="form-check-label" for="respectUnsubscribe">Respect unsubscribe</label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center p-3 bg-white">
                        <div class="d-flex align-items-center gap-3">
                            <button type="submit" class="btn-send shadow-sm" id="sendBtn">Send</button>
                            <label class="btn btn-light btn-sm rounded-circle text-secondary m-0 shadow-sm" style="width: 35px; height: 35px; display: flex; align-items: center; justify-content: center; cursor: pointer;" title="Attach Files">
                                <i class="fas fa-paperclip"></i>
                                <input type="file" name="attachments[]" multiple class="d-none">
                            </label>
                        </div>
                        <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-light btn-sm rounded-circle text-secondary shadow-sm" style="width: 35px; height: 35px; display: flex; align-items: center; justify-content: center;" title="Discard Draft">
                            <i class="fas fa-trash-alt"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-bs4.min.js"></script>
<script>
$(document).ready(function() {
    $('#emailBody').summernote({
        placeholder: 'Write your message here...',
        tabsize: 2,
        height: 350,
        toolbar: [
            ['font', ['bold', 'italic', 'underline', 'clear']],
            ['fontname', ['fontname']],
            ['para', ['ul', 'ol', 'paragraph']],
            ['insert', ['link', 'picture']]
        ]
    });

    function applySelectedTemplate() {
        const option = $('#templateSelect option:selected');
        const subject = option.data('subject') || '';
        const body = option.data('body') || '';
        $('#template_subject').val(subject);
        $('#template_body').val(body);
        if (subject && !$('input[name="subject"]').val()) {
            $('input[name="subject"]').val(subject);
        }
        if (body && $('#emailBody').summernote('isEmpty')) {
            $('#emailBody').summernote('code', body);
        }
    }

    function applySelectedSignature() {
        const option = $('#signatureSelect option:selected');
        $('#signature_html').val(option.data('signature') || '');
    }

    $('#templateSelect').on('change', applySelectedTemplate);
    $('#signatureSelect').on('change', applySelectedSignature);
    applySelectedSignature();

    $('.merge-tag').on('click', function() {
        const tag = $(this).data('tag');
        $('#emailBody').summernote('editor.saveRange');
        $('#emailBody').summernote('editor.restoreRange');
        $('#emailBody').summernote('editor.insertText', tag);
    });

    $('#emailForm').on('submit', function(e) {
        e.preventDefault();
        if ($('#emailBody').summernote('isEmpty')) {
            alert('Email body cannot be empty.');
            return;
        }
        const $btn = $('#sendBtn');
        const originalText = $btn.html();
        $btn.html('<i class="fas fa-spinner fa-spin me-1"></i> Processing').prop('disabled', true);
        $.ajax({
            url: 'email_actions.php',
            type: 'POST',
            data: new FormData(this),
            processData: false,
            contentType: false,
            success: function(res) {
                try {
                    if (typeof res === 'string') res = JSON.parse(res);
                    if (res.success) {
                        alert(res.message || 'Email processed successfully!');
                        window.location.href = 'email_logs.php';
                    } else {
                        alert('Error: ' + res.message);
                        $btn.html(originalText).prop('disabled', false);
                    }
                } catch (e) {
                    alert('An error occurred.');
                    $btn.html(originalText).prop('disabled', false);
                }
            },
            error: function() {
                alert('Network error.');
                $btn.html(originalText).prop('disabled', false);
            }
        });
    });
});
</script>
</body>
</html>
