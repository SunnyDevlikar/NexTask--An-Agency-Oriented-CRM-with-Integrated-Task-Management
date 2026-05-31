<?php
session_start();
require_once 'db.php';
require_once 'collections_reporting.php';

require_role(['admin', 'superadmin']);
ensureCollectionsReportingTables();

$role = $_SESSION['role'];
$user_id = (int)$_SESSION['user_id'];
$selected_month = $_GET['month'] ?? date('Y-m-01');
$selected_month = date('Y-m-01', strtotime($selected_month));
$selected_user = (int)($_GET['user_id'] ?? 0);

$rows = getMonthlyCollectionSummary($role, $user_id, $selected_month, ['user_id' => $selected_user]);
$users = getCollectionActiveUsers();

$target_total = 0;
$actual_total = 0;
foreach ($rows as &$row) {
    $target_total += (float)($row['target_amount'] ?? 0);
    $actual_total += (float)($row['actual_collection'] ?? 0);
    $row['achievement_percent'] = ((float)($row['target_amount'] ?? 0) > 0)
        ? round((((float)$row['actual_collection']) / (float)$row['target_amount']) * 100, 1)
        : 0;
}
unset($row);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monthly Collections</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; color: #0f172a; }
        .page-wrap { padding: 1.5rem; }
        .report-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 1.25rem; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06); }
    </style>
</head>
<body>
<?php include 'components/rbac_reports_sidebar.php'; ?>
<div class="page-wrap">
    <div class="report-card mb-4">
        <h2 class="mb-1"><i class="fas fa-chart-column me-2 text-primary"></i>Monthly Collection Report</h2>
        <p class="text-muted mb-0">Monthly targets vs. actual collections by team member.</p>
    </div>

    <div class="report-card mb-4">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label fw-semibold">Month</label>
                <input type="month" name="month" class="form-control" value="<?php echo htmlspecialchars(date('Y-m', strtotime($selected_month))); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">User</label>
                <select name="user_id" class="form-select">
                    <option value="0">All Users</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?php echo (int)$user['id']; ?>" <?php echo $selected_user === (int)$user['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($user['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-chart-line me-2"></i>Generate Summary</button>
            </div>
        </form>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="report-card"><div class="text-muted">Target Total</div><h2 class="text-primary mb-0">₹<?php echo number_format($target_total, 2); ?></h2></div></div>
        <div class="col-md-4"><div class="report-card"><div class="text-muted">Actual Collection</div><h2 class="text-success mb-0">₹<?php echo number_format($actual_total, 2); ?></h2></div></div>
        <div class="col-md-4"><div class="report-card"><div class="text-muted">Achievement</div><h2 class="text-info mb-0"><?php echo $target_total > 0 ? number_format(($actual_total / $target_total) * 100, 1) : '0.0'; ?>%</h2></div></div>
    </div>

    <div class="report-card">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>User</th>
                        <th class="text-end">Target</th>
                        <th class="text-end">Actual Collection</th>
                        <th class="text-end">Booked Sales</th>
                        <th class="text-end">Pending Due</th>
                        <th class="text-center">Achievement</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">No monthly collection data found. Populate `monthly_collection_targets` and `sales_collection_entries` to use this report.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo htmlspecialchars($row['user_name']); ?></td>
                                <td class="text-end">₹<?php echo number_format((float)$row['target_amount'], 2); ?></td>
                                <td class="text-end text-success">₹<?php echo number_format((float)$row['actual_collection'], 2); ?></td>
                                <td class="text-end">₹<?php echo number_format((float)$row['booked_sales'], 2); ?></td>
                                <td class="text-end text-danger">₹<?php echo number_format((float)$row['pending_due'], 2); ?></td>
                                <td class="text-center"><span class="badge bg-<?php echo $row['achievement_percent'] >= 100 ? 'success' : ($row['achievement_percent'] >= 75 ? 'warning text-dark' : 'secondary'); ?>"><?php echo number_format((float)$row['achievement_percent'], 1); ?>%</span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
