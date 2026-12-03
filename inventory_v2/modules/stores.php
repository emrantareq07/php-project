<?php
// STEP 3: Stores / godowns (manager and above)
require_once __DIR__ . '/../includes/access.php';
require_role('manager');
$pageTitle = 'Stores';
$pdo = db();
$errors = [];

$types = [
    'spare_parts'=>'Spare Parts', 'chemical'=>'Chemical & Catalyst', 'raw_material'=>'Raw Material (Rock Phosphate / Acids)',
    'bag_packing'=>'Bag / Packing', 'finished_goods'=>'Finished Fertilizer', 'fuel_lubricant'=>'Fuel & Lubricant',
    'tools_tackles'=>'Tools & Tackles', 'general'=>'General (stationery / computer)', 'medical'=>'Medical', 'scrap'=>'Scrap / Condemned',
];
$factories = $pdo->query('SELECT * FROM factories ORDER BY code')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id', 0);
    $factoryId = (int)post('factory_id', 0);
    $code = strtoupper(post('code'));
    $name = post('name');
    $type = post('type');
    $active = isset($_POST['is_active']) ? 1 : 0;
    if (!$factoryId || $code === '' || $name === '' || !isset($types[$type])) $errors[] = 'Factory, code, name and type are required.';
    if (!$errors) {
        try {
            if ($id) {
                $pdo->prepare('UPDATE stores SET factory_id=?, code=?, name=?, type=?, is_active=? WHERE id=?')
                    ->execute([$factoryId, $code, $name, $type, $active, $id]);
                audit('update', 'stores', $id, "$code $name");
            } else {
                $pdo->prepare('INSERT INTO stores (factory_id, code, name, type, is_active) VALUES (?,?,?,?,?)')
                    ->execute([$factoryId, $code, $name, $type, $active]);
                audit('create', 'stores', (int)$pdo->lastInsertId(), "$code $name");
            }
            flash('success', 'Store saved.');
            redirect('modules/stores.php');
        } catch (PDOException $ex) {
            $errors[] = ($ex->errorInfo[1] ?? 0) == 1062 ? 'This store code already exists in that factory.' : 'Database error: ' . $ex->getMessage();
        }
    }
}

$edit = null;
if (isset($_GET['edit']) || isset($_GET['new'])) {
    $edit = ['id'=>0,'factory_id'=>'','code'=>'','name'=>'','type'=>'','is_active'=>1];
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM stores WHERE id = ?');
        $st->execute([(int)$_GET['edit']]);
        $edit = $st->fetch() ?: $edit;
    }
    if ($errors) $edit = array_merge($edit, $_POST, ['is_active' => isset($_POST['is_active']) ? 1 : 0]);
}

$rows = $pdo->query('SELECT s.*, f.code AS factory FROM stores s JOIN factories f ON f.id = s.factory_id
                     ORDER BY f.code, s.code')->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Stores / Godowns</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>

<?php if ($edit): ?>
<section class="panel">
    <h3><?= $edit['id'] ? 'Edit Store' : 'Add Store' ?></h3>
    <form method="post" class="formgrid">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <div><label>Factory *</label>
            <select name="factory_id" required><option value="">-- select --</option>
            <?php foreach ($factories as $f): ?><option value="<?= (int)$f['id'] ?>"<?= sel($edit['factory_id'], $f['id']) ?>><?= e($f['code']) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Store Code * (e.g. SP-02)</label><input type="text" name="code" required value="<?= e($edit['code']) ?>"></div>
        <div><label>Name *</label><input type="text" name="name" required value="<?= e($edit['name']) ?>"></div>
        <div><label>Type *</label>
            <select name="type" required><option value="">-- select --</option>
            <?php foreach ($types as $k => $label): ?><option value="<?= e($k) ?>"<?= sel($edit['type'], $k) ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></div>
        <div><label><input type="checkbox" name="is_active" value="1"<?= chk($edit['is_active']) ?>> Active</label></div>
        <div class="full"><button type="submit">Save</button> <a class="btn secondary" href="stores.php">Cancel</a></div>
    </form>
</section>
<?php endif; ?>

<section class="panel">
    <p><a class="btn" href="?new=1">+ Add Store</a></p>
    <table>
        <thead><tr><th>Factory</th><th>Code</th><th>Name</th><th>Type</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= e($r['factory']) ?></td><td><?= e($r['code']) ?></td><td><?= e($r['name']) ?></td>
                <td><?= e($types[$r['type']] ?? $r['type']) ?></td>
                <td><?= $r['is_active'] ? 'Active' : '<span class="muted">Inactive</span>' ?></td>
                <td><a href="?edit=<?= (int)$r['id'] ?>">Edit</a></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
