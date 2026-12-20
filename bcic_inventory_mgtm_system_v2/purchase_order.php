<?php
// purchase_order.php
require_once 'config/db.php';
$pdo = getFactoryPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();

        $mrr_no           = strtoupper(trim($_POST['mrr_no']));
        $mrr_date         = $_POST['mrr_date'];
        $po_no            = strtoupper(trim($_POST['po_no']));
        $po_date          = $_POST['po_date'];
        $vendor_id        = (int)$_POST['vendor_id'];
        $app_ref          = trim($_POST['app_ref'] ?? '');
        $qc_cert_no       = strtoupper(trim($_POST['qc_cert_no']));
        $procurement_type = $_POST['procurement_type'];
        $package_info     = trim($_POST['package_info'] ?? '');
        $num_lots         = (int)$_POST['num_lots_supplied'];
        $final_del_date   = !empty($_POST['final_delivery_date']) ? $_POST['final_delivery_date'] : null;
        $lot_status       = $_POST['lot_status'];

        $vStmt = $pdo->prepare("SELECT vendor_name FROM vendors WHERE id = ?");
        $vStmt->execute([$vendor_id]);
        $vendorName = $vStmt->fetchColumn();

        $poStmt = $pdo->prepare("INSERT INTO purchase_orders 
            (mrr_no, mrr_date, po_no, po_date, vendor_id, app_ref, qc_cert_no, procurement_type, package_info, num_lots_supplied, final_delivery_date, lot_status, created_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $poStmt->execute([
            $mrr_no, $mrr_date, $po_no, $po_date, $vendor_id, $app_ref ?: null,
            $qc_cert_no, $procurement_type, $package_info ?: null, $num_lots,
            $final_del_date, $lot_status, $_SESSION['emp_id']
        ]);
        $poId = $pdo->lastInsertId();

        $itemIds = $_POST['item_id'] ?? [];
        $qtys    = $_POST['qty'] ?? [];
        $prices  = $_POST['unit_price'] ?? [];
        $batches = $_POST['batch_lot_no'] ?? [];
        $expiries= $_POST['expiry_date'] ?? [];
        $remarks = $_POST['remark'] ?? [];

        for ($i = 0; $i < count($itemIds); $i++) {
            $iid = (int)$itemIds[$i];
            $qty = (float)$qtys[$i];
            $prc = (float)$prices[$i];
            if ($iid <= 0 || $qty <= 0) continue;

            $tot = $qty * $prc;
            $batch = trim($batches[$i] ?? '') ?: null;
            $exp   = !empty($expiries[$i]) ? $expiries[$i] : null;
            $rem   = trim($remarks[$i] ?? '') ?: null;

            $pdo->prepare("INSERT INTO purchase_order_items 
                (po_id, item_id, batch_lot_no, expiry_date, received_qty, unit_price, total_price, remark) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$poId, $iid, $batch, $exp, $qty, $prc, $tot, $rem]);

            // Update item stock & write Kardex ledger
            $lock = $pdo->prepare("SELECT store_id, current_stock FROM items WHERE id = ? FOR UPDATE");
            $lock->execute([$iid]);
            $itRow = $lock->fetch();
            $newBal = (float)$itRow['current_stock'] + $qty;

            $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")->execute([$newBal, $iid]);

            $pdo->prepare("INSERT INTO stock_ledger 
                (store_id, item_id, trans_date, trans_type, ref_memo_no, po_no, particulars, qty_in, qty_out, balance_qty, unit_rate, balance_value, created_by) 
                VALUES (?, ?, ?, 'IN_MRR', ?, ?, ?, ?, 0, ?, ?, ?, ?)")
                ->execute([
                    $itRow['store_id'], $iid, $mrr_date, $mrr_no, $po_no,
                    "Vendor: $vendorName (QC: $qc_cert_no)", $qty, $newBal, $prc, ($newBal * $prc), $_SESSION['emp_id']
                ]);
        }

        $pdo->commit();
        $msg = "MRR '$mrr_no' against PO '$po_no' posted successfully!";
    } catch (Exception $e) {
        $pdo->rollBack();
        $msg = "Error: " . $e->getMessage();
    }
}

