<?php
session_start();
require_once 'db.php';
require_once 'collections_reporting.php';

require_role(['user', 'admin', 'superadmin']);
ensureCollectionsReportingTables();

$role = $_SESSION['role'];
$user_id = (int)$_SESSION['user_id'];
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-t');
$selected_user = ($role === 'user') ? $user_id : (int)($_GET['user_id'] ?? 0);
$transaction_kind = $_GET['transaction_kind'] ?? '';
$payment_status = $_GET['payment_status'] ?? '';

$filters = [
    'date_from' => $date_from,
    'date_to' => $date_to,
    'user_id' => $selected_user,
    'transaction_kind' => $transaction_kind,
    'payment_status' => $payment_status,
];

$rows = getSalesCollectionEntries($role, $user_id, $filters);
$users = getCollectionActiveUsers();

$sale_total = 0;
$collection_total = 0;
$due_total = 0;
foreach ($rows as $row) {
    $sale_total += (float)($row['sale_amount'] ?? 0);
    $collection_total += (float)($row['collected_amount'] ?? 0);
    $due_total += (float)($row['due_amount'] ?? 0);
}

if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    $filename = 'sales_collections_report_' . $role . '_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Sales / Collection Wise Report']);
    fputcsv($output, ['Role', ucfirst($role)]);
    fputcsv($output, ['From Date', $date_from, 'To Date', $date_to]);
    if ($role !== 'user' && $selected_user > 0) {
        $selected_user_name = '';
        foreach ($users as $user) {
            if ((int)($user['id'] ?? 0) === $selected_user) {
                $selected_user_name = (string)($user['name'] ?? '');
                break;
            }
        }
        fputcsv($output, ['Filtered User', $selected_user_name !== '' ? $selected_user_name : ('User #' . $selected_user)]);
    }
    if ($transaction_kind !== '') {
        fputcsv($output, ['Transaction Type', ucfirst($transaction_kind)]);
    }
    if ($payment_status !== '') {
        fputcsv($output, ['Payment Status', ucfirst($payment_status)]);
    }
    fputcsv($output, []);
    fputcsv($output, ['Booked Sales', number_format($sale_total, 2, '.', '')]);
    fputcsv($output, ['Collections', number_format($collection_total, 2, '.', '')]);
    fputcsv($output, ['Outstanding Due', number_format($due_total, 2, '.', '')]);
    fputcsv($output, []);
    fputcsv($output, ['Date', 'User', 'Customer / Lead', 'Type', 'Sale Amount', 'Collected', 'Due', 'Payment Status', 'Due Date']);

    foreach ($rows as $row) {
        fputcsv($output, [
            (string)($row['transaction_date'] ?? ''),
            (string)($row['owner_name'] ?? ''),
            (string)($row['customer_name'] ?: ($row['lead_name'] ?? '')),
            (string)($row['transaction_kind'] ?? ''),
            number_format((float)($row['sale_amount'] ?? 0), 2, '.', ''),
            number_format((float)($row['collected_amount'] ?? 0), 2, '.', ''),
            number_format((float)($row['due_amount'] ?? 0), 2, '.', ''),
            (string)($row['payment_status'] ?? ''),
            (string)($row['due_date'] ?? ''),
        ]);
    }

    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales & Collections Report</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; color: #0f172a; }
        .page-wrap { padding: 1.5rem; }
        .report-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 1.25rem; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06); }
        .summary-card h2 { margin: 0; font-weight: 800; }
        .badge-warning-soft { background: #fef3c7; color: #92400e; }
        .action-btn { white-space: nowrap; }
        .action-stack { display: flex; gap: .5rem; justify-content: center; flex-wrap: wrap; }
        @media (max-width: 768px) { .page-wrap { padding: 1rem; } }
    </style>
</head>
<body>
<?php include 'components/rbac_reports_sidebar.php'; ?>
<div class="page-wrap">
    <div class="report-card mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h2 class="mb-1"><i class="fas fa-money-check-dollar me-2 text-primary"></i>Sale / Collection Wise Report</h2>
                <p class="text-muted mb-0">Detailed transaction breakdown for the selected period.</p>
            </div>
            <div>
                <a
                    href="?<?php echo htmlspecialchars(http_build_query(array_merge($_GET, ['download' => 'csv']))); ?>"
                    class="btn btn-outline-success"
                >
                    <i class="fas fa-download me-2"></i>Download CSV
                </a>
            </div>
        </div>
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
            <?php if ($role !== 'user'): ?>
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
            <?php endif; ?>
            <div class="col-md-3">
                <label class="form-label fw-semibold">Transaction Type</label>
                <select name="transaction_kind" class="form-select">
                    <option value="">All</option>
                    <option value="sale" <?php echo $transaction_kind === 'sale' ? 'selected' : ''; ?>>Sale</option>
                    <option value="collection" <?php echo $transaction_kind === 'collection' ? 'selected' : ''; ?>>Collection</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold">Payment Status</label>
                <select name="payment_status" class="form-select">
                    <option value="">All</option>
                    <?php foreach (['paid', 'partial', 'unpaid', 'overdue'] as $status): ?>
                        <option value="<?php echo $status; ?>" <?php echo $payment_status === $status ? 'selected' : ''; ?>><?php echo ucfirst($status); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter me-2"></i>Apply Filters</button>
            </div>
        </form>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="report-card summary-card"><div class="text-muted">Booked Sales</div><h2 class="text-primary">₹<?php echo number_format($sale_total, 2); ?></h2></div></div>
        <div class="col-md-4"><div class="report-card summary-card"><div class="text-muted">Collections</div><h2 class="text-success">₹<?php echo number_format($collection_total, 2); ?></h2></div></div>
        <div class="col-md-4"><div class="report-card summary-card"><div class="text-muted">Outstanding Due</div><h2 class="text-danger">₹<?php echo number_format($due_total, 2); ?></h2></div></div>
    </div>

    <div class="report-card">
        <div id="collectionUpdateAlert" class="alert d-none mb-3" role="alert"></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>User</th>
                        <th>Customer / Lead</th>
                        <th>Type</th>
                        <th class="text-end">Sale Amount</th>
                        <th class="text-end">Collected</th>
                        <th class="text-end">Due</th>
                        <th>Payment Status</th>
                        <th>Due Date</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="10" class="text-center py-4 text-muted">No transactions found. Populate `sales_collection_entries` to start using this report.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['transaction_date']); ?></td>
                                <td><?php echo htmlspecialchars($row['owner_name'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($row['customer_name'] ?: ($row['lead_name'] ?? '')); ?></td>
                                <td class="text-capitalize"><?php echo htmlspecialchars($row['transaction_kind']); ?></td>
                                <td class="text-end">₹<?php echo number_format((float)($row['sale_amount'] ?? 0), 2); ?></td>
                                <td class="text-end collected-amount">₹<?php echo number_format((float)($row['collected_amount'] ?? 0), 2); ?></td>
                                <td class="text-end due-amount">₹<?php echo number_format((float)($row['due_amount'] ?? 0), 2); ?></td>
                                <td class="payment-status"><span class="badge bg-<?php echo ($row['payment_status'] === 'paid') ? 'success' : (($row['payment_status'] === 'partial') ? 'warning text-dark' : 'danger'); ?>"><?php echo htmlspecialchars(ucfirst($row['payment_status'])); ?></span></td>
                                <td class="due-date"><?php echo htmlspecialchars((string)($row['due_date'] ?? '')); ?></td>
                                <td class="text-center">
                                    <div class="action-stack">
                                        <?php if ((float)($row['due_amount'] ?? 0) > 0): ?>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-primary action-btn open-update-due"
                                                data-entry-id="<?php echo (int)$row['id']; ?>"
                                                data-customer="<?php echo htmlspecialchars((string)($row['customer_name'] ?: ($row['lead_name'] ?? ''))); ?>"
                                                data-owner="<?php echo htmlspecialchars((string)($row['owner_name'] ?? '')); ?>"
                                                data-current-due="<?php echo number_format((float)($row['due_amount'] ?? 0), 2, '.', ''); ?>"
                                                data-current-collected="<?php echo number_format((float)($row['collected_amount'] ?? 0), 2, '.', ''); ?>"
                                            >
                                                <i class="fas fa-pen-to-square me-1"></i>Update Due
                                            </button>
                                        <?php else: ?>
                                            <span class="badge bg-success-subtle text-success">Closed</span>
                                        <?php endif; ?>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-danger action-btn delete-revenue-entry"
                                            data-entry-id="<?php echo (int)$row['id']; ?>"
                                            data-customer="<?php echo htmlspecialchars((string)($row['customer_name'] ?: ($row['lead_name'] ?? 'Entry'))); ?>"
                                        >
                                            <i class="fas fa-trash me-1"></i>Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="updateDueModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-indian-rupee-sign me-2 text-primary"></i>Update Payment / Close Due</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="updateDueForm">
                <div class="modal-body">
                    <input type="hidden" name="entry_id" id="update_entry_id">
                    <input type="hidden" name="action" value="update_due_payment">
                    <div class="mb-3">
                        <div class="small text-muted">Customer / Lead</div>
                        <div class="fw-semibold" id="update_customer_name">-</div>
                    </div>
                    <div class="mb-3">
                        <div class="small text-muted">Owner</div>
                        <div class="fw-semibold" id="update_owner_name">-</div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label fw-semibold">Current Collected</label>
                            <input type="text" class="form-control" id="update_current_collected" readonly>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold">Current Due</label>
                            <input type="text" class="form-control" id="update_current_due" readonly>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Additional Collection</label>
                        <input type="number" step="0.01" min="0.01" class="form-control" name="additional_collection" id="update_additional_collection" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">Payment Date</label>
                        <input type="date" class="form-control" name="payment_date" id="update_payment_date" value="<?php echo htmlspecialchars(date('Y-m-d')); ?>" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="submitUpdateDueBtn">
                        <i class="fas fa-check me-1"></i>Save Payment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    (function () {
        const modalElement = document.getElementById('updateDueModal');
        const modal = modalElement ? new bootstrap.Modal(modalElement) : null;
        const form = document.getElementById('updateDueForm');
        const alertBox = document.getElementById('collectionUpdateAlert');
        const submitBtn = document.getElementById('submitUpdateDueBtn');
        let activeRow = null;

        function showAlert(message, type) {
            if (!alertBox) return;
            alertBox.className = 'alert alert-' + type + ' mb-3';
            alertBox.textContent = message;
            alertBox.classList.remove('d-none');
        }

        document.querySelectorAll('.open-update-due').forEach((button) => {
            button.addEventListener('click', () => {
                activeRow = button.closest('tr');
                document.getElementById('update_entry_id').value = button.dataset.entryId || '';
                document.getElementById('update_customer_name').textContent = button.dataset.customer || '-';
                document.getElementById('update_owner_name').textContent = button.dataset.owner || '-';
                document.getElementById('update_current_due').value = '₹' + (button.dataset.currentDue || '0.00');
                document.getElementById('update_current_collected').value = '₹' + (button.dataset.currentCollected || '0.00');
                document.getElementById('update_additional_collection').value = '';
                if (modal) modal.show();
            });
        });

        document.querySelectorAll('.delete-revenue-entry').forEach((button) => {
            button.addEventListener('click', async () => {
                const row = button.closest('tr');
                const entryId = button.dataset.entryId || '';
                const customer = button.dataset.customer || 'this entry';
                if (!entryId) return;

                const confirmed = window.confirm('Delete "' + customer + '" from the sales / collections report?');
                if (!confirmed) return;

                try {
                    const formData = new FormData();
                    formData.append('action', 'delete_revenue_entry');
                    formData.append('entry_id', entryId);

                    const response = await fetch('collections_actions.php', {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    });
                    const result = await response.json();

                    if (!result.success) {
                        showAlert(result.message || 'Unable to delete the entry.', 'danger');
                        return;
                    }

                    if (row) {
                        row.remove();
                    }
                    showAlert(result.message || 'Revenue entry deleted successfully.', 'success');
                    window.setTimeout(() => window.location.reload(), 500);
                } catch (error) {
                    showAlert('Unable to delete the entry right now.', 'danger');
                }
            });
        });

        if (!form) return;
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            submitBtn.disabled = true;

            try {
                const response = await fetch('collections_actions.php', {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin'
                });
                const result = await response.json();

                if (!result.success) {
                    showAlert(result.message || 'Unable to update due.', 'danger');
                    submitBtn.disabled = false;
                    return;
                }

                if (activeRow) {
                    const collectedCell = activeRow.querySelector('.collected-amount');
                    const dueCell = activeRow.querySelector('.due-amount');
                    const statusCell = activeRow.querySelector('.payment-status');
                    const dueDateCell = activeRow.querySelector('.due-date');
                    const actionCell = activeRow.lastElementChild;

                    if (collectedCell) collectedCell.textContent = '₹' + Number(result.collected_amount || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    if (dueCell) dueCell.textContent = '₹' + Number(result.due_amount || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    if (dueDateCell) dueDateCell.textContent = result.due_amount > 0 ? document.getElementById('update_payment_date').value : '';
                    if (statusCell) {
                        const status = String(result.payment_status || '').toLowerCase();
                        const badgeClass = status === 'paid' ? 'bg-success' : (status === 'partial' ? 'bg-warning text-dark' : 'bg-danger');
                        statusCell.innerHTML = '<span class="badge ' + badgeClass + '">' + status.charAt(0).toUpperCase() + status.slice(1) + '</span>';
                    }
                    if (actionCell) {
                        if (Number(result.due_amount || 0) <= 0) {
                            actionCell.innerHTML = '<span class="badge bg-success-subtle text-success">Closed</span>';
                        } else {
                            const button = actionCell.querySelector('.open-update-due');
                            if (button) {
                                button.dataset.currentDue = Number(result.due_amount || 0).toFixed(2);
                                button.dataset.currentCollected = Number(result.collected_amount || 0).toFixed(2);
                            }
                        }
                    }
                }

                showAlert(result.message || 'Due updated successfully.', 'success');
                if (modal) modal.hide();
                window.setTimeout(() => window.location.reload(), 600);
            } catch (error) {
                showAlert('Unable to update due right now.', 'danger');
            } finally {
                submitBtn.disabled = false;
            }
        });
    })();
</script>
</body>
</html>
