<?php
// factory_dashboard.php (v2 Schema Compatible)
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit;
}

if (($_SESSION['addl_role'] ?? '') === 'ho_viewer') {
    header("Location: ho_dashboard.php");
    exit;
}

$pdo = getFactoryPDO();
$addlRole = $_SESSION['addl_role'] ?? 'viewer';
$empId    = $_SESSION['emp_id'] ?? '';

// 1. KPI Queries (Updated for v2 Tables)
$totalItems = (int)$pdo->query("SELECT COUNT(*) FROM items WHERE status = 1")->fetchColumn();

$lowStockCount = (int)$pdo->query("
    SELECT COUNT(*) FROM items WHERE status = 1 AND current_stock <= reorder_level
")->fetchColumn();

$pendingDeptHeadCount = (int)$pdo->query("
    SELECT COUNT(*) FROM store_requisitions 
    WHERE sr_mode = 'DIGITAL' AND status = 'PENDING_DEPT_HEAD'
")->fetchColumn();

$pendingInchargeCount = (int)$pdo->query("
    SELECT COUNT(*) FROM store_requisitions 
    WHERE sr_mode = 'DIGITAL' AND status = 'APPROVED_DEPT_HEAD'
")->fetchColumn();

$readyToDisburseCount = (int)$pdo->query("
    SELECT COUNT(*) FROM store_requisitions 
    WHERE sr_mode = 'DIGITAL' AND status = 'FORWARDED_TO_KEEPER'
")->fetchColumn();

$expiringCount = (int)$pdo->query("
    SELECT COUNT(*) FROM purchase_order_items 
    WHERE expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY)
")->fetchColumn();

// 2. Store-Wise Inventory Summary
$storeSummary = $pdo->query("
    SELECT s.id, s.store_code, s.store_name, s.store_incharge_emp_id, s.store_keeper_emp_id,
           COUNT(i.id) AS item_count,
           COALESCE(SUM(CASE WHEN i.current_stock <= i.reorder_level THEN 1 ELSE 0 END), 0) AS low_count
    FROM stores s
    LEFT JOIN items i ON s.id = i.store_id AND i.status = 1
    WHERE s.status = 1
    GROUP BY s.id
    ORDER BY s.id ASC
")->fetchAll();

// 3. Recent 10 Stock Movements (BIN Card & Kardex Ledger)
$recentLedger = $pdo->query("
    SELECT l.trans_date, l.trans_type, l.ref_memo_no, l.po_no, l.particulars,
           l.qty_in, l.qty_out, l.balance_qty,
           i.item_code, i.item_name, u.symbol AS unit
    FROM stock_ledger l
    JOIN items i ON l.item_id = i.id
    JOIN units u ON i.unit_id = u.id
    ORDER BY l.id DESC LIMIT 10
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title><?= htmlspecialchars($_SESSION['office_title']) ?> — Inventory Dashboard</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f4f6f8; }
        .kpis { display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 20px; }
        .kpi { background: #fff; border: 1px solid #ddd; padding: 15px; flex: 1; min-width: 165px; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); }
        .kpi h3 { margin: 0; font-size: 26px; color: #1b365d; }
        .kpi p { margin: 6px 0 0; color: #555; font-size: 13px; }
        .quick-actions { background: #fff; border: 1px solid #ddd; padding: 12px 15px; margin-bottom: 20px; border-radius: 6px; display: flex; gap: 10px; flex-wrap: wrap; }
        .btn { padding: 8px 14px; background: #005f73; color: #fff; text-decoration: none; border-radius: 4px; font-size: 13px; font-weight: bold; }
        .btn-alert { background: #ae2012; }
        .panel { background: #fff; border: 1px solid #ddd; padding: 15px; margin-bottom: 20px; border-radius: 6px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ddd; padding: 7px; text-align: left; }
        th { background: #f0f2f5; }
    </style>
</head>
<body>

<?php include 'includes/navbar.php'; ?>

<!-- Role-Specific Quick Action Buttons -->
<div class="quick-actions">
    <a class="btn" href="item_master.php">Item Master Catalog</a>

    <?php if (str_starts_with($addlRole, 'store_keeper')): ?>
        <a class="btn" href="purchase_order.php">+ Receive PO / QC (MRR)</a>
        <a class="btn" href="direct_purchase.php">+ Direct Purchase</a>
        <a class="btn <?= $readyToDisburseCount > 0 ? 'btn-alert' : '' ?>" href="sr_workflow.php">
            Store Requisition &amp; Dispatch (<?= $readyToDisburseCount ?> Ready)
        </a>
    <?php endif; ?>

    <?php if ($addlRole === 'store_incharge'): ?>
        <a class="btn <?= $pendingInchargeCount > 0 ? 'btn-alert' : '' ?>" href="sr_workflow.php">
            Forward Approved SRs to Keepers (<?= $pendingInchargeCount ?>)
        </a>
    <?php endif; ?>

    <?php if ($addlRole === 'dept_user' || $addlRole === 'dept_head'): ?>
        <a class="btn" href="sr_workflow.php">+ Initiate Online SR</a>
    <?php endif; ?>

    <?php if ($addlRole === 'dept_head'): ?>
        <a class="btn <?= $pendingDeptHeadCount > 0 ? 'btn-alert' : '' ?>" href="sr_workflow.php">
            Approve Dept SRs (<?= $pendingDeptHeadCount ?>)
        </a>
    <?php endif; ?>

    <a class="btn" href="bin_kardex.php">BIN Card &amp; Kardex</a>
</div>

<!-- KPI Summary Cards -->
<div class="kpis">
    <div class="kpi">
        <h3><?= $totalItems ?></h3>
        <p>Active Catalog Items</p>
    </div>
    <div class="kpi">
        <h3 style="color:<?= $lowStockCount > 0 ? '#ae2012' : '#1b365d' ?>;"><?= $lowStockCount ?></h3>
        <p>Low-Stock / Reorder Alerts</p>
    </div>
    <div class="kpi">
        <h3><?= $pendingDeptHeadCount ?></h3>
        <p>SRs Awaiting Dept Head</p>
    </div>
    <div class="kpi">
        <h3><?= $pendingInchargeCount ?></h3>
        <p>SRs Awaiting Store In-Charge</p>
    </div>
    <div class="kpi">
        <h3 style="color:<?= $readyToDisburseCount > 0 ? '#0a9396' : '#1b365d' ?>;"><?= $readyToDisburseCount ?></h3>
        <p>SRs Ready for Keeper Issue</p>
    </div>
    <div class="kpi">
        <h3 style="color:<?= $expiringCount > 0 ? '#ca6702' : '#1b365d' ?>;"><?= $expiringCount ?></h3>
        <p>Meds/Chemicals Expiring (&le;90d)</p>
    </div>
</div>

<!-- Store-Wise Overview -->
<div class="panel">
    <h3>Store-Wise Inventory Summary — <?= htmlspecialchars($_SESSION['office_title']) ?></h3>
    <table>
        <tr>
            <th>Store Code</th><th>Store / Godown Name</th><th>Store In-Charge</th>
            <th>Designated Keeper</th><th>Catalog Items</th><th>Low-Stock Items</th><th>Action</th>
        </tr>
        <?php foreach ($storeSummary as $st): ?>
        <tr>
            <td><strong><?= htmlspecialchars($st['store_code']) ?></strong></td>
            <td><?= htmlspecialchars($st['store_name']) ?></td>
            <td><?= htmlspecialchars($st['store_incharge_emp_id']) ?></td>
            <td><?= htmlspecialchars($st['store_keeper_emp_id']) ?></td>
            <td><?= $st['item_count'] ?></td>
            <td style="color:<?= $st['low_count'] > 0 ? 'red' : 'inherit' ?>;">
                <strong><?= $st['low_count'] ?></strong>
            </td>
            <td><a href="item_master.php">View Items</a></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>

<!-- Recent BIN Card / Kardex Transactions -->
<div class="panel">
    <h3>Recent BIN Card &amp; Kardex Movements (Last 10)</h3>
    <table>
        <tr>
            <th>Date</th><th>Type</th><th>Ref / Memo No</th><th>PO No</th>
            <th>Item Code</th><th>Item Name</th><th>Particulars</th>
            <th>Qty IN</th><th>Qty OUT</th><th>Balance</th>
        </tr>
        <?php foreach ($recentLedger as $rl): ?>
        <tr>
            <td><?= htmlspecialchars($rl['trans_date']) ?></td>
            <td><?= htmlspecialchars($rl['trans_type']) ?></td>
            <td><strong><?= htmlspecialchars($rl['ref_memo_no']) ?></strong></td>
            <td><?= htmlspecialchars($rl['po_no'] ?: '-') ?></td>
            <td><?= htmlspecialchars($rl['item_code']) ?></td>
            <td><?= htmlspecialchars($rl['item_name']) ?></td>
            <td><?= htmlspecialchars($rl['particulars']) ?></td>
            <td style="color:green;"><?= $rl['qty_in'] > 0 ? '+' . $rl['qty_in'] : '-' ?></td>
            <td style="color:red;"><?= $rl['qty_out'] > 0 ? '-' . $rl['qty_out'] : '-' ?></td>
            <td><strong><?= $rl['balance_qty'] . ' ' . $rl['unit'] ?></strong></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$recentLedger): ?>
            <tr><td colspan="10">No stock ledger entries recorded yet.</td></tr>
        <?php endif; ?>
    </table>
</div>

</body>
</html>