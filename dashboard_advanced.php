<?php
session_start();
include 'db.php';

// Check if user is logged in and has a role
if(!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: login.php");
    exit();
}

// Superadmins should use their own dashboard
if($_SESSION['role'] === 'superadmin') {
    header("Location: superadmin_dashboard.php");
    exit();
}

// Users should use user dashboard
if($_SESSION['role'] === 'user') {
    header("Location: user_dashboard.php");
    exit();
}

// Require admin role for this dashboard
require_role(['admin']);

$role = $_SESSION['role'];
$user_id = $_SESSION['user_id'];
$communicationStats = getLeadCommunicationActivityCounts($role, (int)$user_id);
$globalCommunicationStats = getLeadCommunicationActivityCounts('superadmin', 0);
$assignedCampaigns = getCampaigns((int)$user_id, 'admin');
$assignedCampaignCount = count($assignedCampaigns);

// Admin dashboard is scoped only to campaigns assigned by superadmin.
$leads = getLeadsAdvanced((int)$user_id, 'admin', []);
$totalLeads = count($leads);
$newLeads = count(array_filter($leads, static function ($lead) {
    if (empty($lead['created_at'])) return false;
    return strtotime((string)$lead['created_at']) >= strtotime('-7 days');
}));
$hotLeads = count(array_filter($leads, static function ($lead) {
    return ($lead['status'] ?? 'new') === 'hot';
}));
$convertedLeads = count(array_filter($leads, static function ($lead) {
    return ($lead['status'] ?? 'new') === 'converted';
}));
$allSystemLeads = getLeadsAdvanced((int)$user_id, 'superadmin', []);
$globalStats = getDashboardStats();
$globalStatusCounts = getLeadStatusCounts();
$globalTotalLeads = (int)($globalStats['total_leads'] ?? 0);
$globalNewLeads = (int)($globalStats['recent_leads'] ?? ($globalStats['new_leads'] ?? 0));
$globalHotLeads = (int)($globalStats['hot_leads'] ?? 0);
$globalConvertedLeads = (int)($globalStats['converted_leads'] ?? 0);
$globalConversionRate = $globalTotalLeads > 0 ? round(($globalConvertedLeads / $globalTotalLeads) * 100, 1) : 0;

// Conversion rate
$conversionRate = $totalLeads > 0 ? round(($convertedLeads / $totalLeads) * 100, 1) : 0;

// Additional Status Counts for the advanced dashboard
$statusCounts = [];
foreach(['new', 'contacted', 'qualified', 'proposal_sent', 'hot', 'warm', 'cold', 'converted', 'lost'] as $st) {
    $statusCounts[$st] = count(array_filter($leads, function($lead) use ($st) {
        return ($lead['status'] ?? 'new') === $st;
    }));
}

// Monthly data for assigned-campaign charts
$monthlyData = [];
$revenueData = [];
$adminRevenueProjection = buildRevenueProjectionSeriesFromLeads($leads);
$adminRevenueWeightedTotal = (float)($adminRevenueProjection['weighted_projection_total'] ?? 0);
$adminRevenuePipelineTotal = (float)($adminRevenueProjection['open_pipeline_total'] ?? 0);

// Get monthly data from database
if (!empty($adminRevenueProjection['month_labels'])) {
    foreach ($adminRevenueProjection['month_labels'] as $index => $monthName) {
        $monthlyData[$monthName] = 0;
        $revenueData[$monthName] = (float)($adminRevenueProjection['projection_values'][$index] ?? 0);
    }
    foreach ($leads as $lead) {
        if (empty($lead['created_at'])) {
            continue;
        }
        $monthName = date('M Y', strtotime(date('Y-m-01', strtotime((string)$lead['created_at']))));
        if (isset($monthlyData[$monthName])) {
            $monthlyData[$monthName]++;
        }
    }
} else {
    // Fallback data if no database data
    for($i = 11; $i >= 0; $i--) {
        $monthName = date('M Y', strtotime("-$i months"));
        $monthlyData[$monthName] = 0;
        $revenueData[$monthName] = 0;
    }
}

