<?php
// stores.php
require_once 'config/db.php';

$master = getMasterPDO();
$factories = $master->query("SELECT office_title, db_name FROM factories WHERE office_type='factory' AND is_active=1")->fetchAll();

// Determine target DB
$selectedDb = $_SESSION['db_name'];
if (in_array($_SESSION['role'], ['admin', 'sadmin'], true)) {
    $selectedDb = $_GET['db'] ?? $_POST['target_db'] ?? ($factories[0]['db_name'] ?? 'sfcl_db');
}

$pdo = getFactoryPDO($selectedDb);
$canEdit = in_array($_SESSION['role'], ['admin', 'sadmin'], true);
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    $factory_name = strtoupper(trim($_POST['factory_name']));
    $store_code   = strtoupper(trim($_POST['store_code']));
    $store_name   = trim($_POST['store_name']);
    $incharge     = strtoupper(trim($_POST['store_incharge_emp_id']));
    $keeper       = strtoupper(trim($_POST['store_keeper_emp_id']));

    $stmt = $pdo->prepare("INSERT INTO stores (factory_name, store_code, store_name, store_incharge_emp_id, store_keeper_emp_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$factory_name, $store_code, $store_name, $incharge, $keeper]);
    $msg = "Store '$store_name' ($store_code) added successfully.";
}

// Fetch factory users from master DB for dropdowns
$facUsersStmt = $master->prepare("SELECT emp_id, user_fullname, addl_role FROM users WHERE db_name = ? AND status = 1");
$facUsersStmt->execute([$selectedDb]);
$facUsers = $facUsersStmt->fetchAll();

$stores = $pdo->query("SELECT * FROM stores ORDER BY id ASC")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><title>Add &amp; Manage Stores</title></head>
<body style="font-family:Arial,sans-serif; margin:20px;">
<?php include 'includes/navbar.php'; ?>

<h2>Factory Stores Configuration (<code><?= htmlspecialchars($selectedDb) ?></code>)</h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

<?php if ($canEdit): ?>
<form method="GET" style="margin-bottom:15px;">
    <label><strong>Select Factory Database:</strong></label>
    <select name="db" onchange="this.form.submit()">
        <?php foreach ($factories as $f): ?>
            <option value="<?= $f['db_name'] ?>" <?= $selectedDb === $f['db_name'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($f['office_title'] . " (" . $f['db_name'] . ")") ?>
            </option>
        <?php endforeach; ?>
    </select>
</form>

<div style="border:1px solid #ccc; padding:15px; background:#f9f9f9; margin-bottom:20px;">
    <h3>Add New Store</h3>
    <form method="POST">
        <input type="hidden" name="target_db" value="<?= htmlspecialchars($selectedDb) ?>">
        Factory Name*: <input type="text" name="factory_name" value="<?= strtoupper(str_replace('_db', '', $selectedDb)) ?>" required>
        Store Code*: <input type="text" name="store_code" placeholder="e.g. CHEM" required>
        Store Name*: <input type="text" name="store_name" placeholder="e.g. Chemical & Acid Store" required><br><br>
        Store In-Charge*: 
        <select name="store_incharge_emp_id" required>
            <?php foreach ($facUsers as $u): ?>
                <option value="<?= $u['emp_id'] ?>"><?= htmlspecialchars($u['emp_id'] . ' - ' . $u['user_fullname'] . ' (' . $u['addl_role'] . ')') ?></option>
            <?php endforeach; ?>
        </select>
        Store Keeper*: 
        <select name="store_keeper_emp_id" required>
            <?php foreach ($facUsers as $u): ?>
                <option value="<?= $u['emp_id'] ?>"><?= htmlspecialchars($u['emp_id'] . ' - ' . $u['user_fullname'] . ' (' . $u['addl_role'] . ')') ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Save Store</button>
    </form>
</div>
<?php endif; ?>

<table border="1" cellpadding="6" cellspacing="0" width="100%">
    <tr style="background:#eee;">
        <th>Factory Name</th><th>Store Code</th><th>Store Name</th><th>Store In-Charge</th><th>Store Keeper</th><th>Status</th>
    </tr>
    <?php foreach ($stores as $s): ?>
    <tr>
        <td><?= htmlspecialchars($s['factory_name']) ?></td>
        <td><strong><?= htmlspecialchars($s['store_code']) ?></strong></td>
        <td><?= htmlspecialchars($s['store_name']) ?></td>
        <td><?= htmlspecialchars($s['store_incharge_emp_id']) ?></td>
        <td><?= htmlspecialchars($s['store_keeper_emp_id']) ?></td>
        <td><?= $s['status'] ? 'Active' : 'Inactive' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
</body>
</html>