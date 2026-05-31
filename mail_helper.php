<?php
require_once 'db.php';

























function crm_default_mail_account_config() {
    $appPassword = 'evmpzsjihsybyrcv';
    return [
        'account_name' => 'Infinite Vision Gmail',
        'provider' => 'smtp',
        'email_address' => 'surajbhusare393@gmail.com',
        'from_name' => 'Infinite Vision CRM',
        'smtp_host' => 'smtp.gmail.com',
        'smtp_port' => 587,
        'smtp_secure' => 'tls',
        'smtp_username' => 'surajbhusare393@gmail.com',
        'smtp_secret_encrypted' => crm_encrypt_secret($appPassword),
        'imap_host' => 'imap.gmail.com',
        'imap_port' => 993,
        'imap_secure' => 'ssl',
        'imap_username' => 'surajbhusare393@gmail.com',
        'imap_secret_encrypted' => crm_encrypt_secret($appPassword),
        'sync_enabled' => 1,
        'is_default' => 1,
        'is_shared' => 1,
        'status' => 'active'
    ];
}

function crm_email_base_url() {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'] ?? '/')), '/');
    return $scheme . '://' . $host . ($dir === '' ? '' : $dir);
}

function crm_email_encryption_key() {
    global $database, $host;
    $raw = getenv('CRM_EMAIL_SECRET');
    if (!$raw) {
        $raw = 'crm-email-secret|' . (string)$database . '|' . (string)$host . '|' . __DIR__;
    }
    return hash('sha256', $raw, true);
}

function crm_encrypt_secret($value) {
    $value = (string)$value;
    if ($value === '') {
        return '';
    }
    $cipher = 'AES-256-CBC';
    $iv = random_bytes(16);
    $encrypted = openssl_encrypt($value, $cipher, crm_email_encryption_key(), OPENSSL_RAW_DATA, $iv);
    if ($encrypted === false) {
        return base64_encode($value);
    }
    return base64_encode($iv . $encrypted);
}

function crm_decrypt_secret($value) {
    $value = (string)$value;
    if ($value === '') {
        return '';
    }
    $decoded = base64_decode($value, true);
    if ($decoded === false || strlen($decoded) <= 16) {
        return $value;
    }
    $iv = substr($decoded, 0, 16);
    $payload = substr($decoded, 16);
    $decrypted = openssl_decrypt($payload, 'AES-256-CBC', crm_email_encryption_key(), OPENSSL_RAW_DATA, $iv);
    return $decrypted === false ? '' : $decrypted;
}

function init_email_logs_table() {
    global $pdo, $conn, $db_type;
    $sql = "CREATE TABLE IF NOT EXISTS email_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        lead_id INT NULL,
        user_id INT NULL,
        provider_account_id INT NULL,
        log_type VARCHAR(50) DEFAULT 'compose',
        direction VARCHAR(20) DEFAULT 'outbound',
        from_email VARCHAR(255) DEFAULT NULL,
        to_email VARCHAR(255) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        body LONGTEXT,
        thread_key VARCHAR(255) DEFAULT NULL,
        message_id VARCHAR(255) DEFAULT NULL,
        in_reply_to VARCHAR(255) DEFAULT NULL,
        tracking_token VARCHAR(120) DEFAULT NULL,
        unsubscribe_token VARCHAR(120) DEFAULT NULL,
        provider_message_id VARCHAR(255) DEFAULT NULL,
        open_count INT DEFAULT 0,
        click_count INT DEFAULT 0,
        opened_at DATETIME DEFAULT NULL,
        last_clicked_at DATETIME DEFAULT NULL,
        scheduled_at DATETIME DEFAULT NULL,
        is_scheduled TINYINT(1) DEFAULT 0,
        has_bounced TINYINT(1) DEFAULT 0,
        bounce_reason TEXT,
        status VARCHAR(50) DEFAULT 'sent',
        error_message TEXT,
        sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    try {
        if ($db_type === 'pdo') {
            $pdo->exec($sql);
        } else {
            $conn->query($sql);
        }
    } catch (Exception $e) {}
}

