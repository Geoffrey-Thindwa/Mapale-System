<?php
/**
 * Admin – Archived Students (Graduates)
 * Grouped by graduation year, expandable full academic history, payments, attendance.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

if (!isLoggedIn() || getUserRole() !== 'admin') {
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}

// Fetch all archived students with graduation year
$allArchived = DB::fetchAll(
    "SELECT sa.*, y.year_label AS graduation_year
     FROM student_archive sa
     JOIN academic_years y ON sa.graduation_year_id = y.year_id
     ORDER BY y.start_date DESC, sa.full_name"
);

// Group by graduation_year
$grouped = [];
foreach ($allArchived as $a) {
    $grouped[$a['graduation_year']][] = $a;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Archived Students — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f1f5f9; color:#1e293b; }
        .header { background:#0f172a; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .container { max-width:1300px; margin:30px auto; padding:0 20px; }
        .card { background:#fff; border-radius:12px; padding:25px; box-shadow:0 4px 12px rgba(0,0,0,0.05); margin-bottom:25px; }
        .btn { padding:10px 20px; border:none; border-radius:8px; font-weight:600; cursor:pointer; text-decoration:none; display:inline-block; }
        .btn-primary { background:#3b82f6; color:#fff; }
        table { width:100%; border-collapse:collapse; margin-top:10px; }
        th, td { padding:10px 12px; text-align:left; border-bottom:1px solid #e2e8f0; }
        th { background:#f8fafc; font-weight:600; color:#334155; }
        .expand-btn { background:none; border:none; cursor:pointer; font-size:1.2rem; color:#3b82f6; }
        .history-row { display:none; background:#f8fafc; }
        .history-table { width:100%; margin:10px 0; }
        .history-table th, .history-table td { padding:6px 8px; font-size:0.9rem; }
        .year-header { background:#e2e8f0; font-weight:bold; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Archived Students</h1>
    <a href="../auth/logout.php" style="color:#fff; text-decoration:none;">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="btn btn-primary" style="margin-bottom:20px;">← Back to Dashboard</a>

    <div class="card">
        <h3>Graduated &amp; Archived Students</h3>
        <?php if (empty($grouped)): ?>
            <p>No archived students yet.</p>
        <?php else: ?>
            <?php foreach ($grouped as $year => $students): ?>
                <h4 style="margin:20px 0 10px;"><?= e($year) ?></h4>
                <table>
                    <thead>
                        <tr>
                            <th></th>
                            <th>#</th>
                            <th>Full Name</th>
                            <th>Reg Number</th>
                            <th>Gender</th>
                            <th>DOB</th>
                            <th>Guardian</th>
                            <th>Phone</th>
                            <th>Archived On</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $i = 1; foreach ($students as $a): 
                            $enrollmentHistory = json_decode($a['enrollment_history'] ?? '', true) ?: [];
                            $academicHistory  = json_decode($a['academic_record'] ?? '', true) ?: [];
                            $paymentHistory   = json_decode($a['payment_history'] ?? '', true) ?: [];
                            $attendanceHistory = json_decode($a['attendance_summary'] ?? '', true) ?: [];
                        ?>
                        <tr>
                            <td>
                                <button class="expand-btn" onclick="toggleHistory(<?= $a['archive_id'] ?>)">▶</button>
                            </td>
                            <td><?= $i++ ?></td>
                            <td><?= e($a['full_name']) ?></td>
                            <td><?= e($a['registration_number']) ?></td>
                            <td><?= e($a['gender']) ?></td>
                            <td><?= e(formatDate($a['date_of_birth'])) ?></td>
                            <td><?= e($a['guardian_name'] ?? '—') ?></td>
                            <td><?= e($a['guardian_phone'] ?? '—') ?></td>
                            <td><?= e(formatDate($a['archived_at'])) ?></td>
                        </tr>
                        <tr class="history-row" id="history-<?= $a['archive_id'] ?>">
                            <td colspan="9">
                                <!-- Enrollment History -->
                                <strong>Enrollment History</strong>
                                <?php if ($enrollmentHistory): ?>
                                    <ul>
                                        <?php foreach ($enrollmentHistory as $enr): ?>
                                            <li><?= e($enr['year_label'] . ' - ' . $enr['class_name']) ?> (since <?= e(formatDate($enr['enrollment_date'])) ?>)</li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <p>No enrollment data.</p>
                                <?php endif; ?>

                                <!-- Academic Performance -->
                                <strong>Academic Performance</strong>
                                <?php if ($academicHistory): ?>
                                    <?php foreach ($academicHistory as $yearData): ?>
                                        <div style="margin-left:20px; margin-top:10px;">
                                            <strong><?= e($yearData['year_label']) ?> (<?= e($yearData['class']) ?>)</strong>
                                            <?php foreach ($yearData['terms'] as $term): ?>
                                                <div style="margin-left:20px; margin-top:5px;">
                                                    <em>Term <?= $term['term_number'] ?></em>
                                                    <table class="history-table">
                                                        <thead><tr><th>Subject</th><th>Score</th><th>Grade</th></tr></thead>
                                                        <tbody>
                                                            <?php foreach ($term['subjects'] as $sub): ?>
                                                                <tr>
                                                                    <td><?= e($sub['subject_name']) ?></td>
                                                                    <td><?= $sub['score'] ?>%</td>
                                                                    <td><?= e($sub['grade']) ?></td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p>No academic records.</p>
                                <?php endif; ?>

                                <!-- Payment History -->
                                <strong>Payment History</strong>
                                <?php if ($paymentHistory): ?>
                                    <table class="history-table">
                                        <thead><tr><th>Date</th><th>Amount</th><th>Method</th><th>Reference</th><th>Term</th><th>Year</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($paymentHistory as $pay): ?>
                                                <tr>
                                                    <td><?= e(formatDate($pay['payment_date'])) ?></td>
                                                    <td>MK<?= number_format($pay['amount_paid'], 2) ?></td>
                                                    <td><?= e($pay['payment_method']) ?></td>
                                                    <td><?= e($pay['reference_number'] ?? '—') ?></td>
                                                    <td>Term <?= $pay['term_number'] ?></td>
                                                    <td><?= e($pay['year_label']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php else: ?>
                                    <p>No payment records.</p>
                                <?php endif; ?>

                                <!-- Attendance Summary -->
                                <strong>Attendance</strong>
                                <?php if ($attendanceHistory): ?>
                                    <p><?= count($attendanceHistory) ?> records. <small>(Click to expand)</small></p>
                                    <details>
                                        <summary>Show attendance</summary>
                                        <table class="history-table">
                                            <thead><tr><th>Date</th><th>Class</th><th>Status</th></tr></thead>
                                            <tbody>
                                                <?php foreach ($attendanceHistory as $att): ?>
                                                    <tr>
                                                        <td><?= e($att['attendance_date']) ?></td>
                                                        <td><?= e($att['class_name']) ?></td>
                                                        <td><?= $att['status'] == 1 ? 'Present' : 'Absent' ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </details>
                                <?php else: ?>
                                    <p>No attendance records.</p>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
    function toggleHistory(archiveId) {
        const row = document.getElementById('history-' + archiveId);
        const btn = document.querySelector('tr:has(button.expand-btn[onclick*="' + archiveId + '"]) .expand-btn');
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