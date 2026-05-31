<?php
session_start();

if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
    header('Location: login.php');
    exit;
}

$role = $_SESSION['role'];
$username = $_SESSION['username'] ?? 'User';
$full_name = $_SESSION['full_name'] ?? $username;
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lead Marks - Infinite Vision CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: #f5f7fb;
            color: #111827;
        }
        .page-shell {
            min-height: 100vh;
        }
        .page-content {
            padding: 2rem;
        }
        .page-card {
            border: 0;
            border-radius: 22px;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
        }
        .summary-tile {
            border-radius: 18px;
            background: linear-gradient(135deg, #111827 0%, #1f2937 100%);
            color: #fff;
            padding: 1.25rem 1.4rem;
        }
        .mark-card {
            border: 1px solid #e5e7eb;
            border-radius: 18px;
            padding: 1.1rem 1.15rem;
            background: #fff;
            transition: box-shadow 0.2s ease, transform 0.2s ease;
        }
        .mark-grid {
            display: grid;
            grid-template-columns: minmax(220px, 1.3fr) minmax(140px, 0.8fr) minmax(120px, 0.7fr) minmax(180px, 0.9fr) minmax(260px, 1.8fr) auto;
            gap: 1rem;
            align-items: start;
        }
        .mark-column-label {
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #6b7280;
            font-weight: 700;
            margin-bottom: 0.35rem;
        }
        .mark-value {
            color: #111827;
            font-weight: 600;
        }
        .mark-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 26px rgba(15, 23, 42, 0.08);
        }
        .mark-message {
            color: #374151;
            white-space: pre-wrap;
        }
        .mark-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            justify-content: flex-end;
        }
        .mark-table-head {
            display: grid;
            grid-template-columns: minmax(220px, 1.3fr) minmax(140px, 0.8fr) minmax(120px, 0.7fr) minmax(180px, 0.9fr) minmax(260px, 1.8fr) auto;
            gap: 1rem;
            padding: 0 1.1rem 0.8rem;
            color: #6b7280;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-weight: 700;
        }
        .user-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 260px;
            height: 100vh;
            background: #1f2937;
            color: #fff;
            z-index: 1030;
            overflow-y: auto;
        }
        .user-sidebar .sidebar-header {
            padding: 1.5rem;
            border-bottom: 1px solid rgba(255,255,255,0.08);
        }
        .user-sidebar .sidebar-brand {
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            font-size: 1.25rem;
        }
        .user-sidebar .nav-item-link {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            color: #9ca3af;
            text-decoration: none;
            padding: 0.85rem 1.5rem;
            border-left: 3px solid transparent;
        }
        .user-sidebar .nav-item-link:hover,
        .user-sidebar .nav-item-link.active {
            color: #fff;
            background: rgba(255,255,255,0.06);
            border-left-color: #2563eb;
        }
        body.user-mark-page {
            padding-left: 260px;
        }
        body.user-mark-page .page-content {
            padding: 2rem;
        }
        @media (max-width: 992px) {
            body.user-mark-page {
                padding-left: 0;
            }
            .user-sidebar {
                transform: translateX(-100%);
            }
            .mark-grid,
            .mark-table-head {
                grid-template-columns: 1fr;
            }
            .mark-actions {
                justify-content: flex-start;
            }
        }
    </style>
</head>
<body class="<?php echo $role === 'user' ? 'user-mark-page' : ''; ?>">
<?php if ($role === 'superadmin'): ?>
    <?php include 'components/superadmin_sidebar.php'; ?>
<?php elseif ($role === 'admin'): ?>
    <?php include 'components/admin_sidebar.php'; ?>
<?php else: ?>
    <nav class="user-sidebar">
        <div class="sidebar-header">
            <a href="user_dashboard.php" class="sidebar-brand"><i class="fas fa-rocket me-2 text-primary"></i>CRM Pro</a>
            <div class="mt-3">
                <div class="fw-bold"><?php echo htmlspecialchars($full_name); ?></div>
                <div class="small text-secondary">User Account</div>
            </div>
        </div>
        <div class="py-3">
            <a href="user_dashboard.php" class="nav-item-link"><i class="fas fa-home"></i>Dashboard</a>
            <a href="leads_user.php" class="nav-item-link"><i class="fas fa-list"></i>My Leads</a>
            <a href="reports_hub.php" class="nav-item-link"><i class="fas fa-chart-pie"></i>Reports</a>
            <a href="sales_collections_report.php" class="nav-item-link"><i class="fas fa-money-check-dollar"></i>My Sales & Collections</a>
            <a href="pending_dues_report.php" class="nav-item-link"><i class="fas fa-triangle-exclamation"></i>My Pending Dues</a>
            <a href="task_manager.php" class="nav-item-link"><i class="fas fa-tasks"></i>Tasks</a>
            <a href="personal_notes.php" class="nav-item-link"><i class="fas fa-sticky-note"></i>Notes</a>
            <a href="lead_marks.php" class="nav-item-link active"><i class="fas fa-bookmark"></i>Lead Marks</a>
            <a href="email_logs.php" class="nav-item-link"><i class="fas fa-envelope"></i>Emails</a>
            <a href="notifications.php" class="nav-item-link"><i class="fas fa-bell"></i>Notifications</a>
            <a href="logout.php" class="nav-item-link text-danger mt-3"><i class="fas fa-sign-out-alt"></i>Logout</a>
        </div>
    </nav>
