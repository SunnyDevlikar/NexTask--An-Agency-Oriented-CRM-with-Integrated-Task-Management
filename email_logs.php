<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

require_once 'mail_helper.php';
init_email_logs_table();

$logs = get_visible_email_logs((int)$user_id, (string)$role, null, 'compose');

// Determine back URL based on role
$back_url = 'user_dashboard.php';
if ($role === 'superadmin') {
    $back_url = 'superadmin_dashboard.php';
} elseif ($role === 'admin') {
    $back_url = 'dashboard_advanced.php';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Email History - CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: #f8fafc;
        }
        .email-page {
            padding: 32px 24px;
        }
        .email-page-inner {
            width: 100%;
            max-width: none;
        }
        .email-list-container {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            border: 1px solid #e2e8f0;
            overflow: hidden;
        }
        .email-row {
            display: flex;
            align-items: center;
            padding: 12px 16px;
            border-bottom: 1px solid #f1f3f4;
            cursor: pointer;
            transition: all 0.2s ease;
            background: #fff;
        }
        .email-row:hover {
            background-color: #f8fafc;
            box-shadow: inset 2px 0 0 #3b82f6;
        }
        .email-row:last-child {
            border-bottom: none;
        }
        .email-checkbox { width: 40px; color: #cbd5e1; font-size: 1.1rem; }
        .email-recipient { width: 220px; font-weight: 600; color: #1e293b; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.95rem; }
        .email-content { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; padding: 0 15px; }
        .email-subject { font-weight: 600; color: #1e293b; font-size: 0.95rem; }
        .email-snippet { color: #64748b; font-size: 0.9rem; }
        .email-status { width: 100px; text-align: center; }
        .email-date { width: 100px; text-align: right; color: #64748b; font-size: 0.85rem; font-weight: 500; }
        
        .btn-compose {
            background-color: #c2e7ff;
            color: #001d35;
            border-radius: 16px;
            padding: 12px 24px;
            font-weight: 600;
            border: none;
            transition: all 0.2s;
        }
        .btn-compose:hover {
            background-color: #b3d4ec;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .view-modal-header { background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
        .view-modal-meta { font-size: 0.9rem; color: #475569; }

        @media (max-width: 991.98px) {
            .email-page {
                padding: 20px 14px;
            }
        }
    </style>
</head>
<body class="bg-light">

<?php
if ($role === 'superadmin') {
    include 'components/superadmin_sidebar.php';
} elseif ($role === 'admin') {
    include 'components/admin_sidebar.php';
}
?>

<div class="email-page">
    <div class="email-page-inner">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="d-flex align-items-center gap-3">
            <a href="<?php echo $back_url; ?>" class="btn btn-light shadow-sm text-secondary border-0"><i class="fas fa-arrow-left"></i></a>
            <h3 class="mb-0 fw-bold text-dark"><i class="fas fa-paper-plane me-2 text-primary"></i> Sent Mail</h3>
        </div>
        <div class="d-flex gap-2">
            <a href="email_inbox.php" class="btn btn-outline-secondary shadow-sm">Inbox</a>
            <a href="email_templates.php" class="btn btn-outline-secondary shadow-sm">Templates</a>
            <a href="email_settings.php" class="btn btn-outline-secondary shadow-sm">Settings</a>
            <a href="email_compose.php" class="btn-compose shadow-sm"><i class="fas fa-pen me-2"></i> Compose</a>
        </div>
    </div>

    <div class="email-list-container">
        <div class="d-flex align-items-center px-3 py-2 bg-light border-bottom text-muted small fw-bold">
            <div class="email-checkbox"><i class="far fa-square"></i></div>
            <div style="flex:1;">Composed CRM Emails</div>
            <div class="email-status">Track</div>
        </div>
        
        <?php if (empty($logs)): ?>
            <div class="text-center py-5 text-muted">
                <i class="fas fa-inbox fa-3x mb-3 opacity-25"></i>
                <h5>No emails have been sent yet.</h5>
            </div>
        <?php else: ?>
            <?php foreach ($logs as $log): ?>
            <div class="email-row" data-log-id="<?php echo $log['id']; ?>">
                <div class="email-checkbox"><i class="far fa-square"></i></div>
                <div class="email-recipient">
                    <?php echo htmlspecialchars(!empty($log['lead_name']) ? $log['lead_name'] : $log['to_email']); ?>
                </div>
                <div class="email-content">
                    <span class="email-subject"><?php echo htmlspecialchars($log['subject']); ?></span>
                    <span class="email-snippet"> - <?php echo htmlspecialchars(substr(trim(strip_tags((string)$log['body'])), 0, 120)); ?>...</span>
                </div>
                <div class="email-status">
                    <?php if ($log['status'] === 'sent'): ?>
                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-3">Sent</span>
                    <?php elseif ($log['status'] === 'scheduled'): ?>
                        <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 rounded-pill px-3">Scheduled</span>
                    <?php else: ?>
                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill px-3" title="<?php echo htmlspecialchars($log['error_message']); ?>">Failed</span>
                    <?php endif; ?>
                </div>
                <div class="email-status text-muted small">
                    O <?php echo (int)($log['open_count'] ?? 0); ?> / C <?php echo (int)($log['click_count'] ?? 0); ?>
                </div>
                <div class="email-date" title="<?php echo date('M d, Y h:i A', strtotime($log['sent_at'])); ?>">
                    <?php echo !empty($log['scheduled_at']) && $log['status'] === 'scheduled' ? date('M d', strtotime($log['scheduled_at'])) : date('M d', strtotime($log['sent_at'])); ?>
                </div>
                
                <!-- Securely pass data to JS -->
                <template class="email-data-template">
                    <?php echo json_encode([
                        'to' => $log['to_email'],
                        'subject' => $log['subject'],
                        'date' => !empty($log['scheduled_at']) && $log['status'] === 'scheduled' ? 'Scheduled: ' . date('M d, Y h:i A', strtotime($log['scheduled_at'])) : date('M d, Y h:i A', strtotime($log['sent_at'])),
                        'body' => $log['body']
                    ]); ?>
                </template>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
</div>

<!-- Email Reading Modal -->
<div class="modal fade" id="readEmailModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
            <div class="view-modal-header p-4 pb-3">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <h4 class="mb-0 fw-bold text-dark" id="modalSubject">Subject</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="d-flex align-items-center view-modal-meta">
                    <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold me-3" style="width: 40px; height: 40px;" id="modalAvatar">M</div>
                    <div style="flex:1;">
                        <div class="fw-bold text-dark">Infinite Vision CRM <span class="text-muted fw-normal">&lt;sent via CRM&gt;</span></div>
                        <div>To: <strong id="modalTo">recipient</strong></div>
                    </div>
                    <div class="text-muted text-end" id="modalDate">
                        Date
                    </div>
                </div>
            </div>
            <div class="modal-body p-0" style="background: #fff; height: 400px;">
                <iframe id="modalBodyIframe" style="width: 100%; height: 100%; border: none; padding: 20px;"></iframe>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.email-row').forEach(row => {
        row.addEventListener('click', function() {
            const template = this.querySelector('.email-data-template');
            if (!template) return;
            
            const data = JSON.parse(template.innerHTML);
            
            document.getElementById('modalSubject').textContent = data.subject;
            document.getElementById('modalTo').textContent = data.to;
            document.getElementById('modalDate').textContent = data.date;
            document.getElementById('modalAvatar').textContent = data.to.charAt(0).toUpperCase();
            
            // Use iframe srcdoc to safely render the email HTML isolated from CRM CSS
            document.getElementById('modalBodyIframe').srcdoc = data.body;
            
            new bootstrap.Modal(document.getElementById('readEmailModal')).show();
        });
    });
});
</script>
</body>
</html>
