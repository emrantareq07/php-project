<?php
// sadmin_manage.php
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'sadmin') {
    die("Access Denied: Super Admin privileges required.");
}

$master = getMasterPDO();
$message = '';
$error = '';

/**
 * Helper: Creates a new isolated factory database and initializes standard tables
 */
function provisionFactoryDatabase(string $dbName): void {
    // Strictly sanitize DB name (alphanumeric + underscore only)
    if (!preg_match('/^[a-z0-9_]+$/', $dbName)) {
        throw new Exception("Invalid database name format. Use lowercase letters, numbers, and underscores only.");
    }

    $rootPdo = new PDO("mysql:host=" . DB_HOST . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);

    $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $rootPdo->exec("USE `$dbName`");

    $schemaSQL = "
    CREATE TABLE IF NOT EXISTS stores (
        id INT AUTO_INCREMENT PRIMARY KEY,
        store_code VARCHAR(20) NOT NULL UNIQUE,
        store_name VARCHAR(100) NOT NULL
    );

    INSERT IGNORE INTO stores (store_code, store_name) VALUES
    ('SPARE', 'Spare Parts Store'),
    ('CHEM', 'Chemical & Raw Material Store'),
    ('BAG', 'Bag Godown (WPP/HDPE)'),
    ('GEN', 'General & Stationery Godown'),
    ('MED', 'Medical & Medicine Store');

    CREATE TABLE IF NOT EXISTS items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        store_id INT NOT NULL,
        item_code VARCHAR(50) NOT NULL UNIQUE,
        part_no VARCHAR(80) NULL,
        item_name VARCHAR(200) NOT NULL,
        specification TEXT NULL,
        unit VARCHAR(30) NOT NULL,
        rack_bin_no VARCHAR(50) NULL,
        reorder_level DECIMAL(12,2) DEFAULT 0,
        current_stock DECIMAL(14,3) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (store_id) REFERENCES stores(id)
    );

    CREATE TABLE IF NOT EXISTS stock_receipts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        mrr_no VARCHAR(50) NOT NULL UNIQUE,
        mrr_date DATE NOT NULL,
        po_no VARCHAR(60) NOT NULL,
        po_date DATE NOT NULL,
        supplier_name VARCHAR(150) NOT NULL,
        qc_cert_no VARCHAR(60) NOT NULL,
        received_by_emp_id VARCHAR(30) NOT NULL,
        remarks TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );

    CREATE TABLE IF NOT EXISTS stock_receipt_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        receipt_id INT NOT NULL,
        item_id INT NOT NULL,
        batch_lot_no VARCHAR(60) NULL,
        expiry_date DATE NULL,
        received_qty DECIMAL(14,3) NOT NULL,
        unit_rate DECIMAL(14,2) DEFAULT 0,
        FOREIGN KEY (receipt_id) REFERENCES stock_receipts(id) ON DELETE CASCADE,
        FOREIGN KEY (item_id) REFERENCES items(id)
    );

    CREATE TABLE IF NOT EXISTS store_requisitions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sr_no VARCHAR(50) NOT NULL UNIQUE,
        sr_date DATE NOT NULL,
        sr_mode ENUM('HARD_COPY', 'DIGITAL') NOT NULL DEFAULT 'HARD_COPY',
        department VARCHAR(100) NOT NULL,
        requested_by_emp_id VARCHAR(30) NOT NULL,
        approved_by_emp_id VARCHAR(30) NULL,
        status ENUM('PENDING_APPROVAL', 'APPROVED', 'ISSUED', 'REJECTED') NOT NULL DEFAULT 'APPROVED',
        issued_by_emp_id VARCHAR(30) NULL,
        issued_at DATETIME NULL,
        purpose TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );

    CREATE TABLE IF NOT EXISTS store_requisition_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sr_id INT NOT NULL,
        item_id INT NOT NULL,
        requested_qty DECIMAL(14,3) NOT NULL,
        issued_qty DECIMAL(14,3) DEFAULT 0,
        FOREIGN KEY (sr_id) REFERENCES store_requisitions(id) ON DELETE CASCADE,
        FOREIGN KEY (item_id) REFERENCES items(id)
    );

    CREATE TABLE IF NOT EXISTS stock_ledger (
        id INT AUTO_INCREMENT PRIMARY KEY,
        item_id INT NOT NULL,
        trans_type ENUM('IN_MRR', 'OUT_SR', 'ADJUSTMENT') NOT NULL,
        ref_no VARCHAR(60) NOT NULL,
        po_no VARCHAR(60) NULL,
        trans_date DATE NOT NULL,
        qty_in DECIMAL(14,3) DEFAULT 0,
        qty_out DECIMAL(14,3) DEFAULT 0,
        balance_after DECIMAL(14,3) NOT NULL,
        created_by VARCHAR(30) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (item_id) REFERENCES items(id)
    );
    ";

    $rootPdo->exec($schemaSQL);
}

// Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create_factory') {
            $office_title      = strtoupper(trim($_POST['office_title']));
            $factory_full_name = trim($_POST['factory_full_name']);
            $office_type       = $_POST['office_type'];
            $factory_type      = $_POST['factory_type'];
            $db_name           = strtolower(trim($_POST['db_name']));

            if ($office_type === 'factory') {
                provisionFactoryDatabase($db_name);
            }

            $stmt = $master->prepare("INSERT INTO factories 
                (office_title, factory_full_name, office_type, factory_type, db_name) 
                VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$office_title, $factory_full_name, $office_type, $factory_type, $db_name]);
            $message = "Factory '$office_title' created and database '$db_name' initialized.";
        }

        if ($action === 'create_user') {
            $emp_id           = trim($_POST['emp_id']);
            $user_fullname    = trim($_POST['user_fullname']);
            $user_designation = trim($_POST['user_designation']);
            $division_section = trim($_POST['division_section']);
            $office_title     = strtoupper(trim($_POST['office_title']));
            $role             = $_POST['role'];
            $addl_role        = trim($_POST['addl_role']);
            $mobile_no        = trim($_POST['mobile_no']);
            $email            = trim($_POST['email']);
            $password_hash    = password_hash($_POST['password'], PASSWORD_BCRYPT);

            // Fetch matching factory metadata automatically
            $fStmt = $master->prepare("SELECT office_type, factory_type, db_name FROM factories WHERE office_title = ?");
            $fStmt->execute([$office_title]);
            $fac = $fStmt->fetch();

            if (!$fac) {
                throw new Exception("Selected Office/Factory does not exist.");
            }

            $uStmt = $master->prepare("INSERT INTO users 
                (emp_id, user_fullname, user_designation, division_section, office_type, office_title, role, addl_role, password, mobile_no, email, db_name, factory_type) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $uStmt->execute([
                $emp_id, $user_fullname, $user_designation, $division_section,
                $fac['office_type'], $office_title, $role, $addl_role,
                $password_hash, $mobile_no, $email, $fac['db_name'], $fac['factory_type']
            ]);
            $message = "User '$user_fullname' ($emp_id) assigned to {$fac['db_name']}.";
        }

        if ($action === 'toggle_user_status') {
            $uid = (int)$_POST['user_id'];
            $master->prepare("UPDATE users SET status = IF(status=1, 0, 1) WHERE id = ?")->execute([$uid]);
            $message = "User status updated.";
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$factories = $master->query("SELECT * FROM factories ORDER BY office_title ASC")->fetchAll();
$users = $master->query("SELECT * FROM users ORDER BY office_title ASC, emp_id ASC")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Super Admin - BCIC Factory & User Management</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .grid { display: flex; gap: 30px; flex-wrap: wrap; }
        .card { border: 1px solid #ccc; padding: 15px; border-radius: 5px; flex: 1; min-width: 340px; }
        input, select { width: 100%; padding: 6px; margin: 5px 0 12px; box-sizing: border-box; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 13px; }
        th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
        th { background: #f2f2f2; }
    </style>
</head>
<body>
    <h2>Super Admin Panel (<code>sadmin</code>) — Factory & User Provisioning</h2>
    <?php if ($message): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p style="color:red; font-weight:bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <div class="grid">
        <!-- Form 1: Create Factory + Auto-Provision DB -->
        <div class="card">
            <h3>1. Create New Factory / Office & Database</h3>
            <form method="POST">
                <input type="hidden" name="action" value="create_factory">
                <label>Office Title (Short Code, e.g. AFCCL):</label>
                <input type="text" name="office_title" required>

                <label>Full Factory / Office Name:</label>
                <input type="text" name="factory_full_name" required>

                <label>Office Type:</label>
                <select name="office_type">
                    <option value="factory">Factory</option>
                    <option value="head_office">Head Office</option>
                </select>

                <label>Factory Product Type:</label>
                <select name="factory_type">
                    <option value="urea">Urea Fertilizer</option>
                    <option value="tsp">TSP Fertilizer</option>
                    <option value="dap">DAP Fertilizer</option>
                    <option value="paper">Paper & Pulp (KPML)</option>
                    <option value="glass">Sheet Glass (UGSFCL)</option>
                    <option value="ceramic">Insulator & Sanitaryware (BISFL)</option>
                    <option value="cement">Cement (CCCL)</option>
                    <option value="head_office">Head Office</option>
                </select>

                <label>Target Database Name (e.g. afccl_db):</label>
                <input type="text" name="db_name" pattern="[a-z0-9_]+" required>

                <button type="submit">Create Factory & Initialize DB</button>
            </form>
        </div>

        <!-- Form 2: Create User -->
        <div class="card">
            <h3>2. Create Employee / System User</h3>
            <form method="POST">
                <input type="hidden" name="action" value="create_user">
                <label>Employee ID:</label>
                <input type="text" name="emp_id" required>

                <label>Full Name:</label>
                <input type="text" name="user_fullname" required>

                <label>Designation:</label>
                <input type="text" name="user_designation" required>

                <label>Division / Section:</label>
                <input type="text" name="division_section" required>

                <label>Assign Factory / Office:</label>
                <select name="office_title" required>
                    <?php foreach ($factories as $f): ?>
                        <option value="<?= htmlspecialchars($f['office_title']) ?>">
                            <?= htmlspecialchars($f['office_title'] . " (" . $f['db_name'] . ")") ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label>System Role:</label>
                <select name="role">
                    <option value="user">Factory User (user)</option>
                    <option value="admin">Head Office Viewer (admin)</option>
                    <option value="sadmin">Super Admin (sadmin)</option>
                </select>

                <label>Functional Role (addl_role):</label>
                <select name="addl_role">
                    <option value="store_keeper">Store Keeper (Receive & Dispatch)</option>
                    <option value="dept_user">Department User (Create Digital SR)</option>
                    <option value="dept_head">Department Head (Approve Digital SR)</option>
                    <option value="qc_officer">QC Officer</option>
                    <option value="viewer">Read-Only Viewer</option>
                </select>

                <label>Mobile No:</label>
                <input type="text" name="mobile_no" required>

                <label>Email:</label>
                <input type="email" name="email">

                <label>Initial Password:</label>
                <input type="password" name="password" required>

                <button type="submit">Create User</button>
            </form>
        </div>
    </div>

    <h3>Registered Users Across All Factories</h3>
    <table>
        <tr>
            <th>Emp ID</th><th>Name</th><th>Designation</th><th>Division</th>
            <th>Office</th><th>DB Name</th><th>Role</th><th>Addl Role</th><th>Status</th><th>Action</th>
        </tr>
        <?php foreach ($users as $u): ?>
        <tr>
            <td><?= htmlspecialchars($u['emp_id']) ?></td>
            <td><?= htmlspecialchars($u['user_fullname']) ?></td>
            <td><?= htmlspecialchars($u['user_designation']) ?></td>
            <td><?= htmlspecialchars($u['division_section']) ?></td>
            <td><?= htmlspecialchars($u['office_title']) ?></td>
            <td><code><?= htmlspecialchars($u['db_name']) ?></code></td>
            <td><?= htmlspecialchars($u['role']) ?></td>
            <td><?= htmlspecialchars($u['addl_role']) ?></td>
            <td><?= $u['status'] ? 'Active' : 'Disabled' ?></td>
            <td>
                <form method="POST" style="margin:0;">
                    <input type="hidden" name="action" value="toggle_user_status">
                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                    <button type="submit"><?= $u['status'] ? 'Disable' : 'Enable' ?></button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>