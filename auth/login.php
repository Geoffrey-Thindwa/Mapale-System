<?php
define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// If already logged in, redirect to dashboard
if (isLoggedIn()) {
    redirectToDashboard(getUserRole());
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();
    
    $email = clean($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Validation
    if (empty($email) || empty($password)) {
        $error = 'Please enter both email and password.';
    } elseif (!isValidEmail($email)) {
        $error = 'Please enter a valid email address.';
    } else {
        // Check account lockout
        $user_check = DB::fetchOne(
            'SELECT locked_until FROM users WHERE email = ?',
            [$email]
        );
        
        if ($user_check && $user_check['locked_until']) {
            $lockout_time = strtotime($user_check['locked_until']);
            if ($lockout_time > time()) {
                $minutes = ceil(($lockout_time - time()) / 60);
                $error = "Account locked. Try again in $minutes minutes.";
            }
        }
        
        if (!$error) {
            // Fetch user with role
            $user = DB::fetchOne(
                'SELECT u.*, r.role_name FROM users u 
                 LEFT JOIN roles r ON u.role_id = r.role_id 
                 WHERE u.email = ? AND u.is_active = 1',
                [$email]
            );
            
            if (!$user || !verifyPassword($password, $user['password_hash'])) {
                // Increment failed attempts
                DB::execute(
                    'UPDATE users SET failed_login_attempts = failed_login_attempts + 1 
                     WHERE email = ?',
                    [$email]
                );
                
                // Check if we need to lock account
                $attempts_result = DB::fetchOne(
                    'SELECT failed_login_attempts FROM users WHERE email = ?',
                    [$email]
                );
                
                if ($attempts_result && $attempts_result['failed_login_attempts'] >= MAX_LOGIN_ATTEMPTS) {
                    $lockout_until = date('Y-m-d H:i:s', time() + (LOCKOUT_MINUTES * 60));
                    DB::execute(
                        'UPDATE users SET locked_until = ? WHERE email = ?',
                        [$lockout_until, $email]
                    );
                }
                
                $error = 'Invalid email or password.';
            } else {
                // Successful login
                DB::execute(
                    'UPDATE users SET failed_login_attempts = 0, locked_until = NULL, 
                     last_login_at = NOW() WHERE user_id = ?',
                    [$user['user_id']]
                );
                
                // Regenerate session ID
                session_regenerate_id(true);
                
                // Set session variables
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role_name'];
                $_SESSION['name'] = $user['username'];
                
                // For teachers, fetch teacher_id
                if ($user['role_name'] === 'teacher') {
                    $teacher = DB::fetchOne(
                        'SELECT teacher_id FROM teachers WHERE user_id = ?',
                        [$user['user_id']]
                    );
                    if ($teacher) {
                        $_SESSION['teacher_id'] = $teacher['teacher_id'];
                    }
                }
                
                setAlert('success', 'Welcome back, ' . $user['username']);
                redirectToDashboard($user['role_name']);
            }
        }
    }
}

// Check for alert from session
$sessionAlert = getAlert();
if ($sessionAlert) {
    if ($sessionAlert['type'] === 'error') {
        $error = $sessionAlert['message'];
    } else {
        $success = $sessionAlert['message'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Staff Login — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .login-container {
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 400px;
            padding: 40px;
        }
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .login-header h1 {
            font-size: 24px;
            margin: 10px 0;
            color: #333;
        }
        .login-header p {
            color: #666;
            font-size: 14px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #333;
        }
        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            box-sizing: border-box;
        }
        input[type="email"]:focus,
        input[type="password"]:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 5px rgba(102, 126, 234, 0.3);
        }
        .password-wrapper {
            position: relative;
        }
        .toggle-password {
            position: absolute;
            right: 10px;
            top: 35px;
            cursor: pointer;
            color: #667eea;
            font-size: 18px;
        }
        button[type="submit"] {
            width: 100%;
            padding: 12px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 10px;
        }
        button[type="submit"]:hover {
            background: #5568d3;
        }
        .alert {
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .alert-error {
            background: #fee;
            color: #c00;
            border: 1px solid #fcc;
        }
        .alert-success {
            background: #efe;
            color: #060;
            border: 1px solid #cfc;
        }
        .login-footer {
            text-align: center;
            margin-top: 20px;
            font-size: 14px;
        }
        .login-footer a {
            color: #667eea;
            text-decoration: none;
        }
        .login-footer a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-header">
            <h1><?= e(APP_SHORT) ?></h1>
            <p>Staff Login</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?= e($success) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <?= csrfField() ?>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input 
                    type="email" 
                    id="email" 
                    name="email" 
                    required 
                    autofocus
                    value="<?= isset($_POST['email']) ? e($_POST['email']) : '' ?>"
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="password-wrapper">
                    <input 
                        type="password" 
                        id="password" 
                        name="password" 
                        required
                    >
                    <span class="toggle-password" onclick="togglePassword()">👁</span>
                </div>
            </div>

            <button type="submit">Sign In</button>
        </form>

        <div class="login-footer">
            <p>Student? <a href="<?= BASE_PATH ?>/auth/student_login.php">Access Student Portal</a></p>
            <p><a href="<?= BASE_PATH ?>/auth/forgot_password.php">Forgot password?</a></p>
            <p><a href="<?= BASE_PATH ?>/landing/">Back to Home</a></p>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passwordField = document.getElementById('password');
            const toggle = document.querySelector('.toggle-password');
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggle.textContent = '👁‍🗨';
            } else {
                passwordField.type = 'password';
                toggle.textContent = '👁';
            }
        }
    </script>
</body>
</html>
