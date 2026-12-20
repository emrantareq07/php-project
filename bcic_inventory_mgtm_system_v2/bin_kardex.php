<?php
// bin_kardex.php
require_once 'config/db.php';

$master = getMasterPDO();
$factories = $master->query("SELECT office_title, db_name FROM factories WHERE office_type='factory' AND is_active=1")->fetchAll();
$selectedDb = $_GET['db'] ?? $_SESSION['db_name'];
$pdo = getFactoryPDO($selectedDb);

$items  = $pdo->query("SELECT id, item_code, item_name, rack_bin_no FROM items ORDER BY item_name")->fetchAll();
$itemId = (int)($_GET['item_id'] ?? ($items[0]['id'] ?? 0));
$view   = $_GET['view'] ?? 'bin'; // 'bin' or 'kardex'

$itemInfo = null;
$ledger   = [];
if ($itemId > 0) {
    $stmt = $pdo->prepare("SELECT i.*, s.store_name, u.symbol FROM items i JOIN stores s ON i.store_id=s.id JOIN units u ON i.unit_id=u.id WHERE i.id = ?");
    $stmt->execute([$itemId]);
    $itemInfo = $stmt->fetch();

    $lStmt = $pdo->prepare("SELECT * FROM stock_ledger WHERE item_id = ? ORDER BY id ASC");
    $lStmt->execute([$itemId]);
    $ledger = $lStmt->fetchAll();
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>BIN Card &amp; Kardex Stock Card</title>
    <style>@media print { .no-print { display:none; } }</style>
</head>
<body style="font-family:Arial,sans-serif; margin:20px;">
<div class="no-print"><?php include 'includes/navbar.php'; ?></div>

<form method="GET" class="no-print" style="margin-bottom:15px;">
    <?php if (in_array($_SESSION['role'], ['admin', 'sadmin'], true) || $_SESSION['addl_role'] === 'ho_viewer'): ?>
        Factory:
        <select name="db" onchange="this.form.submit()">
            <?php foreach ($factories as $f): ?>
                <option value="<?= $f['db_name'] ?>" <?= $selectedDb === $f['db_name'] ? 'selected' : '' ?>><?= $f['office_title'] ?></option>
            <?php endforeach; ?>
        </select>
    <?php endif; ?>
    Item:
    <select name="item_id">
        <?php foreach ($items as $it): ?>
            <option value="<?= $it['id'] ?>" <?= $itemId === (int)$it['id'] ? 'selected' : '' ?>><?= htmlspecialchars($it['item_code'] . ' - ' . $it['item_name']) ?></option>
        <?php endforeach; ?>
    </select>
    Card Type:
    <select name="view">
        <option value="bin" <?= $view === 'bin' ? 'selected' : '' ?>>BIN Card (Quantity Only)</option>
        <option value="kardex" <?= $view === 'kardex' ? 'selected' : '' ?>>Kardex (Stock Card with Valuation)</option>
    </select>
    <button type="submit">Load Card</button>
    <button type="button" onclick="window.print()">Print</button>
</form>

<?php if ($itemInfo): ?>
<div style="border:2px solid #000; padding:15px;">
    <h2 style="text-align:center; margin:0;"><?= $view === 'bin' ? 'BIN CARD' : 'KARDEX (STOCK LEDGER CARD)' ?></h2>
    <p>
        <strong>Store:</strong> <?= htmlspecialchars($itemInfo['store_name']) ?> | 
        <strong>Item Code:</strong> <?= htmlspecialchars($itemInfo['item_code']) ?> | 
        <strong>Item Name:</strong> <?= htmlspecialchars($itemInfo['item_name']) ?><br>
        <strong>Rack / Bin No:</strong> <?= htmlspecialchars($itemInfo['rack_bin_no'] ?: 'N/A') ?> | 
        <strong>Unit:</strong> <?= htmlspecialchars($itemInfo['symbol']) ?> | 
        <strong>Current Balance:</strong> <?= $itemInfo['current_stock'] . ' ' . $itemInfo['symbol'] ?>
    </p>
    <table border="1" cellpadding="6" cellspacing="0" width="100%">
        <tr style="background:#eee;">
            <th>Date</th><th>Ref / Memo No</th><th>PO No</th><th>Particulars</th>
            <th>Receipt (IN)</th><th>Issue (OUT)</th><th>Balance Qty</th>
            <?php if ($view === 'kardex'): ?><th>Unit Rate</th><th>Balance Value (BDT)</th><?php endif; ?>
        </tr>
        <?php foreach ($ledger as $row): ?>
        <tr>
            <td><?= htmlspecialchars($row['trans_date']) ?></td>
            <td><?= htmlspecialchars($row['ref_memo_no']) ?></td>
            <td><?= htmlspecialchars($row['po_no'] ?: '-') ?></td>
            <td><?= htmlspecialchars($row['particulars']) ?></td>
            <td><?= $row['qty_in'] > 0 ? $row['qty_in'] : '-' ?></td>
            <td><?= $row['qty_out'] > 0 ? $row['qty_out'] : '-' ?></td>
            <td><strong><?= $row['balance_qty'] ?></strong></td>
            <?php if ($view === 'kardex'): ?>
                <td><?= number_format($row['unit_rate'], 2) ?></td>
                <td><strong><?= number_format($row['balance_value'], 2) ?></strong></td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php endif; ?>
</body>
</html>