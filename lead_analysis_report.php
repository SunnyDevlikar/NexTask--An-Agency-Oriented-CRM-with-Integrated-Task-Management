<?php
session_start();
include 'db.php';
require_role(['superadmin', 'admin', 'user']);

$report_role = $_SESSION['role'] ?? 'user';
$report_user_id = (int)($_SESSION['user_id'] ?? 0);
$dashboard_back_link = $report_role === 'superadmin' ? 'superadmin_dashboard.php' : ($report_role === 'admin' ? 'dashboard_advanced.php' : 'user_dashboard.php');

function appendLeadReportScope($sql, $params = [], $alias = '') {
    global $report_role, $report_user_id;

    if ($report_role !== 'user') {
        return [$sql, $params];
    }

    $prefix = $alias !== '' ? rtrim($alias, '.') . '.' : '';
    $condition = "(" . $prefix . "assigned_to = ? OR EXISTS (SELECT 1 FROM lead_assignments la WHERE la.lead_id = " . $prefix . "id AND la.user_id = ?))";
    $sql .= (stripos($sql, ' where ') !== false ? " AND " : " WHERE ") . $condition;
    $params[] = $report_user_id;
    $params[] = $report_user_id;

    return [$sql, $params];
}

logSystemActivity($_SESSION['user_id'], 'view_report', "Viewed Lead Analysis Report for Year: " . (isset($_GET['year']) ? $_GET['year'] : date('Y')));

$selected_year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$current_year = intval(date('Y'));
$current_month = intval(date('n'));
$current_week = intval(date('W'));

global $pdo, $conn, $db_type;

// Notify superadmins that a report was viewed
try {
    $title = "Report Viewed";
    $msg = ($_SESSION['username'] ?? 'User') . " viewed the Lead Analysis Report for " . $selected_year;
    $viewer_id = $_SESSION['user_id'] ?? 0;
    
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'superadmin' AND id != ?");
        $stmt->execute([$viewer_id]);
        while ($row = $stmt->fetch()) {
            $ins = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
            $ins->execute([$row['id'], $title, $msg]);
        }
    } else {
        $stmt = $conn->prepare("SELECT id FROM users WHERE role = 'superadmin' AND id != ?");
        if ($stmt) {
            $stmt->bind_param("i", $viewer_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $ins = $conn->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
                if ($ins) {
                    $ins->bind_param("iss", $row['id'], $title, $msg);
                    $ins->execute();
                }
            }
        }
    }
} catch (\Throwable $e) {}

// 1. Fetch available years for filter
$years = [];
try {
    [$sql, $params] = appendLeadReportScope("SELECT DISTINCT YEAR(created_at) as y FROM leads", []);
    $sql .= " ORDER BY y DESC";
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            $years = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            if (!empty($params)) {
                $types = str_repeat('i', count($params));
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) while($row = $res->fetch_assoc()) $years[] = $row['y'];
        }
    }
} catch (\Throwable $e) {}
if (empty($years)) $years = [date('Y')];

// 2. Monthly Data for Selected Year (Bar Chart)
$monthly_counts = array_fill(1, 12, 0);
$monthly_converted = array_fill(1, 12, 0);
try {
    // Total Leads Created
    [$sql, $params] = appendLeadReportScope("SELECT MONTH(created_at) as m, COUNT(*) as c FROM leads WHERE YEAR(created_at) = ?", [$selected_year]);
    $sql .= " GROUP BY m";
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            while($row = $stmt->fetch()) $monthly_counts[$row['m']] = $row['c'];
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) while($row = $res->fetch_assoc()) $monthly_counts[$row['m']] = $row['c'];
        }
    }

    // Converted Leads (Created in that month)
    [$sql, $params] = appendLeadReportScope("SELECT MONTH(created_at) as m, COUNT(*) as c FROM leads WHERE YEAR(created_at) = ? AND status = 'converted'", [$selected_year]);
    $sql .= " GROUP BY m";
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            while($row = $stmt->fetch()) $monthly_converted[$row['m']] = $row['c'];
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) while($row = $res->fetch_assoc()) $monthly_converted[$row['m']] = $row['c'];
        }
    }
} catch (\Throwable $e) {}

// 3. Yearly Data History (Bar Chart)
$yearly_counts = [];
try {
    [$sql, $params] = appendLeadReportScope("SELECT YEAR(created_at) as y, COUNT(*) as c FROM leads", []);
    $sql .= " GROUP BY y ORDER BY y ASC";
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            while($row = $stmt->fetch()) $yearly_counts[$row['y']] = $row['c'];
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            if (!empty($params)) {
                $types = str_repeat('i', count($params));
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) while($row = $res->fetch_assoc()) $yearly_counts[$row['y']] = $row['c'];
        }
    }
} catch (\Throwable $e) {}

// 4. Status Distribution for Selected Year (Pie Chart)
$status_counts = [];
try {
    [$sql, $params] = appendLeadReportScope("SELECT status, COUNT(*) as c FROM leads WHERE YEAR(created_at) = ?", [$selected_year]);
    $sql .= " GROUP BY status";
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            while($row = $stmt->fetch()) $status_counts[$row['status']] = $row['c'];
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) while($row = $res->fetch_assoc()) $status_counts[$row['status']] = $row['c'];
        }
    }
} catch (\Throwable $e) {}

// 5. Weekly, Monthly, Yearly Stats (Snapshot)
$snapshot_month = $current_month;
$snapshot_week = $current_week;
$requested_week = isset($_GET['week']) ? intval($_GET['week']) : null;
$available_weeks = [];
$weekly_prev_week = null;
$weekly_next_week = null;
$latest_date_in_year = null;
$weekly_total = 0;
$weekly_converted = 0;
$monthly_total = 0;
$monthly_converted_snapshot = 0;
$yearly_total = array_sum($monthly_counts);
$yearly_converted = intval($status_counts['converted'] ?? 0);
$snapshot_quarter = ceil($snapshot_month / 3);
$snapshot_half = ceil($snapshot_month / 6);
$h_start = ($snapshot_half == 1) ? 1 : 7;
$h_end = ($snapshot_half == 1) ? 6 : 12;
$quarterly_total = 0;
$quarterly_converted = 0;
$half_total = 0;
$half_converted = 0;

