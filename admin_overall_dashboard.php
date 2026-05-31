<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['role'] === 'superadmin') {
    header("Location: superadmin_dashboard.php");
    exit();
}

if ($_SESSION['role'] === 'user') {
    header("Location: user_dashboard.php");
    exit();
}

require_role(['admin']);

$user_id = (int)$_SESSION['user_id'];
$globalStats = getDashboardStats();
$globalStatusCounts = getLeadStatusCounts();
$globalCommunicationStats = getLeadCommunicationActivityCounts('superadmin', 0);
$assignedCampaigns = getCampaigns($user_id, 'admin');
$assignedCampaignCount = count($assignedCampaigns);
$allSystemLeads = getLeadsAdvanced($user_id, 'superadmin', []);
$overallRevenueProjection = buildRevenueProjectionSeriesFromLeads($allSystemLeads);
$overallRevenueWeightedTotal = (float)($overallRevenueProjection['weighted_projection_total'] ?? 0);
$overallRevenuePipelineTotal = (float)($overallRevenueProjection['open_pipeline_total'] ?? 0);

$overallMonthlyData = [];
$overallRevenueData = [];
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

$campaigns = [];
try {
    global $pdo, $conn, $db_type;
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->query("SELECT id, name FROM campaigns ORDER BY name ASC");
        $campaigns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $res = $conn->query("SELECT id, name FROM campaigns ORDER BY name ASC");
        if ($res) while ($row = $res->fetch_assoc()) $campaigns[] = $row;
    }
} catch (Exception $e) {}

$overallCampaignData = [];
$campaignMap = [];
foreach ($campaigns as $campaign) {
    $campaignMap[$campaign['id']] = $campaign['name'];
    $overallCampaignData[$campaign['name']] = 0;
}
$overallCampaignData['No Campaign'] = 0;
foreach ($allSystemLeads as $lead) {
    $cid = $lead['campaign_id'] ?? null;
    if ($cid && isset($campaignMap[$cid])) {
        $overallCampaignData[$campaignMap[$cid]]++;
    } else {
        $overallCampaignData['No Campaign']++;
    }
}
foreach ($overallCampaignData as $key => $value) {
    if ($value === 0) unset($overallCampaignData[$key]);
}
if (empty($overallCampaignData)) $overallCampaignData['No Leads'] = 1;

$globalTotalLeads = (int)($globalStats['total_leads'] ?? 0);
$globalConvertedLeads = (int)($globalStats['converted_leads'] ?? 0);
$globalConversionRate = $globalTotalLeads > 0 ? round(($globalConvertedLeads / $globalTotalLeads) * 100, 1) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Overall Dashboard - Infinite Vision CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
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
        .main-content {
            padding: 2rem;
            min-height: 100vh;
        }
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
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        .stat-card, .chart-card {
            background: var(--bg-card);
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            border: 1px solid var(--border-color);
        }
        .stat-card {
            padding: 1.5rem;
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
        }
        .stat-label {
            color: var(--text-muted);
            font-size: 0.9rem;
            font-weight: 500;
        }
        .chart-card {
            padding: 1.5rem;
            height: 100%;
        }
        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
<?php include 'components/admin_sidebar.php'; ?>

