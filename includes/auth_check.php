<?php
/**
 * Authentication check - Guard to ensure user is logged in
 * Include this at the start of every protected page
 */

require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

// Send security headers
sendSecurityHeaders();

// Check if user is logged in
if (!isLoggedIn()) {
    setAlert('error', 'You must log in to access this page.');
    redirect(BASE_PATH . '/auth/login.php');
}