try {
    // Always anchor snapshots to latest available lead date in selected year.
    // This avoids empty weekly view when current week has no new leads yet.
    [$sql, $params] = appendLeadReportScope("SELECT MAX(created_at) AS latest_date FROM leads WHERE YEAR(created_at) = ?", [$selected_year]);
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            $latest_date_in_year = $stmt->fetchColumn();
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                $row = $res->fetch_assoc();
                $latest_date_in_year = $row['latest_date'] ?? null;
            }
        }
    }

    if (!empty($latest_date_in_year)) {
        $snapshot_month = intval(date('n', strtotime($latest_date_in_year)));
        $snapshot_week = intval(date('W', strtotime($latest_date_in_year)));
        $snapshot_quarter = ceil($snapshot_month / 3);
        $snapshot_half = ceil($snapshot_month / 6);
        $h_start = ($snapshot_half == 1) ? 1 : 7;
        $h_end = ($snapshot_half == 1) ? 6 : 12;
    }

    [$sql, $params] = appendLeadReportScope("SELECT DISTINCT WEEK(created_at, 1) AS w FROM leads WHERE YEAR(created_at) = ?", [$selected_year]);
    $sql .= " ORDER BY w DESC";
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $week_num = intval($row['w'] ?? 0);
                if ($week_num > 0) $available_weeks[] = $week_num;
            }
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $week_num = intval($row['w'] ?? 0);
                    if ($week_num > 0) $available_weeks[] = $week_num;
                }
            }
        }
    }

    if (!empty($available_weeks)) {
        if (!empty($requested_week) && in_array($requested_week, $available_weeks, true)) {
            $snapshot_week = $requested_week;
        } else {
            $snapshot_week = $available_weeks[0];
        }
        $week_index = array_search($snapshot_week, $available_weeks, true);
        if ($week_index !== false) {
            if (isset($available_weeks[$week_index + 1])) {
                $weekly_prev_week = intval($available_weeks[$week_index + 1]);
            }
            if ($week_index > 0 && isset($available_weeks[$week_index - 1])) {
                $weekly_next_week = intval($available_weeks[$week_index - 1]);
            }
        }
    }

    [$sql, $params] = appendLeadReportScope("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted
            FROM leads
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?", [$selected_year, $snapshot_month]);
    if ($db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $monthly_total = intval($row['total'] ?? 0);
        $monthly_converted_snapshot = intval($row['converted'] ?? 0);
    } else {
        $stmt = $conn->prepare($sql);
        $types = str_repeat('i', count($params));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $monthly_total = intval($row['total'] ?? 0);
        $monthly_converted_snapshot = intval($row['converted'] ?? 0);
    }

    [$sql, $params] = appendLeadReportScope("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted
            FROM leads
            WHERE YEAR(created_at) = ? AND WEEK(created_at, 1) = ?", [$selected_year, $snapshot_week]);
    if ($db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $weekly_total = intval($row['total'] ?? 0);
        $weekly_converted = intval($row['converted'] ?? 0);
    } else {
        $stmt = $conn->prepare($sql);
        $types = str_repeat('i', count($params));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $weekly_total = intval($row['total'] ?? 0);
        $weekly_converted = intval($row['converted'] ?? 0);
    }

    // Quarterly Stats
    [$sql, $params] = appendLeadReportScope("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted
            FROM leads WHERE YEAR(created_at) = ? AND QUARTER(created_at) = ?", [$selected_year, $snapshot_quarter]);
    if ($db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $quarterly_total = intval($row['total'] ?? 0);
        $quarterly_converted = intval($row['converted'] ?? 0);
    } else {
        $stmt = $conn->prepare($sql);
        $types = str_repeat('i', count($params));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $quarterly_total = intval($row['total'] ?? 0);
        $quarterly_converted = intval($row['converted'] ?? 0);
    }

    // Half-yearly Stats
    $h_start = ($snapshot_half == 1) ? 1 : 7;
    $h_end = ($snapshot_half == 1) ? 6 : 12;
    [$sql, $params] = appendLeadReportScope("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted
            FROM leads WHERE YEAR(created_at) = ? AND MONTH(created_at) BETWEEN ? AND ?", [$selected_year, $h_start, $h_end]);
    if ($db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $half_total = intval($row['total'] ?? 0);
        $half_converted = intval($row['converted'] ?? 0);
    } else {
        $stmt = $conn->prepare($sql);
        $types = str_repeat('i', count($params));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $half_total = intval($row['total'] ?? 0);
        $half_converted = intval($row['converted'] ?? 0);
    }
} catch (Exception $e) {}

$weekly_rate = $weekly_total > 0 ? round(($weekly_converted / $weekly_total) * 100, 1) : 0;
$monthly_rate = $monthly_total > 0 ? round(($monthly_converted_snapshot / $monthly_total) * 100, 1) : 0;
$quarterly_rate = $quarterly_total > 0 ? round(($quarterly_converted / $quarterly_total) * 100, 1) : 0;
$half_rate = $half_total > 0 ? round(($half_converted / $half_total) * 100, 1) : 0;
$yearly_rate = $yearly_total > 0 ? round(($yearly_converted / $yearly_total) * 100, 1) : 0;
$snapshot_month_name = date('F', mktime(0, 0, 0, $snapshot_month, 1));
$selected_view = isset($_GET['view']) ? strtolower(trim($_GET['view'])) : 'monthly';
if (!in_array($selected_view, ['weekly', 'monthly', 'quarterly', 'half-yearly', 'yearly'], true)) {
    $selected_view = 'monthly';
}
$history_mode = isset($_GET['history_mode']) ? strtolower(trim((string)$_GET['history_mode'])) : 'year';
if (!in_array($history_mode, ['year', 'month', 'day', 'month_week', 'custom'], true)) {
    $history_mode = 'year';
}
$history_month = isset($_GET['history_month']) ? max(1, min(12, intval($_GET['history_month']))) : $snapshot_month;
$history_week_of_month = isset($_GET['history_week_of_month']) ? max(1, min(5, intval($_GET['history_week_of_month']))) : 1;
$history_day = trim((string)($_GET['history_day'] ?? ''));
$history_date_from = trim((string)($_GET['history_date_from'] ?? ''));
$history_date_to = trim((string)($_GET['history_date_to'] ?? ''));
$history_range_start = null;
$history_range_end = null;
$history_label = '';

try {
    if ($history_mode === 'day' && $history_day !== '') {
        $day_dt = DateTime::createFromFormat('Y-m-d', $history_day);
        if ($day_dt) {
            $history_range_start = $day_dt->format('Y-m-d');
            $history_range_end = $day_dt->format('Y-m-d');
            $history_label = $day_dt->format('M j, Y');
        } else {
            $history_mode = 'year';
        }
    }

    if ($history_mode === 'custom' && $history_date_from !== '' && $history_date_to !== '') {
        $custom_start = DateTime::createFromFormat('Y-m-d', $history_date_from);
        $custom_end = DateTime::createFromFormat('Y-m-d', $history_date_to);
        if ($custom_start && $custom_end) {
            if ($custom_start > $custom_end) {
                [$custom_start, $custom_end] = [$custom_end, $custom_start];
            }
            $history_range_start = $custom_start->format('Y-m-d');
            $history_range_end = $custom_end->format('Y-m-d');
            $history_label = $custom_start->format('M j, Y') . ' to ' . $custom_end->format('M j, Y');
        } else {
            $history_mode = 'year';
        }
    }

    if ($history_mode === 'month') {
        $month_start = new DateTime(sprintf('%04d-%02d-01', $selected_year, $history_month));
        $month_end = clone $month_start;
        $month_end->modify('last day of this month');
        $history_range_start = $month_start->format('Y-m-d');
        $history_range_end = $month_end->format('Y-m-d');
        $history_label = $month_start->format('F Y');
    } elseif ($history_mode === 'month_week') {
        $month_start = new DateTime(sprintf('%04d-%02d-01', $selected_year, $history_month));
        $month_end = clone $month_start;
        $month_end->modify('last day of this month');
        $week_start = clone $month_start;
        $week_start->modify('+' . (($history_week_of_month - 1) * 7) . ' days');
        $week_end = clone $week_start;
        $week_end->modify('+6 days');
        if ($week_end > $month_end) {
            $week_end = clone $month_end;
        }
        $history_range_start = $week_start->format('Y-m-d');
        $history_range_end = $week_end->format('Y-m-d');
        $history_label = $month_start->format('F Y') . ' - Week ' . $history_week_of_month . ' (' . $week_start->format('M j') . ' to ' . $week_end->format('M j') . ')';
    } elseif ($history_mode === 'year') {
        $history_range_start = sprintf('%04d-01-01', $selected_year);
        $history_range_end = sprintf('%04d-12-31', $selected_year);
        $history_label = (string)$selected_year;
    }
} catch (\Throwable $e) {
    $history_range_start = sprintf('%04d-01-01', $selected_year);
    $history_range_end = sprintf('%04d-12-31', $selected_year);
    $history_label = (string)$selected_year;
    $history_mode = 'year';
}

$history_total = 0;
$history_converted = 0;
$history_lost = 0;
$history_conversion_rate = 0;
$history_rows = [];
$history_status_breakdown = [];

if (!empty($history_range_start) && !empty($history_range_end)) {
    try {
        [$summary_sql, $summary_params] = appendLeadReportScope("SELECT 
                            COUNT(*) AS total,
                            SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted,
                            SUM(CASE WHEN status = 'lost' THEN 1 ELSE 0 END) AS lost
                        FROM leads
                        WHERE DATE(created_at) BETWEEN ? AND ?", [$history_range_start, $history_range_end]);

        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare($summary_sql);
            $stmt->execute($summary_params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $history_total = intval($row['total'] ?? 0);
            $history_converted = intval($row['converted'] ?? 0);
            $history_lost = intval($row['lost'] ?? 0);

            [$status_sql, $status_params] = appendLeadReportScope("SELECT status, COUNT(*) AS c FROM leads WHERE DATE(created_at) BETWEEN ? AND ?", [$history_range_start, $history_range_end]);
            $status_sql .= " GROUP BY status ORDER BY c DESC";
            $status_stmt = $pdo->prepare($status_sql);
            $status_stmt->execute($status_params);
            while ($row = $status_stmt->fetch(PDO::FETCH_ASSOC)) {
                $history_status_breakdown[$row['status']] = intval($row['c'] ?? 0);
            }

            [$history_sql, $history_params] = appendLeadReportScope("SELECT DATE(created_at) AS report_date,
                                                  COUNT(*) AS total,
                                                  SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted,
                                                  SUM(CASE WHEN status = 'lost' THEN 1 ELSE 0 END) AS lost
                                           FROM leads
                                           WHERE DATE(created_at) BETWEEN ? AND ?", [$history_range_start, $history_range_end]);
            $history_sql .= " GROUP BY DATE(created_at) ORDER BY DATE(created_at) ASC";
            $history_stmt = $pdo->prepare($history_sql);
            $history_stmt->execute($history_params);
            $history_rows = $history_stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $conn->prepare($summary_sql);
            if ($stmt) {
                $types = '';
                foreach ($summary_params as $param) { $types .= is_int($param) ? 'i' : 's'; }
                $stmt->bind_param($types, ...$summary_params);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : [];
                $history_total = intval($row['total'] ?? 0);
                $history_converted = intval($row['converted'] ?? 0);
                $history_lost = intval($row['lost'] ?? 0);
            }

            [$status_sql, $status_params] = appendLeadReportScope("SELECT status, COUNT(*) AS c FROM leads WHERE DATE(created_at) BETWEEN ? AND ?", [$history_range_start, $history_range_end]);
            $status_sql .= " GROUP BY status ORDER BY c DESC";
            $status_stmt = $conn->prepare($status_sql);
            if ($status_stmt) {
                $types = '';
                foreach ($status_params as $param) { $types .= is_int($param) ? 'i' : 's'; }
                $status_stmt->bind_param($types, ...$status_params);
                $status_stmt->execute();
                $res = $status_stmt->get_result();
                if ($res) {
                    while ($row = $res->fetch_assoc()) {
                        $history_status_breakdown[$row['status']] = intval($row['c'] ?? 0);
                    }
                }
            }

            [$history_sql, $history_params] = appendLeadReportScope("SELECT DATE(created_at) AS report_date,
                                                   COUNT(*) AS total,
                                                   SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted,
                                                   SUM(CASE WHEN status = 'lost' THEN 1 ELSE 0 END) AS lost
                                            FROM leads
                                            WHERE DATE(created_at) BETWEEN ? AND ?", [$history_range_start, $history_range_end]);
            $history_sql .= " GROUP BY DATE(created_at) ORDER BY DATE(created_at) ASC";
            $history_stmt = $conn->prepare($history_sql);
            if ($history_stmt) {
                $types = '';
                foreach ($history_params as $param) { $types .= is_int($param) ? 'i' : 's'; }
                $history_stmt->bind_param($types, ...$history_params);
                $history_stmt->execute();
                $res = $history_stmt->get_result();
                if ($res) {
                    while ($row = $res->fetch_assoc()) {
                        $history_rows[] = $row;
                    }
                }
            }
        }
    } catch (\Throwable $e) {}
}

$history_conversion_rate = $history_total > 0 ? round(($history_converted / $history_total) * 100, 1) : 0;
$history_chart_labels = [];
$history_chart_total_series = [];
$history_chart_converted_series = [];
foreach ($history_rows as $history_row) {
    $history_chart_labels[] = date('M j', strtotime((string)$history_row['report_date']));
    $history_chart_total_series[] = intval($history_row['total'] ?? 0);
    $history_chart_converted_series[] = intval($history_row['converted'] ?? 0);
}
$weekly_view_base = "lead_analysis_report.php?year={$selected_year}&view=weekly";
$weekly_view_with_current_week = $weekly_view_base . "&week=" . intval($snapshot_week);
$month_labels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
$week_labels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
$weekly_counts = array_fill(0, 7, 0);
$weekly_converted_counts = array_fill(0, 7, 0);
$max_monthly_value = !empty($monthly_counts) ? max($monthly_counts) : 0;
$max_yearly_value = !empty($yearly_counts) ? max($yearly_counts) : 0;
$status_palette = ['#4e73df', '#1cc88a', '#36b9cc', '#f6c23e', '#e74c3c', '#858796', '#20c997', '#fd7e14'];
$view_status_counts = [];
$trend_title = '';

try {
    [$sql, $params] = appendLeadReportScope("SELECT WEEKDAY(created_at) AS d, COUNT(*) AS total, SUM(CASE WHEN status = 'converted' THEN 1 ELSE 0 END) AS converted
            FROM leads
            WHERE YEAR(created_at) = ? AND WEEK(created_at, 1) = ?
            ", [$selected_year, $snapshot_week]);
    $sql .= " GROUP BY d";
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $day = intval($row['d']);
                if ($day >= 0 && $day <= 6) {
                    $weekly_counts[$day] = intval($row['total'] ?? 0);
                    $weekly_converted_counts[$day] = intval($row['converted'] ?? 0);
                }
            }
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $day = intval($row['d']);
                    if ($day >= 0 && $day <= 6) {
                        $weekly_counts[$day] = intval($row['total'] ?? 0);
                        $weekly_converted_counts[$day] = intval($row['converted'] ?? 0);
                    }
                }
            }
        }
    }
} catch (\Throwable $e) {}

$quarterly_counts = array_fill(1, 4, 0);
$half_counts = array_fill(1, 2, 0);
try {
    [$sql, $params] = appendLeadReportScope("SELECT QUARTER(created_at) as q, COUNT(*) as c FROM leads WHERE YEAR(created_at) = ?", [$selected_year]);
    $sql .= " GROUP BY q";
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)) $quarterly_counts[$row['q']] = $row['c'];
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) while($row = $res->fetch_assoc()) $quarterly_counts[$row['q']] = $row['c'];
        }
    }

    [$sql, $params] = appendLeadReportScope("SELECT CASE WHEN MONTH(created_at) <= 6 THEN 1 ELSE 2 END as h, COUNT(*) as c FROM leads WHERE YEAR(created_at) = ?", [$selected_year]);
    $sql .= " GROUP BY h";
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        if ($stmt) {
            $stmt->execute($params);
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)) $half_counts[$row['h']] = $row['c'];
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('i', count($params));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) while($row = $res->fetch_assoc()) $half_counts[$row['h']] = $row['c'];
        }
    }
} catch (\Throwable $e) {}

try {
    if ($selected_view === 'weekly') {
        $trend_title = "Weekly Lead Trend (Week {$snapshot_week}, {$selected_year})";
        [$sql, $params] = appendLeadReportScope("SELECT status, COUNT(*) as c FROM leads WHERE YEAR(created_at) = ? AND WEEK(created_at, 1) = ?", [$selected_year, $snapshot_week]);
        $sql .= " GROUP BY status";
        if (isset($db_type) && $db_type === 'pdo') {
            $stmt = $pdo->prepare($sql);
            if ($stmt) {
                $stmt->execute($params);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $view_status_counts[$row['status']] = intval($row['c']);
            }
        } else {
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $types = str_repeat('i', count($params));
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) while ($row = $res->fetch_assoc()) $view_status_counts[$row['status']] = intval($row['c']);
            }
        }
    } elseif ($selected_view === 'yearly') {
        $trend_title = "Yearly Growth Analysis (Historical)";
        $view_status_counts = $status_counts;
    } elseif ($selected_view === 'quarterly') {
        $trend_title = "Quarterly Lead Trend (Q{$snapshot_quarter}, {$selected_year})";
        [$sql, $params] = appendLeadReportScope("SELECT status, COUNT(*) as c FROM leads WHERE YEAR(created_at) = ? AND QUARTER(created_at) = ?", [$selected_year, $snapshot_quarter]);
        $sql .= " GROUP BY status";
        if (isset($db_type) && $db_type === 'pdo') {
            $stmt = $pdo->prepare($sql);
            if ($stmt) {
                $stmt->execute($params);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $view_status_counts[$row['status']] = intval($row['c']);
            }
        } else {
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $types = str_repeat('i', count($params));
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) while ($row = $res->fetch_assoc()) $view_status_counts[$row['status']] = intval($row['c']);
            }
        }
    } elseif ($selected_view === 'half-yearly') {
        $trend_title = "Half-Yearly Lead Trend (H{$snapshot_half}, {$selected_year})";
        [$sql, $params] = appendLeadReportScope("SELECT status, COUNT(*) as c FROM leads WHERE YEAR(created_at) = ? AND MONTH(created_at) BETWEEN ? AND ?", [$selected_year, $h_start, $h_end]);
        $sql .= " GROUP BY status";
        if (isset($db_type) && $db_type === 'pdo') {
            $stmt = $pdo->prepare($sql);
            if ($stmt) {
                $stmt->execute($params);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $view_status_counts[$row['status']] = intval($row['c']);
            }
        } else {
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $types = str_repeat('i', count($params));
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) while ($row = $res->fetch_assoc()) $view_status_counts[$row['status']] = intval($row['c']);
            }
        }
    } else {
        $trend_title = "Monthly Lead Trend ({$selected_year})";
        [$sql, $params] = appendLeadReportScope("SELECT status, COUNT(*) as c FROM leads WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?", [$selected_year, $snapshot_month]);
        $sql .= " GROUP BY status";
        if (isset($db_type) && $db_type === 'pdo') {
            $stmt = $pdo->prepare($sql);
            if ($stmt) {
                $stmt->execute($params);
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $view_status_counts[$row['status']] = intval($row['c']);
            }
        } else {
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $types = str_repeat('i', count($params));
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) while ($row = $res->fetch_assoc()) $view_status_counts[$row['status']] = intval($row['c']);
            }
        }
    }
} catch (\Throwable $e) {
    $view_status_counts = $status_counts;
}

