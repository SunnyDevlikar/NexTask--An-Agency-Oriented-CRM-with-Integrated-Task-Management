<?php
session_start();
require_once 'mail_helper.php';

header('Content-Type: application/json');
init_email_module_tables();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'user';
$lead_id = isset($_POST['lead_id']) && (int)$_POST['lead_id'] > 0 ? (int)$_POST['lead_id'] : null;
$to_email = $_POST['to_email'] ?? '';
$subject = $_POST['subject'] ?? '';
$body = $_POST['body'] ?? '';
$provider_account_id = isset($_POST['provider_account_id']) ? (int)$_POST['provider_account_id'] : 0;
$template_subject = $_POST['template_subject'] ?? '';
$template_body = $_POST['template_body'] ?? '';
$signature_html = $_POST['signature_html'] ?? '';
$schedule_at = trim((string)($_POST['scheduled_at'] ?? ''));
$schedule_timezone = trim((string)($_POST['schedule_timezone'] ?? 'Asia/Kolkata'));
$respect_unsubscribe = isset($_POST['respect_unsubscribe']) ? (bool)$_POST['respect_unsubscribe'] : true;

if (!filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Invalid recipient email address.']);
    exit;
}
if ($template_subject !== '' && $subject === '') {
    $subject = $template_subject;
}
if ($template_body !== '' && trim(strip_tags($body)) === '') {
    $body = $template_body;
}

$merge_tags = get_lead_merge_tags((int)$lead_id);
$subject = apply_merge_tags($subject, $merge_tags);
$body = apply_merge_tags($body, $merge_tags);
if (trim((string)$signature_html) !== '') {
    $body .= '<div style="margin-top:24px;">' . $signature_html . '</div>';
}

if (empty($subject) || empty(trim(strip_tags($body)))) {
    echo json_encode(['success' => false, 'message' => 'Subject and message body are required.']);
    exit;
}

if ($lead_id && !can_access_lead_email_record((int)$user_id, (string)$role, (int)$lead_id)) {
    echo json_encode(['success' => false, 'message' => 'Permission denied for this lead.']);
    exit;
}

$attachments = [];
if (!empty($_FILES['attachments']['name'][0])) {
    $file_count = count($_FILES['attachments']['name']);
    for ($i = 0; $i < $file_count; $i++) {
        if ($_FILES['attachments']['error'][$i] === UPLOAD_ERR_OK) {
            $attachments[] = ['name' => $_FILES['attachments']['name'][$i], 'tmp_name' => $_FILES['attachments']['tmp_name'][$i], 'type' => $_FILES['attachments']['type'][$i]];
        }
    }
}

$result = send_crm_email($to_email, $subject, $body, $lead_id, $user_id, $attachments, 'compose', [
    'provider_account_id' => $provider_account_id,
    'scheduled_at' => $schedule_at,
    'timezone' => $schedule_timezone,
    'respect_unsubscribe' => $respect_unsubscribe
]);

if (!empty($result['success']) && function_exists('addNotification')) {
    $email_title = !empty($result['scheduled']) ? 'Email Scheduled' : 'Email Sent';
    $email_message = !empty($result['scheduled'])
        ? 'Your email to ' . $to_email . ' has been scheduled successfully.'
        : 'Your email to ' . $to_email . ' was sent successfully.';
    addNotification($user_id, $email_title, $email_message, 'email_logs.php');

    if ($lead_id) {
        $lead = getLeadById((int)$lead_id);
        $recipient_ids = array_values(array_unique(array_filter([
            (int)($lead['assigned_to'] ?? 0),
            (int)($lead['created_by'] ?? 0)
        ])));
        foreach ($recipient_ids as $recipient_id) {
            if ($recipient_id === (int)$user_id) {
                continue;
            }
            addNotification(
                $recipient_id,
                $email_title,
                ($_SESSION['username'] ?? 'CRM user') . ' ' . (!empty($result['scheduled']) ? 'scheduled' : 'sent') . ' an email for lead "' . ($lead['name'] ?? ('Lead #' . $lead_id)) . '".',
                'email_logs.php'
            );
        }
    }
}

echo json_encode([
    'success' => $result['success'],
    'scheduled' => !empty($result['scheduled']),
    'message' => $result['success']
        ? (!empty($result['scheduled']) ? 'Email scheduled successfully.' : 'Email sent successfully.')
        : $result['error']
]);
