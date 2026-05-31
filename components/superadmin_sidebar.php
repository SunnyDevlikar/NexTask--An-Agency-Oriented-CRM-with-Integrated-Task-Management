<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'superadmin') return;

$current_page = basename($_SERVER['PHP_SELF']);
?>
<style>
    #sidebar {
        position: fixed;
        top: 0;
        left: 0;
        height: 100vh;
        width: 250px;
        background-color: #343a40;
        padding-top: 1rem;
        transition: all 0.3s;
        z-index: 1030;
        overflow-y: auto;
    }
    #sidebar .sidebar-header {
        text-align: center;
        padding: 1rem 0;
    }
    #sidebar .nav-link {
        color: #adb5bd;
        font-size: 1rem;
        padding: 0.75rem 1.5rem;
        border-left: 3px solid transparent;
        display: flex;
        align-items: center;
    }
    #sidebar .nav-link:hover, #sidebar .nav-link.active {
        color: #fff;
        background-color: #495057;
        border-left-color: #0d6efd;
    }
    #sidebar .nav-link i {
        width: 25px;
        margin-right: 10px;
        text-align: center;
    }
    /* Automatically pad the body so content isn't hidden under the fixed sidebar */
    body.superadmin-logged-in {
        padding-left: 250px !important;
    }
    @media (max-width: 768px) {
        #sidebar {
            transform: translateX(-100%);
        }
        body.superadmin-logged-in {
            padding-left: 0 !important;
        }
    }
    
    /* Overrides for specific pages to prevent double navigation bars */
    body.superadmin-logged-in .navbar-custom,
    body.superadmin-logged-in .top-navbar {
        display: none !important; 
    }
</style>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        document.body.classList.add('superadmin-logged-in');
    });
</script>

<nav id="sidebar">
    <div class="sidebar-header py-4">
        <h4 class="text-white m-0">CRM PRO</h4>
    </div>
    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'superadmin_dashboard.php' ? 'active' : ''; ?>" href="superadmin_dashboard.php">
                <i class="fa fa-tachometer-alt"></i> Dashboard
            </a>
        </li>
        <!-- <li class="nav-item">
            <a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#importLeadsModal">
                <i class="fa fa-file-import"></i> Import Leads
            </a>
        </li> -->
        <li class="nav-item">
            <a class="nav-link <?php echo in_array($current_page, ['leads_advanced.php', 'leads_new.php']) ? 'active' : ''; ?>" href="leads_advanced.php">
                <i class="fa fa-users"></i> Lead Management
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'analytics_dashboard.php' ? 'active' : ''; ?>" href="analytics_dashboard.php">
                <i class="fa fa-chart-line"></i> Leads Analytics
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'lead_analysis_report.php' ? 'active' : ''; ?>" href="lead_analysis_report.php">
                <i class="fa fa-file-invoice"></i> Analysis Report
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'daily_activity_log.php' ? 'active' : ''; ?>" href="daily_activity_log.php">
                <i class="fa fa-list-alt"></i> Daily Activity
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo in_array($current_page, ['task_manager.php', 'task_view.php']) ? 'active' : ''; ?>" href="task_manager.php">
                <i class="fa fa-tasks"></i> Task Manager
            </a>
        </li>
        <?php if ($current_page == 'superadmin_dashboard.php'): ?>
        <li class="nav-item">
            <a class="nav-link" href="#admins">
                <i class="fa fa-user-shield"></i> Admin Management
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="#users">
                <i class="fa fa-user-cog"></i> User Management
            </a>
        </li>
        <?php endif; ?>
        <li class="nav-item">
            <a class="nav-link <?php echo in_array($current_page, ['campaign_manager.php', 'campaign_edit.php']) ? 'active' : ''; ?>" href="campaign_manager.php">
                <i class="fa fa-bullhorn"></i> Campaign Manager
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'lead_marks.php' ? 'active' : ''; ?>" href="lead_marks.php">
                <i class="fas fa-bookmark"></i> Lead Marks
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'sales_collections_report.php' ? 'active' : ''; ?>" href="sales_collections_report.php">
                <i class="fas fa-money-check-dollar"></i> My Sales & Collections
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'pending_dues_report.php' ? 'active' : ''; ?>" href="pending_dues_report.php">
                <i class="fas fa-triangle-exclamation"></i> My Pending Dues
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'monthly_collections_report.php' ? 'active' : ''; ?>" href="monthly_collections_report.php">
                <i class="fas fa-chart-column"></i> Team Monthly Collections
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'user_activity_reports.php' ? 'active' : ''; ?>" href="user_activity_reports.php">
                <i class="fas fa-user-clock"></i> User Activity Reports
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $current_page == 'system_settings.php' ? 'active' : ''; ?>" href="system_settings.php">
                <i class="fas fa-sliders"></i> System Settings
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" href="superadmin_dashboard.php#users">
                <i class="fas fa-users-gear"></i> Global User Management
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo in_array($current_page, ['email_logs.php', 'email_inbox.php', 'email_compose.php', 'email_templates.php', 'email_settings.php']) ? 'active' : ''; ?>" href="email_logs.php">
                <i class="fas fa-envelope"></i> Emails
            </a>
        </li>
        <li class="nav-item mt-2">
            <a class="nav-link <?php echo $current_page == 'notifications.php' ? 'active' : ''; ?>" href="notifications.php">
                <i class="fas fa-bell"></i> Notifications
            </a>
        </li>
        <li class="nav-item mt-3">
            <a class="nav-link text-danger" href="logout.php">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </li>
    </ul>
</nav>

<?php 
if (!defined('IMPORT_MODAL_INCLUDED')) {
    define('IMPORT_MODAL_INCLUDED', true);
    @include_once 'components/import_modal.php'; 
}
?>
