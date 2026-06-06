<?php
/**
 * Admin – Manage Students
 * Search by name/reg or filter by class. Edit and delete active students.
 */

define('SMS_ROOT', dirname(__DIR__));
require_once SMS_ROOT . '/includes/config.php';
require_once SMS_ROOT . '/includes/db.php';
require_once SMS_ROOT . '/includes/session.php';
require_once SMS_ROOT . '/includes/functions.php';

sendSecurityHeaders();

// ----- AUTHENTICATION & AUTHORISATION -----
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header('Location: ' . BASE_PATH . '/auth/login.php');
    exit;
}

$error   = '';
$success = '';

// ----- CURRENT ACADEMIC YEAR -----
$currentYear = DB::fetchOne("SELECT year_id, year_label FROM academic_years WHERE is_current = 1");
$yearId = $currentYear['year_id'] ?? null;

// ----- FETCH ALL CLASSES -----
$classes = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");

// ----- HANDLE DELETE -----
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = (int)$_GET['delete'];

    $student = DB::fetchOne("SELECT student_id, user_id FROM students WHERE student_id = ? AND status = 'active'", [$deleteId]);
    if (!$student) {
        $error = 'Student not found or already archived.';
    } else {
        $uid = $student['user_id'];
        $gid = DB::fetchOne("SELECT guardian_id FROM guardians WHERE student_id = ?", [$deleteId])['guardian_id'] ?? null;

        DB::beginTransaction();
        try {
            DB::execute("SET SQL_SAFE_UPDATES = 0");

            DB::execute("DELETE rel FROM result_edit_log rel JOIN exam_results er ON rel.result_id = er.result_id WHERE er.student_id = ?", [$deleteId]);
            DB::execute("DELETE FROM exam_results WHERE student_id = ?", [$deleteId]);
            DB::execute("DELETE FROM fee_payments WHERE student_id = ?", [$deleteId]);
            DB::execute("DELETE FROM attendance WHERE student_id = ?", [$deleteId]);
            DB::execute("DELETE FROM student_subject_selections WHERE student_id = ?", [$deleteId]);
            DB::execute("DELETE FROM student_class_enrollments WHERE student_id = ?", [$deleteId]);
            if ($gid) {
                DB::execute("DELETE FROM guardians WHERE guardian_id = ?", [$gid]);
            }
            DB::execute("DELETE FROM students WHERE student_id = ?", [$deleteId]);
            DB::execute("DELETE FROM users WHERE user_id = ?", [$uid]);

            DB::execute("SET SQL_SAFE_UPDATES = 1");
            DB::commit();
            $success = 'Student permanently deleted.';
        } catch (Exception $e) {
            DB::rollback();
            DB::execute("SET SQL_SAFE_UPDATES = 1");
            $error = 'Deletion failed: ' . $e->getMessage();
        }
    }
    header("Location: manage_students.php");
    exit;
}

// ----- HANDLE EDIT FORM SUBMISSION -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_student') {
    validateCsrf();

    $studentId       = (int)($_POST['student_id'] ?? 0);
    $firstName       = clean($_POST['first_name'] ?? '');
    $lastName        = clean($_POST['last_name'] ?? '');
    $gender          = $_POST['gender'] ?? '';
    $dob             = $_POST['date_of_birth'] ?? '';
    $classId         = (int)($_POST['class_id'] ?? 0);
    $guardianName    = clean($_POST['guardian_name'] ?? '');
    $relationship    = clean($_POST['relationship'] ?? '');
    $guardianPhone   = clean($_POST['guardian_phone'] ?? '');
    $guardianAddress = clean($_POST['guardian_address'] ?? '');

    if (empty($firstName) || empty($lastName) || empty($gender) || empty($dob) || empty($classId)) {
        $error = 'Please fill in all required student fields.';
    } elseif (!in_array($gender, ['Male', 'Female'])) {
        $error = 'Invalid gender.';
    } elseif (empty($guardianName) || empty($relationship) || empty($guardianPhone)) {
        $error = 'Guardian name, relationship, and phone are required.';
    } else {
        DB::beginTransaction();
        try {
            DB::execute(
                "UPDATE students SET first_name = ?, last_name = ?, date_of_birth = ?, gender = ? WHERE student_id = ?",
                [$firstName, $lastName, $dob, $gender, $studentId]
            );

            $currentEnrollment = DB::fetchOne(
                "SELECT enrollment_id, class_id FROM student_class_enrollments
                 WHERE student_id = ? AND year_id = ? AND status IN ('active','promoted','repeated')",
                [$studentId, $yearId]
            );
            if ($currentEnrollment && $currentEnrollment['class_id'] != $classId) {
                DB::execute(
                    "UPDATE student_class_enrollments SET class_id = ? WHERE enrollment_id = ?",
                    [$classId, $currentEnrollment['enrollment_id']]
                );
            }

            $existingGuardian = DB::fetchOne("SELECT guardian_id FROM guardians WHERE student_id = ?", [$studentId]);
            if ($existingGuardian) {
                DB::execute(
                    "UPDATE guardians SET full_name = ?, relationship = ?, phone = ?, address = ? WHERE guardian_id = ?",
                    [$guardianName, $relationship, $guardianPhone, $guardianAddress, $existingGuardian['guardian_id']]
                );
            } else {
                DB::execute(
                    "INSERT INTO guardians (student_id, full_name, relationship, phone, address) VALUES (?, ?, ?, ?, ?)",
                    [$studentId, $guardianName, $relationship, $guardianPhone, $guardianAddress]
                );
            }

            DB::commit();
            $success = 'Student details updated successfully.';
        } catch (Exception $e) {
            DB::rollback();
            $error = 'Update failed: ' . $e->getMessage();
        }
    }
    header("Location: manage_students.php");
    exit;
}

