<?php
// receive_stock.php
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user' || $_SESSION['addl_role'] !== 'store_keeper') {
    die("Access Denied: Only Factory Store Keepers can receive stock.");
}

$pdo = getFactoryPDO();
$msg = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mrr_no        = strtoupper(trim($_POST['mrr_no']));
    $mrr_date      = $_POST['mrr_date'];
    $po_no         = strtoupper(trim($_POST['po_no']));
    $po_date       = $_POST['po_date'];
    $supplier_name = trim($_POST['supplier_name']);
    $qc_cert_no    = strtoupper(trim($_POST['qc_cert_no']));
    $remarks       = trim($_POST['remarks'] ?? '');

    $item_id       = (int)$_POST['item_id'];
    $received_qty  = (float)$_POST['received_qty'];
    $unit_rate     = (float)($_POST['unit_rate'] ?? 0);
    $batch_lot_no  = trim($_POST['batch_lot_no'] ?? '');
    $expiry_date   = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;

    try {
        if ($item_id <= 0 || $received_qty <= 0) {
            throw new Exception("Please select a valid item and enter a quantity greater than 0.");
        }

        $pdo->beginTransaction();

        // 1. Insert MRR Header
        $stmt = $pdo->prepare("INSERT INTO stock_receipts 
            (mrr_no, mrr_date, po_no, po_date, supplier_name, qc_cert_no, received_by_emp_id, remarks) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $mrr_no, $mrr_date, $po_no, $po_date,
            $supplier_name, $qc_cert_no, $_SESSION['emp_id'], $remarks ?: null
        ]);
        $receipt_id = $pdo->lastInsertId();

        // 2. Insert MRR Line Item
        $stmtItem = $pdo->prepare("INSERT INTO stock_receipt_items 
            (receipt_id, item_id, batch_lot_no, expiry_date, received_qty, unit_rate) 
            VALUES (?, ?, ?, ?, ?, ?)");
        $stmtItem->execute([
            $receipt_id, $item_id, $batch_lot_no ?: null,
            $expiry_date, $received_qty, $unit_rate
        ]);

        // 3. Lock & Update Item Current Stock
        $lockStmt = $pdo->prepare("SELECT item_name, unit, current_stock FROM items WHERE id = ? FOR UPDATE");
        $lockStmt->execute([$item_id]);
        $item = $lockStmt->fetch();

        if (!$item) {
            throw new Exception("Selected item not found in catalog.");
        }

        $new_balance = (float)$item['current_stock'] + $received_qty;
        $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")->execute([$new_balance, $item_id]);

        // 4. Write Immutable Stock Ledger Entry
        $ledStmt = $pdo->prepare("INSERT INTO stock_ledger 
            (item_id, trans_type, ref_no, po_no, trans_date, qty_in, qty_out, balance_after, created_by) 
            VALUES (?, 'IN_MRR', ?, ?, ?, ?, 0, ?, ?)");
        $ledStmt->execute([
            $item_id, $mrr_no, $po_no, $mrr_date,
            $received_qty, $new_balance, $_SESSION['emp_id']
        ]);

        $pdo->commit();
        $msg = "MRR '$mrr_no' posted! Added +$received_qty {$item['unit']} of '{$item['item_name']}'. New Balance: $new_balance {$item['unit']}.";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = "Receipt Failed: " . $e->getMessage();
    }
}