function init_email_module_tables() {
    global $pdo, $conn, $db_type;
    init_email_logs_table();

    $statements = [
        "CREATE TABLE IF NOT EXISTS email_provider_accounts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            account_name VARCHAR(150) NOT NULL,
            provider VARCHAR(50) DEFAULT 'smtp',
            email_address VARCHAR(255) NOT NULL,
            from_name VARCHAR(255) DEFAULT NULL,
            auth_type VARCHAR(30) DEFAULT 'password',
            smtp_host VARCHAR(255) DEFAULT NULL,
            smtp_port INT DEFAULT 587,
            smtp_secure VARCHAR(20) DEFAULT 'tls',
            smtp_username VARCHAR(255) DEFAULT NULL,
            smtp_secret_encrypted TEXT,
            imap_host VARCHAR(255) DEFAULT NULL,
            imap_port INT DEFAULT 993,
            imap_secure VARCHAR(20) DEFAULT 'ssl',
            imap_username VARCHAR(255) DEFAULT NULL,
            imap_secret_encrypted TEXT,
            oauth_client_id TEXT,
            oauth_client_secret TEXT,
            oauth_refresh_token TEXT,
            oauth_access_token TEXT,
            oauth_token_expires_at DATETIME DEFAULT NULL,
            sent_folder VARCHAR(120) DEFAULT 'Sent',
            inbox_folder VARCHAR(120) DEFAULT 'INBOX',
            sync_enabled TINYINT(1) DEFAULT 0,
            is_default TINYINT(1) DEFAULT 0,
            is_shared TINYINT(1) DEFAULT 0,
            status VARCHAR(30) DEFAULT 'active',
            last_sync_at DATETIME DEFAULT NULL,
            sync_cursor TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS email_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT DEFAULT NULL,
            name VARCHAR(150) NOT NULL,
            category VARCHAR(80) DEFAULT 'general',
            subject VARCHAR(255) NOT NULL,
            body_html LONGTEXT NOT NULL,
            is_shared TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS email_signatures (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            name VARCHAR(150) NOT NULL,
            html_content LONGTEXT NOT NULL,
            is_default TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS email_tracking_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email_log_id INT NOT NULL,
            event_type VARCHAR(40) NOT NULL,
            event_value TEXT,
            ip_address VARCHAR(64) DEFAULT NULL,
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS email_scheduled_queue (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email_log_id INT NOT NULL,
            user_id INT DEFAULT NULL,
            provider_account_id INT DEFAULT NULL,
            payload LONGTEXT NOT NULL,
            timezone VARCHAR(80) DEFAULT 'UTC',
            scheduled_for DATETIME NOT NULL,
            status VARCHAR(40) DEFAULT 'pending',
            last_error TEXT,
            processed_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS email_unsubscribes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL,
            lead_id INT DEFAULT NULL,
            user_id INT DEFAULT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS email_blacklist (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            scope VARCHAR(40) DEFAULT 'global',
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS email_sequences (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            name VARCHAR(150) NOT NULL,
            description TEXT,
            trigger_type VARCHAR(60) DEFAULT 'manual',
            stop_on_reply TINYINT(1) DEFAULT 1,
            is_active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS email_sequence_steps (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sequence_id INT NOT NULL,
            step_order INT NOT NULL,
            delay_days INT DEFAULT 0,
            subject VARCHAR(255) NOT NULL,
            body_html LONGTEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS email_sequence_enrollments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            sequence_id INT NOT NULL,
            lead_id INT DEFAULT NULL,
            user_id INT DEFAULT NULL,
            email VARCHAR(255) NOT NULL,
            current_step INT DEFAULT 0,
            status VARCHAR(40) DEFAULT 'active',
            next_run_at DATETIME DEFAULT NULL,
            last_replied_at DATETIME DEFAULT NULL,
            last_opened_at DATETIME DEFAULT NULL,
            last_clicked_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )"
    ];

    foreach ($statements as $sql) {
        try {
            if ($db_type === 'pdo') {
                $pdo->exec($sql);
            } else {
                $conn->query($sql);
            }
        } catch (Exception $e) {}
    }

    $alterStatements = [
        "ALTER TABLE email_logs ADD COLUMN provider_account_id INT NULL AFTER user_id",
        "ALTER TABLE email_logs ADD COLUMN direction VARCHAR(20) DEFAULT 'outbound' AFTER log_type",
        "ALTER TABLE email_logs ADD COLUMN from_email VARCHAR(255) DEFAULT NULL AFTER direction",
        "ALTER TABLE email_logs ADD COLUMN thread_key VARCHAR(255) DEFAULT NULL AFTER body",
        "ALTER TABLE email_logs ADD COLUMN message_id VARCHAR(255) DEFAULT NULL AFTER thread_key",
        "ALTER TABLE email_logs ADD COLUMN in_reply_to VARCHAR(255) DEFAULT NULL AFTER message_id",
        "ALTER TABLE email_logs ADD COLUMN tracking_token VARCHAR(120) DEFAULT NULL AFTER in_reply_to",
        "ALTER TABLE email_logs ADD COLUMN unsubscribe_token VARCHAR(120) DEFAULT NULL AFTER tracking_token",
        "ALTER TABLE email_logs ADD COLUMN provider_message_id VARCHAR(255) DEFAULT NULL AFTER unsubscribe_token",
        "ALTER TABLE email_logs ADD COLUMN open_count INT DEFAULT 0 AFTER provider_message_id",
        "ALTER TABLE email_logs ADD COLUMN click_count INT DEFAULT 0 AFTER open_count",
        "ALTER TABLE email_logs ADD COLUMN opened_at DATETIME DEFAULT NULL AFTER click_count",
        "ALTER TABLE email_logs ADD COLUMN last_clicked_at DATETIME DEFAULT NULL AFTER opened_at",
        "ALTER TABLE email_logs ADD COLUMN scheduled_at DATETIME DEFAULT NULL AFTER last_clicked_at",
        "ALTER TABLE email_logs ADD COLUMN is_scheduled TINYINT(1) DEFAULT 0 AFTER scheduled_at",
        "ALTER TABLE email_logs ADD COLUMN has_bounced TINYINT(1) DEFAULT 0 AFTER is_scheduled",
        "ALTER TABLE email_logs ADD COLUMN bounce_reason TEXT AFTER has_bounced"
    ];

    foreach ($alterStatements as $sql) {
        try {
            if ($db_type === 'pdo') {
                $pdo->exec($sql);
            } else {
                @$conn->query($sql);
            }
        } catch (Exception $e) {}
    }
}

function ensure_default_shared_email_provider_account() {
    global $pdo, $conn, $db_type;
    init_email_module_tables();
    $config = crm_default_mail_account_config();
    $email = (string)$config['email_address'];
    if ($email === '') {
        return null;
    }

    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT id FROM email_provider_accounts WHERE email_address = ? ORDER BY id ASC LIMIT 1");
            $stmt->execute([$email]);
            $existingId = (int)($stmt->fetchColumn() ?: 0);

            $pdo->exec("UPDATE email_provider_accounts SET is_default = 0");
            if ($existingId > 0) {
                $stmt = $pdo->prepare("UPDATE email_provider_accounts
                    SET user_id = NULL,
                        account_name = ?,
                        provider = ?,
                        email_address = ?,
                        from_name = ?,
                        smtp_host = ?,
                        smtp_port = ?,
                        smtp_secure = ?,
                        smtp_username = ?,
                        smtp_secret_encrypted = ?,
                        imap_host = ?,
                        imap_port = ?,
                        imap_secure = ?,
                        imap_username = ?,
                        imap_secret_encrypted = ?,
                        sync_enabled = ?,
                        is_default = 1,
                        is_shared = 1,
                        status = 'active'
                    WHERE id = ?");
                $stmt->execute([
                    $config['account_name'],
                    $config['provider'],
                    $config['email_address'],
                    $config['from_name'],
                    $config['smtp_host'],
                    $config['smtp_port'],
                    $config['smtp_secure'],
                    $config['smtp_username'],
                    $config['smtp_secret_encrypted'],
                    $config['imap_host'],
                    $config['imap_port'],
                    $config['imap_secure'],
                    $config['imap_username'],
                    $config['imap_secret_encrypted'],
                    $config['sync_enabled'],
                    $existingId
                ]);
                $config['id'] = $existingId;
                return $config;
            }

            $stmt = $pdo->prepare("INSERT INTO email_provider_accounts
                (user_id, account_name, provider, email_address, from_name, smtp_host, smtp_port, smtp_secure, smtp_username, smtp_secret_encrypted, imap_host, imap_port, imap_secure, imap_username, imap_secret_encrypted, sync_enabled, is_default, is_shared, status)
                VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 'active')");
            $stmt->execute([
                $config['account_name'],
                $config['provider'],
                $config['email_address'],
                $config['from_name'],
                $config['smtp_host'],
                $config['smtp_port'],
                $config['smtp_secure'],
                $config['smtp_username'],
                $config['smtp_secret_encrypted'],
                $config['imap_host'],
                $config['imap_port'],
                $config['imap_secure'],
                $config['imap_username'],
                $config['imap_secret_encrypted'],
                $config['sync_enabled']
            ]);
            $config['id'] = (int)$pdo->lastInsertId();
            return $config;
        }

        $stmt = $conn->prepare("SELECT id FROM email_provider_accounts WHERE email_address = ? ORDER BY id ASC LIMIT 1");
        $existingId = 0;
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $existingId = (int)($row['id'] ?? 0);
        }

        $conn->query("UPDATE email_provider_accounts SET is_default = 0");
        if ($existingId > 0) {
            $stmt = $conn->prepare("UPDATE email_provider_accounts
                SET user_id = NULL,
                    account_name = ?,
                    provider = ?,
                    email_address = ?,
                    from_name = ?,
                    smtp_host = ?,
                    smtp_port = ?,
                    smtp_secure = ?,
                    smtp_username = ?,
                    smtp_secret_encrypted = ?,
                    imap_host = ?,
                    imap_port = ?,
                    imap_secure = ?,
                    imap_username = ?,
                    imap_secret_encrypted = ?,
                    sync_enabled = ?,
                    is_default = 1,
                    is_shared = 1,
                    status = 'active'
                WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param(
                    "sssssissssisssii",
                    $config['account_name'],
                    $config['provider'],
                    $config['email_address'],
                    $config['from_name'],
                    $config['smtp_host'],
                    $config['smtp_port'],
                    $config['smtp_secure'],
                    $config['smtp_username'],
                    $config['smtp_secret_encrypted'],
                    $config['imap_host'],
                    $config['imap_port'],
                    $config['imap_secure'],
                    $config['imap_username'],
                    $config['imap_secret_encrypted'],
                    $config['sync_enabled'],
                    $existingId
                );
                $stmt->execute();
            }
            $config['id'] = $existingId;
            return $config;
        }

        $stmt = $conn->prepare("INSERT INTO email_provider_accounts
            (user_id, account_name, provider, email_address, from_name, smtp_host, smtp_port, smtp_secure, smtp_username, smtp_secret_encrypted, imap_host, imap_port, imap_secure, imap_username, imap_secret_encrypted, sync_enabled, is_default, is_shared, status)
            VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 'active')");
        if ($stmt) {
            $stmt->bind_param(
                "sssssissssisssi",
                $config['account_name'],
                $config['provider'],
                $config['email_address'],
                $config['from_name'],
                $config['smtp_host'],
                $config['smtp_port'],
                $config['smtp_secure'],
                $config['smtp_username'],
                $config['smtp_secret_encrypted'],
                $config['imap_host'],
                $config['imap_port'],
                $config['imap_secure'],
                $config['imap_username'],
                $config['imap_secret_encrypted'],
                $config['sync_enabled']
            );
            $stmt->execute();
            $config['id'] = (int)$stmt->insert_id;
            return $config;
        }
    } catch (Exception $e) {
        return null;
    }

    return null;
}

function get_email_provider_accounts($user_id, $role) {
    global $pdo, $conn, $db_type;
    init_email_module_tables();
    ensure_default_shared_email_provider_account();
    $rows = [];
    try {
        if ($db_type === 'pdo') {
            if ($role === 'superadmin') {
                $stmt = $pdo->query("SELECT * FROM email_provider_accounts WHERE status = 'active' ORDER BY is_default DESC, is_shared DESC, account_name ASC");
            } else {
                $stmt = $pdo->prepare("SELECT * FROM email_provider_accounts WHERE status = 'active' AND (user_id = ? OR is_shared = 1) ORDER BY is_default DESC, account_name ASC");
                $stmt->execute([(int)$user_id]);
            }
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } else {
            if ($role === 'superadmin') {
                $res = $conn->query("SELECT * FROM email_provider_accounts WHERE status = 'active' ORDER BY is_default DESC, is_shared DESC, account_name ASC");
                if ($res) {
                    while ($row = $res->fetch_assoc()) {
                        $rows[] = $row;
                    }
                }
            } else {
                $stmt = $conn->prepare("SELECT * FROM email_provider_accounts WHERE status = 'active' AND (user_id = ? OR is_shared = 1) ORDER BY is_default DESC, account_name ASC");
                if ($stmt) {
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) {
                        $rows[] = $row;
                    }
                }
            }
        }
    } catch (Exception $e) {}
    return $rows;
}

function get_preferred_email_account($user_id, $role, $provider_account_id = 0) {
    $accounts = get_email_provider_accounts($user_id, $role);
    foreach ($accounts as $account) {
        if ($provider_account_id > 0 && (int)$account['id'] === (int)$provider_account_id) {
            return $account;
        }
    }
    foreach ($accounts as $account) {
        if (!empty($account['is_default'])) {
            return $account;
        }
    }
    if (!empty($accounts)) {
        return $accounts[0];
    }
    return crm_default_mail_account_config();
}

function get_email_templates($user_id, $role) {
    global $pdo, $conn, $db_type;
    init_email_module_tables();
    $rows = [];
    try {
        if ($db_type === 'pdo') {
            if ($role === 'superadmin') {
                $stmt = $pdo->query("SELECT * FROM email_templates ORDER BY is_shared DESC, name ASC");
            } else {
                $stmt = $pdo->prepare("SELECT * FROM email_templates WHERE user_id = ? OR is_shared = 1 ORDER BY is_shared DESC, name ASC");
                $stmt->execute([(int)$user_id]);
            }
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } else {
            if ($role === 'superadmin') {
                $res = $conn->query("SELECT * FROM email_templates ORDER BY is_shared DESC, name ASC");
                if ($res) while ($row = $res->fetch_assoc()) $rows[] = $row;
            } else {
                $stmt = $conn->prepare("SELECT * FROM email_templates WHERE user_id = ? OR is_shared = 1 ORDER BY is_shared DESC, name ASC");
                if ($stmt) {
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) $rows[] = $row;
                }
            }
        }
    } catch (Exception $e) {}
    return $rows;
}

