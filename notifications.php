<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];
$username = $_SESSION['username'] ?? 'User';

$notifications = [];
try {
    if (isset($db_type) && $db_type === 'pdo') {
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
        $stmt->execute([$user_id]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $notifications[] = $row;
            }
        }
    }
} catch (Throwable $e) {
    $notifications = [];
}

$unread_count = 0;
foreach ($notifications as $notification) {
    if (empty($notification['is_read'])) {
        $unread_count++;
    }
}

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - Infinite Vision CRM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: #f5f7fb;
            color: #1f2937;
        }
        .main-shell {
            min-height: 100vh;
        }
        .main-content {
            padding: 2rem;
        }
        .role-sidebar {
            width: 250px;
            min-height: 100vh;
            background: #343a40;
            color: #fff;
            position: fixed;
            top: 0;
            left: 0;
            padding: 1rem 0;
            overflow-y: auto;
            z-index: 1020;
        }
        .role-sidebar .brand {
            padding: 1rem 1.5rem 1.5rem;
            font-size: 1.5rem;
            font-weight: 700;
        }
        .role-sidebar a {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: #adb5bd;
            text-decoration: none;
            padding: 0.85rem 1.5rem;
            border-left: 3px solid transparent;
        }
        .role-sidebar a:hover,
        .role-sidebar a.active {
            color: #fff;
            background: #495057;
            border-left-color: #0d6efd;
        }
        .with-sidebar {
            margin-left: 250px;
        }
        body.superadmin-logged-in .with-sidebar {
            margin-left: 0;
        }
        .page-card {
            border: 0;
            border-radius: 20px;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.08);
        }
        .notification-item {
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            background: #fff;
            padding: 1rem 1.1rem;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .notification-item:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
        }
        .notification-item.unread {
            border-color: #bfdbfe;
            background: #f8fbff;
        }
        .notification-meta {
            font-size: 0.85rem;
            color: #6b7280;
        }
        .notification-link {
            text-decoration: none;
        }
        .summary-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 0.85rem;
            border-radius: 999px;
            background: #eef2ff;
            color: #3730a3;
            font-weight: 600;
        }
        @media (max-width: 991px) {
            .role-sidebar {
                position: static;
                width: 100%;
                min-height: auto;
            }
            .with-sidebar {
                margin-left: 0;
            }
            .main-content {
                padding: 1rem;
            }
        }
    </style>
</head>
<body class="<?php echo $role === 'superadmin' ? 'superadmin-logged-in' : ''; ?>">
<?php if ($role === 'superadmin'): ?>
    <?php include 'components/superadmin_sidebar.php'; ?>
<?php else: ?>
    <nav class="role-sidebar">
        <div class="brand">Infinite Vision CRM</div>
        <?php if ($role === 'admin'): ?>
            <a href="dashboard_advanced.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="leads_advanced.php"><i class="fas fa-users"></i> Leads</a>
            <a href="task_manager.php"><i class="fas fa-tasks"></i> Tasks</a>
            <a href="campaign_manager.php"><i class="fas fa-bullhorn"></i> Campaigns</a>
            <a href="personal_notes.php"><i class="fas fa-sticky-note"></i> My Notes</a>
            <a href="lead_marks.php"><i class="fas fa-bookmark"></i> Lead Marks</a>
            <a href="email_logs.php"><i class="fas fa-envelope"></i> Emails</a>
            <a href="notifications.php" class="active"><i class="fas fa-bell"></i> Notifications</a>
        <?php else: ?>
            <a href="user_dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
            <a href="leads_user.php"><i class="fas fa-list"></i> My Leads</a>
            <a href="task_manager.php"><i class="fas fa-tasks"></i> Tasks</a>
            <a href="personal_notes.php"><i class="fas fa-sticky-note"></i> Notes</a>
            <a href="lead_marks.php"><i class="fas fa-bookmark"></i> Lead Marks</a>
            <a href="email_logs.php"><i class="fas fa-envelope"></i> Emails</a>
            <a href="notifications.php" class="active"><i class="fas fa-bell"></i> Notifications</a>
        <?php endif; ?>
        <a href="logout.php" class="text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </nav>
<?php endif; ?>

<div class="with-sidebar">
    <div class="main-content">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h1 class="h2 mb-1">Notifications</h1>
                <div class="text-muted">All recent updates for <?php echo htmlspecialchars($username); ?></div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="summary-pill"><i class="fas fa-bell"></i> <?php echo (int)$unread_count; ?> unread</span>
                <button type="button" class="btn btn-outline-primary" onclick="markAllRead(event)">
                    <i class="fas fa-check-double me-2"></i>Mark All Read
                </button>
            </div>
        </div>

        <div class="card page-card">
            <div class="card-body p-4">
                <div id="notificationList" class="d-grid gap-3">
                    <?php if (empty($notifications)): ?>
                        <div class="text-center py-5 text-muted">
                            <i class="fas fa-bell-slash fa-2x mb-3"></i>
                            <div>No notifications found.</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($notifications as $notification): ?>
                            <?php $link = !empty($notification['link']) ? $notification['link'] : '#'; ?>
                            <div class="notification-item <?php echo empty($notification['is_read']) ? 'unread' : ''; ?>" data-id="<?php echo (int)$notification['id']; ?>">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                                    <div class="flex-grow-1">
                                        <div class="d-flex align-items-center gap-2 mb-2">
                                            <strong><?php echo htmlspecialchars($notification['title'] ?? 'Notification'); ?></strong>
                                            <?php if (empty($notification['is_read'])): ?>
                                                <span class="badge bg-primary-subtle text-primary">Unread</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="mb-2 text-dark"><?php echo htmlspecialchars($notification['message'] ?? ''); ?></div>
                                        <div class="notification-meta"><?php echo htmlspecialchars($notification['created_at'] ?? ''); ?></div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <?php if (!empty($notification['link'])): ?>
                                            <a class="btn btn-sm btn-primary notification-link" href="<?php echo htmlspecialchars($link); ?>" onclick="markRead(<?php echo (int)$notification['id']; ?>, event, '<?php echo htmlspecialchars($link, ENT_QUOTES); ?>')">
                                                Open
                                            </a>
                                        <?php endif; ?>
                                        <?php if (empty($notification['is_read'])): ?>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="markRead(<?php echo (int)$notification['id']; ?>, event)">
                                                Mark Read
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function markRead(id, event, link) {
        if (event) {
            event.preventDefault();
        }
        fetch('ajax_notifications.php?action=mark_read', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=' + encodeURIComponent(id)
        }).then(() => {
            const item = document.querySelector('.notification-item[data-id="' + id + '"]');
            if (item) {
                item.classList.remove('unread');
                const badge = item.querySelector('.badge');
                if (badge) badge.remove();
                const btn = item.querySelector('.btn-outline-secondary');
                if (btn) btn.remove();
            }
            if (link) {
                window.location.href = link;
            } else {
                window.location.reload();
            }
        });
    }

    function markAllRead(event) {
        if (event) {
            event.preventDefault();
        }
        fetch('ajax_notifications.php?action=mark_read', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'id=0'
        }).then(() => window.location.reload());
    }
</script>
</body>
</html>
