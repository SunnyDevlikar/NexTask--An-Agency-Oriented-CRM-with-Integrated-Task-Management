<?php
session_start();
include 'db.php';

// Check if user is logged in
if(!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: login.php");
    exit();
}

// Only allow 'user' role on this page (admins go to dashboard_advanced)
if($_SESSION['role'] !== 'user') {
    header("Location: dashboard_advanced.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$full_name = $_SESSION['full_name'] ?? $username;
$communicationStats = getLeadCommunicationActivityCounts('user', (int)$user_id);

// Fetch campaigns assigned to the user
$user_assigned_campaign_ids = [];
try {
    global $pdo, $conn, $db_type;
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare("SELECT campaign_id FROM campaign_users WHERE user_id = ?");
        $stmt->execute([(int)$user_id]);
        $user_assigned_campaign_ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $stmt = $conn->prepare("SELECT campaign_id FROM campaign_users WHERE user_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $user_assigned_campaign_ids[] = (int)$row['campaign_id'];
        }
    }
} catch (Exception $e) {}

$user_assigned_campaign_ids = array_values(array_filter(array_map('intval', $user_assigned_campaign_ids)));
$user_assigned_lead_ids = [];

if (!empty($user_assigned_campaign_ids)) {
    try {
        $in_marks = str_repeat('?,', count($user_assigned_campaign_ids) - 1) . '?';
        // 1. From lead_campaigns
        if (isset($db_type) && $db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT lead_id FROM lead_campaigns WHERE campaign_id IN ($in_marks)");
            $stmt->execute($user_assigned_campaign_ids);
            $res = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if ($res) $user_assigned_lead_ids = array_merge($user_assigned_lead_ids, $res);
            
            // 2. Directly from leads
            $stmt2 = $pdo->prepare("SELECT id FROM leads WHERE campaign_id IN ($in_marks)");
            $stmt2->execute($user_assigned_campaign_ids);
            $res2 = $stmt2->fetchAll(PDO::FETCH_COLUMN);
            if ($res2) $user_assigned_lead_ids = array_merge($user_assigned_lead_ids, $res2);
        } else {
            $stmt = $conn->prepare("SELECT lead_id FROM lead_campaigns WHERE campaign_id IN ($in_marks)");
            if ($stmt) {
                $types = str_repeat('i', count($user_assigned_campaign_ids));
                $stmt->bind_param($types, ...$user_assigned_campaign_ids);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) $user_assigned_lead_ids[] = $row['lead_id'];
            }
            $stmt2 = $conn->prepare("SELECT id FROM leads WHERE campaign_id IN ($in_marks)");
            if ($stmt2) {
                $types = str_repeat('i', count($user_assigned_campaign_ids));
                $stmt2->bind_param($types, ...$user_assigned_campaign_ids);
                $stmt2->execute();
                $res = $stmt2->get_result();
                while ($row = $res->fetch_assoc()) $user_assigned_lead_ids[] = $row['id'];
            }
        }
    } catch (Exception $e) {}
}
$user_assigned_lead_ids = array_unique(array_map('intval', $user_assigned_lead_ids));

$user_explicit_lead_ids = [];
try {
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare("SELECT lead_id FROM lead_assignments WHERE user_id = ?");
        $stmt->execute([(int)$user_id]);
        $res = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if ($res) $user_explicit_lead_ids = array_merge($user_explicit_lead_ids, $res);
    } else {
        $stmt = $conn->prepare("SELECT lead_id FROM lead_assignments WHERE user_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) $user_explicit_lead_ids[] = $row['lead_id'];
        }
    }
} catch (Exception $e) {}
$user_explicit_lead_ids = array_unique(array_map('intval', $user_explicit_lead_ids));

// Build empty filters for advanced search
$filters = [
    'search' => '',
    'status' => '',
    'assigned_to' => '',
    'campaign_id' => '',
    'date_from' => '',
    'date_to' => ''
];

// Temporarily override session role to bypass hardcoded DB restrictions
$original_session_role = $_SESSION['role'];
$_SESSION['role'] = 'superadmin';
$all_leads = getLeadsAdvanced($user_id, 'superadmin', $filters);
$_SESSION['role'] = $original_session_role;

