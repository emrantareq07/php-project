<?php
// item_master.php
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    die("Access Denied: Factory users only.");
}

$pdo = getFactoryPDO();
$isStoreKeeper = ($_SESSION['addl_role'] === 'store_keeper');
$msg = '';
$error = '';
$editItem = null;

// Handle Create / Update (Store Keeper only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isStoreKeeper) {
    $action        = $_POST['action'] ?? 'create';
    $store_id      = (int)$_POST['store_id'];
    $item_code     = strtoupper(trim($_POST['item_code']));
    $part_no       = trim($_POST['part_no'] ?? '');
    $item_name     = trim($_POST['item_name']);
    $specification = trim($_POST['specification'] ?? '');
    $unit          = strtoupper(trim($_POST['unit']));
    $rack_bin_no   = strtoupper(trim($_POST['rack_bin_no'] ?? ''));
    $reorder_level = (float)($_POST['reorder_level'] ?? 0);

    try {
        if ($action === 'create') {
            $opening_stock = (float)($_POST['opening_stock'] ?? 0);

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO items 
                (store_id, item_code, part_no, item_name, specification, unit, rack_bin_no, reorder_level, current_stock) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $store_id, $item_code, $part_no ?: null, $item_name,
                $specification ?: null, $unit, $rack_bin_no ?: null,
                $reorder_level, $opening_stock
            ]);
            $newItemId = $pdo->lastInsertId();

            // Record opening balance in ledger if > 0
            if ($opening_stock > 0) {
                $led = $pdo->prepare("INSERT INTO stock_ledger 
                    (item_id, trans_type, ref_no, trans_date, qty_in, qty_out, balance_after, created_by) 
                    VALUES (?, 'ADJUSTMENT', 'OPENING_BAL', CURDATE(), ?, 0, ?, ?)");
                $led->execute([$newItemId, $opening_stock, $opening_stock, $_SESSION['emp_id']]);
            }

            $pdo->commit();
            $msg = "Item '$item_name' ($item_code) registered successfully.";

        } elseif ($action === 'update') {
            $item_id = (int)$_POST['item_id'];
            $stmt = $pdo->prepare("UPDATE items SET 
                store_id = ?, item_code = ?, part_no = ?, item_name = ?, 
                specification = ?, unit = ?, rack_bin_no = ?, reorder_level = ? 
                WHERE id = ?");
            $stmt->execute([
                $store_id, $item_code, $part_no ?: null, $item_name,
                $specification ?: null, $unit, $rack_bin_no ?: null,
                $reorder_level, $item_id
            ]);
            $msg = "Item '$item_code' updated.";
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = "Database Error: " . $e->getMessage();
    }
}

