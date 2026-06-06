<?php
/**
 * Bursar Dashboard
 * Financial overview, expenditures, and quick actions.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
requireRole(['bursar', 'admin']);

$userId = $_SESSION['user_id'];
$error = '';
$success = '';

// ----- HANDLE EXPENDITURE FORM SUBMISSION -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_expense') {
    validateCsrf();

    $category    = clean($_POST['category'] ?? '');
    $description = clean($_POST['description'] ?? '');
    $amount      = (float)($_POST['amount'] ?? 0);
    $expenseDate = $_POST['expense_date'] ?? '';
    $reference   = clean($_POST['reference_number'] ?? '');
    $notes       = clean($_POST['notes'] ?? '');

    // Validation
    if (empty($category) || empty($description) || $amount <= 0 || empty($expenseDate)) {
        $error = 'Please fill in all required fields correctly.';
    } else {
        DB::execute(
            "INSERT INTO expenditures (category, description, amount, expense_date, recorded_by, reference_number, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$category, $description, $amount, $expenseDate, $userId, $reference, $notes]
        );
        $success = 'Expenditure recorded successfully.';
    }
}

// ----- CURRENT ACADEMIC YEAR & TERM -----
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
$termId = $currentTerm['term_id'] ?? null;

// ----- STATISTICS -----
$fee = DB::fetchOne("SELECT amount FROM fees WHERE is_current = 1");
$feeAmount = $fee ? (float)$fee['amount'] : 0;

// Enrolled students
$totalStudents = 0;
if ($yearId) {
    $result = DB::fetchOne(
        "SELECT COUNT(*) AS cnt FROM student_class_enrollments
         WHERE year_id = ? AND status IN ('active','promoted','repeated')",
        [$yearId]
    );
    $totalStudents = (int)($result['cnt'] ?? 0);
}

// Collected, outstanding, fully paid, bursary
$totalCollected = 0;
$totalOutstanding = 0;
$fullyPaidCount = 0;
$bursaryCount = 0;

if ($termId && $yearId) {
    $enrolled = DB::fetchAll(
        "SELECT student_id FROM student_class_enrollments
         WHERE year_id = ? AND status IN ('active','promoted','repeated')",
        [$yearId]
    );

    $collectedRow = DB::fetchOne(
        "SELECT COALESCE(SUM(amount_paid), 0) AS total FROM fee_payments WHERE term_id = ?",
        [$termId]
    );
    $totalCollected = (float)($collectedRow['total'] ?? 0);

    $bursaryRow = DB::fetchOne(
        "SELECT COUNT(*) AS cnt FROM bursary_records WHERE year_id = ? AND status = 'active'",
        [$yearId]
    );
    $bursaryCount = (int)($bursaryRow['cnt'] ?? 0);

    $outstanding = 0;
    $paidCount = 0;
    foreach ($enrolled as $enr) {
        $sid = $enr['student_id'];
        $hasBursary = DB::fetchOne(
            "SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
            [$sid, $yearId]
        );
        if ($hasBursary) {
            $paidCount++;
            continue;
        }
        $paidRow = DB::fetchOne(
            "SELECT COALESCE(SUM(amount_paid), 0) AS total FROM fee_payments WHERE student_id = ? AND term_id = ?",
            [$sid, $termId]
        );
        $paid = (float)($paidRow['total'] ?? 0);
        $balance = max(0, $feeAmount - $paid);
        $outstanding += $balance;
        if ($balance == 0) $paidCount++;
    }
    $totalOutstanding = $outstanding;
    $fullyPaidCount = $paidCount;
}

// ----- TOTAL EXPENDITURE (all records) -----
$totalExpenditure = 0;
$expRow = DB::fetchOne("SELECT COALESCE(SUM(amount), 0) AS total FROM expenditures", []);
$totalExpenditure = (float)($expRow['total'] ?? 0);

$netBalance = $totalCollected - $totalExpenditure;

// ----- RECENT EXPENDITURES (last 5) -----
$recentExpenses = DB::fetchAll(
    "SELECT e.category, e.description, e.amount, e.expense_date, e.reference_number
     FROM expenditures e
     ORDER BY e.expense_date DESC, e.expense_id DESC
     LIMIT 5"
);

// ----- PER-CLASS DATA FOR CHART -----
$classData = [];
if ($yearId && $termId) {
    $classes = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");
    foreach ($classes as $cls) {
        $classId = $cls['class_id'];
        $className = $cls['class_name'];
        $students = DB::fetchAll(
            "SELECT student_id FROM student_class_enrollments
             WHERE class_id = ? AND year_id = ? AND status IN ('active','promoted','repeated')",
            [$classId, $yearId]
        );
        $collected = 0;
        $expected = 0;
        foreach ($students as $s) {
            $sid = $s['student_id'];
            $burs = DB::fetchOne(
                "SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
                [$sid, $yearId]
            );
            if ($burs) {
                $collected += $feeAmount;
                $expected += $feeAmount;
                continue;
            }
            $paidAmt = DB::fetchOne(
                "SELECT COALESCE(SUM(amount_paid), 0) AS total FROM fee_payments WHERE student_id = ? AND term_id = ?",
                [$sid, $termId]
            );
            $paid = (float)($paidAmt['total'] ?? 0);
            $collected += $paid;
            $expected += $feeAmount;
        }
        $outstanding = max(0, $expected - $collected);
        $classData[] = [
            'class_name'  => $className,
            'collected'   => $collected,
            'outstanding' => $outstanding,
            'expected'    => $expected
        ];
    }
}

$chartLabels = json_encode(array_column($classData, 'class_name'));
$chartCollected = json_encode(array_column($classData, 'collected'));
$chartOutstanding = json_encode(array_column($classData, 'outstanding'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Bursar Dashboard — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        body {
            margin: 0;
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #f4f7fa;
        }
        .header {
            background: #2c3e50;
            color: #fff;
            padding: 15px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .header h1 { margin: 0; font-size: 1.3rem; }
        .header a { color: #fff; text-decoration: none; font-weight: 600; }
        .container { max-width: 1200px; margin: 30px auto; padding: 0 20px; }

        /* Quick actions */
        .quick-actions { display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 30px; }
        .quick-actions a {
            padding: 12px 24px; background: #2c3e50; color: #fff;
            text-decoration: none; border-radius: 8px; font-weight: 600;
            transition: background 0.3s;
        }
        .quick-actions a:hover { background: #1a252f; }

        /* Animated stat cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: #fff;
            border-radius: 10px;
            padding: 20px 15px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            animation: fadeInUp 0.6s ease-out;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px rgba(0,0,0,0.1);
        }
        .stat-card h3 {
            margin: 0 0 12px;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #888;
        }
        .stat-card .value {
            font-size: 1.8rem;
            font-weight: 700;
            color: #333;
            margin-bottom: 4px;
        }
        .stat-card .sub-text {
            font-size: 0.75rem;
            color: #999;
            margin-top: 5px;
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .card {
            background: #fff;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            margin-bottom: 25px;
        }
        .card h3 { margin-top: 0; color: #333; }

        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 12px 10px; text-align: left; border-bottom: 1px solid #eee; }
        th { background: #2c3e50; color: #fff; font-weight: 600; }

        /* Modal */
        .modal-overlay {
            display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center;
        }
        .modal {
            background: #fff; border-radius: 10px; padding: 30px; width: 90%; max-width: 500px;
            position: relative; animation: fadeInUp 0.3s ease-out;
        }
        .modal h3 { margin-top: 0; }
        .modal .close-btn {
            position: absolute; top: 15px; right: 20px; cursor: pointer;
            font-size: 1.2rem; background: none; border: none; color: #888;
        }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 600; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box;
        }
        button[type="submit"] {
            padding: 10px 20px; background: #27ae60; color: #fff; border: none;
            border-radius: 5px; font-weight: 600; cursor: pointer;
        }
        .alert {
            padding: 12px; border-radius: 5px; margin-bottom: 15px;
        }
        .alert-success { background: #d4edda; color: #155724; }
        .alert-error { background: #f8d7da; color: #721c24; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Bursar Dashboard</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <!-- Quick Actions -->
    <div class="quick-actions">
        <a href="<?= BASE_PATH ?>/bursar/payments.php">Record Payment</a>
        <a href="<?= BASE_PATH ?>/bursar/bursaries.php">Manage Bursaries</a>
        <a href="<?= BASE_PATH ?>/bursar/balances.php">Student Balances</a>
        <a href="<?= BASE_PATH ?>/bursar/reports.php">Financial Reports</a>
        <a href="<?= BASE_PATH ?>/bursar/payment_check.php">Payment Check</a>
        <a href="<?= BASE_PATH ?>/bursar/register_student.php">🆕 Register Student</a>
        <a href="#" onclick="openExpenseModal(); return false;">+ Add Expense</a>
    </div>

    <!-- Alert Messages -->
    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
    <?php endif; ?>

    <!-- Statistics Row 1 -->
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Current Term Fee</h3>
            <div class="value">MK<?= number_format($feeAmount, 2) ?></div>
        </div>
        <div class="stat-card">
            <h3>Enrolled Students</h3>
            <div class="value"><?= $totalStudents ?></div>
        </div>
        <div class="stat-card">
            <h3>Collected This Term</h3>
            <div class="value">MK<?= number_format($totalCollected, 2) ?></div>
        </div>
        <div class="stat-card">
            <h3>Outstanding</h3>
            <div class="value">MK<?= number_format($totalOutstanding, 2) ?></div>
        </div>
    </div>

    <!-- Statistics Row 2 -->
    <div class="stats-grid">
        <div class="stat-card">
            <h3>Fully Paid</h3>
            <div class="value"><?= $fullyPaidCount ?></div>
            <div class="sub-text">(incl. bursary)</div>
        </div>
        <div class="stat-card">
            <h3>Bursary Students</h3>
            <div class="value"><?= $bursaryCount ?></div>
        </div>
        <div class="stat-card">
            <h3>Total Expenditure</h3>
            <div class="value">MK<?= number_format($totalExpenditure, 2) ?></div>
        </div>
        <div class="stat-card">
            <h3>Net Balance</h3>
            <div class="value" style="color: <?= $netBalance >= 0 ? '#27ae60' : '#e74c3c' ?>">
                MK<?= number_format($netBalance, 2) ?>
            </div>
        </div>
    </div>

    <!-- Bar Chart -->
    <div class="card">
        <h3>Collected vs Outstanding per Class</h3>
        <canvas id="classChart" height="150"></canvas>
    </div>

    <!-- Recent Expenditures -->
    <div class="card">
        <h3>Recent Expenditures</h3>
        <?php if (!empty($recentExpenses)): ?>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Category</th>
                    <th>Description</th>
                    <th>Amount</th>
                    <th>Reference</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentExpenses as $exp): ?>
                <tr>
                    <td><?= e(date('d M Y', strtotime($exp['expense_date']))) ?></td>
                    <td><?= e($exp['category']) ?></td>
                    <td><?= e($exp['description']) ?></td>
                    <td>MK<?= number_format($exp['amount'], 2) ?></td>
                    <td><?= e($exp['reference_number'] ?? '—') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
            <p>No expenditures recorded yet.</p>
        <?php endif; ?>
    </div>
</div>

<!-- Add Expenditure Modal -->
<div class="modal-overlay" id="expenseModal">
    <div class="modal">
        <button class="close-btn" onclick="closeExpenseModal()">&times;</button>
        <h3>Record Expenditure</h3>
        <form method="POST" action="">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="add_expense">

            <div class="form-group">
                <label for="category">Category *</label>
                <select id="category" name="category" required>
                    <option value="">Select...</option>
                    <option value="Utilities">Utilities</option>
                    <option value="Salaries">Salaries</option>
                    <option value="Maintenance">Maintenance</option>
                    <option value="Supplies">Supplies</option>
                    <option value="Transport">Transport</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="form-group">
                <label for="description">Description *</label>
                <input type="text" id="description" name="description" required>
            </div>

            <div class="form-group">
                <label for="amount">Amount (MK) *</label>
                <input type="number" id="amount" name="amount" step="0.01" min="0.01" required>
            </div>

            <div class="form-group">
                <label for="expense_date">Date *</label>
                <input type="date" id="expense_date" name="expense_date" required value="<?= date('Y-m-d') ?>">
            </div>

            <div class="form-group">
                <label for="reference_number">Reference Number</label>
                <input type="text" id="reference_number" name="reference_number">
            </div>

            <div class="form-group">
                <label for="notes">Notes</label>
                <textarea id="notes" name="notes" rows="2"></textarea>
            </div>

            <button type="submit">Save Expenditure</button>
        </form>
    </div>
</div>

<script>
    // Chart
    const labels = <?= $chartLabels ?>;
    const collected = <?= $chartCollected ?>;
    const outstanding = <?= $chartOutstanding ?>;
    new Chart(document.getElementById('classChart'), {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [
                { label: 'Collected (MK)', data: collected, backgroundColor: '#27ae60' },
                { label: 'Outstanding (MK)', data: outstanding, backgroundColor: '#e74c3c' }
            ]
        },
        options: {
            responsive: true,
            scales: {
                y: { beginAtZero: true, title: { display: true, text: 'Amount (MK)' } }
            }
        }
    });

    // Modal
    function openExpenseModal() {
        document.getElementById('expenseModal').style.display = 'flex';
    }
    function closeExpenseModal() {
        document.getElementById('expenseModal').style.display = 'none';
    }
    window.onclick = function(event) {
        const modal = document.getElementById('expenseModal');
        if (event.target === modal) modal.style.display = 'none';
    }
</script>
</body>
</html>