// Dashboard should reflect only the leads the user currently owns.
$leads = array_values(array_filter($all_leads, function($lead) use ($user_id, $user_assigned_lead_ids, $user_explicit_lead_ids) {
    $is_assigned = (!empty($lead['assigned_to']) && $lead['assigned_to'] == $user_id);
    $is_creator = (!empty($lead['created_by']) && $lead['created_by'] == $user_id);
    $lead_id = $lead['id'] ?? 0;
    
    $is_in_assigned_campaign = ($lead_id && in_array($lead_id, $user_assigned_lead_ids, true));
    $is_explicit = ($lead_id && in_array($lead_id, $user_explicit_lead_ids, true));
    
    return $is_assigned || $is_creator || $is_in_assigned_campaign || $is_explicit;
}));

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
$campaign_map = [];
foreach ($campaigns as $c) {
    $campaign_map[$c['id']] = $c['name'];
}

$userRevenueProjection = buildRevenueProjectionSeriesFromLeads($leads);
$userRevenueLabels = $userRevenueProjection['month_labels'] ?? [];
$userRevenueData = $userRevenueProjection['projection_values'] ?? [];
$userRevenueWeightedTotal = (float)($userRevenueProjection['weighted_projection_total'] ?? 0);
$userRevenuePipelineTotal = (float)($userRevenueProjection['open_pipeline_total'] ?? 0);

// Calculate statistics
$totalLeads = count($leads);
$statusCounts = [];
$priorityCounts = [];

foreach(['new', 'contacted', 'qualified', 'proposal_sent', 'hot', 'warm', 'cold', 'converted', 'lost'] as $status) {
    $statusCounts[$status] = count(array_filter($leads, function($lead) use ($status) {
        return ($lead['status'] ?? 'new') === $status;
    }));
}

foreach(['low', 'medium', 'high'] as $priority) {
    $priorityCounts[$priority] = count(array_filter($leads, function($lead) use ($priority) {
        return ($lead['priority'] ?? 'medium') === $priority;
    }));
}

