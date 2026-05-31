# CRM-Final Codebase Index
_Last updated: 2026-04-24_

This index reflects the current repository state in `/Applications/XAMPP/xamppfiles/htdocs/CRMF/CRM-Final`.

## Snapshot

- Root app: `CRM-Final/`
- Total files: 571
- PHP files: 239
- Main stack: PHP, MySQL, XAMPP, bundled PHPMailer, SimpleXLSX
- Architecture style: mostly procedural PHP with shared helpers concentrated in `db.php`

## Start Here

Read these files first if you need a fast mental model of the system:

1. `db.php`
2. `login.php`
3. `user_dashboard.php`
4. `dashboard_advanced.php`
5. `superadmin_dashboard.php`
6. `leads_advanced.php`
7. `lead_actions.php`
8. `campaign_manager.php`
9. `task_manager.php`
10. `mail_helper.php`

## Core Runtime Model

### Shared backend

- `db.php`
  Central bootstrap and business-logic file.
  Current confirmed responsibilities include:
  - database connection bootstrap with PDO-first, mysqli fallback
  - auth helpers such as `authenticateUser(...)`
  - role guards via `require_role(...)`
  - lead retrieval and creation via `getLeads(...)` and `addLead(...)`
  - dashboard stats helpers such as `getDashboardStats(...)`
  - campaign-assignment helpers such as `getCampaignIdsAssignedToUser(...)`
  - runtime schema checks such as `ensureNotificationsSchema()`, `ensureLeadStatusSchema()`, and `ensureLeadCampaignsTable()`

### Session and routing

- `login.php`
  Auth entry point. Supports username or email login and redirects by role:
  - `user` -> `user_dashboard.php`
  - `admin` -> `dashboard_advanced.php`
  - all other accepted roles -> `superadmin_dashboard.php`
- `logout.php`
  Session teardown.
- `index.php`
  Public-facing landing/contact page.
- `submit-lead.php`
  Public lead intake handler.
- `thank-you.php`
  Public post-submit success page.

## Role-Based Pages

### User-facing

- `user_dashboard.php`
- `leads_user.php`
- `reports_hub.php`
- `lead_analysis_report.php`
- `sales_collections_report.php`
- `pending_dues_report.php`

### Admin-facing

- `dashboard_advanced.php`
- `admin_overall_dashboard.php`
- `leads_advanced.php`
- `campaign_manager.php`
- `campaign_edit.php`
- `task_manager.php`
- `task_view.php`
- `import_leads.php`
- `export.php`
- `monthly_collections_report.php`
- `user_activity_reports.php`

### Superadmin-facing

- `superadmin_dashboard.php`
- `admin_actions.php`
- `settings_actions.php`
- `system_settings.php`
- `daily_activity_log.php`
- `tools/import_from_dir.php`

## Feature Modules

### Lead management

- `leads_advanced.php`
- `leads_user.php`
- `leads_new.php`
- `lead_actions.php`
- `lead_marks.php`
- `mark_actions.php`
- `note_actions.php`
- `personal_notes.php`
- `import_leads.php`
- `export.php`

### Campaigns and imports

- `campaign_manager.php`
- `campaign_edit.php`
- `campaign_actions.php`
- `campaign_import_upload.php`
- `campaign_import_mapping.php`
- `campaign_import_process.php`
- `ajax_campaign_fields.php`
- `ajax_campaign_leads.php`
- `campaign_schema.sql`
- `campaign_lead_assignment.sql`

### Tasks

- `task_manager.php`
- `task_view.php`
- `task_actions.php`
- `Task.php`
- `task_manager_schema.sql`

### Email and messaging

- `mail_helper.php`
- `email_inbox.php`
- `email_compose.php`
- `email_logs.php`
- `email_templates.php`
- `email_settings.php`
- `email_actions.php`
- `email_sync.php`
- `cron_email_sync.php`
- `cron_email_queue.php`
- `ajax_email_timeline.php`
- `email_track_open.php`
- `email_track_click.php`
- `email_module_schema.sql`
- `unsubscribe.php`

### Reports and analytics

- `reports_hub.php`
- `analytics_dashboard.php`
- `lead_analysis_report.php`
- `daily_activity_log.php`
- `user_activity_reports.php`
- `action_planner.php`
- `sales_collections_report.php`
- `pending_dues_report.php`
- `monthly_collections_report.php`
- `collections_reporting.php`
- `collections_actions.php`
- `notifications.php`
- `ajax_notifications.php`
- `ajax_communication_stats.php`

