<?php
// classes reference API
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

$classes = DB::fetchAll('SELECT class_id, class_name, exam_board FROM classes ORDER BY class_name');

echo json_encode(['success' => true, 'data' => $classes]);