function get_email_visible_lead_ids($user_id, $role) {
    global $pdo, $conn, $db_type;
    $user_id = (int)$user_id;
    if ($user_id <= 0 || !$conn) {
        return [];
    }
    if ($role === 'superadmin') {
        return [];
    }

    try {
        if ($role === 'admin') {
            $campaign_ids = getCampaignIdsAssignedToUser($user_id, 'admin');
            if (empty($campaign_ids)) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($campaign_ids), '?'));
            $sql = "SELECT DISTINCT l.id
                    FROM leads l
                    WHERE (
                        EXISTS (
                            SELECT 1 FROM lead_campaigns lc
                            WHERE lc.lead_id = l.id AND lc.campaign_id IN ($placeholders)
                        )
                        OR l.campaign_id IN ($placeholders)
                    )";
            $params = array_merge($campaign_ids, $campaign_ids);
        } else {
            $sql = "SELECT DISTINCT l.id
                    FROM leads l
                    WHERE (
                        l.assigned_to = ?
                        OR l.created_by = ?
                        OR EXISTS (
                            SELECT 1 FROM lead_assignments la
                            WHERE la.lead_id = l.id AND la.user_id = ?
                        )
                    )";
            $params = [$user_id, $user_id, $user_id];
        }

        if ($db_type === 'pdo') {
            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $types = str_repeat('i', count($params));
        $bind_params = [$types];
        foreach ($params as $key => $value) {
            $bind_params[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_params);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = (int)$row['id'];
        }
        return $rows;
    } catch (Exception $e) {
        return [];
    }
}

