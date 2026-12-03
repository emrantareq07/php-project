<?php
// approve_sr.php
require_once 'config/db.php';

if ($_SESSION['role'] !== 'user' || $_SESSION['addl_role'] !== 'dept_head') {
    die("Access Denied: Only Department Heads can approve SRs.");
}

$pdo = getFactoryPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sr_id  = (int)$_POST['sr_id'];
    $decision = $_POST['decision'] === 'APPROVE' ? 'APPROVED' : 'REJECTED';

    $stmt = $pdo->prepare("UPDATE store_requisitions 
        SET status = ?, approved_by_emp_id = ? 
        WHERE id = ? AND status = 'PENDING_APPROVAL'");
    $stmt->execute([$decision, $_SESSION['emp_id'], $sr_id]);
    $msg = "SR #$sr_id marked as $decision.";
}

$pendingSRs = $pdo->query("
    SELECT sr.*, GROUP_CONCAT(CONCAT(i.item_name, ' (', sri.requested_qty, ' ', i.unit, ')') SEPARATOR '<br>') AS item_list
    FROM store_requisitions sr
    JOIN store_requisition_items sri ON sr.id = sri.sr_id
    JOIN items i ON sri.item_id = i.id
    WHERE sr.sr_mode = 'DIGITAL' AND sr.status = 'PENDING_APPROVAL'
    GROUP BY sr.id
    ORDER BY sr.created_at ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><title>Department Head SR Approval Queue</title></head>
<body>
    <h2>Pending Digital SRs for Approval — <?= htmlspecialchars($_SESSION['office_title']) ?></h2>
    <?php if ($msg): ?><p style="color:green;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

    <table border="1" cellpadding="6" cellspacing="0">
        <tr>
            <th>SR No</th><th>Date</th><th>Department</th><th>Requested By</th><th>Purpose</th><th>Items Requested</th><th>Action</th>
        </tr>
        <?php foreach ($pendingSRs as $sr): ?>
        <tr>
            <td><strong><?= htmlspecialchars($sr['sr_no']) ?></strong></td>
            <td><?= htmlspecialchars($sr['sr_date']) ?></td>
            <td><?= htmlspecialchars($sr['department']) ?></td>
            <td><?= htmlspecialchars($sr['requested_by_emp_id']) ?></td>
            <td><?= htmlspecialchars($sr['purpose']) ?></td>
            <td><?= $sr['item_list'] ?></td>
            <td>
                <form method="POST" style="display:inline;">
                    <input type="hidden" name="sr_id" value="<?= $sr['id'] ?>">
                    <button type="submit" name="decision" value="APPROVE">Approve</button>
                    <button type="submit" name="decision" value="REJECT">Reject</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$pendingSRs): ?><tr><td colspan="7">No pending SRs awaiting approval.</td></tr><?php endif; ?>
    </table>
</body>
</html>