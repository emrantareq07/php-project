<?php
// STEP 4: Stock ledger - every movement (bin-card style history)
require_once __DIR__ . '/../includes/access.php';
require_login();
$pageTitle = 'Stock Ledger';
$pdo = db();

$stores = allowed_stores();
$ids = allowed_store_ids() ?: [0];
$storeId = (int)($_GET['store'] ?? 0);
$q = trim($_GET['q'] ?? '');
$type = $_GET['type'] ?? '';
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 50;

$where = 'l.store_id IN (' . implode(',', $ids) . ')';
$p = [];
if ($storeId && in_array($storeId, $ids, true)) { $where .= ' AND l.store_id = :s'; $p[':s'] = $storeId; }
if ($q !== '') { $where .= ' AND (i.code LIKE :q1 OR i.name LIKE :q2)'; $p[':q1'] = "%$q%"; $p[':q2'] = "%$q%"; }
if ($type !== '') { $where .= ' AND l.txn_type = :t'; $p[':t'] = $type; }
if ($from !== '' && strtotime($from)) { $where .= ' AND l.created_at >= :f'; $p[':f'] = $from . ' 00:00:00'; }
if ($to !== '' && strtotime($to))     { $where .= ' AND l.created_at <= :to'; $p[':to'] = $to . ' 23:59:59'; }

$st = $pdo->prepare("SELECT COUNT(*) FROM stock_ledgers l JOIN items i ON i.id = l.item_id WHERE $where");
$st->execute($p);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT l.*, i.code, i.name, i.uom, s.code AS store_code, u.name AS user_name
        FROM stock_ledgers l JOIN items i ON i.id = l.item_id JOIN stores s ON s.id = l.store_id JOIN users u ON u.id = l.created_by
        WHERE $where ORDER BY l.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p);
$rows = $st->fetchAll();

$types = ['OPENING','GRN_IN','ISSUE_OUT','TRANSFER_IN','TRANSFER_OUT','ADJUST_IN','ADJUST_OUT'];
require __DIR__ . '/../includes/header.php';
?>
<h2>Stock Ledger</h2>
<section class="panel">
    <form method="get" class="inline">
        <select name="store"><option value="0">All my stores</option>
            <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($storeId, $s['id']) ?>><?= e(store_label($s)) ?></option><?php endforeach; ?></select>
        <input type="text" name="q" placeholder="Item code / name" value="<?= e($q) ?>">
        <select name="type"><option value="">All types</option>
            <?php foreach ($types as $t): ?><option<?= sel($type, $t) ?>><?= e($t) ?></option><?php endforeach; ?></select>
        <input type="date" name="from" value="<?= e($from) ?>"> to <input type="date" name="to" value="<?= e($to) ?>">
        <button>Filter</button>
    </form>
    <table>
        <thead><tr><th>Date / Time</th><th>Store</th><th>Item</th><th>Type</th><th class="r">In</th><th class="r">Out</th><th class="r">Balance</th><th>Batch</th><th>Reference</th><th>By</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $in = substr($r['txn_type'], -3) === '_IN' || $r['txn_type'] === 'OPENING'; ?>
            <tr>
                <td><?= e(date('d-M-Y H:i', strtotime($r['created_at']))) ?></td><td><?= e($r['store_code']) ?></td>
                <td><?= e($r['code'] . ' - ' . $r['name']) ?></td><td><?= e($r['txn_type']) ?></td>
                <td class="r"><?= $in ? fmt_qty($r['quantity']) : '' ?></td>
                <td class="r"><?= !$in ? fmt_qty($r['quantity']) : '' ?></td>
                <td class="r"><b><?= fmt_qty($r['balance_after']) ?></b> <small><?= e($r['uom']) ?></small></td>
                <td><?= e($r['batch_no'] ?: '') ?></td><td><?= e($r['remarks']) ?></td><td><?= e($r['user_name']) ?></td>
            </tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="10" class="muted">No movements found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?= pager($total, $per, $page) ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
