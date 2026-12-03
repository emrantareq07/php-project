<?php
// STEP 7: Stock transfer list
require_once __DIR__ . '/../includes/access.php';
require_login();
$pageTitle = 'Stock Transfers';
$pdo = db();
$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 20;

$ids = allowed_store_ids() ?: [0];
$idList = implode(',', $ids);
$where = "(t.from_store_id IN ($idList) OR t.to_store_id IN ($idList))";
$p = [];
$valid = ['pending', 'in_transit', 'received', 'cancelled'];
if (in_array($status, $valid, true)) { $where .= ' AND t.status = :st'; $p[':st'] = $status; }
if ($q !== '') { $where .= ' AND t.transfer_number LIKE :q'; $p[':q'] = "%$q%"; }

$st = $pdo->prepare("SELECT COUNT(*) FROM stock_transfers t WHERE $where");
$st->execute($p);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT t.*, fs.code AS from_code, ts.code AS to_code, ff.code AS from_fc, tf.code AS to_fc, u.name AS creator,
        (SELECT COUNT(*) FROM stock_transfer_items si WHERE si.transfer_id = t.id) AS line_count
        FROM stock_transfers t JOIN stores fs ON fs.id = t.from_store_id JOIN stores ts ON ts.id = t.to_store_id
        JOIN factories ff ON ff.id = fs.factory_id JOIN factories tf ON tf.id = ts.factory_id JOIN users u ON u.id = t.created_by
        WHERE $where ORDER BY (t.status = 'in_transit') DESC, t.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p);
$rows = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Stock Transfers between Stores</h2>
<section class="panel">
    <form method="get" class="inline">
        <input type="text" name="q" placeholder="Transfer no" value="<?= e($q) ?>">
        <select name="status"><option value="">All status</option>
            <?php foreach ($valid as $v): ?><option value="<?= e($v) ?>"<?= sel($status, $v) ?>><?= e(str_replace('_', ' ', $v)) ?></option><?php endforeach; ?></select>
        <button>Filter</button> <a class="btn" href="transfer_form.php">+ New Transfer</a>
    </form>
    <table>
        <thead><tr><th>Transfer No.</th><th>Date</th><th>From</th><th>To</th><th class="r">Lines</th><th>Status</th><th>Created by</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= e($r['transfer_number']) ?></td><td><?= e(date('d-M-Y', strtotime($r['created_at']))) ?></td>
                <td><?= e($r['from_fc'] . ' / ' . $r['from_code']) ?></td><td><?= e($r['to_fc'] . ' / ' . $r['to_code']) ?></td>
                <td class="r"><?= (int)$r['line_count'] ?></td>
                <td><span class="tag st-<?= e($r['status']) ?>"><?= e(str_replace('_', ' ', $r['status'])) ?></span></td>
                <td><?= e($r['creator']) ?></td><td><a href="transfer_view.php?id=<?= (int)$r['id'] ?>">Open</a></td></tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No transfers found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?= pager($total, $per, $page) ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
