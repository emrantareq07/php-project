<?php
// STEP 7: Enter counts, submit, approve (posts the differences as stock adjustments)
//   counting --save/submit (store_officer submits)--> submitted --approve (manager+, NOT the person who started it)--> approved
//   Approval posts only the DIFFERENCE (counted - snapshot) as ADJUST_IN / ADJUST_OUT, so movements that
//   happened during the count are never lost.
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'Stock Count';
$activeMenu = 'counts.php';
$pdo = db();
$me = current_user();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

function load_count(int $id): ?array {
    $st = db()->prepare('SELECT v.*, s.code AS store_code, s.name AS store, f.code AS factory, cu.name AS creator, au.name AS approver
        FROM stock_verifications v JOIN stores s ON s.id = v.store_id JOIN factories f ON f.id = s.factory_id
        JOIN users cu ON cu.id = v.created_by LEFT JOIN users au ON au.id = v.approved_by WHERE v.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function load_rows(int $id): array {
    $st = db()->prepare('SELECT vi.*, i.code, i.name, i.uom, i.is_batch_tracked, i.is_expiry_tracked FROM stock_verification_items vi
        JOIN items i ON i.id = vi.item_id WHERE vi.verification_id = ? ORDER BY vi.is_extra, i.name, vi.expiry_date, vi.id');
    $st->execute([$id]);
    return $st->fetchAll();
}
function count_perms(array $v, array $me): array {
    $ok = can_use_store((int)$v['store_id']);
    return [
        'enter'   => $ok && $v['status'] === 'counting' && has_role('store_keeper'),
        'submit'  => $ok && $v['status'] === 'counting' && has_role('store_officer'),
        'approve' => $ok && $v['status'] === 'submitted' && has_role('manager') && (int)$v['created_by'] !== (int)$me['id'],
        'cancel'  => $ok && $v['status'] === 'counting' && ((int)$v['created_by'] === (int)$me['id'] || has_role('store_officer')),
    ];
}

$v = load_count($id);
if (!$v || !can_use_store((int)$v['store_id'])) { http_response_code(404); die('Count not found.'); }
$can = count_perms($v, $me);
$errors = [];

/** save the counted quantities posted from the form */
function save_counts(int $id, array $posted): void {
    $upd = db()->prepare('UPDATE stock_verification_items SET counted_qty = ? WHERE id = ? AND verification_id = ?');
    foreach ($posted as $rowId => $q) {
        $q = trim((string)$q);
        if ($q === '') { $upd->execute([null, (int)$rowId, $id]); continue; }
        if (!is_numeric($q) || $q < 0) throw new StockException('Counted quantities must be numbers (0 or more).');
        $upd->execute([round((float)$q, 3), (int)$rowId, $id]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = post('action');
    try {
        if (in_array($action, ['save', 'submit'], true) && ($can['enter'] || $can['submit'])) {
            if ($action === 'submit' && !$can['submit']) throw new StockException('Only a Store Officer can submit the count.');
            db_transaction(function ($pdo) use ($id, $action) {
                $c = $pdo->prepare('SELECT status FROM stock_verifications WHERE id = ? FOR UPDATE'); $c->execute([$id]);
                if ($c->fetchColumn() !== 'counting') throw new StockException('This count is no longer open.');
                save_counts($id, $_POST['counted'] ?? []);
                if ($action === 'submit') {
                    $n = $pdo->prepare('SELECT COUNT(*) FROM stock_verification_items WHERE verification_id = ? AND counted_qty IS NULL'); $n->execute([$id]);
                    if ($n->fetchColumn() > 0) throw new StockException('Every line must be counted before submitting (enter 0 if nothing was found).');
                    $pdo->prepare("UPDATE stock_verifications SET status = 'submitted', submitted_at = NOW() WHERE id = ?")->execute([$id]);
                }
            });
            if ($action === 'submit') { audit('count_submit', 'stock_verifications', $id); flash('success', 'Count submitted for approval.'); }
            else flash('success', 'Counts saved.');
            redirect('modules/count_view.php?id=' . $id);

        } elseif ($action === 'add_extra' && $can['enter']) {
            $itemId = (int)post('item_id', 0); $batch = post('batch_no') ?: null; $exp = post('expiry_date') ?: null; $q = post('counted_qty');
            $it = $pdo->prepare('SELECT * FROM items WHERE id = ? AND is_active = 1'); $it->execute([$itemId]); $it = $it->fetch();
            if (!$it) throw new StockException('Select an item.');
            if (!is_numeric($q) || $q <= 0) throw new StockException('Counted quantity must be greater than 0.');
            if ($it['is_batch_tracked'] && !$batch) throw new StockException('Batch number is required for this item.');
            if ($it['is_expiry_tracked'] && !$exp) throw new StockException('Expiry date is required for this item.');
            if (!$it['is_batch_tracked']) $batch = null;
            if (!$it['is_expiry_tracked']) $exp = null;
            $dup = $pdo->prepare('SELECT COUNT(*) FROM stock_verification_items WHERE verification_id = ? AND item_id = ? AND ((batch_no IS NULL AND ? IS NULL) OR batch_no = ?)');
            $dup->execute([$id, $itemId, $batch, $batch]);
            if ($dup->fetchColumn() > 0) throw new StockException('This item' . ($batch ? ' / batch' : '') . ' is already in the list - enter its quantity there.');
            $pdo->prepare('INSERT INTO stock_verification_items (verification_id, item_id, batch_no, expiry_date, system_qty, counted_qty, is_extra) VALUES (?,?,?,?,0,?,1)')
                ->execute([$id, $itemId, $batch, $exp, round((float)$q, 3)]);
            flash('success', 'Extra item added.');
            redirect('modules/count_view.php?id=' . $id);

        } elseif ($action === 'approve' && $can['approve']) {
            $posted = db_transaction(function ($pdo) use ($id, $me) {
                $st = $pdo->prepare('SELECT * FROM stock_verifications WHERE id = ? FOR UPDATE'); $st->execute([$id]); $ver = $st->fetch();
                if ($ver['status'] !== 'submitted') throw new StockException('This count is not waiting for approval.');
                $rows = $pdo->prepare('SELECT vi.*, i.name FROM stock_verification_items vi JOIN items i ON i.id = vi.item_id WHERE vi.verification_id = ? ORDER BY vi.id FOR UPDATE');
                $rows->execute([$id]);
                $posted = 0;
                foreach ($rows->fetchAll() as $r) {
                    if ($r['counted_qty'] === null) throw new StockException("{$r['name']}: line was not counted.");
                    $delta = round((float)$r['counted_qty'] - (float)$r['system_qty'], 3);
                    if (abs($delta) < 0.0005) continue;
                    $opt = ['ref_type' => 'verification', 'ref_id' => $id, 'batch_no' => $r['batch_no'], 'expiry_date' => $r['expiry_date'],
                            'remarks' => 'Stock count ' . $ver['verification_number']];
                    if ($delta > 0) stock_in('ADJUST_IN', (int)$r['item_id'], (int)$ver['store_id'], $delta, (int)$me['id'], $opt);
                    else            stock_out('ADJUST_OUT', (int)$r['item_id'], (int)$ver['store_id'], -$delta, (int)$me['id'], $opt);
                    $posted++;
                }
                $pdo->prepare("UPDATE stock_verifications SET status = 'approved', approved_by = ?, approved_at = NOW() WHERE id = ?")->execute([$me['id'], $id]);
                return $posted;
            });
            audit('count_approve', 'stock_verifications', $id, "$posted adjustment(s)");
            flash('success', $posted ? "Count approved. $posted stock adjustment(s) posted." : 'Count approved. No differences - nothing to adjust.');
            redirect('modules/count_view.php?id=' . $id);

        } elseif ($action === 'return' && has_role('manager') && $v['status'] === 'submitted' && can_use_store((int)$v['store_id'])) {
            $pdo->prepare("UPDATE stock_verifications SET status = 'counting', submitted_at = NULL WHERE id = ? AND status = 'submitted'")->execute([$id]);
            audit('count_return', 'stock_verifications', $id);
            flash('warning', 'Returned for recount.');
            redirect('modules/count_view.php?id=' . $id);

        } elseif ($action === 'cancel' && $can['cancel']) {
            $pdo->prepare("UPDATE stock_verifications SET status = 'cancelled' WHERE id = ? AND status = 'counting'")->execute([$id]);
            audit('count_cancel', 'stock_verifications', $id);
            flash('warning', 'Count cancelled.');
            redirect('modules/count_view.php?id=' . $id);

        } elseif ($action !== '') {
            throw new StockException('This action is not allowed for this count (wrong status or permission).');
        }
    } catch (StockException $ex) { $errors[] = $ex->getMessage(); }
    $v = load_count($id); $can = count_perms($v, $me);
}
$rows = load_rows($id);
$items = $can['enter'] ? $pdo->query('SELECT id, code, name, uom FROM items WHERE is_active = 1 ORDER BY name')->fetchAll() : [];
$diffs = 0; foreach ($rows as $r) if ($r['counted_qty'] !== null && abs($r['counted_qty'] - $r['system_qty']) >= 0.0005) $diffs++;

require __DIR__ . '/../includes/header.php';
?>
<h2>Count <?= e($v['verification_number']) ?> <span class="tag st-<?= e($v['status'] === 'counting' ? 'pending' : ($v['status'] === 'submitted' ? 'pending_inspection' : $v['status'])) ?>"><?= e($v['status']) ?></span></h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<section class="panel"><div class="kv">
    <div><b>Store</b><br><?= e($v['factory'] . ' / ' . $v['store_code'] . ' - ' . $v['store']) ?></div>
    <div><b>Snapshot date</b><br><?= e(date('d-M-Y', strtotime($v['count_date']))) ?></div>
    <div><b>Started by</b><br><?= e($v['creator']) ?></div>
    <div><b>Approved by</b><br><?= e($v['approver'] ?: '-') ?></div>
    <div><b>Differences</b><br><span class="<?= $diffs ? 'danger-text' : '' ?>"><?= $diffs ?> line(s)</span></div>
</div><?php if ($v['remarks']): ?><p><b>Remarks:</b> <?= e($v['remarks']) ?></p><?php endif; ?></section>

<form method="post" class="panel">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <p class="noprint"><button type="button" class="btn secondary" onclick="window.print()">Print count sheet</button></p>
    <table id="cnt"><thead><tr><th>Item</th><th>Batch</th><th>Expiry</th><th class="r">System (snapshot)</th><th class="r">Counted</th><th class="r">Difference</th></tr></thead><tbody>
    <?php foreach ($rows as $r): $d = $r['counted_qty'] === null ? null : round($r['counted_qty'] - $r['system_qty'], 3); ?>
        <tr data-sys="<?= e($r['system_qty']) ?>"><td><?= e($r['code'] . ' - ' . $r['name']) ?> <?= $r['is_extra'] ? '<span class="tag">found extra</span>' : '' ?></td>
            <td><?= e($r['batch_no'] ?: '-') ?></td><td><?= $r['expiry_date'] ? e(date('d-M-Y', strtotime($r['expiry_date']))) : '-' ?></td>
            <td class="r"><?= fmt_qty($r['system_qty']) ?> <?= e($r['uom']) ?></td>
            <td class="r"><?php if ($can['enter']): ?><input class="qty cin" type="number" step="0.001" min="0" name="counted[<?= (int)$r['id'] ?>]" value="<?= e($r['counted_qty']) ?>"><?php else: ?><?= $r['counted_qty'] === null ? '-' : fmt_qty($r['counted_qty']) ?><?php endif; ?></td>
            <td class="r dif <?= ($d !== null && abs($d) >= 0.0005) ? 'danger-text' : '' ?>"><?= $d === null ? '' : (($d > 0 ? '+' : '') . fmt_qty($d)) ?></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted">The system shows no stock in this store. Add anything you find below.</td></tr><?php endif; ?></tbody></table>

    <p class="noprint">
    <?php if ($can['enter']): ?><button name="action" value="save">Save counts</button><?php endif; ?>
    <?php if ($can['submit']): ?><button name="action" value="submit" onclick="return confirm('Submit for approval? All lines must be counted.')">Submit for approval</button><?php endif; ?>
    <?php if ($can['approve']): ?><button name="action" value="approve" onclick="return confirm('Approve and POST the differences to stock?')">Approve &amp; post adjustments</button>
        <button name="action" value="return" class="secondary">Return for recount</button>
    <?php elseif ($v['status'] === 'submitted'): ?><span class="muted">Waiting for a Manager (other than the person who started the count) to approve.</span><?php endif; ?>
    <?php if ($can['cancel']): ?><button name="action" value="cancel" class="danger-btn" onclick="return confirm('Cancel this count?')">Cancel count</button><?php endif; ?>
    <a class="btn secondary" href="counts.php">&larr; Back</a></p>
</form>

<?php if ($can['enter']): ?>
<section class="panel noprint"><h3>Found something the system does not list?</h3>
    <form method="post" class="formgrid">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="add_extra">
        <div class="full"><label>Item</label><select name="item_id" required><option value="">-- select --</option>
            <?php foreach ($items as $i): ?><option value="<?= (int)$i['id'] ?>"><?= e($i['code'] . ' - ' . $i['name'] . ' (' . $i['uom'] . ')') ?></option><?php endforeach; ?></select></div>
        <div><label>Batch (if batch item)</label><input type="text" name="batch_no"></div>
        <div><label>Expiry (if expiry item)</label><input type="date" name="expiry_date"></div>
        <div><label>Quantity found</label><input type="number" step="0.001" min="0" name="counted_qty" required></div>
        <div class="full"><button>Add to count</button></div>
    </form>
</section>
<?php endif; ?>
<script>
document.querySelectorAll('#cnt .cin').forEach(inp => inp.addEventListener('input', () => {
    const tr = inp.closest('tr'), cell = tr.querySelector('.dif'), sys = parseFloat(tr.dataset.sys);
    if (inp.value === '') { cell.textContent = ''; cell.className = 'r dif'; return; }
    const d = Math.round((parseFloat(inp.value) - sys) * 1000) / 1000;
    cell.textContent = (d > 0 ? '+' : '') + d; cell.className = 'r dif' + (Math.abs(d) >= 0.0005 ? ' danger-text' : '');
}));
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
