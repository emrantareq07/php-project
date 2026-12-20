<?php
// category_unit_master.php (Fixed for categories: id, category_code, category_name, parent_category, parent_category_id, parent_category_status, status, created_at)
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit;
}

$masterPdo = getMasterPDO();
$pdo       = getFactoryPDO();

$addlRole  = $_SESSION['addl_role'] ?? 'viewer';
$canManage = ($addlRole === 'store_incharge' || str_starts_with($addlRole, 'store_keeper'));

$msg      = '';
$error    = '';
$editCat  = null;
$editUnit = null;

// Fetch Master Parent Categories from bcic_master_db.parent_category_tbl
$masterParents = $masterPdo->query("
    SELECT id, parent_category_name, status 
    FROM parent_category_tbl 
    ORDER BY parent_category_name ASC
")->fetchAll();

// Map parent_category_name => ['id' => ..., 'status' => ...] for fast lookup & sync
$parentMap = [];
foreach ($masterParents as $mp) {
    $name = trim($mp['parent_category_name']);
    $parentMap[$name] = [
        'id'     => (int)$mp['id'],
        'status' => $mp['status'] // 'Active' or 'Inactive'
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = $_POST['action'] ?? '';

    try {
        // 1. Add / Update Factory Category (linked to Master parent_category_tbl)
        if ($action === 'save_category') {
            $catId         = (int)($_POST['cat_id'] ?? 0);
            $categoryCode  = strtoupper(trim($_POST['category_code']));
            $categoryName  = trim($_POST['category_name']);
            $parentCatName = trim($_POST['parent_category']);

            if ($categoryCode === '' || $categoryName === '' || $parentCatName === '') {
                throw new Exception("Category Code, Category Name, and Parent Category are all required.");
            }

            if (!isset($parentMap[$parentCatName])) {
                throw new Exception("Selected Parent Category does not exist in Master Parent Category Table.");
            }

            $parentCatId     = $parentMap[$parentCatName]['id'];
            $parentCatStatus = $parentMap[$parentCatName]['status']; // 'Active' or 'Inactive'

            if ($catId > 0) {
                $stmt = $pdo->prepare("UPDATE categories 
                    SET category_code = ?, 
                        category_name = ?, 
                        parent_category = ?, 
                        parent_category_id = ?, 
                        parent_category_status = ? 
                    WHERE id = ?");
                $stmt->execute([
                    $categoryCode,
                    $categoryName,
                    $parentCatName,
                    $parentCatId,
                    $parentCatStatus,
                    $catId
                ]);
                $msg = "Category '$categoryName' ($categoryCode) updated in {$_SESSION['db_name']}.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO categories 
                    (category_code, category_name, parent_category, parent_category_id, parent_category_status, status) 
                    VALUES (?, ?, ?, ?, ?, 1)");
                $stmt->execute([
                    $categoryCode,
                    $categoryName,
                    $parentCatName,
                    $parentCatId,
                    $parentCatStatus
                ]);
                $msg = "Category '$categoryName' ($categoryCode) added to {$_SESSION['db_name']}.";
            }
        }

        // 2. Sync Parent Category ID & Status from Master DB into Local Factory DB
        elseif ($action === 'sync_parent_status') {
            $syncStmt = $pdo->prepare("UPDATE categories 
                SET parent_category_id = ?, parent_category_status = ? 
                WHERE parent_category = ?");
            foreach ($parentMap as $pName => $pData) {
                $syncStmt->execute([$pData['id'], $pData['status'], $pName]);
            }
            $msg = "Synced all parent category IDs and statuses from Master Database (bcic_master_db).";
        }

        // 3. Toggle Local Category Status
        elseif ($action === 'toggle_category') {
            $catId = (int)$_POST['cat_id'];
            $pdo->prepare("UPDATE categories SET status = IF(status=1, 0, 1) WHERE id = ?")->execute([$catId]);
            $msg = "Local category status updated.";
        }

        // 4. Add / Update Measuring Unit
        elseif ($action === 'save_unit') {
            $unitId       = (int)($_POST['unit_id'] ?? 0);
            $unitType     = $_POST['unit_type'];
            $unitName     = trim($_POST['unit_name']);
            $symbol       = strtoupper(trim($_POST['symbol']));
            $allowDecimal = $_POST['allow_decimal'] === 'Yes' ? 'Yes' : 'No';

            if ($unitName === '' || $symbol === '') {
                throw new Exception("Unit Name and Symbol are required.");
            }

            if ($unitId > 0) {
                $stmt = $pdo->prepare("UPDATE units SET unit_type = ?, unit_name = ?, symbol = ?, allow_decimal = ? WHERE id = ?");
                $stmt->execute([$unitType, $unitName, $symbol, $allowDecimal, $unitId]);
                $msg = "Measuring Unit '$unitName ($symbol)' updated successfully.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO units (unit_type, unit_name, symbol, allow_decimal, status) VALUES (?, ?, ?, ?, 1)");
                $stmt->execute([$unitType, $unitName, $symbol, $allowDecimal]);
                $msg = "Measuring Unit '$unitName ($symbol)' added successfully.";
            }
        }

        // 5. Toggle Unit Status
        elseif ($action === 'toggle_unit') {
            $unitId = (int)$_POST['unit_id'];
            $pdo->prepare("UPDATE units SET status = IF(status=1, 0, 1) WHERE id = ?")->execute([$unitId]);
            $msg = "Unit status updated.";
        }
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
}

// Load records for editing if requested
if (isset($_GET['edit_cat']) && $canManage) {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_cat']]);
    $editCat = $stmt->fetch();
}

if (isset($_GET['edit_unit']) && $canManage) {
    $stmt = $pdo->prepare("SELECT * FROM units WHERE id = ?");
    $stmt->execute([(int)$_GET['edit_unit']]);
    $editUnit = $stmt->fetch();
}

// Fetch Local Factory Categories
$categories = $pdo->query("
    SELECT id, category_code, category_name, parent_category, parent_category_id, parent_category_status, status, created_at
    FROM categories
    ORDER BY parent_category ASC, category_code ASC
")->fetchAll();

// Fetch Measuring Units
$units = $pdo->query("SELECT * FROM units ORDER BY unit_type ASC, unit_name ASC")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Category &amp; Unit Master — <?= htmlspecialchars($_SESSION['office_title']) ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f4f6f8; }
        .grid { display: flex; gap: 24px; flex-wrap: wrap; align-items: flex-start; }
        .card { background: #fff; border: 1px solid #ccc; padding: 18px; border-radius: 6px; flex: 1; min-width: 380px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); }
        input, select { width: 100%; padding: 7px; margin: 5px 0 12px; box-sizing: border-box; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 13px; }
        th, td { border: 1px solid #ccc; padding: 7px; text-align: left; }
        th { background: #e9ecef; }
        .btn { padding: 8px 14px; background: #1b365d; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .btn-sync { padding: 6px 12px; background: #005f73; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-size: 12px; }
        .btn-sm { padding: 3px 8px; font-size: 11px; cursor: pointer; }
        .badge-active { color: green; font-weight: bold; }
        .badge-inactive { color: red; font-weight: bold; }
    </style>
</head>
<body>

<?php include 'includes/navbar.php'; ?>

<h2>Category &amp; Unit Management — <?= htmlspecialchars($_SESSION['office_title']) ?> (<code><?= htmlspecialchars($_SESSION['db_name']) ?></code>)</h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
<?php if ($error): ?><p style="color:red; font-weight:bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

<div class="grid">
    <!-- ========================================================= -->
    <!-- LEFT PANEL: ADDING NEW CATEGORY (WITH CATEGORY_CODE)      -->
    <!-- ========================================================= -->
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <h3 style="margin:0;"><?= $editCat ? 'Edit Category' : 'Adding New Category' ?></h3>
            <?php if ($canManage): ?>
            <form method="POST" style="margin:0;">
                <input type="hidden" name="action" value="sync_parent_status">
                <button type="submit" class="btn-sync" title="Sync parent statuses from bcic_master_db">
                    Sync Master Parent Status
                </button>
            </form>
            <?php endif; ?>
        </div>
        <br>

        <?php if ($canManage): ?>
        <form method="POST">
            <input type="hidden" name="action" value="save_category">
            <input type="hidden" name="cat_id" value="<?= $editCat['id'] ?? 0 ?>">

            <label>Category Code* (Unique per Factory):</label>
            <input type="text" name="category_code" placeholder="e.g. MECH-BRG, CHEM-ACID, BAG-WPP"
                   value="<?= htmlspecialchars($editCat['category_code'] ?? '') ?>" required>

            <label>Category Name*:</label>
            <input type="text" name="category_name" placeholder="e.g. Bearings & Seals, Phosphoric Acid"
                   value="<?= htmlspecialchars($editCat['category_name'] ?? '') ?>" required>

            <label>Parent Category* (From Master <code>parent_category_tbl</code>):</label>
            <select name="parent_category" required>
                <option value="">-- Select Master Parent Category --</option>
                <?php foreach ($masterParents as $mp): ?>
                    <?php if ($mp['status'] !== 'Active' && (!$editCat || $editCat['parent_category'] !== $mp['parent_category_name'])) continue; ?>
                    <option value="<?= htmlspecialchars($mp['parent_category_name']) ?>"
                        <?= ($editCat && $editCat['parent_category'] === $mp['parent_category_name']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($mp['parent_category_name'] . ' [' . $mp['status'] . ']') ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn"><?= $editCat ? 'Update Category' : 'Save Category' ?></button>
            <?php if ($editCat): ?>
                <a href="category_unit_master.php" style="margin-left:10px;">Cancel</a>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <table>
            <tr>
                <th>Category Code</th>
                <th>Category Name</th>
                <th>Parent Category</th>
                <th>Parent ID</th>
                <th>Parent Status</th>
                <th>Local Status</th>
                <?php if ($canManage): ?><th>Manage</th><?php endif; ?>
            </tr>
            <?php foreach ($categories as $c): ?>
            <tr>
                <td><strong><?= htmlspecialchars($c['category_code']) ?></strong></td>
                <td><?= htmlspecialchars($c['category_name']) ?></td>
                <td><?= htmlspecialchars($c['parent_category'] ?? '-') ?></td>
                <td><?= htmlspecialchars($c['parent_category_id'] ?? '-') ?></td>
                <td>
                    <span class="<?= ($c['parent_category_status'] === 'Active') ? 'badge-active' : 'badge-inactive' ?>">
                        <?= htmlspecialchars($c['parent_category_status']) ?>
                    </span>
                </td>
                <td>
                    <span class="<?= $c['status'] ? 'badge-active' : 'badge-inactive' ?>">
                        <?= $c['status'] ? 'Active' : 'Inactive' ?>
                    </span>
                </td>
                <?php if ($canManage): ?>
                <td>
                    <a href="category_unit_master.php?edit_cat=<?= $c['id'] ?>">Edit</a> |
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="toggle_category">
                        <input type="hidden" name="cat_id" value="<?= $c['id'] ?>">
                        <button type="submit" class="btn-sm"><?= $c['status'] ? 'Disable' : 'Enable' ?></button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            <?php if (!$categories): ?>
                <tr><td colspan="7">No categories defined in this factory yet.</td></tr>
            <?php endif; ?>
        </table>
    </div>

    <!-- ========================================================= -->
    <!-- RIGHT PANEL: ADDING NEW UNIT                              -->
    <!-- ========================================================= -->
    <div class="card">
        <h3><?= $editUnit ? 'Edit Measuring Unit' : 'Adding New Unit' ?></h3>

        <?php if ($canManage): ?>
        <form method="POST">
            <input type="hidden" name="action" value="save_unit">
            <input type="hidden" name="unit_id" value="<?= $editUnit['id'] ?? 0 ?>">

            <label>Unit Type*:</label>
            <select name="unit_type" required>
                <?php
                $unitTypes = ['Number', 'Pcs', 'Weight', 'Volume', 'Length', 'Packaging'];
                foreach ($unitTypes as $ut):
                ?>
                    <option value="<?= $ut ?>" <?= ($editUnit && $editUnit['unit_type'] === $ut) ? 'selected' : '' ?>>
                        <?= $ut ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Name*:</label>
            <input type="text" name="unit_name" placeholder="e.g. Pieces, Metric Ton, Kilogram, Bale"
                   value="<?= htmlspecialchars($editUnit['unit_name'] ?? '') ?>" required>

            <label>Symbol*:</label>
            <input type="text" name="symbol" placeholder="e.g. PCS, MT, KG, BALE, LTR"
                   value="<?= htmlspecialchars($editUnit['symbol'] ?? '') ?>" required>

            <label>Decimal values will be allowed (Yes/No)*:</label>
            <select name="allow_decimal" required>
                <option value="No" <?= ($editUnit && $editUnit['allow_decimal'] === 'No') ? 'selected' : '' ?>>No (Whole Numbers Only)</option>
                <option value="Yes" <?= ($editUnit && $editUnit['allow_decimal'] === 'Yes') ? 'selected' : '' ?>>Yes (Allow Decimals e.g. 12.500 MT)</option>
            </select>

            <button type="submit" class="btn"><?= $editUnit ? 'Update Unit' : 'Save Unit' ?></button>
            <?php if ($editUnit): ?>
                <a href="category_unit_master.php" style="margin-left:10px;">Cancel</a>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <table>
            <tr>
                <th>Type</th>
                <th>Name</th>
                <th>Symbol</th>
                <th>Decimal Allowed</th>
                <th>Status</th>
                <?php if ($canManage): ?><th>Manage</th><?php endif; ?>
            </tr>
            <?php foreach ($units as $u): ?>
            <tr>
                <td><?= htmlspecialchars($u['unit_type']) ?></td>
                <td><?= htmlspecialchars($u['unit_name']) ?></td>
                <td><strong><?= htmlspecialchars($u['symbol']) ?></strong></td>
                <td><?= htmlspecialchars($u['allow_decimal']) ?></td>
                <td>
                    <span class="<?= $u['status'] ? 'badge-active' : 'badge-inactive' ?>">
                        <?= $u['status'] ? 'Active' : 'Inactive' ?>
                    </span>
                </td>
                <?php if ($canManage): ?>
                <td>
                    <a href="category_unit_master.php?edit_unit=<?= $u['id'] ?>">Edit</a> |
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="toggle_unit">
                        <input type="hidden" name="unit_id" value="<?= $u['id'] ?>">
                        <button type="submit" class="btn-sm"><?= $u['status'] ? 'Disable' : 'Enable' ?></button>
                    </form>
                </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            <?php if (!$units): ?>
                <tr><td colspan="6">No units defined yet.</td></tr>
            <?php endif; ?>
        </table>
    </div>
</div>

</body>
</html>