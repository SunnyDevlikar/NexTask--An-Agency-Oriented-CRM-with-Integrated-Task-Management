<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
include 'db.php';
require_role(['superadmin']);

$counts = getDashboardCounts();
$statusCounts = getLeadStatusCounts();
$recent = getRecentActivities(15);
$admins = getAdmins();
$users = getAllUsers(500);
$campaigns = getCampaigns();
$campaignAdminAssignments = getCampaignAdminAssignments();
$adminOnlyUsers = array_values(array_filter($admins, function ($admin) {
    return ($admin['role'] ?? '') === 'admin' && ($admin['status'] ?? 'active') === 'active';
}));

$branches = [];
try {
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->query("SELECT * FROM companies ORDER BY name ASC");
        $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $res = $conn->query("SELECT * FROM companies ORDER BY name ASC");
        while ($row = $res->fetch_assoc()) { $branches[] = $row; }
    }
} catch (Exception $e) { }

$stats = getDashboardStats();
$communicationStats = getLeadCommunicationActivityCounts('superadmin', (int)($_SESSION['user_id'] ?? 0));
$monthlyData = $stats['monthly_data'];
$monthLabels = array_map(function($m) { return date('M Y', strtotime($m['month'] . '-01')); }, $monthlyData);
$monthlyLeads = array_map(function($m) { return $m['created']; }, $monthlyData);
$monthlyConverted = array_map(function($m) { return $m['converted']; }, $monthlyData);
$superadmin_projection = buildRevenueProjectionSeriesFromLeads(getLeadsAdvanced((int)($_SESSION['user_id'] ?? 0), 'superadmin', []));
$revenueData = $superadmin_projection['projection_values'];
$revenueWeightedTotal = (float)($superadmin_projection['weighted_projection_total'] ?? 0);
$revenuePipelineTotal = (float)($superadmin_projection['open_pipeline_total'] ?? 0);

