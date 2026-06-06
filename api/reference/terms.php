<?php
// terms reference API
define('SMS_ROOT', dirname(dirname(__DIR__)));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';
require_once SMS_ROOT . '/includes/auth_check.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$terms = DB::fetchAll('SELECT term_id, term_number, year_id, is_current FROM terms ORDER BY year_id DESC, term_number DESC');

echo json_encode(['success' => true, 'data' => $terms]);
