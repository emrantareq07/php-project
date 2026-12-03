<?php
// STEP 4: Create a GRN (Goods Receipt Note). Status starts as "pending_inspection".
// Stock is NOT changed here - stock is added only after inspection/acceptance (grn_view.php).
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'New GRN';
$activeMenu = 'grn.php';
$pdo = db();
$errors = [];

$stores  = allowed_stores();
$vendors = $pdo->query('SELECT id, name FROM vendors WHERE is_active = 1 ORDER BY name')->fetchAll();
$items   = $pdo->query('SELECT id, code, name, uom, is_batch_tracked, is_expiry_tracked, is_bulk_raw_material
                        FROM items WHERE is_active = 1 ORDER BY name')->fetchAll();
$itemMap = [];
foreach ($items as $i) $itemMap[$i['id']] = $i;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $storeId  = (int)post('store_id', 0);
    $vendorId = (int)post('vendor_id', 0) ?: null;
    $date     = post('received_date');
    $challan  = post('challan_no') ?: null;
    $remarks  = post('remarks') ?: null;

    if (!can_use_store($storeId)) $errors[] = 'Please select a store you are allowed to use.';
    if (!$vendorId) $errors[] = 'Please select a vendor.';
    if (!$date || !strtotime($date)) $errors[] = 'Received date is required.';

    // collect rows
    $rows = [];
    foreach (($_POST['item_id'] ?? []) as $k => $itemId) {
        $itemId = (int)$itemId;
        if (!$itemId) continue;
        $qty   = $_POST['received_qty'][$k] ?? '';
        $price = $_POST['unit_price'][$k] ?? '0';
        $batch = trim($_POST['batch_no'][$k] ?? '');
        $exp   = trim($_POST['expiry_date'][$k] ?? '');
        $n = count($rows) + 1;
        if (!isset($itemMap[$itemId])) { $errors[] = "Row $n: unknown item."; continue; }
        $it = $itemMap[$itemId];
        if (!is_numeric($qty) || $qty <= 0) $errors[] = "Row $n ({$it['name']}): quantity must be greater than 0.";
        if (!is_numeric($price) || $price < 0) $errors[] = "Row $n ({$it['name']}): unit price is invalid.";
        if ($it['is_batch_tracked'] && $batch === '') $errors[] = "Row $n ({$it['name']}): batch number is required.";
        if ($it['is_expiry_tracked'] && (!$exp || !strtotime($exp))) $errors[] = "Row $n ({$it['name']}): expiry date is required.";
        elseif ($it['is_expiry_tracked'] && $exp < date('Y-m-d')) $errors[] = "Row $n ({$it['name']}): expiry date is already in the past - expired material cannot be received.";
        $rows[] = [$itemId, (float)$qty, (float)$price, $batch ?: null, ($it['is_expiry_tracked'] && $exp) ? $exp : null];
    }
    if (!$rows) $errors[] = 'Add at least one item.';

    if (!$errors) {
        $grnId = db_transaction(function ($pdo) use ($storeId, $vendorId, $date, $challan, $remarks, $rows) {
            $pdo->prepare('INSERT INTO grns (grn_number, vendor_id, store_id, received_date, challan_no, remarks, created_by)
                           VALUES (?,?,?,?,?,?,?)')
                ->execute([temp_number(), $vendorId, $storeId, $date, $challan, $remarks, current_user()['id']]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE grns SET grn_number = ? WHERE id = ?')->execute([doc_number('GRN', $id), $id]);

            $ins = $pdo->prepare('INSERT INTO grn_items (grn_id, item_id, received_qty, unit_price, batch_no, expiry_date)
                                  VALUES (?,?,?,?,?,?)');
            foreach ($rows as $r) $ins->execute([$id, $r[0], $r[1], $r[2], $r[3], $r[4]]);
            return $id;
        });
        audit('create', 'grns', $grnId, count($rows) . ' line(s)');
        flash('success', 'GRN created. It now waits for inspection.');
        redirect('modules/grn_view.php?id=' . $grnId);
    }
}

// rows to show in the form (re-fill after an error)
$formRows = [];
if ($_POST && !empty($_POST['item_id'])) {
    foreach ($_POST['item_id'] as $k => $v) {
        $formRows[] = ['item_id'=>$v, 'qty'=>$_POST['received_qty'][$k] ?? '', 'price'=>$_POST['unit_price'][$k] ?? '',
                       'batch'=>$_POST['batch_no'][$k] ?? '', 'exp'=>$_POST['expiry_date'][$k] ?? ''];
    }
}
if (!$formRows) $formRows[] = ['item_id'=>'','qty'=>'','price'=>'','batch'=>'','exp'=>''];

require __DIR__ . '/../includes/header.php';
?>
<h2>New GRN (Goods Receipt Note)</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<?php if (!$stores): ?><div class="alert alert-warning">No store is assigned to your account. Ask the administrator.</div><?php endif; ?>

<form method="post" class="panel">
    <?= csrf_field() ?>
    <div class="formgrid">
        <div><label>Store *</label>
            <select name="store_id" required>
                <?php if (count($stores) > 1): ?><option value="">-- select --</option><?php endif; ?>
                <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($_POST['store_id'] ?? '', $s['id']) ?>><?= e(store_label($s)) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Vendor *</label>
            <select name="vendor_id" required><option value="">-- select --</option>
            <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['id'] ?>"<?= sel($_POST['vendor_id'] ?? '', $v['id']) ?>><?= e($v['name']) ?></option><?php endforeach; ?></select></div>
        <div><label>Received Date *</label><input type="date" name="received_date" required value="<?= e($_POST['received_date'] ?? date('Y-m-d')) ?>"></div>
        <div><label>Challan / Invoice No.</label><input type="text" name="challan_no" value="<?= e($_POST['challan_no'] ?? '') ?>"></div>
        <div class="full"><label>Remarks</label><input type="text" name="remarks" value="<?= e($_POST['remarks'] ?? '') ?>"></div>
    </div>

    <h3>Items received</h3>
    <table id="rows">
        <thead><tr><th style="width:34%">Item</th><th>Received Qty</th><th>Unit Price</th><th>Batch No.</th><th>Expiry</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($formRows as $r): ?>
            <tr>
                <td><select name="item_id[]" class="item-sel"><option value="">-- select item --</option>
                    <?php foreach ($items as $i): ?><option value="<?= (int)$i['id'] ?>"<?= sel($r['item_id'], $i['id']) ?>><?= e($i['code'] . ' - ' . $i['name'] . ' (' . $i['uom'] . ')') ?></option><?php endforeach; ?>
                </select></td>
                <td><input type="number" step="0.001" min="0" name="received_qty[]" value="<?= e($r['qty']) ?>"></td>
                <td><input type="number" step="0.01" min="0" name="unit_price[]" value="<?= e($r['price']) ?>"></td>
                <td><input type="text" name="batch_no[]" value="<?= e($r['batch']) ?>" class="f-batch"></td>
                <td><input type="date" name="expiry_date[]" value="<?= e($r['exp']) ?>" class="f-exp"></td>
                <td><button type="button" class="btn secondary rm">&times;</button></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p><button type="button" class="btn secondary" id="add">+ Add row</button></p>
    <p class="muted">Batch and expiry boxes turn on automatically for items that need them. Stock is added after inspection.</p>
    <p><button type="submit">Save GRN</button> <a class="btn secondary" href="grn.php">Cancel</a></p>
</form>

<script>
// item flags: which items need batch / expiry
const FLAGS = <?= json_encode(array_map(fn($i) => ['b' => (int)$i['is_batch_tracked'], 'x' => (int)$i['is_expiry_tracked']], $itemMap)) ?>;
const tbody = document.querySelector('#rows tbody');

function refresh(tr) {
    const f = FLAGS[tr.querySelector('.item-sel').value] || {b: 0, x: 0};
    const batch = tr.querySelector('.f-batch'), exp = tr.querySelector('.f-exp');
    batch.disabled = !f.b; exp.disabled = !f.x;
    batch.placeholder = f.b ? 'required' : 'not needed';
    if (!f.b) batch.value = ''; if (!f.x) exp.value = '';
}
tbody.addEventListener('change', e => { if (e.target.classList.contains('item-sel')) refresh(e.target.closest('tr')); });
tbody.addEventListener('click', e => {
    if (e.target.classList.contains('rm') && tbody.rows.length > 1) e.target.closest('tr').remove();
});
document.getElementById('add').onclick = () => {
    const c = tbody.rows[0].cloneNode(true);
    c.querySelectorAll('input').forEach(i => i.value = '');
    c.querySelector('select').value = '';
    tbody.appendChild(c); refresh(c);
};
[...tbody.rows].forEach(refresh);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
