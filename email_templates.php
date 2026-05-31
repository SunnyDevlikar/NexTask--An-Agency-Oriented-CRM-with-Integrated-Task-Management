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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_template') {
            $name = trim((string)($_POST['name'] ?? ''));
            $category = trim((string)($_POST['category'] ?? 'general'));
            $subject = trim((string)($_POST['subject'] ?? ''));
            $body_html = trim((string)($_POST['body_html'] ?? ''));
            $is_shared = ($role !== 'user' && !empty($_POST['is_shared'])) ? 1 : 0;
            if ($name === '' || $subject === '' || $body_html === '') {
                throw new Exception('Name, subject, and body are required.');
            }
            if ($db_type === 'pdo') {
                $stmt = $pdo->prepare("INSERT INTO email_templates (user_id, name, category, subject, body_html, is_shared) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $name, $category, $subject, $body_html, $is_shared]);
            } else {
                $stmt = $conn->prepare("INSERT INTO email_templates (user_id, name, category, subject, body_html, is_shared) VALUES (?, ?, ?, ?, ?, ?)");
                if ($stmt) {
                    $stmt->bind_param("issssi", $user_id, $name, $category, $subject, $body_html, $is_shared);
                    $stmt->execute();
                }
            }
            $message = 'Template saved successfully.';
        } elseif ($action === 'delete_template') {
            $template_id = (int)($_POST['template_id'] ?? 0);
            if ($db_type === 'pdo') {
                $stmt = $pdo->prepare("DELETE FROM email_templates WHERE id = ? AND (user_id = ? OR ? <> 'user')");
                $stmt->execute([$template_id, $user_id, $role]);
            } else {
                $stmt = $conn->prepare("DELETE FROM email_templates WHERE id = ? AND (user_id = ? OR ? <> 'user')");
                if ($stmt) {
                    $stmt->bind_param("iis", $template_id, $user_id, $role);
                    $stmt->execute();
                }
            }
            $message = 'Template deleted.';
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$templates = get_email_templates($user_id, $role);
$back_url = $role === 'superadmin' ? 'superadmin_dashboard.php' : ($role === 'admin' ? 'dashboard_advanced.php' : 'user_dashboard.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Email Templates</title>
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
                <h3 class="mb-1">Email Templates</h3>
                <div class="text-muted">Reusable outreach, follow-ups, and meeting invites.</div>
            </div>
            <div class="d-flex gap-2">
                <a href="email_compose.php" class="btn btn-primary">Compose</a>
                <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-outline-secondary">Back</a>
            </div>
        </div>

        <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="mb-3">Create Template</h5>
                        <form method="post">
                            <input type="hidden" name="action" value="save_template">
                            <div class="mb-3">
                                <label class="form-label">Name</label>
                                <input type="text" name="name" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Category</label>
                                <input type="text" name="category" class="form-control" value="general">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Subject</label>
                                <input type="text" name="subject" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Body HTML</label>
                                <textarea name="body_html" class="form-control" rows="8" required></textarea>
                            </div>
                            <?php if ($role !== 'user'): ?>
                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" name="is_shared" value="1" id="isShared">
                                    <label class="form-check-label" for="isShared">Share with all users</label>
                                </div>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary">Save Template</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="mb-3">Available Templates</h5>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead><tr><th>Name</th><th>Category</th><th>Subject</th><th>Scope</th><th></th></tr></thead>
                                <tbody>
                                <?php if (empty($templates)): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-4">No templates saved yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($templates as $template): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($template['name']); ?></td>
                                            <td><?php echo htmlspecialchars($template['category']); ?></td>
                                            <td><?php echo htmlspecialchars($template['subject']); ?></td>
                                            <td><?php echo !empty($template['is_shared']) ? 'Shared' : 'Private'; ?></td>
                                            <td class="text-end">
                                                <form method="post" onsubmit="return confirm('Delete this template?');">
                                                    <input type="hidden" name="action" value="delete_template">
                                                    <input type="hidden" name="template_id" value="<?php echo (int)$template['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
