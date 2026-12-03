<?php
// STEP 7: Production consumption - bulk raw material used by the plant (no indent needed).
// Uses stock_out_fefo(), so the oldest batch is consumed first and stock can never go negative.
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'Production Use';
$pdo = db();
$me = current_user();
$errors = [];
$today = date('Y-m-d');

$stores = allowed_stores();
$ids = allowed_store_ids() ?: [0];
$idList = implode(',', $ids);
$items = $pdo->query('SELECT id, code, name, uom FROM items WHERE is_active = 1 AND is_bulk_raw_material = 1 ORDER BY name')->fetchAll();
$itemMap = [];
foreach ($items as $i) $itemMap[$i['id']] = $i;

$avail = [];
foreach ($pdo->query("SELECT store_id, item_id, quantity FROM item_stocks WHERE store_id IN ($idList)") as $r) $avail[$r['store_id']][$r['item_id']] = (float)$r['quantity'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $storeId = (int)post('store_id', 0); $itemId = (int)post('item_id', 0);
    $qty = post('quantity'); $date = post('consumption_date'); $shift = post('shift');
    $unit = post('plant_unit') ?: null; $remarks = post('remarks') ?: null;
    if (!can_use_store($storeId)) $errors[] = 'Select a store you can use.';
    if (!isset($itemMap[$itemId])) $errors[] = 'Select a bulk raw material.';
    if (!is_numeric($qty) || $qty <= 0) $errors[] = 'Quantity must be greater than 0.';
    if (!$date || !strtotime($date) || $date > $today) $errors[] = 'Date is invalid (it cannot be in the future).';
    if (!in_array($shift, ['A', 'B', 'C', 'General'], true)) $errors[] = 'Select a shift.';
    if (!$errors) {
        try {
            $parts = db_transaction(function ($pdo) use ($storeId, $itemId, $qty, $date, $shift, $unit, $remarks, $me) {
                $pdo->prepare('INSERT INTO production_issues (store_id, item_id, quantity, consumption_date, shift, plant_unit, remarks, created_by) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$storeId, $itemId, $qty, $date, $shift, $unit, $remarks, $me['id']]);
                $pid = (int)$pdo->lastInsertId();
                return stock_out_fefo('ISSUE_OUT', $itemId, $storeId, (float)$qty, (int)$me['id'], [
                    'ref_type' => 'production', 'ref_id' => $pid,
                    'remarks' => 'Production use ' . $date . ' shift ' . $shift . ($unit ? ' - ' . $unit : ''),
                ]);
            });
            audit('production_use', 'production_issues', null, "$qty of item $itemId from store $storeId");
            flash('success', 'Consumption recorded and stock reduced by ' . fmt_qty($qty) . ' ' . $itemMap[$itemId]['uom'] . '.');
            redirect('modules/consumption.php');
        } catch (StockException $ex) { $errors[] = $ex->getMessage(); }
    }
}

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-6 days')); $to = $_GET['to'] ?? $today;
$summary = $pdo->prepare("SELECT p.consumption_date, i.name, i.uom, s.code AS store_code, SUM(p.quantity) AS qty, COUNT(*) AS entries
        FROM production_issues p JOIN items i ON i.id = p.item_id JOIN stores s ON s.id = p.store_id
        WHERE p.store_id IN ($idList) AND p.consumption_date BETWEEN ? AND ?
        GROUP BY p.consumption_date, p.item_id, p.store_id ORDER BY p.consumption_date DESC, i.name");
$summary->execute([$from, $to]);
$summary = $summary->fetchAll();
$recent = $pdo->query("SELECT p.*, i.name, i.uom, s.code AS store_code, u.name AS who FROM production_issues p JOIN items i ON i.id = p.item_id
        JOIN stores s ON s.id = p.store_id JOIN users u ON u.id = p.created_by WHERE p.store_id IN ($idList) ORDER BY p.id DESC LIMIT 15")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Production Use (Raw Material Consumption)</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<section class="panel">
    <form method="post" class="formgrid">
        <?= csrf_field() ?>
        <div><label>Store *</label><select name="store_id" id="store" required>
            <?php if (count($stores) > 1): ?><option value="">-- select --</option><?php endif; ?>
            <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($_POST['store_id'] ?? '', $s['id']) ?>><?= e(store_label($s)) ?></option><?php endforeach; ?></select></div>
        <div><label>Material *</label><select name="item_id" id="item" required><option value="">-- select --</option>
            <?php foreach ($items as $i): ?><option value="<?= (int)$i['id'] ?>" data-uom="<?= e($i['uom']) ?>"<?= sel($_POST['item_id'] ?? '', $i['id']) ?>><?= e($i['code'] . ' - ' . $i['name']) ?></option><?php endforeach; ?></select>
            <small id="avail" class="muted"></small></div>
        <div><label>Quantity used * (MT)</label><input type="number" step="0.001" min="0" name="quantity" required value="<?= e($_POST['quantity'] ?? '') ?>"></div>
        <div><label>Date *</label><input type="date" name="consumption_date" max="<?= e($today) ?>" required value="<?= e($_POST['consumption_date'] ?? $today) ?>"></div>
        <div><label>Shift *</label><select name="shift"><?php foreach (['A', 'B', 'C', 'General'] as $sh): ?><option<?= sel($_POST['shift'] ?? 'General', $sh) ?>><?= e($sh) ?></option><?php endforeach; ?></select></div>
        <div><label>Plant / unit</label><input type="text" name="plant_unit" placeholder="e.g. TSP Plant, Reactor 2" value="<?= e($_POST['plant_unit'] ?? '') ?>"></div>
        <div class="full"><label>Remarks</label><input type="text" name="remarks" value="<?= e($_POST['remarks'] ?? '') ?>"></div>
        <div class="full"><button type="submit">Record Consumption</button></div>
    </form>
</section>

<div class="grid2">
<section class="panel"><h3>Daily consumption</h3>
    <form method="get" class="inline"><input type="date" name="from" value="<?= e($from) ?>"> to <input type="date" name="to" value="<?= e($to) ?>"><button>Show</button></form>
    <table><thead><tr><th>Date</th><th>Store</th><th>Material</th><th class="r">Quantity</th><th class="r">Entries</th></tr></thead><tbody>
    <?php foreach ($summary as $r): ?><tr><td><?= e(date('d-M-Y', strtotime($r['consumption_date']))) ?></td><td><?= e($r['store_code']) ?></td><td><?= e($r['name']) ?></td>
        <td class="r"><b><?= fmt_qty($r['qty']) ?></b> <?= e($r['uom']) ?></td><td class="r"><?= (int)$r['entries'] ?></td></tr>
    <?php endforeach; if (!$summary): ?><tr><td colspan="5" class="muted">Nothing recorded in this period.</td></tr><?php endif; ?></tbody></table></section>
<section class="panel"><h3>Latest entries</h3>
    <table><thead><tr><th>Date</th><th>Shift</th><th>Material</th><th class="r">Quantity</th><th>Plant</th><th>By</th></tr></thead><tbody>
    <?php foreach ($recent as $r): ?><tr><td><?= e(date('d-M', strtotime($r['consumption_date']))) ?></td><td><?= e($r['shift']) ?></td><td><?= e($r['name']) ?></td>
        <td class="r"><?= fmt_qty($r['quantity']) ?> <?= e($r['uom']) ?></td><td><?= e($r['plant_unit']) ?></td><td><?= e($r['who']) ?></td></tr>
    <?php endforeach; if (!$recent): ?><tr><td colspan="6" class="muted">No entries yet.</td></tr><?php endif; ?></tbody></table></section>
</div>
<script>
const AVAIL = <?= json_encode($avail, JSON_FORCE_OBJECT) ?>;
const st = document.getElementById('store'), it = document.getElementById('item'), out = document.getElementById('avail');
function show() { const o = it.selectedOptions[0]; if (!o || !o.value) { out.textContent = ''; return; }
    out.textContent = 'In stock: ' + (((AVAIL[st.value] || {})[o.value]) || 0) + ' ' + (o.dataset.uom || ''); }
st.onchange = it.onchange = show; show();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
