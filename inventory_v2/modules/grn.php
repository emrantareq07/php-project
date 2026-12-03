<?php
// STEP 4: GRN list
require_once __DIR__ . '/../includes/access.php';
require_login();
$pageTitle = 'GRN';
$pdo = db();

$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 20;

$ids = allowed_store_ids();
if (!$ids) $ids = [0];
$where = 'g.store_id IN (' . implode(',', $ids) . ')';
$p = [];
if (in_array($status, ['pending_inspection', 'accepted', 'rejected'], true)) { $where .= ' AND g.status = :st'; $p[':st'] = $status; }
if ($q !== '') { $where .= ' AND (g.grn_number LIKE :q1 OR g.challan_no LIKE :q2 OR v.name LIKE :q3)'; $p[':q1'] = $p[':q2'] = $p[':q3'] = "%$q%"; }

$st = $pdo->prepare("SELECT COUNT(*) FROM grns g LEFT JOIN vendors v ON v.id = g.vendor_id WHERE $where");
$st->execute($p);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT g.*, v.name AS vendor, s.name AS store, f.code AS factory, u.name AS creator,
        (SELECT COUNT(*) FROM grn_items gi WHERE gi.grn_id = g.id) AS line_count
        FROM grns g
        JOIN stores s ON s.id = g.store_id JOIN factories f ON f.id = s.factory_id
        JOIN users u ON u.id = g.created_by
        LEFT JOIN vendors v ON v.id = g.vendor_id
        WHERE $where ORDER BY g.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p);
$rows = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>GRN - Goods Receipt Notes</h2>
<section class="panel">
    <form method="get" class="inline">
        <input type="text" name="q" placeholder="GRN no / challan / vendor" value="<?= e($q) ?>">
        <select name="status">
            <option value="">All status</option>
            <option value="pending_inspection"<?= sel($status, 'pending_inspection') ?>>Pending inspection</option>
            <option value="accepted"<?= sel($status, 'accepted') ?>>Accepted</option>
            <option value="rejected"<?= sel($status, 'rejected') ?>>Rejected</option>
        </select>
        <button>Filter</button> <a class="btn" href="grn_form.php">+ New GRN</a>
    </form>
    <table>
        <thead><tr><th>GRN No.</th><th>Date</th><th>Store</th><th>Vendor</th><th>Challan</th><th class="r">Lines</th><th>Status</th><th>Created by</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= e($r['grn_number']) ?></td><td><?= e(date('d-M-Y', strtotime($r['received_date']))) ?></td>
                <td><?= e($r['factory'] . ' / ' . $r['store']) ?></td><td><?= e($r['vendor']) ?></td><td><?= e($r['challan_no']) ?></td>
                <td class="r"><?= (int)$r['line_count'] ?></td>
                <td><span class="tag st-<?= e($r['status']) ?>"><?= e(str_replace('_', ' ', $r['status'])) ?></span></td>
                <td><?= e($r['creator']) ?></td>
                <td><a href="grn_view.php?id=<?= (int)$r['id'] ?>">Open</a></td>
            </tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="muted">No GRN found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?= pager($total, $per, $page) ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
