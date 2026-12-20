<?php
// issue_sr.php
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user' || $_SESSION['addl_role'] !== 'store_keeper') {
    die("Access Denied: Only Factory Store Keepers can issue stock.");
}

$pdo = getFactoryPDO();
$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sr_no      = strtoupper(trim($_POST['sr_no']));
    $sr_date    = $_POST['sr_date'];
    $department = trim($_POST['department']);
    $req_emp_id = strtoupper(trim($_POST['requested_by_emp_id']));
    $purpose    = trim($_POST['purpose'] ?? '');
    $item_id    = (int)$_POST['item_id'];
    $issue_qty  = (float)$_POST['issue_qty'];

    try {
        if ($item_id <= 0 || $issue_qty <= 0) {
            throw new Exception("Select a valid item and enter an issue quantity greater than 0.");
        }

        $pdo->beginTransaction();

        // 1. Lock item row and verify stock availability
        $lockStmt = $pdo->prepare("SELECT item_name, unit, current_stock FROM items WHERE id = ? FOR UPDATE");
        $lockStmt->execute([$item_id]);
        $item = $lockStmt->fetch();

        if (!$item) {
            throw new Exception("Item not found.");
        }
        if ((float)$item['current_stock'] < $issue_qty) {
            throw new Exception("Insufficient stock for '{$item['item_name']}'. Available: {$item['current_stock']} {$item['unit']}.");
        }

        // 2. Insert Hard-Copy SR Record
        $srStmt = $pdo->prepare("INSERT INTO store_requisitions 
            (sr_no, sr_date, sr_mode, department, requested_by_emp_id, status, issued_by_emp_id, issued_at, purpose) 
            VALUES (?, ?, 'HARD_COPY', ?, ?, 'ISSUED', ?, NOW(), ?)");
        $srStmt->execute([$sr_no, $sr_date, $department, $req_emp_id, $_SESSION['emp_id'], $purpose ?: null]);
        $sr_id = $pdo->lastInsertId();

        $srItemStmt = $pdo->prepare("INSERT INTO store_requisition_items 
            (sr_id, item_id, requested_qty, issued_qty) VALUES (?, ?, ?, ?)");
        $srItemStmt->execute([$sr_id, $item_id, $issue_qty, $issue_qty]);

        // 3. Deduct Stock
        $new_balance = (float)$item['current_stock'] - $issue_qty;
        $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")->execute([$new_balance, $item_id]);

        // 4. Write Stock Ledger Entry
        $ledStmt = $pdo->prepare("INSERT INTO stock_ledger 
            (item_id, trans_type, ref_no, trans_date, qty_in, qty_out, balance_after, created_by) 
            VALUES (?, 'OUT_SR', ?, ?, 0, ?, ?, ?)");
        $ledStmt->execute([$item_id, $sr_no, $sr_date, $issue_qty, $new_balance, $_SESSION['emp_id']]);

        $pdo->commit();
        $msg = "Hard-Copy SR '$sr_no' issued! Deducted -$issue_qty {$item['unit']} of '{$item['item_name']}'. Remaining Stock: $new_balance {$item['unit']}.";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = "Dispatch Failed: " . $e->getMessage();
    }
}

$items = $pdo->query("
    SELECT i.id, i.item_code, i.part_no, i.item_name, i.unit, i.current_stock, i.rack_bin_no, s.store_code 
    FROM items i JOIN stores s ON i.store_id = s.id 
    WHERE i.current_stock > 0
    ORDER BY s.store_code, i.item_name
")->fetchAll();

$recentIssues = $pdo->query("
    SELECT sr.sr_no, sr.sr_date, sr.sr_mode, sr.department, sr.requested_by_emp_id, sr.issued_at,
           i.item_code, i.item_name, i.unit, sri.issued_qty
    FROM store_requisitions sr
    JOIN store_requisition_items sri ON sr.id = sri.sr_id
    JOIN items i ON sri.item_id = i.id
    WHERE sr.status = 'ISSUED'
    ORDER BY sr.issued_at DESC LIMIT 10
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Issue Hard-Copy SR — <?= htmlspecialchars($_SESSION['office_title']) ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .box { border: 1px solid #ccc; padding: 15px; background: #fffaf5; margin-bottom: 20px; }
        .row { display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 12px; }
        .col { flex: 1; min-width: 200px; }
        input, select { width: 100%; padding: 6px; box-sizing: border-box; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
        th { background: #eee; }
    </style>
</head>
<body>
    <h2>Issue Stock Against Hard-Copy Paper SR — <?= htmlspecialchars($_SESSION['office_title']) ?></h2>
    <p><a href="factory_dashboard.php">&larr; Back to Dashboard</a></p>

    <?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    <?php if ($error): ?><p style="color:red; font-weight:bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <div class="box">
        <form method="POST">
            <div class="row">
                <div class="col">
                    <label>Hard-Copy SR Book/Slip No.:</label>
                    <input type="text" name="sr_no" placeholder="e.g. SR-BOOK-04/119" required>
                </div>
                <div class="col">
                    <label>SR Date:</label>
                    <input type="date" name="sr_date" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col">
                    <label>Receiving Department / Section:</label>
                    <input type="text" name="department" placeholder="e.g. Bagging Plant / Ammonia / Admin" required>
                </div>
                <div class="col">
                    <label>Receiver Employee ID:</label>
                    <input type="text" name="requested_by_emp_id" placeholder="e.g. SFCL-205" required>
                </div>
            </div>

            <div class="row">
                <div class="col" style="flex:2;">
                    <label>Select Item to Issue (Only items with stock &gt; 0 shown):</label>
                    <select name="item_id" required>
                        <option value="0">-- Select Store Item --</option>
                        <?php foreach ($items as $it): ?>
                            <option value="<?= $it['id'] ?>">
                                [<?= $it['store_code'] ?>] <?= htmlspecialchars($it['item_code'] . ' - ' . $it['item_name']) ?> 
                                (Rack: <?= htmlspecialchars($it['rack_bin_no'] ?: '-') ?> | Avail: <?= $it['current_stock'] . ' ' . $it['unit'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col">
                    <label>Quantity to Dispatch:</label>
                    <input type="number" step="0.001" min="0.001" name="issue_qty" required>
                </div>
                <div class="col">
                    <label>Purpose / Machine Tag:</label>
                    <input type="text" name="purpose" placeholder="e.g. Kiln Drive / Office Use">
                </div>
                <div class="col" style="display:flex; align-items:flex-end;">
                    <button type="submit" style="padding:8px 16px; width:100%; background:#ae2012; color:#fff; border:none; cursor:pointer;">
                        Dispatch &amp; Deduct Stock
                    </button>
                </div>
            </div>
        </form>
    </div>

    <h3>Recent Store Dispatches (Last 10)</h3>
    <table>
        <tr>
            <th>SR No</th><th>SR Date</th><th>Mode</th><th>Department</th>
            <th>Received By</th><th>Item</th><th>Qty Issued</th><th>Issued At</th>
        </tr>
        <?php foreach ($recentIssues as $ri): ?>
        <tr>
            <td><strong><?= htmlspecialchars($ri['sr_no']) ?></strong></td>
            <td><?= htmlspecialchars($ri['sr_date']) ?></td>
            <td><?= htmlspecialchars($ri['sr_mode']) ?></td>
            <td><?= htmlspecialchars($ri['department']) ?></td>
            <td><?= htmlspecialchars($ri['requested_by_emp_id']) ?></td>
            <td><?= htmlspecialchars($ri['item_code'] . ' - ' . $ri['item_name']) ?></td>
            <td style="color:red;"><strong>-<?= $ri['issued_qty'] . ' ' . $ri['unit'] ?></strong></td>
            <td><?= htmlspecialchars($ri['issued_at']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>