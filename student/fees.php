<?php
/**
 * Student Fee Details – Admin‑safe
 * Shows current term status and full payment history.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
allowRole('student');          // admin allowed, login checked

// ----- ADMIN: show placeholder with back link -----
if (getUserRole() === 'admin') {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Fee Details — <?= e(APP_SHORT) ?></title>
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
            <h2>💵 Fee Details</h2>
            <p>You are viewing this page as an administrator.<br>Use the button below to return to the Admin Dashboard.</p>
            <a href="../admin/dashboard.php" class="btn-back">← Back to Admin Dashboard</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ========== STUDENT CODE ==========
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

$studentId = $student['student_id'];
$fullName  = $student['first_name'] . ' ' . $student['last_name'];
$regNumber = $student['registration_number'];

// ----- CURRENT ACADEMIC YEAR & TERM -----
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
$termId = $currentTerm['term_id'] ?? null;

// ----- CURRENT FEE -----
$fee = DB::fetchOne("SELECT amount FROM fees WHERE is_current = 1");
$feeAmount = $fee ? (float)$fee['amount'] : 0;

// ----- PAYMENTS FOR CURRENT TERM -----
$totalPaid = 0;
if ($termId) {
    $paid = DB::fetchOne(
        "SELECT COALESCE(SUM(amount_paid), 0) AS total
         FROM fee_payments WHERE student_id = ? AND term_id = ?",
        [$studentId, $termId]
    );
    $totalPaid = (float)($paid['total'] ?? 0);
}

// Bursary check
$bursary = DB::fetchOne(
    "SELECT * FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
    [$studentId, $yearId]
);
$bursaryActive = $bursary ? true : false;

// Balance and status
$balance = $bursaryActive ? 0 : max(0, $feeAmount - $totalPaid);

if ($bursaryActive) {
    $paymentStatus = 'Bursary';
    $statusColor   = '#17a2b8';
} elseif ($balance == 0 && $feeAmount > 0) {
    $paymentStatus = 'Fully Paid';
    $statusColor   = '#28a745';
} elseif ($totalPaid > 0) {
    $paymentStatus = 'Partial';
    $statusColor   = '#ffc107';
} else {
    $paymentStatus = 'Unpaid';
    $statusColor   = '#dc3545';
}

// ----- PAYMENT HISTORY (ALL TERMS) -----
$paymentHistory = DB::fetchAll(
    "SELECT fp.amount_paid, fp.payment_date, fp.payment_method, fp.reference_number,
            t.term_number, y.year_label
     FROM fee_payments fp
     JOIN terms t ON fp.term_id = t.term_id
     JOIN academic_years y ON t.year_id = y.year_id
     WHERE fp.student_id = ?
     ORDER BY y.year_label DESC, t.term_number DESC",
    [$studentId]
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fee Details — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f4f7fa; }
        .header { background:#667eea; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:960px; margin:30px auto; padding:0 20px; }
        .card { background:#fff; border-radius:10px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); margin-bottom:25px; }
        .status-card { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:20px; }
        .status-item { text-align:center; flex:1; min-width:150px; }
        .status-label { font-size:0.8rem; text-transform:uppercase; letter-spacing:0.5px; color:#888; margin-bottom:8px; }
        .status-value { font-size:1.8rem; font-weight:700; color:#333; margin-bottom:4px; }
        .badge { display:inline-block; padding:4px 14px; border-radius:20px; font-size:0.85rem; font-weight:700; color:#fff; margin-top:5px; }
        table { width:100%; border-collapse:collapse; margin-top:15px; }
        th, td { padding:12px 10px; text-align:left; border-bottom:1px solid #eee; }
        th { background:#667eea; color:#fff; font-weight:600; }
        .back-link { display:inline-block; margin-bottom:15px; color:#667eea; font-weight:600; text-decoration:none; }
        .back-link:hover { text-decoration:underline; }
        .empty-state { text-align:center; color:#999; padding:40px; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Fee Details</h1>
    <a href="../auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="back-link">&larr; Back to Dashboard</a>

    <!-- Current Term Status Card -->
    <div class="card">
        <h3 style="margin-top:0;">Current Term Fee Status</h3>
        <div class="status-card">
            <div class="status-item">
                <div class="status-label">Fee Amount</div>
                <div class="status-value">MK<?= number_format($feeAmount, 2) ?></div>
            </div>
            <div class="status-item">
                <div class="status-label">Total Paid</div>
                <div class="status-value">MK<?= number_format($totalPaid, 2) ?></div>
            </div>
            <div class="status-item">
                <div class="status-label">Balance</div>
                <div class="status-value">MK<?= number_format($balance, 2) ?></div>
            </div>
            <div class="status-item">
                <div class="status-label">Status</div>
                <div>
                    <span class="badge" style="background:<?= $statusColor ?>">
                        <?= e($paymentStatus) ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Payment History -->
    <div class="card">
        <h3 style="margin-top:0;">Payment History</h3>
        <?php if (!empty($paymentHistory)): ?>
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Amount Paid</th>
                        <th>Method</th>
                        <th>Reference</th>
                        <th>Term</th>
                        <th>Academic Year</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paymentHistory as $p): ?>
                        <tr>
                            <td><?= e(date('d M Y', strtotime($p['payment_date']))) ?></td>
                            <td>MK<?= number_format($p['amount_paid'], 2) ?></td>
                            <td><?= e($p['payment_method']) ?></td>
                            <td><?= e($p['reference_number'] ?? '—') ?></td>
                            <td>Term <?= $p['term_number'] ?></td>
                            <td><?= e($p['year_label']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="empty-state">No payment records found.</div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>