<div class="main-content">
    <div class="dashboard-header">
        <div class="welcome-text">
            <h1>Overall Dashboard</h1>
            <div class="date-text"><?php echo date('l, F j, Y'); ?></div>
        </div>
        <div class="d-flex gap-3">
            <a href="reports_hub.php" class="btn btn-outline-primary">
                <i class="fas fa-folder-open me-2"></i>Reports
            </a>
            <button class="btn btn-outline-secondary" onclick="location.reload()">
                <i class="fas fa-sync-alt"></i>
            </button>
        </div>
    </div>

    <div class="alert alert-primary border-0 shadow-sm mb-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <strong>Overall CRM Snapshot</strong><br>
                <span class="text-muted">This page shows the same overall CRM-style dashboard view while your assigned work remains on the Assigned Dashboard.</span>
            </div>
            <span class="badge bg-dark-subtle text-dark px-3 py-2"><?php echo $assignedCampaignCount; ?> assigned campaigns</span>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card"><div class="stat-icon bg-primary bg-opacity-10 text-primary"><i class="fas fa-users"></i></div><div class="stat-value" id="overallTotalLeadsCount"><?php echo $globalTotalLeads; ?></div><div class="stat-label">Total Leads</div></div>
        <div class="stat-card"><div class="stat-icon bg-info bg-opacity-10 text-info"><i class="fas fa-phone"></i></div><div class="stat-value" id="overallContactedLeadsCount"><?php echo $globalStatusCounts['contacted'] ?? 0; ?></div><div class="stat-label">Contacted</div></div>
        <div class="stat-card"><div class="stat-icon bg-warning bg-opacity-10 text-warning"><i class="fas fa-check-square"></i></div><div class="stat-value" id="overallQualifiedLeadsCount"><?php echo $globalStatusCounts['qualified'] ?? 0; ?></div><div class="stat-label">Qualified</div></div>
        <div class="stat-card"><div class="stat-icon bg-secondary bg-opacity-10 text-secondary"><i class="fas fa-file-alt"></i></div><div class="stat-value" id="overallProposalSentLeadsCount"><?php echo $globalStatusCounts['proposal_sent'] ?? 0; ?></div><div class="stat-label">Proposal Sent</div></div>
        <div class="stat-card"><div class="stat-icon bg-danger bg-opacity-10 text-danger"><i class="fas fa-fire"></i></div><div class="stat-value" id="overallHotLeadsCount"><?php echo $globalStatusCounts['hot'] ?? 0; ?></div><div class="stat-label">Hot</div></div>
        <div class="stat-card"><div class="stat-icon bg-warning bg-opacity-10 text-warning"><i class="fas fa-temperature-half"></i></div><div class="stat-value" id="overallWarmLeadsCount"><?php echo $globalStatusCounts['warm'] ?? 0; ?></div><div class="stat-label">Warm</div></div>
        <div class="stat-card"><div class="stat-icon bg-info bg-opacity-10 text-info"><i class="fas fa-snowflake"></i></div><div class="stat-value" id="overallColdLeadsCount"><?php echo $globalStatusCounts['cold'] ?? 0; ?></div><div class="stat-label">Cold</div></div>
        <div class="stat-card"><div class="stat-icon bg-success bg-opacity-10 text-success"><i class="fas fa-trophy"></i></div><div class="stat-value" id="overallConvertedLeadsCount"><?php echo $globalConvertedLeads; ?></div><div class="stat-label">Converted</div></div>
        <div class="stat-card"><div class="stat-icon bg-danger bg-opacity-10 text-danger"><i class="fas fa-times-circle"></i></div><div class="stat-value" id="overallLostLeadsCount"><?php echo $globalStatusCounts['lost'] ?? 0; ?></div><div class="stat-label">Lost</div></div>
        <div class="stat-card"><div class="stat-icon bg-success bg-opacity-10 text-success"><i class="fas fa-phone-volume"></i></div><div class="stat-value" id="overallCallsDoneCount"><?php echo (int)($globalCommunicationStats['calls_done'] ?? 0); ?></div><div class="stat-label">Calls Done</div></div>
        <div class="stat-card"><div class="stat-icon bg-primary bg-opacity-10 text-primary"><i class="fas fa-video"></i></div><div class="stat-value" id="overallGoogleMeetsCount"><?php echo (int)($globalCommunicationStats['google_meets_done'] ?? 0); ?></div><div class="stat-label">Google Meets</div></div>
        <div class="stat-card"><div class="stat-icon bg-dark bg-opacity-10 text-dark"><i class="fas fa-percent"></i></div><div class="stat-value"><?php echo $globalConversionRate; ?>%</div><div class="stat-label">Conversion Rate</div></div>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="chart-card">
                <div class="chart-header"><h5 class="mb-0">Overall Lead Growth</h5></div>
                <div style="height: 300px;"><canvas id="overallLeadsChart"></canvas></div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="chart-card">
                <div class="chart-header"><h5 class="mb-0">Overall Leads by Campaign</h5></div>
                <div style="height: 300px;"><canvas id="overallSourceChart"></canvas></div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="chart-card">
                <div class="chart-header">
                    <div>
                        <h5 class="mb-1">Overall Revenue Projection</h5>
                        <small class="text-muted">Weighted: ₹<?php echo number_format($overallRevenueWeightedTotal, 0); ?></small>
                    </div>
                </div>
                <div class="small text-muted mb-3">Open pipeline: ₹<?php echo number_format($overallRevenuePipelineTotal, 0); ?></div>
                <div style="height: 300px;"><canvas id="overallRevenueChart"></canvas></div>
            </div>
        </div>
    </div>