$sourceData = [];
if (isset($db_type) && $db_type === 'pdo') {
    $stmt = $pdo->query("SELECT source, COUNT(*) as c FROM leads GROUP BY source");
    foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $sourceData[$row['source']] = (int)$row['c'];
    }
} else {
    $res = $conn->query("SELECT source, COUNT(*) as c FROM leads GROUP BY source");
    while($row = $res->fetch_assoc()) {
        $sourceData[$row['source']] = (int)$row['c'];
    }
}
$sourceLabels = array_map(function($k){return ucfirst($k);}, array_keys($sourceData));
$sourceDataArr = array_values($sourceData);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Dashboard - NexTask CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .chart-container { background: white; border-radius: 12px; padding: 2rem; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); margin-bottom: 2rem; height: 400px; }
        .stat-card { background: white; border-radius: 12px; padding: 1.5rem; text-align: center; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05); }
        #sidebar-toggler {
            position: fixed;
            top: 10px;
            left: 260px;
            z-index: 1031;
            transition: all 0.3s;
        }
         #sidebar-toggler.expanded {
            left: 10px;
        }
    </style>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <?php include 'components/superadmin_sidebar.php'; ?>
    <div id="content">
        <!-- <button id="sidebar-toggler" class="btn btn-primary"><i class="fa fa-bars"></i></button> -->
        <div class="container-fluid py-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1><i class="fas fa-chart-pie me-2"></i>Super Admin Dashboard</h1>
                <div class="d-flex align-items-center gap-2">
                    <div class="dropdown">
                        <button class="btn btn-outline-primary dropdown-toggle position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="notifDropdownBtn">
                            <i class="fas fa-bell"></i>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none" id="notifBadge" style="font-size:0.6rem; transform: translate(-30%, -30%) !important;">0</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow" id="notifList" style="width: 320px; max-height: 400px; overflow-y: auto;">
                            <li><h6 class="dropdown-header d-flex justify-content-between align-items-center">Notifications <button class="btn btn-sm btn-link py-0 px-1" onclick="markAllNotificationsRead(event)"><i class="fas fa-check-double"></i></button></h6></li>
                            <li><hr class="dropdown-divider"></li>
                            <li id="notifLoading"><a class="dropdown-item text-center text-muted" href="#"><i class="fas fa-spinner fa-spin"></i> Loading...</a></li>
                        </ul>
                    </div>
                    <button class="btn btn-outline-secondary" onclick="location.reload()"><i class="fas fa-sync me-1"></i>Refresh</button>
                    <a href="logout.php" class="btn btn-outline-danger ms-2"><i class="fas fa-sign-out-alt me-1"></i>Logout</a>
                </div>
            </div>

            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    Operation completed successfully!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($_GET['error']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row mb-4">
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Total Leads</h6><h3 class="text-primary" id="totalLeadsCount"><?php echo $stats['total_leads'] ?? 0; ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Contacted</h6><h3 class="text-info" id="contactedLeadsCount"><?php echo $statusCounts['contacted'] ?? 0; ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Qualified</h6><h3 class="text-warning" id="qualifiedLeadsCount"><?php echo $statusCounts['qualified'] ?? 0; ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Proposal Sent</h6><h3 class="text-secondary" id="proposalSentLeadsCount"><?php echo $statusCounts['proposal_sent'] ?? 0; ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Hot</h6><h3 class="text-danger" id="hotLeadsCount"><?php echo $statusCounts['hot'] ?? 0; ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Warm</h6><h3 class="text-warning" id="warmLeadsCount"><?php echo $statusCounts['warm'] ?? 0; ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Cold</h6><h3 class="text-info" id="coldLeadsCount"><?php echo $statusCounts['cold'] ?? 0; ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Converted</h6><h3 class="text-success" id="convertedLeadsCount"><?php echo $statusCounts['converted'] ?? 0; ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Lost</h6><h3 class="text-danger" id="lostLeadsCount"><?php echo $statusCounts['lost'] ?? 0; ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Calls Done</h6><h3 class="text-success" id="callsDoneCount"><?php echo (int)($communicationStats['calls_done'] ?? 0); ?></h3></div></div>
                <div class="col-md-2 col-6 mb-3"><div class="stat-card"><h6 class="text-muted">Google Meets</h6><h3 class="text-primary" id="googleMeetsCount"><?php echo (int)($communicationStats['google_meets_done'] ?? 0); ?></h3></div></div>
            </div>

            <section id="analytics">
                <div class="row mb-4">
                    <div class="col-lg-4">
                        <div class="chart-container">
                            <h5>Lead Trends</h5>
                            <canvas id="leadsChart"></canvas>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="chart-container">
                            <h5>Leads by Campaign</h5>
                            <canvas id="sourceChart"></canvas>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="chart-container">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h5 class="mb-0">Revenue Projection</h5>
                                <small class="text-muted">Weighted: ₹<?php echo number_format($revenueWeightedTotal, 0); ?></small>
                            </div>
                            <div class="small text-muted mb-2">Open pipeline: ₹<?php echo number_format($revenuePipelineTotal, 0); ?></div>
                            <canvas id="revenueChart"></canvas>
                        </div>
                    </div>
                </div>
            </section>

        <section id="task-manager" class="mb-5">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3><i class="fas fa-tasks me-2"></i>Task Manager</h3>
                    <a href="task_manager.php" class="btn btn-primary">
                    <i class="fas fa-external-link-alt me-2"></i>Open Task Manager
                </a>
            </div>
        </section>






        <section id="lead-management" class="mb-5">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3>Lead Management</h3>
                <div>
                    <a href="leads_advanced.php" class="btn btn-outline-primary me-2">
                        <i class="fas fa-list me-2"></i>View All Leads
                    </a>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#importLeadsModal">
                        <i class="fas fa-file-import me-2"></i>Import Leads
                    </button>
                </div>
            </div>
             <?php if (isset($_SESSION['import_status'])): ?>
                <div class="alert alert-<?php echo $_SESSION['import_status']['success'] ? 'success' : 'danger'; ?> alert-dismissible fade show" role="alert">
                    <?php echo $_SESSION['import_status']['message']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php unset($_SESSION['import_status']); ?>
            <?php endif; ?>

        </section>

        <section id="campaign-admin-allocation" class="mb-5">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3><i class="fas fa-user-shield me-2"></i>Admin Campaign Allocation</h3>
                <a href="campaign_manager.php" class="btn btn-outline-primary">
                    <i class="fas fa-bullhorn me-2"></i>Open Campaign Manager
                </a>
            </div>

            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-white fw-semibold">Assign Campaign To Admin</div>
                        <div class="card-body">
                            <form method="POST" action="campaign_actions.php" class="d-flex flex-column gap-3">
                                <input type="hidden" name="action" value="assign_campaign_to_admin">
                                <select name="campaign_id" class="form-select" required>
                                    <option value="">Choose a campaign...</option>
                                    <?php foreach ($campaigns as $campaignOption): ?>
                                        <option value="<?php echo (int)$campaignOption['id']; ?>">
                                            <?php echo htmlspecialchars($campaignOption['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <select name="admin_user_id" class="form-select" required>
                                    <option value="">Choose an admin...</option>
                                    <?php foreach ($adminOnlyUsers as $adminOption): ?>
                                        <option value="<?php echo (int)$adminOption['id']; ?>">
                                            <?php echo htmlspecialchars(($adminOption['full_name'] ?: $adminOption['username']) . ' (' . $adminOption['email'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-user-plus me-2"></i>Assign Campaign
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-white fw-semibold">Remove Campaign From Admin</div>
                        <div class="card-body">
                            <form method="POST" action="campaign_actions.php" class="d-flex flex-column gap-3">
                                <input type="hidden" name="action" value="unassign_campaign_from_admin">
                                <select name="campaign_id" class="form-select" required>
                                    <option value="">Choose a campaign...</option>
                                    <?php foreach ($campaigns as $campaignOption): ?>
                                        <option value="<?php echo (int)$campaignOption['id']; ?>">
                                            <?php echo htmlspecialchars($campaignOption['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <select name="admin_user_id" class="form-select" required>
                                    <option value="">Choose an admin...</option>
                                    <?php foreach ($adminOnlyUsers as $adminOption): ?>
                                        <option value="<?php echo (int)$adminOption['id']; ?>">
                                            <?php echo htmlspecialchars(($adminOption['full_name'] ?: $adminOption['username']) . ' (' . $adminOption['email'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-outline-danger">
                                    <i class="fas fa-user-minus me-2"></i>Remove Assignment
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mt-4">
                <div class="card-header bg-white fw-semibold">Current Admin Campaign Assignments</div>
                <div class="card-body">
                    <?php if (empty($campaignAdminAssignments)): ?>
                        <div class="text-muted">No campaigns are currently assigned to admins.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Campaign</th>
                                        <th>Admin</th>
                                        <th>Email</th>
                                        <th>Assigned By</th>
                                        <th>Assigned At</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($campaignAdminAssignments as $assignment): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($assignment['campaign_name'] ?? ''); ?></strong></td>
                                            <td><?php echo htmlspecialchars(($assignment['full_name'] ?: $assignment['username']) ?? ''); ?></td>
                                            <td><?php echo htmlspecialchars($assignment['email'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars($assignment['assigned_by_name'] ?? 'System'); ?></td>
                                            <td><?php echo !empty($assignment['assigned_at']) ? date('M d, Y h:i A', strtotime($assignment['assigned_at'])) : '-'; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section id="recent" class="mb-5">
            <h3><i class="fas fa-history me-2"></i>Recent Activities</h3>
            <div class="list-group">
                <?php foreach($recent as $act): ?>
                <div class="list-group-item">
                    <div class="d-flex justify-content-between">
                        <div><strong><?php echo htmlspecialchars($act['user_name'] ?? 'System'); ?></strong> <span class="text-muted"><?php echo htmlspecialchars($act['activity_type'] ?? ''); ?></span><div><?php echo htmlspecialchars($act['title'] ?? ''); ?></div></div>
                        <div class="text-muted small"><?php echo htmlspecialchars($act['activity_date']); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section id="admins" class="mb-5">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3>Admin Management</h3>
                <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addAdminModal"><i class="fas fa-plus me-2"></i>Add Admin</button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead class="table-light"><tr><th>Name</th><th>Email</th><th>Branch</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php foreach($admins as $a): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($a['full_name'] ?? $a['username']); ?></strong></td>
                            <td><?php echo htmlspecialchars($a['email']); ?></td>
                            <td><?php echo htmlspecialchars($a['branch'] ?? 'Main'); ?></td>
                            <td><span class="badge <?php echo ($a['status']==='active') ? 'bg-success' : 'bg-warning'; ?>"><?php echo ucfirst($a['status']); ?></span></td>
                            <td><button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#editAdminModal" onclick="editAdmin(<?php echo htmlspecialchars(json_encode($a)); ?>)"><i class="fas fa-edit"></i></button></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section id="users" class="mb-5">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3>User Management</h3>
                <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addUserModal"><i class="fas fa-user-plus me-2"></i>Add User</button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead class="table-light"><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php foreach($users as $u): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($u['full_name'] ?? $u['username']); ?></strong></td>
                            <td><?php echo htmlspecialchars($u['email']); ?></td>
                            <td><span class="badge bg-secondary"><?php echo ucfirst($u['role']); ?></span></td>
                            <td><span class="badge <?php echo ($u['status']==='active') ? 'bg-success' : 'bg-warning'; ?>><?php echo ucfirst($u['status']); ?></span></td>
                            <td>
                                <div class="btn-group" role="group">
                                    <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#editUserModal" onclick='editUser(<?php echo htmlspecialchars(json_encode($u)); ?>)'><i class="fas fa-edit"></i></button>
                                    <form method="POST" action="admin_actions.php" style="display:inline;margin:0;padding:0;">
                                        <input type="hidden" name="action" value="toggle_user">
                                        <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-warning" title="Toggle status"><i class="fas fa-toggle-on"></i></button>
                                    </form>
                                    <form method="POST" action="admin_actions.php" style="display:inline;margin:0;padding:0;" onsubmit="return confirm('Delete user <?php echo htmlspecialchars($u['username']); ?>?');">
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <!-- Modals -->
    <div class="modal fade" id="addAdminModal" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content">
            <form method="POST" action="admin_actions.php">
                <input type="hidden" name="action" value="create_admin">
                <input type="hidden" name="role" value="admin">
                <div class="modal-header bg-success text-white"><h5 class="modal-title">Add New Admin</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                        <div class="mb-3"><label class="form-label">Full Name</label><input class="form-control" name="full_name" placeholder="e.g. John Doe"></div>
                        <div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="username" required></div>
                        <div class="mb-3"><label class="form-label">Email</label><input class="form-control" name="email" type="email" required></div>
                        <div class="mb-3"><label class="form-label">Password</label><input class="form-control" name="password" type="password" required></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success">Create</button></div>
            </form>
        </div></div>
    </div>

    <div class="modal fade" id="editAdminModal" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content">
            <form method="POST" action="admin_actions.php">
                <input type="hidden" name="action" value="update_admin">
                <input type="hidden" name="id" id="editAdminId">
                <div class="modal-header bg-info text-white"><h5 class="modal-title">Edit Admin</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Full Name</label><input class="form-control" name="full_name" id="editAdminFullName"></div>
                    <div class="mb-3"><label class="form-label">Email</label><input class="form-control" name="email" type="email" id="editAdminEmail"></div>
                    <div class="mb-3"><label class="form-label">Phone</label><input class="form-control" name="phone" id="editAdminPhone"></div>
                    <div class="mb-3"><label class="form-label">Branch</label><input class="form-control" name="branch" id="editAdminBranch"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-info">Update</button></div>
            </form>
        </div></div>
    </div>

    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content">
            <form method="POST" action="admin_actions.php">
                <input type="hidden" name="action" value="create_user">
                <div class="modal-header bg-success text-white"><h5 class="modal-title">Add New User</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Full Name</label><input class="form-control" name="full_name" placeholder="e.g. Jane Doe"></div>
                    <div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="username" required></div>
                    <div class="mb-3"><label class="form-label">Email</label><input class="form-control" name="email" type="email" required></div>
                    <div class="mb-3"><label class="form-label">Phone</label><input class="form-control" name="phone" type="text" placeholder="optional"></div>
                    <div class="mb-3"><label class="form-label">Branch</label><input class="form-control" name="branch" type="text" placeholder="optional"></div>
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select class="form-select" name="role" required>
                            <option value="user" selected>User</option>
                            <option value="admin">Admin</option>
                            <option value="superadmin">Super Admin</option>
                        </select>
                    </div>
                    <div class="mb-3"><label class="form-label">Password</label><input class="form-control" name="password" type="password" required></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success">Create</button></div>
            </form>
        </div></div>
    </div>

    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog"><div class="modal-content">
            <form method="POST" action="admin_actions.php">
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="id" id="editUserId">
                <div class="modal-header bg-info text-white"><h5 class="modal-title">Edit User</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Full Name</label><input class="form-control" name="full_name" id="editUserFullName"></div>
                    <div class="mb-3"><label class="form-label">Email</label><input class="form-control" name="email" type="email" id="editUserEmail"></div>
                    <div class="mb-3"><label class="form-label">Phone</label><input class="form-control" name="phone" id="editUserPhone"></div>
                    <div class="mb-3"><label class="form-label">Branch</label><input class="form-control" name="branch" id="editUserBranch"></div>
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select class="form-select" name="role" id="editUserRole" required>
                            <option value="user">User</option>
                            <option value="admin">Admin</option>
                            <option value="superadmin">Super Admin</option>
                        </select>
                    </div>
                    <div class="mb-3"><label class="form-label">Password (leave blank to keep)</label><input class="form-control" name="password" type="password" id="editUserPassword"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-info">Update</button></div>
            </form>
        </div></div>
    </div>

    <?php include 'components/import_modal.php'; ?>

    <!-- Assignment Modal on Login -->
    <div class="modal fade" id="assignmentModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-primary text-white border-0">
                    <h5 class="modal-title fw-bold"><i class="fas fa-bullhorn me-2"></i>New Assignments</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted mb-3">You have been assigned new leads or campaigns:</p>
                    <div id="assignmentModalBody"></div>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-primary px-4 fw-bold" data-bs-dismiss="modal" onclick="markAllNotificationsRead(event)">Acknowledge</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const monthLabels = <?php echo json_encode($monthLabels); ?>;
        const monthlyLeads = <?php echo json_encode($monthlyLeads); ?>;
        const monthlyConverted = <?php echo json_encode($monthlyConverted); ?>;
        const revenueData = <?php echo json_encode($revenueData); ?>;
        const sourceLabels = <?php echo json_encode($sourceLabels); ?>;
        const sourceDataArr = <?php echo json_encode($sourceDataArr); ?>;

        new Chart(document.getElementById('leadsChart'), {
            type: 'line', data: {labels: monthLabels, datasets: [{label: 'Created', data: monthlyLeads, borderColor: '#667eea', backgroundColor: 'rgba(102, 126, 234, 0.1)', borderWidth: 2, fill: true, tension: 0.4}, {label: 'Converted', data: monthlyConverted, borderColor: '#48bb78', backgroundColor: 'rgba(72, 187, 120, 0.1)', borderWidth: 2, fill: true, tension: 0.4}]},
            options: {responsive: true, maintainAspectRatio: false, plugins: {legend: {position: 'bottom'}}, scales: {y: {beginAtZero: true}}}
        });

        new Chart(document.getElementById('revenueChart'), {
            type: 'bar', data: {labels: monthLabels, datasets: [{label: 'Revenue (₹)', data: revenueData, backgroundColor: 'rgba(72, 187, 120, 0.3)', borderColor: '#48bb78', borderWidth: 2}]},
            options: {responsive: true, maintainAspectRatio: false, plugins: {legend: {display: true, position: 'bottom'}}, scales: {y: {beginAtZero: true}}}
        });

        new Chart(document.getElementById('sourceChart'), {
            type: 'doughnut', data: {labels: sourceLabels, datasets: [{data: sourceDataArr, backgroundColor: ['#667eea', '#f093fb', '#4facfe', '#43e97b', '#fa709a', '#fed7aa']}]},
            options: {responsive: true, maintainAspectRatio: false, cutout: '60%', plugins: {legend: {position: 'bottom'}}}
        });

        function editAdmin(admin) {
            document.getElementById('editAdminId').value = admin.id;
            document.getElementById('editAdminFullName').value = admin.full_name || '';
            document.getElementById('editAdminEmail').value = admin.email || '';
                    document.getElementById('editAdminPhone').value = admin.phone || '';
                    document.getElementById('editAdminBranch').value = admin.branch || '';
        }

        function editUser(user) {
            document.getElementById('editUserId').value = user.id;
            document.getElementById('editUserFullName').value = user.full_name || '';
            document.getElementById('editUserEmail').value = user.email || '';
            document.getElementById('editUserPhone').value = user.phone || '';
            document.getElementById('editUserBranch').value = user.branch || '';
            document.getElementById('editUserRole').value = user.role || 'user';
            document.getElementById('editUserPassword').value = '';
        }

        async function refreshSuperadminLeadStats() {
            try {
                const response = await fetch('ajax/superadmin_dashboard_stats.php', {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await response.json();
                if (!data.success) return;

                document.getElementById('totalLeadsCount').textContent = data.stats.total_leads ?? 0;
                document.getElementById('contactedLeadsCount').textContent = data.status_counts.contacted ?? 0;
                document.getElementById('qualifiedLeadsCount').textContent = data.status_counts.qualified ?? 0;
                document.getElementById('proposalSentLeadsCount').textContent = data.status_counts.proposal_sent ?? 0;
                document.getElementById('hotLeadsCount').textContent = data.status_counts.hot ?? 0;
                document.getElementById('warmLeadsCount').textContent = data.status_counts.warm ?? 0;
                document.getElementById('coldLeadsCount').textContent = data.status_counts.cold ?? 0;
                document.getElementById('convertedLeadsCount').textContent = data.status_counts.converted ?? 0;
                document.getElementById('lostLeadsCount').textContent = data.status_counts.lost ?? 0;
            } catch (error) {
                console.error('Failed to refresh dashboard stats:', error);
            }
        }

        async function refreshCommunicationStats() {
            try {
                const response = await fetch('ajax_communication_stats.php', {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await response.json();
                if (!data.success) return;
                const callsEl = document.getElementById('callsDoneCount');
                const meetsEl = document.getElementById('googleMeetsCount');
                if (callsEl) callsEl.textContent = data.stats.calls_done ?? 0;
                if (meetsEl) meetsEl.textContent = data.stats.google_meets_done ?? 0;
            } catch (error) {
                console.error('Failed to refresh communication stats:', error);
            }
        }

        setInterval(refreshSuperadminLeadStats, 15000);
        window.addEventListener('focus', refreshSuperadminLeadStats);
        setInterval(refreshCommunicationStats, 15000);
        window.addEventListener('focus', refreshCommunicationStats);
        
        const notificationStorageKey = 'crm_seen_notifications_<?php echo (int)($_SESSION['user_id'] ?? 0); ?>';
        function getSeenNotificationIds() {
            try { return JSON.parse(localStorage.getItem(notificationStorageKey) || '[]'); } catch (e) { return []; }
        }
        function setSeenNotificationIds(ids) {
            localStorage.setItem(notificationStorageKey, JSON.stringify(ids.slice(-100)));
        }
        function showRealtimeNotificationPopup(notification) {
            const title = notification.title || 'Notification';
            const message = notification.message || '';
            const toastHtml = `
                <div class="toast align-items-center text-bg-info border-0 show position-fixed top-0 end-0 m-3" role="alert" style="z-index:1099; min-width:320px; cursor:pointer;">
                    <div class="d-flex">
                        <div class="toast-body"><strong>${title}</strong><br><small>${message}</small></div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto"></button>
                    </div>
                </div>`;
            const wrapper = document.createElement('div');
            wrapper.innerHTML = toastHtml.trim();
            const toastEl = wrapper.firstChild;
            document.body.appendChild(toastEl);
            toastEl.addEventListener('click', function () {
                if (notification.link) window.location.href = notification.link;
            });
            toastEl.querySelector('.btn-close').addEventListener('click', function (event) {
                event.stopPropagation();
                toastEl.remove();
            });
            setTimeout(() => toastEl.remove(), 7000);
        }

        let isFirstLoad = true;
        // Notifications Logic
        function fetchNotifications() {
            fetch('ajax_notifications.php?action=get')
                .then(r => r.json())
                .then(data => {
                    if (!data.success) return;
                    const badge = document.getElementById('notifBadge');
                    if (data.unread_count > 0) {
                        badge.textContent = data.unread_count;
                        badge.classList.remove('d-none');
                    } else {
                        badge.classList.add('d-none');
                    }
                    
                    const list = document.getElementById('notifList');
                    Array.from(list.children).forEach((li, i) => { if(i > 1) li.remove(); });
                    
                    let unreadAssignments = [];

                    if (data.notifications.length === 0) {
                        list.innerHTML += '<li><a class="dropdown-item text-center text-muted" href="#">No notifications</a></li>';
                    } else {
                        data.notifications.forEach(n => {
                            const isUnread = n.is_read == 0;
                            if (isUnread && (n.title.toLowerCase().includes('assign') || n.message.toLowerCase().includes('assign') || n.title.toLowerCase().includes('campaign'))) {
                                unreadAssignments.push(n);
                            }
                            const bg = isUnread ? 'bg-light' : '';
                            const fw = isUnread ? 'fw-bold' : '';
                            const link = n.link ? n.link : '#';
                            list.innerHTML += `<li class="${bg}"><a class="dropdown-item text-wrap border-bottom py-2" href="${link}" onclick="markNotificationRead(${n.id}, event, '${link}')"><div class="${fw} mb-1">${n.title}</div><small class="text-muted d-block" style="white-space:normal">${n.message}</small><small class="text-muted" style="font-size:0.7rem">${n.created_at}</small></a></li>`;
                        });
                    }

                    if (isFirstLoad && unreadAssignments.length > 0) {
                        let html = '<ul class="list-group list-group-flush">';
                        unreadAssignments.forEach(n => {
                            html += `<li class="list-group-item bg-light border-0 mb-2 rounded shadow-sm"><strong>${n.title}</strong><br><small class="text-muted">${n.message}</small></li>`;
                        });
                        html += '</ul>';
                        document.getElementById('assignmentModalBody').innerHTML = html;
                        new bootstrap.Modal(document.getElementById('assignmentModal')).show();
                    }
                    isFirstLoad = false;

                    const seenIds = getSeenNotificationIds();
                    const unseenUnread = data.notifications.filter(n => n.is_read == 0 && !seenIds.includes(String(n.id)));
                    unseenUnread.forEach(n => {
                        if (/lead|task|assign|activity|log|campaign|email|note|reminder|follow|proposal|mark/i.test((n.title || '') + ' ' + (n.message || ''))) showRealtimeNotificationPopup(n);
                        seenIds.push(String(n.id));
                    });
                    setSeenNotificationIds(seenIds);
                });
        }
        function markNotificationRead(id, e, link) {
            if (link === '#') e.preventDefault();
            fetch('ajax_notifications.php?action=mark_read', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'id='+id }).then(() => fetchNotifications());
        }
        function markAllNotificationsRead(e) {
            e.preventDefault();
            e.stopPropagation();
            fetch('ajax_notifications.php?action=mark_read', { method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: 'id=0' }).then(() => fetchNotifications());
        }
        document.addEventListener('DOMContentLoaded', function () {
            refreshCommunicationStats();
            fetchNotifications();
            setInterval(fetchNotifications, 15000);
            window.addEventListener('focus', fetchNotifications);
        });
    </script>
</body>
</html>
