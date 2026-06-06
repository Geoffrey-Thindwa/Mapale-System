<?php

/**
 * Database Configuration
 */

define('DB_HOST', 'localhost');
define('DB_PORT', 3306);
define('DB_NAME', 'sms_db_new');
define('DB_USER', 'root');
define('DB_PASS', 'efnktz11'); // XAMPP default
define('DB_CHARSET', 'utf8mb4');

define('SESSION_NAME', 'MAPALE_SMS_SESSION');
define('SESSION_LIFETIME', 3600); // 1 hour

// Login security settings
define('MAX_LOGIN_ATTEMPTS', 5);    // Lock account after this many failed attempts
define('LOCKOUT_MINUTES', 15);      // Lock duration in minutes
define('MAX_TEACHER_EDITS', 5); // Max edits a teacher can make to their assignments per day

// Ensure SMS_ROOT is defined (some entry points define it earlier)
if (!defined('SMS_ROOT')) {
	define('SMS_ROOT', dirname(__DIR__));
}

// Application name
if (!defined('APP_NAME')) {
	define('APP_NAME', 'Mapale SMS');
}

// Short application name used in titles/headers
if (!defined('APP_SHORT')) {
    define('APP_SHORT', 'Mapale');
}

// Compute BASE_PATH (web path) from document root to application root
if (!defined('BASE_PATH')) {
	$docRoot = str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/'));
	$appRoot = str_replace('\\', '/', rtrim(SMS_ROOT, '/'));
	$base = str_replace($docRoot, '', $appRoot);
	$base = '/' . ltrim($base, '/');
	// If running from document root, make it empty string for easier URL joins
	if ($base === '/') {
		$base = '';
	}
	define('BASE_PATH', $base);
}

// If BASE_PATH resolved to empty string but the app is served from a subdirectory
// (for example http://localhost/mapale_sms), try a fallback using SCRIPT_NAME
if (defined('BASE_PATH') && BASE_PATH === '') {
	$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
	$guess = dirname($scriptDir);
	$guess = $guess === '/' ? '' : $guess;
	if (!empty($guess)) {
		define('BASE_PATH', $guess);
	}
}

// Ensure BASE_PATH is defined at this point
if (!defined('BASE_PATH')) {
	define('BASE_PATH', '');
}