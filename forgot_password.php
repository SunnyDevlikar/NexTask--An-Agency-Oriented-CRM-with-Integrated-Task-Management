<?php
session_start();
include 'db.php';
require_once 'mail_helper.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    
    if (!empty($email)) {
        $user = null;
        try {
            if (isset($db_type) && $db_type === 'pdo') {
                $stmt = $pdo->prepare("SELECT id, username FROM users WHERE email = ? AND status = 'active'");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $stmt = $conn->prepare("SELECT id, username FROM users WHERE email = ? AND status = 'active'");
                if ($stmt) {
                    $stmt->bind_param("s", $email);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $user = $res->fetch_assoc();
                }
            }
            
            if ($user) {
                $token = bin2hex(random_bytes(32));
                
                $create_table = "CREATE TABLE IF NOT EXISTS password_resets (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    email VARCHAR(100) NOT NULL,
                    token VARCHAR(255) NOT NULL,
                    expires_at DATETIME NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX (email),
                    INDEX (token)
                )";
                
                if (isset($db_type) && $db_type === 'pdo') {
                    $pdo->exec($create_table);
                    $stmt = $pdo->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))");
                    $stmt->execute([$email, $token]);
                } else {
                    $conn->query($create_table);
                    $stmt = $conn->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))");
                    if ($stmt) {
                        $stmt->bind_param("ss", $email, $token);
                        $stmt->execute();
                    }
                }
                
                $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
                $reset_link = $protocol . "://" . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['PHP_SELF']), '/\\') . "/reset_password.php?token=" . $token;
                
                $subject = 'Password Reset Request - Infinite Vision CRM';
                $body = "Hello,<br><br>You recently requested to reset your password for your CRM account. Click the link below to securely reset it:<br><br><a href='$reset_link'>$reset_link</a><br><br>If you did not request this, please ignore this email.";
                
                $result = send_crm_email($email, $subject, $body, null, $user['id'], [], 'system_password_reset');
                
                if ($result['success']) {
                    $message = "If an account matches that email, a password reset link has been sent to your inbox.";
                } else {
                    $error = "Mailer Error: " . $result['error'];
                }
            } else {
                $message = "If an account matches that email, a password reset link has been generated.";
            }
        } catch (Exception $e) {
            $error = 'Database error: ' . $e->getMessage();
        }
    } else {
        $error = 'Please enter your email address.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Infinite Vision CRM - Forgot Password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --secondary-color: #f8fafc;
            --text-primary: #1e293b;
            --text-secondary: #64748b;
            --border-color: #e2e8f0;
        }
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .auth-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            width: 100%;
            max-width: 500px;
            padding: 3rem;
            text-align: center;
        }
        .brand-logo {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 2rem;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .brand-logo i {
            color: var(--primary-color);
            margin-right: 0.75rem;
        }
        .form-floating {
            margin-bottom: 1.5rem;
            text-align: left;
        }
        .form-floating input {
            border: 2px solid var(--border-color);
            border-radius: 12px;
            padding: 1rem 0.75rem;
            font-size: 1rem;
            transition: all 0.3s ease;
        }
        .form-floating input:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(99, 102, 241, 0.25);
        }
        .form-floating label {
            color: var(--text-secondary);
        }
        .btn-auth {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
            border: none;
            border-radius: 12px;
            padding: 0.875rem 2rem;
            font-weight: 600;
            font-size: 1rem;
            color: white;
            transition: all 0.3s ease;
            width: 100%;
        }
        .btn-auth:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(99, 102, 241, 0.3);
            color: white;
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="brand-logo">
            <i class="fas fa-chart-line"></i>Infinite Vision CRM
        </div>
        <h2 style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.5rem;">Forgot Password</h2>
        <p style="color: var(--text-secondary); margin-bottom: 2rem;">Enter your email to receive a reset link.</p>

        <?php if($error): ?>
            <div class="alert alert-danger"><i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?></div>
        <?php endif; ?>
        <?php if($message): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle me-2"></i><?php echo $message; ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-floating">
                <input type="email" class="form-control" id="email" name="email" placeholder="Email" required>
                <label for="email"><i class="fas fa-envelope me-2"></i>Email Address</label>
            </div>

            <button type="submit" class="btn btn-auth mb-3">
                Send Reset Link
            </button>
        </form>
        
        <div>
            <a href="login.php" class="text-decoration-none" style="color: var(--text-secondary); font-weight: 500;"><i class="fas fa-arrow-left me-1"></i> Back to Login</a>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
