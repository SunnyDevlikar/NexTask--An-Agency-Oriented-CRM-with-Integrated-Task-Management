<?php
include 'db.php';
require_once 'mail_helper.php';

// Check if form was submitted
if($_POST) {
    $name = $_POST['name'] ?? '';
    $email = $_POST['email'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $company = $_POST['company'] ?? '';
    $service = $_POST['service'] ?? '';
    $form_source = $_POST['form_source'] ?? 'website';
    $message = $_POST['message'] ?? '';

    // Determine assignment: prefer configured admin user, fallback to first admin
    $adminId = null;
    if (function_exists('getUserIdByUsername')) {
        $adminId = getUserIdByUsername('admin');
    }
    if (!$adminId && function_exists('getAdmins')) {
        $admins = getAdmins();
        if (!empty($admins)) $adminId = $admins[0]['id'];
    }
    if (!$adminId) $adminId = null; // leave null if no admin exists

    // Create lead array for MySQL
    $lead = [
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'company' => $company,
        'service' => $service,
        'source' => $form_source,
        'status' => 'new',
        'priority' => 'medium',
        'notes' => $message,
        'assigned_to' => $adminId,
        'created_by' => $adminId,
        'estimated_value' => 0.00
    ];

    // Add lead to database
    $leadId = addLead($lead);

    // Send Email Notification
    $default_mail_config = crm_default_mail_account_config();
    $admin_email = $default_mail_config['email_address'];
    $subject = 'New Lead Received - Infinite Vision CRM';
    $body = "New Lead Details:<br><br>Name: $name<br>Email: $email<br>Phone: $phone<br>Company: $company<br>Service: $service<br>Message: $message<br><br>Lead ID: $leadId";
    send_crm_email($admin_email, $subject, $body, $leadId, $adminId, [], 'system_new_lead');

    // Optional WhatsApp link
    $wa_msg = urlencode("New Lead from Infinite Vision CRM:\nName: $name\nPhone: $phone\nService: $service");
    $wa_url = "https://wa.me/$phone?text=$wa_msg";

    // Redirect to thank you page
    header("Location: thank-you.php?success=1");
    exit();
} else {
    // If not a POST request, redirect to home
    header("Location: index.php");
    exit();
}
?>
