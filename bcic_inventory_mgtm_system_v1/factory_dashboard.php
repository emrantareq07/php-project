<?php
// factory_dashboard.php
require_once 'config/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit;
}

$pdo = getFactoryPDO();
$addlRole = $_SESSION['addl_role'] ?? 'viewer';

// KPI Queries
$totalItems = (int)$pdo->query("SELECT COUNT(*) FROM items")->fetchColumn();

$lowStockCount = (int)$pdo->query("
    SELECT COUNT(*) FROM items WHERE current_stock <= reorder_level
")->fetchColumn();

$pendingApprovalCount = (int)$pdo->query("
    SELECT COUNT(*) FROM store_requisitions WHERE sr_mode = 'DIGITAL' AND status = 'PENDING_APPROVAL'
")->fetchColumn();

$readyToIssueCount = (int)$pdo->query("
    SELECT COUNT(*) FROM store_requisitions WHERE sr_mode = 'DIGITAL' AND status = 'APPROVED'
")->fetchColumn();

$expiringCount = (int)$pdo->query("
    SELECT COUNT(*) FROM stock_receipt_items 
    WHERE expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY)
")->fetchColumn();

// Store-wise Item Summary
$storeSummary = $pdo->query("
    SELECT s.store_code, s.store_name, COUNT(i.id) AS item_count,
           SUM(CASE WHEN i.current_stock <= i.reorder_level THEN 1 ELSE 0 END) AS low_count
    FROM stores s
    LEFT JOIN items i ON s.id = i.store_id
    GROUP BY s.id
    ORDER BY s.id ASC
")->fetchAll();

// Recent 10 Ledger Transactions
$recentLedger = $pdo->query("
    SELECT l.trans_date, l.trans_type, l.ref_no, l.po_no, l.qty_in, l.qty_out, l.balance_after,
           i.item_code, i.item_name, i.unit
    FROM stock_ledger l
    JOIN items i ON l.item_id = i.id
    ORDER BY l.id DESC LIMIT 10
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title><?= htmlspecialchars($_SESSION['office_title']) ?> — Inventory Dashboard</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f4f6f8; }
        .topbar { background: #1e3a5f; color: #fff; padding: 12px 18px; display: flex; justify-content: space-between; align-items: center; }
        .topbar a { color: #ffd166; text-decoration: none; font-weight: bold; }
        .nav { background: #fff; padding: 12px; border: 1px solid #ddd; margin-bottom: 20px; display: flex; gap: 12px; flex-wrap: wrap; }
        .nav a { padding: 8px 14px; background: #005f73; color: #fff; text-decoration: none; border-radius: 4px; font-size: 14px; }
        .nav a.warn { background: #ae2012; }
        .kpis { display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 20px; }
        .kpi { background: #fff; border: 1px solid #ddd; padding: 15px; flex: 1; min-width: 170px; border-radius: 4px; }
        .kpi h3 { margin: 0; font-size: 26px; color: #1e3a5f; }
        .kpi p { margin: 5px 0 0; color: #555; font-size: 13px; }
        .panel { background: #fff; border: 1px solid #ddd; padding: 15px; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ddd; padding: 7px; text-align: left; }
        th { background: #f0f0f0; }
    </style>
</head>
<body>

<div class="topbar">
    <div>
        <strong>BCIC INVENTORY SYSTEM — <?= htmlspecialchars($_SESSION['office_title']) ?></strong> 
        (DB: <code><?= htmlspecialchars($_SESSION['db_name']) ?></code>)
    </div>
    <div>
        <?= htmlspecialchars($_SESSION['user_fullname']) ?> [<?= htmlspecialchars($addlRole) ?>] | 
        <a href="logout.php">Logout</a>
    </div>
</div>

<!-- Role-Based Action Menu -->
<div class="nav">
    <a href="item_master.php">Item Catalog (5 Stores)</a>

    <?php if ($addlRole === 'store_keeper'): ?>
        <a href="receive_stock.php">+ Receive Stock (PO / QC MRR)</a>
        <a href="issue_sr.php">- Issue Hard-Copy SR</a>
        <a href="dispatch_digital_sr.php" class="<?= $readyToIssueCount > 0 ? 'warn' : '' ?>">
            Online SR Dispatch Queue (<?= $readyToIssueCount ?>)
        </a>
    <?php endif; ?>

    <?php if ($addlRole === 'dept_user' || $addlRole === 'dept_head'): ?>
        <a href="create_digital_sr.php">+ Raise Online SR</a>
    <?php endif; ?>

    <?php if ($addlRole === 'dept_head'): ?>
        <a href="approve_sr.php" class="<?= $pendingApprovalCount > 0 ? 'warn' : '' ?>">
            Approve Pending SRs (<?= $pendingApprovalCount ?>)
        </a>
    <?php endif; ?>

    <a href="reports.php">Reports &amp; Printable Ledger</a>
</div>

<!-- KPI Summary Cards -->
<div class="kpis">
    <div class="kpi">
        <h3><?= $totalItems ?></h3>
        <p>Total Registered Items</p>
    </div>
    <div class="kpi">
        <h3 style="color:<?= $lowStockCount > 0 ? '#ae2012' : '#1e3a5f' ?>;"><?= $lowStockCount ?></h3>
        <p>Low-Stock / Reorder Alerts</p>
    </div>
    <div class="kpi">
        <h3><?= $pendingApprovalCount ?></h3>
        <p>Digital SRs Awaiting Dept Head</p>
    </div>
    <div class="kpi">
        <h3><?= $readyToIssueCount ?></h3>
        <p>Approved SRs Ready for Issue</p>
    </div>
    <div class="kpi">
        <h3 style="color:<?= $expiringCount > 0 ? '#ca6702' : '#1e3a5f' ?>;"><?= $expiringCount ?></h3>
        <p>Meds/Chemicals Expiring (&le;90d)</p>
    </div>
</div>

<!-- 5 Stores Overview -->
<div class="panel">
    <h3>Store-Wise Inventory Summary (<?= htmlspecialchars($_SESSION['office_title']) ?>)</h3>
    <table>
        <tr><th>Store Code</th><th>Store / Godown Name</th><th>Total Catalog Items</th><th>Items Below Reorder Level</th><th>Quick Link</th></tr>
        <?php foreach ($storeSummary as $st): ?>
        <tr>
            <td><strong><?= htmlspecialchars($st['store_code']) ?></strong></td>
            <td><?= htmlspecialchars($st['store_name']) ?></td>
            <td><?= $st['item_count'] ?></td>
            <td style="color:<?= $st['low_count'] > 0 ? 'red' : 'inherit' ?>;">
                <strong><?= $st['low_count'] ?></strong>
            </td>
            <td><a href="item_master.php?store=<?= urlencode($st['store_code']) ?>">Browse Items</a></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>

<!-- Recent Stock Movements -->
<div class="panel">
    <h3>Recent Stock Transactions (Last 10 MRR / SR Movements)</h3>
    <table>
        <tr>
            <th>Date</th><th>Movement</th><th>Ref No</th><th>PO No</th>
            <th>Item Code</th><th>Item Name</th><th>Qty IN</th><th>Qty OUT</th><th>Balance</th>
        </tr>
        <?php foreach ($recentLedger as $rl): ?>
        <tr>
            <td><?= htmlspecialchars($rl['trans_date']) ?></td>
            <td><?= htmlspecialchars($rl['trans_type']) ?></td>
            <td><strong><?= htmlspecialchars($rl['ref_no']) ?></strong></td>
            <td><?= htmlspecialchars($rl['po_no'] ?: '-') ?></td>
            <td><?= htmlspecialchars($rl['item_code']) ?></td>
            <td><?= htmlspecialchars($rl['item_name']) ?></td>
            <td style="color:green;"><?= $rl['qty_in'] > 0 ? '+' . $rl['qty_in'] : '-' ?></td>
            <td style="color:red;"><?= $rl['qty_out'] > 0 ? '-' . $rl['qty_out'] : '-' ?></td>
            <td><strong><?= $rl['balance_after'] . ' ' . $rl['unit'] ?></strong></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$recentLedger): ?><tr><td colspan="9">No transactions recorded yet.</td></tr><?php endif; ?>
    </table>
</div>

</body>
</html>