function get_email_visible_provider_account_ids($user_id, $role) {
    $accounts = get_email_provider_accounts((int)$user_id, (string)$role);
    $ids = [];
    foreach ($accounts as $account) {
        if (!empty($account['id'])) {
            $ids[] = (int)$account['id'];
        }
    }
    return array_values(array_unique($ids));
}

function can_access_lead_email_record($user_id, $role, $lead_id) {
    $lead_id = (int)$lead_id;
    if ($lead_id <= 0) {
        return true;
    }
    if ($role === 'superadmin') {
        return true;
    }
    return in_array($lead_id, get_email_visible_lead_ids((int)$user_id, (string)$role), true);
}

function get_visible_email_logs($user_id, $role, $direction = null, $log_type = 'compose') {
    global $pdo, $conn, $db_type;
    init_email_module_tables();
    $user_id = (int)$user_id;
    $rows = [];
    $params = [];
    $sql = "SELECT el.*, l.name AS lead_name
            FROM email_logs el
            LEFT JOIN leads l ON el.lead_id = l.id
            WHERE 1=1";

    if ($log_type !== null && $log_type !== '') {
        $sql .= " AND el.log_type = ?";
        $params[] = (string)$log_type;
    }
    if ($direction !== null && $direction !== '') {
        $sql .= " AND el.direction = ?";
        $params[] = (string)$direction;
    }

    if ($role !== 'superadmin') {
        $lead_ids = get_email_visible_lead_ids($user_id, $role);
        $account_ids = get_email_visible_provider_account_ids($user_id, $role);
        $visibility = ["el.user_id = ?"];
        $params[] = $user_id;

        if (!empty($lead_ids)) {
            $placeholders = implode(',', array_fill(0, count($lead_ids), '?'));
            $visibility[] = "el.lead_id IN ($placeholders)";
            foreach ($lead_ids as $lead_id) {
                $params[] = (int)$lead_id;
            }
        }

        if (!empty($account_ids)) {
            $placeholders = implode(',', array_fill(0, count($account_ids), '?'));
            $visibility[] = "(el.lead_id IS NULL AND el.provider_account_id IN ($placeholders))";
            foreach ($account_ids as $account_id) {
                $params[] = (int)$account_id;
            }
        }

        $sql .= " AND (" . implode(' OR ', $visibility) . ")";
    }

    $sql .= " ORDER BY COALESCE(el.sent_at, el.scheduled_at) DESC, el.id DESC";

    try {
        if ($db_type === 'pdo') {
            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        if (!empty($params)) {
            $types = '';
            foreach ($params as $value) {
                $types .= is_int($value) ? 'i' : 's';
            }
            $bind_params = [$types];
            foreach ($params as $key => $value) {
                $bind_params[] = &$params[$key];
            }
            call_user_func_array([$stmt, 'bind_param'], $bind_params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    } catch (Exception $e) {
        return [];
    }

    return $rows;
}

function get_email_signatures($user_id) {
    global $pdo, $conn, $db_type;
    init_email_module_tables();
    $rows = [];
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT * FROM email_signatures WHERE user_id = ? ORDER BY is_default DESC, name ASC");
            $stmt->execute([(int)$user_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $conn->prepare("SELECT * FROM email_signatures WHERE user_id = ? ORDER BY is_default DESC, name ASC");
            if ($stmt) {
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) $rows[] = $row;
            }
        }
    } catch (Exception $e) {}
    return $rows;
}

function get_default_email_signature($user_id) {
    $signatures = get_email_signatures($user_id);
    return $signatures[0] ?? null;
}

function find_lead_by_email($email) {
    global $pdo, $conn, $db_type;
    $email = strtolower(trim((string)$email));
    if ($email === '') return null;
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT * FROM leads WHERE LOWER(email) = ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$email]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        }
        $stmt = $conn->prepare("SELECT * FROM leads WHERE LOWER(email) = ? ORDER BY id DESC LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $res = $stmt->get_result();
            return $res ? ($res->fetch_assoc() ?: null) : null;
        }
    } catch (Exception $e) {}
    return null;
}

function get_email_log_by_message_id($message_id, $provider_account_id = null) {
    global $pdo, $conn, $db_type;
    $message_id = trim((string)$message_id);
    if ($message_id === '') return null;
    try {
        if ($db_type === 'pdo') {
            if ($provider_account_id) {
                $stmt = $pdo->prepare("SELECT * FROM email_logs WHERE message_id = ? AND provider_account_id = ? LIMIT 1");
                $stmt->execute([$message_id, (int)$provider_account_id]);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM email_logs WHERE message_id = ? LIMIT 1");
                $stmt->execute([$message_id]);
            }
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        }
        if ($provider_account_id) {
            $stmt = $conn->prepare("SELECT * FROM email_logs WHERE message_id = ? AND provider_account_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("si", $message_id, $provider_account_id);
            }
        } else {
            $stmt = $conn->prepare("SELECT * FROM email_logs WHERE message_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $message_id);
            }
        }
        if (!empty($stmt)) {
            $stmt->execute();
            $res = $stmt->get_result();
            return $res ? ($res->fetch_assoc() ?: null) : null;
        }
    } catch (Exception $e) {}
    return null;
}

function get_email_log_by_provider_message_id($provider_message_id, $provider_account_id = null) {
    global $pdo, $conn, $db_type;
    $provider_message_id = trim((string)$provider_message_id);
    if ($provider_message_id === '') return null;
    try {
        if ($db_type === 'pdo') {
            if ($provider_account_id) {
                $stmt = $pdo->prepare("SELECT * FROM email_logs WHERE provider_message_id = ? AND provider_account_id = ? LIMIT 1");
                $stmt->execute([$provider_message_id, (int)$provider_account_id]);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM email_logs WHERE provider_message_id = ? LIMIT 1");
                $stmt->execute([$provider_message_id]);
            }
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        }
        if ($provider_account_id) {
            $stmt = $conn->prepare("SELECT * FROM email_logs WHERE provider_message_id = ? AND provider_account_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("si", $provider_message_id, $provider_account_id);
            }
        } else {
            $stmt = $conn->prepare("SELECT * FROM email_logs WHERE provider_message_id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $provider_message_id);
            }
        }
        if (!empty($stmt)) {
            $stmt->execute();
            $res = $stmt->get_result();
            return $res ? ($res->fetch_assoc() ?: null) : null;
        }
    } catch (Exception $e) {}
    return null;
}

