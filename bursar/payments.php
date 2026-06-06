<?php
/**
 * Record Payment — Bursar / Admin
 * Filter students by class and payment status, view totals, and record payments via modal.
 * Corrections (negative amounts) are allowed even for fully paid students.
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

// ----- CURRENT ACADEMIC DATA -----
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
$currentTerm = DB::fetchOne("SELECT * FROM terms WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
$termId = $currentTerm['term_id'] ?? null;

$fee = DB::fetchOne("SELECT amount FROM fees WHERE is_current = 1");
$feeAmount = $fee ? (float)$fee['amount'] : 0;

// ----- HANDLE PAYMENT SUBMISSION -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'record_payment') {
    validateCsrf();

    $studentId  = (int)($_POST['student_id'] ?? 0);
    $amountPaid = (float)($_POST['amount_paid'] ?? 0);
    $paymentDate = $_POST['payment_date'] ?? date('Y-m-d');
    $method     = clean($_POST['payment_method'] ?? '');
    $reference  = clean($_POST['reference_number'] ?? '');
    $notes      = clean($_POST['notes'] ?? '');

    if (!$studentId || $amountPaid == 0) {
        $error = 'Please provide a valid non‑zero amount.';
    } else {
        // Fetch current total paid for this term
        $currentPaidRow = DB::fetchOne(
            "SELECT COALESCE(SUM(amount_paid), 0) AS total FROM fee_payments WHERE student_id = ? AND term_id = ?",
            [$studentId, $termId]
        );
        $currentPaid = (float)($currentPaidRow['total'] ?? 0);

        // Bursary students cannot receive payments
        $bursary = DB::fetchOne(
            "SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
            [$studentId, $yearId]
        );
        if ($bursary) {
            $error = 'Cannot record payment for a bursary student.';
        } else {
            $newPaid = $currentPaid + $amountPaid;

            if ($amountPaid > 0 && $newPaid > $feeAmount) {
                $error = 'Payment exceeds the outstanding balance. Maximum allowed: MK' . number_format($feeAmount - $currentPaid, 2);
            } elseif ($amountPaid < 0 && $newPaid < 0) {
                $error = 'Deduction would result in a negative total paid.';
            } else {
                DB::execute(
                    "INSERT INTO fee_payments (student_id, term_id, amount_paid, payment_date, received_by, payment_method, reference_number, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [$studentId, $termId, $amountPaid, $paymentDate, $userId, $method, $reference, $notes]
                );
                $success = 'Payment recorded successfully.';
            }
        }
    }
}

// ----- FILTER PARAMETERS -----
$classFilter  = $_GET['class'] ?? 'all';
$statusFilter = $_GET['status'] ?? 'all';
$searchQuery  = trim($_GET['q'] ?? '');

// Base WHERE clause
$baseWhere = "e.year_id = ? AND e.status IN ('active','promoted','repeated')";
$params = [$yearId];

// Class filter
$classId = null;
if ($classFilter !== 'all') {
    $classRow = DB::fetchOne("SELECT class_id FROM classes WHERE class_name = ?", [strtoupper($classFilter)]);
    if ($classRow) {
        $classId = $classRow['class_id'];
        $baseWhere .= " AND e.class_id = ?";
        $params[] = $classId;
    }
}

// Search filter
if (!empty($searchQuery)) {
    $baseWhere .= " AND (CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR s.registration_number LIKE ?)";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
}

// ----- FETCH ALL STUDENTS -----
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

// Calculate payment summary per student and apply status filter
$filteredStudents = [];
$totalStudents = 0;
$totalExpected = 0;
$totalCollected = 0;
$totalOutstanding = 0;

foreach ($students as $stu) {
    $sid = $stu['student_id'];

    // Bursary check
    $bursary = DB::fetchOne(
        "SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
        [$sid, $yearId]
    );
    $hasBursary = $bursary ? true : false;

    // Total paid for current term
    $paidRow = DB::fetchOne(
        "SELECT COALESCE(SUM(amount_paid), 0) AS total FROM fee_payments WHERE student_id = ? AND term_id = ?",
        [$sid, $termId]
    );
    $paid = (float)($paidRow['total'] ?? 0);

    $balance = $hasBursary ? 0 : max(0, $feeAmount - $paid);

    // Determine status
    if ($hasBursary) {
        $statusLabel = 'Bursary';
        $badgeClass   = 'badge-bursary';
        $canPay       = false; // Bursary students never allow payments
    } elseif ($balance == 0) {
        $statusLabel = 'Fully Paid';
        $badgeClass   = 'badge-success';
        $canPay       = true;  // Allow corrections (negative amounts)
    } elseif ($paid > 0) {
        $statusLabel = 'Partial';
        $badgeClass   = 'badge-warning';
        $canPay       = true;
    } else {
        $statusLabel = 'Unpaid';
        $badgeClass   = 'badge-danger';
        $canPay       = true;
    }

    // Status filter
    $keep = true;
    if ($statusFilter === 'paid' && $balance > 0) $keep = false;
    if ($statusFilter === 'unpaid' && $balance == 0) $keep = false;
    if ($statusFilter === 'partial' && !($paid > 0 && $balance > 0 && !$hasBursary)) $keep = false;

    if ($keep) {
        $stu['fee']          = $feeAmount;
        $stu['paid']         = $paid;
        $stu['balance']      = $balance;
        $stu['status_label'] = $statusLabel;
        $stu['status_class'] = $badgeClass;
        $stu['can_pay']      = $canPay;
        $filteredStudents[] = $stu;

        $totalStudents++;
        $totalExpected += $feeAmount;
        $totalCollected += ($hasBursary ? $feeAmount : $paid);
        $totalOutstanding += $balance;
    }
}

// ----- DYNAMIC BACK LINK -----
$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/bursar/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Record Payment — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f4f7fa; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1300px; margin:30px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .back-link:hover { text-decoration:underline; }
        .alert { padding:12px; border-radius:5px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }

        .search-bar { margin-bottom:20px; }
        .search-bar form { display:flex; gap:10px; }
        .search-bar input { flex:1; padding:10px; border:1px solid #ddd; border-radius:20px; }
        .search-bar button { padding:10px 20px; background:#2c3e50; color:#fff; border:none; border-radius:20px; font-weight:600; cursor:pointer; }

        .filter-bar { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:20px; align-items:center; }
        .filter-bar a.btn { padding:8px 16px; border-radius:20px; text-decoration:none; font-weight:600; font-size:0.9rem; transition:all 0.3s; border:2px solid transparent; }
        .btn-default { background:#ecf0f1; color:#2c3e50; }
        .btn-default:hover, .btn.active { background:#2c3e50; color:#fff; border-color:#2c3e50; }
        .btn.active { background:#2c3e50; color:#fff; }
        .status-filters { display:flex; gap:10px; margin-left:auto; }
        .status-filters a { font-size:0.85rem; }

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
        .btn-pay { padding:6px 12px; border:none; border-radius:4px; cursor:pointer; font-weight:600; font-size:0.85rem; }
        .btn-pay.active { background:#2c3e50; color:#fff; }
        .btn-pay.disabled { background:#ccc; color:#666; cursor:not-allowed; }

        .modal-overlay { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center; }
        .modal { background:#fff; border-radius:10px; padding:30px; width:90%; max-width:420px; position:relative; animation:fadeInUp 0.3s ease-out; }
        .modal h3 { margin-top:0; }
        .modal .close-btn { position:absolute; top:15px; right:20px; cursor:pointer; font-size:1.2rem; background:none; border:none; color:#888; }
        .form-group { margin-bottom:15px; }
        .form-group label { display:block; margin-bottom:5px; font-weight:600; }
        .form-group input, .form-group select { width:100%; padding:10px; border:1px solid #ddd; border-radius:5px; box-sizing:border-box; }
        button[type="submit"] { padding:10px 20px; background:#27ae60; color:#fff; border:none; border-radius:5px; font-weight:600; cursor:pointer; }
        @keyframes fadeInUp { from { opacity:0; transform:translateY(20px); } to { opacity:1; transform:translateY(0); } }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Record Payment</h1>
    <a href="<?= BASE_PATH ?>/auth/logout.php">Logout</a>
</div>

<div class="container">
    <a href="<?= e($backLink) ?>" class="back-link">&larr; Back to Dashboard</a>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?= e($success) ?></div>
    <?php endif; ?>

    <!-- Search Bar -->
    <div class="search-bar">
        <form method="get" action="">
            <input type="hidden" name="class" value="<?= e($classFilter) ?>">
            <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
            <input type="text" name="q" placeholder="Search by name or registration number..." value="<?= e($searchQuery) ?>">
            <button type="submit">Search</button>
        </form>
    </div>

    <!-- Class Filter Buttons -->
    <div class="filter-bar">
        <a href="?class=all&status=<?= $statusFilter ?>&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='all' ? 'active' : 'btn-default' ?>">All Classes</a>
        <a href="?class=F1&status=<?= $statusFilter ?>&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='F1' ? 'active' : 'btn-default' ?>">Form 1</a>
        <a href="?class=F2&status=<?= $statusFilter ?>&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='F2' ? 'active' : 'btn-default' ?>">Form 2</a>
        <a href="?class=F3&status=<?= $statusFilter ?>&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='F3' ? 'active' : 'btn-default' ?>">Form 3</a>
        <a href="?class=F4&status=<?= $statusFilter ?>&q=<?= urlencode($searchQuery) ?>" class="btn <?= $classFilter=='F4' ? 'active' : 'btn-default' ?>">Form 4</a>

        <!-- Payment Status Filters -->
        <div class="status-filters">
            <a href="?class=<?= $classFilter ?>&status=all&q=<?= urlencode($searchQuery) ?>" class="btn <?= $statusFilter=='all' ? 'active' : 'btn-default' ?>">All</a>
            <a href="?class=<?= $classFilter ?>&status=paid&q=<?= urlencode($searchQuery) ?>" class="btn <?= $statusFilter=='paid' ? 'active' : 'btn-default' ?>">Paid</a>
            <a href="?class=<?= $classFilter ?>&status=unpaid&q=<?= urlencode($searchQuery) ?>" class="btn <?= $statusFilter=='unpaid' ? 'active' : 'btn-default' ?>">Unpaid</a>
            <a href="?class=<?= $classFilter ?>&status=partial&q=<?= urlencode($searchQuery) ?>" class="btn <?= $statusFilter=='partial' ? 'active' : 'btn-default' ?>">Partial</a>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="summary-grid">
        <div class="summary-card">
            <h3>Total Students</h3>
            <div class="value"><?= $totalStudents ?></div>
        </div>
        <div class="summary-card">
            <h3>Expected Fee</h3>
            <div class="value">MK<?= number_format($totalExpected, 2) ?></div>
        </div>
        <div class="summary-card">
            <h3>Total Collected</h3>
            <div class="value">MK<?= number_format($totalCollected, 2) ?></div>
        </div>
        <div class="summary-card">
            <h3>Outstanding</h3>
            <div class="value">MK<?= number_format($totalOutstanding, 2) ?></div>
        </div>
    </div>

    <!-- Student Table -->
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
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($filteredStudents)): ?>
                <?php foreach ($filteredStudents as $stu): ?>
                <tr>
                    <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                    <td><?= e($stu['registration_number']) ?></td>
                    <td><?= e($stu['class_name']) ?></td>
                    <td><?= number_format($stu['fee'], 2) ?></td>
                    <td><?= number_format($stu['paid'], 2) ?></td>
                    <td><?= number_format($stu['balance'], 2) ?></td>
                    <td><span class="badge <?= $stu['status_class'] ?>"><?= e($stu['status_label']) ?></span></td>
                    <td>
                        <?php if ($stu['can_pay']): ?>
                            <button onclick="openPaymentModal(<?= $stu['student_id'] ?>, '<?= e($stu['first_name'] . ' ' . $stu['last_name']) ?>')"
                                    class="btn-pay active">
                                Record Payment
                            </button>
                        <?php else: ?>
                            <button class="btn-pay disabled" disabled>Bursary</button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="8">No students found matching your filters.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Payment Modal -->
<div class="modal-overlay" id="paymentModal">
    <div class="modal">
        <button class="close-btn" onclick="closeModal()">&times;</button>
        <h3>Record Payment / Correction</h3>
        <p id="modalStudentName" style="font-weight:600;"></p>
        <form method="POST" action="">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="record_payment">
            <input type="hidden" name="student_id" id="modalStudentId">

            <div class="form-group">
                <label>Amount (MK) *</label>
                <input type="number" name="amount_paid" step="0.01" required
                       placeholder="Positive to pay, negative to deduct">
            </div>
            <div class="form-group">
                <label>Payment Date *</label>
                <input type="date" name="payment_date" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="form-group">
                <label>Payment Method *</label>
                <select name="payment_method" required>
                    <option value="Cash">Cash</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="Mobile Money">Mobile Money</option>
                    <option value="Cheque">Cheque</option>
                </select>
            </div>
            <div class="form-group">
                <label>Reference Number</label>
                <input type="text" name="reference_number">
            </div>
            <div class="form-group">
                <label>Notes</label>
                <input type="text" name="notes">
            </div>
            <button type="submit">Save Payment</button>
            <small style="display:block; margin-top:8px; color:#888;">
                • Positive amounts will be rejected if the student is already fully paid.<br>
                • Negative amounts allow corrections, but the total paid cannot go below zero.
            </small>
        </form>
    </div>
</div>

<script>
    function openPaymentModal(studentId, studentName) {
        document.getElementById('modalStudentId').value = studentId;
        document.getElementById('modalStudentName').textContent = 'Student: ' + studentName;
        document.getElementById('paymentModal').style.display = 'flex';
    }
    function closeModal() {
        document.getElementById('paymentModal').style.display = 'none';
    }
    window.onclick = function(event) {
        const modal = document.getElementById('paymentModal');
        if (event.target === modal) modal.style.display = 'none';
    }
</script>
</body>
</html>