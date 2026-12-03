<?php
// STEP 5: Issue register (list of every issue made)
require_once __DIR__ . '/../includes/access.php';
require_login();
$pageTitle = 'Issues';
$pdo = db();

$q = trim($_GET['q'] ?? '');
$from = $_GET['from'] ?? ''; $to = $_GET['to'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 20;

$ids = allowed_store_ids() ?: [0];
$where = 's.store_id IN (' . implode(',', $ids) . ')';
$p = [];
if ($q !== '') {
    $where .= ' AND (s.issue_number LIKE :q1 OR s.gate_pass_no LIKE :q2 OR d.indent_number LIKE :q3 OR d.department LIKE :q4 OR s.received_by LIKE :q5)';
    foreach (['q1','q2','q3','q4','q5'] as $k) $p[":$k"] = "%$q%";
}
if ($from !== '' && strtotime($from)) { $where .= ' AND s.issue_date >= :f'; $p[':f'] = $from; }
if ($to !== '' && strtotime($to))     { $where .= ' AND s.issue_date <= :t'; $p[':t'] = $to; }

$st = $pdo->prepare("SELECT COUNT(*) FROM issues s LEFT JOIN indents d ON d.id = s.indent_id WHERE $where");
$st->execute($p);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT s.*, d.indent_number, d.department, st.code AS store_code, f.code AS factory, u.name AS issuer,
        (SELECT COUNT(*) FROM issue_items ii WHERE ii.issue_id = s.id) AS line_count
        FROM issues s LEFT JOIN indents d ON d.id = s.indent_id
        JOIN stores st ON st.id = s.store_id JOIN factories f ON f.id = st.factory_id JOIN users u ON u.id = s.issued_by
        WHERE $where ORDER BY s.id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($p);
$rows = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Issue Register</h2>
<section class="panel">
    <form method="get" class="inline">
        <input type="text" name="q" placeholder="Issue / gate pass / indent / dept / receiver" value="<?= e($q) ?>">
        <input type="date" name="from" value="<?= e($from) ?>"> to <input type="date" name="to" value="<?= e($to) ?>">
        <button>Filter</button> <span class="muted">Issues are made from an approved indent: open it from the Indent list.</span>
    </form>
    <table>
        <thead><tr><th>Issue No.</th><th>Date</th><th>Store</th><th>Indent</th><th>Department</th><th>Received by</th><th>Gate Pass</th><th class="r">Lines</th><th>Issued by</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= e($r['issue_number']) ?></td><td><?= e(date('d-M-Y', strtotime($r['issue_date']))) ?></td>
                <td><?= e($r['factory'] . ' / ' . $r['store_code']) ?></td><td><?= e($r['indent_number']) ?></td><td><?= e($r['department']) ?></td>
                <td><?= e($r['received_by']) ?></td><td><?= e($r['gate_pass_no'] ?: '-') ?></td>
                <td class="r"><?= (int)$r['line_count'] ?></td><td><?= e($r['issuer']) ?></td>
                <td><a href="issue_view.php?id=<?= (int)$r['id'] ?>">Open / Print</a></td></tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="10" class="muted">No issues found.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?= pager($total, $per, $page) ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
