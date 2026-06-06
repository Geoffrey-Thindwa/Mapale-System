<?php
/**
 * Payment Check — Bursar / Admin
 * View payment history per student with class filter and search.
 * Admin back‑link goes to Admin Dashboard.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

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
$searchQuery  = trim($_GET['q'] ?? '');

$baseWhere = "e.year_id = ? AND e.status IN ('active','promoted','repeated')";
$params = [$yearId];

if ($classFilter !== 'all') {
    $classRow = DB::fetchOne("SELECT class_id FROM classes WHERE class_name = ?", [strtoupper($classFilter)]);
    if ($classRow) {
        $baseWhere .= " AND e.class_id = ?";
        $params[] = $classRow['class_id'];
    }
}

if (!empty($searchQuery)) {
    $baseWhere .= " AND (CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR s.registration_number LIKE ?)";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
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

// For each student, get payment summary and payment history
foreach ($students as &$stu) {
    $sid = $stu['student_id'];

    // Bursary?
    $bursary = DB::fetchOne(
        "SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
        [$sid, $yearId]
    );
    $hasBursary = $bursary ? true : false;

    // Payment history
    $history = DB::fetchAll(
        "SELECT fp.amount_paid, fp.payment_date, fp.payment_method, fp.reference_number
         FROM fee_payments fp
         WHERE fp.student_id = ? AND fp.term_id = ?
         ORDER BY fp.payment_date, fp.payment_id",
        [$sid, $termId]
    );

    // Compute running total and status
    $runningTotal = 0;
    $paymentRows = [];
    foreach ($history as $pay) {
        $runningTotal += (float)$pay['amount_paid'];
        $remaining = max(0, $feeAmount - $runningTotal);
        $paymentRows[] = [
            'date'      => $pay['payment_date'],
            'amount'    => (float)$pay['amount_paid'],
            'method'    => $pay['payment_method'],
            'reference' => $pay['reference_number'],
            'running'   => $runningTotal,
            'balance'   => $remaining,
            'cleared'   => ($remaining == 0 && $runningTotal >= $feeAmount)
        ];
    }

    $stu['has_bursary']   = $hasBursary;
    $stu['total_paid']    = $hasBursary ? $feeAmount : $runningTotal;
    $stu['balance']       = $hasBursary ? 0 : max(0, $feeAmount - $runningTotal);
    $stu['payment_history'] = $paymentRows;
    $stu['status_label']  = $hasBursary ? 'Bursary' : ($stu['balance'] == 0 ? 'Fully Paid' : ($runningTotal > 0 ? 'Partial' : 'Unpaid'));
}
unset($stu);

// ----- DYNAMIC BACK LINK -----
$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/bursar/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Check — <?= e(APP_SHORT) ?></title>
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
        .search-bar { display:flex; gap:10px; margin-bottom:20px; }
        .search-bar input { flex:1; padding:10px; border:1px solid #ddd; border-radius:20px; }
        .search-bar button { padding:10px 20px; background:#2c3e50; color:#fff; border:none; border-radius:20px; font-weight:600; cursor:pointer; }
        table { width:100%; border-collapse:collapse; background:#fff; border-radius:10px; overflow:hidden; box-shadow:0 2px 8px rgba(0,0,0,0.06); }
        th, td { padding:12px 10px; text-align:left; border-bottom:1px solid #eee; }
        th { background:#2c3e50; color:#fff; font-weight:600; cursor:pointer; }
        .badge { display:inline-block; padding:3px 12px; border-radius:12px; font-size:0.8rem; font-weight:600; color:#fff; }
        .badge-success { background:#27ae60; }
        .badge-warning { background:#f39c12; color:#333; }
        .badge-danger  { background:#e74c3c; }
        .badge-bursary { background:#3498db; }
        .expand-btn { background:none; border:none; color:#2c3e50; cursor:pointer; font-weight:700; font-size:1.1rem; }
        .history-row { display:none; }
        .history-table { width:100%; margin-top:10px; border-collapse:collapse; }
        .history-table th, .history-table td { padding:6px 8px; font-size:0.9rem; }
        .cleared-text { color:#27ae60; font-weight:600; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Payment Check</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <!-- Class Filters -->
    <div class="filter-bar">
        <a href="?class=all&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='all' ? 'active' : 'btn-default' ?>">All Classes</a>
        <a href="?class=F1&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='F1' ? 'active' : 'btn-default' ?>">Form 1</a>
        <a href="?class=F2&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='F2' ? 'active' : 'btn-default' ?>">Form 2</a>
        <a href="?class=F3&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='F3' ? 'active' : 'btn-default' ?>">Form 3</a>
        <a href="?class=F4&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='F4' ? 'active' : 'btn-default' ?>">Form 4</a>
    </div>

    <!-- Search -->
    <div class="search-bar">
        <form method="get" action="">
            <input type="hidden" name="class" value="<?= e($classFilter) ?>">
            <input type="text" name="q" placeholder="Search by name or reg number..." value="<?= e($searchQuery) ?>">
            <button type="submit">Search</button>
        </form>
    </div>

    <!-- Students Table -->
    <table>
        <thead>
            <tr>
                <th></th> <!-- expand icon -->
                <th>Student</th>
                <th>Reg No</th>
                <th>Class</th>
                <th>Fee (MK)</th>
                <th>Total Paid (MK)</th>
                <th>Balance (MK)</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($students)): ?>
                <?php foreach ($students as $index => $stu): ?>
                <tr class="main-row" data-index="<?= $index ?>">
                    <td><button class="expand-btn" onclick="toggleHistory(<?= $index ?>)">▶</button></td>
                    <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                    <td><?= e($stu['registration_number']) ?></td>
                    <td><?= e($stu['class_name']) ?></td>
                    <td><?= number_format($feeAmount, 2) ?></td>
                    <td><?= number_format($stu['total_paid'], 2) ?></td>
                    <td><?= number_format($stu['balance'], 2) ?></td>
                    <td>
                        <span class="badge <?= $stu['status_label'] == 'Fully Paid' ? 'badge-success' : ($stu['status_label'] == 'Bursary' ? 'badge-bursary' : ($stu['status_label'] == 'Partial' ? 'badge-warning' : 'badge-danger')) ?>">
                            <?= e($stu['status_label']) ?>
                        </span>
                    </td>
                </tr>
                <tr class="history-row" id="history-<?= $index ?>">
                    <td colspan="8" style="padding:0;">
                        <?php if ($stu['has_bursary']): ?>
                            <p style="padding:15px;">Bursary student — treated as fully paid for the year.</p>
                        <?php elseif (empty($stu['payment_history'])): ?>
                            <p style="padding:15px;">No payments yet.</p>
                        <?php else: ?>
                            <table class="history-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Amount (MK)</th>
                                        <th>Method</th>
                                        <th>Reference</th>
                                        <th>Running Total (MK)</th>
                                        <th>Balance (MK)</th>
                                        <th>Note</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($stu['payment_history'] as $pay): ?>
                                    <tr>
                                        <td><?= e(date('d M Y', strtotime($pay['date']))) ?></td>
                                        <td><?= number_format($pay['amount'], 2) ?></td>
                                        <td><?= e($pay['method']) ?></td>
                                        <td><?= e($pay['reference'] ?? '—') ?></td>
                                        <td><?= number_format($pay['running'], 2) ?></td>
                                        <td><?= number_format($pay['balance'], 2) ?></td>
                                        <td>
                                            <?php if ($pay['cleared']): ?>
                                                <span class="cleared-text">✔ Balance Cleared</span>
                                            <?php else: ?>
                                                —
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="8">No students found.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
    function toggleHistory(index) {
        const row = document.getElementById('history-' + index);
        const btn = document.querySelector('.main-row[data-index="' + index + '"] .expand-btn');
        if (row.style.display === 'table-row') {
            row.style.display = 'none';
            btn.textContent = '▶';
        } else {
            row.style.display = 'table-row';
            btn.textContent = '▼';
        }
    }
</script>
</body>
</html>