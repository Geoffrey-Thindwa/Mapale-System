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
    
    $reg_number = strtoupper(clean($_POST['reg_number'] ?? ''));
    $first_name = clean($_POST['first_name'] ?? '');
    $last_name = clean($_POST['last_name'] ?? '');
    
    // Validation
    if (empty($reg_number) || empty($first_name) || empty($last_name)) {
        $error = 'Please fill in all fields.';
    } else {
        // Fetch student
        $student = DB::fetchOne(
            'SELECT s.*, u.is_active, u.user_id FROM students s 
             JOIN users u ON s.user_id = u.user_id 
             WHERE s.registration_number = ?',
            [$reg_number]
        );
        
        if (!$student) {
            $error = 'Student record not found.';
        } elseif (strtolower($student['first_name']) !== strtolower($first_name) || 
                  strtolower($student['last_name']) !== strtolower($last_name)) {
            $error = 'First name or surname does not match our records.';
        } elseif (!$student['is_active']) {
            $error = 'Your account is inactive. Please contact the administrator.';
        } elseif ($student['status'] === 'archived') {
            $error = 'Your account has been archived.';
        } else {
            // Successful login
            session_regenerate_id(true);
            
            // Get current enrollment
            $enrollment = DB::fetchOne(
                'SELECT sce.*, c.class_name, c.exam_board 
                 FROM student_class_enrollments sce
                 JOIN classes c ON sce.class_id = c.class_id
                 WHERE sce.student_id = ? AND sce.status = ?
                 ORDER BY sce.enrollment_date DESC LIMIT 1',
                [$student['student_id'], 'active']
            );
            
            // Set session variables
            $_SESSION['user_id'] = $student['user_id'];
            $_SESSION['student_id'] = $student['student_id'];
            $_SESSION['role'] = 'student';
            $_SESSION['name'] = $student['first_name'] . ' ' . $student['last_name'];
            $_SESSION['reg_number'] = $student['registration_number'];
            
            if ($enrollment) {
                $_SESSION['class_id'] = $enrollment['class_id'];
                $_SESSION['class_name'] = $enrollment['class_name'];
                $_SESSION['exam_board'] = $enrollment['exam_board'];
            }
            
            setAlert('success', 'Welcome, ' . $_SESSION['name']);
            redirectToDashboard('student');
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
    <title>Student Portal — <?= e(APP_SHORT) ?></title>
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
        input[type="text"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            box-sizing: border-box;
        }
        input[type="text"]:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 5px rgba(102, 126, 234, 0.3);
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
            <p>Student Portal</p>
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
                <label for="reg_number">Registration Number</label>
                <input 
                    type="text" 
                    id="reg_number" 
                    name="reg_number" 
                    required 
                    autofocus
                    placeholder="e.g. SMS001"
                    value="<?= isset($_POST['reg_number']) ? e($_POST['reg_number']) : '' ?>"
                >
            </div>

            <div class="form-group">
                <label for="first_name">First Name</label>
                <input 
                    type="text" 
                    id="first_name" 
                    name="first_name" 
                    required
                    value="<?= isset($_POST['first_name']) ? e($_POST['first_name']) : '' ?>"
                >
            </div>

            <div class="form-group">
                <label for="last_name">Surname</label>
                <input 
                    type="text" 
                    id="last_name" 
                    name="last_name" 
                    required
                    value="<?= isset($_POST['last_name']) ? e($_POST['last_name']) : '' ?>"
                >
            </div>

            <button type="submit">Access Portal</button>
        </form>

        <div class="login-footer">
            <p>Staff? <a href="<?= BASE_PATH ?>/auth/login.php">Staff Login</a></p>
            <p><a href="<?= BASE_PATH ?>/landing/">Back to Home</a></p>
        </div>
    </div>
</body>
</html>
