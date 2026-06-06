<?php
/**
 * Student Dashboard – Admin‑safe
 * Real students see full stats & payment status. Admin sees a placeholder.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';
sendSecurityHeaders();

requireRole(['student', 'admin']);

// ----- ADMIN PLACEHOLDER -----
if (getUserRole() === 'admin') {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Student Dashboard — <?= e(APP_SHORT) ?></title>
        <link rel="stylesheet" href="../assets/css/global.css">
        <style>
            body { background:#f4f7fa; margin:0; font-family:'Segoe UI',Arial,sans-serif; }
            .admin-placeholder { max-width:700px; margin:50px auto; background:#fff; padding:40px; border-radius:12px; text-align:center; box-shadow:0 4px 12px rgba(0,0,0,0.05); }
            .admin-placeholder h2 { color:#1e293b; margin-bottom:15px; }
            .admin-placeholder p { color:#475569; margin-bottom:25px; }
            .btn-back { display:inline-block; padding:12px 24px; background:#3b82f6; color:#fff; text-decoration:none; border-radius:8px; font-weight:600; transition:background 0.3s; }
            .btn-back:hover { background:#2563eb; }
        </style>
    </head>
    <body>
        <div class="admin-placeholder">
            <h2>🎒 Student Dashboard</h2>
            <p>You are viewing this page as an administrator.<br>Use the button below to return to the Admin Dashboard.</p>
            <a href="../admin/dashboard.php" class="btn-back">← Back to Admin Dashboard</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ========== ORIGINAL STUDENT CODE (unchanged) ==========
$userId = $_SESSION['user_id'];

$student = DB::fetchOne(
    "SELECT s.*, u.username FROM students s
     JOIN users u ON s.user_id = u.user_id
     WHERE s.user_id = ?",
    [$userId]
);
if (!$student) {
    session_destroy();
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}

$fullName     = $student['first_name'] . ' ' . $student['last_name'];
$regNumber    = $student['registration_number'];
$studentId    = $student['student_id'];
$gender       = $student['gender'];

// ----- CURRENT ACADEMIC YEAR & TERM -----
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
$termId = $currentTerm['term_id'] ?? null;

// ----- ENROLMENT & CLASS -----
$enrollment = null;
if ($yearId) {
    $enrollment = DB::fetchOne(
        "SELECT * FROM student_class_enrollments
          WHERE student_id = ? AND year_id = ?
            AND status IN ('active','promoted','repeated')",
        [$studentId, $yearId]
    );
}
$classId = $enrollment['class_id'] ?? null;
$className = '';
if ($classId) {
    $classRow = DB::fetchOne("SELECT class_name FROM classes WHERE class_id = ?", [$classId]);
    $className = $classRow['class_name'] ?? '';
}

// ----- ACADEMIC SUMMARY -----
$academicSummary = null;
if ($termId && $classId) {
    $academicSummary = DB::fetchOne(
        "SELECT * FROM student_academic_summary
          WHERE student_id = ? AND term_id = ? AND class_id = ?",
        [$studentId, $termId, $classId]
    );
}
if (!$academicSummary) {
    $academicSummary = DB::fetchOne(
        "SELECT * FROM student_academic_summary
          WHERE student_id = ?
          ORDER BY term_id DESC LIMIT 1",
        [$studentId]
    );
}

$average        = $academicSummary['average_score'] ?? null;
$position       = $academicSummary['class_position'] ?? null;
$subjectsTaken  = (int)($academicSummary['subjects_taken'] ?? 0);
$subjectsPassed = (int)($academicSummary['subjects_passed'] ?? 0);

// ----- FEE BALANCE -----
$feeAmount = 0;
$fee = DB::fetchOne("SELECT amount FROM fees WHERE is_current = 1");
if ($fee) {
    $feeAmount = (float)$fee['amount'];
}

$totalPaid = 0;
if ($termId) {
    $paid = DB::fetchOne(
        "SELECT COALESCE(SUM(amount_paid), 0) AS total
           FROM fee_payments
          WHERE student_id = ? AND term_id = ?",
        [$studentId, $termId]
    );
    $totalPaid = (float)($paid['total'] ?? 0);
}

// Bursary check for current academic year
$bursaryActive = false;
if ($yearId) {
    $bursary = DB::fetchOne(
        "SELECT * FROM bursary_records
          WHERE student_id = ? AND year_id = ? AND status = 'active'",
        [$studentId, $yearId]
    );
    $bursaryActive = $bursary ? true : false;
}

$balance = $bursaryActive ? 0 : max(0, $feeAmount - $totalPaid);

if ($bursaryActive) {
    $paymentStatus = 'Bursary';
    $badgeClass    = 'badge-info';
} elseif ($balance == 0 && $feeAmount > 0) {
    $paymentStatus = 'Fully Paid';
    $badgeClass    = 'badge-success';
} elseif ($totalPaid > 0) {
    $paymentStatus = 'Partial';
    $badgeClass    = 'badge-warning';
} else {
    $paymentStatus = 'Unpaid';
    $badgeClass    = 'badge-danger';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f4f7fa; }
        .header { background:#667eea; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:960px; margin:30px auto; padding:0 20px; }
        .welcome-card { background:#fff; border-radius:10px; padding:20px 25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); margin-bottom:25px; }
        .welcome-card h2 { margin-top:0; }
        .meta-line { color:#666; font-size:0.95rem; margin:5px 0 15px; }
        .nav-links { display:flex; gap:20px; }
        .nav-links a { color:#667eea; font-weight:600; text-decoration:none; font-size:0.95rem; }
        .nav-links a:hover { text-decoration:underline; }
        .stats-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:20px; }
        .stat-card { background:#fff; border-radius:10px; padding:25px 20px; text-align:center; box-shadow:0 2px 8px rgba(0,0,0,0.06); }
        .stat-card h3 { margin:0 0 12px; font-size:0.85rem; text-transform:uppercase; letter-spacing:0.5px; color:#888; }
        .stat-card .value { font-size:2rem; font-weight:700; color:#333; margin-bottom:6px; }
        .stat-card .sub-text { font-size:0.85rem; color:#999; }
        .badge { display:inline-block; padding:4px 14px; border-radius:20px; font-size:0.75rem; font-weight:700; color:#fff; margin-top:5px; }
        .badge-success { background:#28a745; }
        .badge-warning { background:#ffc107; color:#333; }
        .badge-danger  { background:#dc3545; }
        .badge-info    { background:#17a2b8; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Student Portal</h1>
    <a href="../auth/logout.php">Logout</a>
</div>

<div class="container">
    <div class="welcome-card">
        <h2>Welcome, <?= e($fullName) ?></h2>
        <p class="meta-line">
            Class: <?= e($className ?: 'N/A') ?> &bull;
            Year: <?= e($currentYear['year_label'] ?? 'N/A') ?> &bull;
            Term: <?= e($currentTerm['term_number'] ?? 'N/A') ?>
        </p>
        <div class="nav-links">
            <a href="results.php">My Results</a>
            <a href="fees.php">Fee Details</a>
            <a href="profile.php">My Profile</a>
            <a href="subjects.php">My Subjects</a>
            <a href="attendance.php">Attendance History</a>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <h3>Average Score</h3>
            <div class="value"><?= $average !== null ? number_format($average, 1) . '%' : 'N/A' ?></div>
            <div class="sub-text">Latest term</div>
        </div>
        <div class="stat-card">
            <h3>Class Position</h3>
            <div class="value"><?= $position !== null ? $position : 'N/A' ?></div>
            <div class="sub-text">out of class</div>
        </div>
        <div class="stat-card">
            <h3>Subjects</h3>
            <div class="value"><?= $subjectsPassed ?>/<?= $subjectsTaken ?></div>
            <div class="sub-text">Passed / Taken</div>
        </div>
        <div class="stat-card">
            <h3>Fee Balance</h3>
            <div class="value">MWK <?= number_format($balance, 2) ?></div>
            <div class="sub-text">
                <span class="badge <?= $badgeClass ?>"><?= e($paymentStatus) ?></span>
            </div>
        </div>
    </div>
</div>
</body>
</html>