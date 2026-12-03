<?php
// STEP 7: Create a stock transfer request (stock is NOT moved until it is dispatched)
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'New Transfer';
$activeMenu = 'transfers.php';
$pdo = db();
$errors = [];

$stores = allowed_stores();                      // source stores
// destination stores: managers/admins any store; everyone else only stores of their own factory
$dest = $pdo->query('SELECT s.*, f.code AS factory_code FROM stores s JOIN factories f ON f.id = s.factory_id WHERE s.is_active = 1 ORDER BY f.code, s.code')->fetchAll();
if (!has_role('manager')) {
    $myFactories = array_unique(array_column($stores, 'factory_id'));
    $dest = array_values(array_filter($dest, fn($s) => in_array($s['factory_id'], $myFactories)));
}
$items = $pdo->query('SELECT id, code, name, uom FROM items WHERE is_active = 1 ORDER BY name')->fetchAll();
$itemMap = [];
foreach ($items as $i) $itemMap[$i['id']] = $i;
$avail = [];
if ($stores) {
    $in = implode(',', array_map('intval', array_column($stores, 'id')));
    foreach ($pdo->query("SELECT store_id, item_id, quantity FROM item_stocks WHERE store_id IN ($in)") as $r) $avail[$r['store_id']][$r['item_id']] = (float)$r['quantity'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $from = (int)post('from_store_id', 0); $to = (int)post('to_store_id', 0);
    $remarks = post('remarks') ?: null;
    if (!can_use_store($from)) $errors[] = 'Select a source store you are allowed to use.';
    $destIds = array_map('intval', array_column($dest, 'id'));
    if (!in_array($to, $destIds, true)) $errors[] = 'Select a valid destination store.';
    if ($from && $from === $to) $errors[] = 'Source and destination store must be different.';

    $rows = []; $seen = [];
    foreach (($_POST['item_id'] ?? []) as $k => $itemId) {
        $itemId = (int)$itemId; if (!$itemId) continue;
        $qty = $_POST['qty'][$k] ?? ''; $n = count($rows) + 1;
        if (!isset($itemMap[$itemId])) { $errors[] = "Row $n: unknown item."; continue; }
        if (isset($seen[$itemId])) { $errors[] = "Row $n: {$itemMap[$itemId]['name']} is listed twice."; continue; }
        $seen[$itemId] = true;
        if (!is_numeric($qty) || $qty <= 0) $errors[] = "Row $n ({$itemMap[$itemId]['name']}): quantity must be greater than 0.";
        $rows[] = [$itemId, (float)$qty];
    }
    if (!$rows) $errors[] = 'Add at least one item.';

    if (!$errors) {
        $id = db_transaction(function ($pdo) use ($from, $to, $remarks, $rows) {
            $pdo->prepare('INSERT INTO stock_transfers (transfer_number, from_store_id, to_store_id, remarks, created_by) VALUES (?,?,?,?,?)')
                ->execute([temp_number(), $from, $to, $remarks, current_user()['id']]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE stock_transfers SET transfer_number = ? WHERE id = ?')->execute([doc_number('TRF', $id), $id]);
            $ins = $pdo->prepare('INSERT INTO stock_transfer_items (transfer_id, item_id, quantity) VALUES (?,?,?)');
            foreach ($rows as $r) $ins->execute([$id, $r[0], $r[1]]);
            return $id;
        });
        audit('create', 'stock_transfers', $id, count($rows) . ' line(s)');
        flash('success', 'Transfer created. A Store Officer must dispatch it.');
        redirect('modules/transfer_view.php?id=' . $id);
    }
}
$formRows = [];
if ($_POST && !empty($_POST['item_id'])) foreach ($_POST['item_id'] as $k => $v) $formRows[] = ['item_id' => $v, 'qty' => $_POST['qty'][$k] ?? ''];
if (!$formRows) $formRows[] = ['item_id' => '', 'qty' => ''];

require __DIR__ . '/../includes/header.php';
?>
<h2>New Stock Transfer</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" class="panel">
    <?= csrf_field() ?>
    <div class="formgrid">
        <div><label>From Store *</label><select name="from_store_id" id="store" required>
            <?php if (count($stores) > 1): ?><option value="">-- select --</option><?php endif; ?>
            <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($_POST['from_store_id'] ?? '', $s['id']) ?>><?= e(store_label($s)) ?></option><?php endforeach; ?></select></div>
        <div><label>To Store *</label><select name="to_store_id" required><option value="">-- select --</option>
            <?php foreach ($dest as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($_POST['to_store_id'] ?? '', $s['id']) ?>><?= e($s['factory_code'] . ' / ' . $s['code'] . ' - ' . $s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="full"><label>Remarks</label><input type="text" name="remarks" value="<?= e($_POST['remarks'] ?? '') ?>"></div>
    </div>
    <h3>Items to transfer</h3>
    <table id="rows"><thead><tr><th style="width:50%">Item</th><th>Quantity</th><th>Available in source</th><th></th></tr></thead><tbody>
    <?php foreach ($formRows as $r): ?>
        <tr><td><select name="item_id[]" class="item-sel"><option value="">-- select item --</option>
            <?php foreach ($items as $i): ?><option value="<?= (int)$i['id'] ?>" data-uom="<?= e($i['uom']) ?>"<?= sel($r['item_id'], $i['id']) ?>><?= e($i['code'] . ' - ' . $i['name'] . ' (' . $i['uom'] . ')') ?></option><?php endforeach; ?></select></td>
            <td><input type="number" step="0.001" min="0" name="qty[]" value="<?= e($r['qty']) ?>"></td>
            <td class="avail muted">-</td><td><button type="button" class="btn secondary rm">&times;</button></td></tr>
    <?php endforeach; ?></tbody></table>
    <p><button type="button" class="btn secondary" id="add">+ Add row</button></p>
    <p class="muted">Stock leaves the source store only when a Store Officer dispatches the transfer, and enters the destination only when it is received there.</p>
    <p><button type="submit">Create Transfer</button> <a class="btn secondary" href="transfers.php">Cancel</a></p>
</form>
<script>
const AVAIL = <?= json_encode($avail, JSON_FORCE_OBJECT) ?>;
const tbody = document.querySelector('#rows tbody'), storeSel = document.getElementById('store');
function refresh(tr) { const o = tr.querySelector('.item-sel').selectedOptions[0], c = tr.querySelector('.avail');
    if (!o || !o.value) { c.textContent = '-'; return; }
    const q = (AVAIL[storeSel.value] || {})[o.value] || 0; c.textContent = q + ' ' + (o.dataset.uom || ''); c.className = 'avail ' + (q > 0 ? '' : 'danger-text'); }
tbody.addEventListener('change', e => { if (e.target.classList.contains('item-sel')) refresh(e.target.closest('tr')); });
tbody.addEventListener('click', e => { if (e.target.classList.contains('rm') && tbody.rows.length > 1) e.target.closest('tr').remove(); });
storeSel.addEventListener('change', () => [...tbody.rows].forEach(refresh));
document.getElementById('add').onclick = () => { const c = tbody.rows[0].cloneNode(true); c.querySelectorAll('input').forEach(i => i.value = ''); c.querySelector('select').value = ''; tbody.appendChild(c); refresh(c); };
[...tbody.rows].forEach(refresh);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
