<?php
session_start();
require_once 'db.php';

require_role(['superadmin']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; color: #0f172a; }
        .page-wrap { padding: 1.5rem; }
        .report-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 1.25rem; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06); }
        .settings-link { display: block; padding: 1rem; border: 1px solid #e2e8f0; border-radius: 12px; text-decoration: none; color: inherit; }
        .settings-link:hover { border-color: #3b82f6; box-shadow: 0 10px 20px rgba(59, 130, 246, 0.08); }
    </style>
</head>
<body>
<?php include 'components/rbac_reports_sidebar.php'; ?>
<div class="page-wrap">
    <div class="report-card mb-4">
        <h2 class="mb-1"><i class="fas fa-sliders me-2 text-primary"></i>System Settings</h2>
        <p class="text-muted mb-0">Central access point for superadmin-only system configuration.</p>
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <a class="settings-link" href="email_settings.php">
                <h5 class="mb-1"><i class="fas fa-envelope-open-text me-2 text-primary"></i>Email Settings</h5>
                <div class="text-muted">Configure SMTP, inbox sync, shared email accounts, and templates.</div>
            </a>
        </div>
        <div class="col-md-6">
            <a class="settings-link" href="superadmin_dashboard.php#users">
                <h5 class="mb-1"><i class="fas fa-users-gear me-2 text-primary"></i>Global User Management</h5>
                <div class="text-muted">Manage admins, users, and their system access from the superadmin dashboard.</div>
            </a>
        </div>
        <div class="col-md-6">
            <a class="settings-link" href="campaign_manager.php">
                <h5 class="mb-1"><i class="fas fa-bullhorn me-2 text-primary"></i>Campaign Configuration</h5>
                <div class="text-muted">Create campaigns, define custom fields, and maintain campaign assignment rules.</div>
            </a>
        </div>
        <div class="col-md-6">
            <a class="settings-link" href="lead_analysis_report.php">
                <h5 class="mb-1"><i class="fas fa-chart-line me-2 text-primary"></i>Global Reporting</h5>
                <div class="text-muted">Review company-wide lead and performance analytics.</div>
            </a>
        </div>
    </div>
</div>
</body>
</html>
