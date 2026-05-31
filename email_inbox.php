<?php
session_start();
require_once 'db.php';
require_once 'mail_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'user';
init_email_module_tables();
crm_sync_user_email_accounts($user_id, $role, false);

$flash_success = $_SESSION['success_message'] ?? '';
unset($_SESSION['success_message']);

$emails = get_visible_email_logs($user_id, $role, 'inbound', 'compose');

$back_url = $role === 'superadmin' ? 'superadmin_dashboard.php' : ($role === 'admin' ? 'dashboard_advanced.php' : 'user_dashboard.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Email Inbox - CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; }
        .page-shell { padding: 32px 24px; }
        .list-card { background:#fff; border:1px solid #e2e8f0; border-radius:14px; overflow:hidden; box-shadow:0 4px 14px rgba(0,0,0,0.04); }
        .mail-row { display:flex; align-items:center; gap:16px; padding:14px 18px; border-bottom:1px solid #eef2f7; cursor:pointer; }
        .mail-row:hover { background:#f8fafc; }
        .mail-from { width:240px; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .mail-content { flex:1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .mail-date { width:120px; text-align:right; color:#64748b; font-size:0.9rem; }
        .mail-lead { width:170px; color:#2563eb; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        @media (max-width: 991.98px) { .page-shell { padding:20px 14px; } .mail-from,.mail-lead,.mail-date{width:auto;} .mail-row{display:block;} }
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
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="d-flex align-items-center gap-3">
            <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-light shadow-sm text-secondary border-0"><i class="fas fa-arrow-left"></i></a>
            <h3 class="mb-0 fw-bold text-dark"><i class="fas fa-inbox me-2 text-primary"></i>Inbox</h3>
        </div>
        <div class="d-flex gap-2">
            <a href="email_logs.php" class="btn btn-outline-secondary">Sent</a>
            <a href="email_sync.php?force=1" class="btn btn-primary"><i class="fas fa-rotate me-2"></i>Sync Inbox</a>
            <a href="email_compose.php" class="btn btn-outline-secondary">Compose</a>
        </div>
    </div>

    <?php if ($flash_success !== ''): ?><div class="alert alert-success"><?php echo htmlspecialchars($flash_success); ?></div><?php endif; ?>

    <div class="list-card">
        <div class="mail-row bg-light text-muted fw-semibold" style="cursor:default;">
            <div class="mail-from">From</div>
            <div class="mail-content">Subject / Preview</div>
            <div class="mail-lead">Linked Lead</div>
            <div class="mail-date">Received</div>
        </div>
        <?php if (empty($emails)): ?>
            <div class="text-center py-5 text-muted">
                <i class="fas fa-inbox fa-3x mb-3 opacity-25"></i>
                <div>No inbound emails synced yet.</div>
            </div>
        <?php else: ?>
            <?php foreach ($emails as $email): ?>
                <div class="mail-row" data-body="<?php echo htmlspecialchars($email['body'], ENT_QUOTES); ?>" data-subject="<?php echo htmlspecialchars($email['subject'], ENT_QUOTES); ?>" data-from="<?php echo htmlspecialchars($email['from_email'] ?: $email['to_email'], ENT_QUOTES); ?>" data-date="<?php echo htmlspecialchars(date('M d, Y h:i A', strtotime($email['sent_at'])), ENT_QUOTES); ?>">
                    <div class="mail-from"><?php echo htmlspecialchars($email['from_email'] ?: $email['to_email']); ?></div>
                    <div class="mail-content">
                        <span class="fw-semibold"><?php echo htmlspecialchars($email['subject']); ?></span>
                        <span class="text-muted"> - <?php echo htmlspecialchars(substr(trim(strip_tags((string)$email['body'])), 0, 120)); ?>...</span>
                    </div>
                    <div class="mail-lead"><?php echo htmlspecialchars($email['lead_name'] ?: 'Unlinked'); ?></div>
                    <div class="mail-date"><?php echo date('M d', strtotime($email['sent_at'])); ?></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="inboxReadModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="inboxModalSubject">Message</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="text-muted small mb-2">From: <span id="inboxModalFrom"></span> | <span id="inboxModalDate"></span></div>
                <iframe id="inboxModalBody" style="width:100%;height:420px;border:none;"></iframe>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.mail-row[data-body]').forEach(function(row) {
    row.addEventListener('click', function() {
        document.getElementById('inboxModalSubject').textContent = this.dataset.subject || 'Message';
        document.getElementById('inboxModalFrom').textContent = this.dataset.from || '';
        document.getElementById('inboxModalDate').textContent = this.dataset.date || '';
        document.getElementById('inboxModalBody').srcdoc = this.dataset.body || '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('inboxReadModal')).show();
    });
});
</script>
</body>
</html>
