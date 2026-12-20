<?php
// direct_purchase.php
require_once 'config/db.php';
$pdo = getFactoryPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();
        $memo_no   = strtoupper(trim($_POST['memo_no']));
        $po_date   = $_POST['po_date'];
        $vendor_id = (int)$_POST['vendor_id'];

        $vStmt = $pdo->prepare("SELECT vendor_name FROM vendors WHERE id = ?");
        $vStmt->execute([$vendor_id]);
        $vendorName = $vStmt->fetchColumn();

        $dpStmt = $pdo->prepare("INSERT INTO direct_purchases (memo_no, po_date, vendor_id, status, created_by) VALUES (?, ?, ?, 'Received', ?)");
        $dpStmt->execute([$memo_no, $po_date, $vendor_id, $_SESSION['emp_id']]);
        $dpId = $pdo->lastInsertId();

        $grandTotal = 0;
        foreach ($_POST['item_id'] as $idx => $iid) {
            $iid = (int)$iid;
            $qty = (float)($_POST['qty'][$idx] ?? 0);
            $prc = (float)($_POST['unit_price'][$idx] ?? 0);
            if ($iid <= 0 || $qty <= 0) continue;

            $tot = $qty * $prc;
            $grandTotal += $tot;

            $pdo->prepare("INSERT INTO direct_purchase_items (dp_id, item_id, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)")
                ->execute([$dpId, $iid, $qty, $prc, $tot]);

            // Update stock & Kardex
            $lock = $pdo->prepare("SELECT store_id, current_stock FROM items WHERE id = ? FOR UPDATE");
            $lock->execute([$iid]);
            $itRow = $lock->fetch();
            $newBal = (float)$itRow['current_stock'] + $qty;

            $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")->execute([$newBal, $iid]);

            $pdo->prepare("INSERT INTO stock_ledger 
                (store_id, item_id, trans_date, trans_type, ref_memo_no, particulars, qty_in, qty_out, balance_qty, unit_rate, balance_value, created_by) 
                VALUES (?, ?, ?, 'IN_DIRECT_PO', ?, ?, ?, 0, ?, ?, ?, ?)")
                ->execute([$itRow['store_id'], $iid, $po_date, $memo_no, "Direct Purchase: $vendorName", $qty, $newBal, $prc, ($newBal * $prc), $_SESSION['emp_id']]);
        }

        $pdo->prepare("UPDATE direct_purchases SET total_price = ? WHERE id = ?")->execute([$grandTotal, $dpId]);
        $pdo->commit();
        $msg = "Direct Purchase Memo '$memo_no' recorded.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $msg = "Error: " . $e->getMessage();
    }
}

$vendors = $pdo->query("SELECT id, vendor_name FROM vendors WHERE status=1")->fetchAll();
$items   = $pdo->query("SELECT i.id, i.item_code, i.item_name, u.symbol FROM items i JOIN units u ON i.unit_id=u.id")->fetchAll();
$dpList  = $pdo->query("SELECT dp.*, v.vendor_name FROM direct_purchases dp JOIN vendors v ON dp.vendor_id=v.id ORDER BY dp.id DESC")->fetchAll();

// Details View
$detailHeader = null;
$detailGoods  = [];
if (isset($_GET['details'])) {
    $dStmt = $pdo->prepare("SELECT dp.*, v.vendor_name FROM direct_purchases dp JOIN vendors v ON dp.vendor_id=v.id WHERE dp.id = ?");
    $dStmt->execute([(int)$_GET['details']]);
    $detailHeader = $dStmt->fetch();

    $gStmt = $pdo->prepare("SELECT dpi.*, i.item_name FROM direct_purchase_items dpi JOIN items i ON dpi.item_id=i.id WHERE dpi.dp_id = ?");
    $gStmt->execute([(int)$_GET['details']]);
    $detailGoods = $gStmt->fetchAll();
}
?>
<!DOCTYPE html>
<html>
<head><title>Direct Purchase Order</title></head>
<body style="font-family:Arial,sans-serif; margin:20px;">
<?php include 'includes/navbar.php'; ?>

<h2>Add Direct Purchase Order</h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

<?php if ($detailHeader): ?>
<div style="border:2px solid #1b365d; padding:15px; background:#eef5fc; margin-bottom:20px;">
    <h3>Main Information</h3>
    <p>
        <strong>Memo Number:</strong> <?= htmlspecialchars($detailHeader['memo_no']) ?> | 
        <strong>Purchase Order Date:</strong> <?= htmlspecialchars($detailHeader['po_date']) ?> | 
        <strong>Vendor:</strong> <?= htmlspecialchars($detailHeader['vendor_name']) ?> | 
        <strong>Status:</strong> <?= htmlspecialchars($detailHeader['status']) ?>
    </p>
    <h4>Goods List</h4>
    <table border="1" cellpadding="5" cellspacing="0" width="100%">
        <tr style="background:#ddd;"><th>Item Name</th><th>Quantity</th><th>Unit Price</th><th>Total Price</th></tr>
        <?php foreach ($detailGoods as $g): ?>
        <tr>
            <td><?= htmlspecialchars($g['item_name']) ?></td>
            <td><?= $g['quantity'] ?></td>
            <td><?= number_format($g['unit_price'], 2) ?></td>
            <td><?= number_format($g['total_price'], 2) ?></td>
        </tr>
        <?php endforeach; ?>
    </table><br>
    <a href="direct_purchase.php">Close Details</a>
</div>
<?php endif; ?>

<form method="POST" style="border:1px solid #ccc; padding:15px; background:#f9f9f9; margin-bottom:20px;">
    Memo Number*: <input type="text" name="memo_no" value="DP-<?= date('Ymd-His') ?>" required>
    Date*: <input type="date" name="po_date" value="<?= date('Y-m-d') ?>" required>
    Vendor*: 
    <select name="vendor_id" required>
        <?php foreach ($vendors as $v): ?>
            <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['vendor_name']) ?></option>
        <?php endforeach; ?>
    </select><br><br>

    <table border="1" cellpadding="5" cellspacing="0" width="100%">
        <tr style="background:#eee;"><th>Item Name</th><th>Quantity</th><th>Unit Price</th></tr>
        <?php for ($r = 1; $r <= 2; $r++): ?>
        <tr>
            <td>
                <select name="item_id[]">
                    <option value="0">-- Select Item --</option>
                    <?php foreach ($items as $it): ?>
                        <option value="<?= $it['id'] ?>"><?= htmlspecialchars($it['item_name'] . ' (' . $it['symbol'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td><input type="number" step="0.001" name="qty[]"></td>
            <td><input type="number" step="0.01" name="unit_price[]"></td>
        </tr>
        <?php endfor; ?>
    </table><br>
    <button type="submit">Save Direct Purchase</button>
</form>

<table border="1" cellpadding="6" cellspacing="0" width="100%">
    <tr style="background:#eee;"><th>Date</th><th>Memo Number</th><th>Vendor</th><th>Total Price</th><th>Status</th><th>Manage</th></tr>
    <?php foreach ($dpList as $dp): ?>
    <tr>
        <td><?= htmlspecialchars($dp['po_date']) ?></td>
        <td><strong><?= htmlspecialchars($dp['memo_no']) ?></strong></td>
        <td><?= htmlspecialchars($dp['vendor_name']) ?></td>
        <td><?= number_format($dp['total_price'], 2) ?></td>
        <td><?= htmlspecialchars($dp['status']) ?></td>
        <td><a href="direct_purchase.php?details=<?= $dp['id'] ?>">Details</a></td>
    </tr>
    <?php endforeach; ?>
</table>
</body>
</html>