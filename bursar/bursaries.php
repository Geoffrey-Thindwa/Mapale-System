<?php
/**
 * Manage Bursaries — Bursar / Admin
 * List, add, and revoke bursaries.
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

// ----- CURRENT ACADEMIC YEAR -----
$currentYear = DB::fetchOne("SELECT * FROM academic_years WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;
if (!$yearId) {
    die("No current academic year set.");
}

// ----- HANDLE REVOKE (POST) -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'revoke_bursary') {
    validateCsrf();
    $bursaryId = (int)($_POST['bursary_id'] ?? 0);
    if ($bursaryId > 0) {
        DB::execute(
            "UPDATE bursary_records SET status = 'revoked' WHERE bursary_id = ? AND year_id = ?",
            [$bursaryId, $yearId]
        );
        $success = 'Bursary revoked successfully.';
    }
    redirectToSelf();
}

// ----- HANDLE ADD -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_bursary') {
    validateCsrf();

    $studentId = (int)($_POST['student_id'] ?? 0);
    $notes     = clean($_POST['notes'] ?? '');

    if (!$studentId) {
        $error = 'Please select a student.';
    } else {
        $exists = DB::fetchOne(
            "SELECT 1 FROM bursary_records WHERE student_id = ? AND year_id = ? AND status = 'active'",
            [$studentId, $yearId]
        );
        if ($exists) {
            $error = 'Student already has an active bursary for this academic year.';
        } else {
            DB::execute(
                "INSERT INTO bursary_records (student_id, year_id, granted_by, granted_date, status, notes)
                 VALUES (?, ?, ?, CURDATE(), 'active', ?)",
                [$studentId, $yearId, $userId, $notes]
            );
            $success = 'Bursary granted successfully.';
            redirectToSelf();
        }
    }
}

// ----- FETCH ACTIVE BURSARIES -----
$bursaries = DB::fetchAll(
    "SELECT b.bursary_id, b.granted_date, b.status, b.notes,
            s.first_name, s.last_name, s.registration_number,
            c.class_name
     FROM bursary_records b
     JOIN students s ON b.student_id = s.student_id
     JOIN student_class_enrollments e ON s.student_id = e.student_id AND e.year_id = b.year_id AND e.status IN ('active','promoted','repeated')
     JOIN classes c ON e.class_id = c.class_id
     WHERE b.year_id = ? AND b.status = 'active'
     ORDER BY s.last_name, s.first_name",
    [$yearId]
);

// ----- STUDENT SEARCH FOR ADD -----
$searchQuery = $_GET['q'] ?? '';
$searchResults = [];
if (!empty($searchQuery)) {
    $searchResults = DB::fetchAll(
        "SELECT s.student_id, s.first_name, s.last_name, s.registration_number,
                c.class_name
         FROM students s
         JOIN student_class_enrollments e ON s.student_id = e.student_id AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
         JOIN classes c ON e.class_id = c.class_id
         WHERE s.status = 'active'
           AND (CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR s.registration_number LIKE ?)
         ORDER BY s.last_name, s.first_name
         LIMIT 15",
        [$yearId, "%$searchQuery%", "%$searchQuery%"]
    );
}

function redirectToSelf() {
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

$backLink = (getUserRole() === 'admin') ? BASE_PATH . '/admin/dashboard.php' : BASE_PATH . '/bursar/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Manage Bursaries — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="<?= e(BASE_PATH) ?>/assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f4f7fa; }
        .header { background:#2c3e50; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .header a { color:#fff; text-decoration:none; font-weight:600; }
        .container { max-width:1100px; margin:30px auto; padding:0 20px; }
        .back-link { display:inline-block; margin-bottom:15px; color:#2c3e50; font-weight:600; text-decoration:none; }
        .back-link:hover { text-decoration:underline; }
        .alert { padding:12px; border-radius:5px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
        .card { background:#fff; border-radius:10px; padding:25px; box-shadow:0 2px 8px rgba(0,0,0,0.06); margin-bottom:25px; }
        .card h3 { margin-top:0; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:12px 10px; text-align:left; border-bottom:1px solid #eee; }
        th { background:#2c3e50; color:#fff; font-weight:600; }
        .search-bar { margin-bottom:20px; }
        .search-bar form { display:flex; gap:10px; }
        .search-bar input { flex:1; padding:10px; border:1px solid #ddd; border-radius:20px; }
        .search-bar button { padding:10px 20px; background:#2c3e50; color:#fff; border:none; border-radius:20px; font-weight:600; cursor:pointer; }
        .btn { padding:8px 16px; border-radius:20px; text-decoration:none; font-weight:600; font-size:0.9rem; transition:all 0.3s; border:2px solid transparent; }
        .btn-default { background:#ecf0f1; color:#2c3e50; }
        .btn-default:hover { background:#2c3e50; color:#fff; }
        .btn-danger { background:#e74c3c; color:#fff; border:none; cursor:pointer; }
        .btn-danger:hover { background:#c0392b; }
        .btn-success { background:#27ae60; color:#fff; }
        .form-group { margin-bottom:15px; }
        .form-group label { display:block; margin-bottom:5px; font-weight:600; }
        .form-group input, .form-group select, .form-group textarea { width:100%; padding:10px; border:1px solid #ddd; border-radius:5px; box-sizing:border-box; }
        button[type="submit"] { padding:10px 20px; background:#27ae60; color:#fff; border:none; border-radius:5px; font-weight:600; cursor:pointer; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Manage Bursaries</h1>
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

    <!-- Active Bursaries -->
    <div class="card">
        <h3>Active Bursary Students (<?= e($currentYear['year_label']) ?>)</h3>
        <?php if (!empty($bursaries)): ?>
        <table>
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Reg No</th>
                    <th>Granted Date</th>
                    <th>Notes</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bursaries as $b): ?>
                <tr>
                    <td><?= e($b['first_name'] . ' ' . $b['last_name']) ?></td>
                    <td><?= e($b['class_name']) ?></td>
                    <td><?= e($b['registration_number']) ?></td>
                    <td><?= e(date('d M Y', strtotime($b['granted_date']))) ?></td>
                    <td><?= e($b['notes'] ?? '—') ?></td>
                    <td>
                        <form method="POST" action="" style="display:inline;" onsubmit="return confirm('Revoke this bursary?')">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="revoke_bursary">
                            <input type="hidden" name="bursary_id" value="<?= $b['bursary_id'] ?>">
                            <button type="submit" class="btn btn-danger">Revoke</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
            <p>No active bursary students.</p>
        <?php endif; ?>
    </div>

    <!-- Add Bursary -->
    <div class="card">
        <h3>Grant New Bursary</h3>
        <div class="search-bar">
            <form method="get" action="">
                <input type="text" name="q" placeholder="Search student by name or reg number..." value="<?= e($searchQuery) ?>">
                <button type="submit">Search</button>
            </form>
        </div>

        <?php if (!empty($searchResults)): ?>
            <table>
                <thead><tr><th>Name</th><th>Reg No</th><th>Class</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($searchResults as $stu): ?>
                    <tr>
                        <td><?= e($stu['first_name'] . ' ' . $stu['last_name']) ?></td>
                        <td><?= e($stu['registration_number']) ?></td>
                        <td><?= e($stu['class_name']) ?></td>
                        <td>
                            <form method="post" action="" style="display:inline;">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="add_bursary">
                                <input type="hidden" name="student_id" value="<?= $stu['student_id'] ?>">
                                <input type="text" name="notes" placeholder="Notes (optional)" style="width:150px; margin-right:5px;">
                                <button type="submit" class="btn btn-success">Grant</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php elseif (!empty($searchQuery)): ?>
            <p>No students found.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>