<?php endif; ?>

<div class="page-shell">
    <div class="page-content">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h1 class="h2 mb-1">Lead Marks</h1>
                <div class="text-muted">Track marked leads and quick messages without reminders.</div>
            </div>
            <a href="<?php echo $role === 'user' ? 'user_dashboard.php' : ($role === 'admin' ? 'dashboard_advanced.php' : 'superadmin_dashboard.php'); ?>" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
            </a>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="summary-tile">
                    <div class="small text-uppercase text-white-50 mb-2">Visible Marks</div>
                    <div class="display-6 fw-bold" id="marksCount">0</div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="card page-card h-100">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <div class="fw-bold">Lead mark feed</div>
                            <div class="text-muted small">Every mark saved from lead management lands here and pushes notifications to the related users.</div>
                        </div>
                        <button class="btn btn-dark" type="button" onclick="loadLeadMarks()">
                            <i class="fas fa-rotate me-2"></i>Refresh
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card page-card">
            <div class="card-body p-4">
                <div class="mark-table-head">
                    <div>Lead</div>
                    <div>Date</div>
                    <div>Time</div>
                    <div>Marked By</div>
                    <div>Message</div>
                    <div>Actions</div>
                </div>
                <div id="marksList" class="d-grid gap-3">
                    <div class="text-center text-muted py-5">
                        <i class="fas fa-spinner fa-spin me-2"></i>Loading lead marks...
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function renderMarks(marks) {
        const list = document.getElementById('marksList');
        document.getElementById('marksCount').textContent = marks.length;

        if (!marks.length) {
            list.innerHTML = `
                <div class="text-center text-muted py-5">
                    <i class="fas fa-bookmark fa-2x mb-3"></i>
                    <div>No lead marks found yet.</div>
                </div>`;
            return;
        }

        list.innerHTML = marks.map(function(mark) {
            return `
                <div class="mark-card" data-mark-id="${Number(mark.id) || 0}">
                    <div class="mark-grid">
                        <div>
                            <div class="mark-column-label">Lead Name</div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="badge bg-dark-subtle text-dark">Lead #${Number(mark.lead_id) || 0}</span>
                                <span class="mark-value">${escapeHtml(mark.lead_name || 'Unknown Lead')}</span>
                            </div>
                        </div>
                        <div>
                            <div class="mark-column-label">Date</div>
                            <div class="mark-value">${escapeHtml(mark.created_date || '-')}</div>
                        </div>
                        <div>
                            <div class="mark-column-label">Time</div>
                            <div class="mark-value">${escapeHtml(mark.created_time || '-')}</div>
                        </div>
                        <div>
                            <div class="mark-column-label">Marked By</div>
                            <div class="mark-value">${escapeHtml(mark.marked_by_name || 'CRM user')}</div>
                        </div>
                        <div>
                            <div class="mark-column-label">Message</div>
                            <div class="mark-message">${escapeHtml(mark.message || '')}</div>
                        </div>
                        <div class="mark-actions">
                            <a class="btn btn-sm btn-primary" href="${escapeHtml(mark.lead_link || '#')}">
                                <i class="fas fa-arrow-up-right-from-square me-1"></i>Open Lead
                            </a>
                            ${mark.can_delete ? `<button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteMark(${Number(mark.id) || 0})"><i class="fas fa-trash me-1"></i>Delete</button>` : ''}
                        </div>
                    </div>
                </div>`;
        }).join('');
    }

    function loadLeadMarks() {
        fetch('mark_actions.php?action=get_marks')
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (!data.success) {
                    throw new Error(data.message || 'Unable to load lead marks');
                }
                renderMarks(Array.isArray(data.marks) ? data.marks : []);
            })
            .catch(function(error) {
                console.error(error);
                document.getElementById('marksList').innerHTML = `
                    <div class="alert alert-danger mb-0">
                        Failed to load lead marks. Please refresh the page.
                    </div>`;
            });
    }

    function deleteMark(markId) {
        if (!markId || !confirm('Delete this lead mark?')) {
            return;
        }

        const formData = new FormData();
        formData.append('action', 'delete_mark');
        formData.append('mark_id', markId);

        fetch('mark_actions.php', { method: 'POST', body: formData })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (!data.success) {
                    throw new Error(data.message || 'Unable to delete lead mark');
                }
                loadLeadMarks();
            })
            .catch(function(error) {
                console.error(error);
                alert(error.message || 'Failed to delete lead mark');
            });
    }

    loadLeadMarks();
</script>
</body>
</html>
