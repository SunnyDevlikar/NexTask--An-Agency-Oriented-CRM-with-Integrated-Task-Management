<?php
session_start();
require_once 'db.php';

require_role(['user', 'admin', 'superadmin']);

$role = $_SESSION['role'];
$full_name = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'CRM User';
$dashboard_link = $role === 'superadmin' ? 'superadmin_dashboard.php' : ($role === 'admin' ? 'dashboard_advanced.php' : 'user_dashboard.php');

$report_cards = [
    [
        'title' => 'Sales / Collection Reports',
        'desc' => 'Detailed project closing, collection, and payment breakdown.',
        'href' => 'sales_collections_report.php',
        'roles' => ['user', 'admin', 'superadmin'],
        'icon' => 'fas fa-money-check-dollar',
        'color' => 'primary'
    ],
    [
        'title' => 'Pending Dues',
        'desc' => 'Track overdue and partial payments in alert format.',
        'href' => 'pending_dues_report.php',
        'roles' => ['user', 'admin', 'superadmin'],
        'icon' => 'fas fa-triangle-exclamation',
        'color' => 'danger'
    ],
    [
        'title' => 'Monthly Collections',
        'desc' => 'Monthly targets vs actual collections for the current scope.',
        'href' => 'monthly_collections_report.php',
        'roles' => ['admin', 'superadmin'],
        'icon' => 'fas fa-chart-column',
        'color' => 'success'
    ],
    [
        'title' => 'User Activity Reports',
        'desc' => 'Lead updates, task updates, and outbound email activity by user.',
        'href' => 'user_activity_reports.php',
        'roles' => ['admin', 'superadmin'],
        'icon' => 'fas fa-user-clock',
        'color' => 'warning'
    ],
    [
        'title' => 'Lead Analysis Report',
        'desc' => 'Lead conversion, pipeline, campaign, and team performance reporting.',
        'href' => 'lead_analysis_report.php',
        'roles' => ['user', 'admin', 'superadmin'],
        'icon' => 'fas fa-chart-line',
        'color' => 'info'
    ],
    [
        'title' => 'System Settings',
        'desc' => 'Sensitive administrative reporting and global control center.',
        'href' => 'system_settings.php',
        'roles' => ['superadmin'],
        'icon' => 'fas fa-sliders',
        'color' => 'secondary'
    ],
];

$visible_reports = array_values(array_filter($report_cards, function ($card) use ($role) {
    return in_array($role, $card['roles'], true);
}));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports Hub</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; color: #0f172a; }
        .page-wrap { padding: 1.5rem; }
        .hero-card, .report-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
        }
        .hero-card { padding: 1.5rem; }
        .report-card {
            padding: 1.25rem;
            height: 100%;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        }
        .report-card:hover {
            transform: translateY(-3px);
            border-color: #93c5fd;
            box-shadow: 0 14px 34px rgba(59, 130, 246, 0.12);
        }
        .report-icon {
            width: 50px;
            height: 50px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
        }
    </style>
</head>
<body>
<?php include 'components/rbac_reports_sidebar.php'; ?>
<div class="page-wrap">
    <div class="hero-card mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h2 class="mb-1"><i class="fas fa-folder-open me-2 text-primary"></i>Reports Hub</h2>
                <p class="text-muted mb-0">
                    All reports available to <strong><?php echo htmlspecialchars($full_name); ?></strong> under the <strong><?php echo htmlspecialchars(ucfirst($role)); ?></strong> role.
                </p>
            </div>
            <a href="<?php echo htmlspecialchars($dashboard_link); ?>" class="btn btn-outline-secondary">Back to Dashboard</a>
        </div>
    </div>

    <div class="row g-4">
        <?php foreach ($visible_reports as $card): ?>
            <div class="col-xl-4 col-md-6">
                <a href="<?php echo htmlspecialchars($card['href']); ?>" class="text-decoration-none text-reset">
                    <div class="report-card">
                        <div class="d-flex align-items-start gap-3">
                            <div class="report-icon bg-<?php echo htmlspecialchars($card['color']); ?>-subtle text-<?php echo htmlspecialchars($card['color']); ?>">
                                <i class="<?php echo htmlspecialchars($card['icon']); ?>"></i>
                            </div>
                            <div>
                                <h5 class="mb-1"><?php echo htmlspecialchars($card['title']); ?></h5>
                                <p class="text-muted mb-0"><?php echo htmlspecialchars($card['desc']); ?></p>
                            </div>
                        </div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>