// ----- FILTER & SEARCH -----
$classFilter = $_GET['class'] ?? 'all';
$searchQuery = $_GET['q'] ?? '';

$students = [];
if ($classFilter !== 'all' || !empty($searchQuery)) {
    $sql = "SELECT s.student_id, s.first_name, s.last_name, s.registration_number,
                    c.class_name
             FROM students s
             JOIN student_class_enrollments e ON s.student_id = e.student_id
                AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
             JOIN classes c ON e.class_id = c.class_id
             WHERE s.status = 'active'";
    $params = [$yearId];

    if ($classFilter !== 'all') {
        $classRow = DB::fetchOne("SELECT class_id FROM classes WHERE class_name = ?", [strtoupper($classFilter)]);
        if ($classRow) {
            $sql .= " AND e.class_id = ?";
            $params[] = $classRow['class_id'];
        }
    }

    if (!empty($searchQuery)) {
        $sql .= " AND (CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR s.registration_number LIKE ?)";
        $params[] = "%$searchQuery%";
        $params[] = "%$searchQuery%";
    }

    $sql .= " ORDER BY s.last_name, s.first_name LIMIT 50";
    $students = DB::fetchAll($sql, $params);
}

// ----- EDIT MODE -----
$editStudent = null;
$guardianInfo = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $editStudent = DB::fetchOne(
        "SELECT s.*, e.class_id, c.class_name
         FROM students s
         JOIN student_class_enrollments e ON s.student_id = e.student_id
            AND e.year_id = ? AND e.status IN ('active','promoted','repeated')
         JOIN classes c ON e.class_id = c.class_id
         WHERE s.student_id = ?",
        [$yearId, $editId]
    );
    if ($editStudent) {
        $guardianInfo = DB::fetchOne("SELECT * FROM guardians WHERE student_id = ? ORDER BY guardian_id DESC LIMIT 1", [$editId]);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Manage Students — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f1f5f9; color:#1e293b; }
        .header { background:#0f172a; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .container { max-width:1100px; margin:30px auto; padding:0 20px; }
        .card { background:#fff; border-radius:12px; padding:25px; box-shadow:0 4px 12px rgba(0,0,0,0.05); margin-bottom:25px; }
        .filter-bar { display:flex; gap:15px; flex-wrap:wrap; align-items:flex-end; margin-bottom:20px; }
        .filter-bar select, .filter-bar input { padding:10px 15px; border:1px solid #cbd5e1; border-radius:8px; font-size:0.9rem; }
        .btn { padding:10px 20px; border:none; border-radius:8px; font-weight:600; cursor:pointer; text-decoration:none; display:inline-block; }
        .btn-primary { background:#3b82f6; color:#fff; }
        .btn-danger { background:#dc2626; color:#fff; }
        .btn-success { background:#16a34a; color:#fff; }
        .btn-warning { background:#f59e0b; color:#1e293b; }
        .btn-sm { padding:6px 14px; font-size:0.85rem; }
        table { width:100%; border-collapse:collapse; margin-top:15px; }
        th, td { padding:12px 15px; text-align:left; border-bottom:1px solid #e2e8f0; }
        th { background:#f8fafc; font-weight:600; color:#334155; }
        .form-group { margin-bottom:15px; }
        .form-group label { display:block; margin-bottom:5px; font-weight:600; }
        .form-group input, .form-group select, .form-group textarea { width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; }
        .row { display:flex; gap:15px; }
        .row .form-group { flex:1; }
        .alert { padding:12px; border-radius:8px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Manage Students</h1>
    <a href="../auth/logout.php" style="color:#fff; text-decoration:none;">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="btn btn-primary" style="margin-bottom:20px;">← Back to Dashboard</a>

    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

    <!-- Filter & Search -->
    <div class="card">
        <h3>Find Student</h3>
        <form method="get" class="filter-bar">
            <select name="class" onchange="this.form.submit()">
                <option value="all" <?= $classFilter=='all'?'selected':'' ?>>All Classes</option>
                <option value="F1" <?= $classFilter=='F1'?'selected':'' ?>>Form 1</option>
                <option value="F2" <?= $classFilter=='F2'?'selected':'' ?>>Form 2</option>
                <option value="F3" <?= $classFilter=='F3'?'selected':'' ?>>Form 3</option>
                <option value="F4" <?= $classFilter=='F4'?'selected':'' ?>>Form 4</option>
            </select>
            <input type="text" name="q" placeholder="Search by name or reg number…" value="<?= e($searchQuery) ?>">
            <button type="submit" class="btn btn-primary">Search</button>
        </form>

        <?php if (!empty($students)): ?>
            <table>
                <thead><tr><th>Name</th><th>Reg No</th><th>Class</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($students as $stu): ?>
                        <tr>
                            <td><?= e($stu['first_name'].' '.$stu['last_name']) ?></td>
                            <td><?= e($stu['registration_number']) ?></td>
                            <td><?= e($stu['class_name']) ?></td>
                            <td style="display:flex; gap:8px;">
                                <a href="?edit=<?= $stu['student_id'] ?>" class="btn btn-warning btn-sm">Edit</a>
                                <a href="?delete=<?= $stu['student_id'] ?>" class="btn btn-danger btn-sm"
                                   onclick="return confirm('Delete this student permanently? This cannot be undone.')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php elseif ($classFilter !== 'all' || $searchQuery !== ''): ?>
            <p>No students found.</p>
        <?php endif; ?>
    </div>

    <!-- Edit Form -->
    <?php if ($editStudent): ?>
    <div class="card">
        <h3>Edit Student – <?= e($editStudent['first_name'].' '.$editStudent['last_name']) ?> (<?= e($editStudent['registration_number']) ?>)</h3>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="edit_student">
            <input type="hidden" name="student_id" value="<?= $editStudent['student_id'] ?>">

            <div class="row">
                <div class="form-group">
                    <label>First Name *</label>
                    <input type="text" name="first_name" required maxlength="50" value="<?= e($editStudent['first_name']) ?>">
                </div>
                <div class="form-group">
                    <label>Last Name *</label>
                    <input type="text" name="last_name" required maxlength="50" value="<?= e($editStudent['last_name']) ?>">
                </div>
            </div>

            <div class="row">
                <div class="form-group">
                    <label>Gender *</label>
                    <select name="gender" required>
                        <option value="Male" <?= $editStudent['gender'] == 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= $editStudent['gender'] == 'Female' ? 'selected' : '' ?>>Female</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Date of Birth *</label>
                    <input type="date" name="date_of_birth" required value="<?= e($editStudent['date_of_birth']) ?>">
                </div>
            </div>

            <div class="form-group">
                <label>Class *</label>
                <select name="class_id" required>
                    <?php foreach ($classes as $cls): ?>
                        <option value="<?= $cls['class_id'] ?>" <?= $cls['class_id'] == $editStudent['class_id'] ? 'selected' : '' ?>>
                            <?= e($cls['class_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <h4 style="margin-top:20px;">Guardian Details</h4>

            <div class="form-group">
                <label>Full Name *</label>
                <input type="text" name="guardian_name" required maxlength="100" value="<?= e($guardianInfo['full_name'] ?? '') ?>">
            </div>

            <div class="row">
                <div class="form-group">
                    <label>Relationship *</label>
                    <select name="relationship" required>
                        <?php
                        $relations = ['Father', 'Mother', 'Guardian', 'Uncle', 'Aunt'];
                        foreach ($relations as $rel):
                            $sel = (isset($guardianInfo['relationship']) && $guardianInfo['relationship'] === $rel) ? 'selected' : '';
                        ?>
                            <option value="<?= $rel ?>" <?= $sel ?>><?= $rel ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Phone Number *</label>
                    <input type="text" name="guardian_phone" required maxlength="20" value="<?= e($guardianInfo['phone'] ?? '') ?>">
                </div>
            </div>

            <div class="form-group">
                <label>Address</label>
                <textarea name="guardian_address" rows="2"><?= e($guardianInfo['address'] ?? '') ?></textarea>
            </div>

            <div style="display:flex; gap:10px;">
                <button type="submit" class="btn btn-success">Save Changes</button>
                <a href="manage_students.php" class="btn btn-primary">Cancel</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>
</body>
</html>