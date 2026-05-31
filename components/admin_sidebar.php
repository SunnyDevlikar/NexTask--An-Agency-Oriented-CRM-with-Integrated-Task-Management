<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') return;

$current_page = basename($_SERVER['PHP_SELF'] ?? 'dashboard_advanced.php');
$is_dashboard_group = in_array($current_page, ['dashboard_advanced.php', 'admin_overall_dashboard.php'], true);
?>
<style>
    :root {
        --admin-sidebar-width: 260px;
        --admin-sidebar-bg: #111827;
        --admin-sidebar-muted: #9ca3af;
        --admin-sidebar-active: #ffffff;
        --admin-sidebar-border: rgba(255,255,255,0.08);
        --admin-sidebar-highlight: #2563eb;
    }

    body.admin-logged-in {
        padding-left: var(--admin-sidebar-width) !important;
    }

    #adminSidebar {
        position: fixed;
        top: 0;
        left: 0;
        width: var(--admin-sidebar-width);
        height: 100vh;
        background: linear-gradient(180deg, #111827 0%, #1f2937 100%);
        color: #fff;
        z-index: 1030;
        overflow-y: auto;
        border-right: 1px solid var(--admin-sidebar-border);
    }

    #adminSidebar .sidebar-header {
        padding: 1.5rem;
        border-bottom: 1px solid var(--admin-sidebar-border);
    }

    #adminSidebar .brand {
        color: #fff;
        font-size: 1.35rem;
        font-weight: 700;
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 0.65rem;
    }

    #adminSidebar .nav-section-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #6b7280;
        padding: 1rem 1.5rem 0.5rem;
        font-weight: 700;
    }

    #adminSidebar .nav-link {
        color: var(--admin-sidebar-muted);
        display: flex;
        align-items: center;
        gap: 0.85rem;
        padding: 0.85rem 1.5rem;
        border-left: 3px solid transparent;
        text-decoration: none;
        transition: all 0.2s ease;
    }

    #adminSidebar .nav-link:hover,
    #adminSidebar .nav-link.active {
        color: var(--admin-sidebar-active);
        background: rgba(255,255,255,0.06);
        border-left-color: var(--admin-sidebar-highlight);
    }

    #adminSidebar .nav-link i {
        width: 18px;
        text-align: center;
    }

    @media (max-width: 992px) {
        #adminSidebar {
            transform: translateX(-100%);
        }
        body.admin-logged-in {
            padding-left: 0 !important;
        }
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.body.classList.add('admin-logged-in');
    });
</script>

<nav id="adminSidebar">
    <div class="sidebar-header">
        <a href="dashboard_advanced.php" class="brand">
            <i class="fas fa-layer-group text-primary"></i>
            <span>CRM PRO</span>
        </a>
    </div>
    <div class="nav flex-column pb-4">
        <div class="nav-section-label">Dashboards</div>
        <a class="nav-link <?php echo $current_page === 'dashboard_advanced.php' ? 'active' : ''; ?>" href="dashboard_advanced.php">
            <i class="fas fa-chart-pie"></i>
            <span>Assigned Dashboard</span>
        </a>
        <a class="nav-link <?php echo $current_page === 'admin_overall_dashboard.php' ? 'active' : ''; ?>" href="admin_overall_dashboard.php">
            <i class="fas fa-globe"></i>
            <span>Overall Dashboard</span>
        </a>

        <div class="nav-section-label">Work</div>
        <a class="nav-link <?php echo in_array($current_page, ['leads_advanced.php'], true) ? 'active' : ''; ?>" href="leads_advanced.php">
            <i class="fas fa-users"></i>
            <span>Lead Management</span>
        </a>
        <a class="nav-link <?php echo in_array($current_page, ['campaign_manager.php', 'campaign_edit.php'], true) ? 'active' : ''; ?>" href="campaign_manager.php">
            <i class="fas fa-bullhorn"></i>
            <span>Campaigns</span>
        </a>
        <a class="nav-link <?php echo in_array($current_page, ['task_manager.php', 'task_view.php'], true) ? 'active' : ''; ?>" href="task_manager.php">
            <i class="fas fa-tasks"></i>
            <span>Tasks</span>
        </a>
        <a class="nav-link <?php echo $current_page === 'reports_hub.php' ? 'active' : ''; ?>" href="reports_hub.php">
            <i class="fas fa-folder-open"></i>
            <span>Reports</span>
        </a>

        <div class="nav-section-label">Personal</div>
        <a class="nav-link <?php echo $current_page === 'personal_notes.php' ? 'active' : ''; ?>" href="personal_notes.php">
            <i class="fas fa-sticky-note"></i>
            <span>My Notes</span>
        </a>
        <a class="nav-link <?php echo $current_page === 'lead_marks.php' ? 'active' : ''; ?>" href="lead_marks.php">
            <i class="fas fa-bookmark"></i>
            <span>Lead Marks</span>
        </a>
        <a class="nav-link <?php echo in_array($current_page, ['email_logs.php', 'email_inbox.php', 'email_compose.php', 'email_templates.php', 'email_settings.php'], true) ? 'active' : ''; ?>" href="email_logs.php">
            <i class="fas fa-envelope"></i>
            <span>Emails</span>
        </a>
        <a class="nav-link <?php echo $current_page === 'notifications.php' ? 'active' : ''; ?>" href="notifications.php">
            <i class="fas fa-bell"></i>
            <span>Notifications</span>
        </a>
        <a class="nav-link text-danger" href="logout.php">
            <i class="fas fa-sign-out-alt"></i>
            <span>Logout</span>
        </a>
    </div>
</nav>
