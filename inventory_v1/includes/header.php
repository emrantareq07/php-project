<?php
// STEP 2: Common page header + navigation. Include AFTER auth.php.
$user = current_user();
$flash = flash();
$current = $activeMenu ?? basename($_SERVER['SCRIPT_NAME']);

// [label, file, min role, ready?]
$menu = [
    ['Dashboard',      'index.php',                 'store_keeper', true],
    ['Stock Position', 'modules/stock.php',         'store_keeper', true],
    ['Stock Ledger',   'modules/ledger.php',        'store_keeper', true],
    ['GRN (Receive)',  'modules/grn.php',           'store_keeper', true],
    ['Stock Transfer', 'modules/transfers.php',     'store_keeper', true],
    ['Stock Count',    'modules/counts.php',        'store_keeper', true],
    ['Batch & Expiry', 'modules/batches.php',       'store_keeper', true],
    ['Production Use', 'modules/consumption.php',   'store_keeper', true],
    ['Tank / Pile Readings','modules/bulk.php',     'store_keeper', true],
    ['Opening Balance','modules/opening.php',       'store_officer',true],
    ['Indent',         'modules/indents.php',       'store_keeper', true],
    ['Issue Register', 'modules/issues.php',        'store_keeper', true],
    ['Reports',        'modules/reports.php',       'store_officer',false],
    ['Items',          'modules/items.php',         'store_keeper', true],
    ['Categories',     'modules/categories.php',    'store_officer',true],
    ['Vendors',        'modules/vendors.php',       'store_officer',true],
    ['Stores',         'modules/stores.php',        'manager',      true],
    ['Tanks',          'modules/tanks.php',         'manager',      true],
    ['Users',          'modules/users.php',         'admin',        true],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'Dashboard') ?> - <?= e(config('app_name')) ?></title>
<link rel="stylesheet" href="<?= url('assets/style.css') ?>">
</head>
<body>
<header class="topbar">
    <div class="brand"><?= e(config('app_name')) ?></div>
    <div class="userbox">
        <?= e($user['name']) ?> <span class="badge"><?= e(str_replace('_', ' ', $user['role'])) ?></span>
        <a href="<?= url('modules/profile.php') ?>">My Password</a>
        <a href="<?= url('logout.php') ?>">Logout</a>
    </div>
</header>
<div class="layout">
    <nav class="sidebar">
        <?php foreach ($menu as [$label, $file, $min, $ready]):
            if (!has_role($min)) continue; ?>
            <?php if ($ready): ?>
                <a href="<?= url($file) ?>" class="<?= $current === basename($file) ? 'active' : '' ?>"><?= e($label) ?></a>
            <?php else: ?>
                <span class="soon" title="Coming in a later step"><?= e($label) ?></span>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <main class="content">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div>
        <?php endif; ?>
