<?php
// login.php
require_once 'config/db.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emp_id   = strtoupper(trim($_POST['emp_id'] ?? ''));
    $password = trim($_POST['password'] ?? '');

    $pdo = getMasterPDO();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE UPPER(emp_id) = ? AND status = 1 LIMIT 1");
    $stmt->execute([$emp_id]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id']       = $user['id'];
        $_SESSION['emp_id']        = $user['emp_id'];
        $_SESSION['user_fullname'] = $user['user_fullname'];
        $_SESSION['office_title']  = $user['office_title'];
        $_SESSION['role']          = $user['role'];       // user, admin, sadmin
        $_SESSION['addl_role']     = $user['addl_role'];  // store_keeper, dept_head, etc.
        $_SESSION['db_name']       = $user['db_name'];    // e.g., sfcl_db
        $_SESSION['factory_type']  = $user['factory_type'];

        if ($user['role'] === 'sadmin') {
            header("Location: sadmin_manage.php");
        } elseif ($user['role'] === 'admin') {
            header("Location: admin_consolidated_report.php");
        } else {
            header("Location: factory_dashboard.php");
        }
        exit;
    } else {
        $error = "Invalid Employee ID or Password.";
    }
}
?>
<!DOCTYPE html>
<html>
<head><title>BCIC Multi-Factory Inventory Login</title></head>
<body>
    <h2>BCIC Enterprise Inventory System</h2>
    <?php if ($error): ?><p style="color:red;"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="POST">
        <label>Employee ID:</label><br>
        <input type="text" name="emp_id" placeholder="e.g. SADMIN-01 or SFCL-101" required><br><br>
        <label>Password:</label><br>
        <input type="password" name="password" required><br><br>
        <button type="submit">Login</button>
    </form>
</body>
</html>