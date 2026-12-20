<?php
// item_master.php
require_once 'config/db.php';
$pdo = getFactoryPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $store_id            = (int)$_POST['store_id'];
    $category_id         = (int)$_POST['category_id'];
    $item_code           = strtoupper(trim($_POST['item_code']));
    $item_name           = trim($_POST['item_name']);
    $part_no             = trim($_POST['part_no'] ?? '');
    $unit_id             = (int)$_POST['unit_id'];
    $rack_bin_no         = strtoupper(trim($_POST['rack_bin_no'] ?? ''));
    $serial_required     = $_POST['serial_required'];
    $warranty_applicable = $_POST['warranty_applicable'];
    $warranty_period     = trim($_POST['warranty_period'] ?? '');
    $qc_applicable       = $_POST['qc_applicable'];
    $reorder_level       = (float)($_POST['reorder_level'] ?? 0);

    $stmt = $pdo->prepare("INSERT INTO items 
        (store_id, category_id, item_code, item_name, part_no, unit_id, rack_bin_no, serial_required, warranty_applicable, warranty_period, qc_applicable, reorder_level) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([
        $store_id, $category_id, $item_code, $item_name, $part_no ?: null,
        $unit_id, $rack_bin_no ?: null, $serial_required, $warranty_applicable,
        $warranty_period ?: null, $qc_applicable, $reorder_level
    ]);
    $msg = "Item '$item_name' ($item_code) registered.";
}

$stores     = $pdo->query("SELECT * FROM stores WHERE status=1")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories WHERE status=1")->fetchAll();
$units      = $pdo->query("SELECT * FROM units WHERE status=1")->fetchAll();

$items = $pdo->query("
    SELECT i.*, s.store_code, c.category_name, c.status AS cat_status, u.symbol AS unit_symbol
    FROM items i
    JOIN stores s ON i.store_id = s.id
    JOIN categories c ON i.category_id = c.id
    JOIN units u ON i.unit_id = u.id
    ORDER BY i.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><title>Item Management</title></head>
<body style="font-family:Arial,sans-serif; margin:20px;">
<?php include 'includes/navbar.php'; ?>

<h2>Item Master Management</h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

<form method="POST" style="border:1px solid #ccc; padding:15px; background:#f9f9f9; margin-bottom:20px;">
    <h3>Adding New Item</h3>
    Designated Store*: 
    <select name="store_id" required>
        <?php foreach ($stores as $s): ?>
            <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['store_code'] . ' - ' . $s['store_name']) ?></option>
        <?php endforeach; ?>
    </select>
    Category Name*: 
    <select name="category_id" required>
        <?php foreach ($categories as $c): ?>
            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['category_name']) ?></option>
        <?php endforeach; ?>
    </select>
    Item Code*: <input type="text" name="item_code" required>
    Item Name*: <input type="text" name="item_name" required><br><br>

    Part No: <input type="text" name="part_no">
    Measuring Unit*: 
    <select name="unit_id" required>
        <?php foreach ($units as $u): ?>
            <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['unit_name'] . ' (' . $u['symbol'] . ')') ?></option>
        <?php endforeach; ?>
    </select>
    Rack/Bin No: <input type="text" name="rack_bin_no">
    Reorder Level: <input type="number" step="0.001" name="reorder_level" value="5"><br><br>

    Serial Number Required: 
    <select name="serial_required"><option value="No">No</option><option value="Yes">Yes</option></select>
    Warranty Applicable: 
    <select name="warranty_applicable"><option value="No">No</option><option value="Yes">Yes</option></select>
    Warranty Period: <input type="text" name="warranty_period" placeholder="e.g. 12 Months">
    QC Status Applicable: 
    <select name="qc_applicable"><option value="Yes">Yes</option><option value="No">No</option></select>
    <button type="submit">Save Item</button>
</form>

<table border="1" cellpadding="6" cellspacing="0" width="100%" style="font-size:13px;">
    <tr style="background:#eee;">
        <th>Store</th><th>Item Code</th><th>Item Name</th><th>Item Category</th><th>Measuring Unit</th>
        <th>Warranty Applicable</th><th>QC Applicable</th><th>Serial Required</th><th>Cat Status</th><th>Stock</th><th>Status</th>
    </tr>
    <?php foreach ($items as $it): ?>
    <tr>
        <td><?= htmlspecialchars($it['store_code']) ?></td>
        <td><strong><?= htmlspecialchars($it['item_code']) ?></strong></td>
        <td><?= htmlspecialchars($it['item_name']) ?></td>
        <td><?= htmlspecialchars($it['category_name']) ?></td>
        <td><?= htmlspecialchars($it['unit_symbol']) ?></td>
        <td><?= $it['warranty_applicable'] . ($it['warranty_period'] ? " ({$it['warranty_period']})" : '') ?></td>
        <td><?= $it['qc_applicable'] ?></td>
        <td><?= $it['serial_required'] ?></td>
        <td><?= $it['cat_status'] ? 'Active' : 'Inactive' ?></td>
        <td><strong><?= $it['current_stock'] ?></strong></td>
        <td><?= $it['status'] ? 'Active' : 'Inactive' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
</body>
</html>