<?php
session_start();
require_once 'db.php';
require_once 'mail_helper.php';
init_email_module_tables();

$token = trim((string)($_GET['token'] ?? ''));
$success = false;
$email = '';
$lead_id = null;
$user_id = null;

if ($token !== '') {
    global $pdo, $conn, $db_type;
    try {
        if ($db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT id, to_email, lead_id, user_id FROM email_logs WHERE unsubscribe_token = ? LIMIT 1");
            $stmt->execute([$token]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $email = strtolower(trim((string)$row['to_email']));
                $lead_id = $row['lead_id'] ?: null;
                $user_id = $row['user_id'] ?: null;
                $ins = $pdo->prepare("INSERT INTO email_unsubscribes (email, lead_id, user_id, reason) VALUES (?, ?, ?, 'Clicked unsubscribe link')");
                $ins->execute([$email, $lead_id, $user_id]);
                $success = true;
            }
        } else {
            $stmt = $conn->prepare("SELECT id, to_email, lead_id, user_id FROM email_logs WHERE unsubscribe_token = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $token);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res ? $res->fetch_assoc() : null;
                if ($row) {
                    $email = strtolower(trim((string)$row['to_email']));
                    $lead_id = $row['lead_id'] ?: null;
                    $user_id = $row['user_id'] ?: null;
                    $ins = $conn->prepare("INSERT INTO email_unsubscribes (email, lead_id, user_id, reason) VALUES (?, ?, ?, 'Clicked unsubscribe link')");
                    if ($ins) {
                        $ins->bind_param("sii", $email, $lead_id, $user_id);
                        $ins->execute();
                    }
                    $success = true;
                }
            }
        }
    } catch (Exception $e) {}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Unsubscribe</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container py-5">
        <div class="card shadow-sm border-0 mx-auto" style="max-width: 640px;">
            <div class="card-body p-4 text-center">
                <h2 class="mb-3"><?php echo $success ? 'Unsubscribed' : 'Unable to Unsubscribe'; ?></h2>
                <p class="text-muted mb-0">
                    <?php echo $success ? 'The email address ' . htmlspecialchars($email) . ' has been unsubscribed from future CRM bulk mailings.' : 'The unsubscribe link is invalid or has already been processed.'; ?>
                </p>
            </div>
        </div>
    </div>
</body>
</html>
