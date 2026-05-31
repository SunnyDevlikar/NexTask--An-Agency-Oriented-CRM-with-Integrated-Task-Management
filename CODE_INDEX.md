# CRM-Final Code Index
_Last updated: 2026-04-03_

This index is based on the current repository state in `/Applications/XAMPP/xamppfiles/htdocs/CRMF/CRM-Final`.

## 1. Overview

This is a PHP/MySQL CRM application organized around a shared procedural data layer in `db.php` and several feature modules:

- Authentication and role-based routing
- Lead capture and lead management
- Admin and superadmin dashboards
- Campaign management and lead import
- Task management
- Email inbox/compose/tracking/sync
- Reports, analytics, and collections
- AJAX and API endpoints
- SQL schema and migration scripts

Important correction: older docs in this repo claim `db.php` is missing. That is incorrect for the current checkout. `db.php` exists and is the central dependency across most of the app.

## 2. Core Architecture

### Shared backend
- `db.php`
  Central bootstrap and data layer. Opens the database connection, defines role guards, and contains most business logic:
  - auth helpers
  - lead CRUD and lead assignment
  - campaign CRUD and campaign-user assignment
  - task CRUD and reminders
  - notifications
  - dashboard stats
  - settings
  - activity logging

### Shared email backend
- `mail_helper.php`
  Email module support:
  - provider account config
  - template/signature access
  - inbound sync helpers
  - queue/send helpers
  - open/click tracking support

### Shared reporting backend
- `collections_reporting.php`
  Collections and revenue reporting queries and write helpers.

## 3. Main Entry Points

### Public-facing
- `index.php` - marketing/contact landing page
- `submit-lead.php` - public lead submission handler
- `thank-you.php` - public submission success page
- `unsubscribe.php` - email unsubscribe endpoint/page

### Authentication
- `login.php` - login form and session bootstrap
- `logout.php` - logout
- `forgot_password.php` - password reset request flow
- `reset_password.php` - password reset completion flow

### Role dashboards
- `user_dashboard.php` - user dashboard
- `dashboard_advanced.php` - admin dashboard
- `admin_overall_dashboard.php` - admin overview dashboard
- `superadmin_dashboard.php` - superadmin control panel

## 4. Lead Management

- `leads_advanced.php` - main lead management UI
- `leads_user.php` - user-oriented lead view wrapper
- `leads_new.php` - alternate lead UI
- `lead_actions.php` - lead actions and notifications
- `lead_marks.php` - lead marking UI
- `mark_actions.php` - mark persistence and visibility logic
- `note_actions.php` - personal/shared note actions
- `import_leads.php` - generic lead import page
- `export.php` - lead export
- `fix_lead_assignments.php` - lead assignment repair utility
- `fix_source_enum.php` - source enum repair utility

## 5. Campaign Module

- `campaign_manager.php` - campaign list and management page
- `campaign_edit.php` - campaign edit page, fields, assignments, targets
- `campaign_actions.php` - campaign write operations
- `campaign_import_upload.php` - import upload step
- `campaign_import_mapping.php` - import field mapping step
- `campaign_import_process.php` - import execution step
- `ajax_campaign_fields.php` - campaign field metadata
- `ajax_campaign_leads.php` - campaign lead lookup

## 6. Task Module

- `task_manager.php` - task board/list page
- `task_view.php` - task detail view
- `task_actions.php` - task create/update/comment/reminder actions
- `Task.php` - task-related domain file

## 7. Email Module

- `email_inbox.php` - inbox UI
- `email_compose.php` - compose/send UI
- `email_logs.php` - email activity log UI
- `email_templates.php` - email templates management
- `email_settings.php` - email providers, signatures, settings
- `email_actions.php` - email AJAX/form actions
- `email_sync.php` - user-initiated sync
- `cron_email_sync.php` - background inbox sync
- `cron_email_queue.php` - scheduled queue processor
- `ajax_email_timeline.php` - lead email timeline endpoint
- `email_track_open.php` - open tracking pixel endpoint
- `email_track_click.php` - click tracking redirect endpoint

## 8. Reports, Analytics, and Operations

- `analytics_dashboard.php` - analytics dashboard
- `lead_analysis_report.php` - lead analysis report
- `reports_hub.php` - central reports navigation
- `daily_activity_log.php` - activity log report
- `user_activity_reports.php` - user activity reporting
- `action_planner.php` - action planning dashboard
- `sales_collections_report.php` - collections reporting
- `pending_dues_report.php` - pending dues report
- `monthly_collections_report.php` - monthly collections report
- `collections_actions.php` - collections write actions
- `notifications.php` - notifications UI
- `ajax_notifications.php` - notifications endpoint
- `ajax_communication_stats.php` - communication counters endpoint

## 9. Admin and Settings

- `admin_actions.php` - admin/user management actions
- `settings_actions.php` - superadmin settings save handler
- `system_settings.php` - settings/reporting page
- `set_meta_credentials.php` - Meta API credential setup
- `set_lead_key.php` - lead API key setup
- `setup.php` - initial environment/setup page
- `schema_update.php` - schema update script
- `migrate.php` - migration runner
- `update_passwords.php` - password maintenance utility

## 10. API and AJAX Surface

### `api/`
- `api/receive_lead.php` - inbound lead ingestion API
- `api/meta_webhook.php` - Meta webhook receiver and verifier
- `api/get_user_leads.php` - lead retrieval API
- `api/dashboard_stats.php` - dashboard stats API
- `api/file.php` - miscellaneous file endpoint

