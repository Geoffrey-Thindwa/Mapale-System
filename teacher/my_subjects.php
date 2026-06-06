<?php
/**
 * Teacher / Admin – My Subjects
 * Admin sees all subject assignments; teacher sees only their own.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
requireRole(['teacher', 'admin']);

$userId = $_SESSION['user_id'];

// ----- ROLE‑BASED LOGIC -----
$isAdmin = (getUserRole() === 'admin');
$teacherId = 0;

if (!$isAdmin) {
    $teacher = DB::fetchOne("SELECT teacher_id FROM teachers WHERE user_id = ?", [$userId]);
    if (!$teacher) {
        session_destroy();
        header('Location: ' . BASE_PATH . '/auth/login.php');
        exit;
    }
    $teacherId = $teacher['teacher_id'];
}

// ----- CURRENT ACADEMIC YEAR -----
$currentYear = DB::fetchOne("SELECT year_label FROM academic_years WHERE is_current = 1");
$yearId = DB::fetchOne("SELECT year_id FROM academic_years WHERE is_current = 1")['year_id'] ?? null;

// ----- FETCH ASSIGNMENTS -----
$assignments = [];
if ($yearId) {
    if ($isAdmin) {
        // Admin sees all subject–class combinations from class_subjects
        $assignments = DB::fetchAll(
            "SELECT s.subject_name, c.class_name, c.exam_board
             FROM class_subjects cs
             JOIN subjects s ON cs.subject_id = s.subject_id
             JOIN classes c ON cs.class_id = c.class_id
             ORDER BY c.class_name, s.subject_name"
        );
    } else {
        // Teacher sees only their assigned subjects
        $assignments = DB::fetchAll(
            "SELECT s.subject_name, c.class_name, c.exam_board
             FROM teacher_subject_assignments tsa
             JOIN subjects s ON tsa.subject_id = s.subject_id
             JOIN classes c ON tsa.class_id = c.class_id
             WHERE tsa.teacher_id = ? AND tsa.year_id = ?
             ORDER BY c.class_name, s.subject_name",
            [$teacherId, $yearId]
        );
    }
}

// ----- PAGE TITLE & HEADING -----
$pageTitle = $isAdmin ? 'All Subject Assignments' : 'My Subjects';
$backLink = $isAdmin ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/teacher/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body {
            margin:0;
            font-family:'Segoe UI',Arial,sans-serif;
            background:#eef2f5;
            color:#2c3e50;
        }
        .header {
            background:#2c3e50; color:#fff; padding:15px 25px;
            display:flex; justify-content:space-between; align-items:center;
            box-shadow:0 2px 6px rgba(0,0,0,0.1);
        }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:900px; margin:20px auto; padding:0 20px; }
        .back-link {
            display:inline-block; margin-bottom:15px; color:#2c3e50;
            font-weight:600; text-decoration:none;
        }
        .back-link:hover { text-decoration:underline; }
        .card {
            background:#fff; border-radius:8px; padding:25px;
            box-shadow:0 2px 8px rgba(0,0,0,0.06);
            border:1px solid #dce4ec;
        }
        .card h3 {
            margin:0 0 20px; font-size:1.2rem; color:#2c3e50;
            border-bottom:2px solid #ecf0f1; padding-bottom:12px;
        }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:12px 12px; text-align:left; border-bottom:1px solid #ecf0f1; }
        th {
            background:#f8f9fa; color:#2c3e50; font-weight:700;
            position:sticky; top:0; z-index:1;
        }
        tr:last-child td { border-bottom:none; }
        tr:hover td { background:#f4f7fa; }
        .empty { text-align:center; padding:30px; color:#888; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — <?= e($pageTitle) ?></h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <div class="card">
        <h3><?= e($pageTitle) ?> (<?= e($currentYear['year_label'] ?? 'N/A') ?>)</h3>

        <?php if (!empty($assignments)): ?>
            <table>
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Class</th>
                        <th>Exam Board</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assignments as $ass): ?>
                    <tr>
                        <td><?= e($ass['subject_name']) ?></td>
                        <td><?= e($ass['class_name']) ?></td>
                        <td><?= e($ass['exam_board']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="empty">No subject assignments found for this academic year.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>