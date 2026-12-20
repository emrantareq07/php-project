<?php
// item_master.php (Redesigned — Master parent_category_tbl_2 Sync + Full CRUD)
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
$editItem = null;

// 1. Fetch Master Sub-Categories from bcic_master_db.parent_category_tbl_2
$masterSubCats = $masterPdo->query("
    SELECT id, category_code, category_name, parent_category, parent_category_status
    FROM parent_category_tbl_2
    WHERE parent_category IS NOT NULL
      AND TRIM(parent_category) != ''
      AND parent_category NOT LIKE '%---%'
    ORDER BY parent_category ASC, category_code ASC
")->fetchAll();

// Build distinct Parent Categories list for the first dropdown
$parentCategories = [];
$subCatMap = [];
foreach ($masterSubCats as $msc) {
    $pName = trim($msc['parent_category']);
    $subCatMap[(int)$msc['id']] = $msc;
    if (!isset($parentCategories[$pName])) {
        $parentCategories[$pName] = $msc['parent_category_status'];
    }
}

// 2. Handle POST Actions (Save / Edit / Toggle Status)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_item') {
            $editId              = (int)($_POST['edit_id'] ?? 0);
            $store_id            = (int)$_POST['store_id'];
            $master_sub_cat_id   = (int)$_POST['sub_category_id'];
            $item_code           = strtoupper(trim($_POST['item_code']));
            $item_name           = trim($_POST['item_name']);
            $part_no             = trim($_POST['part_no'] ?? '');
            $description         = trim($_POST['description'] ?? '');
            $unit_id             = (int)$_POST['unit_id'];
            $rack_bin_no         = strtoupper(trim($_POST['rack_bin_no'] ?? ''));
            $reorder_level       = ($_POST['reorder_level'] !== '') ? (float)$_POST['reorder_level'] : 0;
            $serial_required     = ($_POST['serial_required'] === 'Yes') ? 'Yes' : 'No';
            $default_serial_no   = ($serial_required === 'Yes') ? trim($_POST['default_serial_no'] ?? '') : '';
            $warranty_applicable = ($_POST['warranty_applicable'] === 'Yes') ? 'Yes' : 'No';
            $warranty_period     = ($warranty_applicable === 'Yes') ? trim($_POST['warranty_period'] ?? '') : '';
            $qc_applicable       = ($_POST['qc_applicable'] === 'No') ? 'No' : 'Yes';
            $is_asset            = isset($_POST['is_asset']) ? 1 : 0;

            if ($item_code === '' || $item_name === '' || $store_id <= 0 || $unit_id <= 0) {
                throw new Exception("Store, Item Code, Item Name, and Measuring Unit are required.");
            }
            if (!isset($subCatMap[$master_sub_cat_id])) {
                throw new Exception("Please select a valid Category and Sub-Category.");
            }

            // Auto-sync selected master sub-category into local factory `categories` table
            $msc = $subCatMap[$master_sub_cat_id];
            $findLocalCat = $pdo->prepare("SELECT id FROM categories WHERE category_code = ? LIMIT 1");
            $findLocalCat->execute([$msc['category_code']]);
            $localCatId = $findLocalCat->fetchColumn();

            if (!$localCatId) {
                $insCat = $pdo->prepare("INSERT INTO categories 
                    (category_code, category_name, parent_category, parent_category_id, parent_category_status, status)
                    VALUES (?, ?, ?, ?, ?, 1)");
                $insCat->execute([
                    $msc['category_code'],
                    $msc['category_name'],
                    $msc['parent_category'],
                    (int)$msc['id'],
                    $msc['parent_category_status'] ?: 'Active'
                ]);
                $localCatId = (int)$pdo->lastInsertId();
            } else {
                // Keep parent info up to date
                $updCat = $pdo->prepare("UPDATE categories 
                    SET category_name = ?, parent_category = ?, parent_category_id = ?, parent_category_status = ?
                    WHERE id = ?");
                $updCat->execute([
                    $msc['category_name'],
                    $msc['parent_category'],
                    (int)$msc['id'],
                    $msc['parent_category_status'] ?: 'Active',
                    $localCatId
                ]);
            }

            if ($editId > 0) {
                $stmt = $pdo->prepare("UPDATE items SET 
                    store_id = ?, category_id = ?, item_code = ?, item_name = ?, part_no = ?, description = ?,
                    unit_id = ?, rack_bin_no = ?, serial_required = ?, default_serial_no = ?,
                    warranty_applicable = ?, warranty_period = ?, qc_applicable = ?, is_asset = ?, reorder_level = ?
                    WHERE id = ?");
                $stmt->execute([
                    $store_id, $localCatId, $item_code, $item_name, $part_no ?: null, $description ?: null,
                    $unit_id, $rack_bin_no ?: null, $serial_required, $default_serial_no ?: null,
                    $warranty_applicable, $warranty_period ?: null, $qc_applicable, $is_asset, $reorder_level,
                    $editId
                ]);
                $msg = "Item '$item_name' ($item_code) updated successfully.";
            } else {
                $stmt = $pdo->prepare("INSERT INTO items 
                    (store_id, category_id, item_code, item_name, part_no, description, unit_id, rack_bin_no,
                     serial_required, default_serial_no, warranty_applicable, warranty_period, qc_applicable, is_asset, reorder_level, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
                $stmt->execute([
                    $store_id, $localCatId, $item_code, $item_name, $part_no ?: null, $description ?: null,
                    $unit_id, $rack_bin_no ?: null, $serial_required, $default_serial_no ?: null,
                    $warranty_applicable, $warranty_period ?: null, $qc_applicable, $is_asset, $reorder_level
                ]);
                $msg = "Item '$item_name' ($item_code) registered in {$_SESSION['db_name']}.";
            }
        }

        elseif ($action === 'toggle_status') {
            $itemId = (int)$_POST['item_id'];
            $pdo->prepare("UPDATE items SET status = IF(status=1, 0, 1) WHERE id = ?")->execute([$itemId]);
            $msg = "Item status updated.";
        }
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
}

// 3. Load Item for Editing
if (isset($_GET['edit']) && $canManage) {
    $eStmt = $pdo->prepare("
        SELECT i.*, c.parent_category, c.parent_category_id AS master_sub_cat_id
        FROM items i
        JOIN categories c ON i.category_id = c.id
        WHERE i.id = ?
    ");
    $eStmt->execute([(int)$_GET['edit']]);
    $editItem = $eStmt->fetch();
}

// 4. Dropdown Data & Catalog List
$stores = $pdo->query("SELECT * FROM stores WHERE status = 1 ORDER BY store_code ASC")->fetchAll();
$units  = $pdo->query("SELECT * FROM units WHERE status = 1 ORDER BY unit_name ASC")->fetchAll();

$items = $pdo->query("
    SELECT i.*,
           s.store_code,
           c.category_code, c.category_name, c.parent_category, c.status AS cat_status,
           u.symbol AS unit_symbol
    FROM items i
    JOIN stores s ON i.store_id = s.id
    JOIN categories c ON i.category_id = c.id
    JOIN units u ON i.unit_id = u.id
    ORDER BY i.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Item Master Management — <?= htmlspecialchars($_SESSION['office_title']) ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f4f6f8; }
        .card { background: #fff; border: 1px solid #ccc; padding: 20px; border-radius: 6px; margin-bottom: 22px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; }
        .full-width { grid-column: 1 / -1; }
        label { display: block; font-size: 13px; font-weight: bold; margin-bottom: 4px; color: #1b365d; }
        input[type="text"], input[type="number"], select, textarea {
            width: 100%; padding: 7px; border: 1px solid #bbb; border-radius: 4px; box-sizing: border-box; font-size: 13px;
        }
        textarea { resize: vertical; min-height: 60px; }
        .hint { font-size: 11px; color: #666; margin-top: 2px; }
        .checkbox-box { display: flex; align-items: center; gap: 8px; padding-top: 22px; }
        .checkbox-box input { width: auto; transform: scale(1.2); }
        .btn { padding: 9px 18px; background: #1b365d; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; margin-top: 12px; }
        .btn-sm { padding: 3px 8px; font-size: 11px; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; background: #fff; font-size: 12.5px; }
        th, td { border: 1px solid #ccc; padding: 7px; text-align: left; }
        th { background: #e9ecef; }
        .hidden { display: none; }
        .badge-asset { background: #005f73; color: #fff; padding: 2px 6px; border-radius: 3px; font-size: 11px; }
        .low-stock { color: #ae2012; font-weight: bold; }
    </style>
</head>
<body>

<?php include 'includes/navbar.php'; ?>

<h2>Item Master Management — <?= htmlspecialchars($_SESSION['office_title']) ?> (<code><?= htmlspecialchars($_SESSION['db_name']) ?></code>)</h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
<?php if ($error): ?><p style="color:red; font-weight:bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

<?php if ($canManage): ?>
<div class="card">
    <h3 style="margin-top:0;"><?= $editItem ? 'Edit Item: ' . htmlspecialchars($editItem['item_code']) : 'Adding New Item' ?></h3>
    <form method="POST">
        <input type="hidden" name="action" value="save_item">
        <input type="hidden" name="edit_id" value="<?= $editItem['id'] ?? 0 ?>">

        <div class="grid">
            <div>
                <label>Designated Store*:</label>
                <select name="store_id" required>
                    <option value="">-- Select Store --</option>
                    <?php foreach ($stores as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= ($editItem && (int)$editItem['store_id'] === (int)$s['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($s['store_code'] . ' - ' . $s['store_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label>Category Name* (Master Parent Category):</label>
                <select id="parent_category_select" name="parent_category" required>
                    <option value="">-- Select Category --</option>
                    <?php foreach ($parentCategories as $pName => $pStatus): ?>
                        <?php if ($pStatus !== 'Active' && (!$editItem || $editItem['parent_category'] !== $pName)) continue; ?>
                        <option value="<?= htmlspecialchars($pName) ?>" <?= ($editItem && $editItem['parent_category'] === $pName) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label>Sub-Category Name* (Code - Name):</label>
                <select id="sub_category_select" name="sub_category_id" required>
                    <option value="">-- Select Category First --</option>
                </select>
                <div class="hint">Auto-syncs into factory <code>categories</code> table on save.</div>
            </div>

            <div>
                <label>Item Code*:</label>
                <input type="text" name="item_code" placeholder="e.g. BRG-6205-ZZ" value="<?= htmlspecialchars($editItem['item_code'] ?? '') ?>" required>
            </div>

            <div>
                <label>Item Name*:</label>
                <input type="text" name="item_name" placeholder="e.g. Ball Bearing 6205-ZZ" value="<?= htmlspecialchars($editItem['item_name'] ?? '') ?>" required>
            </div>

            <div>
                <label>Part No:</label>
                <input type="text" name="part_no" placeholder="Manufacturer Part No" value="<?= htmlspecialchars($editItem['part_no'] ?? '') ?>">
            </div>

            <div>
                <label>Measuring Unit*:</label>
                <select name="unit_id" required>
                    <option value="">-- Select Unit --</option>
                    <?php foreach ($units as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= ($editItem && (int)$editItem['unit_id'] === (int)$u['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($u['unit_name'] . ' (' . $u['symbol'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label>Rack / Bin No:</label>
                <input type="text" name="rack_bin_no" placeholder="e.g. R-02 / B-14" value="<?= htmlspecialchars($editItem['rack_bin_no'] ?? '') ?>">
            </div>

            <div>
                <label>Reorder Level (Low-Stock Alert Qty):</label>
                <input type="number" step="0.001" name="reorder_level" placeholder="e.g. 5" value="<?= htmlspecialchars($editItem['reorder_level'] ?? '') ?>">
                <div class="hint">Alert triggers when stock falls to or below this number.</div>
            </div>

            <div class="full-width">
                <label>Item Description / Specification:</label>
                <textarea name="description" placeholder="Enter technical specs, size, grade, model, or material details..."><?= htmlspecialchars($editItem['description'] ?? '') ?></textarea>
            </div>

            <div>
                <label>Serial Number Required?</label>
                <select id="serial_required" name="serial_required">
                    <option value="No" <?= (!$editItem || $editItem['serial_required'] === 'No') ? 'selected' : '' ?>>No</option>
                    <option value="Yes" <?= ($editItem && $editItem['serial_required'] === 'Yes') ? 'selected' : '' ?>>Yes</option>
                </select>
            </div>

            <div id="serial_no_wrapper" class="<?= ($editItem && $editItem['serial_required'] === 'Yes') ? '' : 'hidden' ?>">
                <label>Enter Serial No (Optional Default/Opening):</label>
                <input type="text" name="default_serial_no" placeholder="e.g. SN-2026-001" value="<?= htmlspecialchars($editItem['default_serial_no'] ?? '') ?>">
            </div>

            <div>
                <label>Warranty Applicable?</label>
                <select id="warranty_applicable" name="warranty_applicable">
                    <option value="No" <?= (!$editItem || $editItem['warranty_applicable'] === 'No') ? 'selected' : '' ?>>No</option>
                    <option value="Yes" <?= ($editItem && $editItem['warranty_applicable'] === 'Yes') ? 'selected' : '' ?>>Yes</option>
                </select>
            </div>

            <div id="warranty_period_wrapper" class="<?= ($editItem && $editItem['warranty_applicable'] === 'Yes') ? '' : 'hidden' ?>">
                <label>Warranty Period:</label>
                <input type="text" name="warranty_period" placeholder="e.g. 12 Months / 2 Years" value="<?= htmlspecialchars($editItem['warranty_period'] ?? '') ?>">
            </div>

            <div>
                <label>QC Status Applicable?</label>
                <select name="qc_applicable">
                    <option value="Yes" <?= (!$editItem || $editItem['qc_applicable'] === 'Yes') ? 'selected' : '' ?>>Yes</option>
                    <option value="No" <?= ($editItem && $editItem['qc_applicable'] === 'No') ? 'selected' : '' ?>>No</option>
                </select>
            </div>

            <div class="checkbox-box">
                <input type="checkbox" id="is_asset" name="is_asset" value="1" <?= ($editItem && (int)$editItem['is_asset'] === 1) ? 'checked' : '' ?>>
                <label for="is_asset" style="margin:0; cursor:pointer;">Item is Fixed Asset</label>
            </div>
        </div>

        <button type="submit" class="btn"><?= $editItem ? 'Update Item' : 'Save Item' ?></button>
        <?php if ($editItem): ?>
            <a href="item_master.php" style="margin-left:12px;">Cancel Edit</a>
        <?php endif; ?>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h3 style="margin-top:0;">Registered Item Catalog (<?= count($items) ?> Items)</h3>
    <table>
        <tr>
            <th>Store</th>
            <th>Item Code</th>
            <th>Item Name / Spec</th>
            <th>Parent Category</th>
            <th>Sub-Category</th>
            <th>Unit</th>
            <th>Type</th>
            <th>Warranty</th>
            <th>QC</th>
            <th>Serial</th>
            <th>Stock</th>
            <th>Status</th>
            <?php if ($canManage): ?><th>Manage</th><?php endif; ?>
        </tr>
        <?php foreach ($items as $it): ?>
        <tr>
            <td><strong><?= htmlspecialchars($it['store_code']) ?></strong></td>
            <td><strong><?= htmlspecialchars($it['item_code']) ?></strong></td>
            <td>
                <?= htmlspecialchars($it['item_name']) ?>
                <?php if (!empty($it['part_no'])): ?><br><small>Part: <?= htmlspecialchars($it['part_no']) ?></small><?php endif; ?>
                <?php if (!empty($it['description'])): ?><br><small style="color:#555;"><?= htmlspecialchars(substr($it['description'], 0, 60)) ?></small><?php endif; ?>
            </td>
            <td><?= htmlspecialchars($it['parent_category']) ?></td>
            <td><?= htmlspecialchars($it['category_code'] . ' - ' . $it['category_name']) ?></td>
            <td><?= htmlspecialchars($it['unit_symbol']) ?></td>
            <td><?= $it['is_asset'] ? '<span class="badge-asset">ASSET</span>' : 'Consumable' ?></td>
            <td><?= $it['warranty_applicable'] . ($it['warranty_period'] ? " ({$it['warranty_period']})" : '') ?></td>
            <td><?= htmlspecialchars($it['qc_applicable']) ?></td>
            <td><?= $it['serial_required'] . ($it['default_serial_no'] ? "<br><small>{$it['default_serial_no']}</small>" : '') ?></td>
            <td class="<?= ($it['current_stock'] <= $it['reorder_level']) ? 'low-stock' : '' ?>">
                <?= $it['current_stock'] ?>
                <?php if ($it['current_stock'] <= $it['reorder_level']): ?><br><small>(Reorder &le; <?= $it['reorder_level'] ?>)</small><?php endif; ?>
            </td>
            <td style="color:<?= $it['status'] ? 'green' : 'red' ?>;"><strong><?= $it['status'] ? 'Active' : 'Inactive' ?></strong></td>
            <?php if ($canManage): ?>
            <td>
                <a href="item_master.php?edit=<?= $it['id'] ?>">Edit</a> |
                <form method="POST" style="display:inline;">
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="item_id" value="<?= $it['id'] ?>">
                    <button type="submit" class="btn-sm"><?= $it['status'] ? 'Disable' : 'Enable' ?></button>
                </form>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (!$items): ?>
            <tr><td colspan="13">No items registered yet.</td></tr>
        <?php endif; ?>
    </table>
</div>

<script>
const masterSubCats = <?= json_encode($masterSubCats, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const preSelectedParent = <?= json_encode($editItem['parent_category'] ?? '') ?>;
const preSelectedSubCatId = <?= json_encode((string)($editItem['master_sub_cat_id'] ?? '')) ?>;

const parentSelect = document.getElementById('parent_category_select');
const subCatSelect = document.getElementById('sub_category_select');
const serialSelect = document.getElementById('serial_required');
const serialWrap   = document.getElementById('serial_no_wrapper');
const warSelect    = document.getElementById('warranty_applicable');
const warWrap      = document.getElementById('warranty_period_wrapper');

function populateSubCategories(parentName, selectedId = '') {
    if (!subCatSelect) return;
    subCatSelect.innerHTML = '<option value="">-- Select Sub-Category --</option>';
    if (!parentName) return;

    masterSubCats.forEach(item => {
        if (item.parent_category === parentName) {
            const opt = document.createElement('option');
            opt.value = item.id;
            opt.textContent = item.category_code + ' - ' + item.category_name;
            if (selectedId && String(item.id) === String(selectedId)) {
                opt.selected = true;
            }
            subCatSelect.appendChild(opt);
        }
    });
}

if (parentSelect) {
    parentSelect.addEventListener('change', () => populateSubCategories(parentSelect.value));
    if (preSelectedParent) {
        populateSubCategories(preSelectedParent, preSelectedSubCatId);
    }
}

if (serialSelect && serialWrap) {
    serialSelect.addEventListener('change', () => {
        serialWrap.classList.toggle('hidden', serialSelect.value !== 'Yes');
    });
}

if (warSelect && warWrap) {
    warSelect.addEventListener('change', () => {
        warWrap.classList.toggle('hidden', warSelect.value !== 'Yes');
    });
}
</script>
</body>
</html>