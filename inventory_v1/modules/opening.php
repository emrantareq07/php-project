<?php
// STEP 4: Opening balance - enter the stock you already have when you start using the software.
// Allowed only ONCE per item per store (later corrections go through physical verification / adjustment).
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_role('store_officer');
$pageTitle = 'Opening Balance';
$pdo = db();
$errors = [];

$stores = allowed_stores();
$items  = $pdo->query('SELECT id, code, name, uom, is_batch_tracked, is_expiry_tracked FROM items WHERE is_active = 1 ORDER BY name')->fetchAll();
$itemMap = [];
foreach ($items as $i) $itemMap[$i['id']] = $i;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $storeId = (int)post('store_id', 0);
    $itemId  = (int)post('item_id', 0);
    $qty     = post('quantity');
    $batch   = post('batch_no') ?: null;
    $exp     = post('expiry_date') ?: null;

    if (!can_use_store($storeId)) $errors[] = 'Select a store you are allowed to use.';
    if (!isset($itemMap[$itemId])) $errors[] = 'Select an item.';
    if (!is_numeric($qty) || $qty <= 0) $errors[] = 'Quantity must be greater than 0.';
    if (!$errors) {
        $it = $itemMap[$itemId];
        if ($it['is_batch_tracked'] && !$batch) $errors[] = 'Batch number is required for this item.';
        if ($it['is_expiry_tracked'] && !$exp) $errors[] = 'Expiry date is required for this item.';
        $chk = $pdo->prepare("SELECT COUNT(*) FROM stock_ledgers WHERE item_id = ? AND store_id = ? AND txn_type = 'OPENING'");
        $chk->execute([$itemId, $storeId]);
        if ($chk->fetchColumn() > 0 && !$it['is_batch_tracked']) $errors[] = 'Opening balance was already entered for this item in this store.';
    }
    if (!$errors) {
        try {
            $bal = db_transaction(fn() => stock_in('OPENING', $itemId, $storeId, (float)$qty, (int)current_user()['id'], [
                'ref_type' => 'opening', 'batch_no' => $batch, 'expiry_date' => $exp, 'remarks' => post('remarks') ?: 'Opening balance',
            ]));
            audit('opening', 'item_stocks', $itemId, "store $storeId qty $qty");
            flash('success', 'Opening balance saved. New balance: ' . fmt_qty($bal));
            redirect('modules/opening.php');
        } catch (StockException $ex) { $errors[] = $ex->getMessage(); }
    }
}

$recent = $pdo->query("SELECT l.created_at, l.quantity, l.batch_no, i.code, i.name, i.uom, s.code AS store
                       FROM stock_ledgers l JOIN items i ON i.id=l.item_id JOIN stores s ON s.id=l.store_id
                       WHERE l.txn_type='OPENING' ORDER BY l.id DESC LIMIT 10")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Opening Balance</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<div class="alert alert-warning">Use this only at go-live, to enter stock already on the shelf. Normal receipts must go through GRN.</div>
<section class="panel">
    <form method="post" class="formgrid">
        <?= csrf_field() ?>
        <div><label>Store *</label><select name="store_id" required><option value="">-- select --</option>
            <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($_POST['store_id'] ?? '', $s['id']) ?>><?= e(store_label($s)) ?></option><?php endforeach; ?></select></div>
        <div><label>Item *</label><select name="item_id" required><option value="">-- select --</option>
            <?php foreach ($items as $i): ?><option value="<?= (int)$i['id'] ?>"<?= sel($_POST['item_id'] ?? '', $i['id']) ?>><?= e($i['code'] . ' - ' . $i['name'] . ' (' . $i['uom'] . ')') ?></option><?php endforeach; ?></select></div>
        <div><label>Quantity *</label><input type="number" step="0.001" min="0" name="quantity" required value="<?= e($_POST['quantity'] ?? '') ?>"></div>
        <div><label>Batch No. (if item is batch tracked)</label><input type="text" name="batch_no" value="<?= e($_POST['batch_no'] ?? '') ?>"></div>
        <div><label>Expiry Date (if item has expiry)</label><input type="date" name="expiry_date" value="<?= e($_POST['expiry_date'] ?? '') ?>"></div>
        <div><label>Remarks</label><input type="text" name="remarks" value="<?= e($_POST['remarks'] ?? '') ?>"></div>
        <div class="full"><button type="submit">Save Opening Balance</button></div>
    </form>
</section>
<section class="panel"><h3>Recent opening entries</h3>
    <table><thead><tr><th>Date</th><th>Store</th><th>Item</th><th>Batch</th><th class="r">Qty</th></tr></thead><tbody>
    <?php foreach ($recent as $r): ?><tr><td><?= e(date('d-M-Y H:i', strtotime($r['created_at']))) ?></td><td><?= e($r['store']) ?></td>
        <td><?= e($r['code'] . ' - ' . $r['name']) ?></td><td><?= e($r['batch_no'] ?: '-') ?></td><td class="r"><?= fmt_qty($r['quantity']) ?> <?= e($r['uom']) ?></td></tr>
    <?php endforeach; if (!$recent): ?><tr><td colspan="5" class="muted">Nothing entered yet.</td></tr><?php endif; ?></tbody></table>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
