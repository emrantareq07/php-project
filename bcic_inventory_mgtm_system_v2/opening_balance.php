<?php
// opening_balance.php
require_once 'config/db.php';
$pdo = getFactoryPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $store_id     = (int)$_POST['store_id'];
    $opening_date = $_POST['opening_date'];
    $item_id      = (int)$_POST['item_id'];
    $opening_qty  = (float)$_POST['opening_qty'];
    $unit_price   = (float)$_POST['unit_price'];

    try {
        $pdo->beginTransaction();

        $obStmt = $pdo->prepare("INSERT INTO opening_balances (store_id, opening_date, created_by) VALUES (?, ?, ?)");
        $obStmt->execute([$store_id, $opening_date, $_SESSION['emp_id']]);
        $obId = $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO opening_balance_items (opening_id, item_id, opening_qty, unit_price) VALUES (?, ?, ?, ?)")
            ->execute([$obId, $item_id, $opening_qty, $unit_price]);

        // Update item stock & write Kardex ledger
        $lock = $pdo->prepare("SELECT current_stock FROM items WHERE id = ? FOR UPDATE");
        $lock->execute([$item_id]);
        $newBal = (float)$lock->fetchColumn() + $opening_qty;

        $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")->execute([$newBal, $item_id]);

        $pdo->prepare("INSERT INTO stock_ledger 
            (store_id, item_id, trans_date, trans_type, ref_memo_no, particulars, qty_in, qty_out, balance_qty, unit_rate, balance_value, created_by) 
            VALUES (?, ?, ?, 'OPENING', ?, 'Inventory Opening Balance', ?, 0, ?, ?, ?, ?)")
            ->execute([$store_id, $item_id, $opening_date, 'OB-' . $obId, $opening_qty, $newBal, $unit_price, ($newBal * $unit_price), $_SESSION['emp_id']]);

        $pdo->commit();
        $msg = "Opening balance initialized and posted to BIN Card & Kardex.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $msg = "Error: " . $e->getMessage();
    }
}

$stores = $pdo->query("SELECT * FROM stores WHERE status=1")->fetchAll();
$items  = $pdo->query("SELECT i.id, i.item_code, i.item_name, u.symbol FROM items i JOIN units u ON i.unit_id=u.id")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><title>Initiating Opening Balance</title></head>
<body style="font-family:Arial,sans-serif; margin:20px;">
<?php include 'includes/navbar.php'; ?>

<h2>Initiating Opening Balance</h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

<form method="POST" style="border:1px solid #ccc; padding:15px; background:#f9f9f9;">
    Store*: 
    <select name="store_id" required>
        <?php foreach ($stores as $s): ?>
            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['store_name']) ?></option>
        <?php endforeach; ?>
    </select>
    Inventory Opening Date*: <input type="date" name="opening_date" value="<?= date('Y-m-d') ?>" required><br><br>

    Select Item*: 
    <select name="item_id" required>
        <?php foreach ($items as $it): ?>
            <option value="<?= $it['id'] ?>"><?= htmlspecialchars($it['item_code'] . ' - ' . $it['item_name'] . ' (' . $it['symbol'] . ')') ?></option>
        <?php endforeach; ?>
    </select>
    Opening Qty*: <input type="number" step="0.001" name="opening_qty" required>
    Unit Price (BDT)*: <input type="number" step="0.01" name="unit_price" required>
    <button type="submit">Post Opening Balance</button>
</form>
</body>
</html>