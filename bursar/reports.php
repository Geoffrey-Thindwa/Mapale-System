<?php
/**
 * Financial Reports — Bursar / Admin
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

// ----- DAILY COLLECTION REPORT -----
$startDate = $_GET['start'] ?? date('Y-m-01');
$endDate   = $_GET['end']   ?? date('Y-m-d');

$dailyReport = DB::fetchAll(
    "SELECT payment_date, SUM(amount_paid) AS total_collected, COUNT(*) AS num_payments
     FROM fee_payments
     WHERE payment_date BETWEEN ? AND ?
     GROUP BY payment_date
     ORDER BY payment_date",
    [$startDate, $endDate]
);

// ----- MONTHLY COLLECTION CHART (last 12 months) -----
$monthlyData = DB::fetchAll(
    "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS month,
            SUM(amount_paid) AS total
     FROM fee_payments
     WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
     GROUP BY month
     ORDER BY month"
);
$chartLabels = json_encode(array_column($monthlyData, 'month'));
$chartValues = json_encode(array_column($monthlyData, 'total'));

// ----- OUTSTANDING FEE REPORT -----
$outstandingStudents = [];
$allStudents = DB::fetchAll(
    "SELECT s.student_id, s.first_name, s.last_name, s.registration_number, c.class_name
     FROM students s
     JOIN student_class_enrollments e ON s.student_id = e.student_id AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
     JOIN classes c ON e.class_id = c.class_id
     WHERE s.status = 'active'
     ORDER BY c.class_name, s.last_name",
    [$yearId]
);
foreach ($allStudents as $stu) {
    $sid = $stu['student_id'];
    $bursary = DB::fetchOne("SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'", [$sid, $yearId]);
    if ($bursary) continue;

    $paid = DB::fetchOne("SELECT COALESCE(SUM(amount_paid), 0) AS total FROM fee_payments WHERE student_id = ? AND term_id = ?", [$sid, $termId]);
    $paid = (float)($paid['total'] ?? 0);
    $balance = max(0, $feeAmount - $paid);
    if ($balance > 0) {
        $stu['paid'] = $paid;
        $stu['balance'] = $balance;
        $outstandingStudents[] = $stu;
    }
}

$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/bursar/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financial Reports — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f4f7fa; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1200px; margin:30px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .card { background:#fff; border-radius:10px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); margin-bottom:25px; }
        .card h3 { margin-top:0; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:12px 10px; text-align:left; border-bottom:1px solid #eee; }
        th { background:#2c3e50; color:#fff; font-weight:600; }
        .form-inline { display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-bottom:15px; }
        .form-inline input, .form-inline button { padding:8px 12px; border-radius:5px; border:1px solid #ccc; }
        .form-inline button { background:#2c3e50; color:#fff; border:none; cursor:pointer; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Financial Reports</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <!-- Daily Collection Report -->
    <div class="card">
        <h3>Daily Collection Report</h3>
        <form method="get" class="form-inline">
            <label>From:</label>
            <input type="date" name="start" value="<?= e($startDate) ?>">
            <label>To:</label>
            <input type="date" name="end" value="<?= e($endDate) ?>">
            <button type="submit">Filter</button>
        </form>
        <table>
            <thead><tr><th>Date</th><th>Total Collected</th><th>Number of Payments</th></tr></thead>
            <tbody>
                <?php if (!empty($dailyReport)): ?>
                    <?php foreach ($dailyReport as $day): ?>
                        <tr>
                            <td><?= e(date('d M Y', strtotime($day['payment_date']))) ?></td>
                            <td>MK<?= number_format($day['total_collected'], 2) ?></td>
                            <td><?= $day['num_payments'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="3">No payments in this period.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Monthly Collection Chart -->
    <div class="card">
        <h3>Monthly Collection (Last 12 Months)</h3>
        <canvas id="monthlyChart" height="150"></canvas>
    </div>

    <!-- Outstanding Fee Report -->
    <div class="card">
        <h3>Outstanding Fees (Partial / Unpaid)</h3>
        <?php if (!empty($outstandingStudents)): ?>
        <table>
            <thead><tr><th>Student</th><th>Reg No</th><th>Class</th><th>Paid</th><th>Balance</th></tr></thead>
            <tbody>
                <?php foreach ($outstandingStudents as $stu): ?>
                    <tr>
                        <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                        <td><?= e($stu['registration_number']) ?></td>
                        <td><?= e($stu['class_name']) ?></td>
                        <td>MK<?= number_format($stu['paid'], 2) ?></td>
                        <td>MK<?= number_format($stu['balance'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
            <p>All students have paid in full (or have bursaries).</p>
        <?php endif; ?>
    </div>
</div>

<script>
    const monthlyLabels = <?= $chartLabels ?>;
    const monthlyData = <?= $chartValues ?>;
    new Chart(document.getElementById('monthlyChart'), {
        type: 'bar',
        data: {
            labels: monthlyLabels,
            datasets: [{
                label: 'Collected (MK)',
                data: monthlyData,
                backgroundColor: '#27ae60'
            }]
        },
        options: {
            responsive: true,
            scales: { y: { beginAtZero: true } }
        }
    });
</script>
</body>
</html>