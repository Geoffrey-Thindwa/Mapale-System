<?php
define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

// Capture name before destroying session
$userName = getUserName();

// Destroy session
destroySession();

// Initialize new session for alert
initSession();
setAlert('info', 'You have been logged out. Goodbye!');

redirect(BASE_PATH . '/auth/login.php');