// Fetch Catalog Items for Dropdown
$items = $pdo->query("
    SELECT i.id, i.item_code, i.part_no, i.item_name, i.unit, i.current_stock, s.store_code 
    FROM items i JOIN stores s ON i.store_id = s.id 
    ORDER BY s.store_code, i.item_name
")->fetchAll();

// Recent 10 MRRs
$recentMrrs = $pdo->query("
    SELECT r.mrr_no, r.mrr_date, r.po_no, r.po_date, r.supplier_name, r.qc_cert_no,
           i.item_code, i.item_name, i.unit, ri.received_qty, ri.batch_lot_no, ri.expiry_date
    FROM stock_receipts r
    JOIN stock_receipt_items ri ON r.id = ri.receipt_id
    JOIN items i ON ri.item_id = i.id
    ORDER BY r.id DESC LIMIT 10
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Receive Stock (MRR) — <?= htmlspecialchars($_SESSION['office_title']) ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .box { border: 1px solid #ccc; padding: 15px; background: #f9fbfd; margin-bottom: 20px; }
        .row { display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 12px; }
        .col { flex: 1; min-width: 200px; }
        input, select { width: 100%; padding: 6px; box-sizing: border-box; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
        th { background: #eee; }
    </style>
</head>
<body>
    <h2>Post-PO &amp; QC Stock Receipt (MRR) — <?= htmlspecialchars($_SESSION['office_title']) ?></h2>
    <p><a href="factory_dashboard.php">&larr; Back to Dashboard</a></p>

    <?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    <?php if ($error): ?><p style="color:red; font-weight:bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <div class="box">
        <form method="POST">
            <div class="row">
                <div class="col">
                    <label>MRR Number (Unique):</label>
                    <input type="text" name="mrr_no" value="MRR-<?= date('Ymd-His') ?>" required>
                </div>
                <div class="col">
                    <label>MRR / Store Entry Date:</label>
                    <input type="date" name="mrr_date" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col">
                    <label>Purchase Order (PO) No.:</label>
                    <input type="text" name="po_no" placeholder="e.g. PO/SFCL/2026/045" required>
                </div>
                <div class="col">
                    <label>Purchase Order (PO) Date:</label>
                    <input type="date" name="po_date" required>
                </div>
            </div>

            <div class="row">
                <div class="col" style="flex:2;">
                    <label>Supplier / Vendor Name:</label>
                    <input type="text" name="supplier_name" placeholder="e.g. Padma Chemical & Engineering Ltd." required>
                </div>
                <div class="col">
                    <label>QC Clearance Certificate No.:</label>
                    <input type="text" name="qc_cert_no" placeholder="e.g. QC-PASS-2026-112" required>
                </div>
                <div class="col">
                    <label>Remarks (Optional):</label>
                    <input type="text" name="remarks" placeholder="Challan no, vehicle no, etc.">
                </div>
            </div>

            <hr>
            <div class="row">
                <div class="col" style="flex:2;">
                    <label>Select Store Item:</label>
                    <select name="item_id" required>
                        <option value="0">-- Choose Registered Item --</option>
                        <?php foreach ($items as $it): ?>
                            <option value="<?= $it['id'] ?>">
                                [<?= $it['store_code'] ?>] <?= htmlspecialchars($it['item_code'] . ' - ' . $it['item_name']) ?> 
                                (Part: <?= htmlspecialchars($it['part_no'] ?: 'N/A') ?> | Current: <?= $it['current_stock'] . ' ' . $it['unit'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col">
                    <label>Received Quantity (QC Passed):</label>
                    <input type="number" step="0.001" min="0.001" name="received_qty" required>
                </div>
                <div class="col">
                    <label>Unit Rate (BDT):</label>
                    <input type="number" step="0.01" min="0" name="unit_rate" value="0">
                </div>
            </div>

            <div class="row">
                <div class="col">
                    <label>Batch / Lot No. (Chemicals/Meds/Bags):</label>
                    <input type="text" name="batch_lot_no" placeholder="Optional">
                </div>
                <div class="col">
                    <label>Expiry Date (Medicines/Chemicals):</label>
                    <input type="date" name="expiry_date">
                </div>
                <div class="col" style="display:flex; align-items:flex-end;">
                    <button type="submit" style="padding:8px 16px; width:100%; background:#005f73; color:#fff; border:none; cursor:pointer;">
                        Post MRR &amp; Add to Stock
                    </button>
                </div>
            </div>
        </form>
    </div>

    <h3>Recent Material Receiving Reports (Last 10)</h3>
    <table>
        <tr>
            <th>MRR No</th><th>MRR Date</th><th>PO No</th><th>PO Date</th><th>QC Ref</th>
            <th>Supplier</th><th>Item</th><th>Qty Received</th><th>Batch</th><th>Expiry</th>
        </tr>
        <?php foreach ($recentMrrs as $r): ?>
        <tr>
            <td><strong><?= htmlspecialchars($r['mrr_no']) ?></strong></td>
            <td><?= htmlspecialchars($r['mrr_date']) ?></td>
            <td><?= htmlspecialchars($r['po_no']) ?></td>
            <td><?= htmlspecialchars($r['po_date']) ?></td>
            <td><?= htmlspecialchars($r['qc_cert_no']) ?></td>
            <td><?= htmlspecialchars($r['supplier_name']) ?></td>
            <td><?= htmlspecialchars($r['item_code'] . ' - ' . $r['item_name']) ?></td>
            <td style="color:green;"><strong>+<?= $r['received_qty'] . ' ' . $r['unit'] ?></strong></td>
            <td><?= htmlspecialchars($r['batch_lot_no'] ?: '-') ?></td>
            <td><?= htmlspecialchars($r['expiry_date'] ?: '-') ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>