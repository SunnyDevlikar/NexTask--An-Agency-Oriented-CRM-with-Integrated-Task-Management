<?php
require_once 'db.php';
require_once 'mail_helper.php';

init_email_module_tables();
global $pdo, $conn, $db_type;
$accounts = [];

try {
    if ($db_type === 'pdo') {
        $stmt = $pdo->query("SELECT * FROM email_provider_accounts WHERE status = 'active' AND sync_enabled = 1");
        $accounts = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } else {
        $res = $conn->query("SELECT * FROM email_provider_accounts WHERE status = 'active' AND sync_enabled = 1");
        if ($res) while ($row = $res->fetch_assoc()) $accounts[] = $row;
    }
} catch (Exception $e) {}

$processed = 0;
$imported = 0;
$messages = [];

foreach ($accounts as $account) {
    $result = crm_sync_imap_account($account);
    $processed += (int)($result['processed'] ?? 0);
    $imported += (int)($result['imported'] ?? 0);
    $messages[] = ($account['account_name'] ?? 'Account') . ': ' . ($result['message'] ?? '');
}

echo "Accounts: " . count($accounts) . PHP_EOL;
echo "Processed: " . $processed . PHP_EOL;
echo "Imported: " . $imported . PHP_EOL;
echo implode(PHP_EOL, $messages) . PHP_EOL;
