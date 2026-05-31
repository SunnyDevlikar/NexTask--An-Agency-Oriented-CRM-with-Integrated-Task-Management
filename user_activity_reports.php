<?php
session_start();
require_once 'db.php';
require_once 'collections_reporting.php';

require_role(['admin', 'superadmin']);
ensureCollectionsReportingTables();

$role = $_SESSION['role'];
$user_id = (int)$_SESSION['user_id'];
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-t');
$selected_user = (int)($_GET['user_id'] ?? 0);

$rows = getCollectionUserActivitySummary($role, $user_id, $date_from, $date_to, ['user_id' => $selected_user]);
$users = getCollectionActiveUsers();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Activity Reports</title>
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
        <h2 class="mb-1"><i class="fas fa-user-clock me-2 text-primary"></i>User Activity Reports</h2>
        <p class="text-muted mb-0">Lead updates, task activity, and outbound email counts by user.</p>
    </div>

    <div class="report-card mb-4">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-semibold">From Date</label>
                <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($date_from); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">To Date</label>
                <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($date_to); ?>">
            </div>
            <div class="col-md-3">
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
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter me-2"></i>Generate Report</button>
            </div>
        </form>
    </div>

    <div class="report-card">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>User</th>
                        <th class="text-center">Lead Updates</th>
                        <th class="text-center">Task Updates</th>
                        <th class="text-center">Emails Sent</th>
                        <th class="text-center">Total Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted">No user activity found for the selected range.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php $total_actions = (int)$row['lead_updates'] + (int)$row['task_updates'] + (int)$row['emails_sent']; ?>
                            <tr>
                                <td class="fw-semibold"><?php echo htmlspecialchars($row['user_name']); ?></td>
                                <td class="text-center"><?php echo (int)$row['lead_updates']; ?></td>
                                <td class="text-center"><?php echo (int)$row['task_updates']; ?></td>
                                <td class="text-center"><?php echo (int)$row['emails_sent']; ?></td>
                                <td class="text-center fw-bold text-primary"><?php echo $total_actions; ?></td>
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