### Admin and settings

- `admin_actions.php`
- `settings_actions.php`
- `system_settings.php`
- `setup.php`
- `schema_update.php`
- `migrate.php`
- `update_passwords.php`
- `set_meta_credentials.php`
- `set_lead_key.php`

## API and AJAX Surface

### `api/`

- `api/receive_lead.php`
- `api/meta_webhook.php`
- `api/get_user_leads.php`
- `api/dashboard_stats.php`
- `api/file.php`

### `ajax/`

- `ajax/admin_dashboard_stats.php`
- `ajax/superadmin_dashboard_stats.php`
- `ajax/bulk_update_leads.php`
- `ajax/bulk_delete_leads.php`
- `ajax_campaign_fields.php`
- `ajax_campaign_leads.php`
- `ajax_email_timeline.php`
- `ajax_notifications.php`
- `ajax_communication_stats.php`

## Shared UI Pieces

- `components/admin_sidebar.php`
- `components/superadmin_sidebar.php`
- `components/rbac_reports_sidebar.php`
- `components/import_modal.php`

## Database and Schema Files

- `database_schema.sql`
- `db.sql`
- `new_lead_management_schema.sql`
- `lead_management_redesign.sql`
- `campaign_schema.sql`
- `campaign_lead_assignment.sql`
- `task_manager_schema.sql`
- `email_module_schema.sql`
- `migrate.php`
- `schema_update.php`
- `setup.php`

## Utilities and Diagnostics

### Tests and debug scripts

- `test_db.php`
- `test_auth.php`
- `test_user.php`
- `test_mail.php`
- `test_analytics.php`
- `test_all_functionality.php`
- `cpanel_debug.php`
- `list_all_users.php`

### Tools

- `tools/import_from_dir.php`
- `tools/check_user_visibility.php`
- `tools/check_lead_visibility.php`
- `tools/list_users.php`
- `tools/show_imported_leads.php`

### One-off maintenance scripts

- `fix_lead_assignments.php`
- `fix_source_enum.php`
- `update_passwords.php`

## Bundled Libraries and Runtime Directories

- `lib/SimpleXLSX.php`
- `PHPMailer-master/`
- `vendor/`
- `uploads/`
- `uploads/imports/`
- `uploads/email_attachments/`

## Confirmed Role Guard Map

These pages currently call `require_role(...)` directly.

### Superadmin only

- `superadmin_dashboard.php`
- `admin_actions.php`
- `settings_actions.php`
- `daily_activity_log.php`
- `system_settings.php`
- `tools/import_from_dir.php`

### Admin or superadmin

- `campaign_manager.php`
- `campaign_edit.php`
- `campaign_import_upload.php`
- `campaign_import_mapping.php`
- `campaign_import_process.php`
- `import_leads.php`
- `export.php`
- `monthly_collections_report.php`
- `user_activity_reports.php`

### User, admin, or superadmin

- `reports_hub.php`
- `lead_analysis_report.php`
- `sales_collections_report.php`
- `pending_dues_report.php`

### Admin only

- `dashboard_advanced.php`
- `admin_overall_dashboard.php`

## Code Hotspots

These files carry most of the cross-module logic or coupling:

- `db.php`
- `mail_helper.php`
- `lead_actions.php`
- `campaign_actions.php`
- `task_actions.php`
- `email_actions.php`
- `collections_reporting.php`

## Practical Navigation Notes

- The application is mostly page-oriented PHP with HTML, SQL access, and request handling mixed together in many files.
- `db.php` is the dominant shared dependency and the best place to understand the data model and permission assumptions.
- Older docs still mention `CRM2/`; the active project root in this checkout is `CRM-Final/`.
- The repo contains many implementation-summary markdown files. Use them as hints, but treat source files as the authoritative record.

## Existing Documentation Worth Reading

- `README.md`
- `DOCUMENTATION_INDEX.md`
- `TECHNICAL_GUIDE.md`
- `TESTING_GUIDE.md`
- `PROJECT_COMPLETION_REPORT.md`
- `TASK_MANAGER_INDEX.md`
- `API_LEAD_INTEGRATION.md`
- `META_INTEGRATION.md`
