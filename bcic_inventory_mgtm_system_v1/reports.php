<?php
// reports.php
require_once 'config/db.php';

$selectedDb = null;
$factories = [];

if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'sadmin') {
    $master = getMasterPDO();
    $factories = $master->query("SELECT office_title, db_name FROM factories WHERE office_type = 'factory' AND is_active = 1")->fetchAll();
    $selectedDb = $_GET['db'] ?? ($factories[0]['db_name'] ?? null);
}

$pdo = getFactoryPDO($selectedDb);
$activeFactoryLabel = $selectedDb ?? $_SESSION['office_title'];

// Filter inputs
$reportType = $_GET['type'] ?? 'ledger'; // 'ledger', 'low_stock', 'expiry'
$storeCode  = $_GET['store'] ?? '';
$poNo       = trim($_GET['po_no'] ?? '');
$fromDate   = $_GET['from_date'] ?? date('Y-m-01');
$toDate     = $_GET['to_date'] ?? date('Y-m-d');

$stores = $pdo->query("SELECT * FROM stores")->fetchAll();
$rows = [];

if ($reportType === 'ledger') {
    $sql = "
        SELECT l.trans_date, l.trans_type, l.ref_no, l.po_no, l.qty_in, l.qty_out, l.balance_after, l.created_by,
               i.item_code, i.part_no, i.item_name, i.unit, s.store_name
        FROM stock_ledger l
        JOIN items i ON l.item_id = i.id
        JOIN stores s ON i.store_id = s.id
        WHERE l.trans_date BETWEEN ? AND ?
    ";
    $params = [$fromDate, $toDate];

    if ($storeCode !== '') {
        $sql .= " AND s.store_code = ?";
        $params[] = $storeCode;
    }
    if ($poNo !== '') {
        $sql .= " AND l.po_no LIKE ?";
        $params[] = "%$poNo%";
    }
    $sql .= " ORDER BY l.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

} elseif ($reportType === 'low_stock') {
    $sql = "
        SELECT i.item_code, i.part_no, i.item_name, i.unit, i.rack_bin_no, i.reorder_level, i.current_stock, s.store_name
        FROM items i
        JOIN stores s ON i.store_id = s.id
        WHERE i.current_stock <= i.reorder_level
    ";
    $params = [];
    if ($storeCode !== '') {
        $sql .= " AND s.store_code = ?";
        $params[] = $storeCode;
    }
    $sql .= " ORDER BY s.store_code, i.item_name";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

} elseif ($reportType === 'expiry') {
    // Chemicals & Medicines expiring within the next 90 days or already expired
    $stmt = $pdo->query("
        SELECT r.mrr_no, r.po_no, r.po_date, ri.batch_lot_no, ri.expiry_date, ri.received_qty,
               i.item_code, i.item_name, i.unit, i.current_stock, s.store_name,
               DATEDIFF(ri.expiry_date, CURDATE()) AS days_left
        FROM stock_receipt_items ri
        JOIN stock_receipts r ON ri.receipt_id = r.id
        JOIN items i ON ri.item_id = i.id
        JOIN stores s ON i.store_id = s.id
        WHERE ri.expiry_date IS NOT NULL AND ri.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY)
        ORDER BY ri.expiry_date ASC
    ");
    $rows = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Inventory Reports - <?= htmlspecialchars($activeFactoryLabel) ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 13px; }
        th, td { border: 1px solid #333; padding: 6px; text-align: left; }
        th { background: #eee; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <h2>BCIC Inventory Report — <?= htmlspecialchars(strtoupper($activeFactoryLabel)) ?></h2>

    <form method="GET" class="no-print" style="background:#f9f9f9; padding:12px; border:1px solid #ccc;">
        <?php if ($factories): ?>
            <label>Factory:</label>
            <select name="db">
                <?php foreach ($factories as $f): ?>
                    <option value="<?= $f['db_name'] ?>" <?= $selectedDb === $f['db_name'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($f['office_title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>

        <label>Report Type:</label>
        <select name="type">
            <option value="ledger" <?= $reportType === 'ledger' ? 'selected' : '' ?>>Stock Ledger / PO History</option>
            <option value="low_stock" <?= $reportType === 'low_stock' ? 'selected' : '' ?>>Low-Stock / Reorder Alert</option>
            <option value="expiry" <?= $reportType === 'expiry' ? 'selected' : '' ?>>Medicine & Chemical Expiry (90 Days)</option>
        </select>

        <label>Store:</label>
        <select name="store">
            <option value="">All Stores</option>
            <?php foreach ($stores as $s): ?>
                <option value="<?= $s['store_code'] ?>" <?= $storeCode === $s['store_code'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($s['store_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label>PO No:</label>
        <input type="text" name="po_no" value="<?= htmlspecialchars($poNo) ?>" placeholder="Optional">

        <label>From:</label>
        <input type="date" name="from_date" value="<?= htmlspecialchars($fromDate) ?>">

        <label>To:</label>
        <input type="date" name="to_date" value="<?= htmlspecialchars($toDate) ?>">

        <button type="submit">Generate</button>
        <button type="button" onclick="window.print()">Print Report</button>
    </form>

    <?php if ($reportType === 'ledger'): ?>
        <table>
            <tr>
                <th>Date</th><th>Type</th><th>Ref (MRR/SR)</th><th>PO No</th><th>Store</th>
                <th>Item Code</th><th>Part No</th><th>Item Name</th><th>IN</th><th>OUT</th><th>Balance</th>
            </tr>
            <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= htmlspecialchars($r['trans_date']) ?></td>
                <td><?= htmlspecialchars($r['trans_type']) ?></td>
                <td><?= htmlspecialchars($r['ref_no']) ?></td>
                <td><?= htmlspecialchars($r['po_no'] ?: '-') ?></td>
                <td><?= htmlspecialchars($r['store_name']) ?></td>
                <td><?= htmlspecialchars($r['item_code']) ?></td>
                <td><?= htmlspecialchars($r['part_no'] ?: '-') ?></td>
                <td><?= htmlspecialchars($r['item_name']) ?></td>
                <td><?= $r['qty_in'] > 0 ? $r['qty_in'] : '-' ?></td>
                <td><?= $r['qty_out'] > 0 ? $r['qty_out'] : '-' ?></td>
                <td><strong><?= $r['balance_after'] . ' ' . $r['unit'] ?></strong></td>
            </tr>
            <?php endforeach; ?>
        </table>

    <?php elseif ($reportType === 'low_stock'): ?>
        <table>
            <tr>
                <th>Store</th><th>Item Code</th><th>Part No</th><th>Item Name</th>
                <th>Rack/Bin</th><th>Reorder Level</th><th>Current Stock</th><th>Unit</th>
            </tr>
            <?php foreach ($rows as $r): ?>
            <tr style="background:#fff0f0;">
                <td><?= htmlspecialchars($r['store_name']) ?></td>
                <td><?= htmlspecialchars($r['item_code']) ?></td>
                <td><?= htmlspecialchars($r['part_no'] ?: '-') ?></td>
                <td><?= htmlspecialchars($r['item_name']) ?></td>
                <td><?= htmlspecialchars($r['rack_bin_no'] ?: '-') ?></td>
                <td><?= $r['reorder_level'] ?></td>
                <td style="color:red;"><strong><?= $r['current_stock'] ?></strong></td>
                <td><?= htmlspecialchars($r['unit']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>

    <?php elseif ($reportType === 'expiry'): ?>
        <table>
            <tr>
                <th>Store</th><th>Item Name</th><th>Batch/Lot</th><th>MRR / PO No</th>
                <th>Expiry Date</th><th>Days Remaining</th><th>Current Stock</th>
            </tr>
            <?php foreach ($rows as $r): ?>
            <tr style="background:<?= $r['days_left'] <= 0 ? '#ffd6d6' : '#fffbe6' ?>;">
                <td><?= htmlspecialchars($r['store_name']) ?></td>
                <td><?= htmlspecialchars($r['item_name']) ?></td>
                <td><?= htmlspecialchars($r['batch_lot_no'] ?: '-') ?></td>
                <td><?= htmlspecialchars($r['mrr_no'] . ' / ' . $r['po_no']) ?></td>
                <td><strong><?= htmlspecialchars($r['expiry_date']) ?></strong></td>
                <td><?= $r['days_left'] <= 0 ? 'EXPIRED' : $r['days_left'] . ' days' ?></td>
                <td><?= $r['current_stock'] . ' ' . $r['unit'] ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</body>
</html>