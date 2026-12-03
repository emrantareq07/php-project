<?php
// create_digital_sr.php
require_once 'config/db.php';

if ($_SESSION['role'] !== 'user') {
    die("Access Denied.");
}

$pdo = getFactoryPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sr_no      = trim($_POST['sr_no']);
    $sr_date    = $_POST['sr_date'];
    $department = trim($_POST['department']);
    $purpose    = trim($_POST['purpose']);
    $item_ids   = $_POST['item_id'] ?? [];
    $qtys       = $_POST['requested_qty'] ?? [];

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO store_requisitions 
            (sr_no, sr_date, sr_mode, department, requested_by_emp_id, status, purpose) 
            VALUES (?, ?, 'DIGITAL', ?, ?, 'PENDING_APPROVAL', ?)");
        $stmt->execute([$sr_no, $sr_date, $department, $_SESSION['emp_id'], $purpose]);
        $sr_id = $pdo->lastInsertId();

        $itemStmt = $pdo->prepare("INSERT INTO store_requisition_items (sr_id, item_id, requested_qty) VALUES (?, ?, ?)");
        $count = 0;
        for ($i = 0; $i < count($item_ids); $i++) {
            $iid = (int)$item_ids[$i];
            $qty = (float)$qtys[$i];
            if ($iid > 0 && $qty > 0) {
                $itemStmt->execute([$sr_id, $iid, $qty]);
                $count++;
            }
        }

        if ($count === 0) {
            throw new Exception("Please select at least one valid item and quantity.");
        }

        $pdo->commit();
        $msg = "Digital SR ($sr_no) submitted and sent to Department Head for approval.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $msg = "Error: " . $e->getMessage();
    }
}

$items = $pdo->query("
    SELECT i.id, i.item_code, i.part_no, i.item_name, i.unit, i.current_stock, s.store_code 
    FROM items i JOIN stores s ON i.store_id = s.id 
    ORDER BY s.store_code, i.item_name
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><title>Create Digital Store Requisition (SR)</title></head>
<body>
    <h2>New Online Store Requisition — <?= htmlspecialchars($_SESSION['office_title']) ?></h2>
    <?php if ($msg): ?><p><strong><?= htmlspecialchars($msg) ?></strong></p><?php endif; ?>

    <form method="POST">
        <label>SR Number:</label>
        <input type="text" name="sr_no" value="SR-<?= date('Ymd-His') ?>" required><br><br>

        <label>SR Date:</label>
        <input type="date" name="sr_date" value="<?= date('Y-m-d') ?>" required><br><br>

        <label>Requisitioning Department / Section:</label>
        <input type="text" name="department" placeholder="e.g., Urea Plant Mechanical / Electrical" required><br><br>

        <label>Work Order / Purpose:</label>
        <input type="text" name="purpose" size="50" placeholder="e.g., Ammonia Compressor P-101 Overhaul" required><br><br>

        <h4>Requested Items (Up to 5 line items per SR)</h4>
        <table border="1" cellpadding="6" cellspacing="0">
            <tr><th>#</th><th>Select Item (Available Stock Shown)</th><th>Required Qty</th></tr>
            <?php for ($row = 1; $row <= 5; $row++): ?>
            <tr>
                <td><?= $row ?></td>
                <td>
                    <select name="item_id[]">
                        <option value="0">-- Select Item --</option>
                        <?php foreach ($items as $it): ?>
                            <option value="<?= $it['id'] ?>">
                                [<?= $it['store_code'] ?>] <?= htmlspecialchars($it['item_code'] . ' - ' . $it['item_name']) ?> 
                                (Part: <?= htmlspecialchars($it['part_no'] ?: 'N/A') ?> | Stock: <?= $it['current_stock'] . ' ' . $it['unit'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td><input type="number" step="0.001" min="0" name="requested_qty[]"></td>
            </tr>
            <?php endfor; ?>
        </table><br>
        <button type="submit">Submit Digital SR for Approval</button>
    </form>
</body>
</html>