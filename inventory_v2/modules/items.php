<?php
// STEP 3: Item master (store_keeper can view; store_officer and above can add/edit)
require_once __DIR__ . '/../includes/access.php';
require_login();
$canEdit = has_role('store_officer');
$pageTitle = 'Items';
$pdo = db();
$errors = [];

$uomTypes = [
    'count'     => 'Count (pcs, set, box, ream)',
    'weight'    => 'Weight (kg, MT)',
    'volume'    => 'Volume (ltr, m3)',
    'bulk_tank' => 'Bulk / Tank (rock phosphate, acids)',
];
$cats = $pdo->query('SELECT * FROM item_categories ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canEdit) { http_response_code(403); die('Not allowed.'); }
    $id = (int)post('id', 0);

    $d = [
        'category_id'   => (int)post('category_id', 0),
        'code'          => strtoupper(post('code')),
        'name'          => post('name'),
        'specification' => post('specification') ?: null,
        'hs_code'       => post('hs_code') ?: null,
        'uom'           => post('uom'),
        'uom_type'      => post('uom_type'),
        'reorder_level' => post('reorder_level', '0'),
        'min_stock'     => post('min_stock', '0'),
        'max_stock'     => post('max_stock') === '' ? null : post('max_stock'),
        'is_batch_tracked'     => isset($_POST['is_batch_tracked']) ? 1 : 0,
        'is_expiry_tracked'    => isset($_POST['is_expiry_tracked']) ? 1 : 0,
        'is_returnable'        => isset($_POST['is_returnable']) ? 1 : 0,
        'is_bulk_raw_material' => isset($_POST['is_bulk_raw_material']) ? 1 : 0,
        'is_active'            => isset($_POST['is_active']) ? 1 : 0,
    ];
    if ($d['category_id'] <= 0 || $d['code'] === '' || $d['name'] === '' || $d['uom'] === '') $errors[] = 'Category, code, name and unit are required.';
    if (!isset($uomTypes[$d['uom_type']])) $errors[] = 'Please choose a unit type.';
    foreach (['reorder_level', 'min_stock', 'max_stock'] as $k) {
        if ($d[$k] !== null && (!is_numeric($d[$k]) || $d[$k] < 0)) $errors[] = ucfirst(str_replace('_', ' ', $k)) . ' must be a number (0 or more).';
    }
    // expiry tracking implies batch tracking
    if ($d['is_expiry_tracked']) $d['is_batch_tracked'] = 1;

    if (!$errors) {
        try {
            if ($id) {
                $sql = 'UPDATE items SET category_id=:category_id, code=:code, name=:name, specification=:specification,
                        hs_code=:hs_code, uom=:uom, uom_type=:uom_type, reorder_level=:reorder_level, min_stock=:min_stock,
                        max_stock=:max_stock, is_batch_tracked=:is_batch_tracked, is_expiry_tracked=:is_expiry_tracked,
                        is_returnable=:is_returnable, is_bulk_raw_material=:is_bulk_raw_material, is_active=:is_active
                        WHERE id=:id';
                $d['id'] = $id;
                $pdo->prepare($sql)->execute($d);
                audit('update', 'items', $id, $d['code'] . ' ' . $d['name']);
            } else {
                $sql = 'INSERT INTO items (category_id, code, name, specification, hs_code, uom, uom_type, reorder_level,
                        min_stock, max_stock, is_batch_tracked, is_expiry_tracked, is_returnable, is_bulk_raw_material, is_active)
                        VALUES (:category_id,:code,:name,:specification,:hs_code,:uom,:uom_type,:reorder_level,
                        :min_stock,:max_stock,:is_batch_tracked,:is_expiry_tracked,:is_returnable,:is_bulk_raw_material,:is_active)';
                $pdo->prepare($sql)->execute($d);
                audit('create', 'items', (int)$pdo->lastInsertId(), $d['code'] . ' ' . $d['name']);
            }
            flash('success', 'Item saved.');
            redirect('modules/items.php');
        } catch (PDOException $ex) {
            $errors[] = ($ex->errorInfo[1] ?? 0) == 1062 ? 'This item code already exists.' : 'Database error: ' . $ex->getMessage();
        }
    }
}

// ----- form mode -----
$edit = null;
if ($canEdit && (isset($_GET['edit']) || isset($_GET['new']))) {
    $edit = ['id'=>0,'category_id'=>'','code'=>'','name'=>'','specification'=>'','hs_code'=>'','uom'=>'','uom_type'=>'count',
             'reorder_level'=>0,'min_stock'=>0,'max_stock'=>'','is_batch_tracked'=>0,'is_expiry_tracked'=>0,
             'is_returnable'=>0,'is_bulk_raw_material'=>0,'is_active'=>1];
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM items WHERE id = ?');
        $st->execute([(int)$_GET['edit']]);
        $edit = $st->fetch() ?: $edit;
    }
    if ($errors) {
        $edit = array_merge($edit, $_POST);
        foreach (['is_batch_tracked','is_expiry_tracked','is_returnable','is_bulk_raw_material','is_active'] as $k)
            $edit[$k] = isset($_POST[$k]) ? 1 : 0;
    }
}