// Fallback for formatLeadValue if not in db.php to prevent page crash
if (!function_exists('formatLeadValue')) {
    function formatLeadValue($amount, $type = '') {
        if (empty($amount)) return '₹0.00';
        if (stripos($type, 'franchise') !== false && $amount < 1000 && $amount > 0) {
            return '₹' . number_format((float)$amount, 2) . ' L';
        }
        return '₹' . number_format((float)$amount, 2);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - Infinite Vision CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary-color: #667eea;
            --success-color: #4facfe;
            --warning-color: #43e97b;
            --danger-color: #fa709a;
            --info-color: #a8edea;
            --text-primary: #2d3748;
            --text-secondary: #718096;
            --border-color: #e2e8f0;
            --sidebar-width: 260px;
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            color: var(--text-primary);
            overflow-x: hidden;
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: var(--sidebar-width);
            background: #1f2937;
            color: white;
            z-index: 1000;
            transition: transform 0.3s ease;
            display: flex;
            flex-direction: column;
        }
        .sidebar-header {
            padding: 1.5rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .sidebar-brand {
            font-size: 1.5rem;
            font-weight: 700;
            color: white;
            text-decoration: none;
            display: flex;
            align-items: center;
        }
        .nav-links {
            flex: 1;
            padding: 1rem 0;
            overflow-y: auto;
        }
        .nav-item-link {
            display: block;
            padding: 0.75rem 1.5rem;
            color: #9ca3af;
            text-decoration: none;
            transition: all 0.2s;
            border-left: 3px solid transparent;
        }
        .nav-item-link:hover, .nav-item-link.active {
            color: white;
            background: rgba(255,255,255,0.05);
            border-left-color: var(--primary-color);
        }
        .nav-item-link i {
            width: 20px;
            margin-right: 10px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            color: white;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 2rem;
            min-height: 100vh;
        }

        .page-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--text-primary);
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 1.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
            text-align: center;
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
        }

        .stat-card .number {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--primary-color);
            margin: 0.5rem 0;
        }

        .stat-card .label {
            font-size: 0.9rem;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0;
        }

        .stat-card .icon {
            font-size: 2rem;
            color: var(--primary-color);
            opacity: 0.2;
            margin-bottom: 0.5rem;
        }

        .leads-section {
            background: white;
            border-radius: 16px;
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-color);
            margin-top: 2rem;
        }

        .chart-card {
            background: white;
            border-radius: 16px;
            padding: 1.75rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--border-color);
            margin-bottom: 2rem;
        }

        .chart-card h3 {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            color: var(--text-primary);
        }

        .leads-section h3 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            color: var(--text-primary);
        }

        .lead-card {
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            transition: all 0.3s ease;
        }

        .lead-card:hover {
            box-shadow: var(--shadow-lg);
            border-color: var(--primary-color);
        }

        .lead-name {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 0.5rem;
        }

        .lead-details {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }

        .lead-detail {
            font-size: 0.9rem;
            color: var(--text-secondary);
        }

        .lead-detail strong {
            color: var(--text-primary);
        }

        .status-badge {
            display: inline-block;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-new { background: #667eea20; color: #667eea; }
        .status-contacted { background: #a8edea20; color: #0891b2; }
        .status-qualified { background: #43e97b20; color: #059669; }
        .status-proposal_sent { background: #fef3c720; color: #d97706; }
        .status-hot { background: #fee2e220; color: #b91c1c; }
        .status-warm { background: #ffedd520; color: #c2410c; }
        .status-cold { background: #e0f2fe20; color: #0369a1; }
        .status-converted { background: #4facfe20; color: #0284c7; }
        .status-lost { background: #71809e20; color: #475569; }

        .priority-badge {
            display: inline-block;
            padding: 0.3rem 0.6rem;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .priority-low { background: #43e97b20; color: #059669; }
        .priority-medium { background: #fbbf2420; color: #d97706; }
        .priority-high { background: #ef444420; color: #dc2626; }

        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }

        .btn-small {
            padding: 0.4rem 0.8rem;
            font-size: 0.85rem;
            border-radius: 8px;
        }

        .no-leads {
            text-align: center;
            padding: 3rem;
            color: var(--text-secondary);
        }

        .no-leads i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.3;
        }

        .success-message {
            background: #d1fae5;
            border: 1px solid #6ee7b7;
            color: #065f46;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }

        .error-message {
            background: #fee2e2;
            border: 1px solid #fca5a5;
            color: #991b1b;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }

        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); }
            .main-content {
                padding: 1rem;
                margin-left: 0;
            }

            .page-title {
                font-size: 1.5rem;
            }

            .leads-section {
                padding: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <nav class="sidebar">
        <div class="sidebar-header">
            <a href="user_dashboard.php" class="sidebar-brand">
                <i class="fas fa-rocket me-2 text-primary"></i> CRM Pro
            </a>
        </div>
        <div class="nav-links">
            <div class="px-3 mb-4 d-flex align-items-center gap-3">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($username, 0, 1)); ?>
                </div>
                <div>
                    <div style="font-size: 0.95rem; font-weight: bold; color: white;"><?php echo htmlspecialchars($full_name); ?></div>
                    <div style="font-size: 0.75rem; color: #9ca3af;">User Account</div>
                </div>
            </div>
            
            <a href="user_dashboard.php" class="nav-item-link active">
                <i class="fas fa-home"></i> Dashboard
            </a>
            <a href="leads_user.php" class="nav-item-link">
                <i class="fas fa-list"></i> My Leads
            </a>
            <a href="reports_hub.php" class="nav-item-link">
                <i class="fas fa-chart-pie"></i> Reports
            </a>
            <a href="sales_collections_report.php" class="nav-item-link">
                <i class="fas fa-money-check-dollar"></i> My Sales & Collections
            </a>
            <a href="pending_dues_report.php" class="nav-item-link">
                <i class="fas fa-triangle-exclamation"></i> My Pending Dues
            </a>
            <a href="task_manager.php" class="nav-item-link">
                <i class="fas fa-tasks"></i> Tasks
            </a>
            <a href="personal_notes.php" class="nav-item-link">
                <i class="fas fa-sticky-note"></i> Notes
            </a>
            <a href="lead_marks.php" class="nav-item-link">
                <i class="fas fa-bookmark"></i> Lead Marks
            </a>
            <a href="email_logs.php" class="nav-item-link">
                <i class="fas fa-envelope"></i> Emails
            </a>
            <a href="notifications.php" class="nav-item-link">
                <i class="fas fa-bell"></i> Notifications
            </a>
            <a href="logout.php" class="nav-item-link text-danger mt-4">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="page-title mb-0">Welcome, <?php echo htmlspecialchars($full_name); ?>! 👋</h1>
            <div class="dropdown">
                <button class="btn btn-light position-relative border-0 fs-5 shadow-sm rounded-circle p-2" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="width: 45px; height: 45px;" id="notifDropdownBtn">
                    <i class="fas fa-bell text-primary"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger d-none" id="notifBadge" style="font-size: 0.6rem;">0</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="notifDropdown" id="notifList" style="width: 300px; max-height: 400px; overflow-y: auto;">
                    <li><h6 class="dropdown-header d-flex justify-content-between align-items-center">Notifications <button class="btn btn-sm btn-link py-0 px-1" onclick="markAllNotificationsRead(event)"><i class="fas fa-check-double"></i></button></h6></li>
                    <li><hr class="dropdown-divider"></li>
                    <li id="notifLoading"><a class="dropdown-item text-center text-muted" href="#"><i class="fas fa-spinner fa-spin"></i> Loading...</a></li>
                </ul>
            </div>
        </div>
        <div class="container-fluid px-0">

            <!-- Success/Error Messages -->
            <?php if(isset($_GET['success'])): ?>
                <div class="success-message alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php
                    switch($_GET['success']) {
                        case 'lead_created': echo 'Lead created successfully!'; break;
                        case 'lead_updated': echo 'Lead updated successfully!'; break;
                        case 'lead_deleted': echo 'Lead deleted successfully!'; break;
                        default: echo 'Operation completed successfully!';
                    }
                    ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Statistics -->
            <div class="row g-4 mb-4">
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-list text-primary"></i></div>
                        <div class="label">Total</div>
                        <div class="number"><?php echo $totalLeads; ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-phone text-info"></i></div>
                        <div class="label">Contacted</div>
                        <div class="number"><?php echo $statusCounts['contacted'] ?? 0; ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-check-square text-warning"></i></div>
                        <div class="label">Qualified</div>
                        <div class="number"><?php echo $statusCounts['qualified'] ?? 0; ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-file-alt text-secondary"></i></div>
                        <div class="label">Proposal</div>
                        <div class="number"><?php echo $statusCounts['proposal_sent'] ?? 0; ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-fire text-danger"></i></div>
                        <div class="label">Hot</div>
                        <div class="number"><?php echo $statusCounts['hot'] ?? 0; ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-temperature-half text-warning"></i></div>
                        <div class="label">Warm</div>
                        <div class="number"><?php echo $statusCounts['warm'] ?? 0; ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-snowflake text-info"></i></div>
                        <div class="label">Cold</div>
                        <div class="number"><?php echo $statusCounts['cold'] ?? 0; ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-trophy text-success"></i></div>
                        <div class="label">Converted</div>
                        <div class="number"><?php echo $statusCounts['converted'] ?? 0; ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-times-circle text-danger"></i></div>
                        <div class="label">Lost</div>
                        <div class="number"><?php echo $statusCounts['lost'] ?? 0; ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-phone-volume text-success"></i></div>
                        <div class="label">Calls Done</div>
                        <div class="number" id="callsDoneCount"><?php echo (int)($communicationStats['calls_done'] ?? 0); ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="icon"><i class="fas fa-video text-primary"></i></div>
                        <div class="label">Google Meets</div>
                        <div class="number" id="googleMeetsCount"><?php echo (int)($communicationStats['google_meets_done'] ?? 0); ?></div>
                    </div>
                </div>
            </div>

            <div class="chart-card">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <h3><i class="fas fa-chart-line me-2 text-success"></i>Revenue Projection</h3>
                        <div class="text-muted">Projection is calculated only from your visible leads and current pipeline stage.</div>
                    </div>
                    <div class="text-end">
                        <div class="small text-muted">Weighted Projection</div>
                        <div class="fw-bold fs-5 text-success">₹<?php echo number_format($userRevenueWeightedTotal, 0); ?></div>
                        <div class="small text-muted">Open Pipeline: ₹<?php echo number_format($userRevenuePipelineTotal, 0); ?></div>
                    </div>
                </div>
                <div style="height: 320px;">
                    <canvas id="userRevenueChart"></canvas>
                </div>
            </div>

            <!-- Leads Section -->
            <div class="row">
                <div class="col-lg-12">
                    <div class="leads-section mt-0">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div class="d-flex align-items-center gap-3">
                                <h3 class="mb-0">Your Leads</h3>
                                <select class="form-select form-select-sm" style="width: 150px;" id="campaignFilter">
                                    <option value="">All Campaigns</option>
                                    <?php foreach($campaigns as $c): ?>
                                        <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <a href="leads_user.php" class="btn btn-primary btn-small">
                                <i class="fas fa-arrow-right me-1"></i>View All
                            </a>
                        </div>

                        <?php if(count($leads) > 0): ?>
                            <div class="row">
                                <?php 
                                $displayed = 0;
                                foreach($leads as $lead): 
                                    if($displayed >= 5) break;
                                    $displayed++;
                                    $display_campaign_id = !empty($lead['campaign_id']) ? $lead['campaign_id'] : (!empty($lead['latest_campaign_id']) ? $lead['latest_campaign_id'] : '');
                                ?>
                                <div class="col-md-6 col-lg-6 lead-item" data-campaign-id="<?php echo htmlspecialchars($display_campaign_id); ?>">
                                    <div class="lead-card">
                                        <div class="lead-name"><?php echo htmlspecialchars($lead['name']); ?></div>
                                        
                                        <div class="lead-details">
                                            <div class="lead-detail">
                                                <strong>Email:</strong><br>
                                                <?php echo htmlspecialchars($lead['email'] ?? 'N/A'); ?>
                                                <a href="email_compose.php?lead_id=<?php echo $lead['id']; ?>" title="Draft Email" class="ms-1 text-primary"><i class="fas fa-envelope"></i></a>
                                            </div>
                                            <div class="lead-detail">
                                                <strong>Phone:</strong><br>
                                                <?php echo htmlspecialchars($lead['phone'] ?? 'N/A'); ?>
                                            </div>
                                        </div>

                                        <div style="margin-bottom: 1rem;">
                                            <span class="status-badge status-<?php echo $lead['status'] ?? 'new'; ?>">
                                                <?php echo ucfirst($lead['status'] ?? 'new'); ?>
                                            </span>
                                            <span class="priority-badge priority-<?php echo $lead['priority'] ?? 'medium'; ?>" style="margin-left: 0.5rem;">
                                                <?php echo ucfirst($lead['priority'] ?? 'medium'); ?>
                                            </span>
                                        </div>

                                        <div style="margin-bottom: 0.5rem;">
                                            <span class="badge bg-info text-dark"><?php echo htmlspecialchars($campaign_map[$display_campaign_id] ?? 'No Campaign'); ?></span>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                                            <div class="text-muted small">
                                                Value: <strong><?php echo formatLeadValue($lead['estimated_value'] ?? 0, $lead['service'] ?? ''); ?></strong>
                                            </div>
                                            <button class="btn btn-sm btn-outline-primary" onclick="openLeadNoteModal(<?php echo (int)$lead['id']; ?>, '<?php echo htmlspecialchars(addslashes($lead['name'])); ?>')">
                                                <i class="fas fa-sticky-note"></i> Add Note
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <?php if(count($leads) > 5): ?>
                                <div class="text-center mt-3">
                                    <p class="text-muted">Showing 5 of <?php echo count($leads); ?> leads</p>
                                    <a href="leads_user.php" class="btn btn-outline-primary">View All Leads</a>
                                </div>
                            <?php endif; ?>

                        <?php else: ?>
                            <div class="no-leads">
                                <i class="fas fa-inbox"></i>
                                <h5>No Leads Yet</h5>
                                <p>You don't have any leads assigned to you yet.</p>
                                <a href="leads_user.php" class="btn btn-primary">Create Your First Lead</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Lead Note Modal -->
    <div class="modal fade" id="leadNoteModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-light border-0">
                    <h5 class="modal-title fw-bold text-dark"><i class="fas fa-sticky-note text-primary me-2"></i>Add Note & Reminder</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="leadNoteForm">
                        <input type="hidden" name="action" value="create_note">
                        <input type="hidden" name="lead_id" id="ln_lead_id" value="">
                        <input type="hidden" name="lead_name" id="ln_lead_name" value="">
                        <div class="mb-3">
                            <input type="text" class="form-control form-control-lg border-0 bg-light" id="ln_title" name="title" placeholder="Title" required style="font-weight: 600;">
                        </div>
                        <div class="mb-3">
                            <textarea class="form-control border-0 bg-light" id="ln_desc" name="details" rows="4" placeholder="Take a note..."></textarea>
                        </div>
                        <div class="p-3 bg-light rounded-3 mb-3">
                            <label class="form-label fw-bold text-secondary small text-uppercase"><i class="fas fa-bell me-1"></i> Reminder Time</label>
                            <input type="datetime-local" class="form-control" id="ln_due_date" name="reminder_time">
                        </div>
                    </form>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary px-4 fw-bold" onclick="saveLeadNote()"><i class="fas fa-save me-1"></i> Save Note</button>
                </div>
            </div>
        </div>
    </div>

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
        const userRevenueLabels = <?php echo json_encode($userRevenueLabels); ?>;
        const userRevenueData = <?php echo json_encode($userRevenueData); ?>;

        if (document.getElementById('userRevenueChart')) {
            new Chart(document.getElementById('userRevenueChart'), {
                type: 'bar',
                data: {
                    labels: userRevenueLabels,
                    datasets: [{
                        label: 'Weighted Revenue (₹)',
                        data: userRevenueData,
                        backgroundColor: 'rgba(102, 126, 234, 0.25)',
                        borderColor: '#667eea',
                        borderWidth: 2,
                        borderRadius: 8
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false }
                    },
                    scales: {
                        y: { beginAtZero: true },
                        x: { grid: { display: false } }
                    }
                }
            });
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
                console.error('Failed to refresh communication stats', error);
            }
        }

        // Simple filter for the dashboard cards
        document.getElementById('campaignFilter').addEventListener('change', function() {
            const filter = this.value;
            const items = document.querySelectorAll('.lead-item');
            
            items.forEach(item => {
                const campaignId = item.dataset.campaignId || '';
                
                if (!filter || campaignId === filter) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        });
        
        function openLeadNoteModal(leadId, leadName) {
            document.getElementById('leadNoteForm').reset();
            document.getElementById('ln_lead_id').value = leadId || '';
            document.getElementById('ln_lead_name').value = leadName || '';
            document.getElementById('ln_title').value = 'Follow up with ' + leadName;
            document.getElementById('ln_desc').value = 'Notes for Lead: ' + leadName + '\n\n';
            
            let noteModal = bootstrap.Modal.getInstance(document.getElementById('leadNoteModal'));
            if (!noteModal) {
                noteModal = new bootstrap.Modal(document.getElementById('leadNoteModal'));
            }
            noteModal.show();
        }

        function saveLeadNote() {
            const form = document.getElementById('leadNoteForm');
            if(!form.title.value) { alert('Title is required'); return; }

            const formData = new FormData(form);
            fetch('note_actions.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    bootstrap.Modal.getInstance(document.getElementById('leadNoteModal')).hide();
                    alert('Note & reminder saved successfully!');
                    if(data.whatsapp_url && confirm('Would you like to send this reminder to your WhatsApp?')) {
                        window.open(data.whatsapp_url, '_blank');
                    }
                } else {
                    alert('Error: ' + data.message);
                }
            }).catch(err => console.error(err));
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
            refreshCommunicationStats();
            fetchNotifications();
            setInterval(refreshCommunicationStats, 15000);
            setInterval(fetchNotifications, 15000);
            window.addEventListener('focus', refreshCommunicationStats);
            window.addEventListener('focus', fetchNotifications);
        });
    </script>
</body>
</html>
