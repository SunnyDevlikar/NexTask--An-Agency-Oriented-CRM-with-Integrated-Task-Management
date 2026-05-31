<?php
session_start();
require_once 'db.php';
require_once 'mail_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'user';
init_email_module_tables();

global $pdo, $conn, $db_type;
$message = '';
$error = '';
$accounts = get_email_provider_accounts($user_id, $role);
$default_mail_config = crm_default_mail_account_config();

$find_account = function($account_id) use ($accounts) {
    foreach ($accounts as $account) {
        if ((int)($account['id'] ?? 0) === (int)$account_id) {
            return $account;
        }
    }
    return null;
};

$can_manage_account = function($account) use ($user_id, $role) {
    if (!$account) {
        return false;
    }
    if ($role === 'superadmin') {
        return true;
    }
    return (int)($account['user_id'] ?? 0) === (int)$user_id;
};

$edit_account_id = isset($_GET['edit_account']) ? (int)$_GET['edit_account'] : 0;
$editing_account = $edit_account_id > 0 ? $find_account($edit_account_id) : null;
if ($editing_account && !$can_manage_account($editing_account)) {
    $editing_account = null;
    $edit_account_id = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_signature') {
            $name = trim((string)($_POST['name'] ?? ''));
            $html_content = trim((string)($_POST['html_content'] ?? ''));
            $is_default = !empty($_POST['is_default']) ? 1 : 0;
            if ($name === '' || $html_content === '') {
                throw new Exception('Signature name and content are required.');
            }
            if ($is_default) {
                if ($db_type === 'pdo') {
                    $pdo->prepare("UPDATE email_signatures SET is_default = 0 WHERE user_id = ?")->execute([$user_id]);
                } else {
                    $stmt = $conn->prepare("UPDATE email_signatures SET is_default = 0 WHERE user_id = ?");
                    if ($stmt) { $stmt->bind_param("i", $user_id); $stmt->execute(); }
                }
            }
            if ($db_type === 'pdo') {
                $stmt = $pdo->prepare("INSERT INTO email_signatures (user_id, name, html_content, is_default) VALUES (?, ?, ?, ?)");
                $stmt->execute([$user_id, $name, $html_content, $is_default]);
            } else {
                $stmt = $conn->prepare("INSERT INTO email_signatures (user_id, name, html_content, is_default) VALUES (?, ?, ?, ?)");
                if ($stmt) { $stmt->bind_param("issi", $user_id, $name, $html_content, $is_default); $stmt->execute(); }
            }
            $message = 'Signature saved successfully.';
        } elseif ($action === 'save_provider') {
            $provider_id = (int)($_POST['provider_id'] ?? 0);
            $existing_account = $provider_id > 0 ? $find_account($provider_id) : null;
            if ($provider_id > 0 && !$can_manage_account($existing_account)) {
                throw new Exception('You do not have permission to update this account.');
            }
            $account_name = trim((string)($_POST['account_name'] ?? ''));
            $email_address = trim((string)($_POST['email_address'] ?? $default_mail_config['email_address']));
            $from_name = trim((string)($_POST['from_name'] ?? 'Infinite Vision CRM'));
            $smtp_host = trim((string)($_POST['smtp_host'] ?? $default_mail_config['smtp_host']));
            $smtp_port = (int)($_POST['smtp_port'] ?? 587);
            $smtp_secure = trim((string)($_POST['smtp_secure'] ?? 'tls'));
            $smtp_username = trim((string)($_POST['smtp_username'] ?? $default_mail_config['smtp_username']));
            $smtp_password = trim((string)($_POST['smtp_password'] ?? ''));
            $imap_host = trim((string)($_POST['imap_host'] ?? $default_mail_config['imap_host']));
            $imap_port = (int)($_POST['imap_port'] ?? 993);
            $imap_secure = trim((string)($_POST['imap_secure'] ?? 'ssl'));
            $imap_username = trim((string)($_POST['imap_username'] ?? $default_mail_config['imap_username']));
            $imap_password = trim((string)($_POST['imap_password'] ?? ''));
            $sync_enabled = !empty($_POST['sync_enabled']) ? 1 : 0;
            $is_default = !empty($_POST['is_default']) ? 1 : 0;
            $is_shared = ($role !== 'user' && !empty($_POST['is_shared'])) ? 1 : 0;
            if ($account_name === '' || !filter_var($email_address, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Valid account name and email address are required.');
            }
            if ($is_default) {
                if ($db_type === 'pdo') {
                    if ($role === 'superadmin') {
                        $pdo->prepare("UPDATE email_provider_accounts SET is_default = 0")->execute();
                    } else {
                        $pdo->prepare("UPDATE email_provider_accounts SET is_default = 0 WHERE user_id = ?")->execute([$user_id]);
                    }
                } else {
                    if ($role === 'superadmin') {
                        $conn->query("UPDATE email_provider_accounts SET is_default = 0");
                    } else {
                        $stmt = $conn->prepare("UPDATE email_provider_accounts SET is_default = 0 WHERE user_id = ?");
                        if ($stmt) { $stmt->bind_param("i", $user_id); $stmt->execute(); }
                    }
                }
            }
            $secret = $smtp_password !== '' ? crm_encrypt_secret($smtp_password) : ($existing_account['smtp_secret_encrypted'] ?? '');
            $imap_secret = $imap_password !== '' ? crm_encrypt_secret($imap_password) : ($existing_account['imap_secret_encrypted'] ?? '');
            if ($db_type === 'pdo') {
                if ($provider_id > 0) {
                    $stmt = $pdo->prepare("UPDATE email_provider_accounts SET account_name = ?, email_address = ?, from_name = ?, smtp_host = ?, smtp_port = ?, smtp_secure = ?, smtp_username = ?, smtp_secret_encrypted = ?, imap_host = ?, imap_port = ?, imap_secure = ?, imap_username = ?, imap_secret_encrypted = ?, sync_enabled = ?, is_default = ?, is_shared = ?, status = 'active' WHERE id = ?");
                    $stmt->execute([$account_name, $email_address, $from_name, $smtp_host, $smtp_port, $smtp_secure, $smtp_username, $secret, $imap_host, $imap_port, $imap_secure, $imap_username, $imap_secret, $sync_enabled, $is_default, $is_shared, $provider_id]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO email_provider_accounts (user_id, account_name, provider, email_address, from_name, smtp_host, smtp_port, smtp_secure, smtp_username, smtp_secret_encrypted, imap_host, imap_port, imap_secure, imap_username, imap_secret_encrypted, sync_enabled, is_default, is_shared, status) VALUES (?, ?, 'smtp', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
                    $stmt->execute([$user_id, $account_name, $email_address, $from_name, $smtp_host, $smtp_port, $smtp_secure, $smtp_username, $secret, $imap_host, $imap_port, $imap_secure, $imap_username, $imap_secret, $sync_enabled, $is_default, $is_shared]);
                }
            } else {
                if ($provider_id > 0) {
                    $stmt = $conn->prepare("UPDATE email_provider_accounts SET account_name = ?, email_address = ?, from_name = ?, smtp_host = ?, smtp_port = ?, smtp_secure = ?, smtp_username = ?, smtp_secret_encrypted = ?, imap_host = ?, imap_port = ?, imap_secure = ?, imap_username = ?, imap_secret_encrypted = ?, sync_enabled = ?, is_default = ?, is_shared = ?, status = 'active' WHERE id = ?");
                    if ($stmt) { $stmt->bind_param("ssssissssisssiiii", $account_name, $email_address, $from_name, $smtp_host, $smtp_port, $smtp_secure, $smtp_username, $secret, $imap_host, $imap_port, $imap_secure, $imap_username, $imap_secret, $sync_enabled, $is_default, $is_shared, $provider_id); $stmt->execute(); }
                } else {
                    $stmt = $conn->prepare("INSERT INTO email_provider_accounts (user_id, account_name, provider, email_address, from_name, smtp_host, smtp_port, smtp_secure, smtp_username, smtp_secret_encrypted, imap_host, imap_port, imap_secure, imap_username, imap_secret_encrypted, sync_enabled, is_default, is_shared, status) VALUES (?, ?, 'smtp', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
                    if ($stmt) { $stmt->bind_param("issssissssisssiii", $user_id, $account_name, $email_address, $from_name, $smtp_host, $smtp_port, $smtp_secure, $smtp_username, $secret, $imap_host, $imap_port, $imap_secure, $imap_username, $imap_secret, $sync_enabled, $is_default, $is_shared); $stmt->execute(); }
                }
            }
            $message = $provider_id > 0 ? 'Provider account updated successfully.' : 'Provider account saved. SMTP and IMAP secrets stored encrypted.';
            $accounts = get_email_provider_accounts($user_id, $role);
            $editing_account = null;
            $edit_account_id = 0;
        } elseif ($action === 'delete_provider') {
            $provider_id = (int)($_POST['provider_id'] ?? 0);
            $existing_account = $provider_id > 0 ? $find_account($provider_id) : null;
            if (!$can_manage_account($existing_account)) {
                throw new Exception('You do not have permission to delete this account.');
            }
            if ($db_type === 'pdo') {
                $stmt = $pdo->prepare("DELETE FROM email_provider_accounts WHERE id = ?");
                $stmt->execute([$provider_id]);
            } else {
                $stmt = $conn->prepare("DELETE FROM email_provider_accounts WHERE id = ?");
                if ($stmt) { $stmt->bind_param("i", $provider_id); $stmt->execute(); }
            }
            $message = 'Provider account deleted successfully.';
            $accounts = get_email_provider_accounts($user_id, $role);
            $editing_account = null;
            $edit_account_id = 0;
        } elseif ($action === 'save_blacklist') {
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $reason = trim((string)($_POST['reason'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('Enter a valid email to blacklist.');
            }
            if ($db_type === 'pdo') {
                $stmt = $pdo->prepare("INSERT INTO email_blacklist (email, reason, scope, created_by) VALUES (?, ?, 'global', ?)");
                $stmt->execute([$email, $reason, $user_id]);
            } else {
                $stmt = $conn->prepare("INSERT INTO email_blacklist (email, reason, scope, created_by) VALUES (?, ?, 'global', ?)");
                if ($stmt) { $stmt->bind_param("ssi", $email, $reason, $user_id); $stmt->execute(); }
            }
            $message = 'Email added to blacklist.';
        } elseif ($action === 'test_provider_sync') {
            $account_id = (int)($_POST['account_id'] ?? 0);
            $allowed_accounts = get_email_provider_accounts($user_id, $role);
            $target_account = null;
            foreach ($allowed_accounts as $account) {
                if ((int)($account['id'] ?? 0) === $account_id) {
                    $target_account = $account;
                    break;
                }
            }
            if (!$target_account) {
                throw new Exception('Selected provider account was not found.');
            }
            if (empty($target_account['sync_enabled'])) {
                throw new Exception('Enable inbox sync on this account before testing.');
            }
            $result = crm_sync_imap_account($target_account, true);
            if (!empty($result['success'])) {
                $message = 'Inbox sync test completed. Imported ' . (int)($result['imported'] ?? 0) . ' email(s). ' . trim((string)($result['message'] ?? ''));
            } else {
                throw new Exception('Inbox sync test failed. ' . trim((string)($result['message'] ?? '')));
            }
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$signatures = get_email_signatures($user_id);
$accounts = get_email_provider_accounts($user_id, $role);
$find_account = function($account_id) use ($accounts) {
    foreach ($accounts as $account) {
        if ((int)($account['id'] ?? 0) === (int)$account_id) {
            return $account;
        }
    }
    return null;
};
if ($edit_account_id > 0) {
    $editing_account = $find_account($edit_account_id);
    if ($editing_account && !$can_manage_account($editing_account)) {
        $editing_account = null;
        $edit_account_id = 0;
    }
}
$blacklist = [];
try {
    if ($db_type === 'pdo') {
        $stmt = $pdo->query("SELECT * FROM email_blacklist ORDER BY created_at DESC");
        $blacklist = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } else {
        $res = $conn->query("SELECT * FROM email_blacklist ORDER BY created_at DESC");
        if ($res) while ($row = $res->fetch_assoc()) $blacklist[] = $row;
    }
} catch (Exception $e) {}
$back_url = 'email_logs.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Email Settings</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f8fafc; }
        .page-shell { padding: 32px 20px; }
    </style>
</head>
<body>
<?php
if ($role === 'superadmin') {
    include 'components/superadmin_sidebar.php';
} elseif ($role === 'admin') {
    include 'components/admin_sidebar.php';
}
?>
<div class="page-shell">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 class="mb-1">Email Settings</h3>
                <div class="text-muted">Provider accounts, signatures, blacklist, and unsubscribe-ready controls.</div>
            </div>
            <div class="d-flex gap-2">
                <a href="email_compose.php" class="btn btn-primary">Compose</a>
                <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-outline-secondary">Back</a>
            </div>
        </div>

        <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <div class="alert alert-info">
            <strong>Inbox setup:</strong> save the same mailbox you use for sending, fill IMAP host/username/password, enable inbox sync, then use <code>Test Inbox Sync</code> below or open <a href="email_inbox.php">Inbox</a> and click <code>Sync Inbox</code>.
        </div>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">
                        <h5 class="mb-3">Add Signature</h5>
                        <form method="post">
                            <input type="hidden" name="action" value="save_signature">
                            <div class="mb-3"><input type="text" name="name" class="form-control" placeholder="Signature name" required></div>
                            <div class="mb-3"><textarea name="html_content" class="form-control" rows="6" placeholder="HTML signature" required></textarea></div>
                            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="signatureDefault"><label class="form-check-label" for="signatureDefault">Default signature</label></div>
                            <button class="btn btn-primary" type="submit">Save Signature</button>
                        </form>
                    </div>
                </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="mb-3">Blacklist Email</h5>
                        <form method="post">
                            <input type="hidden" name="action" value="save_blacklist">
                            <div class="mb-3"><input type="email" name="email" class="form-control" placeholder="sensitive@example.com" required></div>
                            <div class="mb-3"><input type="text" name="reason" class="form-control" placeholder="Reason"></div>
                            <button class="btn btn-outline-danger" type="submit">Add to Blacklist</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="mb-3"><?php echo $editing_account ? 'Update Gmail / Mailbox Account' : 'Provider Account'; ?></h5>
                        <form method="post">
                            <input type="hidden" name="action" value="save_provider">
                            <input type="hidden" name="provider_id" value="<?php echo (int)($editing_account['id'] ?? 0); ?>">
                            <div class="mb-3"><input type="text" name="account_name" class="form-control" placeholder="Account name" value="<?php echo htmlspecialchars($editing_account['account_name'] ?? ''); ?>" required></div>
                            <div class="mb-3"><input type="email" name="email_address" class="form-control" placeholder="from@example.com" value="<?php echo htmlspecialchars($editing_account['email_address'] ?? $default_mail_config['email_address']); ?>" required></div>
                            <div class="mb-3"><input type="text" name="from_name" class="form-control" placeholder="From name" value="<?php echo htmlspecialchars($editing_account['from_name'] ?? 'Infinite Vision CRM'); ?>"></div>
                            <div class="mb-3"><input type="text" name="smtp_host" class="form-control" placeholder="smtp.gmail.com" value="<?php echo htmlspecialchars($editing_account['smtp_host'] ?? $default_mail_config['smtp_host']); ?>"></div>
                            <div class="row g-2 mb-3">
                                <div class="col-6"><input type="number" name="smtp_port" class="form-control" value="<?php echo (int)($editing_account['smtp_port'] ?? 587); ?>"></div>
                                <div class="col-6">
                                    <select name="smtp_secure" class="form-select">
                                        <option value="tls" <?php echo (($editing_account['smtp_secure'] ?? 'tls') === 'tls') ? 'selected' : ''; ?>>TLS</option>
                                        <option value="ssl" <?php echo (($editing_account['smtp_secure'] ?? '') === 'ssl') ? 'selected' : ''; ?>>SSL</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3"><input type="text" name="smtp_username" class="form-control" placeholder="SMTP username" value="<?php echo htmlspecialchars($editing_account['smtp_username'] ?? $default_mail_config['smtp_username']); ?>"></div>
                            <div class="mb-3"><input type="password" name="smtp_password" class="form-control" value="<?php echo $editing_account ? '' : htmlspecialchars(crm_decrypt_secret($default_mail_config['smtp_secret_encrypted'])); ?>" placeholder="<?php echo $editing_account ? 'Leave blank to keep existing SMTP password' : 'SMTP password / app password'; ?>"></div>
                            <div class="mb-3"><input type="text" name="imap_host" class="form-control" placeholder="imap.gmail.com / outlook.office365.com" value="<?php echo htmlspecialchars($editing_account['imap_host'] ?? $default_mail_config['imap_host']); ?>"></div>
                            <div class="row g-2 mb-3">
                                <div class="col-6"><input type="number" name="imap_port" class="form-control" value="<?php echo (int)($editing_account['imap_port'] ?? 993); ?>" placeholder="IMAP port"></div>
                                <div class="col-6">
                                    <select name="imap_secure" class="form-select">
                                        <option value="ssl" <?php echo (($editing_account['imap_secure'] ?? 'ssl') === 'ssl') ? 'selected' : ''; ?>>SSL</option>
                                        <option value="tls" <?php echo (($editing_account['imap_secure'] ?? '') === 'tls') ? 'selected' : ''; ?>>TLS</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3"><input type="text" name="imap_username" class="form-control" placeholder="IMAP username" value="<?php echo htmlspecialchars($editing_account['imap_username'] ?? $default_mail_config['imap_username']); ?>"></div>
                            <div class="mb-3"><input type="password" name="imap_password" class="form-control" value="<?php echo $editing_account ? '' : htmlspecialchars(crm_decrypt_secret($default_mail_config['imap_secret_encrypted'])); ?>" placeholder="<?php echo $editing_account ? 'Leave blank to keep existing IMAP password' : 'IMAP password / app password'; ?>"></div>
                            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="sync_enabled" value="1" id="syncEnabled" <?php echo !empty($editing_account['sync_enabled']) ? 'checked' : ''; ?>><label class="form-check-label" for="syncEnabled">Enable inbox sync</label></div>
                            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_default" value="1" id="defaultAccount" <?php echo !empty($editing_account['is_default']) ? 'checked' : ''; ?>><label class="form-check-label" for="defaultAccount">Default account</label></div>
                            <?php if ($role !== 'user'): ?>
                                <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="is_shared" value="1" id="sharedAccount" <?php echo !empty($editing_account['is_shared']) ? 'checked' : ''; ?>><label class="form-check-label" for="sharedAccount">Share with all users</label></div>
                            <?php endif; ?>
                            <div class="d-flex gap-2">
                                <button class="btn btn-primary" type="submit"><?php echo $editing_account ? 'Update Account' : 'Save Account'; ?></button>
                                <?php if ($editing_account): ?>
                                    <a href="email_settings.php" class="btn btn-outline-secondary">Cancel Edit</a>
                                <?php endif; ?>
                            </div>
                        </form>
                        <div class="small text-muted mt-3">For Gmail/Outlook IMAP sync, fill IMAP host, username, and an app password, then enable inbox sync.</div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">
                        <h5 class="mb-3">Saved Signatures</h5>
                        <?php if (empty($signatures)): ?>
                            <div class="text-muted">No signatures saved.</div>
                        <?php else: ?>
                            <?php foreach ($signatures as $signature): ?>
                                <div class="border rounded p-2 mb-2">
                                    <div class="fw-semibold"><?php echo htmlspecialchars($signature['name']); ?> <?php if (!empty($signature['is_default'])) echo '<span class="badge bg-primary ms-2">Default</span>'; ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">
                        <h5 class="mb-3">Connected Accounts</h5>
                        <?php if (empty($accounts)): ?>
                            <div class="text-muted">No provider accounts configured yet. Save one mailbox account first.</div>
                        <?php else: ?>
                            <?php foreach ($accounts as $account): ?>
                                <div class="border rounded p-2 mb-2">
                                    <div class="fw-semibold">
                                        <?php echo htmlspecialchars($account['account_name']); ?>
                                        <?php if (!empty($account['is_default'])): ?><span class="badge bg-primary ms-2">Default</span><?php endif; ?>
                                    </div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($account['email_address']); ?></div>
                                    <div class="small text-muted">SMTP user: <?php echo htmlspecialchars($account['smtp_username'] ?: 'Not set'); ?></div>
                                    <div class="small text-muted">IMAP host: <?php echo htmlspecialchars($account['imap_host'] ?: 'Not set'); ?></div>
                                    <div class="small text-muted">IMAP user: <?php echo htmlspecialchars($account['imap_username'] ?: 'Not set'); ?></div>
                                    <div class="small text-muted mb-2">IMAP sync: <?php echo !empty($account['sync_enabled']) ? 'Enabled' : 'Disabled'; ?></div>
                                    <form method="post" class="d-inline">
                                        <input type="hidden" name="action" value="test_provider_sync">
                                        <input type="hidden" name="account_id" value="<?php echo (int)$account['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-primary" <?php echo empty($account['sync_enabled']) ? 'disabled' : ''; ?>>
                                            Test Inbox Sync
                                        </button>
                                    </form>
                                    <a href="email_inbox.php" class="btn btn-sm btn-outline-secondary">Open Inbox</a>
                                    <?php if ($can_manage_account($account)): ?>
                                        <a href="email_settings.php?edit_account=<?php echo (int)$account['id']; ?>" class="btn btn-sm btn-outline-dark">Edit</a>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Delete this Gmail/mailbox account?');">
                                            <input type="hidden" name="action" value="delete_provider">
                                            <input type="hidden" name="provider_id" value="<?php echo (int)$account['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border ms-1">Shared account</span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="mb-3">Blacklisted Emails</h5>
                        <?php if (empty($blacklist)): ?>
                            <div class="text-muted">No blacklisted emails.</div>
                        <?php else: ?>
                            <?php foreach ($blacklist as $row): ?>
                                <div class="border rounded p-2 mb-2">
                                    <div class="fw-semibold"><?php echo htmlspecialchars($row['email']); ?></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($row['reason'] ?? ''); ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