// Load item for editing
if (isset($_GET['edit']) && $isStoreKeeper) {
    $stmt = $pdo->prepare("SELECT * FROM items WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $editItem = $stmt->fetch();
}

// Search & Filter Catalog
$filterStore = $_GET['store'] ?? '';
$search      = trim($_GET['q'] ?? '');

$sql = "SELECT i.*, s.store_code, s.store_name 
        FROM items i 
        JOIN stores s ON i.store_id = s.id 
        WHERE 1=1";
$params = [];

if ($filterStore !== '') {
    $sql .= " AND s.store_code = ?";
    $params[] = $filterStore;
}
if ($search !== '') {
    $sql .= " AND (i.item_code LIKE ? OR i.part_no LIKE ? OR i.item_name LIKE ? OR i.specification LIKE ?)";
    $like = "%$search%";
    array_push($params, $like, $like, $like, $like);
}
$sql .= " ORDER BY s.store_code ASC, i.item_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();
$stores = $pdo->query("SELECT * FROM stores")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Item Master Catalog — <?= htmlspecialchars($_SESSION['office_title']) ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .box { border: 1px solid #ccc; padding: 15px; margin-bottom: 20px; background: #fafafa; }
        .row { display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 10px; }
        .col { flex: 1; min-width: 180px; }
        input, select { width: 100%; padding: 6px; box-sizing: border-box; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
        th { background: #eee; }
    </style>
</head>
<body>
    <h2>Item Master Catalog — <?= htmlspecialchars($_SESSION['office_title']) ?></h2>
    <p><a href="factory_dashboard.php">&larr; Back to Dashboard</a></p>

    <?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
    <?php if ($error): ?><p style="color:red; font-weight:bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

    <?php if ($isStoreKeeper): ?>
    <div class="box">
        <h3><?= $editItem ? 'Edit Item: ' . htmlspecialchars($editItem['item_code']) : 'Register New Store Item' ?></h3>
        <form method="POST">
            <input type="hidden" name="action" value="<?= $editItem ? 'update' : 'create' ?>">
            <?php if ($editItem): ?>
                <input type="hidden" name="item_id" value="<?= $editItem['id'] ?>">
            <?php endif; ?>

            <div class="row">
                <div class="col">
                    <label>Store Category:</label>
                    <select name="store_id" required>
                        <?php foreach ($stores as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= ($editItem && $editItem['store_id'] == $s['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['store_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col">
                    <label>Item Code (Unique):</label>
                    <input type="text" name="item_code" placeholder="e.g. SPR-1001 or BAG-WPP-50" 
                           value="<?= htmlspecialchars($editItem['item_code'] ?? '') ?>" required>
                </div>
                <div class="col">
                    <label>Part No / Model (For Spares):</label>
                    <input type="text" name="part_no" placeholder="e.g. SKF-6308-2RS" 
                           value="<?= htmlspecialchars($editItem['part_no'] ?? '') ?>">
                </div>
                <div class="col">
                    <label>Rack / Bin / Tank No:</label>
                    <input type="text" name="rack_bin_no" placeholder="e.g. RACK-A4-BIN2" 
                           value="<?= htmlspecialchars($editItem['rack_bin_no'] ?? '') ?>">
                </div>
            </div>

            <div class="row">
                <div class="col" style="flex:2;">
                    <label>Item Name:</label>
                    <input type="text" name="item_name" placeholder="e.g. Deep Groove Ball Bearing / Phosphoric Acid / WPP Bag 50kg" 
                           value="<?= htmlspecialchars($editItem['item_name'] ?? '') ?>" required>
                </div>
                <div class="col" style="flex:2;">
                    <label>Technical Specification:</label>
                    <input type="text" name="specification" placeholder="Dimensions, grade, purity %, mesh size, etc." 
                           value="<?= htmlspecialchars($editItem['specification'] ?? '') ?>">
                </div>
            </div>

            <div class="row">
                <div class="col">
                    <label>Unit of Measure:</label>
                    <select name="unit" required>
                        <?php
                        $units = ['PCS', 'SET', 'KG', 'MT', 'LITER', 'DRUM', 'BALE', 'BAG', 'BOX', 'REAM', 'METER', 'STRIP'];
                        foreach ($units as $u):
                        ?>
                            <option value="<?= $u ?>" <?= ($editItem && $editItem['unit'] === $u) ? 'selected' : '' ?>><?= $u ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col">
                    <label>Reorder Alert Level:</label>
                    <input type="number" step="0.01" min="0" name="reorder_level" 
                           value="<?= htmlspecialchars($editItem['reorder_level'] ?? '0') ?>">
                </div>
                <?php if (!$editItem): ?>
                <div class="col">
                    <label>Opening Stock (Initial):</label>
                    <input type="number" step="0.001" min="0" name="opening_stock" value="0">
                </div>
                <?php endif; ?>
                <div class="col" style="display:flex; align-items:flex-end;">
                    <button type="submit" style="padding:7px 15px; width:100%;">
                        <?= $editItem ? 'Update Item' : 'Save Item' ?>
                    </button>
                </div>
            </div>
        </form>
        <?php if ($editItem): ?>
            <a href="item_master.php">Cancel Edit</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Search & Filter Bar -->
    <form method="GET" style="margin-bottom:12px;">
        <select name="store" style="width:auto;">
            <option value="">All 5 Stores</option>
            <?php foreach ($stores as $s): ?>
                <option value="<?= $s['store_code'] ?>" <?= $filterStore === $s['store_code'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($s['store_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="q" style="width:280px;" placeholder="Search Code, Part No, Name, Spec..." value="<?= htmlspecialchars($search) ?>">
        <button type="submit">Filter</button>
        <a href="item_master.php">Reset</a>
    </form>

    <table>
        <tr>
            <th>Store</th><th>Item Code</th><th>Part No</th><th>Item Name</th>
            <th>Specification</th><th>Rack/Bin</th><th>Stock</th><th>Unit</th><th>Reorder Lvl</th>
            <?php if ($isStoreKeeper): ?><th>Action</th><?php endif; ?>
        </tr>
        <?php foreach ($items as $it): ?>
        <tr style="<?= $it['current_stock'] <= $it['reorder_level'] ? 'background:#fff5f5;' : '' ?>">
            <td><?= htmlspecialchars($it['store_code']) ?></td>
            <td><strong><?= htmlspecialchars($it['item_code']) ?></strong></td>
            <td><?= htmlspecialchars($it['part_no'] ?: '-') ?></td>
            <td><?= htmlspecialchars($it['item_name']) ?></td>
            <td><?= htmlspecialchars($it['specification'] ?: '-') ?></td>
            <td><?= htmlspecialchars($it['rack_bin_no'] ?: '-') ?></td>
            <td><strong><?= $it['current_stock'] ?></strong></td>
            <td><?= htmlspecialchars($it['unit']) ?></td>
            <td><?= $it['reorder_level'] ?></td>
            <?php if ($isStoreKeeper): ?>
                <td><a href="item_master.php?edit=<?= $it['id'] ?>">Edit</a></td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>