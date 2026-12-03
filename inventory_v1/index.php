<?php
// STEP 2: Dashboard
require_once __DIR__ . '/includes/access.php';
require_login();
$pageTitle = 'Dashboard';
$pdo = db();
$u = current_user();

// Admin/manager see all factories; others see only their own factory (if assigned)
$factoryFilter = ''; $params = [];
if ($u['factory_id'] && !has_role('manager')) {
    $factoryFilter = ' AND s.factory_id = ?';
    $params[] = $u['factory_id'];
}

// Summary cards
$totalItems  = $pdo->query('SELECT COUNT(*) FROM items WHERE is_active = 1')->fetchColumn();
$st = $pdo->prepare("SELECT COUNT(*) FROM stores s WHERE s.is_active = 1 $factoryFilter");
$st->execute($params);
$totalStores = $st->fetchColumn();
$myStores = implode(',', allowed_store_ids() ?: [0]);
$pendingIndents = $pdo->query("SELECT COUNT(*) FROM indents WHERE status = 'pending' AND store_id IN ($myStores)")->fetchColumn();
$readyToIssue   = $pdo->query("SELECT COUNT(*) FROM indents WHERE status IN ('approved','partially_issued') AND store_id IN ($myStores)")->fetchColumn();
$pendingGrn     = $pdo->query("SELECT COUNT(*) FROM grns WHERE status = 'pending_inspection' AND store_id IN ($myStores)")->fetchColumn();
$inTransit      = $pdo->query("SELECT COUNT(*) FROM stock_transfers WHERE status = 'in_transit' AND to_store_id IN ($myStores)")->fetchColumn();
$countsOpen     = $pdo->query("SELECT COUNT(*) FROM stock_verifications WHERE status = 'submitted' AND store_id IN ($myStores)")->fetchColumn();
$expiring       = $pdo->query("SELECT COUNT(*) FROM stock_batches WHERE quantity > 0 AND expiry_date IS NOT NULL
                               AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY) AND store_id IN ($myStores)")->fetchColumn();

// Low stock items (total across stores <= reorder level)
$low = $pdo->query("
    SELECT i.code, i.name, i.uom, i.reorder_level, COALESCE(SUM(st.quantity),0) AS stock
    FROM items i
    LEFT JOIN item_stocks st ON st.item_id = i.id
    WHERE i.is_active = 1 AND i.reorder_level > 0
    GROUP BY i.id
    HAVING COALESCE(SUM(st.quantity),0) <= i.reorder_level
    ORDER BY COALESCE(SUM(st.quantity),0) / i.reorder_level ASC
    LIMIT 10")->fetchAll();

// Store overview
$st = $pdo->prepare("
    SELECT s.id, f.code AS factory, s.code, s.name, s.type,
           COUNT(st.id) AS item_lines, COALESCE(SUM(st.quantity),0) AS total_qty
    FROM stores s
    JOIN factories f ON f.id = s.factory_id
    LEFT JOIN item_stocks st ON st.store_id = s.id
    WHERE s.is_active = 1 $factoryFilter
    GROUP BY s.id
    ORDER BY f.code, s.code");
$st->execute($params);
$stores = $st->fetchAll();

// Recent transactions
$recent = $pdo->query("
    SELECT l.created_at, l.txn_type, l.quantity, l.balance_after,
           i.name AS item, s.name AS store, i.uom
    FROM stock_ledgers l
    JOIN items i ON i.id = l.item_id
    JOIN stores s ON s.id = l.store_id
    ORDER BY l.id DESC LIMIT 8")->fetchAll();

require __DIR__ . '/includes/header.php';
?>
<h2>Dashboard</h2>

<div class="cards">
    <div class="card"><div class="num"><?= (int)$totalStores ?></div><div>Active Stores</div></div>
    <div class="card"><div class="num"><?= (int)$totalItems ?></div><div>Items in Master</div></div>
    <a class="card warn" href="<?= url('modules/indents.php?status=pending') ?>"><div class="num"><?= (int)$pendingIndents ?></div><div>Indents to Approve</div></a>
    <a class="card warn" href="<?= url('modules/indents.php?status=approved') ?>"><div class="num"><?= (int)$readyToIssue ?></div><div>Approved - Ready to Issue</div></a>
    <a class="card warn" href="<?= url('modules/grn.php?status=pending_inspection') ?>"><div class="num"><?= (int)$pendingGrn ?></div><div>GRN Awaiting Inspection</div></a>
    <a class="card warn" href="<?= url('modules/transfers.php?status=in_transit') ?>"><div class="num"><?= (int)$inTransit ?></div><div>Transfers to Receive</div></a>
    <?php if (has_role('manager')): ?><a class="card warn" href="<?= url('modules/counts.php') ?>"><div class="num"><?= (int)$countsOpen ?></div><div>Stock Counts to Approve</div></a><?php endif; ?>
    <a class="card danger" href="<?= url('modules/batches.php?problem=1') ?>"><div class="num"><?= (int)$expiring ?></div><div>Batches Expired / Expiring (90d)</div></a>
    <div class="card danger"><div class="num"><?= count($low) ?></div><div>Low-Stock Items</div></div>
</div>

<div class="grid2">
    <section class="panel">
        <h3>Low Stock Alert</h3>
        <?php if (!$low): ?>
            <p class="muted">No items below reorder level.</p>
        <?php else: ?>
        <table>
            <thead><tr><th>Code</th><th>Item</th><th class="r">Stock</th><th class="r">Reorder</th></tr></thead>
            <tbody>
            <?php foreach ($low as $r): ?>
                <tr>
                    <td><?= e($r['code']) ?></td>
                    <td><?= e($r['name']) ?></td>
                    <td class="r danger-text"><?= fmt_qty($r['stock']) ?> <?= e($r['uom']) ?></td>
                    <td class="r"><?= fmt_qty($r['reorder_level']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h3>Recent Stock Transactions</h3>
        <?php if (!$recent): ?>
            <p class="muted">No transactions yet. They will appear after GRN / Issue steps.</p>
        <?php else: ?>
        <table>
            <thead><tr><th>Date</th><th>Type</th><th>Item</th><th class="r">Qty</th><th class="r">Balance</th></tr></thead>
            <tbody>
            <?php foreach ($recent as $r): ?>
                <tr>
                    <td><?= e(date('d-M H:i', strtotime($r['created_at']))) ?></td>
                    <td><?= e($r['txn_type']) ?></td>
                    <td><?= e($r['item']) ?> <small class="muted">(<?= e($r['store']) ?>)</small></td>
                    <td class="r"><?= fmt_qty($r['quantity']) ?> <?= e($r['uom']) ?></td>
                    <td class="r"><?= fmt_qty($r['balance_after']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>
</div>

<section class="panel">
    <h3>Store Overview</h3>
    <table>
        <thead><tr><th>Factory</th><th>Code</th><th>Store</th><th>Type</th><th class="r">Item Lines</th></tr></thead>
        <tbody>
        <?php foreach ($stores as $s): ?>
            <tr>
                <td><?= e($s['factory']) ?></td>
                <td><?= e($s['code']) ?></td>
                <td><?= e($s['name']) ?></td>
                <td><?= e(str_replace('_', ' ', $s['type'])) ?></td>
                <td class="r"><?= (int)$s['item_lines'] ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