$max_weekly_value = max(array_merge($weekly_counts, $weekly_converted_counts));
$total_status_count = array_sum($view_status_counts);
$trend_pie_data = [];
if ($selected_view === 'weekly') {
    foreach ($week_labels as $idx => $label) {
        $val = intval($weekly_counts[$idx] ?? 0);
        if ($val > 0) $trend_pie_data[$label] = $val;
    }
} elseif ($selected_view === 'yearly') {
    foreach ($yearly_counts as $year => $count) {
        $val = intval($count);
        if ($val > 0) $trend_pie_data[(string)$year] = $val;
    }
} elseif ($selected_view === 'quarterly') {
    foreach (['Q1', 'Q2', 'Q3', 'Q4'] as $idx => $label) {
        $val = intval($quarterly_counts[$idx + 1] ?? 0);
        if ($val > 0) $trend_pie_data[$label] = $val;
    }
} elseif ($selected_view === 'half-yearly') {
    foreach (['H1 (Jan-Jun)', 'H2 (Jul-Dec)'] as $idx => $label) {
        $val = intval($half_counts[$idx + 1] ?? 0);
        if ($val > 0) $trend_pie_data[$label] = $val;
    }
} else {
    foreach ($month_labels as $idx => $label) {
        $month_no = $idx + 1;
        $val = intval($monthly_counts[$month_no] ?? 0);
        if ($val > 0) $trend_pie_data[$label] = $val;
    }
}
$trend_total_count = array_sum($trend_pie_data);
$trend_chart_labels = array_values(array_keys($trend_pie_data));
$trend_chart_series = array_values(array_map('intval', $trend_pie_data));
$status_chart_labels = [];
$status_chart_series = [];
foreach ($view_status_counts as $status => $count) {
    $status_chart_labels[] = ucfirst((string)$status);
    $status_chart_series[] = intval($count);
}
$trend_pie_download_url = "lead_analysis_report.php?year={$selected_year}&view={$selected_view}";
if ($selected_view === 'weekly') {
    $trend_pie_download_url .= '&week=' . intval($snapshot_week);
}
$trend_pie_download_url .= '&download=trend_pie';

$trend_pie_svg_markup = '';
if ($trend_total_count > 0) {
    $svg_width = 820;
    $svg_height = 320;
    $cx = 150;
    $cy = 165;
    $radius = 95;
    $start_angle = -90.0;
    $legend_x = 290;
    $legend_y = 50;
    $legend_step = 22;
    $slice_index = 0;
    $path_markup = '';
    $legend_markup = '';

    foreach ($trend_pie_data as $label => $count) {
        $count = intval($count);
        if ($count <= 0) continue;
        $color = $status_palette[$slice_index % count($status_palette)];
        $slice_index++;
        $slice_angle = ($count / $trend_total_count) * 360.0;
        $end_angle = $start_angle + $slice_angle;
        $start_rad = deg2rad($start_angle);
        $end_rad = deg2rad($end_angle);
        $x1 = $cx + ($radius * cos($start_rad));
        $y1 = $cy + ($radius * sin($start_rad));
        $x2 = $cx + ($radius * cos($end_rad));
        $y2 = $cy + ($radius * sin($end_rad));
        $large_arc = ($slice_angle > 180) ? 1 : 0;
        if ($slice_angle >= 359.99) {
            $path_markup .= '<circle cx="' . number_format($cx, 2, '.', '') . '" cy="' . number_format($cy, 2, '.', '') . '" r="' . number_format($radius, 2, '.', '') . '" fill="' . htmlspecialchars($color) . '"></circle>';
        } else {
            $path_markup .= '<path d="M ' . number_format($cx, 2, '.', '') . ' ' . number_format($cy, 2, '.', '') .
                            ' L ' . number_format($x1, 2, '.', '') . ' ' . number_format($y1, 2, '.', '') .
                            ' A ' . number_format($radius, 2, '.', '') . ' ' . number_format($radius, 2, '.', '') .
                            ' 0 ' . $large_arc . ' 1 ' . number_format($x2, 2, '.', '') . ' ' . number_format($y2, 2, '.', '') .
                            ' Z" fill="' . htmlspecialchars($color) . '"></path>';
        }
        $pct = round(($count / $trend_total_count) * 100, 1);
        $legend_row_y = $legend_y + (($slice_index - 1) * $legend_step);
        $legend_markup .= '<rect x="' . $legend_x . '" y="' . $legend_row_y . '" width="12" height="12" fill="' . htmlspecialchars($color) . '"></rect>';
        $legend_markup .= '<text x="' . ($legend_x + 18) . '" y="' . ($legend_row_y + 10) . '" fill="#343a40" font-size="12" font-family="Arial, sans-serif">' .
                          htmlspecialchars($label) . ': ' . $count . ' (' . $pct . '%)</text>';
        $start_angle = $end_angle;
    }

    $trend_pie_svg_markup = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $svg_width . '" height="' . $svg_height . '" viewBox="0 0 ' . $svg_width . ' ' . $svg_height . '">'
                          . '<rect x="0" y="0" width="' . $svg_width . '" height="' . $svg_height . '" fill="#ffffff"></rect>'
                          . '<text x="20" y="28" fill="#212529" font-size="18" font-family="Arial, sans-serif">' . htmlspecialchars($trend_title) . '</text>'
                          . $path_markup
                          . '<circle cx="' . number_format($cx, 2, '.', '') . '" cy="' . number_format($cy, 2, '.', '') . '" r="50" fill="#ffffff"></circle>'
                          . '<text x="' . number_format($cx - 18, 2, '.', '') . '" y="' . number_format($cy + 6, 2, '.', '') . '" fill="#495057" font-size="16" font-family="Arial, sans-serif">' . $trend_total_count . '</text>'
                          . $legend_markup
                          . '</svg>';
} else {
    $trend_pie_svg_markup = '<svg xmlns="http://www.w3.org/2000/svg" width="820" height="320" viewBox="0 0 820 320">'
                          . '<rect x="0" y="0" width="820" height="320" fill="#ffffff"></rect>'
                          . '<text x="20" y="28" fill="#212529" font-size="18" font-family="Arial, sans-serif">' . htmlspecialchars($trend_title) . '</text>'
                          . '<text x="20" y="80" fill="#6c757d" font-size="14" font-family="Arial, sans-serif">No trend data available.</text>'
                          . '</svg>';
}

$status_pie_download_url = "lead_analysis_report.php?year={$selected_year}&view={$selected_view}";
if ($selected_view === 'weekly') {
    $status_pie_download_url .= '&week=' . intval($snapshot_week);
}
$status_pie_download_url .= '&download=status_pie';

$status_pie_svg_markup = '';
if ($total_status_count > 0) {
    $svg_width = 520;
    $svg_height = 320;
    $cx = 140;
    $cy = 160;
    $radius = 95;
    $start_angle = -90.0;
    $legend_x = 270;
    $legend_y = 45;
    $legend_step = 28;
    $slice_index = 0;
    $path_markup = '';
    $legend_markup = '';

    foreach ($view_status_counts as $status => $count) {
        $count = intval($count);
        if ($count <= 0) continue;
        $color = $status_palette[$slice_index % count($status_palette)];
        $slice_index++;
        $slice_angle = ($count / $total_status_count) * 360.0;
        $end_angle = $start_angle + $slice_angle;
        $start_rad = deg2rad($start_angle);
        $end_rad = deg2rad($end_angle);
        $x1 = $cx + ($radius * cos($start_rad));
        $y1 = $cy + ($radius * sin($start_rad));
        $x2 = $cx + ($radius * cos($end_rad));
        $y2 = $cy + ($radius * sin($end_rad));
        $large_arc = ($slice_angle > 180) ? 1 : 0;
        if ($slice_angle >= 359.99) {
            $path_markup .= '<circle cx="' . number_format($cx, 2, '.', '') . '" cy="' . number_format($cy, 2, '.', '') . '" r="' . number_format($radius, 2, '.', '') . '" fill="' . htmlspecialchars($color) . '"></circle>';
        } else {
            $path_markup .= '<path d="M ' . number_format($cx, 2, '.', '') . ' ' . number_format($cy, 2, '.', '') .
                            ' L ' . number_format($x1, 2, '.', '') . ' ' . number_format($y1, 2, '.', '') .
                            ' A ' . number_format($radius, 2, '.', '') . ' ' . number_format($radius, 2, '.', '') .
                            ' 0 ' . $large_arc . ' 1 ' . number_format($x2, 2, '.', '') . ' ' . number_format($y2, 2, '.', '') .
                            ' Z" fill="' . htmlspecialchars($color) . '"></path>';
        }
        $pct = round(($count / $total_status_count) * 100, 1);
        $legend_row_y = $legend_y + (($slice_index - 1) * $legend_step);
        $legend_markup .= '<rect x="' . $legend_x . '" y="' . $legend_row_y . '" width="12" height="12" fill="' . htmlspecialchars($color) . '"></rect>';
        $legend_markup .= '<text x="' . ($legend_x + 18) . '" y="' . ($legend_row_y + 10) . '" fill="#343a40" font-size="13" font-family="Arial, sans-serif">' .
                          htmlspecialchars(ucfirst($status)) . ': ' . $count . ' (' . $pct . '%)</text>';
        $start_angle = $end_angle;
    }

    $status_pie_svg_markup = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $svg_width . '" height="' . $svg_height . '" viewBox="0 0 ' . $svg_width . ' ' . $svg_height . '">'
                           . '<rect x="0" y="0" width="' . $svg_width . '" height="' . $svg_height . '" fill="#ffffff"></rect>'
                           . '<text x="20" y="28" fill="#212529" font-size="18" font-family="Arial, sans-serif">Lead Status Distribution (' . htmlspecialchars(ucfirst($selected_view)) . ')</text>'
                           . $path_markup
                           . '<circle cx="' . number_format($cx, 2, '.', '') . '" cy="' . number_format($cy, 2, '.', '') . '" r="50" fill="#ffffff"></circle>'
                           . '<text x="' . number_format($cx - 18, 2, '.', '') . '" y="' . number_format($cy + 6, 2, '.', '') . '" fill="#495057" font-size="16" font-family="Arial, sans-serif">' . $total_status_count . '</text>'
                           . $legend_markup
                           . '</svg>';
} else {
    $status_pie_svg_markup = '<svg xmlns="http://www.w3.org/2000/svg" width="520" height="320" viewBox="0 0 520 320">'
                           . '<rect x="0" y="0" width="520" height="320" fill="#ffffff"></rect>'
                           . '<text x="20" y="28" fill="#212529" font-size="18" font-family="Arial, sans-serif">Lead Status Distribution (' . htmlspecialchars(ucfirst($selected_view)) . ')</text>'
                           . '<text x="20" y="80" fill="#6c757d" font-size="14" font-family="Arial, sans-serif">No status data available.</text>'
                           . '</svg>';
}

if (isset($_GET['download']) && $_GET['download'] === 'trend_pie') {
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="lead_trend_distribution_' . $selected_year . '_' . $selected_view . '.svg"');
    echo $trend_pie_svg_markup;
    exit();
}

if (isset($_GET['download']) && $_GET['download'] === 'status_pie') {
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="lead_status_distribution_' . $selected_year . '_' . $selected_view . '.svg"');
    echo $status_pie_svg_markup;
    exit();
}