function get_email_timeline_for_lead($lead_id, $limit = 100) {
    global $pdo, $conn, $db_type;
    init_email_module_tables();
    $lead_id = (int)$lead_id;
    $limit = max(1, (int)$limit);
    $rows = [];
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT * FROM email_logs WHERE lead_id = ? ORDER BY COALESCE(sent_at, scheduled_at) DESC LIMIT {$limit}");
            $stmt->execute([$lead_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $conn->prepare("SELECT * FROM email_logs WHERE lead_id = ? ORDER BY COALESCE(sent_at, scheduled_at) DESC LIMIT {$limit}");
            if ($stmt) {
                $stmt->bind_param("i", $lead_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) $rows[] = $row;
            }
        }
    } catch (Exception $e) {}
    return $rows;
}

function email_is_blacklisted($email) {
    global $pdo, $conn, $db_type;
    $email = strtolower(trim((string)$email));
    if ($email === '') return false;
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT id FROM email_blacklist WHERE LOWER(email) = ? LIMIT 1");
            $stmt->execute([$email]);
            return (bool)$stmt->fetchColumn();
        }
        $stmt = $conn->prepare("SELECT id FROM email_blacklist WHERE LOWER(email) = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $res = $stmt->get_result();
            return $res && $res->fetch_assoc() ? true : false;
        }
    } catch (Exception $e) {}
    return false;
}

function email_is_unsubscribed($email) {
    global $pdo, $conn, $db_type;
    $email = strtolower(trim((string)$email));
    if ($email === '') return false;
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT id FROM email_unsubscribes WHERE LOWER(email) = ? LIMIT 1");
            $stmt->execute([$email]);
            return (bool)$stmt->fetchColumn();
        }
        $stmt = $conn->prepare("SELECT id FROM email_unsubscribes WHERE LOWER(email) = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $res = $stmt->get_result();
            return $res && $res->fetch_assoc() ? true : false;
        }
    } catch (Exception $e) {}
    return false;
}

function get_lead_merge_tags($lead_id) {
    $lead = $lead_id ? getLeadById((int)$lead_id) : null;
    $fullName = trim((string)($lead['name'] ?? ''));
    $parts = preg_split('/\s+/', $fullName);
    return [
        '{{full_name}}' => $fullName,
        '{{first_name}}' => $parts[0] ?? '',
        '{{email}}' => $lead['email'] ?? '',
        '{{phone}}' => $lead['phone'] ?? '',
        '{{company_name}}' => $lead['company'] ?? '',
        '{{service}}' => $lead['service'] ?? '',
        '{{status}}' => $lead['status'] ?? '',
    ];
}

function apply_merge_tags($value, array $tags) {
    return strtr((string)$value, $tags);
}

function create_email_log(array $data) {
    global $pdo, $conn, $db_type;
    init_email_module_tables();
    $defaults = [
        'lead_id' => null,
        'user_id' => null,
        'provider_account_id' => null,
        'log_type' => 'compose',
        'direction' => 'outbound',
        'from_email' => null,
        'to_email' => '',
        'subject' => '',
        'body' => '',
        'thread_key' => null,
        'message_id' => null,
        'in_reply_to' => null,
        'tracking_token' => null,
        'unsubscribe_token' => null,
        'provider_message_id' => null,
        'open_count' => 0,
        'click_count' => 0,
        'opened_at' => null,
        'last_clicked_at' => null,
        'scheduled_at' => null,
        'is_scheduled' => 0,
        'has_bounced' => 0,
        'bounce_reason' => null,
        'status' => 'draft',
        'error_message' => null
    ];
    $data = array_merge($defaults, $data);
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("INSERT INTO email_logs (lead_id, user_id, provider_account_id, log_type, direction, from_email, to_email, subject, body, thread_key, message_id, in_reply_to, tracking_token, unsubscribe_token, provider_message_id, open_count, click_count, opened_at, last_clicked_at, scheduled_at, is_scheduled, has_bounced, bounce_reason, status, error_message)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $data['lead_id'], $data['user_id'], $data['provider_account_id'], $data['log_type'], $data['direction'], $data['from_email'],
                $data['to_email'], $data['subject'], $data['body'], $data['thread_key'], $data['message_id'], $data['in_reply_to'],
                $data['tracking_token'], $data['unsubscribe_token'], $data['provider_message_id'], $data['open_count'], $data['click_count'],
                $data['opened_at'], $data['last_clicked_at'], $data['scheduled_at'], $data['is_scheduled'], $data['has_bounced'],
                $data['bounce_reason'], $data['status'], $data['error_message']
            ]);
            return (int)$pdo->lastInsertId();
        }
        $stmt = $conn->prepare("INSERT INTO email_logs (lead_id, user_id, provider_account_id, log_type, direction, from_email, to_email, subject, body, thread_key, message_id, in_reply_to, tracking_token, unsubscribe_token, provider_message_id, open_count, click_count, opened_at, last_clicked_at, scheduled_at, is_scheduled, has_bounced, bounce_reason, status, error_message)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param(
                "iiissssssssssssiissssisss",
                $data['lead_id'], $data['user_id'], $data['provider_account_id'], $data['log_type'], $data['direction'], $data['from_email'],
                $data['to_email'], $data['subject'], $data['body'], $data['thread_key'], $data['message_id'], $data['in_reply_to'],
                $data['tracking_token'], $data['unsubscribe_token'], $data['provider_message_id'], $data['open_count'], $data['click_count'],
                $data['opened_at'], $data['last_clicked_at'], $data['scheduled_at'], $data['is_scheduled'], $data['has_bounced'],
                $data['bounce_reason'], $data['status'], $data['error_message']
            );
            $stmt->execute();
            return (int)$stmt->insert_id;
        }
    } catch (Exception $e) {}
    return 0;
}

