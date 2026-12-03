<?php
// STEP 4: View a GRN + INSPECTION (store_officer and above).
//   Accept  -> accepted quantities are added to stock through stock_in()  (ledger + balance, one transaction)
//   Reject  -> nothing is added to stock
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'GRN Details';
$activeMenu = 'grn.php';
$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT g.*, v.name AS vendor, s.name AS store, s.code AS store_code, f.code AS factory,
                     u.name AS creator, ins.name AS inspector
                     FROM grns g JOIN stores s ON s.id = g.store_id JOIN factories f ON f.id = s.factory_id
                     JOIN users u ON u.id = g.created_by
                     LEFT JOIN users ins ON ins.id = g.inspected_by
                     LEFT JOIN vendors v ON v.id = g.vendor_id WHERE g.id = ?');
$st->execute([$id]);
$grn = $st->fetch();
if (!$grn || !can_use_store((int)$grn['store_id'])) { http_response_code(404); die('GRN not found.'); }

$st = $pdo->prepare('SELECT gi.*, i.code, i.name, i.uom FROM grn_items gi JOIN items i ON i.id = gi.item_id
                     WHERE gi.grn_id = ? ORDER BY gi.id');
$st->execute([$id]);
$lines = $st->fetchAll();

$canInspect = has_role('store_officer') && $grn['status'] === 'pending_inspection';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canInspect) {
    csrf_check();
    $action = post('action');
    $uid = (int)current_user()['id'];
    try {
        if ($action === 'accept') {
            $acc = [];
            foreach ($lines as $l) {
                $a = $_POST['accepted'][$l['id']] ?? '';
                if (!is_numeric($a) || $a < 0 || round((float)$a, 3) > round((float)$l['received_qty'], 3)) {
                    throw new StockException("{$l['name']}: accepted quantity must be between 0 and " . fmt_qty($l['received_qty']) . '.');
                }
                $acc[$l['id']] = round((float)$a, 3);
            }
            $posted = db_transaction(function ($pdo) use ($grn, $lines, $acc, $uid) {
                $posted = 0;
                $upd = $pdo->prepare('UPDATE grn_items SET accepted_qty = ?, rejected_qty = ? WHERE id = ?');
                foreach ($lines as $l) {
                    $a = $acc[$l['id']];
                    $upd->execute([$a, round($l['received_qty'] - $a, 3), $l['id']]);
                    if ($a > 0) {
                        stock_in('GRN_IN', (int)$l['item_id'], (int)$grn['store_id'], $a, $uid, [
                            'ref_type' => 'grn', 'ref_id' => (int)$grn['id'],
                            'batch_no' => $l['batch_no'], 'expiry_date' => $l['expiry_date'],
                            'remarks'  => 'GRN ' . $grn['grn_number'],
                        ]);
                        $posted++;
                    }
                }
                $status = $posted > 0 ? 'accepted' : 'rejected';
                $pdo->prepare('UPDATE grns SET status = ?, inspected_by = ? WHERE id = ?')->execute([$status, $uid, $grn['id']]);
                return $posted;
            });
            audit('grn_accept', 'grns', $id, "$posted line(s) posted to stock");
            flash('success', $posted ? "GRN accepted. $posted line(s) added to stock." : 'Nothing accepted - GRN marked rejected.');
            redirect('modules/grn_view.php?id=' . $id);

        } elseif ($action === 'reject') {
            db_transaction(function ($pdo) use ($id, $lines, $uid) {
                $upd = $pdo->prepare('UPDATE grn_items SET accepted_qty = 0, rejected_qty = received_qty WHERE id = ?');
                foreach ($lines as $l) $upd->execute([$l['id']]);
                $pdo->prepare("UPDATE grns SET status = 'rejected', inspected_by = ? WHERE id = ?")->execute([$uid, $id]);
            });
            audit('grn_reject', 'grns', $id);
            flash('warning', 'GRN rejected. No stock was added.');
            redirect('modules/grn_view.php?id=' . $id);
        }
    } catch (StockException $ex) {
        $errors[] = $ex->getMessage();
    }
}

require __DIR__ . '/../includes/header.php';
?>
<h2>GRN <?= e($grn['grn_number']) ?> <span class="tag st-<?= e($grn['status']) ?>"><?= e(str_replace('_', ' ', $grn['status'])) ?></span></h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>

<section class="panel">
    <div class="kv">
        <div><b>Store</b><br><?= e($grn['factory'] . ' / ' . $grn['store_code'] . ' - ' . $grn['store']) ?></div>
        <div><b>Vendor</b><br><?= e($grn['vendor'] ?: '-') ?></div>
        <div><b>Received</b><br><?= e(date('d-M-Y', strtotime($grn['received_date']))) ?></div>
        <div><b>Challan / Invoice</b><br><?= e($grn['challan_no'] ?: '-') ?></div>
        <div><b>Created by</b><br><?= e($grn['creator']) ?></div>
        <div><b>Inspected by</b><br><?= e($grn['inspector'] ?: '-') ?></div>
    </div>
    <?php if ($grn['remarks']): ?><p><b>Remarks:</b> <?= e($grn['remarks']) ?></p><?php endif; ?>
</section>

<form method="post" class="panel">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <table>
        <thead><tr><th>Item</th><th>Batch</th><th>Expiry</th><th class="r">Unit Price</th><th class="r">Received</th>
            <th class="r"><?= $canInspect ? 'Accepted Qty' : 'Accepted' ?></th><th class="r">Rejected</th></tr></thead>
        <tbody>
        <?php foreach ($lines as $l): ?>
            <tr>
                <td><?= e($l['code'] . ' - ' . $l['name']) ?></td>
                <td><?= e($l['batch_no'] ?: '-') ?></td>
                <td><?= $l['expiry_date'] ? e(date('d-M-Y', strtotime($l['expiry_date']))) : '-' ?></td>
                <td class="r"><?= number_format((float)$l['unit_price'], 2) ?></td>
                <td class="r"><?= fmt_qty($l['received_qty']) ?> <?= e($l['uom']) ?></td>
                <?php if ($canInspect): ?>
                    <td class="r"><input type="number" step="0.001" min="0" max="<?= e($l['received_qty']) ?>" class="qty"
                        name="accepted[<?= (int)$l['id'] ?>]" value="<?= e($_POST['accepted'][$l['id']] ?? $l['received_qty']) ?>"></td>
                    <td class="r muted">auto</td>
                <?php else: ?>
                    <td class="r"><?= fmt_qty($l['accepted_qty']) ?></td>
                    <td class="r"><?= fmt_qty($l['rejected_qty']) ?></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($canInspect): ?>
        <p class="muted">Inspection: reduce "Accepted Qty" for damaged / short / off-spec material. Only accepted quantity is added to stock.</p>
        <p>
            <button type="submit" name="action" value="accept" onclick="return confirm('Post accepted quantities to stock?')">Accept &amp; Post to Stock</button>
            <button type="submit" name="action" value="reject" class="danger-btn" onclick="return confirm('Reject the whole GRN?')">Reject GRN</button>
        </p>
    <?php elseif ($grn['status'] === 'pending_inspection'): ?>
        <p class="muted">Waiting for a Store Officer to inspect and accept this GRN.</p>
    <?php endif; ?>
    <p><a class="btn secondary" href="grn.php">&larr; Back to list</a></p>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