// Overall CRM chart data for admin snapshot
$overallMonthlyData = [];
$overallRevenueData = [];
$overallRevenueProjection = buildRevenueProjectionSeriesFromLeads($allSystemLeads);
$overallRevenueWeightedTotal = (float)($overallRevenueProjection['weighted_projection_total'] ?? 0);
$overallRevenuePipelineTotal = (float)($overallRevenueProjection['open_pipeline_total'] ?? 0);
if (!empty($overallRevenueProjection['month_labels'])) {
    foreach ($overallRevenueProjection['month_labels'] as $index => $monthName) {
        $overallMonthlyData[$monthName] = 0;
        $overallRevenueData[$monthName] = (float)($overallRevenueProjection['projection_values'][$index] ?? 0);
    }
    foreach ($allSystemLeads as $lead) {
        if (empty($lead['created_at'])) {
            continue;
        }
        $monthName = date('M Y', strtotime(date('Y-m-01', strtotime((string)$lead['created_at']))));
        if (isset($overallMonthlyData[$monthName])) {
            $overallMonthlyData[$monthName]++;
        }
    }
} else {
    for ($i = 11; $i >= 0; $i--) {
        $monthName = date('M Y', strtotime("-$i months"));
        $overallMonthlyData[$monthName] = 0;
        $overallRevenueData[$monthName] = 0;
    }
}

// Campaign distribution data
$campaignData = [];
$overallCampaignData = [];
$campaigns = [];
global $pdo, $conn, $db_type;
try {
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->query("SELECT id, name FROM campaigns ORDER BY name ASC");
        $campaigns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $res = $conn->query("SELECT id, name FROM campaigns ORDER BY name ASC");
        if ($res) while ($row = $res->fetch_assoc()) $campaigns[] = $row;
    }
} catch (Exception $e) {}
$campaignMap = [];
foreach($campaigns as $c) {
    $campaignMap[$c['id']] = $c['name'];
    $campaignData[$c['name']] = 0;
    $overallCampaignData[$c['name']] = 0;
}
$campaignData['No Campaign'] = 0;
$overallCampaignData['No Campaign'] = 0;

foreach($leads as $lead) {
    $cid = $lead['campaign_id'] ?? null;
    if ($cid && isset($campaignMap[$cid])) {
        $campaignData[$campaignMap[$cid]]++;
    } else {
        $campaignData['No Campaign']++;
    }
}

foreach($allSystemLeads as $lead) {
    $cid = $lead['campaign_id'] ?? null;
    if ($cid && isset($campaignMap[$cid])) {
        $overallCampaignData[$campaignMap[$cid]]++;
    } else {
        $overallCampaignData['No Campaign']++;
    }
}
foreach($campaignData as $k => $v) { if($v === 0) unset($campaignData[$k]); }
if(empty($campaignData)) $campaignData['No Leads'] = 1;
foreach($overallCampaignData as $k => $v) { if($v === 0) unset($overallCampaignData[$k]); }
if(empty($overallCampaignData)) $overallCampaignData['No Leads'] = 1;

