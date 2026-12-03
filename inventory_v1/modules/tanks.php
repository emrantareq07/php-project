<?php
// STEP 7: Tank master (acid tanks etc.) - manager and above
require_once __DIR__ . '/../includes/access.php';
require_role('manager');
$pageTitle = 'Tanks';
$pdo = db();
$errors = [];

$stores = $pdo->query('SELECT s.id, s.code, s.name, f.code AS fc FROM stores s JOIN factories f ON f.id = s.factory_id
                       WHERE s.is_active = 1 ORDER BY f.code, s.code')->fetchAll();
$items = $pdo->query('SELECT id, code, name, uom FROM items WHERE is_active = 1 AND is_bulk_raw_material = 1 ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id', 0);
    $storeId = (int)post('store_id', 0); $itemId = (int)post('item_id', 0);
    $name = post('tank_name'); $cap = post('capacity'); $active = isset($_POST['is_active']) ? 1 : 0;
    if (!$storeId || !$itemId || $name === '') $errors[] = 'Store, item and tank name are required.';
    if (!is_numeric($cap) || $cap <= 0) $errors[] = 'Capacity must be greater than 0.';
    if ($itemId) {
        $c = $pdo->prepare('SELECT COUNT(*) FROM items WHERE id = ? AND is_bulk_raw_material = 1'); $c->execute([$itemId]);
        if (!$c->fetchColumn()) $errors[] = 'Only bulk raw materials can be stored in tanks.';
    }
    if (!$errors) {
        try {
            if ($id) {
                $pdo->prepare('UPDATE tank_stocks SET store_id=?, item_id=?, tank_name=?, capacity=?, is_active=? WHERE id=?')
                    ->execute([$storeId, $itemId, $name, $cap, $active, $id]);
                audit('update', 'tank_stocks', $id, $name);
            } else {
                $pdo->prepare('INSERT INTO tank_stocks (store_id, item_id, tank_name, capacity, is_active) VALUES (?,?,?,?,?)')
                    ->execute([$storeId, $itemId, $name, $cap, $active]);
                audit('create', 'tank_stocks', (int)$pdo->lastInsertId(), $name);
            }
            flash('success', 'Tank saved.');
            redirect('modules/tanks.php');
        } catch (PDOException $ex) {
            $errors[] = ($ex->errorInfo[1] ?? 0) == 1062 ? 'A tank with this name already exists in that store.' : 'Database error: ' . $ex->getMessage();
        }
    }
}

$edit = null;
if (isset($_GET['edit']) || isset($_GET['new'])) {
    $edit = ['id'=>0,'store_id'=>'','item_id'=>'','tank_name'=>'','capacity'=>'','is_active'=>1];
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM tank_stocks WHERE id = ?'); $st->execute([(int)$_GET['edit']]);
        $edit = $st->fetch() ?: $edit;
    }
    if ($errors) $edit = array_merge($edit, $_POST, ['is_active' => isset($_POST['is_active']) ? 1 : 0]);
}
$rows = $pdo->query('SELECT t.*, i.name AS item, i.uom, s.code AS store_code, f.code AS factory
                     FROM tank_stocks t JOIN items i ON i.id = t.item_id JOIN stores s ON s.id = t.store_id JOIN factories f ON f.id = s.factory_id
                     ORDER BY f.code, s.code, t.tank_name')->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Tanks (bulk liquid storage)</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<?php if ($edit): ?>
<section class="panel">
    <h3><?= $edit['id'] ? 'Edit Tank' : 'Add Tank' ?></h3>
    <form method="post" class="formgrid">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <div><label>Store *</label><select name="store_id" required><option value="">-- select --</option>
            <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($edit['store_id'], $s['id']) ?>><?= e($s['fc'] . ' / ' . $s['code'] . ' - ' . $s['name']) ?></option><?php endforeach; ?></select></div>
        <div><label>Material *</label><select name="item_id" required><option value="">-- select --</option>
            <?php foreach ($items as $i): ?><option value="<?= (int)$i['id'] ?>"<?= sel($edit['item_id'], $i['id']) ?>><?= e($i['code'] . ' - ' . $i['name']) ?></option><?php endforeach; ?></select></div>
        <div><label>Tank name / number *</label><input type="text" name="tank_name" required value="<?= e($edit['tank_name']) ?>"></div>
        <div><label>Capacity * (in the item's unit, e.g. MT)</label><input type="number" step="0.001" min="0" name="capacity" required value="<?= e($edit['capacity']) ?>"></div>
        <div><label><input type="checkbox" name="is_active" value="1"<?= chk($edit['is_active']) ?>> Active</label></div>
        <div class="full"><button type="submit">Save Tank</button> <a class="btn secondary" href="tanks.php">Cancel</a></div>
    </form>
</section>
<?php endif; ?>
<section class="panel">
    <p><a class="btn" href="?new=1">+ Add Tank</a> <span class="muted">Only items marked "Bulk raw material" in the Item Master can be stored in tanks.</span></p>
    <table>
        <thead><tr><th>Store</th><th>Tank</th><th>Material</th><th class="r">Capacity</th><th class="r">Last dip level</th><th>Last dip</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= e($r['factory'] . ' / ' . $r['store_code']) ?></td><td><?= e($r['tank_name']) ?></td><td><?= e($r['item']) ?></td>
                <td class="r"><?= fmt_qty($r['capacity']) ?> <?= e($r['uom']) ?></td><td class="r"><?= fmt_qty($r['current_level']) ?></td>
                <td><?= $r['last_dip_date'] ? e(date('d-M-Y', strtotime($r['last_dip_date']))) : '<span class="muted">never</span>' ?></td>
                <td><?= $r['is_active'] ? 'Active' : '<span class="muted">Inactive</span>' ?></td>
                <td><a href="?edit=<?= (int)$r['id'] ?>">Edit</a></td></tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No tanks defined yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
