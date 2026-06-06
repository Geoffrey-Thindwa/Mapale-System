<?php
define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .container {
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 400px;
            padding: 40px;
            text-align: center;
        }
        h1 {
            color: #333;
            margin-bottom: 20px;
        }
        p {
            color: #666;
            line-height: 1.6;
            margin-bottom: 20px;
        }
        .info-box {
            background: #f0f0f0;
            padding: 20px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        a {
            display: inline-block;
            margin: 10px 5px;
            padding: 10px 20px;
            background: #667eea;
            color: white;
            text-decoration: none;
            border-radius: 5px;
        }
        a:hover {
            background: #5568d3;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1><?= e(APP_SHORT) ?></h1>
        <h2>Password Recovery</h2>
        
        <div class="info-box">
            <p><strong>Password reset functionality is not yet available.</strong></p>
            <p>Please contact the school administration to reset your password.</p>
        </div>

        <p>Contact Information:</p>
        <p>
            📧 Email: admin@school.mw<br>
            📞 Phone: +265 1 234 567<br>
            📍 Address: Secondary School, Blantyre, Malawi
        </p>

        <a href="<?= BASE_PATH ?>/auth/login.php">← Back to Login</a>
    </div>
</body>
</html>