function store_inbound_email(array $data) {
    init_email_module_tables();
    $messageId = trim((string)($data['message_id'] ?? ''));
    $providerAccountId = (int)($data['provider_account_id'] ?? 0);
    $providerMessageId = trim((string)($data['provider_message_id'] ?? ''));
    if ($messageId !== '') {
        $existing = get_email_log_by_message_id($messageId, $providerAccountId);
        if ($existing) {
            return (int)$existing['id'];
        }
    }
    if ($providerMessageId !== '') {
        $existing = get_email_log_by_provider_message_id($providerMessageId, $providerAccountId);
        if ($existing) {
            return (int)$existing['id'];
        }
    }

    $leadId = isset($data['lead_id']) ? (int)$data['lead_id'] : 0;
    $fromEmail = trim((string)($data['from_email'] ?? ''));
    $inReplyTo = trim((string)($data['in_reply_to'] ?? ''));
    $threadKey = trim((string)($data['thread_key'] ?? ''));

    if ($leadId <= 0 && $fromEmail !== '') {
        $matchedLead = find_lead_by_email($fromEmail);
        if ($matchedLead) {
            $leadId = (int)$matchedLead['id'];
        }
    }

    if ($threadKey === '' && $inReplyTo !== '') {
        $parent = get_email_log_by_message_id($inReplyTo);
        if ($parent) {
            $threadKey = $parent['thread_key'] ?: ('lead-' . (int)($parent['lead_id'] ?? 0) . '-thread');
            if ($leadId <= 0 && !empty($parent['lead_id'])) {
                $leadId = (int)$parent['lead_id'];
            }
        }
    }

    if ($threadKey === '') {
        $threadKey = $leadId > 0 ? 'lead-' . $leadId . '-thread' : ('contact-' . md5(strtolower($fromEmail)) . '-thread');
    }

    $logId = create_email_log([
        'lead_id' => $leadId ?: null,
        'user_id' => $data['user_id'] ?? null,
        'provider_account_id' => $providerAccountId ?: null,
        'log_type' => $data['log_type'] ?? 'compose',
        'direction' => 'inbound',
        'from_email' => $fromEmail,
        'to_email' => $data['to_email'] ?? '',
        'subject' => $data['subject'] ?? '',
        'body' => $data['body'] ?? '',
        'thread_key' => $threadKey,
        'message_id' => $messageId ?: null,
        'in_reply_to' => $inReplyTo ?: null,
        'provider_message_id' => $providerMessageId !== '' ? $providerMessageId : null,
        'status' => $data['status'] ?? 'received',
        'error_message' => null
    ]);

    if ($logId > 0 && function_exists('addNotification')) {
        $lead = $leadId > 0 ? getLeadById($leadId) : null;
        $recipientIds = array_values(array_unique(array_filter([
            (int)($data['user_id'] ?? 0),
            (int)($lead['assigned_to'] ?? 0),
            (int)($lead['created_by'] ?? 0)
        ])));
        foreach ($recipientIds as $recipientId) {
            addNotification(
                $recipientId,
                'Email Received',
                'A new email reply was received from ' . ($fromEmail !== '' ? $fromEmail : 'a contact') . ($lead ? (' for lead "' . ($lead['name'] ?? ('#' . $leadId)) . '"') : '') . '.',
                'email_inbox.php'
            );
        }
    }

    return $logId;
}

function crm_decode_mime_header($value) {
    $value = (string)$value;
    if ($value === '') return '';
    if (function_exists('iconv_mime_decode')) {
        $decoded = @iconv_mime_decode($value, 0, 'UTF-8');
        if ($decoded !== false) return $decoded;
    }
    return $value;
}

function crm_imap_body($imap, $msgNo) {
    $structure = @imap_fetchstructure($imap, $msgNo);
    if (!$structure) {
        return nl2br(htmlspecialchars((string)@imap_body($imap, $msgNo)));
    }

    $html = '';
    $plain = '';
    $parts = $structure->parts ?? [];

    $decodePart = function($body, $encoding) {
        switch ((int)$encoding) {
            case 3: return base64_decode($body);
            case 4: return quoted_printable_decode($body);
            default: return $body;
        }
    };

    if (!empty($parts)) {
        foreach ($parts as $index => $part) {
            $partNumber = (string)($index + 1);
            $body = @imap_fetchbody($imap, $msgNo, $partNumber);
            $body = $decodePart((string)$body, $part->encoding ?? 0);
            $subtype = strtoupper((string)($part->subtype ?? ''));
            if (($part->type ?? 0) == 0 && $subtype === 'HTML' && $html === '') {
                $html = $body;
            } elseif (($part->type ?? 0) == 0 && $subtype === 'PLAIN' && $plain === '') {
                $plain = $body;
            }
        }
    } else {
        $body = @imap_body($imap, $msgNo);
        $body = $decodePart((string)$body, $structure->encoding ?? 0);
        if (strtoupper((string)($structure->subtype ?? 'PLAIN')) === 'HTML') {
            $html = $body;
        } else {
            $plain = $body;
        }
    }

    if ($html !== '') return $html;
    return nl2br(htmlspecialchars($plain));
}

function crm_build_imap_mailbox($account) {
    $host = trim((string)($account['imap_host'] ?? ''));
    $port = (int)($account['imap_port'] ?? 993);
    $secure = strtolower(trim((string)($account['imap_secure'] ?? 'ssl')));
    $folder = trim((string)($account['inbox_folder'] ?? 'INBOX'));
    if ($folder === '') {
        $folder = 'INBOX';
    }

    if ($host === '' || strcasecmp($host, 'imap.gmail.com') === 0) {
        return '{imap.gmail.com:993/imap/ssl/novalidate-cert}' . $folder;
    }

    $flags = '/imap';
    if ($secure === 'ssl') {
        $flags .= '/ssl';
    } elseif ($secure === 'tls') {
        $flags .= '/tls';
    }
    $flags .= '/novalidate-cert';
    return '{' . $host . ':' . $port . $flags . '}' . $folder;
}

function crm_sync_imap_account($account, $force = false) {
    init_email_module_tables();
    $result = ['success' => false, 'processed' => 0, 'imported' => 0, 'message' => ''];
    $username = trim((string)($account['imap_username'] ?? ''));
    $password = crm_decrypt_secret((string)($account['imap_secret_encrypted'] ?? ''));
    $mailbox = crm_build_imap_mailbox($account);

    if ($username === '' || $password === '') {
        $result['message'] = 'IMAP settings are incomplete for this account.';
        return $result;
    }

    $imap = @imap_open($mailbox, $username, $password);
    if (!$imap) {
        $result['message'] = 'IMAP connection failed: ' . (imap_last_error() ?: 'Unknown error');
        return $result;
    }

    $searchCriteria = $force ? 'ALL' : 'UNSEEN';
    $emails = @imap_search($imap, $searchCriteria);
    if (!$emails) {
        @imap_close($imap);
        $result['success'] = true;
        $result['message'] = 'No new emails found.';
        return $result;
    }

    rsort($emails);
    foreach ($emails as $msgNo) {
        $overviewArr = @imap_fetch_overview($imap, (string)$msgNo, 0);
        $overview = $overviewArr[0] ?? null;
        if (!$overview) continue;

        $result['processed']++;
        $from = crm_decode_mime_header((string)($overview->from ?? ''));
        $subject = crm_decode_mime_header((string)($overview->subject ?? '(No subject)'));
        $fromEmail = '';
        if (preg_match('/<([^>]+)>/', $from, $matches)) {
            $fromEmail = trim($matches[1]);
        } elseif (filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $fromEmail = trim($from);
        }

        $toEmail = trim((string)($account['email_address'] ?? $username));
        $messageId = trim((string)($overview->message_id ?? ''));
        $providerMessageId = (string)@imap_uid($imap, $msgNo);
        $inReplyTo = '';
        $headers = @imap_headerinfo($imap, $msgNo);
        if ($headers && !empty($headers->in_reply_to)) {
            $inReplyTo = trim((string)$headers->in_reply_to);
        }

        $body = crm_imap_body($imap, $msgNo);
        $logId = store_inbound_email([
            'provider_account_id' => (int)$account['id'],
            'user_id' => $account['user_id'] ?? null,
            'from_email' => $fromEmail,
            'to_email' => $toEmail,
            'subject' => $subject,
            'body' => $body,
            'message_id' => $messageId,
            'in_reply_to' => $inReplyTo,
            'provider_message_id' => $providerMessageId !== '' ? $providerMessageId : (string)$msgNo,
            'log_type' => 'compose',
            'status' => 'received'
        ]);
        if ($logId > 0) {
            $result['imported']++;
            @imap_setflag_full($imap, (string)$msgNo, "\\Seen");
        }
    }

    @imap_close($imap);

    global $pdo, $conn, $db_type;
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("UPDATE email_provider_accounts SET last_sync_at = NOW() WHERE id = ?");
            $stmt->execute([(int)$account['id']]);
        } else {
            $stmt = $conn->prepare("UPDATE email_provider_accounts SET last_sync_at = NOW() WHERE id = ?");
            if ($stmt) {
                $id = (int)$account['id'];
                $stmt->bind_param("i", $id);
                $stmt->execute();
            }
        }
    } catch (Exception $e) {}

    $result['success'] = true;
    $result['message'] = 'Sync completed.';
    return $result;
}

