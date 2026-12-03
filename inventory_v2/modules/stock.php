<?php
// STEP 4: Stock position - current balance of every item in a chosen store
require_once __DIR__ . '/../includes/access.php';
require_login();
$pageTitle = 'Stock Position';
$pdo = db();

$stores = allowed_stores();
$storeId = (int)($_GET['store'] ?? ($stores[0]['id'] ?? 0));
if (!can_use_store($storeId)) $storeId = (int)($stores[0]['id'] ?? 0);
$q = trim($_GET['q'] ?? '');
$onlyLow = isset($_GET['low']);

$rows = [];
if ($storeId) {
    $sql = 'SELECT i.code, i.name, i.uom, i.reorder_level, i.is_bulk_raw_material, c.name AS category, st.quantity, st.updated_at
            FROM item_stocks st JOIN items i ON i.id = st.item_id JOIN item_categories c ON c.id = i.category_id
            WHERE st.store_id = :s AND (i.code LIKE :q1 OR i.name LIKE :q2)';
    if ($onlyLow) $sql .= ' AND i.reorder_level > 0 AND st.quantity <= i.reorder_level';
    $st = $pdo->prepare($sql . ' ORDER BY i.name');
    $st->execute([':s' => $storeId, ':q1' => "%$q%", ':q2' => "%$q%"]);
    $rows = $st->fetchAll();
}

require __DIR__ . '/../includes/header.php';
?>
<h2>Stock Position</h2>
<section class="panel">
    <form method="get" class="inline">
        <select name="store"><?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($storeId, $s['id']) ?>><?= e(store_label($s)) ?></option><?php endforeach; ?></select>
        <input type="text" name="q" placeholder="Search item" value="<?= e($q) ?>">
        <label class="plain"><input type="checkbox" name="low" value="1"<?= chk($onlyLow) ?>> Low stock only</label>
        <button>Show</button>
    </form>
    <table>
        <thead><tr><th>Code</th><th>Item</th><th>Category</th><th class="r">Balance</th><th class="r">Reorder Level</th><th>Status</th><th>Updated</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r):
            $low = $r['reorder_level'] > 0 && $r['quantity'] <= $r['reorder_level']; ?>
            <tr>
                <td><?= e($r['code']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['category']) ?></td>
                <td class="r <?= $low ? 'danger-text' : '' ?>"><?= fmt_qty($r['quantity']) ?> <?= e($r['uom']) ?></td>
                <td class="r"><?= fmt_qty($r['reorder_level']) ?></td>
                <td><?= $low ? '<span class="tag off">LOW</span>' : '<span class="tag">OK</span>' ?></td>
                <td><?= e(date('d-M-Y H:i', strtotime($r['updated_at']))) ?></td>
            </tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">No stock recorded in this store yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
