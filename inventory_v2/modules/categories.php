<?php
// STEP 3: Item categories
require_once __DIR__ . '/../includes/access.php';
require_role('store_officer');
$pageTitle = 'Item Categories';
$pdo = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id', 0);
    $code = strtoupper(post('code'));
    $name = post('name');
    if ($code === '' || $name === '') $errors[] = 'Code and name are required.';
    if (!$errors) {
        try {
            if ($id) {
                $pdo->prepare('UPDATE item_categories SET code=?, name=? WHERE id=?')->execute([$code, $name, $id]);
                audit('update', 'item_categories', $id, "$code $name");
            } else {
                $pdo->prepare('INSERT INTO item_categories (code, name) VALUES (?,?)')->execute([$code, $name]);
                audit('create', 'item_categories', (int)$pdo->lastInsertId(), "$code $name");
            }
            flash('success', 'Category saved.');
            redirect('modules/categories.php');
        } catch (PDOException $ex) {
            $errors[] = ($ex->errorInfo[1] ?? 0) == 1062 ? 'This category code already exists.' : 'Database error: ' . $ex->getMessage();
        }
    }
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM item_categories WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$rows = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM items i WHERE i.category_id = c.id) AS item_count
                     FROM item_categories c ORDER BY c.name')->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Item Categories</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>

<div class="grid2">
<section class="panel">
    <table>
        <thead><tr><th>Code</th><th>Name</th><th class="r">Items</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= e($r['code']) ?></td><td><?= e($r['name']) ?></td>
                <td class="r"><?= (int)$r['item_count'] ?></td>
                <td><a href="?edit=<?= (int)$r['id'] ?>">Edit</a></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<section class="panel">
    <h3><?= $edit ? 'Edit Category' : 'Add Category' ?></h3>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <label>Code (e.g. SPARE)</label>
        <input type="text" name="code" maxlength="20" required value="<?= e($_POST['code'] ?? $edit['code'] ?? '') ?>">
        <label>Name</label>
        <input type="text" name="name" maxlength="100" required value="<?= e($_POST['name'] ?? $edit['name'] ?? '') ?>">
        <p><button type="submit">Save</button>
        <?php if ($edit): ?> <a href="categories.php" class="btn secondary">Cancel</a><?php endif; ?></p>
    </form>
</section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
