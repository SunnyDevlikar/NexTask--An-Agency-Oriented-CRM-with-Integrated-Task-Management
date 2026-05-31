<?php
session_start();
require_once 'db.php';
require_once 'collections_reporting.php';

require_role(['user', 'admin', 'superadmin']);
ensureCollectionsReportingTables();

$role = $_SESSION['role'];
$user_id = (int)$_SESSION['user_id'];
$selected_user = ($role === 'user') ? $user_id : (int)($_GET['user_id'] ?? 0);
$rows = getPendingDueEntries($role, $user_id, ['user_id' => $selected_user]);
$users = getCollectionActiveUsers();

$total_due = 0;
$critical_due = 0;
foreach ($rows as $row) {
    $total_due += (float)($row['due_amount'] ?? 0);
    if ((int)($row['overdue_days'] ?? 0) >= 15) {
        $critical_due++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pending Due Report</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #fff7ed; color: #431407; }
        .page-wrap { padding: 1.5rem; }
        .report-card { background: #fff; border: 1px solid #fed7aa; border-radius: 14px; padding: 1.25rem; box-shadow: 0 8px 24px rgba(124, 45, 18, 0.08); }
        .alert-row { border-left: 4px solid #ea580c; }
    </style>
</head>
<body>
<?php include 'components/rbac_reports_sidebar.php'; ?>
<div class="page-wrap">
    <div class="report-card mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h2 class="mb-1"><i class="fas fa-triangle-exclamation me-2 text-danger"></i>Pending Due Report</h2>
                <p class="text-muted mb-0">Alert-style view of overdue or unpaid transactions.</p>
            </div>
        </div>
    </div>

    <div class="report-card mb-4">
        <form method="GET" class="row g-3 align-items-end">
            <?php if ($role !== 'user'): ?>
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
                <div class="col-md-3">
                    <button type="submit" class="btn btn-danger w-100"><i class="fas fa-filter me-2"></i>Filter Dues</button>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6"><div class="report-card"><div class="text-muted">Total Overdue Value</div><h2 class="text-danger mb-0">₹<?php echo number_format($total_due, 2); ?></h2></div></div>
        <div class="col-md-6"><div class="report-card"><div class="text-muted">Critical Dues (15+ Days)</div><h2 class="text-warning mb-0"><?php echo (int)$critical_due; ?></h2></div></div>
    </div>

    <div class="report-card">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Owner</th>
                        <th>Customer / Lead</th>
                        <th class="text-end">Due Amount</th>
                        <th>Due Date</th>
                        <th class="text-center">Overdue Days</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">No pending dues found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr class="alert-row">
                                <td><?php echo htmlspecialchars($row['owner_name'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($row['customer_name'] ?: ($row['lead_name'] ?? '')); ?></td>
                                <td class="text-end fw-bold">₹<?php echo number_format((float)($row['due_amount'] ?? 0), 2); ?></td>
                                <td><?php echo htmlspecialchars((string)($row['due_date'] ?? '')); ?></td>
                                <td class="text-center"><?php echo (int)($row['overdue_days'] ?? 0); ?></td>
                                <td><span class="badge bg-danger"><?php echo htmlspecialchars(ucfirst($row['payment_status'])); ?></span></td>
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
