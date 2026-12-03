<?php
// STEP 7: Physical stock count (verification) - list + start a new count
// Starting a count takes a SNAPSHOT of what the system believes is in the store (one line per item,
// and per batch for batch items). Counters then enter what they physically find.
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'Stock Count';
$pdo = db();
$me = current_user();
$errors = [];
$stores = allowed_stores();
$ids = allowed_store_ids() ?: [0];
$idList = implode(',', $ids);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $storeId = (int)post('store_id', 0);
    if (!has_role('store_officer')) $errors[] = 'Only a Store Officer or above can start a stock count.';
    elseif (!can_use_store($storeId)) $errors[] = 'Select a store you are allowed to use.';
    else {
        $open = $pdo->prepare("SELECT verification_number FROM stock_verifications WHERE store_id = ? AND status IN ('counting','submitted') LIMIT 1");
        $open->execute([$storeId]);
        if ($n = $open->fetchColumn()) $errors[] = "Count $n is still open for this store - finish or cancel it first.";
    }
    if (!$errors) {
        $remarks = post('remarks') ?: null;
        $id = db_transaction(function ($pdo) use ($storeId, $remarks, $me) {
            $pdo->prepare('INSERT INTO stock_verifications (verification_number, store_id, count_date, remarks, created_by) VALUES (?,?,?,?,?)')
                ->execute([temp_number(), $storeId, date('Y-m-d'), $remarks, $me['id']]);
            $id = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE stock_verifications SET verification_number = ? WHERE id = ?')->execute([doc_number('CNT', $id), $id]);
            $ins = $pdo->prepare('INSERT INTO stock_verification_items (verification_id, item_id, batch_no, expiry_date, system_qty) VALUES (?,?,?,?,?)');
            $stocks = $pdo->prepare('SELECT st.item_id, st.quantity FROM item_stocks st JOIN items i ON i.id = st.item_id WHERE st.store_id = ? AND st.quantity > 0 ORDER BY i.name');
            $stocks->execute([$storeId]);
            $bq = $pdo->prepare('SELECT batch_no, expiry_date, quantity FROM stock_batches WHERE item_id = ? AND store_id = ? AND quantity > 0 ORDER BY (expiry_date IS NULL), expiry_date, id');
            foreach ($stocks->fetchAll() as $s) {
                $bq->execute([$s['item_id'], $storeId]);
                $sum = 0.0;
                foreach ($bq->fetchAll() as $b) { $ins->execute([$id, $s['item_id'], $b['batch_no'], $b['expiry_date'], $b['quantity']]); $sum += (float)$b['quantity']; }
                $rest = round((float)$s['quantity'] - $sum, 3);
                if ($rest > 0) $ins->execute([$id, $s['item_id'], null, null, $rest]);     // stock that has no batch number
            }
            return $id;
        });
        audit('create', 'stock_verifications', $id);
        flash('success', 'Stock count started. Enter the physical quantities.');
        redirect('modules/count_view.php?id=' . $id);
    }
}

$page = max(1, (int)($_GET['page'] ?? 1)); $per = 20;
$total = (int)$pdo->query("SELECT COUNT(*) FROM stock_verifications WHERE store_id IN ($idList)")->fetchColumn();
$rows = $pdo->query("SELECT v.*, s.code AS store_code, s.name AS store, f.code AS factory, u.name AS creator,
        (SELECT COUNT(*) FROM stock_verification_items vi WHERE vi.verification_id = v.id) AS line_count,
        (SELECT COUNT(*) FROM stock_verification_items vi WHERE vi.verification_id = v.id AND vi.counted_qty IS NOT NULL AND ABS(vi.counted_qty - vi.system_qty) >= 0.0005) AS diff_count
        FROM stock_verifications v JOIN stores s ON s.id = v.store_id JOIN factories f ON f.id = s.factory_id JOIN users u ON u.id = v.created_by
        WHERE v.store_id IN ($idList) ORDER BY (v.status IN ('counting','submitted')) DESC, v.id DESC LIMIT $per OFFSET " . (($page - 1) * $per))->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Physical Stock Count</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<?php if (has_role('store_officer')): ?>
<section class="panel"><h3>Start a new count</h3>
    <form method="post" class="inline">
        <?= csrf_field() ?>
        <select name="store_id" required><option value="">-- store --</option>
            <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e(store_label($s)) ?></option><?php endforeach; ?></select>
        <input type="text" name="remarks" placeholder="Remarks (e.g. annual verification)" style="min-width:260px">
        <button onclick="return confirm('Start a count? A snapshot of the current system stock will be taken.')">Start Count</button>
    </form>
    <p class="muted">Best done when the store is quiet. Movements during the count are fine - only the <b>difference</b> between your count and the snapshot is adjusted.</p>
</section>
<?php endif; ?>
<section class="panel">
    <table><thead><tr><th>Count No.</th><th>Date</th><th>Store</th><th class="r">Lines</th><th class="r">Differences</th><th>Status</th><th>Started by</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
        <tr><td><?= e($r['verification_number']) ?></td><td><?= e(date('d-M-Y', strtotime($r['count_date']))) ?></td>
            <td><?= e($r['factory'] . ' / ' . $r['store_code']) ?></td><td class="r"><?= (int)$r['line_count'] ?></td>
            <td class="r <?= $r['diff_count'] ? 'danger-text' : '' ?>"><?= (int)$r['diff_count'] ?></td>
            <td><span class="tag st-<?= e($r['status'] === 'counting' ? 'pending' : ($r['status'] === 'submitted' ? 'pending_inspection' : $r['status'])) ?>"><?= e($r['status']) ?></span></td>
            <td><?= e($r['creator']) ?></td><td><a href="count_view.php?id=<?= (int)$r['id'] ?>">Open</a></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No counts yet.</td></tr><?php endif; ?></tbody></table>
    <?= pager($total, $per, $page) ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
