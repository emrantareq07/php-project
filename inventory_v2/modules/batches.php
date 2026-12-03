<?php
// STEP 5: Batch & expiry report - what is expired / about to expire
require_once __DIR__ . '/../includes/access.php';
require_login();
$pageTitle = 'Batch & Expiry';
$pdo = db();

$stores = allowed_stores();
$ids = allowed_store_ids() ?: [0];
$storeId = (int)($_GET['store'] ?? 0);
$days = max(1, (int)($_GET['days'] ?? 90));
$onlyProblem = isset($_GET['problem']);

$where = 'b.quantity > 0 AND b.store_id IN (' . implode(',', $ids) . ')';
$p = [];
if ($storeId && in_array($storeId, $ids, true)) { $where .= ' AND b.store_id = :s'; $p[':s'] = $storeId; }
if ($onlyProblem) { $where .= ' AND b.expiry_date IS NOT NULL AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ' . $days . ' DAY)'; }

$st = $pdo->prepare("SELECT b.*, i.code, i.name, i.uom, s.code AS store_code, DATEDIFF(b.expiry_date, CURDATE()) AS days_left
        FROM stock_batches b JOIN items i ON i.id = b.item_id JOIN stores s ON s.id = b.store_id
        WHERE $where ORDER BY (b.expiry_date IS NULL), b.expiry_date, i.name LIMIT 500");
$st->execute($p);
$rows = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Batch &amp; Expiry</h2>
<section class="panel">
    <form method="get" class="inline">
        <select name="store"><option value="0">All my stores</option>
            <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($storeId, $s['id']) ?>><?= e(store_label($s)) ?></option><?php endforeach; ?></select>
        <label class="plain"><input type="checkbox" name="problem" value="1"<?= chk($onlyProblem) ?>> Expired or expiring within</label>
        <input type="number" name="days" value="<?= (int)$days ?>" style="width:80px"> days
        <button>Show</button>
    </form>
    <table>
        <thead><tr><th>Store</th><th>Item</th><th>Batch</th><th>Expiry</th><th class="r">Days left</th><th class="r">Quantity</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r):
            $d = $r['days_left'];
            if ($r['expiry_date'] === null) { $tag = '<span class="tag">no expiry</span>'; }
            elseif ($d < 0) { $tag = '<span class="tag off">EXPIRED - do not issue</span>'; }
            elseif ($d <= 90) { $tag = '<span class="tag st-pending_inspection">expiring soon</span>'; }
            else { $tag = '<span class="tag st-accepted">ok</span>'; } ?>
            <tr><td><?= e($r['store_code']) ?></td><td><?= e($r['code'] . ' - ' . $r['name']) ?></td><td><?= e($r['batch_no']) ?></td>
                <td><?= $r['expiry_date'] ? e(date('d-M-Y', strtotime($r['expiry_date']))) : '-' ?></td>
                <td class="r <?= ($d !== null && $d < 0) ? 'danger-text' : '' ?>"><?= $d === null ? '-' : (int)$d ?></td>
                <td class="r"><?= fmt_qty($r['quantity']) ?> <?= e($r['uom']) ?></td><td><?= $tag ?></td></tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">No batches found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
