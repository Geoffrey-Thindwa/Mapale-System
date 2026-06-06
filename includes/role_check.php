<?php
/**
 * Role check - Guard to ensure user has the correct role
 * Include this after auth_check.php
 * 
 * Before including this file, set $allowedRoles array:
 * $allowedRoles = ['admin', 'teacher'];
 * require_once SMS_ROOT . '/includes/role_check.php';
 */

if (!isset($allowedRoles) || !is_array($allowedRoles)) {
    die('Error: $allowedRoles must be set before including role_check.php');
}

if (!in_array(getUserRole(), $allowedRoles, true)) {
    setAlert('error', 'You do not have permission to access this page.');
    redirectToDashboard(getUserRole());
}
