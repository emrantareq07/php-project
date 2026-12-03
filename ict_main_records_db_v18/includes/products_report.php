<?php
include_once('../db/db.php');
include_once('header.php');

if (!isset($conn)) {
    die('DB connection ($conn) is not defined in ../db/db.php');
}

// ---- Initialize filters ----
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date   = $_GET['end_date']   ?? date('Y-m-d');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) $start_date = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date))   $end_date   = date('Y-m-d');
if ($start_date > $end_date) [$start_date, $end_date] = [$end_date, $start_date];

// ---- Query: one row per DISTINCT product ----
$sql = "
    SELECT 
        p.id                                    AS product_id,
        p.name                                  AS product_title,
        p.price,
        GROUP_CONCAT(r.amounts SEPARATOR '|')   AS all_amounts,
        COUNT(r.id)                             AS txn_count
    FROM records_tbl r
    INNER JOIN product_tbl p ON p.id = r.product_name
    WHERE r.date BETWEEN ? AND ?
    GROUP BY p.id, p.name, p.price
    ORDER BY p.id ASC
";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die('Prepare failed: ' . $conn->error);
}
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();

$rows        = [];
$grand_qty   = 0;
$grand_total = 0;

while ($row = $result->fetch_assoc()) {
    // all_amounts example: "211,240|500|100,50"
    $qty = 0;
    foreach (explode('|', (string)$row['all_amounts']) as $chunk) {
        foreach (explode(',', $chunk) as $piece) {
            $piece = trim($piece);
            if ($piece !== '' && is_numeric($piece)) {
                $qty += (float)$piece;
            }
        }
    }

    $row['qty']        = $qty;
    $row['line_total'] = $qty * (float)($row['price'] ?? 0);

    $grand_qty   += $qty;
    $grand_total += $row['line_total'];

    $rows[] = $row;
}
$stmt->close();
?>

<style>
/* ===== Screen styles ===== */
.report-header {
    text-align: center;
    margin-bottom: 20px;
}
.report-header h3 { margin-bottom: 4px; }
.report-header .sub { color: #555; font-size: 14px; }

.report-filters {
    background: #f8f9fa;
    padding: 12px 16px;
    border-radius: 6px;
    margin-bottom: 20px;
}

.report-table { font-size: 14px; }
.report-table thead th {
    background: #343a40;
    color: #fff;
    vertical-align: middle;
    white-space: nowrap;
}
.report-table tbody td { vertical-align: middle; }
.report-table tfoot td { background: #e9ecef; font-weight: 700; }

.text-end { text-align: right; }
.text-center { text-align: center; }

/* ===== Print styles ===== */
@media print {
    .no-print,
    .navbar,
    .sidebar,
    nav,
    footer,
    .report-filters,
    button,
    .btn {
        display: none !important;
    }

    body {
        background: #fff !important;
        font-size: 11px;
        color: #000;
    }

    .container {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .report-header { margin-bottom: 10px; }
    .report-header h3 { font-size: 16px; }

    .report-table {
        width: 100%;
        border-collapse: collapse;
    }
    .report-table th,
    .report-table td {
        border: 1px solid #000 !important;
        padding: 4px 6px !important;
        font-size: 11px;
    }
    .report-table thead th {
        background: #ddd !important;
        color: #000 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .report-table tfoot td {
        background: #eee !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    tr, td, th { page-break-inside: avoid; }
    thead { display: table-header-group; }
    tfoot { display: table-footer-group; }

    @page {
        size: A4 portrait;
        margin: 10mm;
    }
}
</style>

<div class="container mt-4">

    <div class="report-header">
        <h3>Bangladesh Chemical Industries Corporation</h3>
        <h3>Product Distribution Report</h3>
        <div class="sub">
            From <strong><?= htmlspecialchars($start_date) ?></strong>
            to <strong><?= htmlspecialchars($end_date) ?></strong>
        </div>
    </div>

    <form method="get" class="row g-3 report-filters no-print">
        <div class="col-md-3">
            <label class="form-label">Start Date</label>
            <input type="date" name="start_date" class="form-control"
                   value="<?= htmlspecialchars($start_date) ?>" required>
        </div>
        <div class="col-md-3">
            <label class="form-label">End Date</label>
            <input type="date" name="end_date" class="form-control"
                   value="<?= htmlspecialchars($end_date) ?>" required>
        </div>
        <div class="col-md-3 d-flex align-items-end">
            <button class="btn btn-primary me-2">Search</button>
            <a href="products_report.php" class="btn btn-secondary me-2"><i class="fa fa-refresh me-1"></i> Reset</a>
            <a href="../dashboard.php" class="btn btn-primary me-2"><i class="fa fa-arrow-left me-1"></i> Back</a>
        </div>
        <div class="col-md-3 d-flex align-items-end justify-content-end">
            <button type="button" onclick="window.print()" class="btn btn-success">🖨 Print</button>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-bordered table-striped report-table">
            <thead>
                <tr>
                    <th style="width:40px;">#</th>
                    <th style="width:60px;">ID</th>
                    <th>Product Name</th>
                    <th style="width:110px;">Unit Price</th>
                    <th style="width:80px;">Qty</th>
                    <th style="width:120px;">Total Price</th>
                </tr>
            </thead>
            <tbody>
            <?php if (count($rows) === 0): ?>
                <tr><td colspan="6" class="text-center">No records found for the selected range.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $i => $r): ?>
                <tr>
                    <td class="text-center"><?= $i + 1 ?></td>
                    <td class="text-center"><?= htmlspecialchars($r['product_id']) ?></td>
                    <td><?= htmlspecialchars($r['product_title']) ?></td>
                    <td class="text-end"><?= number_format((float)$r['price'], 2) ?></td>
                    <td class="text-end"><?= number_format($r['qty'], 2) ?></td>
                    <td class="text-end"><?= number_format($r['line_total'], 2) ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-end">Grand Total</td>
                    <td class="text-end"><?= number_format($grand_qty, 2) ?></td>
                    <td class="text-end"><?= number_format($grand_total, 2) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

</div>

<?php include('footer.php'); ?>