function crm_sync_user_email_accounts($user_id, $role, $force = false) {
    $accounts = get_email_provider_accounts((int)$user_id, (string)$role);
    $summary = ['success' => true, 'accounts' => 0, 'processed' => 0, 'imported' => 0, 'messages' => []];
    foreach ($accounts as $account) {
        if (empty($account['sync_enabled']) && !$force) continue;
        $summary['accounts']++;
        $res = crm_sync_imap_account($account, $force);
        $summary['processed'] += (int)($res['processed'] ?? 0);
        $summary['imported'] += (int)($res['imported'] ?? 0);
        $summary['messages'][] = ($account['account_name'] ?? 'Account') . ': ' . ($res['message'] ?? '');
        if (empty($res['success'])) {
            $summary['success'] = false;
        }
    }
    if ($summary['accounts'] === 0) {
        $summary['messages'][] = 'No sync-enabled IMAP accounts found.';
    }
    return $summary;
}

function update_email_log_status($log_id, array $fields) {
    global $pdo, $conn, $db_type;
    if ($log_id <= 0 || empty($fields)) return false;
    $allowed = ['status', 'error_message', 'provider_message_id', 'sent_at', 'open_count', 'click_count', 'opened_at', 'last_clicked_at', 'has_bounced', 'bounce_reason'];
    $set = [];
    $params = [];
    foreach ($fields as $key => $value) {
        if (!in_array($key, $allowed, true)) continue;
        $set[] = $key . ' = ?';
        $params[] = $value;
    }
    if (empty($set)) return false;
    $params[] = (int)$log_id;
    $sql = "UPDATE email_logs SET " . implode(', ', $set) . " WHERE id = ?";
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare($sql);
            return $stmt->execute($params);
        }
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $types = str_repeat('s', count($params) - 1) . 'i';
            $stmt->bind_param($types, ...$params);
            return $stmt->execute();
        }
    } catch (Exception $e) {}
    return false;
}

function rewrite_email_links_for_tracking($body, $tracking_token) {
    $body = (string)$body;
    if ($body === '' || $tracking_token === '') return $body;
    return preg_replace_callback('/href=(["\'])(.*?)\1/i', function ($matches) use ($tracking_token) {
        $quote = $matches[1];
        $url = $matches[2];
        if ($url === '' || stripos($url, 'javascript:') === 0 || stripos($url, 'mailto:') === 0 || stripos($url, 'tel:') === 0) {
            return $matches[0];
        }
        $tracked = crm_email_base_url() . '/email_track_click.php?token=' . rawurlencode($tracking_token) . '&url=' . rawurlencode($url);
        return 'href=' . $quote . htmlspecialchars($tracked, ENT_QUOTES, 'UTF-8') . $quote;
    }, $body);
}

function render_email_body_with_tracking($body, $tracking_token, $unsubscribe_token) {
    $body = rewrite_email_links_for_tracking($body, $tracking_token);
    $pixelUrl = crm_email_base_url() . '/email_track_open.php?token=' . rawurlencode($tracking_token);
    $unsubscribeUrl = crm_email_base_url() . '/unsubscribe.php?token=' . rawurlencode($unsubscribe_token);
    $footer = '<div style="margin-top:24px;font-size:12px;color:#6b7280;border-top:1px solid #e5e7eb;padding-top:12px;">'
        . 'If you no longer want to receive bulk emails, <a href="' . htmlspecialchars($unsubscribeUrl, ENT_QUOTES, 'UTF-8') . '">unsubscribe here</a>.'
        . '</div>';
    $pixel = '<img src="' . htmlspecialchars($pixelUrl, ENT_QUOTES, 'UTF-8') . '" alt="" width="1" height="1" style="display:block;width:1px;height:1px;border:0;" />';
    return $body . $footer . $pixel;
}

function queue_scheduled_email(array $queueData) {
    global $pdo, $conn, $db_type;
    init_email_module_tables();
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("INSERT INTO email_scheduled_queue (email_log_id, user_id, provider_account_id, payload, timezone, scheduled_for, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $queueData['email_log_id'], $queueData['user_id'], $queueData['provider_account_id'], json_encode($queueData['payload']),
                $queueData['timezone'], $queueData['scheduled_for'], $queueData['status'] ?? 'pending'
            ]);
            return (int)$pdo->lastInsertId();
        }
        $stmt = $conn->prepare("INSERT INTO email_scheduled_queue (email_log_id, user_id, provider_account_id, payload, timezone, scheduled_for, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $payload = json_encode($queueData['payload']);
            $status = $queueData['status'] ?? 'pending';
            $stmt->bind_param("iiissss", $queueData['email_log_id'], $queueData['user_id'], $queueData['provider_account_id'], $payload, $queueData['timezone'], $queueData['scheduled_for'], $status);
            $stmt->execute();
            return (int)$stmt->insert_id;
        }
    } catch (Exception $e) {}
    return 0;
}

function crm_email_attachment_storage_dir() {
    $dir = __DIR__ . '/uploads/email_attachments';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function crm_prepare_email_attachments(array $attachments) {
    $prepared = [];
    $storageDir = crm_email_attachment_storage_dir();

    foreach ($attachments as $attachment) {
        $sourcePath = trim((string)($attachment['tmp_name'] ?? $attachment['path'] ?? ''));
        if ($sourcePath === '' || !is_file($sourcePath)) {
            continue;
        }

        $originalName = trim((string)($attachment['name'] ?? basename($sourcePath)));
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName);
        $targetPath = $storageDir . '/' . uniqid('mail_', true) . '_' . $safeName;

        $stored = false;
        if (is_uploaded_file($sourcePath)) {
            $stored = @move_uploaded_file($sourcePath, $targetPath);
        }
        if (!$stored) {
            $stored = @copy($sourcePath, $targetPath);
        }
        if (!$stored) {
            continue;
        }

        $prepared[] = [
            'name' => $originalName,
            'path' => $targetPath,
            'type' => (string)($attachment['type'] ?? '')
        ];
    }

    return $prepared;
}

