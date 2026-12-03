<?php
// STEP 5: View an indent + APPROVE / REJECT / CANCEL / ISSUE
//   pending  --approve (store_officer+, NOT the person who raised it)--> approved
//   pending  --reject--> rejected      pending --cancel (requester)--> cancelled
//   approved / partially_issued --issue (store_keeper+)--> partially_issued / issued
require_once __DIR__ . '/../includes/access.php';
require_once __DIR__ . '/../includes/stock.php';
require_login();
$pageTitle = 'Indent';
$activeMenu = 'indents.php';
$pdo = db();
$me = current_user();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

function load_indent(int $id): ?array {
    $st = db()->prepare('SELECT d.*, s.name AS store, s.code AS store_code, f.code AS factory, ru.name AS requester, au.name AS approver
        FROM indents d JOIN stores s ON s.id = d.store_id JOIN factories f ON f.id = s.factory_id
        JOIN users ru ON ru.id = d.requested_by LEFT JOIN users au ON au.id = d.approved_by WHERE d.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function load_lines(int $id, int $storeId): array {
    $st = db()->prepare('SELECT ii.*, i.code, i.name, i.uom, COALESCE(sk.quantity, 0) AS stock
        FROM indent_items ii JOIN items i ON i.id = ii.item_id
        LEFT JOIN item_stocks sk ON sk.item_id = ii.item_id AND sk.store_id = ?
        WHERE ii.indent_id = ? ORDER BY ii.id');
    $st->execute([$storeId, $id]);
    return $st->fetchAll();
}

$ind = load_indent($id);
if (!$ind || !can_use_store((int)$ind['store_id'])) { http_response_code(404); die('Indent not found.'); }
$lines = load_lines($id, (int)$ind['store_id']);
$errors = [];

$isOwn      = (int)$ind['requested_by'] === (int)$me['id'];
$canApprove = $ind['status'] === 'pending' && has_role('store_officer') && !$isOwn;
$canCancel  = $ind['status'] === 'pending' && ($isOwn || has_role('admin'));
$canIssue   = in_array($ind['status'], ['approved', 'partially_issued'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = post('action');
    try {
        // ---------------- APPROVE ----------------
        if ($action === 'approve' && $canApprove) {
            $appr = []; $sum = 0;
            foreach ($lines as $l) {
                $a = $_POST['approved'][$l['id']] ?? '';
                if (!is_numeric($a) || $a < 0 || round((float)$a, 3) > round((float)$l['requested_qty'], 3))
                    throw new StockException("{$l['name']}: approved quantity must be between 0 and " . fmt_qty($l['requested_qty']) . '.');
                $appr[$l['id']] = round((float)$a, 3); $sum += $appr[$l['id']];
            }
            if ($sum <= 0) throw new StockException('Approve at least one item, or reject the indent.');
            db_transaction(function ($pdo) use ($id, $appr, $me) {
                $c = $pdo->prepare('SELECT status FROM indents WHERE id = ? FOR UPDATE'); $c->execute([$id]);
                if ($c->fetchColumn() !== 'pending') throw new StockException('This indent is no longer pending.');
                $u = $pdo->prepare('UPDATE indent_items SET approved_qty = ? WHERE id = ?');
                foreach ($appr as $lineId => $q) $u->execute([$q, $lineId]);
                $pdo->prepare("UPDATE indents SET status = 'approved', approved_by = ? WHERE id = ?")->execute([$me['id'], $id]);
            });
            audit('indent_approve', 'indents', $id);
            flash('success', 'Indent approved. The store can now issue the material.');
            redirect('modules/indent_view.php?id=' . $id);

        // ---------------- REJECT ----------------
        } elseif ($action === 'reject' && $canApprove) {
            $why = str_cut(post('reason'), 100);
            if ($why === '') throw new StockException('Please write the reason for rejection.');
            db_transaction(function ($pdo) use ($id, $why, $me) {
                $c = $pdo->prepare('SELECT status FROM indents WHERE id = ? FOR UPDATE'); $c->execute([$id]);
                if ($c->fetchColumn() !== 'pending') throw new StockException('This indent is no longer pending.');
                $pdo->prepare("UPDATE indents SET status = 'rejected', approved_by = ?, remarks = LEFT(CONCAT_WS(' | ', remarks, ?), 255) WHERE id = ?")
                    ->execute([$me['id'], 'Rejected: ' . $why, $id]);
            });
            audit('indent_reject', 'indents', $id, $why);
            flash('warning', 'Indent rejected.');
            redirect('modules/indent_view.php?id=' . $id);

        // ---------------- CANCEL ----------------
        } elseif ($action === 'cancel' && $canCancel) {
            db_transaction(function ($pdo) use ($id) {
                $c = $pdo->prepare('SELECT status FROM indents WHERE id = ? FOR UPDATE'); $c->execute([$id]);
                if ($c->fetchColumn() !== 'pending') throw new StockException('This indent is no longer pending.');
                $pdo->prepare("UPDATE indents SET status = 'cancelled' WHERE id = ?")->execute([$id]);
            });
            audit('indent_cancel', 'indents', $id);
            flash('warning', 'Indent cancelled.');
            redirect('modules/indent_view.php?id=' . $id);

        // ---------------- ISSUE ----------------
        } elseif ($action === 'issue' && $canIssue) {
            $received = post('received_by');
            if ($received === '') throw new StockException('Enter the name of the person receiving the material.');
            $gate = isset($_POST['gate_pass']);
            $remarks = post('remarks') ?: null;
            $qtys = $_POST['issue'] ?? [];

            $issueId = db_transaction(function ($pdo) use ($id, $qtys, $received, $gate, $remarks, $me) {
                // lock the indent + its lines so two people cannot issue the same indent together
                $st = $pdo->prepare('SELECT * FROM indents WHERE id = ? FOR UPDATE'); $st->execute([$id]);
                $d = $st->fetch();
                if (!in_array($d['status'], ['approved', 'partially_issued'], true)) throw new StockException('This indent is not open for issue.');
                $st = $pdo->prepare('SELECT ii.*, i.name FROM indent_items ii JOIN items i ON i.id = ii.item_id WHERE ii.indent_id = ? ORDER BY ii.id FOR UPDATE');
                $st->execute([$id]);
                $ls = $st->fetchAll();

                $todo = [];
                foreach ($ls as $l) {
                    $q = $qtys[$l['id']] ?? '';
                    if ($q === '' || (is_numeric($q) && (float)$q == 0)) continue;
                    if (!is_numeric($q) || $q < 0) throw new StockException("{$l['name']}: invalid quantity.");
                    $q = round((float)$q, 3);
                    $pending = round((float)$l['approved_qty'] - (float)$l['issued_qty'], 3);
                    if ($q > $pending) throw new StockException(sprintf('%s: only %s is still pending to issue.', $l['name'], fmt_qty($pending)));
                    $todo[] = [$l, $q];
                }
                if (!$todo) throw new StockException('Enter a quantity to issue for at least one item.');

                $pdo->prepare('INSERT INTO issues (issue_number, indent_id, store_id, issue_date, received_by, remarks, issued_by) VALUES (?,?,?,?,?,?,?)')
                    ->execute([temp_number(), $id, $d['store_id'], date('Y-m-d'), $received, $remarks, $me['id']]);
                $issueId = (int)$pdo->lastInsertId();
                $issueNo = doc_number('ISS', $issueId);
                $pdo->prepare('UPDATE issues SET issue_number = ?, gate_pass_no = ? WHERE id = ?')
                    ->execute([$issueNo, $gate ? doc_number('GP', $issueId) : null, $issueId]);

                $insI = $pdo->prepare('INSERT INTO issue_items (issue_id, item_id, quantity) VALUES (?,?,?)');
                $updL = $pdo->prepare('UPDATE indent_items SET issued_qty = issued_qty + ? WHERE id = ?');
                foreach ($todo as [$l, $q]) {
                    stock_out_fefo('ISSUE_OUT', (int)$l['item_id'], (int)$d['store_id'], $q, (int)$me['id'], [
                        'ref_type' => 'issue', 'ref_id' => $issueId, 'remarks' => "Issue $issueNo / {$d['indent_number']}",
                    ]);
                    $insI->execute([$issueId, $l['item_id'], $q]);
                    $updL->execute([$q, $l['id']]);
                }
                // all approved lines fully issued?
                $open = $pdo->prepare('SELECT COUNT(*) FROM indent_items WHERE indent_id = ? AND approved_qty > 0 AND issued_qty < approved_qty');
                $open->execute([$id]);
                $pdo->prepare('UPDATE indents SET status = ? WHERE id = ?')->execute([$open->fetchColumn() > 0 ? 'partially_issued' : 'issued', $id]);
                return $issueId;
            });
            audit('issue', 'issues', $issueId, "indent $id");
            flash('success', 'Material issued and stock updated.');
            redirect('modules/issue_view.php?id=' . $issueId);

        } elseif ($action !== '') {
            throw new StockException('This action is not allowed for this indent (wrong status or permission).');
        }
    } catch (StockException $ex) {
        $errors[] = $ex->getMessage();
    }
    // reload after a failed attempt so the page shows the real current state
    $ind = load_indent($id); $lines = load_lines($id, (int)$ind['store_id']);
    $canApprove = $ind['status'] === 'pending' && has_role('store_officer') && !$isOwn;
    $canCancel  = $ind['status'] === 'pending' && ($isOwn || has_role('admin'));
    $canIssue   = in_array($ind['status'], ['approved', 'partially_issued'], true);
}

$st = $pdo->prepare('SELECT s.*, u.name AS issuer FROM issues s JOIN users u ON u.id = s.issued_by WHERE s.indent_id = ? ORDER BY s.id');
$st->execute([$id]);
$issues = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Indent <?= e($ind['indent_number']) ?> <span class="tag st-<?= e($ind['status']) ?>"><?= e(str_replace('_', ' ', $ind['status'])) ?></span></h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>

<section class="panel">
    <div class="kv">
        <div><b>Store</b><br><?= e($ind['factory'] . ' / ' . $ind['store_code'] . ' - ' . $ind['store']) ?></div>
        <div><b>Department</b><br><?= e($ind['department']) ?></div>
        <div><b>Raised by</b><br><?= e($ind['requester']) ?><br><small class="muted"><?= e(date('d-M-Y H:i', strtotime($ind['created_at']))) ?></small></div>
        <div><b><?= $ind['status'] === 'rejected' ? 'Rejected by' : 'Approved by' ?></b><br><?= e($ind['approver'] ?: '-') ?></div>
    </div>
    <?php if ($ind['remarks']): ?><p><b>Remarks:</b> <?= e($ind['remarks']) ?></p><?php endif; ?>
</section>

<form method="post" class="panel">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <table>
        <thead><tr><th>Item</th><th class="r">Requested</th>
            <th class="r"><?= $canApprove ? 'Approve Qty' : 'Approved' ?></th>
            <th class="r">Issued</th><th class="r">In Stock</th>
            <?php if ($canIssue): ?><th class="r">Issue Now</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($lines as $l):
            $pending = round((float)$l['approved_qty'] - (float)$l['issued_qty'], 3); ?>
            <tr>
                <td><?= e($l['code'] . ' - ' . $l['name']) ?></td>
                <td class="r"><?= fmt_qty($l['requested_qty']) ?> <?= e($l['uom']) ?></td>
                <?php if ($canApprove): ?>
                    <td class="r"><input class="qty" type="number" step="0.001" min="0" max="<?= e($l['requested_qty']) ?>"
                        name="approved[<?= (int)$l['id'] ?>]" value="<?= e($_POST['approved'][$l['id']] ?? $l['requested_qty']) ?>"></td>
                <?php else: ?>
                    <td class="r"><?= $l['approved_qty'] === null ? '-' : fmt_qty($l['approved_qty']) ?></td>
                <?php endif; ?>
                <td class="r"><?= fmt_qty($l['issued_qty']) ?></td>
                <td class="r <?= $l['stock'] < $l['requested_qty'] ? 'danger-text' : '' ?>"><?= fmt_qty($l['stock']) ?></td>
                <?php if ($canIssue): ?>
                    <td class="r"><?php if ($pending > 0): ?>
                        <input class="qty" type="number" step="0.001" min="0" max="<?= e($pending) ?>" name="issue[<?= (int)$l['id'] ?>]"
                               value="<?= e($_POST['issue'][$l['id']] ?? $pending) ?>"><br><small class="muted">pending <?= fmt_qty($pending) ?></small>
                        <?php else: ?><span class="muted">done</span><?php endif; ?></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($canApprove): ?>
        <p class="muted">Reduce "Approve Qty" to approve less than requested (use 0 to drop an item).</p>
        <p><button name="action" value="approve" onclick="return confirm('Approve this indent?')">Approve</button></p>
        <div class="formgrid"><div class="full"><label>Reason (required to reject)</label><input type="text" name="reason" maxlength="100"></div></div>
        <p><button name="action" value="reject" class="danger-btn" onclick="return confirm('Reject this indent?')">Reject</button></p>
    <?php elseif ($ind['status'] === 'pending' && $isOwn && has_role('store_officer')): ?>
        <p class="muted">You raised this indent, so another officer must approve it.</p>
    <?php elseif ($ind['status'] === 'pending'): ?>
        <p class="muted">Waiting for approval by a Store Officer.</p>
    <?php endif; ?>

    <?php if ($canIssue): ?>
        <div class="formgrid">
            <div><label>Received by (name / ID) *</label><input type="text" name="received_by" value="<?= e($_POST['received_by'] ?? '') ?>"></div>
            <div><label>Remarks</label><input type="text" name="remarks" value="<?= e($_POST['remarks'] ?? '') ?>"></div>
            <div class="full"><label class="plain"><input type="checkbox" name="gate_pass" value="1"<?= chk(isset($_POST['gate_pass'])) ?>> Material leaves the premises - generate Gate Pass number</label></div>
        </div>
        <p class="muted">Batch / expiry material is issued First-Expiry-First-Out. Expired batches are never issued.</p>
        <p><button name="action" value="issue" onclick="return confirm('Issue this material and reduce stock?')">Issue Material</button></p>
    <?php endif; ?>

    <?php if ($canCancel): ?>
        <p><button name="action" value="cancel" class="secondary" onclick="return confirm('Cancel this indent?')">Cancel Indent</button></p>
    <?php endif; ?>
    <p><a class="btn secondary" href="indents.php">&larr; Back to list</a></p>
</form>

<?php if ($issues): ?>
<section class="panel"><h3>Issues against this indent</h3>
    <table><thead><tr><th>Issue No.</th><th>Date</th><th>Received by</th><th>Gate Pass</th><th>Issued by</th><th></th></tr></thead><tbody>
    <?php foreach ($issues as $s): ?>
        <tr><td><?= e($s['issue_number']) ?></td><td><?= e(date('d-M-Y', strtotime($s['issue_date']))) ?></td><td><?= e($s['received_by']) ?></td>
            <td><?= e($s['gate_pass_no'] ?: '-') ?></td><td><?= e($s['issuer']) ?></td><td><a href="issue_view.php?id=<?= (int)$s['id'] ?>">Open / Print</a></td></tr>
    <?php endforeach; ?></tbody></table>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
