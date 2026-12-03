<?php
// STEP 7: Bulk raw materials - tank dips, stockpile surveys, and BOOK vs MEASURED reconciliation.
//   Book stock    = what the ledger says (receipts - consumption).
//   Measured stock = tank dip readings (acids) or stockpile survey (rock phosphate).
//   The difference (evaporation, spillage, measurement error, theft ...) can be written off / added
//   by a Manager, with a reason. Every adjustment is logged in bulk_reconciliations.
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'Bulk Materials';
$pdo = db();
$me = current_user();
$stores = allowed_stores();
$ids = allowed_store_ids() ?: [0];
$idList = implode(',', $ids);
$errors = [];
$today = date('Y-m-d');

/** Ledger balance of an item in a store at the end of a date. */
function book_at(int $itemId, int $storeId, string $date): float {
    $st = db()->prepare('SELECT balance_after FROM stock_ledgers WHERE item_id = ? AND store_id = ? AND created_at <= ? ORDER BY id DESC LIMIT 1');
    $st->execute([$itemId, $storeId, $date . ' 23:59:59']);
    $v = $st->fetchColumn();
    return $v === false ? 0.0 : (float)$v;
}

/** One row per (store, bulk item): book vs measured. */
function recon_rows(string $idList): array {
    $pdo = db(); $map = [];
    // tanks
    foreach ($pdo->query("SELECT t.store_id, t.item_id, SUM(t.current_level) AS phys, MIN(t.last_dip_date) AS asof,
                                 COUNT(*) AS n, SUM(t.last_dip_date IS NULL) AS undipped
                          FROM tank_stocks t WHERE t.is_active = 1 AND t.store_id IN ($idList) GROUP BY t.store_id, t.item_id") as $r) {
        $map[$r['store_id'] . '-' . $r['item_id']] = ['store_id'=>(int)$r['store_id'], 'item_id'=>(int)$r['item_id'], 'source'=>'tank',
            'phys'=>(float)$r['phys'], 'asof'=>$r['asof'], 'note'=>$r['n'] . ' tank(s)', 'incomplete'=>($r['undipped'] > 0 || !$r['asof'])];
    }
    // latest stockpile survey (only where no tanks)
    foreach ($pdo->query("SELECT r.store_id, r.item_id, r.weight_mt AS phys, r.reading_date AS asof FROM stockpile_readings r
                          WHERE r.store_id IN ($idList) AND r.id = (SELECT r2.id FROM stockpile_readings r2 WHERE r2.store_id = r.store_id
                          AND r2.item_id = r.item_id ORDER BY r2.reading_date DESC, r2.id DESC LIMIT 1)") as $r) {
        $k = $r['store_id'] . '-' . $r['item_id'];
        if (!isset($map[$k])) $map[$k] = ['store_id'=>(int)$r['store_id'], 'item_id'=>(int)$r['item_id'], 'source'=>'stockpile',
            'phys'=>(float)$r['phys'], 'asof'=>$r['asof'], 'note'=>'stockpile survey', 'incomplete'=>false];
    }
    // bulk items that have stock but no reading yet
    foreach ($pdo->query("SELECT st.store_id, st.item_id FROM item_stocks st JOIN items i ON i.id = st.item_id
                          WHERE i.is_bulk_raw_material = 1 AND st.store_id IN ($idList) AND st.quantity > 0") as $r) {
        $k = $r['store_id'] . '-' . $r['item_id'];
        if (!isset($map[$k])) $map[$k] = ['store_id'=>(int)$r['store_id'], 'item_id'=>(int)$r['item_id'], 'source'=>null,
            'phys'=>null, 'asof'=>null, 'note'=>'no reading yet', 'incomplete'=>true];
    }
    $out = [];
    foreach ($map as $row) {
        $st = $pdo->prepare('SELECT i.code, i.name, i.uom, s.code AS store_code, f.code AS factory,
                (SELECT COALESCE(quantity,0) FROM item_stocks WHERE item_id = i.id AND store_id = s.id) AS book_now
                FROM items i JOIN stores s ON s.id = ? JOIN factories f ON f.id = s.factory_id WHERE i.id = ?');
        $st->execute([$row['store_id'], $row['item_id']]);
        $row += $st->fetch();
        $row['book'] = null; $row['variance'] = null; $row['pct'] = null; $row['reconciled'] = false; $row['days_old'] = null;
        if (!$row['incomplete']) {
            $row['book'] = book_at($row['item_id'], $row['store_id'], $row['asof']);
            $row['variance'] = round($row['phys'] - $row['book'], 3);
            $row['pct'] = $row['book'] > 0 ? round($row['variance'] / $row['book'] * 100, 2) : null;
            $row['days_old'] = (int)((strtotime(date('Y-m-d')) - strtotime($row['asof'])) / 86400);
            $c = $pdo->prepare('SELECT COUNT(*) FROM bulk_reconciliations WHERE store_id = ? AND item_id = ? AND as_of_date = ? AND ABS(physical_qty - ?) < 0.0005');
            $c->execute([$row['store_id'], $row['item_id'], $row['asof'], $row['phys']]);
            $row['reconciled'] = $c->fetchColumn() > 0;
        }
        $out[] = $row;
    }
    usort($out, fn($a, $b) => [$a['factory'], $a['store_code'], $a['name']] <=> [$b['factory'], $b['store_code'], $b['name']]);
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = post('action');
    try {
        if ($action === 'dip') {
            $st = $pdo->prepare('SELECT * FROM tank_stocks WHERE id = ? AND is_active = 1'); $st->execute([(int)post('tank_id', 0)]);
            $tank = $st->fetch();
            $date = post('dip_date'); $level = post('level_qty'); $height = post('dip_height_m');
            if (!$tank || !can_use_store((int)$tank['store_id'])) throw new StockException('Select a tank in a store you can use.');
            if (!$date || !strtotime($date) || $date > $today) throw new StockException('Dip date is invalid (it cannot be in the future).');
            if (!is_numeric($level) || $level < 0) throw new StockException('Tank level must be 0 or more.');
            if ($level > $tank['capacity'] * 1.001) throw new StockException('Level ' . fmt_qty($level) . ' is more than the tank capacity (' . fmt_qty($tank['capacity']) . ').');
            if ($height !== '' && (!is_numeric($height) || $height < 0)) throw new StockException('Dip height is invalid.');
            db_transaction(function ($pdo) use ($tank, $date, $level, $height, $me) {
                $pdo->prepare('INSERT INTO tank_dips (tank_id, dip_date, level_qty, dip_height_m, recorded_by, remarks) VALUES (?,?,?,?,?,?)')
                    ->execute([$tank['id'], $date, $level, $height === '' ? null : $height, $me['id'], post('remarks') ?: null]);
                if (!$tank['last_dip_date'] || $date >= $tank['last_dip_date']) {
                    $pdo->prepare('UPDATE tank_stocks SET current_level = ?, last_dip_date = ? WHERE id = ?')->execute([$level, $date, $tank['id']]);
                }
            });
            audit('tank_dip', 'tank_stocks', (int)$tank['id'], "$level on $date");
            flash('success', 'Dip reading saved for ' . $tank['tank_name'] . '.');
            redirect('modules/bulk.php');

        } elseif ($action === 'survey') {
            $storeId = (int)post('store_id', 0); $itemId = (int)post('item_id', 0);
            $date = post('reading_date'); $w = post('weight_mt');
            if (!can_use_store($storeId)) throw new StockException('Select a store you can use.');
            $chk = $pdo->prepare('SELECT COUNT(*) FROM items WHERE id = ? AND is_bulk_raw_material = 1'); $chk->execute([$itemId]);
            if (!$chk->fetchColumn()) throw new StockException('Select a bulk raw material.');
            if (!$date || !strtotime($date) || $date > $today) throw new StockException('Survey date is invalid (it cannot be in the future).');
            if (!is_numeric($w) || $w < 0) throw new StockException('Surveyed weight must be 0 or more.');
            $pdo->prepare('INSERT INTO stockpile_readings (item_id, store_id, reading_date, weight_mt, surveyed_by, remarks) VALUES (?,?,?,?,?,?)')
                ->execute([$itemId, $storeId, $date, $w, $me['id'], post('remarks') ?: null]);
            audit('stockpile_survey', 'stockpile_readings', (int)$pdo->lastInsertId(), "$w on $date");
            flash('success', 'Stockpile survey saved.');
            redirect('modules/bulk.php');

        } elseif ($action === 'adjust') {
            if (!has_role('manager')) throw new StockException('Only a Manager can post a reconciliation adjustment.');
            $storeId = (int)post('store_id', 0); $itemId = (int)post('item_id', 0); $reason = str_cut(post('reason'), 250);
            if (!can_use_store($storeId)) throw new StockException('Select a store you can use.');
            if ($reason === '') throw new StockException('A reason is required for the adjustment.');
            $found = null;
            foreach (recon_rows($idList) as $r) if ($r['store_id'] === $storeId && $r['item_id'] === $itemId) $found = $r;
            if (!$found || $found['incomplete']) throw new StockException('There is no complete measured reading for this material.');
            if ($found['reconciled']) throw new StockException('This reading has already been reconciled.');
            $delta = $found['variance'];
            if (abs($delta) < 0.0005) throw new StockException('Book and measured stock already agree.');
            if (abs($delta - (float)post('confirm')) > 0.0005) throw new StockException('The readings changed since you opened this page - please review and try again.');

            db_transaction(function ($pdo) use ($found, $delta, $reason, $me, $storeId, $itemId) {
                $opt = ['ref_type' => 'bulk_recon', 'remarks' => 'Bulk reconciliation: ' . $reason];
                if ($delta > 0) {
                    $opt['batch_no'] = latest_batch($itemId, $storeId) ?? ('ADJ-' . date('Ymd'));
                    stock_in('ADJUST_IN', $itemId, $storeId, $delta, (int)$me['id'], $opt);
                } else {
                    $opt['allow_expired'] = true;
                    stock_out_fefo('ADJUST_OUT', $itemId, $storeId, -$delta, (int)$me['id'], $opt);
                }
                $pdo->prepare('INSERT INTO bulk_reconciliations (store_id, item_id, as_of_date, source, physical_qty, book_qty, variance, reason, posted_by)
                               VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([$storeId, $itemId, $found['asof'], $found['source'], $found['phys'], $found['book'], $delta, $reason, $me['id']]);
            });
            audit('bulk_recon', 'item_stocks', $itemId, "store $storeId variance $delta - $reason");
            flash('success', 'Adjustment posted. Book stock now matches the measured stock.');
            redirect('modules/bulk.php');
        }
    } catch (StockException $ex) { $errors[] = $ex->getMessage(); }
}

$recon = $stores ? recon_rows($idList) : [];
$tanks = $pdo->query("SELECT t.*, i.name AS item, i.uom, s.code AS store_code FROM tank_stocks t JOIN items i ON i.id = t.item_id
                      JOIN stores s ON s.id = t.store_id WHERE t.is_active = 1 AND t.store_id IN ($idList) ORDER BY s.code, t.tank_name")->fetchAll();
$bulkItems = $pdo->query('SELECT id, code, name, uom FROM items WHERE is_active = 1 AND is_bulk_raw_material = 1 ORDER BY name')->fetchAll();
$dips = $pdo->query("SELECT d.*, t.tank_name, i.uom, s.code AS store_code, u.name AS who FROM tank_dips d JOIN tank_stocks t ON t.id = d.tank_id
                     JOIN items i ON i.id = t.item_id JOIN stores s ON s.id = t.store_id JOIN users u ON u.id = d.recorded_by
                     WHERE t.store_id IN ($idList) ORDER BY d.id DESC LIMIT 10")->fetchAll();
$surveys = $pdo->query("SELECT r.*, i.name AS item, s.code AS store_code, u.name AS who FROM stockpile_readings r JOIN items i ON i.id = r.item_id
                        JOIN stores s ON s.id = r.store_id LEFT JOIN users u ON u.id = r.surveyed_by
                        WHERE r.store_id IN ($idList) ORDER BY r.id DESC LIMIT 10")->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Bulk Raw Materials - Tanks, Stockpiles &amp; Reconciliation</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>

<section class="panel">
    <h3>Book stock vs measured stock</h3>
    <p class="muted">Book = ledger balance at the end of the reading date. Measured = latest tank dips (acids) or stockpile survey (rock phosphate).
       A difference is normal (evaporation, spillage, measuring error); large ones should be investigated.</p>
    <table>
        <thead><tr><th>Store</th><th>Material</th><th class="r">Book</th><th class="r">Measured</th><th class="r">Difference</th><th>Reading</th><th>Status</th><?php if (has_role('manager')): ?><th>Adjust book stock</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($recon as $r): $v = $r['variance']; ?>
            <tr>
                <td><?= e($r['factory'] . ' / ' . $r['store_code']) ?></td><td><?= e($r['name']) ?></td>
                <?php if ($r['incomplete']): ?>
                    <td class="r"><?= fmt_qty($r['book_now']) ?> <?= e($r['uom']) ?><br><small class="muted">now</small></td>
                    <td class="r muted">-</td><td class="r muted">-</td>
                    <td class="muted"><?= e($r['note']) ?></td><td><span class="tag st-pending_inspection">needs reading</span></td>
                    <?php if (has_role('manager')): ?><td></td><?php endif; ?>
                <?php else: ?>
                    <td class="r"><?= fmt_qty($r['book']) ?> <?= e($r['uom']) ?></td>
                    <td class="r"><?= fmt_qty($r['phys']) ?> <?= e($r['uom']) ?></td>
                    <td class="r <?= abs($v) >= 0.0005 && !$r['reconciled'] ? 'danger-text' : '' ?>"><?= ($v > 0 ? '+' : '') . fmt_qty($v) ?><?= $r['pct'] !== null ? '<br><small>' . ($r['pct'] > 0 ? '+' : '') . $r['pct'] . '%</small>' : '' ?></td>
                    <td><?= e(date('d-M-Y', strtotime($r['asof']))) ?><br><small class="muted"><?= e($r['note']) ?><?= $r['days_old'] > 7 ? ' - <b>' . (int)$r['days_old'] . ' days old</b>' : '' ?></small></td>
                    <td><?php if ($r['reconciled']): ?><span class="tag st-accepted">reconciled</span>
                        <?php elseif (abs($v) < 0.0005): ?><span class="tag st-accepted">agrees</span>
                        <?php else: ?><span class="tag off">difference</span><?php endif; ?></td>
                    <?php if (has_role('manager')): ?>
                    <td><?php if (!$r['reconciled'] && abs($v) >= 0.0005): ?>
                        <form method="post" class="inline">
                            <?= csrf_field() ?><input type="hidden" name="action" value="adjust">
                            <input type="hidden" name="store_id" value="<?= (int)$r['store_id'] ?>"><input type="hidden" name="item_id" value="<?= (int)$r['item_id'] ?>">
                            <input type="hidden" name="confirm" value="<?= e($v) ?>">
                            <input type="text" name="reason" placeholder="Reason (required)" maxlength="250" style="min-width:170px">
                            <button onclick="return confirm('Change book stock by <?= e(($v > 0 ? '+' : '') . fmt_qty($v)) ?> <?= e($r['uom']) ?>?')">Post <?= $v > 0 ? 'gain' : 'loss' ?></button>
                        </form><?php endif; ?></td>
                    <?php endif; ?>
                <?php endif; ?>
            </tr>
        <?php endforeach; if (!$recon): ?><tr><td colspan="8" class="muted">No bulk materials with stock or readings yet.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>

<div class="grid2">
<section class="panel">
    <h3>Record tank dip</h3>
    <?php if (!$tanks): ?><p class="muted">No tanks defined for your stores. A Manager can add them under <b>Tanks</b>.</p><?php else: ?>
    <form method="post" class="formgrid">
        <?= csrf_field() ?><input type="hidden" name="action" value="dip">
        <div class="full"><label>Tank *</label><select name="tank_id" required><option value="">-- select --</option>
            <?php foreach ($tanks as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['store_code'] . ' / ' . $t['tank_name'] . ' - ' . $t['item'] . ' (cap ' . fmt_qty($t['capacity']) . ' ' . $t['uom'] . ')') ?></option><?php endforeach; ?></select></div>
        <div><label>Dip date *</label><input type="date" name="dip_date" value="<?= e($today) ?>" max="<?= e($today) ?>" required></div>
        <div><label>Tank content * (MT)</label><input type="number" step="0.001" min="0" name="level_qty" required></div>
        <div><label>Dip height (m, optional)</label><input type="number" step="0.001" min="0" name="dip_height_m"></div>
        <div><label>Remarks</label><input type="text" name="remarks"></div>
        <div class="full"><button>Save dip reading</button></div>
    </form><?php endif; ?>
</section>
<section class="panel">
    <h3>Record stockpile survey</h3>
    <form method="post" class="formgrid">
        <?= csrf_field() ?><input type="hidden" name="action" value="survey">
        <div><label>Store *</label><select name="store_id" required><?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e(store_label($s)) ?></option><?php endforeach; ?></select></div>
        <div><label>Material *</label><select name="item_id" required><option value="">-- select --</option>
            <?php foreach ($bulkItems as $i): ?><option value="<?= (int)$i['id'] ?>"><?= e($i['code'] . ' - ' . $i['name']) ?></option><?php endforeach; ?></select></div>
        <div><label>Survey date *</label><input type="date" name="reading_date" value="<?= e($today) ?>" max="<?= e($today) ?>" required></div>
        <div><label>Surveyed quantity * (MT)</label><input type="number" step="0.001" min="0" name="weight_mt" required></div>
        <div class="full"><label>Remarks (method / surveyor)</label><input type="text" name="remarks"></div>
        <div class="full"><button>Save survey</button></div>
    </form>
</section>
</div>

<div class="grid2">
<section class="panel"><h3>Recent tank dips</h3>
    <table><thead><tr><th>Date</th><th>Tank</th><th class="r">Content</th><th>By</th></tr></thead><tbody>
    <?php foreach ($dips as $d): ?><tr><td><?= e(date('d-M-Y', strtotime($d['dip_date']))) ?></td><td><?= e($d['store_code'] . ' / ' . $d['tank_name']) ?></td>
        <td class="r"><?= fmt_qty($d['level_qty']) ?> <?= e($d['uom']) ?></td><td><?= e($d['who']) ?></td></tr>
    <?php endforeach; if (!$dips): ?><tr><td colspan="4" class="muted">No dips yet.</td></tr><?php endif; ?></tbody></table></section>
<section class="panel"><h3>Recent stockpile surveys</h3>
    <table><thead><tr><th>Date</th><th>Store</th><th>Material</th><th class="r">Quantity</th><th>By</th></tr></thead><tbody>
    <?php foreach ($surveys as $d): ?><tr><td><?= e(date('d-M-Y', strtotime($d['reading_date']))) ?></td><td><?= e($d['store_code']) ?></td><td><?= e($d['item']) ?></td>
        <td class="r"><?= fmt_qty($d['weight_mt']) ?> MT</td><td><?= e($d['who']) ?></td></tr>
    <?php endforeach; if (!$surveys): ?><tr><td colspan="5" class="muted">No surveys yet.</td></tr><?php endif; ?></tbody></table></section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