// Recent activities (mock data for demo)
$recentActivities = [
    ['type' => 'lead_added', 'user' => 'John Admin', 'description' => 'Added new lead: Sarah Johnson', 'time' => '2 minutes ago', 'icon' => 'user-plus', 'color' => 'success'],
    ['type' => 'status_changed', 'user' => 'Jane User', 'description' => 'Changed lead status to Hot', 'time' => '15 minutes ago', 'icon' => 'fire', 'color' => 'warning'],
    ['type' => 'lead_converted', 'user' => 'Mike Admin', 'description' => 'Converted lead to customer', 'time' => '1 hour ago', 'icon' => 'check-circle', 'color' => 'success'],
    ['type' => 'email_sent', 'user' => 'System', 'description' => 'Follow-up email sent to 5 leads', 'time' => '2 hours ago', 'icon' => 'envelope', 'color' => 'info'],
    ['type' => 'report_generated', 'user' => 'Admin', 'description' => 'Monthly report generated', 'time' => '3 hours ago', 'icon' => 'chart-bar', 'color' => 'primary']
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assigned Dashboard - Infinite Vision CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary-color: #4f46e5;
            --primary-hover: #4338ca;
            --bg-body: #f3f4f6;
            --bg-card: #ffffff;
            --text-main: #111827;
            --text-muted: #6b7280;
            --border-color: #e5e7eb;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-body);
            color: var(--text-main);
            overflow-x: hidden;
        }

        /* Main Content */
        .main-content {
            padding: 2rem;
            min-height: 100vh;
        }

        /* Header */
        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .welcome-text h1 {
            font-size: 1.75rem;
            font-weight: 700;
            margin: 0;
        }

        .date-text {
            color: var(--text-muted);
            font-size: 0.9rem;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--bg-card);
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            border: 1px solid var(--border-color);
            transition: transform 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 1rem;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            color: var(--text-main);
        }

        .stat-label {
            color: var(--text-muted);
            font-size: 0.9rem;
            font-weight: 500;
        }

        /* Charts */
        .chart-card {
            background: var(--bg-card);
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            border: 1px solid var(--border-color);
            margin-bottom: 2rem;
            height: 100%;
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .chart-title {
            font-size: 1.1rem;
            font-weight: 600;
            margin: 0;
        }

        /* Tables */
        .table-card {
            background: var(--bg-card);
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            border: 1px solid var(--border-color);
            overflow: hidden;
            margin-bottom: 2rem;
        }

        .table-header {
            padding: 1.5rem;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table {
            margin-bottom: 0;
            width: 100%;
        }

        .table th {
            background: #f9fafb;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            color: var(--text-muted);
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border-color);
        }

        .table td {
            padding: 1rem 1.5rem;
            vertical-align: middle;
            border-bottom: 1px solid var(--border-color);
            color: var(--text-main);
        }

        /* Buttons */
        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        
        .btn-primary:hover {
            background-color: var(--primary-hover);
            border-color: var(--primary-hover);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <?php include 'components/admin_sidebar.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="dashboard-header">
            <div class="welcome-text">
                <h1>Assigned Dashboard</h1>
                <div class="date-text"><?php echo date('l, F j, Y'); ?></div>
            </div>
            <div class="d-flex gap-3">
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
                <button class="btn btn-outline-secondary" onclick="location.reload()">
                    <i class="fas fa-sync-alt"></i>
                </button>
                <div class="dropdown">
                    <button class="btn btn-white border dropdown-toggle" type="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user-circle me-2"></i> <?php echo htmlspecialchars($_SESSION['username']); ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h4 class="mb-1">My Assigned Campaign Dashboard</h4>
                <div class="text-muted small">This section shows only the campaigns and leads assigned to you by superadmin.</div>
            </div>
            <span class="badge bg-primary-subtle text-primary px-3 py-2">Scoped To Assigned Campaigns</span>
        </div>

        <div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));">
            <div class="stat-card">
                <div class="stat-icon bg-dark bg-opacity-10 text-dark">
                    <i class="fas fa-bullhorn"></i>
                </div>
                <div class="stat-value" id="assignedCampaignCount"><?php echo $assignedCampaignCount; ?></div>
                <div class="stat-label">Assigned Campaigns</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-primary bg-opacity-10 text-primary">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-value" id="scopedTotalLeadsCount"><?php echo $totalLeads; ?></div>
                <div class="stat-label">Total Leads</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-info bg-opacity-10 text-info">
                    <i class="fas fa-phone"></i>
                </div>
                <div class="stat-value" id="scopedContactedLeadsCount"><?php echo $statusCounts['contacted'] ?? 0; ?></div>
                <div class="stat-label">Contacted</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-warning bg-opacity-10 text-warning">
                    <i class="fas fa-check-square"></i>
                </div>
                <div class="stat-value" id="scopedQualifiedLeadsCount"><?php echo $statusCounts['qualified'] ?? 0; ?></div>
                <div class="stat-label">Qualified</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-secondary bg-opacity-10 text-secondary">
                    <i class="fas fa-file-alt"></i>
                </div>
                <div class="stat-value" id="scopedProposalSentLeadsCount"><?php echo $statusCounts['proposal_sent'] ?? 0; ?></div>
                <div class="stat-label">Proposal Sent</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-danger bg-opacity-10 text-danger">
                    <i class="fas fa-fire"></i>
                </div>
                <div class="stat-value" id="scopedHotLeadsCount"><?php echo $statusCounts['hot'] ?? 0; ?></div>
                <div class="stat-label">Hot Leads</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-warning bg-opacity-10 text-warning">
                    <i class="fas fa-temperature-half"></i>
                </div>
                <div class="stat-value" id="scopedWarmLeadsCount"><?php echo $statusCounts['warm'] ?? 0; ?></div>
                <div class="stat-label">Warm Leads</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-info bg-opacity-10 text-info">
                    <i class="fas fa-snowflake"></i>
                </div>
                <div class="stat-value" id="scopedColdLeadsCount"><?php echo $statusCounts['cold'] ?? 0; ?></div>
                <div class="stat-label">Cold Leads</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-info bg-opacity-10 text-info">
                    <i class="fas fa-trophy"></i>
                </div>
                <div class="stat-value" id="scopedConvertedLeadsCount"><?php echo $convertedLeads; ?></div>
                <div class="stat-label">Converted Leads</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-danger bg-opacity-10 text-danger">
                    <i class="fas fa-times-circle"></i>
                </div>
                <div class="stat-value" id="scopedLostLeadsCount"><?php echo $statusCounts['lost'] ?? 0; ?></div>
                <div class="stat-label">Lost</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-success bg-opacity-10 text-success">
                    <i class="fas fa-phone-volume"></i>
                </div>
                <div class="stat-value" id="callsDoneCount"><?php echo (int)($communicationStats['calls_done'] ?? 0); ?></div>
                <div class="stat-label">Calls Done</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-primary bg-opacity-10 text-primary">
                    <i class="fas fa-video"></i>
                </div>
                <div class="stat-value" id="googleMeetsCount"><?php echo (int)($communicationStats['google_meets_done'] ?? 0); ?></div>
                <div class="stat-label">Google Meets</div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="row mb-4">
            <div class="col-lg-4 mb-4 mb-lg-0">
                <div class="chart-card">
                    <div class="chart-header">
                        <h3 class="chart-title">Lead Growth Trend</h3>
                    </div>
                    <div style="height: 300px;">
                        <canvas id="leadsChart"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-4 mb-4 mb-lg-0">
                <div class="chart-card">
                    <div class="chart-header">
                        <h3 class="chart-title">Leads by Campaign</h3>
                    </div>
                    <div style="height: 300px;">
                        <canvas id="sourceChart"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="chart-card">
                    <div class="chart-header">
                        <div>
                            <h3 class="chart-title mb-1">Revenue Projection</h3>
                            <small class="text-muted">Weighted: ₹<?php echo number_format($adminRevenueWeightedTotal, 0); ?></small>
                        </div>
                    </div>
                    <div class="small text-muted mb-3">Open pipeline: ₹<?php echo number_format($adminRevenuePipelineTotal, 0); ?></div>
                    <div style="height: 300px;">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h5 class="card-title mb-3">Quick Actions</h5>
                        <div class="d-flex gap-2 flex-wrap">
                            <a href="leads_advanced.php" class="btn btn-primary">
                                <i class="fas fa-list me-2"></i>View All Leads
                            </a>
                            <a href="reports_hub.php" class="btn btn-outline-primary">
                                <i class="fas fa-chart-pie me-2"></i>Open Reports
                            </a>
                            <a href="campaign_manager.php" class="btn btn-outline-secondary">
                                <i class="fas fa-bullhorn me-2"></i>Assigned Campaigns
                            </a>
                            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#importLeadsModal">
                                <i class="fas fa-file-import me-2"></i>Import Leads
                            </button>
                            <a href="task_manager.php" class="btn btn-info text-white">
                                <i class="fas fa-tasks me-2"></i>Manage Tasks
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-lg-7 mb-4 mb-lg-0">
                <div class="table-card">
                    <div class="table-header">
                        <div>
                            <h5 class="mb-1">Assigned Campaigns</h5>
                            <small class="text-muted">Only campaigns assigned by superadmin are visible here.</small>
                        </div>
                        <a href="campaign_manager.php" class="btn btn-sm btn-outline-primary">Open Campaign Manager</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Campaign</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($assignedCampaigns)): ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted">No campaigns assigned yet.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($assignedCampaigns as $campaign): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($campaign['name'] ?? ''); ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo (($campaign['status'] ?? 'active') === 'active') ? 'success' : 'secondary'; ?>">
                                                    <?php echo htmlspecialchars(ucfirst($campaign['status'] ?? 'active')); ?>
                                                </span>
                                            </td>
                                            <td><?php echo !empty($campaign['created_at']) ? date('M d, Y', strtotime($campaign['created_at'])) : '-'; ?></td>
                                            <td>
                                                <a href="leads_advanced.php?campaign_id=<?php echo (int)$campaign['id']; ?>" class="btn btn-sm btn-outline-info">
                                                    <i class="fas fa-list me-1"></i>Work On Leads
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-4">
                        <h5 class="card-title mb-3">My Report Center</h5>
                        <p class="text-muted mb-4">Generate your own lead, sales, dues, activity, and collection reports using the same reporting module available to your role.</p>
                        <div class="d-grid gap-2">
                            <a href="lead_analysis_report.php" class="btn btn-outline-primary">
                                <i class="fas fa-chart-line me-2"></i>Lead Analysis Report
                            </a>
                            <a href="sales_collections_report.php" class="btn btn-outline-success">
                                <i class="fas fa-money-check-dollar me-2"></i>Sales / Collection Report
                            </a>
                            <a href="pending_dues_report.php" class="btn btn-outline-danger">
                                <i class="fas fa-triangle-exclamation me-2"></i>Pending Dues Report
                            </a>
                            <a href="reports_hub.php" class="btn btn-primary">
                                <i class="fas fa-folder-open me-2"></i>Open Full Reports Hub
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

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
        // Charts
        const monthLabels = <?php echo json_encode(array_keys($monthlyData)); ?>;
        const monthlyLeads = <?php echo json_encode(array_values($monthlyData)); ?>;
        const revenueData = <?php echo json_encode(array_values($revenueData)); ?>;
        const sourceLabels = <?php echo json_encode(array_keys($campaignData)); ?>;
        const sourceValues = <?php echo json_encode(array_values($campaignData)); ?>;
        // Leads Trend Chart
        new Chart(document.getElementById('leadsChart'), {
            type: 'line',
            data: {
                labels: monthLabels,
                datasets: [{
                    label: 'New Leads',
                    data: monthlyLeads,
                    borderColor: '#4f46e5',
                    backgroundColor: 'rgba(79, 70, 229, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: { beginAtZero: true, grid: { borderDash: [2, 4] } },
                    x: { grid: { display: false } }
                }
            }
        });

        // Source Chart
        new Chart(document.getElementById('sourceChart'), {
            type: 'doughnut',
            data: {
                labels: sourceLabels,
                datasets: [{
                    data: sourceValues,
                    backgroundColor: ['#4f46e5', '#10b981', '#f59e0b', '#ef4444', '#6366f1'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                },
                cutout: '70%'
            }
        });

        new Chart(document.getElementById('revenueChart'), {
            type: 'bar',
            data: {
                labels: monthLabels,
                datasets: [{
                    label: 'Weighted Revenue (₹)',
                    data: revenueData,
                    backgroundColor: 'rgba(16, 185, 129, 0.25)',
                    borderColor: '#10b981',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: { beginAtZero: true, grid: { borderDash: [2, 4] } },
                    x: { grid: { display: false } }
                }
            }
        });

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
                console.error('Failed to refresh communication stats', error);
            }
        }

        async function refreshAdminDashboardStats() {
            try {
                const response = await fetch('ajax/admin_dashboard_stats.php', {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await response.json();
                if (!data.success) return;

                const scoped = data.scoped || {};
                const overall = data.overall || {};

                const scopedMap = {
                    scopedTotalLeadsCount: scoped.total,
                    scopedContactedLeadsCount: scoped.contacted,
                    scopedQualifiedLeadsCount: scoped.qualified,
                    scopedProposalSentLeadsCount: scoped.proposal_sent,
                    scopedHotLeadsCount: scoped.hot,
                    scopedWarmLeadsCount: scoped.warm,
                    scopedColdLeadsCount: scoped.cold,
                    scopedConvertedLeadsCount: scoped.converted,
                    scopedLostLeadsCount: scoped.lost
                };
                Object.entries(scopedMap).forEach(([id, value]) => {
                    const el = document.getElementById(id);
                    if (el) el.textContent = value ?? 0;
                });

            } catch (error) {
                console.error('Failed to refresh admin dashboard stats', error);
            }
        }
        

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
            refreshAdminDashboardStats();
            refreshCommunicationStats();
            fetchNotifications();
            setInterval(refreshAdminDashboardStats, 15000);
            setInterval(refreshCommunicationStats, 15000);
            setInterval(fetchNotifications, 15000);
            window.addEventListener('focus', refreshAdminDashboardStats);
            window.addEventListener('focus', refreshCommunicationStats);
            window.addEventListener('focus', fetchNotifications);
        });
    </script>
</body>
</html>
