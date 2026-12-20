<?php
// ho_dashboard.php
require_once 'config/db.php';

$master = getMasterPDO();
$factories = $master->query("SELECT office_title, factory_type, db_name FROM factories WHERE office_type='factory' AND is_active=1")->fetchAll();

$filterFactory = $_GET['factory'] ?? 'ALL';
$searchQuery   = trim($_GET['q'] ?? '');

$factoryTotals = [];
$storeDist     = ['MECH' => 0, 'ELEC' => 0, 'CHEM' => 0, 'BAG' => 0, 'GEN' => 0, 'MED' => 0];
$searchResults = [];
$totalItemsAll = 0;
$lowStockAll   = 0;

foreach ($factories as $fac) {
    if ($filterFactory !== 'ALL' && $filterFactory !== $fac['office_title']) {
        continue;
    }
    try {
        $fPdo = getFactoryPDO($fac['db_name']);
        $cnt = (int)$fPdo->query("SELECT COUNT(*) FROM items")->fetchColumn();
        $low = (int)$fPdo->query("SELECT COUNT(*) FROM items WHERE current_stock <= reorder_level")->fetchColumn();

        $factoryTotals[$fac['office_title']] = $cnt;
        $totalItemsAll += $cnt;
        $lowStockAll   += $low;

        // Store-wise stock distribution
        $stRows = $fPdo->query("SELECT s.store_code, COALESCE(SUM(i.current_stock),0) AS qty FROM stores s LEFT JOIN items i ON s.id=i.store_id GROUP BY s.store_code")->fetchAll();
        foreach ($stRows as $sr) {
            $code = $sr['store_code'];
            $storeDist[$code] = ($storeDist[$code] ?? 0) + (float)$sr['qty'];
        }

        if ($searchQuery !== '') {
            $stmt = $fPdo->prepare("SELECT i.item_code, i.part_no, i.item_name, i.current_stock, u.symbol, s.store_name FROM items i JOIN units u ON i.unit_id=u.id JOIN stores s ON i.store_id=s.id WHERE i.item_name LIKE ? OR i.item_code LIKE ? OR i.part_no LIKE ?");
            $like = "%$searchQuery%";
            $stmt->execute([$like, $like, $like]);
            foreach ($stmt->fetchAll() as $hit) {
                $hit['factory'] = $fac['office_title'];
                $searchResults[] = $hit;
            }
        }
    } catch (Exception $e) {
        $factoryTotals[$fac['office_title']] = 0;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>BCIC Head Office Executive Dashboard</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; margin: 20px; background: #f0f4f8; }
        .cards { display: flex; gap: 18px; flex-wrap: wrap; margin-bottom: 20px; }
        .card { flex: 1; min-width: 200px; padding: 18px; border-radius: 10px; color: #fff; box-shadow: 0 3px 8px rgba(0,0,0,0.1); }
        .c1 { background: linear-gradient(135deg, #0077b6, #00b4d8); }
        .c2 { background: linear-gradient(135deg, #2a9d8f, #52b788); }
        .c3 { background: linear-gradient(135deg, #e76f51, #f4a261); }
        .charts { display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 20px; }
        .chart-box { flex: 1; min-width: 340px; background: #fff; padding: 18px; border-radius: 10px; box-shadow: 0 2px 6px rgba(0,0,0,0.08); }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<div class="no-print"><?php include 'includes/navbar.php'; ?></div>

<h2>BCIC Enterprise Inventory Analytics (Head Office View)</h2>

<!-- Multi-Filter & Search Bar -->
<form method="GET" class="no-print" style="background:#fff; padding:14px; border-radius:8px; margin-bottom:20px; display:flex; gap:12px; flex-wrap:wrap; align-items:center;">
    <label><strong>Filter Factory:</strong></label>
    <select name="factory" style="padding:6px;">
        <option value="ALL">All 11 Factories</option>
        <?php foreach ($factories as $f): ?>
            <option value="<?= $f['office_title'] ?>" <?= $filterFactory === $f['office_title'] ? 'selected' : '' ?>><?= $f['office_title'] ?></option>
        <?php endforeach; ?>
    </select>
    <label><strong>Global Stock Search:</strong></label>
    <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Search Bearing, Acid, WPP Bag..." style="padding:6px; width:260px;">
    <button type="submit" style="padding:7px 15px; background:#0077b6; color:#fff; border:none; border-radius:4px;">Apply Filter</button>
    <button type="button" onclick="window.print()" style="padding:7px 15px; background:#2a9d8f; color:#fff; border:none; border-radius:4px;">Print Report</button>
</form>

<!-- Colorful KPI Cards -->
<div class="cards">
    <div class="card c1"><h2 style="margin:0;"><?= count($factoryTotals) ?></h2><p>Active Factories Monitored</p></div>
    <div class="card c2"><h2 style="margin:0;"><?= $totalItemsAll ?></h2><p>Total Registered Catalog Items</p></div>
    <div class="card c3"><h2 style="margin:0;"><?= $lowStockAll ?></h2><p>Critical Reorder Alerts</p></div>
</div>

<!-- Bar & Pie Charts -->
<div class="charts">
    <div class="chart-box">
        <h4>Registered Items by Factory (Bar Chart)</h4>
        <canvas id="factoryBarChart"></canvas>
    </div>
    <div class="chart-box">
        <h4>Stock Volume by Store Category (Pie Chart)</h4>
        <canvas id="storePieChart"></canvas>
    </div>
</div>

<?php if ($searchQuery !== ''): ?>
<div style="background:#fff; padding:15px; border-radius:8px;">
    <h3>Cross-Factory Search Results for "<?= htmlspecialchars($searchQuery) ?>"</h3>
    <table border="1" cellpadding="6" cellspacing="0" width="100%">
        <tr style="background:#eee;"><th>Factory</th><th>Store</th><th>Item Code</th><th>Part No</th><th>Item Name</th><th>Available Stock</th></tr>
        <?php foreach ($searchResults as $sr): ?>
        <tr>
            <td><strong><?= htmlspecialchars($sr['factory']) ?></strong></td>
            <td><?= htmlspecialchars($sr['store_name']) ?></td>
            <td><?= htmlspecialchars($sr['item_code']) ?></td>
            <td><?= htmlspecialchars($sr['part_no'] ?: '-') ?></td>
            <td><?= htmlspecialchars($sr['item_name']) ?></td>
            <td><strong><?= $sr['current_stock'] . ' ' . $sr['symbol'] ?></strong></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>
<?php endif; ?>

<script>
new Chart(document.getElementById('factoryBarChart'), {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_keys($factoryTotals)) ?>,
        datasets: [{
            label: 'Total Catalog Items',
            data: <?= json_encode(array_values($factoryTotals)) ?>,
            backgroundColor: ['#0077b6','#00b4d8','#2a9d8f','#e9c46a','#f4a261','#e76f51','#6d597a','#355070','#43aa8b','#f94144','#577590']
        }]
    }
});

new Chart(document.getElementById('storePieChart'), {
    type: 'pie',
    data: {
        labels: <?= json_encode(array_keys($storeDist)) ?>,
        datasets: [{
            data: <?= json_encode(array_values($storeDist)) ?>,
            backgroundColor: ['#0077b6','#2a9d8f','#e9c46a','#e76f51','#6d597a','#43aa8b']
        }]
    }
});
</script>
</body>
</html>