<?php
// sadmin_manage.php (v2 Schema Compatible)
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'sadmin') {
    die("Access Denied: Super Admin (sadmin) privileges required.");
}

$master = getMasterPDO();
$message = '';
$error = '';
$editUser = null;

/**
 * Provision a brand-new isolated factory database with the complete v2 schema
 * + default measuring units and base categories.
 */
function provisionFactoryDatabaseV2(string $dbName): void {
    if (!preg_match('/^[a-z0-9_]+$/', $dbName)) {
        throw new Exception("Invalid database name. Use lowercase letters, numbers, and underscores only (e.g., jfcl_db).");
    }

    $rootPdo = new PDO("mysql:host=" . DB_HOST . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);

    $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $rootPdo->exec("USE `$dbName`");

    $v2SchemaSQL = "
    CREATE TABLE IF NOT EXISTS stores (
        id INT AUTO_INCREMENT PRIMARY KEY,
        factory_name VARCHAR(50) NOT NULL,
        store_code VARCHAR(20) NOT NULL UNIQUE,
        store_name VARCHAR(100) NOT NULL,
        store_incharge_emp_id VARCHAR(30) NOT NULL,
        store_keeper_emp_id VARCHAR(30) NOT NULL,
        status TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );

    CREATE TABLE IF NOT EXISTS categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        category_name VARCHAR(120) NOT NULL,
        parent_id INT NULL,
        status TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
    );

    CREATE TABLE IF NOT EXISTS units (
        id INT AUTO_INCREMENT PRIMARY KEY,
        unit_type ENUM('Number', 'Pcs', 'Weight', 'Volume', 'Length', 'Packaging') NOT NULL,
        unit_name VARCHAR(50) NOT NULL,
        symbol VARCHAR(20) NOT NULL UNIQUE,
        allow_decimal ENUM('Yes', 'No') NOT NULL DEFAULT 'No',
        status TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );

    CREATE TABLE IF NOT EXISTS items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        store_id INT NOT NULL,
        category_id INT NOT NULL,
        item_code VARCHAR(50) NOT NULL UNIQUE,
        item_name VARCHAR(200) NOT NULL,
        part_no VARCHAR(80) NULL,
        unit_id INT NOT NULL,
        rack_bin_no VARCHAR(50) NULL,
        serial_required ENUM('Yes', 'No') NOT NULL DEFAULT 'No',
        warranty_applicable ENUM('Yes', 'No') NOT NULL DEFAULT 'No',
        warranty_period VARCHAR(50) NULL,
        qc_applicable ENUM('Yes', 'No') NOT NULL DEFAULT 'Yes',
        reorder_level DECIMAL(12,3) DEFAULT 0,
        current_stock DECIMAL(14,3) DEFAULT 0,
        status TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (store_id) REFERENCES stores(id),
        FOREIGN KEY (category_id) REFERENCES categories(id),
        FOREIGN KEY (unit_id) REFERENCES units(id)
    );

    CREATE TABLE IF NOT EXISTS opening_balances (
        id INT AUTO_INCREMENT PRIMARY KEY,
        store_id INT NOT NULL,
        opening_date DATE NOT NULL,
        remarks TEXT NULL,
        created_by VARCHAR(30) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (store_id) REFERENCES stores(id)
    );

    CREATE TABLE IF NOT EXISTS opening_balance_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        opening_id INT NOT NULL,
        item_id INT NOT NULL,
        opening_qty DECIMAL(14,3) NOT NULL,
        unit_price DECIMAL(14,2) DEFAULT 0,
        FOREIGN KEY (opening_id) REFERENCES opening_balances(id) ON DELETE CASCADE,
        FOREIGN KEY (item_id) REFERENCES items(id)
    );

    CREATE TABLE IF NOT EXISTS vendors (
        id INT AUTO_INCREMENT PRIMARY KEY,
        vendor_name VARCHAR(150) NOT NULL,
        address TEXT NOT NULL,
        phone_no VARCHAR(30) NOT NULL,
        email VARCHAR(100) NULL,
        bin_number VARCHAR(50) NULL,
        status TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    );

    CREATE TABLE IF NOT EXISTS vendor_contacts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        vendor_id INT NOT NULL,
        person_name VARCHAR(100) NOT NULL,
        designation VARCHAR(100) NOT NULL,
        phone_no VARCHAR(30) NULL,
        email VARCHAR(100) NULL,
        FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS purchase_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        mrr_no VARCHAR(50) NOT NULL UNIQUE,
        mrr_date DATE NOT NULL,
        po_no VARCHAR(60) NOT NULL,
        po_date DATE NOT NULL,
        vendor_id INT NOT NULL,
        app_ref VARCHAR(100) NULL,
        qc_cert_no VARCHAR(60) NOT NULL,
        procurement_type ENUM('RFQ','LTM', 'OTM', 'IOTM', 'DPM', 'Cash Purchase') NOT NULL,
        package_info VARCHAR(100) NULL,
        num_lots_supplied INT NOT NULL DEFAULT 1,
        final_delivery_date DATE NULL,
        lot_status ENUM('Partial Lot', 'Completed') NOT NULL DEFAULT 'Completed',
        created_by VARCHAR(30) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (vendor_id) REFERENCES vendors(id)
    );

    CREATE TABLE IF NOT EXISTS purchase_order_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        po_id INT NOT NULL,
        item_id INT NOT NULL,
        batch_lot_no VARCHAR(60) NULL,
        expiry_date DATE NULL,
        serial_numbers TEXT NULL,
        received_qty DECIMAL(14,3) NOT NULL,
        unit_price DECIMAL(14,2) NOT NULL,
        total_price DECIMAL(16,2) NOT NULL,
        remark VARCHAR(255) NULL,
        FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
        FOREIGN KEY (item_id) REFERENCES items(id)
    );

    CREATE TABLE IF NOT EXISTS direct_purchases (
        id INT AUTO_INCREMENT PRIMARY KEY,
        memo_no VARCHAR(60) NOT NULL UNIQUE,
        po_date DATE NOT NULL,
        vendor_id INT NOT NULL,
        total_price DECIMAL(16,2) DEFAULT 0,
        status ENUM('Draft', 'Received', 'Cancelled') NOT NULL DEFAULT 'Received',
        created_by VARCHAR(30) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (vendor_id) REFERENCES vendors(id)
    );

    CREATE TABLE IF NOT EXISTS direct_purchase_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        dp_id INT NOT NULL,
        item_id INT NOT NULL,
        quantity DECIMAL(14,3) NOT NULL,
        unit_price DECIMAL(14,2) NOT NULL,
        total_price DECIMAL(16,2) NOT NULL,
        FOREIGN KEY (dp_id) REFERENCES direct_purchases(id) ON DELETE CASCADE,
        FOREIGN KEY (item_id) REFERENCES items(id)
    );

    CREATE TABLE IF NOT EXISTS store_requisitions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        memo_no VARCHAR(60) NOT NULL UNIQUE,
        sr_date DATE NOT NULL,
        store_id INT NOT NULL,
        sr_mode ENUM('DIGITAL', 'HARD_COPY') NOT NULL DEFAULT 'DIGITAL',
        requisition_type ENUM('Department/Division', 'Person') NOT NULL,
        division_or_person_name VARCHAR(120) NOT NULL,
        for_whom_needed VARCHAR(150) NOT NULL,
        receiver_name VARCHAR(100) NOT NULL,
        initiated_by_emp_id VARCHAR(30) NOT NULL,
        dept_head_emp_id VARCHAR(30) NULL,
        dept_approved_at DATETIME NULL,
        store_incharge_emp_id VARCHAR(30) NULL,
        forwarded_to_keeper_emp_id VARCHAR(30) NULL,
        forwarded_at DATETIME NULL,
        disbursed_by_emp_id VARCHAR(30) NULL,
        disbursed_at DATETIME NULL,
        status ENUM('PENDING_DEPT_HEAD', 'APPROVED_DEPT_HEAD', 'FORWARDED_TO_KEEPER', 'DISBURSED', 'REJECTED') NOT NULL DEFAULT 'PENDING_DEPT_HEAD',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (store_id) REFERENCES stores(id)
    );

    CREATE TABLE IF NOT EXISTS store_requisition_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sr_id INT NOT NULL,
        item_id INT NOT NULL,
        qty_needed DECIMAL(14,3) NOT NULL,
        qty_dispatched DECIMAL(14,3) DEFAULT 0,
        remarks VARCHAR(255) NULL,
        FOREIGN KEY (sr_id) REFERENCES store_requisitions(id) ON DELETE CASCADE,
        FOREIGN KEY (item_id) REFERENCES items(id)
    );

    CREATE TABLE IF NOT EXISTS stock_ledger (
        id INT AUTO_INCREMENT PRIMARY KEY,
        store_id INT NOT NULL,
        item_id INT NOT NULL,
        trans_date DATE NOT NULL,
        trans_type ENUM('OPENING', 'IN_MRR', 'IN_DIRECT_PO', 'OUT_SR_DIGITAL', 'OUT_SR_HARDCOPY', 'ADJUSTMENT') NOT NULL,
        ref_memo_no VARCHAR(60) NOT NULL,
        po_no VARCHAR(60) NULL,
        particulars VARCHAR(200) NOT NULL,
        qty_in DECIMAL(14,3) DEFAULT 0,
        qty_out DECIMAL(14,3) DEFAULT 0,
        balance_qty DECIMAL(14,3) NOT NULL,
        unit_rate DECIMAL(14,2) DEFAULT 0,
        balance_value DECIMAL(16,2) DEFAULT 0,
        created_by VARCHAR(30) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (store_id) REFERENCES stores(id),
        FOREIGN KEY (item_id) REFERENCES items(id)
    );

    INSERT IGNORE INTO units (id, unit_type, unit_name, symbol, allow_decimal) VALUES
    (1, 'Pcs', 'Pieces', 'PCS', 'No'),
    (2, 'Weight', 'Metric Ton', 'MT', 'Yes'),
    (3, 'Weight', 'Kilogram', 'KG', 'Yes'),
    (4, 'Packaging', 'Bale', 'BALE', 'No'),
    (5, 'Volume', 'Liter', 'LTR', 'Yes');

    INSERT IGNORE INTO categories (id, category_name, parent_id) VALUES
    (1, 'Spare Parts', NULL),
    (2, 'Chemicals & Raw Materials', NULL),
    (3, 'Bags & Packaging', NULL),
    (4, 'General & Stationery', NULL),
    (5, 'Medical & Medicine', NULL);
    ";

    $rootPdo->exec($v2SchemaSQL);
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
                provisionFactoryDatabaseV2($db_name);
            }

            $stmt = $master->prepare("INSERT INTO factories 
                (office_title, factory_full_name, office_type, factory_type, db_name) 
                VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$office_title, $factory_full_name, $office_type, $factory_type, $db_name]);
            $message = "Factory '$office_title' created and v2 database '$db_name' initialized with all tables.";
        }

        elseif ($action === 'save_user') {
            $editId           = (int)($_POST['edit_user_id'] ?? 0);
            $emp_id           = strtoupper(trim($_POST['emp_id']));
            $user_fullname    = trim($_POST['user_fullname']);
            $user_designation = trim($_POST['user_designation']);
            $division_section = trim($_POST['division_section']);
            $office_title     = strtoupper(trim($_POST['office_title']));
            $role             = $_POST['role'];
            $addl_role        = trim($_POST['addl_role']);
            $mobile_no        = trim($_POST['mobile_no']);
            $email            = trim($_POST['email'] ?? '');
            $raw_password     = trim($_POST['password'] ?? '');

            $fStmt = $master->prepare("SELECT office_type, factory_type, db_name FROM factories WHERE office_title = ?");
            $fStmt->execute([$office_title]);
            $fac = $fStmt->fetch();

            if (!$fac) {
                throw new Exception("Selected Office/Factory does not exist.");
            }

            if ($editId > 0) {
                if ($raw_password !== '') {
                    $hash = password_hash($raw_password, PASSWORD_DEFAULT);
                    $uStmt = $master->prepare("UPDATE users SET 
                        emp_id=?, user_fullname=?, user_designation=?, division_section=?, 
                        office_type=?, office_title=?, role=?, addl_role=?, password=?, 
                        mobile_no=?, email=?, db_name=?, factory_type=? 
                        WHERE id=?");
                    $uStmt->execute([
                        $emp_id, $user_fullname, $user_designation, $division_section,
                        $fac['office_type'], $office_title, $role, $addl_role, $hash,
                        $mobile_no, $email ?: null, $fac['db_name'], $fac['factory_type'], $editId
                    ]);
                } else {
                    $uStmt = $master->prepare("UPDATE users SET 
                        emp_id=?, user_fullname=?, user_designation=?, division_section=?, 
                        office_type=?, office_title=?, role=?, addl_role=?, 
                        mobile_no=?, email=?, db_name=?, factory_type=? 
                        WHERE id=?");
                    $uStmt->execute([
                        $emp_id, $user_fullname, $user_designation, $division_section,
                        $fac['office_type'], $office_title, $role, $addl_role,
                        $mobile_no, $email ?: null, $fac['db_name'], $fac['factory_type'], $editId
                    ]);
                }
                $message = "User '$user_fullname' ($emp_id) updated successfully.";
            } else {
                if ($raw_password === '') {
                    throw new Exception("Password is required when creating a new user.");
                }
                $hash = password_hash($raw_password, PASSWORD_DEFAULT);
                $uStmt = $master->prepare("INSERT INTO users 
                    (emp_id, user_fullname, user_designation, division_section, office_type, office_title, role, addl_role, password, mobile_no, email, db_name, factory_type) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $uStmt->execute([
                    $emp_id, $user_fullname, $user_designation, $division_section,
                    $fac['office_type'], $office_title, $role, $addl_role,
                    $hash, $mobile_no, $email ?: null, $fac['db_name'], $fac['factory_type']
                ]);
                $message = "User '$user_fullname' ($emp_id) created and locked to database '{$fac['db_name']}'.";
            }
        }

        elseif ($action === 'toggle_user_status') {
            $uid = (int)$_POST['user_id'];
            $master->prepare("UPDATE users SET status = IF(status=1, 0, 1) WHERE id = ?")->execute([$uid]);
            $message = "User access status updated.";
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Load User for Editing if ?edit_user=ID is passed
if (isset($_GET['edit_user'])) {
    $eStmt = $master->prepare("SELECT * FROM users WHERE id = ?");
    $eStmt->execute([(int)$_GET['edit_user']]);
    $editUser = $eStmt->fetch();
}

$factories = $master->query("SELECT * FROM factories ORDER BY office_title ASC")->fetchAll();
$users = $master->query("SELECT * FROM users ORDER BY office_title ASC, emp_id ASC")->fetchAll();

$addlRolesList = [
    'dept_user'               => 'Department User (Initiate Digital SR)',
    'dept_head'               => 'Department / Division Head (Approve SR)',
    'store_incharge'          => 'Store In-Charge (All Stores, Hard Copy & SR Routing)',
    'store_keeper'        => 'Store Keeper', //(All Stores, Hard Copy & SR Routing)',
    'store_keeper_mechanical' => 'Store Keeper - Mechanical Store',
    'store_keeper_electrical' => 'Store Keeper - Electrical & Instrument Store',
    'store_keeper_chemical'   => 'Store Keeper - Chemical & Raw Material Store',
    'store_keeper_bag'        => 'Store Keeper - Bag & Packaging Godown',
    'store_keeper_gen'        => 'Store Keeper - General & Stationery Store',
    'store_keeper_med'        => 'Store Keeper - Medical & Hospital Store',
    'ho_viewer'               => 'Head Office Viewer (Analytics & Print)',
    'system_admin'            => 'System Super Admin'
];
?>
<!DOCTYPE html>
<html>
<head>
    <title>Super Admin (sadmin) — BCIC Enterprise Management</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f4f6f8; }
        .grid { display: flex; gap: 24px; flex-wrap: wrap; margin-bottom: 24px; }
        .card { background: #fff; border: 1px solid #ccc; padding: 18px; border-radius: 6px; flex: 1; min-width: 350px; }
        .row { display: flex; gap: 12px; flex-wrap: wrap; }
        .col { flex: 1; min-width: 160px; }
        input, select { width: 100%; padding: 6px; margin: 4px 0 10px; box-sizing: border-box; }
        table { width: 100%; border-collapse: collapse; background: #fff; font-size: 13px; }
        th, td { border: 1px solid #ccc; padding: 7px; text-align: left; }
        th { background: #e9ecef; }
        .btn { padding: 8px 14px; background: #1b365d; color: #fff; border: none; border-radius: 4px; cursor: pointer; }
    </style>
</head>
<body>

<?php include 'includes/navbar.php'; ?>

<h2>Super Admin Control Panel (<code>sadmin</code>)</h2>
<?php if ($message): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($message) ?></p><?php endif; ?>
<?php if ($error): ?><p style="color:red; font-weight:bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

<div class="grid">
    <!-- Panel 1: Create Factory + Auto-Provision v2 Database -->
    <div class="card">
        <h3>1. Create New Factory / Office &amp; Auto-Build DB</h3>
        <form method="POST">
            <input type="hidden" name="action" value="create_factory">

            <label>Office Title (Short Code, e.g., JFCL, BISFL, CCCL)*:</label>
            <input type="text" name="office_title" placeholder="e.g. JFCL" required>

            <label>Full Factory / Office Name*:</label>
            <input type="text" name="factory_full_name" placeholder="e.g. Jamuna Fertilizer Company Ltd." required>

            <div class="row">
                <div class="col">
                    <label>Office Type*:</label>
                    <select name="office_type">
                        <option value="factory">Factory</option>
                        <option value="head_office">Head Office</option>
                    </select>
                </div>
                <div class="col">
                    <label>Factory Product Type*:</label>
                    <select name="factory_type">
                        <option value="urea">Urea Fertilizer (SFCL/JFCL/CUFL/AFCCL/GPFPLC)</option>
                        <option value="tsp">TSP Fertilizer (TSPCL)</option>
                        <option value="dap">DAP Fertilizer (DAPFCL)</option>
                        <option value="paper">Paper &amp; Pulp (KPML)</option>
                        <option value="glass">Sheet Glass (UGSFCL)</option>
                        <option value="ceramic">Insulator &amp; Sanitaryware (BISFL)</option>
                        <option value="cement">Cement (CCCL)</option>
                        <option value="head_office">Head Office</option>
                    </select>
                </div>
            </div>

            <label>Isolated Database Name (e.g., jfcl_db)*:</label>
            <input type="text" name="db_name" pattern="[a-z0-9_]+" placeholder="lowercase_with_underscore" required>

            <button type="submit" class="btn">Create Factory &amp; Initialize v2 Database</button>
        </form>

        <h4 style="margin-top:20px;">Registered Factories &amp; Databases</h4>
        <table>
            <tr><th>Office</th><th>Type</th><th>Database</th><th>Status</th></tr>
            <?php foreach ($factories as $f): ?>
            <tr>
                <td><strong><?= htmlspecialchars($f['office_title']) ?></strong></td>
                <td><?= htmlspecialchars($f['factory_type']) ?></td>
                <td><code><?= htmlspecialchars($f['db_name']) ?></code></td>
                <td><?= $f['is_active'] ? 'Active' : 'Inactive' ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>

    <!-- Panel 2: Create / Edit System User -->
    <div class="card">
        <h3><?= $editUser ? '2. Edit User: ' . htmlspecialchars($editUser['emp_id']) : '2. Create Employee / System User' ?></h3>
        <form method="POST">
            <input type="hidden" name="action" value="save_user">
            <input type="hidden" name="edit_user_id" value="<?= $editUser['id'] ?? 0 ?>">

            <div class="row">
                <div class="col">
                    <label>Employee ID*:</label>
                    <input type="text" name="emp_id" value="<?= htmlspecialchars($editUser['emp_id'] ?? '') ?>" required>
                </div>
                <div class="col">
                    <label>Full Name*:</label>
                    <input type="text" name="user_fullname" value="<?= htmlspecialchars($editUser['user_fullname'] ?? '') ?>" required>
                </div>
            </div>

            <div class="row">
                <div class="col">
                    <label>Designation*:</label>
                    <input type="text" name="user_designation" value="<?= htmlspecialchars($editUser['user_designation'] ?? '') ?>" required>
                </div>
                <div class="col">
                    <label>Division / Section*:</label>
                    <input type="text" name="division_section" value="<?= htmlspecialchars($editUser['division_section'] ?? '') ?>" required>
                </div>
            </div>

            <div class="row">
                <div class="col">
                    <label>Assign Factory / Office (Sets DB)*:</label>
                    <select name="office_title" required>
                        <?php foreach ($factories as $f): ?>
                            <option value="<?= htmlspecialchars($f['office_title']) ?>" 
                                <?= ($editUser && $editUser['office_title'] === $f['office_title']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($f['office_title'] . " (" . $f['db_name'] . ")") ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col">
                    <label>System Role (`role`)*:</label>
                    <select name="role">
                        <option value="user" <?= ($editUser && $editUser['role'] === 'user') ? 'selected' : '' ?>>Factory User (user)</option>
                        <option value="admin" <?= ($editUser && $editUser['role'] === 'admin') ? 'selected' : '' ?>>Central Admin (admin)</option>
                        <option value="sadmin" <?= ($editUser && $editUser['role'] === 'sadmin') ? 'selected' : '' ?>>Super Admin (sadmin)</option>
                    </select>
                </div>
            </div>

            <label>Functional Store / Dept Role (`addl_role`)*:</label>
            <select name="addl_role" required>
                <?php foreach ($addlRolesList as $key => $label): ?>
                    <option value="<?= $key ?>" <?= ($editUser && $editUser['addl_role'] === $key) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <div class="row">
                <div class="col">
                    <label>Mobile No*:</label>
                    <input type="text" name="mobile_no" value="<?= htmlspecialchars($editUser['mobile_no'] ?? '') ?>" required>
                </div>
                <div class="col">
                    <label>Email:</label>
                    <input type="email" name="email" value="<?= htmlspecialchars($editUser['email'] ?? '') ?>">
                </div>
            </div>

            <label><?= $editUser ? 'New Password (leave blank to keep current):' : 'Initial Password*:' ?></label>
            <input type="password" name="password" <?= $editUser ? '' : 'required' ?>>

            <button type="submit" class="btn"><?= $editUser ? 'Update User' : 'Create User' ?></button>
            <?php if ($editUser): ?>
                <a href="sadmin_manage.php" style="margin-left:10px;">Cancel Edit</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Complete User Directory -->
<h3>All Registered System Users</h3>
<table>
    <tr>
        <th>Emp ID</th><th>Full Name</th><th>Designation</th><th>Division/Section</th>
        <th>Office</th><th>Assigned DB</th><th>Role</th><th>Functional Role</th><th>Status</th><th>Manage</th>
    </tr>
    <?php foreach ($users as $u): ?>
    <tr>
        <td><strong><?= htmlspecialchars($u['emp_id']) ?></strong></td>
        <td><?= htmlspecialchars($u['user_fullname']) ?></td>
        <td><?= htmlspecialchars($u['user_designation']) ?></td>
        <td><?= htmlspecialchars($u['division_section']) ?></td>
        <td><?= htmlspecialchars($u['office_title']) ?></td>
        <td><code><?= htmlspecialchars($u['db_name']) ?></code></td>
        <td><?= htmlspecialchars($u['role']) ?></td>
        <td><?= htmlspecialchars($u['addl_role']) ?></td>
        <td style="color:<?= $u['status'] ? 'green' : 'red' ?>;">
            <strong><?= $u['status'] ? 'Active' : 'Disabled' ?></strong>
        </td>
        <td>
            <a href="sadmin_manage.php?edit_user=<?= $u['id'] ?>">Edit</a> |
            <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="toggle_user_status">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <button type="submit" style="font-size:11px;"><?= $u['status'] ? 'Disable' : 'Enable' ?></button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
</table>

</body>
</html>