// 6. User Performance Analysis
$user_performance = [];
try {
    $perf_params = [$selected_year];
    $time_filter_sql = "";

    if ($selected_view === 'weekly') {
        $time_filter_sql = " AND WEEK(l.created_at, 1) = ?";
        $perf_params[] = $snapshot_week;
    } elseif ($selected_view === 'monthly') {
        $time_filter_sql = " AND MONTH(l.created_at) = ?";
        $perf_params[] = $snapshot_month;
    } elseif ($selected_view === 'quarterly') {
        $time_filter_sql = " AND QUARTER(l.created_at) = ?";
        $perf_params[] = $snapshot_quarter;
    } elseif ($selected_view === 'half-yearly') {
        $time_filter_sql = " AND MONTH(l.created_at) BETWEEN ? AND ?";
        $perf_params[] = $h_start;
        $perf_params[] = $h_end;
    }

    $sql = "SELECT 
                u.id, 
                u.full_name, 
                u.username, 
                u.email, 
                COUNT(l.id) as total_leads,
                SUM(CASE WHEN l.status = 'converted' THEN 1 ELSE 0 END) as converted_leads,
                SUM(CASE WHEN l.status = 'new' THEN 1 ELSE 0 END) as new_leads,
                SUM(CASE WHEN l.status = 'contacted' THEN 1 ELSE 0 END) as contacted_leads,
                SUM(CASE WHEN l.status = 'qualified' THEN 1 ELSE 0 END) as qualified_leads,
                SUM(CASE WHEN l.status = 'proposal_sent' THEN 1 ELSE 0 END) as proposal_sent_leads,
                SUM(CASE WHEN l.status = 'hot' THEN 1 ELSE 0 END) as hot_leads,
                SUM(CASE WHEN l.status = 'warm' THEN 1 ELSE 0 END) as warm_leads,
                SUM(CASE WHEN l.status = 'cold' THEN 1 ELSE 0 END) as cold_leads,
                SUM(CASE WHEN l.status = 'lost' THEN 1 ELSE 0 END) as lost_leads
            FROM users u
            LEFT JOIN leads l ON u.id = l.assigned_to AND YEAR(l.created_at) = ?" . $time_filter_sql;

    if ($report_role === 'user') {
        $sql .= " AND (l.assigned_to = ? OR EXISTS (SELECT 1 FROM lead_assignments la WHERE la.lead_id = l.id AND la.user_id = ?))";
        $perf_params[] = $report_user_id;
        $perf_params[] = $report_user_id;
    }

    $sql .= " WHERE u.status = 'active'";
    if ($report_role === 'user') {
        $sql .= " AND u.id = ?";
        $perf_params[] = $report_user_id;
    }
    $sql .= "
            GROUP BY u.id, u.full_name, u.username, u.email
            ORDER BY converted_leads DESC, total_leads DESC";
            
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare($sql);
        if ($stmt) {
            $stmt->execute($perf_params);
            $user_performance = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } else {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = '';
            foreach ($perf_params as $param) {
                $types .= is_int($param) ? 'i' : 's';
            }
            $stmt->bind_param($types, ...$perf_params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $user_performance[] = $row;
                }
            }
        }
    }
} catch (\Throwable $e) {}

$user_names = [];
$user_total_leads = [];
$user_converted_leads = [];
$user_conversion_rates = [];

if (is_array($user_performance)) {
    foreach($user_performance as $up) {
        $name = !empty($up['full_name']) ? $up['full_name'] : $up['username'];
        $user_names[] = $name;
        $user_total_leads[] = (int)$up['total_leads'];
        $user_converted_leads[] = (int)$up['converted_leads'];
        $rate = $up['total_leads'] > 0 ? round(($up['converted_leads'] / $up['total_leads']) * 100, 1) : 0;
        $user_conversion_rates[] = $rate;
    }
}

$oversight_label = $history_label;
$lead_distribution_rows = [];
$campaign_performance_rows = [];
$stagnant_lead_rows = [];
$team_activity_rows = [];
$forecast_rows = [];
$lead_distribution_labels = [];
$lead_distribution_counts = [];
$campaign_chart_labels = [];
$campaign_chart_rates = [];
$velocity_avg_hours = 0;
$velocity_avg_days = 0;
$velocity_sample_size = 0;
$stagnant_threshold_days = 7;
$stagnant_count = 0;
$forecast_total_pipeline = 0.0;
$forecast_weighted_pipeline = 0.0;
$forecast_open_leads = 0;
$forecast_probability_map = [
    'new' => 0.10,
    'contacted' => 0.25,
    'qualified' => 0.45,
    'proposal_sent' => 0.70,
    'hot' => 0.80,
    'warm' => 0.55,
    'cold' => 0.15,
    'converted' => 1.00,
    'lost' => 0.00,
];

