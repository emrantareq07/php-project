<?php
// sr_workflow.php
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit;
}

$pdo      = getFactoryPDO();
$empId    = $_SESSION['emp_id'] ?? '';
$addlRole = $_SESSION['addl_role'] ?? '';
$msg      = '';
$error    = '';

$isKeeperOrIncharge = str_starts_with($addlRole, 'store_keeper') || str_starts_with($addlRole, 'store_incharge');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        $pdo->beginTransaction();

        // PROCESS 1 - STEP 1: Dept User Initiates Digital SR
        if ($action === 'initiate_digital_sr') {
            $memoNo = 'SR-' . strtoupper($_SESSION['office_title']) . '-' . date('Ymd-His');
            $stmt = $pdo->prepare("INSERT INTO store_requisitions 
                (memo_no, sr_date, store_id, sr_mode, requisition_type, division_or_person_name, for_whom_needed, receiver_name, initiated_by_emp_id, status) 
                VALUES (?, ?, ?, 'DIGITAL', ?, ?, ?, ?, ?, 'PENDING_DEPT_HEAD')");
            $stmt->execute([
                $memoNo,
                $_POST['sr_date'],
                (int)$_POST['store_id'],
                $_POST['requisition_type'],
                trim($_POST['division_or_person_name']),
                trim($_POST['for_whom_needed']),
                trim($_POST['receiver_name']),
                $empId
            ]);
            $srId = (int)$pdo->lastInsertId();

            $addedCount = 0;
            $itemIds = $_POST['item_id'] ?? [];
            $qtys    = $_POST['qty_needed'] ?? [];
            $remarks = $_POST['remarks'] ?? [];

            $insLine = $pdo->prepare("INSERT INTO store_requisition_items (sr_id, item_id, qty_needed, remarks) VALUES (?, ?, ?, ?)");
            foreach ($itemIds as $idx => $iid) {
                $iid  = (int)$iid;
                $need = (float)($qtys[$idx] ?? 0);
                if ($iid > 0 && $need > 0) {
                    $insLine->execute([$srId, $iid, $need, trim($remarks[$idx] ?? '')]);
                    $addedCount++;
                }
            }

            if ($addedCount === 0) {
                throw new Exception("Please select at least one item with a quantity greater than 0.");
            }

            $msg = "Digital SR initiated! Auto-Generated Reference/Memo No: $memoNo";
        }

        // PROCESS 1 - STEP 2: Dept Head Approves SR
        elseif ($action === 'dept_head_approve' && $addlRole === 'dept_head') {
            $srId = (int)$_POST['sr_id'];
            $pdo->prepare("UPDATE store_requisitions SET status='APPROVED_DEPT_HEAD', dept_head_emp_id=?, dept_approved_at=NOW() WHERE id=?")
                ->execute([$empId, $srId]);
            $msg = "SR #$srId approved and sent to Store In-Charge.";
        }

        // PROCESS 1 - STEP 3: Store In-Charge Forwards to Designated Store Keeper
        elseif ($action === 'incharge_forward' && $addlRole === 'store_incharge') {
            $srId = (int)$_POST['sr_id'];
            $keeperEmpId = trim($_POST['keeper_emp_id']);
            $pdo->prepare("UPDATE store_requisitions SET status='FORWARDED_TO_KEEPER', store_incharge_emp_id=?, forwarded_to_keeper_emp_id=?, forwarded_at=NOW() WHERE id=?")
                ->execute([$empId, $keeperEmpId, $srId]);
            $msg = "SR #$srId forwarded to Store Keeper ($keeperEmpId).";
        }

        // PROCESS 1 - STEP 4: Designated Store Keeper Disburses Items
        elseif ($action === 'keeper_disburse' && $isKeeperOrIncharge) {
            $srId = (int)$_POST['sr_id'];
            $srStmt = $pdo->prepare("SELECT * FROM store_requisitions WHERE id = ? FOR UPDATE");
            $srStmt->execute([$srId]);
            $srRow = $srStmt->fetch();

            if (!$srRow) {
                throw new Exception("Store Requisition #$srId not found.");
            }

            $sriStmt  = $pdo->prepare("SELECT * FROM store_requisition_items WHERE id = ?");
            $itemStmt = $pdo->prepare("SELECT * FROM items WHERE id = ? FOR UPDATE");
            $updItem  = $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?");
            $updSri   = $pdo->prepare("UPDATE store_requisition_items SET qty_dispatched = ? WHERE id = ?");
            $insLed   = $pdo->prepare("INSERT INTO stock_ledger 
                (store_id, item_id, trans_date, trans_type, ref_memo_no, particulars, qty_in, qty_out, balance_qty, created_by) 
                VALUES (?, ?, CURDATE(), 'OUT_SR_DIGITAL', ?, ?, 0, ?, ?, ?)");

            foreach (($_POST['dispatch_qty'] ?? []) as $sriId => $dispQty) {
                $dispQty = (float)$dispQty;
                if ($dispQty <= 0) continue;

                $sriStmt->execute([(int)$sriId]);
                $sri = $sriStmt->fetch();
                if (!$sri) continue;

                $itemStmt->execute([(int)$sri['item_id']]);
                $item = $itemStmt->fetch();
                if (!$item) {
                    throw new Exception("Item not found.");
                }
                if ((float)$item['current_stock'] < $dispQty) {
                    throw new Exception("Insufficient stock for {$item['item_name']}. Available: {$item['current_stock']}.");
                }

                $newBal = (float)$item['current_stock'] - $dispQty;
                $updItem->execute([$newBal, (int)$item['id']]);
                $updSri->execute([$dispQty, (int)$sriId]);

                $insLed->execute([
                    (int)$srRow['store_id'],
                    (int)$item['id'],
                    $srRow['memo_no'],
                    "Issued to: {$srRow['division_or_person_name']}",
                    $dispQty,
                    $newBal,
                    $empId
                ]);
            }

            $pdo->prepare("UPDATE store_requisitions SET status='DISBURSED', disbursed_by_emp_id=?, disbursed_at=NOW() WHERE id=?")
                ->execute([$empId, $srId]);
            $msg = "SR {$srRow['memo_no']} disbursed and BIN Card updated.";
        }

        // PROCESS 2: Store Keeper / In-Charge Enters Manual Hard-Copy SR & Dispatches Immediately
        elseif ($action === 'hardcopy_sr_dispatch' && $isKeeperOrIncharge) {
            $memoNo  = strtoupper(trim($_POST['manual_memo_no']));
            $storeId = (int)$_POST['store_id'];
            $itemId  = (int)$_POST['item_id'];
            $dispQty = (float)$_POST['qty_dispatched'];

            if ($memoNo === '' || $itemId <= 0 || $dispQty <= 0) {
                throw new Exception("Memo No, Item, and a Dispatch Quantity greater than 0 are required.");
            }

            $itemStmt = $pdo->prepare("SELECT * FROM items WHERE id = ? FOR UPDATE");
            $itemStmt->execute([$itemId]);
            $item = $itemStmt->fetch();

            if (!$item) {
                throw new Exception("Selected item not found.");
            }
            if ((float)$item['current_stock'] < $dispQty) {
                throw new Exception("Insufficient stock for {$item['item_name']}. Available: {$item['current_stock']}.");
            }

            $stmt = $pdo->prepare("INSERT INTO store_requisitions 
                (memo_no, sr_date, store_id, sr_mode, requisition_type, division_or_person_name, for_whom_needed, receiver_name, initiated_by_emp_id, disbursed_by_emp_id, disbursed_at, status) 
                VALUES (?, ?, ?, 'HARD_COPY', ?, ?, ?, ?, ?, ?, NOW(), 'DISBURSED')");
            $stmt->execute([
                $memoNo,
                $_POST['sr_date'],
                $storeId,
                $_POST['requisition_type'],
                trim($_POST['division_or_person_name']),
                trim($_POST['for_whom_needed']),
                trim($_POST['receiver_name']),
                $empId,
                $empId
            ]);
            $srId = (int)$pdo->lastInsertId();

            $pdo->prepare("INSERT INTO store_requisition_items (sr_id, item_id, qty_needed, qty_dispatched, remarks) VALUES (?, ?, ?, ?, ?)")
                ->execute([$srId, $itemId, $dispQty, $dispQty, trim($_POST['remarks'] ?? '')]);

            $newBal = (float)$item['current_stock'] - $dispQty;
            $pdo->prepare("UPDATE items SET current_stock = ? WHERE id = ?")->execute([$newBal, $itemId]);

            $pdo->prepare("INSERT INTO stock_ledger 
                (store_id, item_id, trans_date, trans_type, ref_memo_no, particulars, qty_in, qty_out, balance_qty, created_by) 
                VALUES (?, ?, ?, 'OUT_SR_HARDCOPY', ?, ?, 0, ?, ?, ?)")
                ->execute([
                    $storeId,
                    $itemId,
                    $_POST['sr_date'],
                    $memoNo,
                    "Hard-Copy SR: " . trim($_POST['division_or_person_name']),
                    $dispQty,
                    $newBal,
                    $empId
                ]);

            $msg = "Hard-Copy SR '$memoNo' dispatched (-$dispQty) and BIN Card updated.";
        }

        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = "Error: " . $e->getMessage();
    }
}

$stores = $pdo->query("SELECT * FROM stores WHERE status=1 ORDER BY store_code ASC")->fetchAll();
$items  = $pdo->query("
    SELECT i.id, i.item_code, i.item_name, i.current_stock, u.symbol, s.store_code 
    FROM items i 
    JOIN units u ON i.unit_id = u.id 
    JOIN stores s ON i.store_id = s.id 
    WHERE i.status = 1
    ORDER BY s.store_code, i.item_name
")->fetchAll();
$srs    = $pdo->query("
    SELECT sr.*, s.store_name, s.store_keeper_emp_id 
    FROM store_requisitions sr 
    JOIN stores s ON sr.store_id = s.id 
    ORDER BY sr.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><title>Store Requisition (SR) Workflow</title></head>
<body style="font-family:Arial,sans-serif; margin:20px;">
<?php include 'includes/navbar.php'; ?>

<h2>Store Requisition (SR) — Process 1 (Digital) &amp; Process 2 (Hard-Copy)</h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
<?php if ($error): ?><p style="color:red; font-weight:bold;"><?= htmlspecialchars($error) ?></p><?php endif; ?>

<!-- PROCESS 1: Initiate Digital SR -->
<?php if (in_array($addlRole, ['dept_user', 'dept_head'], true)): ?>
<div style="border:1px solid #ccc; padding:15px; background:#f4f9ff; margin-bottom:20px;">
    <h3>Process 1: Initiate Online Store Requisition (Auto Memo No)</h3>
    <form method="POST">
        <input type="hidden" name="action" value="initiate_digital_sr">
        Store*: 
        <select name="store_id" required>
            <?php foreach ($stores as $s): ?>
                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['store_name']) ?></option>
            <?php endforeach; ?>
        </select>
        Date*: <input type="date" name="sr_date" value="<?= date('Y-m-d') ?>" required>
        Requisition Type*: 
        <select name="requisition_type">
            <option value="Department/Division">Department / Division</option>
            <option value="Person">Person</option>
        </select><br><br>
        Division / Department or Person Name*: <input type="text" name="division_or_person_name" placeholder="e.g. Mechanical (MTS)" required>
        For Whom Needed*: <input type="text" name="for_whom_needed" placeholder="e.g. Ammonia Compressor P-101" required>
        Receiver*: <input type="text" name="receiver_name" required><br><br>

        <table border="1" cellpadding="5" cellspacing="0" width="100%">
            <tr style="background:#eee;"><th>SL</th><th>Item / Spare Part (Live Stock Shown)</th><th>Quantity (Need)</th><th>Remarks</th></tr>
            <?php for ($r = 1; $r <= 3; $r++): ?>
            <tr>
                <td><?= $r ?></td>
                <td>
                    <select name="item_id[]">
                        <option value="0">-- Select Item --</option>
                        <?php foreach ($items as $it): ?>
                            <option value="<?= $it['id'] ?>">[<?= $it['store_code'] ?>] <?= htmlspecialchars($it['item_name'] . " (Avail: {$it['current_stock']} {$it['symbol']})") ?></option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td><input type="number" step="0.001" min="0" name="qty_needed[]"></td>
                <td><input type="text" name="remarks[]"></td>
            </tr>
            <?php endfor; ?>
        </table><br>
        <button type="submit">Initiate Store Requisition</button>
    </form>
</div>
<?php endif; ?>

<!-- PROCESS 2: Hard-Copy Paper SR Direct Dispatch -->
<?php if ($isKeeperOrIncharge): ?>
<div style="border:1px solid #ccc; padding:15px; background:#fff9f2; margin-bottom:20px;">
    <h3>Process 2: Hard-Copy (Manual) SR Counter Dispatch</h3>
    <form method="POST">
        <input type="hidden" name="action" value="hardcopy_sr_dispatch">
        Hard-Copy SR Memo No*: <input type="text" name="manual_memo_no" required>
        Date*: <input type="date" name="sr_date" value="<?= date('Y-m-d') ?>" required>
        Store*: 
        <select name="store_id" required>
            <?php foreach ($stores as $s): ?>
                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['store_name']) ?></option>
            <?php endforeach; ?>
        </select><br><br>
        Requisition Type: <select name="requisition_type"><option value="Department/Division">Department/Division</option><option value="Person">Person</option></select>
        Dept/Person Name*: <input type="text" name="division_or_person_name" required>
        For Whom Needed*: <input type="text" name="for_whom_needed" required>
        Receiver*: <input type="text" name="receiver_name" required><br><br>
        Item*: 
        <select name="item_id" required>
            <option value="">-- Select Item --</option>
            <?php foreach ($items as $it): ?>
                <option value="<?= $it['id'] ?>">[<?= $it['store_code'] ?>] <?= htmlspecialchars($it['item_name'] . " (Stock: {$it['current_stock']} {$it['symbol']})") ?></option>
            <?php endforeach; ?>
        </select>
        Quantity (Dispatch)*: <input type="number" step="0.001" min="0.001" name="qty_dispatched" required>
        Remarks: <input type="text" name="remarks">
        <button type="submit">Dispatch Hard-Copy SR</button>
    </form>
</div>
<?php endif; ?>

<!-- SR Tracking & Approval Queue -->
<h3>Store Requisition Queue &amp; Routing Status</h3>
<table border="1" cellpadding="6" cellspacing="0" width="100%" style="font-size:13px;">
    <tr style="background:#eee;">
        <th>Memo No</th><th>Date</th><th>Mode</th><th>Store</th><th>Dept / Person</th><th>For Whom</th><th>Status</th><th>Workflow Action</th>
    </tr>
    <?php foreach ($srs as $sr): ?>
    <tr>
        <td><strong><?= htmlspecialchars($sr['memo_no']) ?></strong></td>
        <td><?= htmlspecialchars($sr['sr_date']) ?></td>
        <td><?= htmlspecialchars($sr['sr_mode']) ?></td>
        <td><?= htmlspecialchars($sr['store_name']) ?></td>
        <td><?= htmlspecialchars($sr['division_or_person_name']) ?></td>
        <td><?= htmlspecialchars($sr['for_whom_needed']) ?></td>
        <td><strong><?= htmlspecialchars($sr['status']) ?></strong></td>
        <td>
            <?php if ($sr['status'] === 'PENDING_DEPT_HEAD' && $addlRole === 'dept_head'): ?>
                <form method="POST"><input type="hidden" name="action" value="dept_head_approve"><input type="hidden" name="sr_id" value="<?= $sr['id'] ?>"><button type="submit">Approve (Dept Head)</button></form>
            <?php elseif ($sr['status'] === 'APPROVED_DEPT_HEAD' && $addlRole === 'store_incharge'): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="incharge_forward">
                    <input type="hidden" name="sr_id" value="<?= $sr['id'] ?>">
                    <input type="hidden" name="keeper_emp_id" value="<?= htmlspecialchars($sr['store_keeper_emp_id']) ?>">
                    <button type="submit">Forward to <?= htmlspecialchars($sr['store_keeper_emp_id']) ?></button>
                </form>
            <?php elseif ($sr['status'] === 'FORWARDED_TO_KEEPER' && $isKeeperOrIncharge): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="keeper_disburse">
                    <input type="hidden" name="sr_id" value="<?= $sr['id'] ?>">
                    <?php
                    $lineStmt = $pdo->prepare("SELECT sri.*, i.item_name FROM store_requisition_items sri JOIN items i ON sri.item_id=i.id WHERE sri.sr_id=?");
                    $lineStmt->execute([(int)$sr['id']]);
                    $lines = $lineStmt->fetchAll();
                    foreach ($lines as $ln):
                    ?>
                        <?= htmlspecialchars($ln['item_name']) ?> (Need: <?= $ln['qty_needed'] ?>):
                        <input type="number" step="0.001" min="0" name="dispatch_qty[<?= $ln['id'] ?>]" value="<?= $ln['qty_needed'] ?>" style="width:70px;">
                    <?php endforeach; ?>
                    <button type="submit">Disburse</button>
                </form>
            <?php else: ?>
                -
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
</body>
</html>