function send_crm_email($to_email, $subject, $body, $lead_id = null, $user_id = null, $attachments = [], $log_type = 'compose', $options = []) {
    init_email_module_tables();
    global $pdo, $conn, $db_type;

    $to_email = trim((string)$to_email);
    $subject = trim((string)$subject);
    $body = (string)$body;
    $role = $_SESSION['role'] ?? 'user';
    $providerAccountId = (int)($options['provider_account_id'] ?? 0);
    $providerAccount = get_preferred_email_account((int)$user_id, $role, $providerAccountId);
    $providerAccount = array_merge(crm_default_mail_account_config(), is_array($providerAccount) ? $providerAccount : []);
    if (empty($providerAccount['email_address']) || empty($providerAccount['smtp_host']) || empty($providerAccount['smtp_username']) || empty($providerAccount['smtp_secret_encrypted'])) {
        return ['success' => false, 'error' => 'No active email account is configured. Please add SMTP and IMAP details in Email Settings first.'];
    }
    $attachments = crm_prepare_email_attachments((array)$attachments);
    $fromEmail = $providerAccount['email_address'] ?? crm_default_mail_account_config()['email_address'];
    $fromName = $providerAccount['from_name'] ?? 'Infinite Vision CRM';
    $trackingToken = bin2hex(random_bytes(16));
    $unsubscribeToken = bin2hex(random_bytes(16));
    $threadKey = $options['thread_key'] ?? (($lead_id ? 'lead-' . (int)$lead_id : 'contact-' . md5(strtolower($to_email))) . '-thread');
    $messageId = $options['message_id'] ?? ('<crm-' . bin2hex(random_bytes(8)) . '@' . preg_replace('/[^A-Za-z0-9.\-]/', '', ($_SERVER['HTTP_HOST'] ?? 'localhost')) . '>');

    if (email_is_blacklisted($to_email)) {
        return ['success' => false, 'error' => 'This email address is blacklisted and cannot be contacted.'];
    }
    if (($options['respect_unsubscribe'] ?? true) && email_is_unsubscribed($to_email)) {
        return ['success' => false, 'error' => 'This contact has unsubscribed from CRM emails.'];
    }

    $scheduledAt = trim((string)($options['scheduled_at'] ?? ''));
    $timezone = trim((string)($options['timezone'] ?? 'Asia/Kolkata'));
    if ($scheduledAt !== '') {
        $logId = create_email_log([
            'lead_id' => $lead_id,
            'user_id' => $user_id,
            'provider_account_id' => $providerAccount['id'] ?? null,
            'log_type' => $log_type,
            'direction' => 'outbound',
            'from_email' => $fromEmail,
            'to_email' => $to_email,
            'subject' => $subject,
            'body' => $body,
            'thread_key' => $threadKey,
            'message_id' => $messageId,
            'tracking_token' => $trackingToken,
            'unsubscribe_token' => $unsubscribeToken,
            'scheduled_at' => $scheduledAt,
            'is_scheduled' => 1,
            'status' => 'scheduled'
        ]);
        if ($logId <= 0) {
            return ['success' => false, 'error' => 'Unable to queue scheduled email.'];
        }
        queue_scheduled_email([
            'email_log_id' => $logId,
            'user_id' => (int)$user_id,
            'provider_account_id' => (int)($providerAccount['id'] ?? 0),
            'payload' => [
                'to_email' => $to_email,
                'subject' => $subject,
                'body' => $body,
                'lead_id' => $lead_id,
                'attachments' => $attachments,
                'log_type' => $log_type,
                'provider_account_id' => (int)($providerAccount['id'] ?? 0),
                'respect_unsubscribe' => $options['respect_unsubscribe'] ?? true
            ],
            'timezone' => $timezone,
            'scheduled_for' => $scheduledAt,
            'status' => 'pending'
        ]);
        return ['success' => true, 'error' => '', 'scheduled' => true, 'log_id' => $logId];
    }

    $logId = create_email_log([
        'lead_id' => $lead_id,
        'user_id' => $user_id,
        'provider_account_id' => $providerAccount['id'] ?? null,
        'log_type' => $log_type,
        'direction' => 'outbound',
        'from_email' => $fromEmail,
        'to_email' => $to_email,
        'subject' => $subject,
        'body' => $body,
        'thread_key' => $threadKey,
        'message_id' => $messageId,
        'tracking_token' => $trackingToken,
        'unsubscribe_token' => $unsubscribeToken,
        'status' => 'sending'
    ]);

    $success = false;
    $errorMsg = '';
    $providerMessageId = null;
    try {
        if (file_exists(__DIR__ . '/vendor/autoload.php')) {
            require_once __DIR__ . '/vendor/autoload.php';
        } else {
            foreach ([__DIR__ . '/PHPMailer-master/src/Exception.php', __DIR__ . '/PHPMailer-master/src/PHPMailer.php', __DIR__ . '/PHPMailer-master/src/SMTP.php'] as $file) {
                if (file_exists($file)) require_once $file;
            }
        }

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $providerAccount['smtp_host'] ?? 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = $providerAccount['smtp_username'] ?? crm_default_mail_account_config()['smtp_username'];
        $mail->Password = !empty($providerAccount['smtp_secret_encrypted']) ? crm_decrypt_secret($providerAccount['smtp_secret_encrypted']) : crm_decrypt_secret(crm_default_mail_account_config()['smtp_secret_encrypted']);
        $mail->SMTPSecure = $providerAccount['smtp_secure'] ?? 'tls';
        $mail->Port = (int)($providerAccount['smtp_port'] ?? 587);
        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($to_email);
        $mail->Subject = $subject;
        $mail->MessageID = $messageId;
        $mail->isHTML(true);
        $mail->Body = render_email_body_with_tracking($body, $trackingToken, $unsubscribeToken);
        $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $body));
        foreach ($attachments as $attachment) {
            $attachmentPath = $attachment['path'] ?? $attachment['tmp_name'] ?? '';
            if (!empty($attachmentPath) && is_file($attachmentPath)) {
                $mail->addAttachment($attachmentPath, $attachment['name'] ?? basename($attachmentPath));
            }
        }
        $mail->send();
        $success = true;
        $providerMessageId = $mail->getLastMessageID();
        update_email_log_status($logId, [
            'status' => 'sent',
            'error_message' => '',
            'provider_message_id' => $providerMessageId
        ]);
    } catch (Exception $e) {
        $errorMsg = $e->getMessage();
        update_email_log_status($logId, [
            'status' => 'failed',
            'error_message' => $errorMsg
        ]);
    }

    return ['success' => $success, 'error' => $errorMsg, 'scheduled' => false, 'log_id' => $logId];
}
