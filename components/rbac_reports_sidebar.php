<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    return;
}

require_once __DIR__ . '/../collections_reporting.php';
ensureCollectionsReportingTables();

$role = $_SESSION['role'];
$current_page = basename($_SERVER['PHP_SELF'] ?? '');
$dashboard_link = $role === 'superadmin' ? 'superadmin_dashboard.php' : ($role === 'admin' ? 'dashboard_advanced.php' : 'user_dashboard.php');
$report_users = getCollectionActiveUsers();
?>
<style>
    .rbac-sidebar {
        position: fixed;
        top: 0;
        left: 0;
        width: 272px;
        height: 100vh;
        background: linear-gradient(180deg, #0f172a 0%, #111827 100%);
        color: #fff;
        z-index: 1030;
        overflow-y: auto;
        transition: width 0.25s ease, transform 0.25s ease;
        box-shadow: 0 12px 36px rgba(15, 23, 42, 0.28);
    }
    .rbac-sidebar.is-collapsed {
        width: 88px;
    }
    .rbac-sidebar .brand {
        padding: 1.35rem 1.25rem 1rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        border-bottom: 1px solid rgba(148, 163, 184, 0.18);
    }
    .rbac-sidebar .brand-copy {
        display: flex;
        align-items: center;
        gap: 0.9rem;
        min-width: 0;
    }
    .rbac-sidebar .brand-badge {
        width: 42px;
        height: 42px;
        border-radius: 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #3b82f6, #06b6d4);
        color: #fff;
        flex-shrink: 0;
    }
    .rbac-sidebar .brand-text {
        min-width: 0;
    }
    .rbac-sidebar .brand-title {
        font-size: 1.02rem;
        font-weight: 700;
        line-height: 1.15;
    }
    .rbac-sidebar .brand-subtitle {
        font-size: 0.78rem;
        color: #94a3b8;
    }
    .rbac-sidebar .sidebar-toggle {
        border: 0;
        width: 38px;
        height: 38px;
        border-radius: 12px;
        background: rgba(148, 163, 184, 0.12);
        color: #e2e8f0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .rbac-sidebar .sidebar-toggle:hover {
        background: rgba(148, 163, 184, 0.22);
    }
    .rbac-sidebar .nav-wrap {
        padding: 1rem 0.85rem 1.25rem;
    }
    .rbac-sidebar .nav-section {
        padding: 0.85rem 0.75rem 0.45rem;
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.12em;
        color: #64748b;
        font-weight: 700;
    }
    .rbac-sidebar .nav-link {
        color: #cbd5e1;
        display: flex;
        align-items: center;
        gap: 0.9rem;
        padding: 0.82rem 0.95rem;
        text-decoration: none;
        border-radius: 14px;
        margin-bottom: 0.28rem;
        transition: all 0.2s ease;
    }
    .rbac-sidebar .nav-link:hover,
    .rbac-sidebar .nav-link.active {
        color: #fff;
        background: rgba(59, 130, 246, 0.18);
        box-shadow: inset 0 0 0 1px rgba(59, 130, 246, 0.32);
    }
    .rbac-sidebar .nav-link-icon {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
    }
    .rbac-sidebar .nav-label {
        white-space: nowrap;
    }
    .rbac-sidebar .sidebar-cta {
        margin: 0.85rem;
        padding: 1rem;
        border-radius: 18px;
        background: linear-gradient(135deg, rgba(14, 165, 233, 0.22), rgba(59, 130, 246, 0.18));
        border: 1px solid rgba(96, 165, 250, 0.26);
    }
    .rbac-sidebar .sidebar-cta h6 {
        margin-bottom: 0.45rem;
        font-size: 0.95rem;
        font-weight: 700;
    }
    .rbac-sidebar .sidebar-cta p {
        margin-bottom: 0.85rem;
        color: #cbd5e1;
        font-size: 0.82rem;
    }
    .rbac-sidebar.is-collapsed .brand-text,
    .rbac-sidebar.is-collapsed .nav-section,
    .rbac-sidebar.is-collapsed .nav-label,
    .rbac-sidebar.is-collapsed .sidebar-cta {
        display: none;
    }
    .rbac-sidebar.is-collapsed .brand {
        justify-content: center;
        gap: 0.5rem;
    }
    .rbac-sidebar.is-collapsed .brand-copy {
        justify-content: center;
    }
    .rbac-sidebar.is-collapsed .nav-link {
        justify-content: center;
        padding-left: 0.75rem;
        padding-right: 0.75rem;
    }
    body.rbac-reports-layout {
        padding-left: 272px;
        transition: padding-left 0.25s ease;
    }
    body.rbac-reports-layout.sidebar-collapsed {
        padding-left: 88px;
    }
    @media (max-width: 768px) {
        .rbac-sidebar,
        .rbac-sidebar.is-collapsed {
            position: static;
            width: 100%;
            height: auto;
        }
        body.rbac-reports-layout,
        body.rbac-reports-layout.sidebar-collapsed {
            padding-left: 0;
        }
    }
</style>

<nav class="rbac-sidebar" id="rbacReportsSidebar">
    <div class="brand">
        <div class="brand-copy">
            <div class="brand-badge"><i data-lucide="wallet-cards"></i></div>
            <div class="brand-text">
                <div class="brand-title">Revenue Control</div>
                <div class="brand-subtitle">Role-aware finance workspace</div>
            </div>
        </div>
        <button type="button" class="sidebar-toggle" id="rbacSidebarToggle" aria-label="Toggle menu">
            <i data-lucide="panel-left-close"></i>
        </button>
    </div>

    <div class="sidebar-cta">
        <h6>Project Closing & Revenue Entry</h6>
        <p>Log project value, payment received, and pending balance in one step.</p>
        <button type="button" class="btn btn-sm btn-light w-100 fw-semibold" data-bs-toggle="modal" data-bs-target="#projectRevenueEntryModal">
            Add Revenue Entry
        </button>
    </div>

    <div class="nav-wrap">
        <div class="nav-section">Workspace</div>
        <a class="nav-link <?php echo $current_page === basename($dashboard_link) ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($dashboard_link); ?>">
            <i class="nav-link-icon" data-lucide="layout-dashboard"></i><span class="nav-label">Dashboard</span>
        </a>
        <a class="nav-link <?php echo $current_page === 'sales_collections_report.php' ? 'active' : ''; ?>" href="sales_collections_report.php">
            <i class="nav-link-icon" data-lucide="badge-indian-rupee"></i><span class="nav-label">Sale/Collection Reports</span>
        </a>
        <?php if ($role === 'admin' || $role === 'superadmin'): ?>
            <a class="nav-link <?php echo $current_page === 'monthly_collections_report.php' ? 'active' : ''; ?>" href="monthly_collections_report.php">
                <i class="nav-link-icon" data-lucide="bar-chart-3"></i><span class="nav-label">Monthly Collections</span>
            </a>
        <?php endif; ?>
        <a class="nav-link <?php echo $current_page === 'pending_dues_report.php' ? 'active' : ''; ?>" href="pending_dues_report.php">
            <i class="nav-link-icon" data-lucide="badge-alert"></i><span class="nav-label">Pending Dues</span>
        </a>
        <?php if ($role === 'admin' || $role === 'superadmin'): ?>
            <a class="nav-link <?php echo $current_page === 'user_activity_reports.php' ? 'active' : ''; ?>" href="user_activity_reports.php">
                <i class="nav-link-icon" data-lucide="activity"></i><span class="nav-label">User Activity Reports</span>
            </a>
        <?php endif; ?>

        <?php if ($role === 'superadmin'): ?>
            <div class="nav-section">Administration</div>
            <a class="nav-link <?php echo $current_page === 'system_settings.php' ? 'active' : ''; ?>" href="system_settings.php">
                <i class="nav-link-icon" data-lucide="settings-2"></i><span class="nav-label">System Settings</span>
            </a>
            <a class="nav-link" href="superadmin_dashboard.php#users">
                <i class="nav-link-icon" data-lucide="users-round"></i><span class="nav-label">Global User Management</span>
            </a>
        <?php endif; ?>

        <div class="nav-section">Session</div>
        <a class="nav-link" href="logout.php">
            <i class="nav-link-icon" data-lucide="log-out"></i><span class="nav-label">Logout</span>
        </a>
    </div>
</nav>

<div class="modal fade" id="projectRevenueEntryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold">Project Closing & Revenue Entry</h5>
                    <div class="text-muted small">Users can log their own sales. Admins and superadmins can attribute revenue to any team member.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-3">
                <form id="projectRevenueEntryForm" class="row g-3">
                    <input type="hidden" name="action" value="save_project_revenue">
                    <?php if ($role !== 'user'): ?>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Revenue Owner</label>
                            <select name="owner_user_id" class="form-select" required>
                                <option value="">Choose team member</option>
                                <?php foreach ($report_users as $report_user): ?>
                                    <option value="<?php echo (int)$report_user['id']; ?>">
                                        <?php echo htmlspecialchars($report_user['name'] . ' (' . $report_user['role'] . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Project Name</label>
                        <input type="text" name="project_name" class="form-control" placeholder="Project / client name" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Total Contract Value</label>
                        <input type="number" step="0.01" min="0" name="total_contract_value" id="totalContractValueField" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Amount Collected</label>
                        <input type="number" step="0.01" min="0" name="amount_collected" id="amountCollectedField" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Payment Date</label>
                        <input type="date" name="payment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Remaining Balance</label>
                        <input type="text" id="remainingBalanceField" class="form-control" value="₹0.00" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Payment State</label>
                        <input type="text" id="projectPaymentStateField" class="form-control" value="Paid" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">RBAC Scope</label>
                        <input type="text" class="form-control" value="<?php echo $role === 'user' ? 'Own revenue only' : 'Can attribute to team'; ?>" readonly>
                    </div>
                </form>
                <div class="alert alert-danger d-none mt-3 mb-0" id="projectRevenueEntryError"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveProjectRevenueEntryBtn">Save Revenue Entry</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.body.classList.add('rbac-reports-layout');

    const sidebar = document.getElementById('rbacReportsSidebar');
    const toggleButton = document.getElementById('rbacSidebarToggle');
    const sidebarStateKey = 'crm_rbac_reports_sidebar_state';

    const applySidebarState = (collapsed) => {
        if (!sidebar) return;
        sidebar.classList.toggle('is-collapsed', collapsed);
        document.body.classList.toggle('sidebar-collapsed', collapsed);
        if (window.lucide) {
            lucide.createIcons();
        }
    };

    const savedState = localStorage.getItem(sidebarStateKey);
    applySidebarState(savedState === 'collapsed');

    if (toggleButton) {
        toggleButton.addEventListener('click', function () {
            const collapsed = !sidebar.classList.contains('is-collapsed');
            localStorage.setItem(sidebarStateKey, collapsed ? 'collapsed' : 'expanded');
            applySidebarState(collapsed);
        });
    }

    const totalField = document.getElementById('totalContractValueField');
    const collectedField = document.getElementById('amountCollectedField');
    const remainingField = document.getElementById('remainingBalanceField');
    const paymentStateField = document.getElementById('projectPaymentStateField');
    const recalcRemainingBalance = () => {
        const total = parseFloat(totalField ? totalField.value || '0' : '0');
        const collected = parseFloat(collectedField ? collectedField.value || '0' : '0');
        const remaining = Math.max(total - collected, 0);
        if (remainingField) {
            remainingField.value = '₹' + remaining.toFixed(2);
        }
        if (paymentStateField) {
            paymentStateField.value = remaining <= 0 ? 'Paid' : (collected > 0 ? 'Partial / Pending Due' : 'Unpaid / Pending Due');
        }
    };

    if (totalField) totalField.addEventListener('input', recalcRemainingBalance);
    if (collectedField) collectedField.addEventListener('input', recalcRemainingBalance);
    recalcRemainingBalance();

    const saveButton = document.getElementById('saveProjectRevenueEntryBtn');
    const revenueForm = document.getElementById('projectRevenueEntryForm');
    const errorBox = document.getElementById('projectRevenueEntryError');
    if (saveButton && revenueForm) {
        saveButton.addEventListener('click', function () {
            const formData = new FormData(revenueForm);
            fetch('collections_actions.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('projectRevenueEntryModal'));
                    if (modal) modal.hide();
                    window.location.reload();
                    return;
                }
                if (errorBox) {
                    errorBox.classList.remove('d-none');
                    errorBox.textContent = data.message || 'Unable to save revenue entry.';
                }
            })
            .catch(() => {
                if (errorBox) {
                    errorBox.classList.remove('d-none');
                    errorBox.textContent = 'Unable to save revenue entry.';
                }
            });
        });
    }

    if (window.lucide) {
        lucide.createIcons();
    }
});
</script>
