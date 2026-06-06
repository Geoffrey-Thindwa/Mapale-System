<?php
/**
 * Admin – User Management
 * Add teachers / bursars, list, edit, toggle, delete (safe cascade).
 * Student users are hidden from the list.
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

$userId  = $_SESSION['user_id'];
$error   = '';
$success = '';

// ----- HANDLE EDIT USER (via POST) -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_user') {
    validateCsrf();

    $editUserId   = (int)($_POST['user_id'] ?? 0);
    $editEmail    = clean($_POST['email'] ?? '');
    $editRole     = clean($_POST['role'] ?? '');
    $editPassword = $_POST['password'] ?? '';

    if ($editUserId == $userId) {
        $error = 'You cannot edit your own account here.';
    } elseif (empty($editEmail) || empty($editRole)) {
        $error = 'Email and role are required.';
    } else {
        // Update email and role
        DB::execute(
            "UPDATE users SET email = ?, role_id = (SELECT role_id FROM roles WHERE role_name = ?) WHERE user_id = ?",
            [$editEmail, $editRole, $editUserId]
        );
        // Update password only if a new one is provided
        if (!empty($editPassword)) {
            if (strlen($editPassword) < 6) {
                $error = 'Password must be at least 6 characters.';
            } else {
                DB::execute("UPDATE users SET password_hash = ? WHERE user_id = ?", [hashPassword($editPassword), $editUserId]);
            }
        }
        if (!$error) {
            $success = 'User updated successfully.';
        }
    }
    header("Location: manage_users.php");
    exit;
}

// ----- ADD TEACHER -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_teacher') {
    validateCsrf();

    $firstName = clean($_POST['first_name'] ?? '');
    $lastName  = clean($_POST['last_name'] ?? '');
    $email     = clean($_POST['email'] ?? '');
    $phone     = clean($_POST['phone'] ?? '');
    $position  = $_POST['position'] ?? 'Teacher';
    $classId   = ($position === 'CT') ? (int)($_POST['class_id'] ?? 0) : null;
    $hireDate  = $_POST['hire_date'] ?? date('Y-m-d');
    $username  = clean($_POST['username'] ?? '');
    $password  = $_POST['password'] ?? '';

    if (empty($firstName) || empty($lastName) || empty($email) || empty($username) || empty($password)) {
        $error = 'Please fill in all required fields.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($position === 'CT' && empty($classId)) {
        $error = 'Please select a class for the class teacher.';
    } else {
        $existing = DB::fetchOne("SELECT 1 FROM users WHERE username = ?", [$username]);
        if ($existing) {
            $error = 'Username already exists.';
        } else {
            DB::beginTransaction();
            try {
                DB::execute(
                    "INSERT INTO users (email, username, password_hash, role_id, is_active)
                     VALUES (?, ?, ?, (SELECT role_id FROM roles WHERE role_name = 'teacher'), 1)",
                    [$email, $username, hashPassword($password)]
                );
                $newUserId = DB::lastInsertId();

                DB::execute(
                    "INSERT INTO teachers (user_id, first_name, last_name, position, assigned_class_id, phone, email, hire_date)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [$newUserId, $firstName, $lastName, $position, $classId, $phone, $email, $hireDate]
                );

                DB::commit();
                $success = 'Teacher added successfully.';
            } catch (Exception $e) {
                DB::rollback();
                $error = 'Error adding teacher: ' . $e->getMessage();
            }
        }
    }
}

// ----- ADD BURSAR -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_bursar') {
    validateCsrf();

    $username = clean($_POST['username'] ?? '');
    $email    = clean($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($email) || empty($password)) {
        $error = 'Please fill in all fields.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        $existing = DB::fetchOne("SELECT 1 FROM users WHERE username = ?", [$username]);
        if ($existing) {
            $error = 'Username already exists.';
        } else {
            DB::execute(
                "INSERT INTO users (email, username, password_hash, role_id, is_active)
                 VALUES (?, ?, ?, (SELECT role_id FROM roles WHERE role_name = 'bursar'), 1)",
                [$email, $username, hashPassword($password)]
            );
            $success = 'Bursar added successfully.';
        }
    }
}

// ----- DELETE USER (safe cascade) -----
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = (int)$_GET['delete'];

    if ($deleteId == $userId) {
        $error = 'You cannot delete your own account.';
    } else {
        $user = DB::fetchOne("SELECT u.user_id, u.role_id, r.role_name FROM users u JOIN roles r ON u.role_id = r.role_id WHERE u.user_id = ?", [$deleteId]);
        if (!$user) {
            $error = 'User not found.';
        } else {
            DB::beginTransaction();
            try {
                // Temporarily disable foreign key checks for mass deletion (safe because we handle order)
                DB::execute("SET FOREIGN_KEY_CHECKS = 0");
                DB::execute("SET SQL_SAFE_UPDATES = 0");

                // If teacher, delete their assignments first
                if ($user['role_name'] === 'teacher') {
                    $teacher = DB::fetchOne("SELECT teacher_id FROM teachers WHERE user_id = ?", [$deleteId]);
                    if ($teacher) {
                        $tid = $teacher['teacher_id'];
                        DB::execute("DELETE FROM teacher_subject_assignments WHERE teacher_id = ?", [$tid]);
                        DB::execute("DELETE FROM teachers WHERE teacher_id = ?", [$tid]);
                    }
                }

                // Delete records where the user is referenced directly (order matters)
                DB::execute("DELETE FROM attendance WHERE marked_by = ?", [$deleteId]);
                DB::execute("DELETE FROM exam_results WHERE submitted_by = ?", [$deleteId]);
                DB::execute("DELETE FROM result_edit_log WHERE edited_by = ?", [$deleteId]);
                DB::execute("DELETE FROM fee_payments WHERE received_by = ?", [$deleteId]);
                DB::execute("DELETE FROM bursary_records WHERE granted_by = ?", [$deleteId]);
                DB::execute("DELETE FROM expenditures WHERE recorded_by = ?", [$deleteId]);
                DB::execute("DELETE FROM fees WHERE set_by = ?", [$deleteId]);
                DB::execute("DELETE FROM student_archive WHERE archived_by = ?", [$deleteId]);
                DB::execute("DELETE FROM audit_logs WHERE user_id = ?", [$deleteId]);

                // Finally, delete the user
                DB::execute("DELETE FROM users WHERE user_id = ?", [$deleteId]);

                DB::execute("SET SQL_SAFE_UPDATES = 1");
                DB::execute("SET FOREIGN_KEY_CHECKS = 1");
                DB::commit();
                $success = 'User and all associated data deleted successfully.';
            } catch (Exception $e) {
                DB::rollback();
                DB::execute("SET SQL_SAFE_UPDATES = 1");
                DB::execute("SET FOREIGN_KEY_CHECKS = 1");
                $error = 'Deletion failed: ' . $e->getMessage();
            }
        }
    }
    header("Location: manage_users.php");
    exit;
}

// ----- TOGGLE ACTIVE STATUS -----
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $toggleId = (int)$_GET['toggle'];
    if ($toggleId != $userId) {
        DB::execute("UPDATE users SET is_active = NOT is_active WHERE user_id = ?", [$toggleId]);
    }
    header("Location: manage_users.php");
    exit;
}

// ----- FETCH ALL USERS WITH ROLES (EXCLUDING STUDENTS) -----
$users = DB::fetchAll(
    "SELECT u.user_id, u.username, u.email, u.is_active, r.role_name,
            t.first_name AS teacher_first, t.last_name AS teacher_last, t.position
     FROM users u
     JOIN roles r ON u.role_id = r.role_id
     LEFT JOIN teachers t ON u.user_id = t.user_id
     WHERE r.role_name != 'student'
     ORDER BY r.role_name, u.username"
);

// ----- CLASSES FOR ADD TEACHER FORM -----
$classes = DB::fetchAll("SELECT class_id, class_name FROM classes ORDER BY class_name");

// Determine which tab to show
$action = $_GET['action'] ?? 'list';
if (!in_array($action, ['list', 'add_teacher', 'add_bursar'])) {
    $action = 'list';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <title>User Management — <?= e(APP_SHORT) ?></title>
    <link rel="stylesheet" href="../assets/css/global.css">
    <style>
        body { margin:0; font-family:'Segoe UI',Arial,sans-serif; background:#f1f5f9; color:#1e293b; }
        .header { background:#0f172a; color:#fff; padding:15px 25px; display:flex; justify-content:space-between; align-items:center; }
        .header h1 { margin:0; font-size:1.3rem; }
        .container { max-width:1200px; margin:30px auto; padding:0 20px; }
        .card { background:#fff; border-radius:12px; padding:25px; box-shadow:0 4px 12px rgba(0,0,0,0.05); margin-bottom:25px; }
        .btn { padding:10px 20px; border:none; border-radius:8px; font-weight:600; cursor:pointer; text-decoration:none; display:inline-block; }
        .btn-primary { background:#3b82f6; color:#fff; }
        .btn-danger { background:#dc2626; color:#fff; }
        .btn-success { background:#16a34a; color:#fff; }
        .btn-warning { background:#f59e0b; color:#1e293b; }
        .btn-sm { padding:6px 14px; font-size:0.85rem; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:12px 15px; text-align:left; border-bottom:1px solid #e2e8f0; }
        th { background:#f8fafc; font-weight:600; color:#334155; }
        .form-group { margin-bottom:15px; }
        .form-group label { display:block; margin-bottom:5px; font-weight:600; }
        .form-group input, .form-group select { width:100%; padding:10px; border:1px solid #cbd5e1; border-radius:8px; }
        .row { display:flex; gap:15px; }
        .row .form-group { flex:1; }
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
    <h1><?= e(APP_SHORT) ?> — User Management</h1>
    <a href="../auth/logout.php" style="color:#fff; text-decoration:none;">Logout</a>
</div>

<div class="container">
    <a href="dashboard.php" class="btn btn-primary" style="margin-bottom:20px;">← Back to Dashboard</a>

    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

    <div class="tab-nav">
        <a href="manage_users.php" class="<?= $action=='list' ? 'active' : '' ?>">User List</a>
        <a href="manage_users.php?action=add_teacher" class="<?= $action=='add_teacher' ? 'active' : '' ?>">Add Teacher</a>
        <a href="manage_users.php?action=add_bursar" class="<?= $action=='add_bursar' ? 'active' : '' ?>">Add Bursar</a>
    </div>

    <?php if ($action === 'add_teacher'): ?>
        <!-- Add Teacher form (same as before) -->
        <div class="card">
            <h3>Add New Teacher</h3>
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_teacher">
                <div class="row">
                    <div class="form-group"><label>First Name *</label><input type="text" name="first_name" required></div>
                    <div class="form-group"><label>Last Name *</label><input type="text" name="last_name" required></div>
                </div>
                <div class="row">
                    <div class="form-group"><label>Email *</label><input type="email" name="email" required></div>
                    <div class="form-group"><label>Phone</label><input type="text" name="phone"></div>
                </div>
                <div class="row">
                    <div class="form-group">
                        <label>Position *</label>
                        <select name="position" required>
                            <option value="Teacher">Teacher</option>
                            <option value="CT">Class Teacher (CT)</option>
                            <option value="HT">Head Teacher (HT)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Assigned Class (if CT)</label>
                        <select name="class_id">
                            <option value="">None</option>
                            <?php foreach ($classes as $cls): ?>
                                <option value="<?= $cls['class_id'] ?>"><?= e($cls['class_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="form-group"><label>Username *</label><input type="text" name="username" required></div>
                    <div class="form-group"><label>Password *</label><input type="password" name="password" required minlength="6"></div>
                </div>
                <div class="form-group"><label>Hire Date</label><input type="date" name="hire_date" value="<?= date('Y-m-d') ?>"></div>
                <button type="submit" class="btn btn-success">Add Teacher</button>
            </form>
        </div>
    <?php elseif ($action === 'add_bursar'): ?>
        <div class="card">
            <h3>Add New Bursar</h3>
            <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_bursar">
                <div class="form-group"><label>Username *</label><input type="text" name="username" required></div>
                <div class="form-group"><label>Email *</label><input type="email" name="email" required></div>
                <div class="form-group"><label>Password *</label><input type="password" name="password" required minlength="6"></div>
                <button type="submit" class="btn btn-success">Add Bursar</button>
            </form>
        </div>
    <?php else: ?>
        <div class="card">
            <h3>All Users</h3>
            <table>
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Name / Position</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td><?= e($u['username']) ?></td>
                            <td><?= e($u['email'] ?? '—') ?></td>
                            <td><?= e($u['role_name']) ?></td>
                            <td>
                                <?= ($u['role_name'] === 'teacher') ? e($u['teacher_first'].' '.$u['teacher_last'].' ('.$u['position'].')') : '—' ?>
                            </td>
                            <td>
                                <span style="color:<?= $u['is_active'] ? '#16a34a' : '#dc2626' ?>">
                                    <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td style="display:flex; gap:8px;">
                                <button class="btn btn-warning btn-sm" onclick="openEditModal(<?= $u['user_id'] ?>, '<?= e($u['email'] ?? '') ?>', '<?= e($u['role_name']) ?>')">Edit</button>
                                <a href="manage_users.php?toggle=<?= $u['user_id'] ?>" class="btn btn-warning btn-sm">Toggle</a>
                                <a href="manage_users.php?delete=<?= $u['user_id'] ?>" class="btn btn-danger btn-sm"
                                   onclick="return confirm('PERMANENTLY delete this user and ALL associated records?')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Edit User Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal">
        <button class="close-btn" onclick="closeModal()">&times;</button>
        <h3>Edit User</h3>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="edit_user">
            <input type="hidden" name="user_id" id="editUserId">
            <div class="form-group">
                <label>Email *</label>
                <input type="email" name="email" id="editEmail" required>
            </div>
            <div class="form-group">
                <label>Role *</label>
                <select name="role" id="editRole" required>
                    <option value="admin">Admin</option>
                    <option value="teacher">Teacher</option>
                    <option value="bursar">Bursar</option>
                    <option value="student">Student</option>
                </select>
            </div>
            <div class="form-group">
                <label>New Password (leave blank to keep current)</label>
                <input type="password" name="password" placeholder="Min 6 characters">
            </div>
            <button type="submit" class="btn btn-success">Save Changes</button>
        </form>
    </div>
</div>

<script>
    function openEditModal(userId, email, role) {
        document.getElementById('editUserId').value = userId;
        document.getElementById('editEmail').value = email;
        document.getElementById('editRole').value = role;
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