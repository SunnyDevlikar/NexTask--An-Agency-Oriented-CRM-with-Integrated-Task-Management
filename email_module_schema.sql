CREATE TABLE IF NOT EXISTS email_provider_accounts (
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
);

CREATE TABLE IF NOT EXISTS email_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    category VARCHAR(80) DEFAULT 'general',
    subject VARCHAR(255) NOT NULL,
    body_html LONGTEXT NOT NULL,
    is_shared TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS email_signatures (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    html_content LONGTEXT NOT NULL,
    is_default TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS email_logs (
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
);

CREATE TABLE IF NOT EXISTS email_tracking_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email_log_id INT NOT NULL,
    event_type VARCHAR(40) NOT NULL,
    event_value TEXT,
    ip_address VARCHAR(64) DEFAULT NULL,
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS email_scheduled_queue (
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
);

CREATE TABLE IF NOT EXISTS email_unsubscribes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    lead_id INT DEFAULT NULL,
    user_id INT DEFAULT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS email_blacklist (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    scope VARCHAR(40) DEFAULT 'global',
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS email_sequences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT,
    trigger_type VARCHAR(60) DEFAULT 'manual',
    stop_on_reply TINYINT(1) DEFAULT 1,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS email_sequence_steps (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sequence_id INT NOT NULL,
    step_order INT NOT NULL,
    delay_days INT DEFAULT 0,
    subject VARCHAR(255) NOT NULL,
    body_html LONGTEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS email_sequence_enrollments (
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
);