### `ajax/`
- `ajax/admin_dashboard_stats.php` - admin dashboard stats
- `ajax/superadmin_dashboard_stats.php` - superadmin dashboard stats
- `ajax/bulk_update_leads.php` - bulk lead update
- `ajax/bulk_delete_leads.php` - bulk lead delete

## 11. Shared UI Components

- `components/admin_sidebar.php`
- `components/superadmin_sidebar.php`
- `components/rbac_reports_sidebar.php`
- `components/import_modal.php`

## 12. Tools, Tests, and Diagnostics

### Utilities
- `tools/import_from_dir.php` - import files from a directory
- `tools/check_user_visibility.php` - inspect user visibility
- `tools/check_lead_visibility.php` - inspect lead visibility
- `tools/list_users.php` - list users
- `tools/show_imported_leads.php` - inspect imported leads

### Test/debug scripts
- `test_db.php`
- `test_auth.php`
- `test_user.php`
- `test_mail.php`
- `test_analytics.php`
- `test_all_functionality.php`
- `cpanel_debug.php`
- `list_all_users.php`

## 13. External Libraries and Runtime Directories

- `lib/SimpleXLSX.php` - spreadsheet import helper
- `PHPMailer-master/` - bundled PHPMailer source
- `vendor/` - Composer-installed dependencies/autoload
- `uploads/` - runtime uploads
- `uploads/imports/` - import files
- `uploads/email_attachments/` - stored email attachments

## 14. SQL and Schema Files

- `database_schema.sql` - main schema snapshot
- `db.sql` - database SQL dump/snapshot
- `new_lead_management_schema.sql`
- `lead_management_redesign.sql`
- `campaign_schema.sql`
- `campaign_lead_assignment.sql`
- `task_manager_schema.sql`
- `email_module_schema.sql`

## 15. Access Control Map

Files with explicit `require_role(...)` guards:

- Superadmin only
  - `superadmin_dashboard.php`
  - `admin_actions.php`
  - `settings_actions.php`
  - `daily_activity_log.php`
  - `system_settings.php`
  - `tools/import_from_dir.php`

- Admin or superadmin
  - `campaign_manager.php`
  - `campaign_edit.php`
  - `campaign_import_upload.php`
  - `campaign_import_mapping.php`
  - `campaign_import_process.php`
  - `import_leads.php`
  - `export.php`
  - `monthly_collections_report.php`
  - `user_activity_reports.php`

- User/admin/superadmin
  - `reports_hub.php`
  - `lead_analysis_report.php`
  - `sales_collections_report.php`
  - `pending_dues_report.php`

- Admin only
  - `dashboard_advanced.php`
  - `admin_overall_dashboard.php`

## 16. High-Value Files for Code Reading

If you need to understand the app quickly, read in this order:

1. `db.php`
2. `login.php`
3. `user_dashboard.php`
4. `dashboard_advanced.php`
5. `superadmin_dashboard.php`
6. `leads_advanced.php`
7. `lead_actions.php`
8. `campaign_manager.php`
9. `campaign_edit.php`
10. `task_manager.php`
11. `task_actions.php`
12. `mail_helper.php`

## 17. Key Backend Function Areas

`db.php` contains the majority of the application logic. Notable function groups include:

- Auth/session
  - `authenticateUser`
  - `require_role`

- Leads
  - `getLeads`
  - `addLead`
  - `getLeadById`
  - `updateLead`
  - `deleteLead`
  - `getLeadsAdvanced`

- Campaigns
  - `getVisibleCampaignsForUser`
  - `createCampaign`
  - `getCampaigns`
  - `getCampaignById`
  - `updateCampaign`
  - `deleteCampaign`
  - `getCampaignFields`
  - `linkLeadToCampaign`
  - `syncCampaignLead`

- Assignment and workflow
  - `getCampaignIdsAssignedToUser`
  - `assignCampaignToAdmin`
  - `assignCampaignLeadsToUser`
  - `syncLeadAssignments`
  - `updateLeadAssignee`
  - `resetLeadWorkflowState`

- Tasks
  - `createTask`
  - `getTasksByRole`
  - `getTaskById`
  - `updateTask`
  - `updateTaskStatus`
  - `assignTask`
  - `getTaskComments`
  - `setTaskReminder`

- Notifications and activity
  - `addNotification`
  - `getRecentActivities`
  - `logLeadActivity`
  - `logSystemActivity`

- Dashboards and reporting
  - `getDashboardStats`
  - `getDashboardCounts`
  - `getLeadStatusCounts`
  - `getActionPlannerStats`
  - `getDailyMetricsHistory`

`mail_helper.php` contains the email-specific helper layer, including:

- provider account setup
- visible email access scope
- message logging
- inbound sync
- template/signature helpers
- scheduled send queue helpers
- tracking link/body rewriting

## 18. Documentation Index

The repo also contains a large internal documentation set. Start with:

- `README.md`
- `DOCUMENTATION_INDEX.md`
- `TECHNICAL_GUIDE.md`
- `TESTING_GUIDE.md`
- `PROJECT_COMPLETION_REPORT.md`
- `TASK_MANAGER_INDEX.md`
- `API_LEAD_INTEGRATION.md`
- `META_INTEGRATION.md`

## 19. Notes on Consistency

- Some docs still reference an older folder name such as `CRM2/`.
- The codebase is documentation-heavy and mixes PHP, HTML, and inline JavaScript in many page files.
- Business logic is concentrated in `db.php`, so many screens are thin controllers/views over shared helper functions.
