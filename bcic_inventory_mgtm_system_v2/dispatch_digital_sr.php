<?php
// dispatch_digital_sr.php
require_once 'config/db.php';

if ($_SESSION['role'] !== 'user' || $_SESSION['addl_role'] !== 'store_keeper') {
    die("Access Denied: Only Store Keepers can dispatch inventory.");
}

$pdo = getFactoryPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dispatch_sr_id'])) {
    $sr_id = (int)$_POST['dispatch_sr_id'];
    $issued_qtys = $_POST['issued_qty'] ?? []; // keyed by store_requisition_items.id

    try {
        $pdo->beginTransaction();

        // Lock SR header
        $srStmt = $pdo->prepare("SELECT * FROM store_requisitions WHERE id = ? AND status = 'APPROVED' FOR UPDATE");
        $srStmt->execute([$sr_id]);
        $sr = $srStmt->fetch();

        if (!$sr) {
            throw new Exception("SR not found or already dispatched.");
        }

        $lineStmt = $pdo->prepare("SELECT * FROM store_requisition_items WHERE sr_id = ?");
        $lineStmt->execute([$sr_id]);
        $lines = $lineStmt->fetchAll();

        foreach ($lines as $line) {
            $sri_id = $line['id'];
            $item_id = $line['item_id'];
            $qty_to_issue = isset($issued_qtys[$sri_id]) ? (float)$issued_qtys[$sri_id] : 0;

            if ($qty_to_issue <= 0) {
                continue;
            }

            // Lock item stock
            $itemLock = $pdo->prepare("SELECT item_name, current_stock FROM items WHERE id = ? FOR UPDATE");
            $itemLock->execute([$item_id]);
            $item = $itemLock->fetch();

            if ($item['current_stock'] < $qty_to_issue) {
                throw new Exception("Insufficient stock for {$item['item_name']}. Available: {$item['current_stock']}");
            }

            $new_bal = (float)$item['current_stock'] - $qty_to_issue;

            // Update item balance
            $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")->execute([$new_bal, $item_id]);

            // Update SR line issued_qty
            $pdo->prepare("UPDATE store_requisition_items SET issued_qty = ? WHERE id = ?")->execute([$qty_to_issue, $sri_id]);

            // Write immutable stock ledger
            $pdo->prepare("INSERT INTO stock_ledger 
                (item_id, trans_type, ref_no, trans_date, qty_in, qty_out, balance_after, created_by) 
                VALUES (?, 'OUT_SR', ?, CURDATE(), 0, ?, ?, ?)")
                ->execute([$item_id, $sr['sr_no'], $qty_to_issue, $new_bal, $_SESSION['emp_id']]);
        }

        // Mark SR as ISSUED
        $pdo->prepare("UPDATE store_requisitions 
            SET status = 'ISSUED', issued_by_emp_id = ?, issued_at = NOW() 
            WHERE id = ?")->execute([$_SESSION['emp_id'], $sr_id]);

        $pdo->commit();
        $msg = "Digital SR {$sr['sr_no']} dispatched successfully.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $msg = "Dispatch Error: " . $e->getMessage();
    }
}

$approvedSRs = $pdo->query("
    SELECT * FROM store_requisitions 
    WHERE sr_mode = 'DIGITAL' AND status = 'APPROVED' 
    ORDER BY sr_date ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><title>Store Keeper - Approved Digital SR Dispatch</title></head>
<body>
    <h2>Approved Online SRs Ready for Store Issue — <?= htmlspecialchars($_SESSION['office_title']) ?></h2>
    <?php if ($msg): ?><p style="color:blue; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

    <?php foreach ($approvedSRs as $sr): ?>
        <?php
        $itemsStmt = $pdo->prepare("
            SELECT sri.id AS sri_id, sri.requested_qty, i.item_code, i.part_no, i.item_name, i.unit, i.current_stock, i.rack_bin_no
            FROM store_requisition_items sri
            JOIN items i ON sri.item_id = i.id
            WHERE sri.sr_id = ?
        ");
        $itemsStmt->execute([$sr['id']]);
        $srItems = $itemsStmt->fetchAll();
        ?>
        <div style="border:1px solid #888; padding:12px; margin-bottom:20px;">
            <strong>SR No:</strong> <?= htmlspecialchars($sr['sr_no']) ?> | 
            <strong>Date:</strong> <?= htmlspecialchars($sr['sr_date']) ?> | 
            <strong>Dept:</strong> <?= htmlspecialchars($sr['department']) ?> | 
            <strong>Approved By:</strong> <?= htmlspecialchars($sr['approved_by_emp_id']) ?>
            <form method="POST">
                <input type="hidden" name="dispatch_sr_id" value="<?= $sr['id'] ?>">
                <table border="1" cellpadding="5" cellspacing="0" style="width:100%; margin-top:8px;">
                    <tr>
                        <th>Code</th><th>Part No</th><th>Item Name</th><th>Rack/Bin</th>
                        <th>In Stock</th><th>Requested</th><th>Actual Issue Qty</th>
                    </tr>
                    <?php foreach ($srItems as $it): ?>
                    <tr>
                        <td><?= htmlspecialchars($it['item_code']) ?></td>
                        <td><?= htmlspecialchars($it['part_no'] ?: '-') ?></td>
                        <td><?= htmlspecialchars($it['item_name']) ?></td>
                        <td><?= htmlspecialchars($it['rack_bin_no'] ?: '-') ?></td>
                        <td><?= $it['current_stock'] . ' ' . $it['unit'] ?></td>
                        <td><?= $it['requested_qty'] . ' ' . $it['unit'] ?></td>
                        <td>
                            <input type="number" step="0.001" min="0" max="<?= $it['current_stock'] ?>" 
                                   name="issued_qty[<?= $it['sri_id'] ?>]" 
                                   value="<?= min($it['requested_qty'], $it['current_stock']) ?>" required>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table><br>
                <button type="submit">Confirm & Dispatch Items</button>
            </form>
        </div>
    <?php endforeach; ?>
    <?php if (!$approvedSRs): ?><p>No approved digital SRs waiting for issue.</p><?php endif; ?>
</body>
</html>