$vendors = $pdo->query("SELECT id, vendor_name FROM vendors WHERE status=1")->fetchAll();
$items   = $pdo->query("SELECT i.id, i.item_code, i.item_name, u.symbol FROM items i JOIN units u ON i.unit_id=u.id")->fetchAll();
$poList  = $pdo->query("
    SELECT po.*, v.vendor_name 
    FROM purchase_orders po JOIN vendors v ON po.vendor_id = v.id 
    ORDER BY po.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><title>PO &amp; MRR Stock Entry</title></head>
<body style="font-family:Arial,sans-serif; margin:20px;">
<?php include 'includes/navbar.php'; ?>

<h2>Vendor Selection &amp; Purchase Order MRR Entry</h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

<form method="POST" style="border:1px solid #ccc; padding:15px; background:#f9fbfd; margin-bottom:20px;">
    MRR Number (Unique)*: <input type="text" name="mrr_no" value="MRR-<?= date('Ymd-His') ?>" required>
    MRR / Store Entry Date*: <input type="date" name="mrr_date" value="<?= date('Y-m-d') ?>" required>
    Purchase Order Number*: <input type="text" name="po_no" required>
    Purchase Order Date*: <input type="date" name="po_date" required><br><br>

    Supplier / Vendor Name*: 
    <select name="vendor_id" required>
        <?php foreach ($vendors as $v): ?>
            <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['vendor_name']) ?></option>
        <?php endforeach; ?>
    </select>
    Annual Procurement Plan (Optional): <input type="text" name="app_ref">
    QC Clearance Certificate No.*: <input type="text" name="qc_cert_no" required><br><br>

    Procurement Type*: 
    <select name="procurement_type" required>
        <option value="OTM">OTM</option>
        <option value="LTM">LTM</option>
        <option value="IOTM">IOTM</option>
        <option value="DPM">DPM</option>
        <option value="Cash Purchase">Cash Purchase</option>
    </select>
    Package: <input type="text" name="package_info">
    Number of Lots Supplied*: <input type="number" name="num_lots_supplied" value="1" min="1" required>
    Final Delivery Date: <input type="date" name="final_delivery_date">
    Lot Status: 
    <select name="lot_status"><option value="Completed">Completed</option><option value="Partial Lot">Partial Lot</option></select>

    <h4>Add New Item (QC Passed Items)</h4>
    <table border="1" cellpadding="5" cellspacing="0" width="100%">
        <tr style="background:#eee;">
            <th>SlNo</th><th>Item &amp; Unit</th><th>Batch/Lot No</th><th>Expiry Date</th><th>Quantity</th><th>Unit Price (BDT)</th><th>Remark</th>
        </tr>
        <?php for ($r = 1; $r <= 3; $r++): ?>
        <tr>
            <td><?= $r ?></td>
            <td>
                <select name="item_id[]">
                    <option value="0">-- Select Item --</option>
                    <?php foreach ($items as $it): ?>
                        <option value="<?= $it['id'] ?>"><?= htmlspecialchars($it['item_code'] . ' - ' . $it['item_name'] . ' [' . $it['symbol'] . ']') ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td><input type="text" name="batch_lot_no[]" placeholder="Chem/Med/Bag"></td>
            <td><input type="date" name="expiry_date[]"></td>
            <td><input type="number" step="0.001" name="qty[]"></td>
            <td><input type="number" step="0.01" name="unit_price[]"></td>
            <td><input type="text" name="remark[]"></td>
        </tr>
        <?php endfor; ?>
    </table><br>
    <button type="submit">Post MRR &amp; Update Stock</button>
</form>

<h3>Purchase Order List</h3>
<table border="1" cellpadding="6" cellspacing="0" width="100%">
    <tr style="background:#eee;">
        <th>MRR Number</th><th>MRR Entry Date</th><th>Purchase Order Number</th><th>PO Date</th><th>Vendor</th><th>Number of Lot</th><th>Status</th><th>Action</th>
    </tr>
    <?php foreach ($poList as $p): ?>
    <tr>
        <td><strong><?= htmlspecialchars($p['mrr_no']) ?></strong></td>
        <td><?= htmlspecialchars($p['mrr_date']) ?></td>
        <td><?= htmlspecialchars($p['po_no']) ?></td>
        <td><?= htmlspecialchars($p['po_date']) ?></td>
        <td><?= htmlspecialchars($p['vendor_name']) ?></td>
        <td><?= $p['num_lots_supplied'] ?></td>
        <td><?= htmlspecialchars($p['lot_status']) ?></td>
        <td><a href="bin_kardex.php">View Ledger</a></td>
    </tr>
    <?php endforeach; ?>
</table>
</body>
</html>