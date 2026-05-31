<?php
session_start();
include 'db.php';

$message = '';
$error = '';
$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$valid_token = false;
$email = '';

if (empty($token)) {
    $error = "Invalid or missing token.";
} else {
    try {
        if (isset($db_type) && $db_type === 'pdo') {
            $stmt = $pdo->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1");
            $stmt->execute([$token]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $valid_token = true;
                $email = $row['email'];
            } else {
                $error = "This password reset token is invalid or has expired.";
            }
        } else {
            $stmt = $conn->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("s", $token);
                $stmt->execute();
                $res = $stmt->get_result();
                $row = $res->fetch_assoc();
                if ($row) {
                    $valid_token = true;
                    $email = $row['email'];
                } else {
                    $error = "This password reset token is invalid or has expired.";
                }
            }
        }
    } catch (Exception $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token) {
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (empty($password) || strlen($password) < 8) {
        $error = "Password must be at least 8 characters long.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        $hash = password_hash($password, PASSWORD_BCRYPT);
        try {
            if (isset($db_type) && $db_type === 'pdo') {
                $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
                $stmt->execute([$hash, $email]);
                
                $stmt = $pdo->prepare("DELETE FROM password_resets WHERE email = ?");
                $stmt->execute([$email]);
            } else {
                $stmt = $conn->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
                if ($stmt) {
                    $stmt->bind_param("ss", $hash, $email);
                    $stmt->execute();
                }
                
                $stmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
                if ($stmt) {
                    $stmt->bind_param("s", $email);
                    $stmt->execute();
                }
            }
            $message = "Your password has been reset successfully!";
            $valid_token = false;
        } catch (Exception $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Infinite Vision CRM - Reset Password</title>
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
        <div class="brand-logo"><i class="fas fa-chart-line"></i>Infinite Vision CRM</div>
        <h2 style="font-weight: 600; color: var(--text-primary); margin-bottom: 2rem;">Reset Password</h2>
        
        <?php if($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
                <?php if(!$valid_token && empty($message)): ?>
                    <div class="mt-3"><a href="forgot_password.php" class="btn btn-sm btn-outline-danger">Request New Link</a></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if($message): ?><div class="alert alert-success"><i class="fas fa-check-circle me-2"></i><?php echo $message; ?> <div class="mt-3"><a href='login.php' class='btn btn-auth'>Go to Login</a></div></div><?php endif; ?>

        <?php if($valid_token): ?>
        <form method="POST">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
            <div class="form-floating">
                <input type="password" class="form-control" id="password" name="password" placeholder="New Password" required minlength="8">
                <label for="password"><i class="fas fa-lock me-2"></i>New Password</label>
            </div>
            <div class="form-floating">
                <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Confirm Password" required minlength="8">
                <label for="confirm_password"><i class="fas fa-lock me-2"></i>Confirm Password</label>
            </div>
            <button type="submit" class="btn btn-auth">Update Password</button>
        </form>
        <?php endif; ?>
    </div>
</body>
</html>