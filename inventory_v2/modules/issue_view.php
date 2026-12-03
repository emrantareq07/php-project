<?php
// STEP 5: Printable Issue Slip (+ Gate Pass section when applicable)
require_once __DIR__ . '/../includes/access.php';
require_login();
$pageTitle = 'Issue Slip';
$activeMenu = 'issues.php';
$pdo = db();
$id = (int)($_GET['id'] ?? 0);

$st = $pdo->prepare('SELECT s.*, d.indent_number, d.department, d.remarks AS indent_remarks, st.name AS store, st.code AS store_code,
        f.code AS factory, f.name AS factory_name, u.name AS issuer, ap.name AS approver
        FROM issues s LEFT JOIN indents d ON d.id = s.indent_id
        JOIN stores st ON st.id = s.store_id JOIN factories f ON f.id = st.factory_id JOIN users u ON u.id = s.issued_by
        LEFT JOIN users ap ON ap.id = d.approved_by WHERE s.id = ?');
$st->execute([$id]);
$iss = $st->fetch();
if (!$iss || !can_use_store((int)$iss['store_id'])) { http_response_code(404); die('Issue not found.'); }

$st = $pdo->prepare('SELECT ii.*, i.code, i.name, i.uom FROM issue_items ii JOIN items i ON i.id = ii.item_id WHERE ii.issue_id = ? ORDER BY ii.id');
$st->execute([$id]);
$lines = $st->fetchAll();

// which batches were actually taken (from the ledger)
$st = $pdo->prepare("SELECT item_id, batch_no, expiry_date, quantity FROM stock_ledgers WHERE ref_type = 'issue' AND ref_id = ? ORDER BY id");
$st->execute([$id]);
$batches = [];
foreach ($st->fetchAll() as $b) $batches[$b['item_id']][] = $b;

require __DIR__ . '/../includes/header.php';
?>
<p class="noprint"><button onclick="window.print()">Print</button> <a class="btn secondary" href="issues.php">&larr; Issue register</a>
   <?php if ($iss['indent_id']): ?><a class="btn secondary" href="indent_view.php?id=<?= (int)$iss['indent_id'] ?>">Indent</a><?php endif; ?></p>

<section class="panel slip">
    <h2 style="text-align:center;margin-bottom:2px"><?= e($iss['factory_name']) ?></h2>
    <h3 style="text-align:center;margin-top:0">STORE ISSUE SLIP</h3>
    <div class="kv">
        <div><b>Issue No.</b><br><?= e($iss['issue_number']) ?></div>
        <div><b>Date</b><br><?= e(date('d-M-Y', strtotime($iss['issue_date']))) ?></div>
        <div><b>Store</b><br><?= e($iss['store_code'] . ' - ' . $iss['store']) ?></div>
        <div><b>Against Indent</b><br><?= e($iss['indent_number'] ?: '-') ?></div>
        <div><b>Department</b><br><?= e($iss['department'] ?: '-') ?></div>
        <div><b>Received by</b><br><?= e($iss['received_by'] ?: '-') ?></div>
    </div>
    <table style="margin-top:14px">
        <thead><tr><th>#</th><th>Item Code</th><th>Description</th><th>Batch (expiry)</th><th class="r">Quantity</th><th>Unit</th></tr></thead>
        <tbody>
        <?php $n = 0; foreach ($lines as $l): $n++; ?>
            <tr><td><?= $n ?></td><td><?= e($l['code']) ?></td><td><?= e($l['name']) ?></td>
                <td><?php foreach ($batches[$l['item_id']] ?? [] as $b): if ($b['batch_no']): ?>
                    <?= e($b['batch_no']) ?><?= $b['expiry_date'] ? ' (' . e(date('d-M-Y', strtotime($b['expiry_date']))) . ')' : '' ?>: <?= fmt_qty($b['quantity']) ?><br>
                <?php endif; endforeach; ?></td>
                <td class="r"><b><?= fmt_qty($l['quantity']) ?></b></td><td><?= e($l['uom']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($iss['remarks']): ?><p><b>Remarks:</b> <?= e($iss['remarks']) ?></p><?php endif; ?>
    <div class="sign">
        <div>Issued by<br><b><?= e($iss['issuer']) ?></b></div>
        <div>Approved by<br><b><?= e($iss['approver'] ?: '') ?></b></div>
        <div>Received by<br><b><?= e($iss['received_by']) ?></b></div>
    </div>

    <?php if ($iss['gate_pass_no']): ?>
    <div class="gatepass">
        <h3>GATE PASS &nbsp; <?= e($iss['gate_pass_no']) ?></h3>
        <p>Material listed above, issued under <b><?= e($iss['issue_number']) ?></b>, is permitted to leave the premises.
           Carried by: ____________________ &nbsp; Vehicle No.: ______________</p>
        <div class="sign"><div>Store Officer</div><div>Security Check</div></div>
    </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
