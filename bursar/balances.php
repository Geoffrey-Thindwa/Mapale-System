<?php
/**
 * Student Balances — Bursar / Admin
 * View all students' fee status with filters.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
requireRole(['bursar', 'admin']);

// ----- CURRENT DATA -----
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
$termId = $currentTerm['term_id'] ?? null;

$fee = DB::fetchOne("SELECT amount FROM fees WHERE is_current = 1");
$feeAmount = $fee ? (float)$fee['amount'] : 0;

// ----- FILTERS -----
$classFilter  = $_GET['class'] ?? 'all';
$statusFilter = $_GET['status'] ?? 'all';

$baseWhere = "e.year_id = ? AND e.status IN ('active','promoted','repeated')";
$params = [$yearId];

if ($classFilter !== 'all') {
    $classRow = DB::fetchOne("SELECT class_id FROM classes WHERE class_name = ?", [strtoupper($classFilter)]);
    if ($classRow) {
        $baseWhere .= " AND e.class_id = ?";
        $params[] = $classRow['class_id'];
    }
}

// Fetch students
$students = DB::fetchAll(
    "SELECT s.student_id, s.first_name, s.last_name, s.registration_number,
            e.class_id, c.class_name
     FROM students s
     JOIN student_class_enrollments e ON s.student_id = e.student_id AND $baseWhere
     JOIN classes c ON e.class_id = c.class_id
     WHERE s.status = 'active'
     ORDER BY c.class_name, s.last_name, s.first_name",
    $params
);

$filtered = [];
$totalStudents = $totalExpected = $totalCollected = $totalOutstanding = 0;

foreach ($students as $stu) {
    $sid = $stu['student_id'];

    $bursary = DB::fetchOne("SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'", [$sid, $yearId]);
    $hasBursary = $bursary ? true : false;

    $paidRow = DB::fetchOne("SELECT COALESCE(SUM(amount_paid), 0) AS total FROM fee_payments WHERE student_id = ? AND term_id = ?", [$sid, $termId]);
    $paid = (float)($paidRow['total'] ?? 0);

    $balance = $hasBursary ? 0 : max(0, $feeAmount - $paid);

    if ($hasBursary) {
        $statusLabel = 'Bursary';
        $badgeClass  = 'badge-bursary';
    } elseif ($balance == 0) {
        $statusLabel = 'Fully Paid';
        $badgeClass  = 'badge-success';
    } elseif ($paid > 0) {
        $statusLabel = 'Partial';
        $badgeClass  = 'badge-warning';
    } else {
        $statusLabel = 'Unpaid';
        $badgeClass  = 'badge-danger';
    }

    // Status filter
    $keep = true;
    if ($statusFilter === 'paid' && $balance > 0) $keep = false;
    if ($statusFilter === 'unpaid' && $balance == 0) $keep = false;
    if ($statusFilter === 'partial' && !($paid > 0 && $balance > 0 && !$hasBursary)) $keep = false;

    if ($keep) {
        $stu['paid']         = $paid;
        $stu['balance']      = $balance;
        $stu['status_label'] = $statusLabel;
        $stu['status_class'] = $badgeClass;
        $filtered[] = $stu;

        $totalStudents++;
        $totalExpected += $feeAmount;
        $totalCollected += ($hasBursary ? $feeAmount : $paid);
        $totalOutstanding += $balance;
    }
}

// Back link for admin / bursar
$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/bursar/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Balances — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f4f7fa; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1300px; margin:30px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .back-link:hover { text-decoration:underline; }
        .filter-bar { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px; align-items:center; }
        .btn { padding:8px 16px; border-radius:20px; text-decoration:none; font-weight:600; font-size:0.9rem; transition:all 0.3s; border:2px solid transparent; }
        .btn-default { background:#ecf0f1; color:#2c3e50; }
        .btn-default:hover, .btn.active { background:#2c3e50; color:#fff; border-color:#2c3e50; }
        .btn.active { background:#2c3e50; color:#fff; }
        .status-filters { display:flex; gap:10px; margin-left:auto; }
        .summary-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:15px; margin-bottom:25px; }
        .summary-card { background:#fff; border-radius:10px; padding:20px; text-align:center; box-shadow:0 2px 8px rgba(0,0,0,0.06); }
        .summary-card h3 { margin:0 0 8px; font-size:0.8rem; text-transform:uppercase; color:#888; }
        .summary-card .value { font-size:1.8rem; font-weight:700; color:#333; }
        table { width:100%; border-collapse:collapse; background:#fff; border-radius:10px; overflow:hidden; box-shadow:0 2px 8px rgba(0,0,0,0.06); }
        th, td { padding:12px 10px; text-align:left; border-bottom:1px solid #eee; }
        th { background:#2c3e50; color:#fff; font-weight:600; }
        .badge { display:inline-block; padding:3px 12px; border-radius:12px; font-size:0.8rem; font-weight:600; color:#fff; }
        .badge-success { background:#27ae60; }
        .badge-warning { background:#f39c12; color:#333; }
        .badge-danger  { background:#e74c3c; }
        .badge-bursary { background:#3498db; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Student Balances</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <!-- Filters -->
    <div class="filter-bar">
        <a href="?class=all&status=<?= $statusFilter ?>" class="btn <?= $classFilter=='all' ? 'active' : 'btn-default' ?>">All Classes</a>
        <a href="?class=F1&status=<?= $statusFilter ?>" class="btn <?= $classFilter=='F1' ? 'active' : 'btn-default' ?>">Form 1</a>
        <a href="?class=F2&status=<?= $statusFilter ?>" class="btn <?= $classFilter=='F2' ? 'active' : 'btn-default' ?>">Form 2</a>
        <a href="?class=F3&status=<?= $statusFilter ?>" class="btn <?= $classFilter=='F3' ? 'active' : 'btn-default' ?>">Form 3</a>
        <a href="?class=F4&status=<?= $statusFilter ?>" class="btn <?= $classFilter=='F4' ? 'active' : 'btn-default' ?>">Form 4</a>

        <div class="status-filters">
            <a href="?class=<?= $classFilter ?>&status=all" class="btn <?= $statusFilter=='all' ? 'active' : 'btn-default' ?>">All</a>
            <a href="?class=<?= $classFilter ?>&status=paid" class="btn <?= $statusFilter=='paid' ? 'active' : 'btn-default' ?>">Paid</a>
            <a href="?class=<?= $classFilter ?>&status=unpaid" class="btn <?= $statusFilter=='unpaid' ? 'active' : 'btn-default' ?>">Unpaid</a>
            <a href="?class=<?= $classFilter ?>&status=partial" class="btn <?= $statusFilter=='partial' ? 'active' : 'btn-default' ?>">Partial</a>
        </div>
    </div>

    <!-- Summary -->
    <div class="summary-grid">
        <div class="summary-card"><h3>Total Students</h3><div class="value"><?= $totalStudents ?></div></div>
        <div class="summary-card"><h3>Expected Fee</h3><div class="value">MK<?= number_format($totalExpected, 2) ?></div></div>
        <div class="summary-card"><h3>Total Collected</h3><div class="value">MK<?= number_format($totalCollected, 2) ?></div></div>
        <div class="summary-card"><h3>Outstanding</h3><div class="value">MK<?= number_format($totalOutstanding, 2) ?></div></div>
    </div>

    <!-- Table -->
    <table>
        <thead>
            <tr>
                <th>Student Name</th>
                <th>Reg No</th>
                <th>Class</th>
                <th>Fee (MK)</th>
                <th>Paid (MK)</th>
                <th>Balance (MK)</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($filtered)): ?>
                <?php foreach ($filtered as $stu): ?>
                <tr>
                    <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                    <td><?= e($stu['registration_number']) ?></td>
                    <td><?= e($stu['class_name']) ?></td>
                    <td><?= number_format($feeAmount, 2) ?></td>
                    <td><?= number_format($stu['paid'], 2) ?></td>
                    <td><?= number_format($stu['balance'], 2) ?></td>
                    <td><span class="badge <?= $stu['status_class'] ?>"><?= e($stu['status_label']) ?></span></td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="7">No students match the selected filters.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
</body>
</html>