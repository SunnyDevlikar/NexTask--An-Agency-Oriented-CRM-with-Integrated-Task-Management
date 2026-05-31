<?php
require_once __DIR__ . '/db.php';

function ensureCollectionsReportingTables() {
    global $conn, $db_type;
    if (!$conn) {
        return false;
    }

    static $checked = false;
    if ($checked) {
        return true;
    }
    $checked = true;

    $sales_sql = "CREATE TABLE IF NOT EXISTS sales_collection_entries (
        id INT AUTO_INCREMENT PRIMARY KEY,
        owner_user_id INT NOT NULL,
        lead_id INT DEFAULT NULL,
        customer_name VARCHAR(255) DEFAULT NULL,
        transaction_kind ENUM('sale', 'collection') DEFAULT 'sale',
        description TEXT,
        sale_amount DECIMAL(12,2) DEFAULT 0.00,
        collected_amount DECIMAL(12,2) DEFAULT 0.00,
        due_amount DECIMAL(12,2) DEFAULT 0.00,
        transaction_date DATE NOT NULL,
        due_date DATE DEFAULT NULL,
        payment_status ENUM('paid', 'partial', 'unpaid', 'overdue') DEFAULT 'unpaid',
        created_by INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_owner_user_id (owner_user_id),
        INDEX idx_transaction_date (transaction_date),
        INDEX idx_due_date (due_date),
        INDEX idx_payment_status (payment_status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $target_sql = "CREATE TABLE IF NOT EXISTS monthly_collection_targets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        target_month DATE NOT NULL,
        target_amount DECIMAL(12,2) DEFAULT 0.00,
        created_by INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY ux_target_user_month (user_id, target_month),
        INDEX idx_target_month (target_month)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    try {
        if ($db_type === 'pdo') {
            $conn->exec($sales_sql);
            $conn->exec($target_sql);
        } else {
            $conn->query($sales_sql);
            $conn->query($target_sql);
        }
    } catch (Throwable $e) {
        return false;
    }

    return true;
}

function getCollectionActiveUsers() {
    global $conn, $db_type;
    ensureCollectionsReportingTables();
    if (!$conn) {
        return [];
    }

    try {
        $sql = "SELECT id, COALESCE(NULLIF(full_name, ''), username) AS name, role
                FROM users
                WHERE status = 'active'
                ORDER BY full_name ASC, username ASC";
        if ($db_type === 'pdo') {
            return $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        }

        $rows = [];
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
        }
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function getCollectionScopeFilters($role, $user_id, $filters = []) {
    $where = [];
    $params = [];
    $scope_user_id = 0;

    if ($role === 'user') {
        $scope_user_id = (int)$user_id;
    } elseif (!empty($filters['user_id'])) {
        $scope_user_id = (int)$filters['user_id'];
    }

    if ($scope_user_id > 0) {
        $where[] = "sce.owner_user_id = ?";
        $params[] = $scope_user_id;
    }

    if (!empty($filters['date_from'])) {
        $where[] = "sce.transaction_date >= ?";
        $params[] = $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $where[] = "sce.transaction_date <= ?";
        $params[] = $filters['date_to'];
    }

    return [$where, $params];
}

function getSalesCollectionEntries($role, $user_id, $filters = []) {
    global $conn, $db_type;
    ensureCollectionsReportingTables();
    if (!$conn) {
        return [];
    }

    [$where, $params] = getCollectionScopeFilters($role, $user_id, $filters);

    if (!empty($filters['transaction_kind'])) {
        $where[] = "sce.transaction_kind = ?";
        $params[] = $filters['transaction_kind'];
    }
    if (!empty($filters['payment_status'])) {
        $where[] = "sce.payment_status = ?";
        $params[] = $filters['payment_status'];
    }

    $sql = "SELECT
                sce.*,
                COALESCE(NULLIF(owner.full_name, ''), owner.username) AS owner_name,
                COALESCE(NULLIF(creator.full_name, ''), creator.username) AS created_by_name,
                l.name AS lead_name
            FROM sales_collection_entries sce
            LEFT JOIN users owner ON owner.id = sce.owner_user_id
            LEFT JOIN users creator ON creator.id = sce.created_by
            LEFT JOIN leads l ON l.id = sce.lead_id";

    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY sce.transaction_date DESC, sce.id DESC";

    try {
        if ($db_type === 'pdo') {
            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $rows = [];
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            if (!empty($params)) {
                $types = '';
                foreach ($params as $param) {
                    $types .= is_int($param) ? 'i' : 's';
                }
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $rows[] = $row;
                }
            }
        }
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function getPendingDueEntries($role, $user_id, $filters = []) {
    global $conn, $db_type;
    ensureCollectionsReportingTables();
    if (!$conn) {
        return [];
    }

    [$where, $params] = getCollectionScopeFilters($role, $user_id, $filters);
    $where[] = "sce.due_amount > 0";
    $where[] = "sce.payment_status IN ('partial', 'unpaid', 'overdue')";
    $where[] = "sce.due_date IS NOT NULL";
    $where[] = "sce.due_date <= CURDATE()";

    $sql = "SELECT
                sce.*,
                COALESCE(NULLIF(owner.full_name, ''), owner.username) AS owner_name,
                DATEDIFF(CURDATE(), sce.due_date) AS overdue_days
            FROM sales_collection_entries sce
            LEFT JOIN users owner ON owner.id = sce.owner_user_id
            WHERE " . implode(" AND ", $where) . "
            ORDER BY sce.due_date ASC, sce.id DESC";

    try {
        if ($db_type === 'pdo') {
            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $rows = [];
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            if (!empty($params)) {
                $types = '';
                foreach ($params as $param) {
                    $types .= is_int($param) ? 'i' : 's';
                }
                $stmt->bind_param($types, ...$params);
            }
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $rows[] = $row;
                }
            }
        }
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function getMonthlyCollectionSummary($role, $user_id, $month_start, $filters = []) {
    global $conn, $db_type;
    ensureCollectionsReportingTables();
    if (!$conn) {
        return [];
    }

    $scope_user_id = 0;
    if ($role === 'user') {
        $scope_user_id = (int)$user_id;
    } elseif (!empty($filters['user_id'])) {
        $scope_user_id = (int)$filters['user_id'];
    }

    $month_start = date('Y-m-01', strtotime($month_start));
    $month_end = date('Y-m-t', strtotime($month_start));
    $params = [$month_start, $month_start, $month_end];

    $sql = "SELECT
                u.id,
                COALESCE(NULLIF(u.full_name, ''), u.username) AS user_name,
                COALESCE(mct.target_amount, 0) AS target_amount,
                COALESCE(SUM(CASE WHEN sce.transaction_kind = 'collection' THEN sce.collected_amount ELSE 0 END), 0) AS actual_collection,
                COALESCE(SUM(CASE WHEN sce.transaction_kind = 'sale' THEN sce.sale_amount ELSE 0 END), 0) AS booked_sales,
                COALESCE(SUM(sce.due_amount), 0) AS pending_due
            FROM users u
            LEFT JOIN monthly_collection_targets mct
                ON mct.user_id = u.id AND mct.target_month = ?
            LEFT JOIN sales_collection_entries sce
                ON sce.owner_user_id = u.id
               AND sce.transaction_date BETWEEN ? AND ?
            WHERE u.status = 'active'";

    if ($scope_user_id > 0) {
        $sql .= " AND u.id = ?";
        $params[] = $scope_user_id;
    }

    $sql .= " GROUP BY u.id, u.full_name, u.username, mct.target_amount
              ORDER BY actual_collection DESC, user_name ASC";

    try {
        if ($db_type === 'pdo') {
            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $rows = [];
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = '';
            foreach ($params as $param) {
                $types .= is_int($param) ? 'i' : 's';
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $rows[] = $row;
                }
            }
        }
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function getCollectionUserActivitySummary($role, $user_id, $date_from, $date_to, $filters = []) {
    global $conn, $db_type;
    if (!$conn) {
        return [];
    }

    $scope_user_id = 0;
    if ($role === 'user') {
        $scope_user_id = (int)$user_id;
    } elseif (!empty($filters['user_id'])) {
        $scope_user_id = (int)$filters['user_id'];
    }

    $params = [$date_from, $date_to, $date_from, $date_to, $date_from, $date_to];
    $sql = "SELECT
                u.id,
                COALESCE(NULLIF(u.full_name, ''), u.username) AS user_name,
                COALESCE(la.lead_updates, 0) AS lead_updates,
                COALESCE(ta.task_updates, 0) AS task_updates,
                COALESCE(el.email_count, 0) AS emails_sent
            FROM users u
            LEFT JOIN (
                SELECT user_id, COUNT(*) AS lead_updates
                FROM lead_activities
                WHERE DATE(activity_date) BETWEEN ? AND ?
                GROUP BY user_id
            ) la ON la.user_id = u.id
            LEFT JOIN (
                SELECT user_id, COUNT(*) AS task_updates
                FROM task_activity_log
                WHERE DATE(created_at) BETWEEN ? AND ?
                GROUP BY user_id
            ) ta ON ta.user_id = u.id
            LEFT JOIN (
                SELECT user_id, COUNT(*) AS email_count
                FROM email_logs
                WHERE DATE(sent_at) BETWEEN ? AND ?
                  AND direction = 'outbound'
                GROUP BY user_id
            ) el ON el.user_id = u.id
            WHERE u.status = 'active'";

    if ($scope_user_id > 0) {
        $sql .= " AND u.id = ?";
        $params[] = $scope_user_id;
    }

    $sql .= " ORDER BY (COALESCE(la.lead_updates, 0) + COALESCE(ta.task_updates, 0) + COALESCE(el.email_count, 0)) DESC, user_name ASC";

    try {
        if ($db_type === 'pdo') {
            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $rows = [];
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = '';
            foreach ($params as $param) {
                $types .= is_int($param) ? 'i' : 's';
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $rows[] = $row;
                }
            }
        }
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function saveProjectRevenueEntry($actor_id, $actor_role, $payload) {
    global $conn, $db_type;
    ensureCollectionsReportingTables();
    if (!$conn) {
        return ['success' => false, 'message' => 'Database unavailable.'];
    }

    $project_name = trim((string)($payload['project_name'] ?? ''));
    $total_contract_value = (float)($payload['total_contract_value'] ?? 0);
    $amount_collected = (float)($payload['amount_collected'] ?? 0);
    $payment_date = trim((string)($payload['payment_date'] ?? ''));
    $owner_user_id = ($actor_role === 'user') ? (int)$actor_id : (int)($payload['owner_user_id'] ?? 0);

    if ($project_name === '' || $total_contract_value <= 0 || $payment_date === '') {
        return ['success' => false, 'message' => 'Project name, total contract value, and payment date are required.'];
    }
    if ($amount_collected < 0 || $amount_collected > $total_contract_value) {
        return ['success' => false, 'message' => 'Collected amount must be between 0 and total contract value.'];
    }
    if ($owner_user_id <= 0) {
        return ['success' => false, 'message' => 'A valid owner user is required.'];
    }

    $remaining_balance = round($total_contract_value - $amount_collected, 2);
    $payment_status = $remaining_balance <= 0 ? 'paid' : ($amount_collected > 0 ? 'partial' : 'unpaid');
    $due_date = $remaining_balance > 0 ? $payment_date : null;

    try {
        $sql = "INSERT INTO sales_collection_entries
                    (owner_user_id, customer_name, transaction_kind, description, sale_amount, collected_amount, due_amount, transaction_date, due_date, payment_status, created_by)
                VALUES
                    (?, ?, 'sale', ?, ?, ?, ?, ?, ?, ?, ?)";

        if ($db_type === 'pdo') {
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                $owner_user_id,
                $project_name,
                'Project closing revenue entry',
                $total_contract_value,
                $amount_collected,
                $remaining_balance,
                $payment_date,
                $due_date,
                $payment_status,
                (int)$actor_id
            ]);
        } else {
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return ['success' => false, 'message' => 'Unable to prepare revenue entry.'];
            }
            $description = 'Project closing revenue entry';
            $stmt->bind_param(
                "issdddsssi",
                $owner_user_id,
                $project_name,
                $description,
                $total_contract_value,
                $amount_collected,
                $remaining_balance,
                $payment_date,
                $due_date,
                $payment_status,
                $actor_id
            );
            $stmt->execute();
        }
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Failed to save revenue entry.'];
    }

    return [
        'success' => true,
        'message' => 'Project revenue entry saved successfully.',
        'remaining_balance' => $remaining_balance,
        'payment_status' => $payment_status
    ];
}

function getSalesCollectionEntryById($entry_id) {
    global $conn, $db_type;
    ensureCollectionsReportingTables();
    if (!$conn || $entry_id <= 0) {
        return null;
    }

    $sql = "SELECT sce.*,
                   COALESCE(NULLIF(owner.full_name, ''), owner.username) AS owner_name
            FROM sales_collection_entries sce
            LEFT JOIN users owner ON owner.id = sce.owner_user_id
            WHERE sce.id = ?
            LIMIT 1";

    try {
        if ($db_type === 'pdo') {
            $stmt = $conn->prepare($sql);
            $stmt->execute([$entry_id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        }

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $entry_id);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                $row = $res->fetch_assoc();
                return $row ?: null;
            }
        }
    } catch (Throwable $e) {
    }

    return null;
}

function updateSalesCollectionDue($actor_id, $actor_role, $payload) {
    global $conn, $db_type;
    ensureCollectionsReportingTables();
    if (!$conn) {
        return ['success' => false, 'message' => 'Database unavailable.'];
    }

    $entry_id = (int)($payload['entry_id'] ?? 0);
    $additional_collection = round((float)($payload['additional_collection'] ?? 0), 2);
    $payment_date = trim((string)($payload['payment_date'] ?? ''));

    if ($entry_id <= 0 || $additional_collection <= 0 || $payment_date === '') {
        return ['success' => false, 'message' => 'Entry, payment amount, and payment date are required.'];
    }

    $entry = getSalesCollectionEntryById($entry_id);
    if (!$entry) {
        return ['success' => false, 'message' => 'Revenue entry not found.'];
    }

    $owner_user_id = (int)($entry['owner_user_id'] ?? 0);
    if ($actor_role === 'user' && $owner_user_id !== (int)$actor_id) {
        return ['success' => false, 'message' => 'You can update only your own entries.'];
    }

    $current_sale_amount = round((float)($entry['sale_amount'] ?? 0), 2);
    $current_collected = round((float)($entry['collected_amount'] ?? 0), 2);
    $current_due = round((float)($entry['due_amount'] ?? 0), 2);

    if ($current_due <= 0) {
        return ['success' => false, 'message' => 'This entry is already fully paid.'];
    }

    if ($additional_collection > $current_due) {
        return ['success' => false, 'message' => 'Payment amount cannot exceed the current due amount.'];
    }

    $new_collected = round($current_collected + $additional_collection, 2);
    $new_due = round(max($current_sale_amount - $new_collected, 0), 2);
    $new_status = $new_due <= 0 ? 'paid' : ($new_collected > 0 ? 'partial' : 'unpaid');
    $new_due_date = $new_due > 0 ? $payment_date : null;

    try {
        $sql = "UPDATE sales_collection_entries
                SET collected_amount = ?,
                    due_amount = ?,
                    transaction_date = ?,
                    due_date = ?,
                    payment_status = ?
                WHERE id = ?";

        if ($db_type === 'pdo') {
            $stmt = $conn->prepare($sql);
            $stmt->execute([
                $new_collected,
                $new_due,
                $payment_date,
                $new_due_date,
                $new_status,
                $entry_id
            ]);
        } else {
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                return ['success' => false, 'message' => 'Unable to prepare update.'];
            }
            $stmt->bind_param(
                "ddsssi",
                $new_collected,
                $new_due,
                $payment_date,
                $new_due_date,
                $new_status,
                $entry_id
            );
            $stmt->execute();
        }
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Failed to update due amount.'];
    }

    return [
        'success' => true,
        'message' => $new_due <= 0 ? 'Due closed successfully.' : 'Due updated successfully.',
        'due_amount' => $new_due,
        'collected_amount' => $new_collected,
        'payment_status' => $new_status
    ];
}

