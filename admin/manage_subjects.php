<?php
/**
 * Admin – Manage Subjects
 * Add, edit, toggle, and delete subjects.
 * New subjects are automatically assigned to all classes.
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

// ----- ADD SUBJECT -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_subject') {
    validateCsrf();

    $subjectName  = clean($_POST['subject_name'] ?? '');
    $isCompulsory = isset($_POST['is_compulsory']) ? 1 : 0;

    if (empty($subjectName)) {
        $error = 'Subject name is required.';
    } else {
        $exists = DB::fetchOne("SELECT 1 FROM subjects WHERE subject_name = ?", [$subjectName]);
        if ($exists) {
            $error = 'A subject with that name already exists.';
        } else {
            DB::beginTransaction();
            try {
                // 1. Insert the subject
                DB::execute(
                    "INSERT INTO subjects (subject_name, is_compulsory, is_active) VALUES (?, ?, 1)",
                    [$subjectName, $isCompulsory]
                );
                $newSubjectId = DB::lastInsertId();

                // 2. Add it to ALL classes so it appears when assigning subjects
                $allClasses = DB::fetchAll("SELECT class_id FROM classes");
                foreach ($allClasses as $cls) {
                    DB::execute(
                        "INSERT INTO class_subjects (class_id, subject_id) VALUES (?, ?)",
                        [$cls['class_id'], $newSubjectId]
                    );
                }

                DB::commit();
                $success = 'Subject added successfully and assigned to all classes.';
            } catch (Exception $e) {
                DB::rollback();
                $error = 'Error adding subject: ' . $e->getMessage();
            }
        }
    }
    header("Location: manage_subjects.php");
    exit;
}

// ----- EDIT SUBJECT (via POST) -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_subject') {
    validateCsrf();

    $editId       = (int)($_POST['subject_id'] ?? 0);
    $editName     = clean($_POST['subject_name'] ?? '');
    $isCompulsory = isset($_POST['is_compulsory']) ? 1 : 0;

    if (empty($editName)) {
        $error = 'Subject name is required.';
    } else {
        DB::execute(
            "UPDATE subjects SET subject_name = ?, is_compulsory = ? WHERE subject_id = ?",
            [$editName, $isCompulsory, $editId]
        );
        $success = 'Subject updated successfully.';
    }
    header("Location: manage_subjects.php");
    exit;
}

// ----- DELETE SUBJECT -----
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = (int)$_GET['delete'];

    $subject = DB::fetchOne("SELECT subject_id, subject_name FROM subjects WHERE subject_id = ?", [$deleteId]);
    if (!$subject) {
        $error = 'Subject not found.';
    } else {
        DB::beginTransaction();
        try {
            // Remove from child tables
            DB::execute("DELETE FROM class_subjects WHERE subject_id = ?", [$deleteId]);
            DB::execute("DELETE FROM student_subject_selections WHERE subject_id = ?", [$deleteId]);
            DB::execute("DELETE FROM teacher_subject_assignments WHERE subject_id = ?", [$deleteId]);
            $resultsToDelete = DB::fetchAll("SELECT result_id FROM exam_results WHERE subject_id = ?", [$deleteId]);
            foreach ($resultsToDelete as $r) {
                DB::execute("DELETE FROM result_edit_log WHERE result_id = ?", [$r['result_id']]);
            }
            DB::execute("DELETE FROM exam_results WHERE subject_id = ?", [$deleteId]);
            DB::execute("DELETE FROM subjects WHERE subject_id = ?", [$deleteId]);

            DB::commit();
            $success = 'Subject "' . e($subject['subject_name']) . '" and all related records deleted.';
        } catch (Exception $e) {
            DB::rollback();
            $error = 'Deletion failed: ' . $e->getMessage();
        }
    }
    header("Location: manage_subjects.php");
    exit;
}

// ----- TOGGLE ACTIVE / INACTIVE -----
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    DB::execute("UPDATE subjects SET is_active = NOT is_active WHERE subject_id = ?", [(int)$_GET['toggle']]);
    header("Location: manage_subjects.php");
    exit;
}

// ----- TOGGLE COMPULSORY -----
if (isset($_GET['toggle_compulsory']) && is_numeric($_GET['toggle_compulsory'])) {
    DB::execute("UPDATE subjects SET is_compulsory = NOT is_compulsory WHERE subject_id = ?", [(int)$_GET['toggle_compulsory']]);
    header("Location: manage_subjects.php");
    exit;
}

// ----- FETCH ALL SUBJECTS -----
$subjects = DB::fetchAll("SELECT * FROM subjects ORDER BY subject_name");

$action = $_GET['action'] ?? 'list';
if (!in_array($action, ['list', 'add'])) {
    $action = 'list';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>Manage Subjects — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f1f5f9; color:#1e293b; }
        .header { background:#0f172a; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .container { max-width:1000px; margin:30px auto; padding:0 20px; }
        .card { background:#fff; border-radius:12px; padding:25px; box-shadow:0 4px 12px rgba(0,0,0,0.05); margin-bottom:25px; }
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
        .form-group input, .form-group select { width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; }
        .alert { padding:12px; border-radius:8px; margin-bottom:15px; }
        .alert-error { background:#f8d7da; color:#721c24; }
        .alert-success { background:#d4edda; color:#155724; }
        .tab-nav { display:flex; gap:10px; margin-bottom:25px; }
        .tab-nav a { padding:10px 20px; background:#e2e8f0; border-radius:8px; text-decoration:none; color:#334155; font-weight:600; }
        .tab-nav a.active { background:#3b82f6; color:#fff; }
        /* Modal */
        .modal-overlay { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; align-items:center; justify-content:center; }
        .modal { background:#fff; border-radius:12px; padding:30px; width:90%; max-width:450px; position:relative; }
        .modal .close-btn { position:absolute; top:12px; right:18px; background:none; border:none; font-size:1.3rem; cursor:pointer; color:#888; }
    </style>
</head>
<body>
<div class="header">
    <h1><?= e(APP_SHORT) ?> — Manage Subjects</h1>
    <a href="../auth/logout.php" style="color:#fff; text-decoration:none;">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="btn btn-primary" style="margin-bottom:20px;">← Back to Dashboard</a>

    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

    <div class="tab-nav">
        <a href="manage_subjects.php" class="<?= $action=='list' ? 'active' : '' ?>">Subject List</a>
        <a href="manage_subjects.php?action=add" class="<?= $action=='add' ? 'active' : '' ?>">Add Subject</a>
    </div>

    <?php if ($action === 'add'): ?>
        <div class="card">
            <h3>Add New Subject</h3>
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_subject">
                <div class="form-group">
                    <label>Subject Name *</label>
                    <input type="text" name="subject_name" required maxlength="100">
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_compulsory" value="1"> Compulsory
                    </label>
                </div>
                <button type="submit" class="btn btn-success">Add Subject</button>
            </form>
        </div>
    <?php else: ?>
        <div class="card">
            <h3>All Subjects</h3>
            <table>
                <thead>
                    <tr>
                        <th>Subject Name</th>
                        <th>Compulsory</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($subjects)): ?>
                        <tr><td colspan="4">No subjects found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($subjects as $sub): ?>
                        <tr>
                            <td><?= e($sub['subject_name']) ?></td>
                            <td>
                                <span style="color:<?= $sub['is_compulsory'] ? '#16a34a' : '#6b7280' ?>">
                                    <?= $sub['is_compulsory'] ? 'Yes' : 'No' ?>
                                </span>
                            </td>
                            <td>
                                <span style="color:<?= $sub['is_active'] ? '#16a34a' : '#dc2626' ?>">
                                    <?= $sub['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td style="display:flex; gap:8px; flex-wrap:wrap;">
                                <button class="btn btn-primary btn-sm" onclick="openEditModal(<?= $sub['subject_id'] ?>, '<?= e($sub['subject_name']) ?>', <?= $sub['is_compulsory'] ?>)">Edit</button>
                                <a href="manage_subjects.php?toggle=<?= $sub['subject_id'] ?>" class="btn btn-warning btn-sm">Toggle Active</a>
                                <a href="manage_subjects.php?toggle_compulsory=<?= $sub['subject_id'] ?>" class="btn btn-warning btn-sm">Toggle Compulsory</a>
                                <a href="manage_subjects.php?delete=<?= $sub['subject_id'] ?>" class="btn btn-danger btn-sm"
                                   onclick="return confirm('Delete this subject? ALL related records will be removed.')">Delete</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Edit Subject Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal">
        <button class="close-btn" onclick="closeModal()">&times;</button>
        <h3>Edit Subject</h3>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="edit_subject">
            <input type="hidden" name="subject_id" id="editSubjectId">
            <div class="form-group">
                <label>Subject Name *</label>
                <input type="text" name="subject_name" id="editSubjectName" required maxlength="100">
            </div>
            <div class="form-group">
                <label>
                    <input type="checkbox" name="is_compulsory" id="editCompulsory" value="1"> Compulsory
                </label>
            </div>
            <button type="submit" class="btn btn-success">Save Changes</button>
        </form>
    </div>
</div>

<script>
    function openEditModal(id, name, compulsory) {
        document.getElementById('editSubjectId').value = id;
        document.getElementById('editSubjectName').value = name;
        document.getElementById('editCompulsory').checked = (compulsory == 1);
        document.getElementById('editModal').style.display = 'flex';
    }
    function closeModal() {
        document.getElementById('editModal').style.display = 'none';
    }
    window.onclick = function(event) {
        if (event.target === document.getElementById('editModal')) {
            closeModal();
        }
    }
</script>
</body>
</html>