<?php
// STEP 5: Indent (material requisition) list
require_once __DIR__ . '/../includes/access.php';
require_login();
$pageTitle = 'Indents';
$pdo = db();

$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 20;

$ids = allowed_store_ids() ?: [0];
$where = 'd.store_id IN (' . implode(',', $ids) . ')';
$p = [];
$valid = ['pending','approved','partially_issued','issued','rejected','cancelled'];
if (in_array($status, $valid, true)) { $where .= ' AND d.status = :st'; $p[':st'] = $status; }
if ($q !== '') { $where .= ' AND (d.indent_number LIKE :q1 OR d.department LIKE :q2)'; $p[':q1'] = $p[':q2'] = "%$q%"; }

$st = $pdo->prepare("SELECT COUNT(*) FROM indents d WHERE $where");
$st->execute($p);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT d.*, s.code AS store_code, s.name AS store, f.code AS factory, u.name AS requester,
        (SELECT COUNT(*) FROM indent_items ii WHERE ii.indent_id = d.id) AS line_count
        FROM indents d JOIN stores s ON s.id = d.store_id JOIN factories f ON f.id = s.factory_id
        JOIN users u ON u.id = d.requested_by
        WHERE $where ORDER BY (d.status = 'pending') DESC, d.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p);
$rows = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Indents (Material Requisitions)</h2>
<section class="panel">
    <form method="get" class="inline">
        <input type="text" name="q" placeholder="Indent no / department" value="<?= e($q) ?>">
        <select name="status"><option value="">All status</option>
            <?php foreach ($valid as $v): ?><option value="<?= e($v) ?>"<?= sel($status, $v) ?>><?= e(str_replace('_', ' ', $v)) ?></option><?php endforeach; ?></select>
        <button>Filter</button> <a class="btn" href="indent_form.php">+ New Indent</a>
    </form>
    <table>
        <thead><tr><th>Indent No.</th><th>Date</th><th>Store</th><th>Department</th><th class="r">Lines</th><th>Status</th><th>Raised by</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= e($r['indent_number']) ?></td><td><?= e(date('d-M-Y', strtotime($r['created_at']))) ?></td>
                <td><?= e($r['factory'] . ' / ' . $r['store_code']) ?></td><td><?= e($r['department']) ?></td>
                <td class="r"><?= (int)$r['line_count'] ?></td>
                <td><span class="tag st-<?= e($r['status']) ?>"><?= e(str_replace('_', ' ', $r['status'])) ?></span></td>
                <td><?= e($r['requester']) ?></td>
                <td><a href="indent_view.php?id=<?= (int)$r['id'] ?>">Open</a></td>
            </tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No indents found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?= pager($total, $per, $page) ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
