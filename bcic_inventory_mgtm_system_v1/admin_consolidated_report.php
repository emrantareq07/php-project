<?php
// admin_consolidated_report.php
require_once 'config/db.php';

if ($_SESSION['role'] !== 'admin') {
    die("Access Denied: Head Office Admin only.");
}

$master = getMasterPDO();
$factories = $master->query("SELECT office_title, db_name FROM factories WHERE office_type = 'factory' AND is_active = 1")->fetchAll();

$keyword = trim($_GET['q'] ?? '');
$results = [];

if ($keyword !== '') {
    foreach ($factories as $fac) {
        try {
            $facPdo = getFactoryPDO($fac['db_name']);
            $stmt = $facPdo->prepare("
                SELECT i.item_code, i.part_no, i.item_name, i.unit, i.current_stock, s.store_name
                FROM items i
                JOIN stores s ON i.store_id = s.id
                WHERE i.item_name LIKE ? OR i.part_no LIKE ? OR i.item_code LIKE ?
            ");
            $like = "%$keyword%";
            $stmt->execute([$like, $like, $like]);
            foreach ($stmt->fetchAll() as $row) {
                $row['factory'] = $fac['office_title'];
                $results[] = $row;
            }
        } catch (Exception $e) {
            // Log offline/uninitialized DB gracefully without crashing report
            continue;
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head><title>Head Office Cross-Factory Inventory Search</title></head>
<body>
    <h2>Consolidated Factory Stock Search (All 11 Factories)</h2>
    <form method="GET">
        <input type="text" name="q" placeholder="Search Part No, Chemical, WPP Bag..." value="<?= htmlspecialchars($keyword) ?>" required>
        <button type="submit">Search All Factories</button>
        <button type="button" onclick="window.print()">Print Report</button>
    </form>
    <br>
    <?php if ($results): ?>
    <table border="1" cellpadding="6" cellspacing="0">
        <tr>
            <th>Factory</th><th>Store</th><th>Item Code</th><th>Part No</th><th>Item Name</th><th>Stock</th><th>Unit</th>
        </tr>
        <?php foreach ($results as $r): ?>
        <tr>
            <td><strong><?= htmlspecialchars($r['factory']) ?></strong></td>
            <td><?= htmlspecialchars($r['store_name']) ?></td>
            <td><?= htmlspecialchars($r['item_code']) ?></td>
            <td><?= htmlspecialchars($r['part_no'] ?? '-') ?></td>
            <td><?= htmlspecialchars($r['item_name']) ?></td>
            <td><?= htmlspecialchars($r['current_stock']) ?></td>
            <td><?= htmlspecialchars($r['unit']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</body>
</html>