</div>

<script>
    const overallMonthLabels = <?php echo json_encode(array_keys($overallMonthlyData)); ?>;
    const overallMonthlyLeads = <?php echo json_encode(array_values($overallMonthlyData)); ?>;
    const overallRevenueData = <?php echo json_encode(array_values($overallRevenueData)); ?>;
    const overallSourceLabels = <?php echo json_encode(array_keys($overallCampaignData)); ?>;
    const overallSourceValues = <?php echo json_encode(array_values($overallCampaignData)); ?>;

    new Chart(document.getElementById('overallLeadsChart'), {
        type: 'line',
        data: {
            labels: overallMonthLabels,
            datasets: [{
                label: 'Overall Leads',
                data: overallMonthlyLeads,
                borderColor: '#111827',
                backgroundColor: 'rgba(17, 24, 39, 0.08)',
                tension: 0.4,
                fill: true
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });

    new Chart(document.getElementById('overallSourceChart'), {
        type: 'doughnut',
        data: {
            labels: overallSourceLabels,
            datasets: [{
                data: overallSourceValues,
                backgroundColor: ['#111827', '#4f46e5', '#10b981', '#f59e0b', '#ef4444', '#6366f1'],
                borderWidth: 0
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });

    new Chart(document.getElementById('overallRevenueChart'), {
        type: 'bar',
        data: {
            labels: overallMonthLabels,
            datasets: [{
                label: 'Overall Revenue (₹)',
                data: overallRevenueData,
                backgroundColor: 'rgba(17, 24, 39, 0.18)',
                borderColor: '#111827',
                borderWidth: 2
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });

    async function refreshOverallStats() {
        try {
            const response = await fetch('ajax/admin_dashboard_stats.php', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await response.json();
            if (!data.success) return;

            const overall = data.overall || {};
            const map = {
                overallTotalLeadsCount: overall.total,
                overallContactedLeadsCount: overall.contacted,
                overallQualifiedLeadsCount: overall.qualified,
                overallProposalSentLeadsCount: overall.proposal_sent,
                overallHotLeadsCount: overall.hot,
                overallWarmLeadsCount: overall.warm,
                overallColdLeadsCount: overall.cold,
                overallConvertedLeadsCount: overall.converted,
                overallLostLeadsCount: overall.lost
            };
            Object.entries(map).forEach(([id, value]) => {
                const el = document.getElementById(id);
                if (el) el.textContent = value ?? 0;
            });
        } catch (error) {
            console.error('Failed to refresh overall dashboard stats', error);
        }
    }

    async function refreshOverallCommunicationStats() {
        try {
            const response = await fetch('ajax_communication_stats.php', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await response.json();
            if (!data.success) return;
            const callsEl = document.getElementById('overallCallsDoneCount');
            const meetsEl = document.getElementById('overallGoogleMeetsCount');
            if (callsEl) callsEl.textContent = data.global_stats?.calls_done ?? 0;
            if (meetsEl) meetsEl.textContent = data.global_stats?.google_meets_done ?? 0;
        } catch (error) {
            console.error('Failed to refresh overall communication stats', error);
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        refreshOverallStats();
        refreshOverallCommunicationStats();
        setInterval(refreshOverallStats, 15000);
        setInterval(refreshOverallCommunicationStats, 15000);
        window.addEventListener('focus', refreshOverallStats);
        window.addEventListener('focus', refreshOverallCommunicationStats);
    });
</script>
</body>
</html>

