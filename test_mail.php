<?php
// 1. Enable full error reporting to see what is breaking
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Gmail IMAP Connection Debugger</h2>";

// 2. Check if the IMAP extension is even installed on your Localhost
if (!function_exists('imap_open')) {
    die("<b style='color:red;'>FATAL ERROR:</b> The PHP IMAP extension is not enabled in your php.ini file. Remove the ';' from ';extension=imap' and restart Apache.");
}

// --- CONFIGURATION ---
$username = 'YOUR_GMAIL_ADDRESS@gmail.com'; 
$password = 'YOUR_16_DIGIT_APP_PASSWORD'; // NOT your regular password!
$host     = '{imap.gmail.com:993/imap/ssl/novalidate-cert}INBOX';
// ---------------------

echo "Attempting to connect to: $host <br>";

// 3. Try to open the connection
$mbox = @imap_open($host, $username, $password);

if ($mbox) {
    echo "<b style='color:green;'>SUCCESS!</b> Connected to Gmail successfully.<br><br>";
    
    // 4. Try to fetch the last 5 headers
    $MC = imap_check($mbox);
    echo "Total messages in Inbox: " . $MC->Nmsgs . "<br><br>";

    $result = imap_fetch_overview($mbox, "1:5", 0);
    foreach ($result as $overview) {
        echo "#{$overview->msgno} ({$overview->date}) - From: {$overview->from} - Subject: {$overview->subject}<br>";
    }

    imap_close($mbox);
} else {
    echo "<b style='color:red;'>FAILED TO CONNECT.</b><br>";
    echo "<b>Error Message:</b> " . imap_last_error() . "<br>";
    
    // Check for common Gmail blocks
    $errors = imap_errors();
    if ($errors) {
        echo "<b>Detailed Logs:</b><pre>";
        print_r($errors);
        echo "</pre>";
    }
}
?>