// ----- list mode -----
$q = trim($_GET['q'] ?? '');
$cat = (int)($_GET['cat'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 25;
$where = '(i.code LIKE :q1 OR i.name LIKE :q2)';
$p = [':q1' => "%$q%", ':q2' => "%$q%"];
if ($cat) { $where .= ' AND i.category_id = :cat'; $p[':cat'] = $cat; }

$st = $pdo->prepare("SELECT COUNT(*) FROM items i WHERE $where");
$st->execute($p);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT i.*, c.name AS category,
        (SELECT COALESCE(SUM(quantity),0) FROM item_stocks s WHERE s.item_id = i.id) AS stock
        FROM items i JOIN item_categories c ON c.id = i.category_id
        WHERE $where ORDER BY i.code LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p);
$rows = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Item Master</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>

<?php if ($edit): ?>
<section class="panel">
    <h3><?= $edit['id'] ? 'Edit Item' : 'Add Item' ?></h3>
    <form method="post" class="formgrid">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <div><label>Category *</label>
            <select name="category_id" required><option value="">-- select --</option>
            <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"<?= sel($edit['category_id'], $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Item Code * (unique)</label><input type="text" name="code" required value="<?= e($edit['code']) ?>"></div>
        <div class="full"><label>Item Name *</label><input type="text" name="name" required value="<?= e($edit['name']) ?>"></div>
        <div class="full"><label>Specification / Description</label><textarea name="specification" rows="2"><?= e($edit['specification']) ?></textarea></div>
        <div><label>Unit of Measure * (pcs, kg, ltr, MT ...)</label><input type="text" name="uom" required value="<?= e($edit['uom']) ?>"></div>
        <div><label>Unit Type *</label>
            <select name="uom_type"><?php foreach ($uomTypes as $k => $l): ?><option value="<?= e($k) ?>"<?= sel($edit['uom_type'], $k) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div><label>HS Code</label><input type="text" name="hs_code" value="<?= e($edit['hs_code']) ?>"></div>
        <div><label>Reorder Level</label><input type="number" step="0.001" min="0" name="reorder_level" value="<?= e($edit['reorder_level']) ?>"></div>
        <div><label>Minimum Stock</label><input type="number" step="0.001" min="0" name="min_stock" value="<?= e($edit['min_stock']) ?>"></div>
        <div><label>Maximum Stock</label><input type="number" step="0.001" min="0" name="max_stock" value="<?= e($edit['max_stock']) ?>"></div>
        <div class="full checks">
            <label><input type="checkbox" name="is_batch_tracked" value="1"<?= chk($edit['is_batch_tracked']) ?>> Batch tracked (catalyst, chemical, medicine)</label>
            <label><input type="checkbox" name="is_expiry_tracked" value="1"<?= chk($edit['is_expiry_tracked']) ?>> Has expiry date (medicine, chemical)</label>
            <label><input type="checkbox" name="is_returnable" value="1"<?= chk($edit['is_returnable']) ?>> Returnable (tools)</label>
            <label><input type="checkbox" name="is_bulk_raw_material" value="1"<?= chk($edit['is_bulk_raw_material']) ?>> Bulk raw material (rock phosphate / acids)</label>
            <label><input type="checkbox" name="is_active" value="1"<?= chk($edit['is_active']) ?>> Active</label>
        </div>
        <div class="full"><button type="submit">Save Item</button> <a class="btn secondary" href="items.php">Cancel</a></div>
    </form>
</section>
<?php endif; ?>

<section class="panel">
    <form method="get" class="inline">
        <input type="text" name="q" placeholder="Search code / name" value="<?= e($q) ?>">
        <select name="cat"><option value="0">All categories</option>
            <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"<?= sel($cat, $c['id']) ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
        <button>Filter</button>
        <?php if ($canEdit): ?><a class="btn" href="?new=1">+ Add Item</a><?php endif; ?>
    </form>
    <table>
        <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Unit</th><th class="r">Total Stock</th><th class="r">Reorder</th><th>Flags</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr class="<?= $r['is_active'] ? '' : 'inactive' ?>">
                <td><?= e($r['code']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['category']) ?></td>
                <td><?= e($r['uom']) ?></td>
                <td class="r <?= ($r['reorder_level'] > 0 && $r['stock'] <= $r['reorder_level']) ? 'danger-text' : '' ?>"><?= fmt_qty($r['stock']) ?></td>
                <td class="r"><?= fmt_qty($r['reorder_level']) ?></td>
                <td>
                    <?php if ($r['is_bulk_raw_material']) echo '<span class="tag">bulk</span>'; ?>
                    <?php if ($r['is_batch_tracked']) echo '<span class="tag">batch</span>'; ?>
                    <?php if ($r['is_expiry_tracked']) echo '<span class="tag">expiry</span>'; ?>
                    <?php if ($r['is_returnable']) echo '<span class="tag">returnable</span>'; ?>
                    <?php if (!$r['is_active']) echo '<span class="tag off">inactive</span>'; ?>
                </td>
                <td><?php if ($canEdit): ?><a href="?edit=<?= (int)$r['id'] ?>">Edit</a><?php endif; ?></td>
            </tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No items found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?= pager($total, $per, $page) ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
