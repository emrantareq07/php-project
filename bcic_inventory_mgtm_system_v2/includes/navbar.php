<?php
// includes/navbar.php
$role = $_SESSION['role'] ?? '';
$addl = $_SESSION['addl_role'] ?? '';
?>
<div style="background:#1b365d; color:#fff; padding:12px 20px; margin-bottom:18px; font-family:Arial,sans-serif;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap;">
        <div>
            <strong>BCIC INVENTORY ERP</strong> | 
            <span style="background:#2b547e; padding:3px 8px; border-radius:4px;">
                <?= htmlspecialchars($_SESSION['office_title'] ?? '') ?> (<code><?= htmlspecialchars($_SESSION['db_name'] ?? '') ?></code>)
            </span>
        </div>
        <div>
            <?= htmlspecialchars($_SESSION['user_fullname'] ?? '') ?> 
            (<strong><?= htmlspecialchars($addl ?: $role) ?></strong>) | 
            <a href="logout.php" style="color:#ffd166; font-weight:bold;">Logout</a>
        </div>
    </div>
    <div style="margin-top:10px; padding-top:8px; border-top:1px solid #355c8d; display:flex; gap:12px; flex-wrap:wrap; font-size:13px;">
        <?php if ($role === 'sadmin'): ?>
            <a href="sadmin_manage.php" style="color:#fff;">Factories &amp; Users</a>
            <a href="stores.php" style="color:#fff;">Add/Manage Stores</a>
            <a href="ho_dashboard.php" style="color:#fff;">Head Office Analytics</a>
        <?php elseif ($role === 'admin' || $addl === 'ho_viewer'): ?>
            <a href="ho_dashboard.php" style="color:#fff;">Executive Dashboard</a>
            <?php if ($role === 'admin'): ?>
                <a href="stores.php" style="color:#fff;">Manage Factory Stores</a>
            <?php endif; ?>
            <a href="bin_kardex.php" style="color:#fff;">BIN Card &amp; Kardex</a>
        <?php else: ?>
            <a href="factory_dashboard.php" style="color:#fff;">Dashboard</a>
            <a href="stores.php" style="color:#fff;">Stores</a>
            <a href="category_unit_master.php" style="color:#fff;">Categories &amp; Units</a>
            <a href="item_master.php" style="color:#fff;">Item Master</a>
            <a href="vendors.php" style="color:#fff;">Vendors</a>
            <a href="opening_balance.php" style="color:#fff;">Opening Balance</a>
            <a href="purchase_order.php" style="color:#fff;">PO &amp; MRR</a>
            <a href="direct_purchase.php" style="color:#fff;">Direct Purchase</a>
            <a href="sr_workflow.php" style="color:#ffd166; font-weight:bold;">Store Requisition (SR)</a>
            <a href="bin_kardex.php" style="color:#fff;">BIN Card &amp; Kardex</a>
        <?php endif; ?>
    </div>
</div>