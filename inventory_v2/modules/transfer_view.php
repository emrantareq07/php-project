<?php
// STEP 7: View a transfer + DISPATCH / RECEIVE / CANCEL
//   pending --dispatch (store_officer+, source store)--> in_transit   (stock leaves the source, FEFO batches recorded)
//   in_transit --receive (destination store, a DIFFERENT person than the dispatcher)--> received (stock enters destination)
//   Receiving less than was sent records a shortage; a note is required.
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'Transfer';
$activeMenu = 'transfers.php';
$pdo = db();
$me = current_user();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

function load_transfer(int $id): ?array {
    $st = db()->prepare('SELECT t.*, fs.code AS from_code, fs.name AS from_name, ts.code AS to_code, ts.name AS to_name,
        ff.code AS from_fc, tf.code AS to_fc, cu.name AS creator, du.name AS dispatcher, ru.name AS receiver
        FROM stock_transfers t JOIN stores fs ON fs.id = t.from_store_id JOIN stores ts ON ts.id = t.to_store_id
        JOIN factories ff ON ff.id = fs.factory_id JOIN factories tf ON tf.id = ts.factory_id JOIN users cu ON cu.id = t.created_by
        LEFT JOIN users du ON du.id = t.dispatched_by LEFT JOIN users ru ON ru.id = t.received_by WHERE t.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
$tr = load_transfer($id);
if (!$tr || !(can_use_store((int)$tr['from_store_id']) || can_use_store((int)$tr['to_store_id']))) { http_response_code(404); die('Transfer not found.'); }

function permissions(array $tr, array $me): array {
    return [
        'dispatch' => $tr['status'] === 'pending' && has_role('store_officer') && can_use_store((int)$tr['from_store_id']),
        'receive'  => $tr['status'] === 'in_transit' && has_role('store_keeper') && can_use_store((int)$tr['to_store_id']) && (int)$tr['dispatched_by'] !== (int)$me['id'],
        'cancel'   => $tr['status'] === 'pending' && can_use_store((int)$tr['from_store_id']) && ((int)$tr['created_by'] === (int)$me['id'] || has_role('store_officer')),
    ];
}
$can = permissions($tr, $me);
$errors = [];

function load_lines(int $id): array {
    $st = db()->prepare('SELECT si.*, i.code, i.name, i.uom FROM stock_transfer_items si JOIN items i ON i.id = si.item_id WHERE si.transfer_id = ? ORDER BY si.id');
    $st->execute([$id]);
    return $st->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = post('action');
    try {
        if ($action === 'dispatch' && $can['dispatch']) {
            db_transaction(function ($pdo) use ($id, $me) {
                $st = $pdo->prepare('SELECT * FROM stock_transfers WHERE id = ? FOR UPDATE'); $st->execute([$id]); $t = $st->fetch();
                if ($t['status'] !== 'pending') throw new StockException('This transfer is no longer pending.');
                $to = $pdo->prepare('SELECT code FROM stores WHERE id = ?'); $to->execute([$t['to_store_id']]); $toCode = $to->fetchColumn();
                $items = $pdo->prepare('SELECT si.*, i.name FROM stock_transfer_items si JOIN items i ON i.id = si.item_id WHERE si.transfer_id = ? ORDER BY si.id');
                $items->execute([$id]);
                $insB = $pdo->prepare('INSERT INTO stock_transfer_batches (transfer_item_id, batch_no, expiry_date, quantity) VALUES (?,?,?,?)');
                foreach ($items->fetchAll() as $it) {
                    $parts = stock_out_fefo('TRANSFER_OUT', (int)$it['item_id'], (int)$t['from_store_id'], (float)$it['quantity'], (int)$me['id'], [
                        'ref_type' => 'transfer', 'ref_id' => $id, 'remarks' => 'Transfer ' . $t['transfer_number'] . ' to ' . $toCode]);
                    foreach ($parts as $p) $insB->execute([$it['id'], $p[0], $p[1], $p[2]]);
                }
                $pdo->prepare("UPDATE stock_transfers SET status = 'in_transit', dispatched_by = ?, dispatched_at = NOW() WHERE id = ?")->execute([$me['id'], $id]);
            });
            audit('transfer_dispatch', 'stock_transfers', $id);
            flash('success', 'Dispatched. Stock has left the source store and is now in transit.');
            redirect('modules/transfer_view.php?id=' . $id);

        } elseif ($action === 'receive' && $can['receive']) {
            $recv = $_POST['received'] ?? []; $note = str_cut(post('note'), 120);
            db_transaction(function ($pdo) use ($id, $me, $recv, $note) {
                $st = $pdo->prepare('SELECT * FROM stock_transfers WHERE id = ? FOR UPDATE'); $st->execute([$id]); $t = $st->fetch();
                if ($t['status'] !== 'in_transit') throw new StockException('This transfer is not in transit.');
                $items = $pdo->prepare('SELECT si.*, i.name FROM stock_transfer_items si JOIN items i ON i.id = si.item_id WHERE si.transfer_id = ? ORDER BY si.id');
                $items->execute([$id]); $items = $items->fetchAll();
                $short = false; $plan = [];
                foreach ($items as $it) {
                    $r = $recv[$it['id']] ?? '';
                    if (!is_numeric($r) || $r < 0 || round((float)$r, 3) > round((float)$it['quantity'], 3))
                        throw new StockException("{$it['name']}: received quantity must be between 0 and " . fmt_qty($it['quantity']) . '.');
                    $r = round((float)$r, 3);
                    if ($r < round((float)$it['quantity'], 3)) $short = true;
                    $plan[$it['id']] = $r;
                }
                if ($short && $note === '') throw new StockException('Some quantities are short - please write a note explaining the shortage.');
                $bq = $pdo->prepare('SELECT * FROM stock_transfer_batches WHERE transfer_item_id = ? ORDER BY id');
                $upd = $pdo->prepare('UPDATE stock_transfer_items SET received_qty = ? WHERE id = ?');
                foreach ($items as $it) {
                    $remaining = $plan[$it['id']];
                    $bq->execute([$it['id']]);
                    foreach ($bq->fetchAll() as $b) {
                        if ($remaining <= 0) break;
                        $take = round(min($remaining, (float)$b['quantity']), 3);
                        stock_in('TRANSFER_IN', (int)$it['item_id'], (int)$t['to_store_id'], $take, (int)$me['id'], [
                            'ref_type' => 'transfer', 'ref_id' => $id, 'batch_no' => $b['batch_no'], 'expiry_date' => $b['expiry_date'],
                            'remarks' => 'Transfer ' . $t['transfer_number']]);
                        $remaining = round($remaining - $take, 3);
                    }
                    $upd->execute([$plan[$it['id']], $it['id']]);
                }
                $pdo->prepare("UPDATE stock_transfers SET status = 'received', received_by = ?, received_at = NOW(),
                               remarks = LEFT(CONCAT_WS(' | ', remarks, ?), 255) WHERE id = ?")
                    ->execute([$me['id'], $note !== '' ? 'Receipt note: ' . $note : null, $id]);
            });
            audit('transfer_receive', 'stock_transfers', $id);
            flash('success', 'Received. Stock has been added to the destination store.');
            redirect('modules/transfer_view.php?id=' . $id);

        } elseif ($action === 'cancel' && $can['cancel']) {
            db_transaction(function ($pdo) use ($id) {
                $c = $pdo->prepare('SELECT status FROM stock_transfers WHERE id = ? FOR UPDATE'); $c->execute([$id]);
                if ($c->fetchColumn() !== 'pending') throw new StockException('This transfer is no longer pending.');
                $pdo->prepare("UPDATE stock_transfers SET status = 'cancelled' WHERE id = ?")->execute([$id]);
            });
            audit('transfer_cancel', 'stock_transfers', $id);
            flash('warning', 'Transfer cancelled.');
            redirect('modules/transfer_view.php?id=' . $id);

        } elseif ($action !== '') {
            throw new StockException('This action is not allowed for this transfer (wrong status or permission).');
        }
    } catch (StockException $ex) { $errors[] = $ex->getMessage(); }
    $tr = load_transfer($id); $can = permissions($tr, $me);
}
$lines = load_lines($id);
$bst = $pdo->prepare('SELECT * FROM stock_transfer_batches WHERE transfer_item_id = ? ORDER BY id');

require __DIR__ . '/../includes/header.php';
?>
<h2>Transfer <?= e($tr['transfer_number']) ?> <span class="tag st-<?= e($tr['status']) ?>"><?= e(str_replace('_', ' ', $tr['status'])) ?></span></h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<section class="panel"><div class="kv">
    <div><b>From</b><br><?= e($tr['from_fc'] . ' / ' . $tr['from_code'] . ' - ' . $tr['from_name']) ?></div>
    <div><b>To</b><br><?= e($tr['to_fc'] . ' / ' . $tr['to_code'] . ' - ' . $tr['to_name']) ?></div>
    <div><b>Created by</b><br><?= e($tr['creator']) ?></div>
    <div><b>Dispatched by</b><br><?= e($tr['dispatcher'] ?: '-') ?><?= $tr['dispatched_at'] ? '<br><small class="muted">' . e(date('d-M-Y H:i', strtotime($tr['dispatched_at']))) . '</small>' : '' ?></div>
    <div><b>Received by</b><br><?= e($tr['receiver'] ?: '-') ?><?= $tr['received_at'] ? '<br><small class="muted">' . e(date('d-M-Y H:i', strtotime($tr['received_at']))) . '</small>' : '' ?></div>
</div><?php if ($tr['remarks']): ?><p><b>Remarks:</b> <?= e($tr['remarks']) ?></p><?php endif; ?></section>

<form method="post" class="panel">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <table><thead><tr><th>Item</th><th>Batches sent</th><th class="r">Quantity</th><th class="r"><?= $can['receive'] ? 'Receive Qty' : 'Received' ?></th><th class="r">Shortage</th></tr></thead><tbody>
    <?php foreach ($lines as $l): $bst->execute([$l['id']]); $bs = $bst->fetchAll(); ?>
        <tr><td><?= e($l['code'] . ' - ' . $l['name']) ?></td>
            <td><?php foreach ($bs as $b) if ($b['batch_no']) echo e($b['batch_no']) . ($b['expiry_date'] ? ' (' . e(date('d-M-Y', strtotime($b['expiry_date']))) . ')' : '') . ': ' . fmt_qty($b['quantity']) . '<br>'; ?></td>
            <td class="r"><?= fmt_qty($l['quantity']) ?> <?= e($l['uom']) ?></td>
            <?php if ($can['receive']): ?>
                <td class="r"><input class="qty" type="number" step="0.001" min="0" max="<?= e($l['quantity']) ?>" name="received[<?= (int)$l['id'] ?>]" value="<?= e($_POST['received'][$l['id']] ?? $l['quantity']) ?>"></td><td class="r muted">-</td>
            <?php else: ?>
                <td class="r"><?= $l['received_qty'] === null ? '-' : fmt_qty($l['received_qty']) ?></td>
                <td class="r <?= ($l['received_qty'] !== null && $l['received_qty'] < $l['quantity']) ? 'danger-text' : '' ?>"><?= $l['received_qty'] === null ? '-' : fmt_qty($l['quantity'] - $l['received_qty']) ?></td>
            <?php endif; ?></tr>
    <?php endforeach; ?></tbody></table>

    <?php if ($can['dispatch']): ?>
        <p class="muted">Dispatching removes the stock from the source store (earliest-expiry batches first).</p>
        <p><button name="action" value="dispatch" onclick="return confirm('Dispatch this transfer and reduce source stock?')">Dispatch</button></p>
    <?php elseif ($tr['status'] === 'pending'): ?><p class="muted">Waiting for a Store Officer of the source store to dispatch.</p><?php endif; ?>

    <?php if ($can['receive']): ?>
        <div class="formgrid"><div class="full"><label>Note (required if any quantity is short)</label><input type="text" name="note" maxlength="120" value="<?= e($_POST['note'] ?? '') ?>"></div></div>
        <p><button name="action" value="receive" onclick="return confirm('Confirm receipt and add stock to this store?')">Receive</button></p>
    <?php elseif ($tr['status'] === 'in_transit'): ?>
        <p class="muted">In transit. It must be received at the destination store by someone other than the dispatcher.</p><?php endif; ?>

    <?php if ($can['cancel']): ?><p><button name="action" value="cancel" class="secondary" onclick="return confirm('Cancel this transfer?')">Cancel Transfer</button></p><?php endif; ?>
    <p><a class="btn secondary" href="transfers.php">&larr; Back to list</a></p>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