function deleteSalesCollectionEntry($actor_id, $actor_role, $payload) {
    global $conn, $db_type;
    ensureCollectionsReportingTables();
    if (!$conn) {
        return ['success' => false, 'message' => 'Database unavailable.'];
    }

    $entry_id = (int)($payload['entry_id'] ?? 0);
    if ($entry_id <= 0) {
        return ['success' => false, 'message' => 'A valid entry is required.'];
    }

    $entry = getSalesCollectionEntryById($entry_id);
    if (!$entry) {
        return ['success' => false, 'message' => 'Revenue entry not found.'];
    }

    $owner_user_id = (int)($entry['owner_user_id'] ?? 0);
    if ($actor_role === 'user' && $owner_user_id !== (int)$actor_id) {
        return ['success' => false, 'message' => 'You can delete only your own entries.'];
    }

    try {
        if ($db_type === 'pdo') {
            $stmt = $conn->prepare("DELETE FROM sales_collection_entries WHERE id = ?");
            $stmt->execute([$entry_id]);
        } else {
            $stmt = $conn->prepare("DELETE FROM sales_collection_entries WHERE id = ?");
            if (!$stmt) {
                return ['success' => false, 'message' => 'Unable to prepare delete action.'];
            }
            $stmt->bind_param("i", $entry_id);
            $stmt->execute();
        }
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Failed to delete entry.'];
    }

    return [
        'success' => true,
        'message' => 'Revenue entry deleted successfully.'
    ];
}