try {
    $range_start = $history_range_start;
    $range_end = $history_range_end;

    if (!empty($range_start) && !empty($range_end)) {
        if ($report_role === 'user') {
            $viewer_name = trim((string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'My Leads'));
            $distribution_sql = "SELECT
                                    ? AS user_name,
                                    COUNT(l.id) AS total_leads,
                                    SUM(CASE WHEN l.status = 'converted' THEN 1 ELSE 0 END) AS converted_leads,
                                    SUM(CASE WHEN l.status NOT IN ('converted', 'lost') THEN 1 ELSE 0 END) AS open_leads
                                 FROM leads l
                                 WHERE DATE(l.created_at) BETWEEN ? AND ?";
            [$distribution_sql, $distribution_params] = appendLeadReportScope($distribution_sql, [$viewer_name, $range_start, $range_end], 'l');

            if ($db_type === 'pdo') {
                $stmt = $pdo->prepare($distribution_sql);
                $stmt->execute($distribution_params);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    $lead_distribution_rows[] = $row;
                }
            } else {
                $stmt = $conn->prepare($distribution_sql);
                if ($stmt) {
                    $types = 'sssii';
                    $stmt->bind_param($types, ...$distribution_params);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    if ($res && ($row = $res->fetch_assoc())) {
                        $lead_distribution_rows[] = $row;
                    }
                }
            }
        } else {
            $distribution_sql = "SELECT 
                                    u.id,
                                    COALESCE(NULLIF(u.full_name, ''), u.username) AS user_name,
                                    COUNT(l.id) AS total_leads,
                                    SUM(CASE WHEN l.status = 'converted' THEN 1 ELSE 0 END) AS converted_leads,
                                    SUM(CASE WHEN l.status NOT IN ('converted', 'lost') THEN 1 ELSE 0 END) AS open_leads
                                 FROM users u
                                 INNER JOIN leads l ON l.assigned_to = u.id
                                 WHERE DATE(l.created_at) BETWEEN ? AND ?
                                 GROUP BY u.id, u.full_name, u.username
                                 ORDER BY total_leads DESC, user_name ASC";

            if ($db_type === 'pdo') {
                $stmt = $pdo->prepare($distribution_sql);
                $stmt->execute([$range_start, $range_end]);
                $lead_distribution_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $stmt = $conn->prepare($distribution_sql);
                if ($stmt) {
                    $stmt->bind_param("ss", $range_start, $range_end);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    if ($res) {
                        while ($row = $res->fetch_assoc()) {
                            $lead_distribution_rows[] = $row;
                        }
                    }
                }
            }
        }

        foreach ($lead_distribution_rows as $distribution_row) {
            $lead_distribution_labels[] = (string)($distribution_row['user_name'] ?? 'Unassigned');
            $lead_distribution_counts[] = (int)($distribution_row['total_leads'] ?? 0);
        }

        $campaign_sql = "SELECT
                            c.id,
                            c.name AS campaign_name,
                            COUNT(l.id) AS total_leads,
                            SUM(CASE WHEN l.status = 'converted' THEN 1 ELSE 0 END) AS converted_leads,
                            SUM(CASE WHEN l.status NOT IN ('converted', 'lost') THEN 1 ELSE 0 END) AS active_leads,
                            SUM(COALESCE(l.estimated_value, 0)) AS pipeline_value
                         FROM campaigns c
                         INNER JOIN leads l ON l.campaign_id = c.id
                         WHERE DATE(l.created_at) BETWEEN ? AND ?";
        [$campaign_sql, $campaign_params] = appendLeadReportScope($campaign_sql, [$range_start, $range_end], 'l');
        $campaign_sql .= " GROUP BY c.id, c.name
                           ORDER BY total_leads DESC, campaign_name ASC";

        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare($campaign_sql);
            $stmt->execute($campaign_params);
            $campaign_performance_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $conn->prepare($campaign_sql);
            if ($stmt) {
                $types = $report_role === 'user' ? "ssii" : "ss";
                $stmt->bind_param($types, ...$campaign_params);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) {
                    while ($row = $res->fetch_assoc()) {
                        $campaign_performance_rows[] = $row;
                    }
                }
            }
        }

        foreach ($campaign_performance_rows as &$campaign_row) {
            $campaign_total = (int)($campaign_row['total_leads'] ?? 0);
            $campaign_converted = (int)($campaign_row['converted_leads'] ?? 0);
            $campaign_row['conversion_rate'] = $campaign_total > 0 ? round(($campaign_converted / $campaign_total) * 100, 1) : 0;
            $campaign_chart_labels[] = (string)($campaign_row['campaign_name'] ?? 'Campaign');
            $campaign_chart_rates[] = (float)$campaign_row['conversion_rate'];
        }
        unset($campaign_row);

        $velocity_sql = "SELECT
                            COUNT(*) AS converted_sample,
                            AVG(TIMESTAMPDIFF(HOUR, created_at, COALESCE(updated_at, created_at))) AS avg_hours,
                            AVG(TIMESTAMPDIFF(DAY, created_at, COALESCE(updated_at, created_at))) AS avg_days
                         FROM leads
                         WHERE status = 'converted'
                           AND DATE(COALESCE(updated_at, created_at)) BETWEEN ? AND ?";
        [$velocity_sql, $velocity_params] = appendLeadReportScope($velocity_sql, [$range_start, $range_end]);

        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare($velocity_sql);
            $stmt->execute($velocity_params);
            $velocity_row = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $velocity_row = [];
            $stmt = $conn->prepare($velocity_sql);
            if ($stmt) {
                $types = $report_role === 'user' ? "ssii" : "ss";
                $stmt->bind_param($types, ...$velocity_params);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) {
                    $velocity_row = $res->fetch_assoc();
                }
            }
        }

        $velocity_avg_hours = round((float)($velocity_row['avg_hours'] ?? 0), 1);
        $velocity_avg_days = round((float)($velocity_row['avg_days'] ?? 0), 1);
        $velocity_sample_size = (int)($velocity_row['converted_sample'] ?? 0);

        $team_activity_sql = "SELECT
                                u.id,
                                COALESCE(NULLIF(u.full_name, ''), u.username) AS user_name,
                                COALESCE(call_log.call_count, 0) AS calls_logged,
                                COALESCE(meet_log.meet_count, 0) AS meets_done,
                                COALESCE(email_log.email_count, 0) AS emails_sent,
                                COALESCE(lead_log.lead_updates, 0) + COALESCE(task_log.task_updates, 0) AS updates_made
                              FROM users u
                              LEFT JOIN (
                                    SELECT user_id, COUNT(*) AS call_count
                                    FROM lead_activities
                                    WHERE DATE(activity_date) BETWEEN ? AND ?
                                      AND (activity_type = 'follow_up' OR LOWER(title) LIKE '%call%')
                                    GROUP BY user_id
                              ) call_log ON call_log.user_id = u.id
                              LEFT JOIN (
                                    SELECT user_id, COUNT(*) AS meet_count
                                    FROM lead_activities
                                    WHERE DATE(activity_date) BETWEEN ? AND ?
                                      AND (activity_type = 'google_meet' OR LOWER(title) LIKE '%google meet%' OR LOWER(title) LIKE '%gmeet%' OR LOWER(title) LIKE '%meeting%')
                                    GROUP BY user_id
                              ) meet_log ON meet_log.user_id = u.id
                              LEFT JOIN (
                                    SELECT user_id, COUNT(*) AS email_count
                                    FROM email_logs
                                    WHERE DATE(sent_at) BETWEEN ? AND ?
                                      AND direction = 'outbound'
                                      AND (log_type = 'compose' OR log_type IS NULL)
                                    GROUP BY user_id
                              ) email_log ON email_log.user_id = u.id
                              LEFT JOIN (
                                    SELECT user_id, COUNT(*) AS lead_updates
                                    FROM lead_activities
                                    WHERE DATE(activity_date) BETWEEN ? AND ?
                                    GROUP BY user_id
                              ) lead_log ON lead_log.user_id = u.id
                              LEFT JOIN (
                                    SELECT user_id, COUNT(*) AS task_updates
                                    FROM task_activity_log
                                    WHERE DATE(created_at) BETWEEN ? AND ?
                                    GROUP BY user_id
                              ) task_log ON task_log.user_id = u.id
                              WHERE u.status = 'active'";

        $team_activity_params = [$range_start, $range_end, $range_start, $range_end, $range_start, $range_end, $range_start, $range_end, $range_start, $range_end];
        if ($report_role === 'user') {
            $team_activity_sql .= " AND u.id = ?";
            $team_activity_params[] = $report_user_id;
        }

        $team_activity_sql .= "
                              ORDER BY updates_made DESC, emails_sent DESC, calls_logged DESC, user_name ASC";

        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare($team_activity_sql);
            $stmt->execute($team_activity_params);
            $team_activity_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $conn->prepare($team_activity_sql);
            if ($stmt) {
                $types = $report_role === 'user' ? "ssssssssssi" : "ssssssssss";
                $stmt->bind_param($types, ...$team_activity_params);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res) {
                    while ($row = $res->fetch_assoc()) {
                        $team_activity_rows[] = $row;
                    }
                }
            }
        }
    }

    $stagnant_sql = "SELECT
                        l.id,
                        l.name,
                        l.status,
                        COALESCE(NULLIF(u.full_name, ''), u.username, 'Unassigned') AS assigned_user,
                        c.name AS campaign_name,
                        l.created_at,
                        l.updated_at,
                        DATEDIFF(CURDATE(), DATE(COALESCE(l.updated_at, l.created_at))) AS stagnant_days
                     FROM leads l
                     LEFT JOIN users u ON u.id = l.assigned_to
                     LEFT JOIN campaigns c ON c.id = l.campaign_id
                     WHERE l.status NOT IN ('converted', 'lost')
                       AND DATEDIFF(CURDATE(), DATE(COALESCE(l.updated_at, l.created_at))) >= ?";
    [$stagnant_sql, $stagnant_params] = appendLeadReportScope($stagnant_sql, [$stagnant_threshold_days], 'l');
    $stagnant_sql .= " ORDER BY stagnant_days DESC, l.created_at ASC
                       LIMIT 12";
    $stagnant_count_sql = "SELECT COUNT(*) FROM leads WHERE status NOT IN ('converted', 'lost') AND DATEDIFF(CURDATE(), DATE(COALESCE(updated_at, created_at))) >= ?";
    [$stagnant_count_sql, $stagnant_count_params] = appendLeadReportScope($stagnant_count_sql, [$stagnant_threshold_days]);

    if ($db_type === 'pdo') {
        $stmt = $pdo->prepare($stagnant_sql);
        $stmt->execute($stagnant_params);
        $stagnant_lead_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare($stagnant_count_sql);
        $stmt->execute($stagnant_count_params);
        $stagnant_count = (int)$stmt->fetchColumn();
    } else {
        $stmt = $conn->prepare($stagnant_sql);
        if ($stmt) {
            $types = $report_role === 'user' ? "iii" : "i";
            $stmt->bind_param($types, ...$stagnant_params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $stagnant_lead_rows[] = $row;
                }
            }
        }

        $stmt = $conn->prepare($stagnant_count_sql);
        if ($stmt) {
            $types = $report_role === 'user' ? "iii" : "i";
            $stmt->bind_param($types, ...$stagnant_count_params);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : [];
            $stagnant_count = (int)($row['stagnant_count'] ?? 0);
        }
    }

    $forecast_sql = "SELECT
                        l.id,
                        l.name,
                        l.status,
                        COALESCE(l.estimated_value, 0) AS estimated_value,
                        COALESCE(NULLIF(u.full_name, ''), u.username, 'Unassigned') AS assigned_user,
                        c.name AS campaign_name
                     FROM leads l
                     LEFT JOIN users u ON u.id = l.assigned_to
                     LEFT JOIN campaigns c ON c.id = l.campaign_id
                     WHERE l.status NOT IN ('converted', 'lost')";
    [$forecast_sql, $forecast_params] = appendLeadReportScope($forecast_sql, [], 'l');
    $forecast_sql .= " ORDER BY COALESCE(l.estimated_value, 0) DESC, l.created_at DESC
                       LIMIT 12";
    $forecast_source_sql = "SELECT status, COALESCE(estimated_value, 0) AS estimated_value FROM leads WHERE status NOT IN ('converted', 'lost')";
    [$forecast_source_sql, $forecast_source_params] = appendLeadReportScope($forecast_source_sql, []);

    if ($db_type === 'pdo') {
        $stmt = $pdo->prepare($forecast_sql);
        $stmt->execute($forecast_params);
        if ($stmt) {
            $forecast_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        $stmt = $pdo->prepare($forecast_source_sql);
        $stmt->execute($forecast_source_params);
        $forecast_source_rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } else {
        $stmt = $conn->prepare($forecast_sql);
        if ($stmt) {
            if ($report_role === 'user') {
                $stmt->bind_param("ii", ...$forecast_params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $forecast_rows[] = $row;
                }
            }
        }
        $forecast_source_rows = [];
        $stmt = $conn->prepare($forecast_source_sql);
        if ($stmt) {
            if ($report_role === 'user') {
                $stmt->bind_param("ii", ...$forecast_source_params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $forecast_source_rows[] = $row;
                }
            }
        }
    }

    foreach ($forecast_source_rows as $forecast_source_row) {
        $status_key = strtolower((string)($forecast_source_row['status'] ?? ''));
        $estimated_value = (float)($forecast_source_row['estimated_value'] ?? 0);
        $probability = (float)($forecast_probability_map[$status_key] ?? 0.20);
        $forecast_total_pipeline += $estimated_value;
        $forecast_weighted_pipeline += ($estimated_value * $probability);
        $forecast_open_leads++;
    }

    foreach ($forecast_rows as &$forecast_row) {
        $status_key = strtolower((string)($forecast_row['status'] ?? ''));
        $probability = (float)($forecast_probability_map[$status_key] ?? 0.20);
        $forecast_row['probability_percent'] = round($probability * 100, 0);
        $forecast_row['weighted_value'] = round(((float)($forecast_row['estimated_value'] ?? 0)) * $probability, 2);
    }
    unset($forecast_row);
} catch (\Throwable $e) {}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lead Analysis Report - <?php echo $selected_year; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <style>
        body { background-color: #f8f9fa; color: #1f2937; }

        .section-gap { margin-bottom: 1.5rem; }
        .report-card {
            background: #fff;
            border: 1px solid #e9ecef;
            border-radius: 14px;
            padding: 1.25rem;
            box-shadow: 0 6px 20px rgba(16, 24, 40, 0.06);
        }
        .header-card { padding: 1.5rem; }
        .summary-card {
            min-height: 140px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
        }
        .summary-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 0.65rem;
            font-size: 1rem;
        }
        .summary-number {
            font-size: 2rem;
            line-height: 1.1;
            font-weight: 700;
            margin-bottom: 0;
        }
        .summary-label { color: #6b7280; margin-bottom: 0.35rem; font-weight: 600; }

        .switcher-wrap {
            display: inline-flex;
            gap: 0.5rem;
            padding: 0.4rem;
            border-radius: 999px;
            background: #f1f5f9;
        }
        .switch-pill {
            border-radius: 999px;
            padding: 0.4rem 1rem;
            font-weight: 600;
            border: 1px solid transparent;
        }
        .switch-pill.active {
            background: #2563eb;
            color: #fff;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.28);
        }
        .switch-pill.inactive {
            background: #fff;
            color: #334155;
            border-color: #dbe3ed;
        }

        .stat-card { min-height: 150px; }
        .stat-title { color: #6b7280; font-weight: 600; margin-bottom: 0.75rem; }

        .week-nav {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.45rem;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            background: #f8fafc;
        }
        .week-chip {
            border-radius: 999px;
            font-weight: 700;
            padding: 0.4rem 0.9rem;
            background: #f59e0b;
            color: #fff;
            border: 1px solid #f59e0b;
        }

        .card-chart {
            background: #ffffff;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            margin-bottom: 25px;
        }
        .chart-card { min-height: 420px; }
        .chart-box { min-height: 340px; overflow: hidden; }
        .chart-scroll { max-height: none; overflow: hidden; padding-right: 0; }
        .chart-render { width: 100%; overflow: hidden; }
        .apexcharts-canvas, .apexcharts-svg { max-width: 100% !important; }
        .apexcharts-legend { padding-top: 8px !important; }
        .apexcharts-legend-marker { border-radius: 999px !important; }
        .advanced-filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.9rem;
        }
        .history-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.55rem 0.85rem;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            font-weight: 700;
            font-size: 0.92rem;
        }
        .history-table th,
        .history-table td {
            white-space: nowrap;
        }
        .oversight-note {
            border-left: 4px solid #0ea5e9;
            background: #f8fbff;
            color: #475569;
            padding: 0.85rem 1rem;
            border-radius: 10px;
            font-size: 0.95rem;
        }
        .compact-table th,
        .compact-table td {
            white-space: nowrap;
            vertical-align: middle;
        }
        .metric-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.35rem 0.7rem;
            border-radius: 999px;
            background: #f1f5f9;
            color: #334155;
            font-size: 0.85rem;
            font-weight: 600;
        }
        
        @media print {
            #sidebar, .no-print { display: none !important; }
            #content { margin-left: 0 !important; padding: 0 !important; }
            body { background-color: white !important; }
            .report-card { box-shadow: none !important; border: 1px solid #ddd !important; break-inside: avoid; }
            .container-fluid { max-width: 100% !important; }
        }

        @media (max-width: 991.98px) {
            #content { margin-left: 0; padding: 14px; }
            .header-actions { width: 100%; }
            .header-actions form { width: 100%; }
            .header-actions .form-select { width: 100%; }
            .chart-card { min-height: auto; }
            .chart-box { min-height: 260px; }
        }
    </style>
</head>
<body>
    <?php include 'components/superadmin_sidebar.php'; ?>

    <!-- Content -->
    <div id="content" class="py-4">
        <div class="container-fluid">
            <div class="report-card header-card section-gap">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <h2 class="mb-1"><i class="fas fa-chart-pie me-2 text-primary"></i>Lead Analysis Report</h2>
                        <p class="text-muted mb-0">
                            Comprehensive analysis for Year <strong><?php echo $selected_year; ?></strong>
                            scoped to <strong><?php echo htmlspecialchars(ucfirst($report_role)); ?></strong> visibility.
                        </p>
                    </div>
                    <div class="d-flex flex-wrap gap-2 no-print header-actions">
                    <form method="GET" class="d-flex align-items-center">
                        <input type="hidden" name="view" value="<?php echo htmlspecialchars($selected_view); ?>">
                        <?php if ($selected_view === 'weekly'): ?>
                            <input type="hidden" name="week" value="<?php echo intval($snapshot_week); ?>">
                        <?php endif; ?>
                        <input type="hidden" name="history_mode" value="<?php echo htmlspecialchars($history_mode); ?>">
                        <input type="hidden" name="history_month" value="<?php echo intval($history_month); ?>">
                        <input type="hidden" name="history_week_of_month" value="<?php echo intval($history_week_of_month); ?>">
                        <input type="hidden" name="history_day" value="<?php echo htmlspecialchars($history_day); ?>">
                        <input type="hidden" name="history_date_from" value="<?php echo htmlspecialchars($history_date_from); ?>">
                        <input type="hidden" name="history_date_to" value="<?php echo htmlspecialchars($history_date_to); ?>">
                        <select name="year" class="form-select me-2" onchange="this.form.submit()">
                            <?php foreach($years as $y): ?>
                                <option value="<?php echo $y; ?>" <?php echo $y == $selected_year ? 'selected' : ''; ?>><?php echo $y; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-download me-2"></i>Download Report</button>
                    <a href="<?php echo htmlspecialchars($dashboard_back_link); ?>" class="btn btn-outline-secondary">Back</a>
                    </div>
                </div>
            </div>

            <div class="report-card section-gap no-print">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <h5 class="mb-1"><i class="fas fa-history me-2 text-primary"></i>Advanced History Report</h5>
                        <p class="text-muted mb-0">Generate history by full year, month, month week, or custom date range.</p>
                    </div>
                    <span class="history-chip"><i class="fas fa-calendar-alt"></i><?php echo htmlspecialchars($history_label); ?></span>
                </div>
                <form method="GET" class="row g-3">
                    <input type="hidden" name="view" value="<?php echo htmlspecialchars($selected_view); ?>">
                    <?php if ($selected_view === 'weekly'): ?>
                        <input type="hidden" name="week" value="<?php echo intval($snapshot_week); ?>">
                    <?php endif; ?>
                    <div class="advanced-filter-grid">
                        <div>
                            <label class="form-label fw-semibold">Year</label>
                            <select name="year" class="form-select">
                                <?php foreach($years as $y): ?>
                                    <option value="<?php echo $y; ?>" <?php echo $y == $selected_year ? 'selected' : ''; ?>><?php echo $y; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label fw-semibold">History Type</label>
                            <select name="history_mode" id="historyMode" class="form-select">
                                <option value="year" <?php echo $history_mode === 'year' ? 'selected' : ''; ?>>Full Year</option>
                                <option value="month" <?php echo $history_mode === 'month' ? 'selected' : ''; ?>>Specific Month</option>
                                <option value="day" <?php echo $history_mode === 'day' ? 'selected' : ''; ?>>Specific Day</option>
                                <option value="month_week" <?php echo $history_mode === 'month_week' ? 'selected' : ''; ?>>Month Week</option>
                                <option value="custom" <?php echo $history_mode === 'custom' ? 'selected' : ''; ?>>Date To Date</option>
                            </select>
                        </div>
                        <div data-history-field="month">
                            <label class="form-label fw-semibold">Month</label>
                            <select name="history_month" class="form-select">
                                <?php for ($month_option = 1; $month_option <= 12; $month_option++): ?>
                                    <option value="<?php echo $month_option; ?>" <?php echo $history_month === $month_option ? 'selected' : ''; ?>>
                                        <?php echo date('F', mktime(0, 0, 0, $month_option, 1)); ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div data-history-field="month_week">
                            <label class="form-label fw-semibold">Week In Month</label>
                            <select name="history_week_of_month" class="form-select">
                                <option value="1" <?php echo $history_week_of_month === 1 ? 'selected' : ''; ?>>1st Week</option>
                                <option value="2" <?php echo $history_week_of_month === 2 ? 'selected' : ''; ?>>2nd Week</option>
                                <option value="3" <?php echo $history_week_of_month === 3 ? 'selected' : ''; ?>>3rd Week</option>
                                <option value="4" <?php echo $history_week_of_month === 4 ? 'selected' : ''; ?>>4th Week</option>
                                <option value="5" <?php echo $history_week_of_month === 5 ? 'selected' : ''; ?>>5th Week</option>
                            </select>
                        </div>
                        <div data-history-field="day">
                            <label class="form-label fw-semibold">Specific Day</label>
                            <input type="date" name="history_day" class="form-control" value="<?php echo htmlspecialchars($history_day); ?>">
                        </div>
                        <div data-history-field="custom">
                            <label class="form-label fw-semibold">From Date</label>
                            <input type="date" name="history_date_from" class="form-control" value="<?php echo htmlspecialchars($history_date_from); ?>">
                        </div>
                        <div data-history-field="custom">
                            <label class="form-label fw-semibold">To Date</label>
                            <input type="date" name="history_date_to" class="form-control" value="<?php echo htmlspecialchars($history_date_to); ?>">
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-chart-line me-2"></i>Generate History</button>
                        <a href="lead_analysis_report.php?year=<?php echo $selected_year; ?>&view=<?php echo urlencode($selected_view); ?>" class="btn btn-outline-secondary">Reset History</a>
                    </div>
                </form>
            </div>

            <!-- Summary Cards -->
            <div class="row g-3 section-gap">
                <div class="col-lg-4 col-md-6">
                    <div class="report-card summary-card">
                        <div class="summary-icon bg-primary-subtle text-primary"><i class="fas fa-users"></i></div>
                        <div class="summary-label">Total Leads (<?php echo $selected_year; ?>)</div>
                        <h2 class="summary-number text-primary"><?php echo array_sum($monthly_counts); ?></h2>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="report-card summary-card">
                        <div class="summary-icon bg-success-subtle text-success"><i class="fas fa-check-circle"></i></div>
                        <div class="summary-label">Converted (<?php echo $selected_year; ?>)</div>
                        <h2 class="summary-number text-success"><?php echo $status_counts['converted'] ?? 0; ?></h2>
                    </div>
                </div>
                <div class="col-lg-4 col-md-12">
                    <div class="report-card summary-card">
                        <div class="summary-icon bg-info-subtle text-info"><i class="fas fa-chart-line"></i></div>
                        <div class="summary-label">Average Leads / Month</div>
                        <h2 class="summary-number text-info"><?php echo round(array_sum($monthly_counts) / 12, 1); ?></h2>
                    </div>
                </div>
            </div>

            <div class="row g-3 section-gap">
                <div class="col-lg-3 col-md-6">
                    <div class="report-card summary-card">
                        <div class="summary-icon bg-primary-subtle text-primary"><i class="fas fa-calendar-day"></i></div>
                        <div class="summary-label">History Leads</div>
                        <h2 class="summary-number text-primary"><?php echo $history_total; ?></h2>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="report-card summary-card">
                        <div class="summary-icon bg-success-subtle text-success"><i class="fas fa-check-circle"></i></div>
                        <div class="summary-label">History Converted</div>
                        <h2 class="summary-number text-success"><?php echo $history_converted; ?></h2>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="report-card summary-card">
                        <div class="summary-icon bg-danger-subtle text-danger"><i class="fas fa-times-circle"></i></div>
                        <div class="summary-label">History Lost</div>
                        <h2 class="summary-number text-danger"><?php echo $history_lost; ?></h2>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="report-card summary-card">
                        <div class="summary-icon bg-info-subtle text-info"><i class="fas fa-percentage"></i></div>
                        <div class="summary-label">History Conversion Rate</div>
                        <h2 class="summary-number text-info"><?php echo $history_conversion_rate; ?>%</h2>
                    </div>
                </div>
            </div>

            <div class="row g-3 section-gap">
                <div class="col-xl-7">
                    <div class="report-card card-chart chart-card">
                        <h5 class="card-title mb-3">History Trend by Date</h5>
                        <div class="chart-box chart-scroll">
                            <div class="chart-render">
                                <div id="historyTrendChart"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-5">
                    <div class="report-card">
                        <h5 class="card-title mb-3">History Status Breakdown</h5>
                        <?php if (empty($history_status_breakdown)): ?>
                            <div class="text-muted">No history data available for the selected range.</div>
                        <?php else: ?>
                            <div class="d-flex flex-column gap-2">
                                <?php foreach ($history_status_breakdown as $status_name => $status_count): ?>
                                    <div class="d-flex justify-content-between align-items-center border rounded px-3 py-2">
                                        <span class="fw-semibold"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', (string)$status_name))); ?></span>
                                        <span class="badge bg-light text-dark"><?php echo intval($status_count); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="report-card section-gap">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <h5 class="mb-0"><i class="fas fa-table me-2 text-primary"></i>History Details</h5>
                    <span class="text-muted small">Range: <?php echo htmlspecialchars($history_label); ?></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle border history-table">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th class="text-center">Total Leads</th>
                                <th class="text-center">Converted</th>
                                <th class="text-center">Lost</th>
                                <th class="text-center">Conversion Rate</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($history_rows)): ?>
                                <tr><td colspan="5" class="text-center py-4 text-muted">No history records found for this selection.</td></tr>
                            <?php else: ?>
                                <?php foreach ($history_rows as $history_row): ?>
                                    <?php
                                        $row_total = intval($history_row['total'] ?? 0);
                                        $row_converted = intval($history_row['converted'] ?? 0);
                                        $row_lost = intval($history_row['lost'] ?? 0);
                                        $row_rate = $row_total > 0 ? round(($row_converted / $row_total) * 100, 1) : 0;
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo htmlspecialchars(date('D, M j, Y', strtotime((string)$history_row['report_date']))); ?></td>
                                        <td class="text-center"><?php echo $row_total; ?></td>
                                        <td class="text-center text-success fw-semibold"><?php echo $row_converted; ?></td>
                                        <td class="text-center text-danger"><?php echo $row_lost; ?></td>
                                        <td class="text-center"><?php echo $row_rate; ?>%</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="report-card section-gap">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                    <div>
                        <h4 class="mb-1"><i class="fas fa-gauge-high me-2 text-primary"></i>Weekly Oversight Dashboard</h4>
                        <p class="text-muted mb-0">Operational summary for <strong><?php echo htmlspecialchars($oversight_label); ?></strong></p>
                    </div>
                    <div class="metric-pill"><i class="fas fa-calendar-week"></i><?php echo htmlspecialchars($oversight_label); ?></div>
                </div>
                <div class="oversight-note mb-4">
                    Calls are inferred from lead follow-up or call-tagged activity logs. Revenue forecast uses weighted pipeline probability by current lead stage.
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-xl-3 col-md-6">
                        <div class="report-card summary-card">
                            <div class="summary-icon bg-primary-subtle text-primary"><i class="fas fa-share-nodes"></i></div>
                            <div class="summary-label">Assigned Lead Load</div>
                            <h2 class="summary-number text-primary"><?php echo array_sum($lead_distribution_counts); ?></h2>
                        </div>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <div class="report-card summary-card">
                            <div class="summary-icon bg-success-subtle text-success"><i class="fas fa-bullseye"></i></div>
                            <div class="summary-label">Campaigns In Range</div>
                            <h2 class="summary-number text-success"><?php echo count($campaign_performance_rows); ?></h2>
                        </div>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <div class="report-card summary-card">
                            <div class="summary-icon bg-warning-subtle text-warning"><i class="fas fa-hourglass-half"></i></div>
                            <div class="summary-label">Stagnant Open Leads</div>
                            <h2 class="summary-number text-warning"><?php echo (int)$stagnant_count; ?></h2>
                        </div>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <div class="report-card summary-card">
                            <div class="summary-icon bg-info-subtle text-info"><i class="fas fa-indian-rupee-sign"></i></div>
                            <div class="summary-label">Weighted Forecast</div>
                            <h2 class="summary-number text-info">₹<?php echo number_format($forecast_weighted_pipeline, 0); ?></h2>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-xl-6">
                        <div class="report-card card-chart chart-card">
                            <h5 class="card-title mb-3">Lead Distribution By User</h5>
                            <div class="chart-box chart-scroll">
                                <div class="chart-render">
                                    <div id="leadDistributionChart"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-6">
                        <div class="report-card card-chart chart-card">
                            <h5 class="card-title mb-3">Campaign Conversion Snapshot</h5>
                            <div class="chart-box chart-scroll">
                                <div class="chart-render">
                                    <div id="campaignPerformanceChart"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-xl-6">
                        <div class="report-card h-100">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h5 class="mb-0">Lead Distribution Report</h5>
                                <span class="metric-pill"><i class="fas fa-filter"></i>Range filtered</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover border compact-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th>User</th>
                                            <th class="text-center">Assigned Leads</th>
                                            <th class="text-center">Converted</th>
                                            <th class="text-center">Open</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($lead_distribution_rows)): ?>
                                            <tr><td colspan="4" class="text-center py-4 text-muted">No lead assignment data found for this range.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($lead_distribution_rows as $distribution_row): ?>
                                                <tr>
                                                    <td class="fw-semibold"><?php echo htmlspecialchars((string)($distribution_row['user_name'] ?? 'Unassigned')); ?></td>
                                                    <td class="text-center"><?php echo (int)($distribution_row['total_leads'] ?? 0); ?></td>
                                                    <td class="text-center text-success"><?php echo (int)($distribution_row['converted_leads'] ?? 0); ?></td>
                                                    <td class="text-center text-primary"><?php echo (int)($distribution_row['open_leads'] ?? 0); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-6">
                        <div class="report-card h-100">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h5 class="mb-0">Campaign Performance Report</h5>
                                <span class="metric-pill"><i class="fas fa-bullhorn"></i>Volume + conversion</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover border compact-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Campaign</th>
                                            <th class="text-center">Lead Volume</th>
                                            <th class="text-center">Converted</th>
                                            <th class="text-center">Conversion Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($campaign_performance_rows)): ?>
                                            <tr><td colspan="4" class="text-center py-4 text-muted">No campaign data found for this range.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($campaign_performance_rows as $campaign_row): ?>
                                                <tr>
                                                    <td class="fw-semibold"><?php echo htmlspecialchars((string)($campaign_row['campaign_name'] ?? 'Campaign')); ?></td>
                                                    <td class="text-center"><?php echo (int)($campaign_row['total_leads'] ?? 0); ?></td>
                                                    <td class="text-center text-success"><?php echo (int)($campaign_row['converted_leads'] ?? 0); ?></td>
                                                    <td class="text-center"><?php echo number_format((float)($campaign_row['conversion_rate'] ?? 0), 1); ?>%</td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-xl-6">
                        <div class="report-card h-100">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h5 class="mb-0">Lead Velocity & Pipeline Aging</h5>
                                <span class="metric-pill"><i class="fas fa-stopwatch"></i><?php echo $velocity_sample_size; ?> converted sample</span>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <div class="border rounded p-3 h-100">
                                        <div class="text-muted small">Average Conversion Time</div>
                                        <div class="fs-4 fw-bold text-primary"><?php echo number_format($velocity_avg_days, 1); ?> days</div>
                                        <div class="small text-muted"><?php echo number_format($velocity_avg_hours, 1); ?> hours average</div>
                                    </div>
                                </div>
                                <div class="col-sm-6">
                                    <div class="border rounded p-3 h-100">
                                        <div class="text-muted small">Stagnant Threshold</div>
                                        <div class="fs-4 fw-bold text-warning"><?php echo (int)$stagnant_threshold_days; ?>+ days</div>
                                        <div class="small text-muted"><?php echo (int)$stagnant_count; ?> open leads currently stale</div>
                                    </div>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover border compact-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Lead</th>
                                            <th>Campaign</th>
                                            <th>Assigned To</th>
                                            <th>Status</th>
                                            <th class="text-center">Stagnant Days</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($stagnant_lead_rows)): ?>
                                            <tr><td colspan="5" class="text-center py-4 text-muted">No stagnant open leads right now.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($stagnant_lead_rows as $stagnant_row): ?>
                                                <tr>
                                                    <td class="fw-semibold"><?php echo htmlspecialchars((string)($stagnant_row['name'] ?? 'Lead')); ?></td>
                                                    <td><?php echo htmlspecialchars((string)($stagnant_row['campaign_name'] ?? 'Unmapped')); ?></td>
                                                    <td><?php echo htmlspecialchars((string)($stagnant_row['assigned_user'] ?? 'Unassigned')); ?></td>
                                                    <td><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', (string)($stagnant_row['status'] ?? '')))); ?></td>
                                                    <td class="text-center text-warning fw-bold"><?php echo (int)($stagnant_row['stagnant_days'] ?? 0); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-xl-6">
                        <div class="report-card h-100">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h5 class="mb-0">Team Activity Summary</h5>
                                <span class="metric-pill"><i class="fas fa-users-gear"></i>Calls, meetings, emails, updates</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover border compact-table">
                                    <thead class="table-light">
                                        <tr>
                                            <th>User</th>
                                            <th class="text-center">Calls</th>
                                            <th class="text-center">Google Meet</th>
                                            <th class="text-center">Emails</th>
                                            <th class="text-center">Updates</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($team_activity_rows)): ?>
                                            <tr><td colspan="5" class="text-center py-4 text-muted">No tracked team activity found for this range.</td></tr>
                                        <?php else: ?>
                                            <?php foreach ($team_activity_rows as $activity_row): ?>
                                                <tr>
                                                    <td class="fw-semibold"><?php echo htmlspecialchars((string)($activity_row['user_name'] ?? 'User')); ?></td>
                                                    <td class="text-center"><?php echo (int)($activity_row['calls_logged'] ?? 0); ?></td>
                                                    <td class="text-center"><?php echo (int)($activity_row['meets_done'] ?? 0); ?></td>
                                                    <td class="text-center"><?php echo (int)($activity_row['emails_sent'] ?? 0); ?></td>
                                                    <td class="text-center text-primary fw-bold"><?php echo (int)($activity_row['updates_made'] ?? 0); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="report-card">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                        <h5 class="mb-0">Revenue Forecast</h5>
                        <div class="d-flex flex-wrap gap-2">
                            <span class="metric-pill"><i class="fas fa-wallet"></i>Pipeline ₹<?php echo number_format($forecast_total_pipeline, 0); ?></span>
                            <span class="metric-pill"><i class="fas fa-signal"></i>Weighted ₹<?php echo number_format($forecast_weighted_pipeline, 0); ?></span>
                            <span class="metric-pill"><i class="fas fa-filter-circle-dollar"></i><?php echo (int)$forecast_open_leads; ?> open leads</span>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover border compact-table">
                            <thead class="table-light">
                                <tr>
                                    <th>Lead</th>
                                    <th>Campaign</th>
                                    <th>Assigned To</th>
                                    <th>Status</th>
                                    <th class="text-end">Estimated Value</th>
                                    <th class="text-center">Probability</th>
                                    <th class="text-end">Forecast Value</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($forecast_rows)): ?>
                                    <tr><td colspan="7" class="text-center py-4 text-muted">No open pipeline available for forecasting.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($forecast_rows as $forecast_row): ?>
                                        <tr>
                                            <td class="fw-semibold"><?php echo htmlspecialchars((string)($forecast_row['name'] ?? 'Lead')); ?></td>
                                            <td><?php echo htmlspecialchars((string)($forecast_row['campaign_name'] ?? 'Unmapped')); ?></td>
                                            <td><?php echo htmlspecialchars((string)($forecast_row['assigned_user'] ?? 'Unassigned')); ?></td>
                                            <td><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', (string)($forecast_row['status'] ?? '')))); ?></td>
                                            <td class="text-end">₹<?php echo number_format((float)($forecast_row['estimated_value'] ?? 0), 2); ?></td>
                                            <td class="text-center"><?php echo (int)($forecast_row['probability_percent'] ?? 0); ?>%</td>
                                            <td class="text-end text-success fw-bold">₹<?php echo number_format((float)($forecast_row['weighted_value'] ?? 0), 2); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Weekly / Monthly / Yearly Stats -->
            <div class="report-card section-gap no-print">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="text-muted fw-semibold">Time Slot View</span>
                    <div class="switcher-wrap">
                    <a href="<?php echo htmlspecialchars($weekly_view_with_current_week); ?>"
                       class="btn btn-sm switch-pill <?php echo $selected_view === 'weekly' ? 'active' : 'inactive'; ?>">
                        Weekly
                    </a>
                    <a href="lead_analysis_report.php?year=<?php echo $selected_year; ?>&view=monthly"
                       class="btn btn-sm switch-pill <?php echo $selected_view === 'monthly' ? 'active' : 'inactive'; ?>">
                        Monthly
                    </a>
                    <a href="lead_analysis_report.php?year=<?php echo $selected_year; ?>&view=quarterly"
                       class="btn btn-sm switch-pill <?php echo $selected_view === 'quarterly' ? 'active' : 'inactive'; ?>">
                        Quarterly
                    </a>
                    <a href="lead_analysis_report.php?year=<?php echo $selected_year; ?>&view=half-yearly"
                       class="btn btn-sm switch-pill <?php echo $selected_view === 'half-yearly' ? 'active' : 'inactive'; ?>">
                        Half-Yearly
                    </a>
                    <a href="lead_analysis_report.php?year=<?php echo $selected_year; ?>&view=yearly"
                       class="btn btn-sm switch-pill <?php echo $selected_view === 'yearly' ? 'active' : 'inactive'; ?>">
                        Yearly
                    </a>
                    </div>
                </div>
            </div>

            <div class="row section-gap">
                <?php if ($selected_view === 'weekly'): ?>
                    <div class="col-12">
                        <div class="report-card stat-card border-start border-4 border-warning">
                            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3 no-print">
                                <div class="text-muted small fw-semibold">Week Navigator</div>
                                <div class="week-nav">
                                    <?php if ($weekly_prev_week !== null): ?>
                                        <a class="btn btn-sm btn-outline-secondary"
                                           href="<?php echo htmlspecialchars($weekly_view_base . '&week=' . $weekly_prev_week); ?>">
                                            <i class="fas fa-chevron-left me-1"></i>Previous
                                        </a>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-secondary" disabled><i class="fas fa-chevron-left me-1"></i>Previous</button>
                                    <?php endif; ?>

                                    <span class="week-chip">Week <?php echo $snapshot_week; ?></span>

                                    <?php if ($weekly_next_week !== null): ?>
                                        <a class="btn btn-sm btn-outline-secondary"
                                           href="<?php echo htmlspecialchars($weekly_view_base . '&week=' . $weekly_next_week); ?>">
                                            Next<i class="fas fa-chevron-right ms-1"></i>
                                        </a>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-secondary" disabled>Next<i class="fas fa-chevron-right ms-1"></i></button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <h6 class="stat-title">Weekly Stats (Week <?php echo $snapshot_week; ?>)</h6>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Total Leads</span>
                                <strong><?php echo $weekly_total; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Converted</span>
                                <strong class="text-success"><?php echo $weekly_converted; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Conversion Rate</span>
                                <strong><?php echo $weekly_rate; ?>%</strong>
                            </div>
                        </div>
                    </div>
                <?php elseif ($selected_view === 'monthly'): ?>
                    <div class="col-12">
                        <div class="report-card stat-card border-start border-4 border-info">
                            <h6 class="stat-title">Monthly Stats (<?php echo $snapshot_month_name; ?> <?php echo $selected_year; ?>)</h6>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Total Leads</span>
                                <strong><?php echo $monthly_total; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Converted</span>
                                <strong class="text-success"><?php echo $monthly_converted_snapshot; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Conversion Rate</span>
                                <strong><?php echo $monthly_rate; ?>%</strong>
                            </div>
                        </div>
                    </div>
                <?php elseif ($selected_view === 'quarterly'): ?>
                    <div class="col-12">
                        <div class="report-card stat-card border-start border-4 border-success">
                            <h6 class="stat-title">Quarterly Stats (Q<?php echo $snapshot_quarter; ?> <?php echo $selected_year; ?>)</h6>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Total Leads</span>
                                <strong><?php echo $quarterly_total; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Converted</span>
                                <strong class="text-success"><?php echo $quarterly_converted; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Conversion Rate</span>
                                <strong><?php echo $quarterly_rate; ?>%</strong>
                            </div>
                        </div>
                    </div>
                <?php elseif ($selected_view === 'half-yearly'): ?>
                    <div class="col-12">
                        <div class="report-card stat-card border-start border-4 border-secondary">
                            <h6 class="stat-title">Half-Yearly Stats (H<?php echo $snapshot_half; ?> <?php echo $selected_year; ?>)</h6>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Total Leads</span>
                                <strong><?php echo $half_total; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Converted</span>
                                <strong class="text-success"><?php echo $half_converted; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Conversion Rate</span>
                                <strong><?php echo $half_rate; ?>%</strong>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="col-12">
                        <div class="report-card stat-card border-start border-4 border-primary">
                            <h6 class="stat-title">Yearly Stats (<?php echo $selected_year; ?>)</h6>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Total Leads</span>
                                <strong><?php echo $yearly_total; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span>Converted</span>
                                <strong class="text-success"><?php echo $yearly_converted; ?></strong>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span>Conversion Rate</span>
                                <strong><?php echo $yearly_rate; ?>%</strong>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Dynamic Graphs By Time Slot -->
            <div class="row g-3 section-gap">
                <div class="col-xl-7 col-lg-7">
                    <div class="report-card card-chart chart-card">
                        <h5 class="card-title mb-3"><?php echo ucfirst($selected_view); ?> Lead Trend</h5>
                        <div class="chart-box chart-scroll">
                            <div class="chart-render">
                                <div id="trendDonutChart"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-xl-5 col-lg-5">
                    <div class="report-card card-chart chart-card">
                        <h5 class="card-title mb-3">Lead Status Distribution</h5>
                        <div class="chart-box chart-scroll">
                            <div class="chart-render">
                                <div id="statusDonutChart"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- User Performance Analysis -->
            <div class="row section-gap">
                <div class="col-12">
                    <div class="report-card">
                        <h4 class="mb-4"><i class="fas fa-users-cog me-2 text-primary"></i><?php echo $report_role === 'user' ? 'My Performance Analysis' : 'Team Performance Analysis'; ?> (<?php echo ucfirst($selected_view); ?> - <?php echo $selected_year; ?>)</h4>
                        
                        <div class="table-responsive mb-5">
                            <table class="table table-hover align-middle border">
                                <thead class="table-light">
                                    <tr>
                                        <th>Team Member</th>
                                        <th class="text-center">Total Assigned</th>
                                        <th class="text-center text-primary">New</th>
                                        <th class="text-center text-info">Contacted</th>
                                        <th class="text-center text-warning">Qualified</th>
                                        <th class="text-center text-secondary">Proposal</th>
                                        <th class="text-center text-danger">Hot</th>
                                        <th class="text-center text-warning">Warm</th>
                                        <th class="text-center text-info">Cold</th>
                                        <th class="text-center text-success">Converted</th>
                                        <th class="text-center text-danger">Lost</th>
                                        <th class="text-center">Conversion Rate</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(empty($user_performance)): ?>
                                        <tr><td colspan="9" class="text-center py-4 text-muted"><?php echo $report_role === 'user' ? 'No personal performance data available for this year.' : 'No team performance data available for this year.'; ?></td></tr>
                                    <?php else: ?>
                                        <?php foreach($user_performance as $up): 
                                            $name = !empty($up['full_name']) ? $up['full_name'] : $up['username'];
                                            $rate = $up['total_leads'] > 0 ? round(($up['converted_leads'] / $up['total_leads']) * 100, 1) : 0;
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-bold"><?php echo htmlspecialchars($name); ?></div>
                                                <small class="text-muted"><?php echo htmlspecialchars($up['email']); ?></small>
                                            </td>
                                            <td class="text-center fw-bold"><?php echo $up['total_leads']; ?></td>
                                            <td class="text-center text-primary"><?php echo $up['new_leads']; ?></td>
                                            <td class="text-center text-info"><?php echo $up['contacted_leads']; ?></td>
                                            <td class="text-center text-warning"><?php echo $up['qualified_leads']; ?></td>
                                            <td class="text-center text-secondary"><?php echo $up['proposal_sent_leads']; ?></td>
                                            <td class="text-center text-danger"><?php echo $up['hot_leads']; ?></td>
                                            <td class="text-center text-warning"><?php echo $up['warm_leads']; ?></td>
                                            <td class="text-center text-info"><?php echo $up['cold_leads']; ?></td>
                                            <td class="text-center text-success fw-bold"><?php echo $up['converted_leads']; ?></td>
                                            <td class="text-center text-danger"><?php echo $up['lost_leads']; ?></td>
                                            <td class="text-center">
                                                <span class="badge bg-<?php echo $rate >= 50 ? 'success' : ($rate >= 20 ? 'warning' : 'danger'); ?> px-3 py-2" style="font-size: 0.9rem;">
                                                    <?php echo $rate; ?>%
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <h5 class="mb-4"><?php echo $report_role === 'user' ? 'My Conversion Summary' : 'Conversion by Team Member'; ?></h5>
                        <div class="chart-box chart-scroll" style="min-height: 400px;">
                            <div id="userPerformanceChart"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="text-center text-muted mt-4 small">
                Report Generated on <?php echo date('F j, Y, g:i a'); ?> | Infinite Vision CRM
            </div>
        </div>
    </div>

    <script>
        (function () {
            const trendLabels = <?php echo json_encode($trend_chart_labels); ?> || [];
            const trendSeries = <?php echo json_encode($trend_chart_series); ?> || [];
            const statusLabelsRaw = <?php echo json_encode($status_chart_labels); ?> || [];
            const statusSeries = <?php echo json_encode($status_chart_series); ?> || [];
            const historyLabels = <?php echo json_encode($history_chart_labels); ?> || [];
            const historyTotalSeries = <?php echo json_encode($history_chart_total_series); ?> || [];
            const historyConvertedSeries = <?php echo json_encode($history_chart_converted_series); ?> || [];
            const leadDistributionLabels = <?php echo json_encode($lead_distribution_labels); ?> || [];
            const leadDistributionSeries = <?php echo json_encode($lead_distribution_counts); ?> || [];
            const campaignPerformanceLabels = <?php echo json_encode($campaign_chart_labels); ?> || [];
            const campaignPerformanceSeries = <?php echo json_encode($campaign_chart_rates); ?> || [];

            const statusNameMap = {
                new: 'New Leads',
                converted: 'Converted',
                lost: 'Lost',
                hot: 'Hot',
                warm: 'Warm',
                cold: 'Cold',
                proposal_sent: 'Proposal Sent',
                contacted: 'Contacted',
                qualified: 'Qualified'
            };

            const normalizeLabel = (label) => {
                const key = String(label || '').trim().toLowerCase();
                return statusNameMap[key] || label;
            };

            const statusLabels = statusLabelsRaw.map(normalizeLabel);

            const trendPalette = ['#4F46E5', '#10B981', '#F59E0B', '#EF4444', '#06B6D4', '#8B5CF6', '#F97316', '#84CC16', '#0EA5E9', '#EC4899', '#14B8A6', '#A855F7'];
            const statusColorMap = {
                'New Leads': '#4F46E5',
                'Contacted': '#0EA5E9',
                'Qualified': '#10B981',
                'Proposal Sent': '#F59E0B',
                'Hot': '#EF4444',
                'Warm': '#F97316',
                'Cold': '#06B6D4',
                'Converted': '#14B8A6',
                'Lost': '#6B7280'
            };
            const statusColors = statusLabels.map((label, idx) => statusColorMap[label] || trendPalette[idx % trendPalette.length]);

            const legendFormatter = function (seriesName, opts) {
                const value = Number(opts.w.globals.series[opts.seriesIndex] || 0);
                const total = (opts.w.globals.seriesTotals || []).reduce((a, b) => a + Number(b || 0), 0);
                const pct = total > 0 ? ((value / total) * 100).toFixed(1) : '0.0';
                return seriesName + ' — ' + value + ' Leads (' + pct + '%)';
            };

            const buildDonutOptions = (labels, series, colors) => ({
                chart: {
                    type: 'donut',
                    height: 320,
                    animations: {
                        enabled: true,
                        easing: 'easeinout',
                        speed: 650
                    },
                    toolbar: { show: false }
                },
                series: series,
                labels: labels,
                colors: colors,
                legend: {
                    position: 'bottom',
                    fontSize: '13px',
                    formatter: legendFormatter
                },
                plotOptions: {
                    pie: {
                        donut: {
                            size: '68%',
                            labels: {
                                show: true,
                                name: { show: true },
                                value: {
                                    show: true,
                                    formatter: function (val) { return parseInt(val, 10) + ''; }
                                },
                                total: {
                                    show: true,
                                    label: 'Total',
                                    formatter: function (w) {
                                        const t = (w.globals.seriesTotals || []).reduce((a, b) => a + Number(b || 0), 0);
                                        return String(t);
                                    }
                                }
                            }
                        }
                    }
                },
                dataLabels: {
                    enabled: true,
                    formatter: function (val) { return val.toFixed(1) + '%'; }
                },
                stroke: { width: 0 },
                responsive: [
                    {
                        breakpoint: 992,
                        options: {
                            chart: { height: 300 },
                            legend: { position: 'bottom' }
                        }
                    },
                    {
                        breakpoint: 576,
                        options: {
                            chart: { height: 280 },
                            legend: { fontSize: '12px' }
                        }
                    }
                ]
            });

            const safeRender = (selector, options, fallbackText) => {
                const node = document.querySelector(selector);
                if (!node) return;
                if (!Array.isArray(options.series) || options.series.length === 0 || options.series.every(v => Number(v) <= 0)) {
                    node.innerHTML = '<p class="text-muted mb-0">' + fallbackText + '</p>';
                    return;
                }
                const chart = new ApexCharts(node, options);
                chart.render();
            };

            safeRender('#trendDonutChart', buildDonutOptions(trendLabels, trendSeries, trendPalette), 'No trend data available.');
            safeRender('#statusDonutChart', buildDonutOptions(statusLabels, statusSeries, statusColors), 'No status data available.');

            const renderBarChart = (selector, categories, seriesData, seriesName, color, formatter, fallbackText) => {
                const node = document.querySelector(selector);
                if (!node) return;
                if (!Array.isArray(seriesData) || seriesData.length === 0 || seriesData.every(v => Number(v) <= 0)) {
                    node.innerHTML = '<p class="text-muted mb-0">' + fallbackText + '</p>';
                    return;
                }
                const chart = new ApexCharts(node, {
                    chart: {
                        type: 'bar',
                        height: 320,
                        toolbar: { show: false },
                        fontFamily: 'Inter, sans-serif'
                    },
                    series: [{ name: seriesName, data: seriesData }],
                    xaxis: {
                        categories: categories,
                        labels: { rotate: -25 }
                    },
                    colors: [color],
                    plotOptions: {
                        bar: {
                            borderRadius: 6,
                            columnWidth: '48%',
                            distributed: false
                        }
                    },
                    dataLabels: {
                        enabled: true,
                        formatter: formatter || function (val) { return val; }
                    },
                    yaxis: {
                        min: 0,
                        forceNiceScale: true
                    },
                    grid: { borderColor: '#e5e7eb' }
                });
                chart.render();
            };

            renderBarChart(
                '#leadDistributionChart',
                leadDistributionLabels,
                leadDistributionSeries,
                'Assigned Leads',
                '#2563eb',
                function (val) { return parseInt(val, 10); },
                'No lead distribution data available.'
            );
            renderBarChart(
                '#campaignPerformanceChart',
                campaignPerformanceLabels,
                campaignPerformanceSeries,
                'Conversion Rate',
                '#10b981',
                function (val) { return Number(val).toFixed(1) + '%'; },
                'No campaign conversion data available.'
            );

            const historyNode = document.querySelector('#historyTrendChart');
            if (historyNode) {
                if (historyLabels.length === 0) {
                    historyNode.innerHTML = '<p class="text-muted mb-0">No history trend available.</p>';
                } else {
                    const historyChart = new ApexCharts(historyNode, {
                        chart: {
                            type: 'line',
                            height: 320,
                            toolbar: { show: false },
                            fontFamily: 'Inter, sans-serif'
                        },
                        series: [
                            { name: 'Total Leads', data: historyTotalSeries },
                            { name: 'Converted', data: historyConvertedSeries }
                        ],
                        xaxis: {
                            categories: historyLabels,
                            labels: { rotate: -35 }
                        },
                        stroke: {
                            width: [3, 3],
                            curve: 'smooth'
                        },
                        colors: ['#2563eb', '#10b981'],
                        markers: { size: 4 },
                        yaxis: {
                            min: 0,
                            forceNiceScale: true
                        },
                        legend: { position: 'top' },
                        grid: { borderColor: '#e5e7eb' }
                    });
                    historyChart.render();
                }
            }

            // Setup User Performance Chart
            const userNames = <?php echo json_encode($user_names); ?>;
            const userTotalLeads = <?php echo json_encode($user_total_leads); ?>;
            const userConvertedLeads = <?php echo json_encode($user_converted_leads); ?>;
            const userConversionRates = <?php echo json_encode($user_conversion_rates); ?>;

            if (userNames.length > 0) {
                const userPerfOptions = {
                    series: [{
                        name: 'Total Leads Assigned',
                        type: 'column',
                        data: userTotalLeads
                    }, {
                        name: 'Leads Converted',
                        type: 'column',
                        data: userConvertedLeads
                    }, {
                        name: 'Conversion Rate (%)',
                        type: 'line',
                        data: userConversionRates
                    }],
                    chart: {
                        height: 420,
                        type: 'line',
                        toolbar: { show: false },
                        fontFamily: 'Inter, sans-serif'
                    },
                    stroke: {
                        width: [0, 0, 4],
                        curve: 'smooth'
                    },
                    colors: ['#3b82f6', '#10b981', '#f59e0b'],
                    dataLabels: {
                        enabled: true,
                        enabledOnSeries: [2],
                        formatter: function (val) {
                            return val + "%";
                        },
                        background: {
                            enabled: true,
                            foreColor: '#fff',
                            borderRadius: 4,
                            padding: 6,
                            borderWidth: 0,
                        }
                    },
                    labels: userNames,
                    xaxis: { type: 'category' },
                    yaxis: [
                        { title: { text: 'Number of Leads' } }, 
                        { show: false }, 
                        { opposite: true, title: { text: 'Conversion Rate (%)' }, min: 0, max: 100 }
                    ],
                    legend: { position: 'top', horizontalAlign: 'right' }
                };
                const userChart = new ApexCharts(document.querySelector("#userPerformanceChart"), userPerfOptions);
                userChart.render();
            } else {
                document.querySelector("#userPerformanceChart").innerHTML = '<p class="text-center text-muted mt-5">No user performance data available to display chart.</p>';
            }

            const historyModeEl = document.getElementById('historyMode');
            const historyFieldRows = document.querySelectorAll('[data-history-field]');
            const syncHistoryFields = () => {
                const mode = historyModeEl ? historyModeEl.value : 'year';
                historyFieldRows.forEach((field) => {
                    const fieldMode = field.getAttribute('data-history-field');
                    const visible = (fieldMode === 'month' && (mode === 'month' || mode === 'month_week'))
                        || (fieldMode === 'day' && mode === 'day')
                        || (fieldMode === 'month_week' && mode === 'month_week')
                        || (fieldMode === 'custom' && mode === 'custom');
                    field.style.display = visible ? '' : 'none';
                });
            };
            if (historyModeEl) {
                historyModeEl.addEventListener('change', syncHistoryFields);
                syncHistoryFields();
            }
        })();
    </script>
</body>
</html>
