<?php
// STEP 5: Raise a new indent. Stock is NOT touched here.
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'New Indent';
$activeMenu = 'indents.php';
$pdo = db();
$errors = [];

$stores = allowed_stores();
$items = $pdo->query('SELECT id, code, name, uom FROM items WHERE is_active = 1 ORDER BY name')->fetchAll();
$itemMap = [];
foreach ($items as $i) $itemMap[$i['id']] = $i;

// current balances, so the form can show "available" next to each item
$avail = [];
if ($stores) {
    $in = implode(',', array_map('intval', array_column($stores, 'id')));
    foreach ($pdo->query("SELECT store_id, item_id, quantity FROM item_stocks WHERE store_id IN ($in)") as $r) {
        $avail[$r['store_id']][$r['item_id']] = (float)$r['quantity'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $storeId = (int)post('store_id', 0);
    $dept = post('department');
    $remarks = post('remarks') ?: null;
    if (!can_use_store($storeId)) $errors[] = 'Please select a store you are allowed to use.';
    if ($dept === '') $errors[] = 'Department / section is required.';

    $rows = []; $seen = [];
    foreach (($_POST['item_id'] ?? []) as $k => $itemId) {
        $itemId = (int)$itemId;
        if (!$itemId) continue;
        $qty = $_POST['qty'][$k] ?? '';
        $n = count($rows) + 1;
        if (!isset($itemMap[$itemId])) { $errors[] = "Row $n: unknown item."; continue; }
        if (isset($seen[$itemId])) { $errors[] = "Row $n: {$itemMap[$itemId]['name']} is listed twice."; continue; }
        $seen[$itemId] = true;
        if (!is_numeric($qty) || $qty <= 0) $errors[] = "Row $n ({$itemMap[$itemId]['name']}): quantity must be greater than 0.";
        $rows[] = [$itemId, (float)$qty];
    }
    if (!$rows) $errors[] = 'Add at least one item.';

    if (!$errors) {
        $id = db_transaction(function ($pdo) use ($storeId, $dept, $remarks, $rows) {
            $pdo->prepare('INSERT INTO indents (indent_number, store_id, department, requested_by, remarks) VALUES (?,?,?,?,?)')
                ->execute([temp_number(), $storeId, $dept, current_user()['id'], $remarks]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE indents SET indent_number = ? WHERE id = ?')->execute([doc_number('IND', $id), $id]);
            $ins = $pdo->prepare('INSERT INTO indent_items (indent_id, item_id, requested_qty) VALUES (?,?,?)');
            foreach ($rows as $r) $ins->execute([$id, $r[0], $r[1]]);
            return $id;
        });
        audit('create', 'indents', $id, count($rows) . ' line(s) for ' . $dept);
        flash('success', 'Indent submitted. It now waits for approval.');
        redirect('modules/indent_view.php?id=' . $id);
    }
}

$formRows = [];
if ($_POST && !empty($_POST['item_id'])) {
    foreach ($_POST['item_id'] as $k => $v) $formRows[] = ['item_id' => $v, 'qty' => $_POST['qty'][$k] ?? ''];
}
if (!$formRows) $formRows[] = ['item_id' => '', 'qty' => ''];

require __DIR__ . '/../includes/header.php';
?>
<h2>New Indent</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<?php if (!$stores): ?><div class="alert alert-warning">No store is assigned to your account. Ask the administrator.</div><?php endif; ?>

<form method="post" class="panel">
    <?= csrf_field() ?>
    <div class="formgrid">
        <div><label>Issue from Store *</label>
            <select name="store_id" id="store" required>
                <?php if (count($stores) > 1): ?><option value="">-- select --</option><?php endif; ?>
                <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($_POST['store_id'] ?? '', $s['id']) ?>><?= e(store_label($s)) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Requesting Department / Section *</label><input type="text" name="department" required value="<?= e($_POST['department'] ?? '') ?>" placeholder="e.g. Production, Mechanical Maintenance"></div>
        <div class="full"><label>Purpose / Remarks</label><input type="text" name="remarks" value="<?= e($_POST['remarks'] ?? '') ?>"></div>
    </div>

    <h3>Items required</h3>
    <table id="rows">
        <thead><tr><th style="width:50%">Item</th><th>Quantity</th><th>Available in store</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($formRows as $r): ?>
            <tr>
                <td><select name="item_id[]" class="item-sel"><option value="">-- select item --</option>
                    <?php foreach ($items as $i): ?><option value="<?= (int)$i['id'] ?>" data-uom="<?= e($i['uom']) ?>"<?= sel($r['item_id'], $i['id']) ?>><?= e($i['code'] . ' - ' . $i['name'] . ' (' . $i['uom'] . ')') ?></option><?php endforeach; ?>
                </select></td>
                <td><input type="number" step="0.001" min="0" name="qty[]" value="<?= e($r['qty']) ?>"></td>
                <td class="avail muted">-</td>
                <td><button type="button" class="btn secondary rm">&times;</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p><button type="button" class="btn secondary" id="add">+ Add row</button></p>
    <p><button type="submit">Submit Indent</button> <a class="btn secondary" href="indents.php">Cancel</a></p>
</form>

<script>
const AVAIL = <?= json_encode($avail, JSON_FORCE_OBJECT) ?>;
const tbody = document.querySelector('#rows tbody'), storeSel = document.getElementById('store');
function refresh(tr) {
    const opt = tr.querySelector('.item-sel').selectedOptions[0], cell = tr.querySelector('.avail');
    if (!opt || !opt.value) { cell.textContent = '-'; return; }
    const q = (AVAIL[storeSel.value] || {})[opt.value] || 0;
    cell.textContent = q + ' ' + (opt.dataset.uom || '');
    cell.className = 'avail ' + (q > 0 ? '' : 'danger-text');
}
function refreshAll() { [...tbody.rows].forEach(refresh); }
tbody.addEventListener('change', e => { if (e.target.classList.contains('item-sel')) refresh(e.target.closest('tr')); });
tbody.addEventListener('click', e => { if (e.target.classList.contains('rm') && tbody.rows.length > 1) e.target.closest('tr').remove(); });
storeSel.addEventListener('change', refreshAll);
document.getElementById('add').onclick = () => {
    const c = tbody.rows[0].cloneNode(true);
    c.querySelectorAll('input').forEach(i => i.value = ''); c.querySelector('select').value = '';
    tbody.appendChild(c); refresh(c);
};
refreshAll();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
