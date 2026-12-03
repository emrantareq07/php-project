<?php
include_once('../db/db.php');
include_once('header.php');

if (!isset($conn)) {
    die('DB connection ($conn) is not defined in ../db/db.php');
}

/**
 * Split a requisition number like "12(A)" into [12, 'A'].
 * 1 < 1(a) < 1(b) < 2 < 2(A) < 10
 */
function parse_req_no($no) {
    $no = trim((string)$no);
    if ($no === '') return [PHP_INT_MAX, ''];
    if (preg_match('/^(\d+)\s*[\(\-\s]*\s*([A-Za-z0-9]*)\s*\)?$/', $no, $m)) {
        return [(int)$m[1], strtoupper($m[2])];
    }
    return [PHP_INT_MAX - 1, strtoupper($no)];
}

function compare_req_no($a, $b) {
    [$na, $sa] = parse_req_no($a);
    [$nb, $sb] = parse_req_no($b);
    if ($na !== $nb) return $na <=> $nb;
    return strnatcasecmp($sa, $sb);
}

// ---- Read filters (all optional) ----
$start_date = trim($_GET['start_date'] ?? '');
$end_date   = trim($_GET['end_date']   ?? '');
$emp_id     = trim($_GET['emp_id']     ?? '');
$division   = trim($_GET['division']   ?? '');

if ($start_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) $start_date = '';
if ($end_date   !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date))   $end_date   = '';
if ($start_date !== '' && $end_date !== '' && $start_date > $end_date) {
    [$start_date, $end_date] = [$end_date, $start_date];
}

// ---- Build query dynamically ----
$where  = [];
$params = [];
$types  = '';

if ($start_date !== '') { $where[] = 'r.date >= ?';          $params[] = $start_date; $types .= 's'; }
if ($end_date   !== '') { $where[] = 'r.date <= ?';          $params[] = $end_date;   $types .= 's'; }
if ($emp_id     !== '') { $where[] = 'r.emp_id = ?';         $params[] = $emp_id;     $types .= 's'; }
if ($division   !== '') { $where[] = 'r.division_dept = ?';  $params[] = $division;   $types .= 's'; }

$sql = "
    SELECT 
        r.id,
        r.requisition_no,
        r.emp_id,
        r.user_name,
        r.division_dept,
        r.designation,
        r.place_of_posting,
        r.date,
        r.amounts,
        p.id     AS product_id,
        p.name   AS product_title,
        p.price
    FROM records_tbl r
    INNER JOIN product_tbl p ON p.id = r.product_name
";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY r.date ASC, r.id ASC';

$stmt = $conn->prepare($sql);
if (!$stmt) die('Prepare failed: ' . $conn->error);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$groups      = [];
$grand_total = 0;

while ($row = $result->fetch_assoc()) {
    $qty = 0;
    foreach (explode(',', (string)$row['amounts']) as $piece) {
        $piece = trim($piece);
        if ($piece !== '' && is_numeric($piece)) $qty += (float)$piece;
    }
    $row['qty']        = $qty;
    $row['line_total'] = $qty * (float)($row['price'] ?? 0);

    $grand_total += $row['line_total'];

    // Include date in the key so the same requisition no. on different dates stays separate
    $key = $row['requisition_no'] !== null && $row['requisition_no'] !== ''
        ? 'req_' . $row['requisition_no'] . '_' . $row['date']
        : 'emp_' . $row['emp_id'] . '_' . $row['date'];

    if (!isset($groups[$key])) {
        $groups[$key] = [
            'requisition_no'   => $row['requisition_no'],
            'emp_id'           => $row['emp_id'],
            'user_name'        => $row['user_name'],
            'division_dept'    => $row['division_dept'],
            'designation'      => $row['designation'],
            'place_of_posting' => $row['place_of_posting'],
            'date'             => $row['date'],
            'items'            => [],
            'subtotal_amount'  => 0,
        ];
    }
    $groups[$key]['items'][]          = $row;
    $groups[$key]['subtotal_amount'] += $row['line_total'];
}
$stmt->close();

// ---- Sort groups: 1, 1(a), 1(b), 2, 2(A), 3 ... ----
uasort($groups, function ($a, $b) {
    $c = compare_req_no($a['requisition_no'], $b['requisition_no']);
    if ($c !== 0) return $c;
    return strcmp((string)$a['date'], (string)$b['date']);
});

// ---- Division list for dropdown ----
$divisions = [];
$divResult = mysqli_query($conn, "SELECT DISTINCT division FROM division WHERE division IS NOT NULL AND division <> '' ORDER BY division ASC");
if ($divResult) {
    while ($d = mysqli_fetch_assoc($divResult)) {
        $divisions[] = $d['division'];
    }
}
?>
<style>
/* ===== Screen styles ===== */
.report-header { text-align: center; margin-bottom: 20px; }
.report-header h3 { margin-bottom: 4px; }
.report-header .sub { color: #555; font-size: 14px; }

.report-filters {
    background: #f8f9fa;
    padding: 12px 16px;
    border-radius: 6px;
    margin-bottom: 20px;
}

.report-table { font-size: 13px; }
.report-table thead th {
    background: #343a40;
    color: #fff;
    vertical-align: middle;
    text-align: center;
    white-space: nowrap;
}
.report-table tbody td { vertical-align: middle; }

.emp-cell {
    background: #f8f9fa;
    vertical-align: top !important;
    font-size: 12px;
    line-height: 1.5;
}
.emp-cell .emp-name { font-weight: 700; font-size: 13px; }
.emp-cell .emp-meta { color: #555; }

.total-cell {
    background: #fff8e1;
    vertical-align: middle !important;
    text-align: center;
    border-left: 3px solid #ffb300 !important;
    font-weight: 700;
    font-size: 14px;
    color: #b26a00;
}

tr.group-start td { border-top: 2px solid #343a40 !important; }

.text-end { text-align: right; }
.text-center { text-align: center; }

.grand-total-bar {
    display: flex;
    justify-content: flex-end;
    gap: 30px;
    padding: 12px 20px;
    border: 2px solid #343a40;
    border-top: none;
    background: #e9ecef;
    font-weight: 700;
    font-size: 15px;
}
.grand-total-bar .label { text-transform: uppercase; letter-spacing: 1px; }
.grand-total-bar .amount { color: #b26a00; }

/* ===== Print styles ===== */
@media print {
    .no-print, .navbar, .sidebar, nav, footer,
    .report-filters, button, .btn {
        display: none !important;
    }
    body { background: #fff !important; font-size: 10px; color: #000; }
    .container { width: 100% !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; }
    .report-header { margin-bottom: 8px; }
    .report-header h3 { font-size: 14px; margin: 2px 0; }

    .report-table { width: 100%; border-collapse: collapse; }
    .report-table th, .report-table td {
        border: 1px solid #000 !important;
        padding: 3px 4px !important;
        font-size: 9.5px;
    }
    .report-table thead th {
        background: #ddd !important;
        color: #000 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .emp-cell {
        background: #f5f5f5 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .total-cell {
        background: #fff3cd !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    tr, td, th { page-break-inside: avoid; }
    thead { display: table-header-group; }

    .grand-total-bar {
        page-break-inside: avoid;
        page-break-before: avoid;
        border: 1px solid #000;
        background: #eee !important;
        font-size: 11px;
        padding: 6px 10px;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    @page { size: A4 landscape; margin: 8mm; }
}
</style>

<div class="container mt-4">

    <div class="report-header">
        <h3>Bangladesh Chemical Industries Corporation</h3>
        <h3>Product Distribution Report</h3>
        <div class="sub">
            <?php if ($start_date !== '' || $end_date !== ''): ?>
                From <strong><?= $start_date !== '' ? htmlspecialchars($start_date) : 'Beginning' ?></strong>
                to <strong><?= $end_date !== '' ? htmlspecialchars($end_date) : 'Latest' ?></strong>
            <?php else: ?>
                <strong>All Dates</strong>
            <?php endif; ?>
            <?php if ($emp_id !== ''): ?> | EMP ID: <strong><?= htmlspecialchars($emp_id) ?></strong><?php endif; ?>
            <?php if ($division !== ''): ?> | Division: <strong><?= htmlspecialchars($division) ?></strong><?php endif; ?>
        </div>
    </div>

    <form method="get" class="row g-3 report-filters no-print">
        <div class="col-md-3">
            <label class="form-label">Start Date</label>
            <input type="date" name="start_date" class="form-control"
                   value="<?= htmlspecialchars($start_date) ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">End Date</label>
            <input type="date" name="end_date" class="form-control"
                   value="<?= htmlspecialchars($end_date) ?>">
        </div>

        <div class="col-md-3">
            <label class="form-label">EMP ID</label>
            <input type="text" name="emp_id" class="form-control"
                   value="<?= htmlspecialchars($emp_id) ?>">
        </div>

        <div class="col-md-3">
            <label class="form-label">Division/Department Name</label>
            <select name="division" class="form-select form-control">
                <option value="">-- All Divisions --</option>
                <?php foreach ($divisions as $d): ?>
                    <option value="<?= htmlspecialchars($d) ?>" <?= $d === $division ? 'selected' : '' ?>>
                        <?= htmlspecialchars($d) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-md-3 d-flex align-items-end">
            <button class="btn btn-primary me-2">Search</button>
            <a href="products_report_division_and_price.php" class="btn btn-secondary me-2"><i class="fa fa-refresh me-1"></i> Reset</a>
            <a href="../dashboard.php" class="btn btn-primary me-2"><i class="fa fa-arrow-left me-1"></i> Back</a>
        </div>
        <div class="col-md-3 d-flex align-items-end justify-content-end">
            <button type="button" onclick="window.print()" class="btn btn-success">🖨 Print</button>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-bordered report-table">
            <thead>
                <tr>
                    <th rowspan="2" style="width:40px;">#</th>
                    <th rowspan="2" style="width:40px;">Requisition No</th>
                    <th rowspan="2" style="width:100px;">Date</th>
                    <th rowspan="2" style="min-width:230px;">Employee / Department</th>
                    <th colspan="5">Product Details</th>
                    <th rowspan="2" style="width:90px;">Total Price</th>
                </tr>
                <tr>
                    <th style="width:50px;">ID</th>
                    <th style="min-width:130px;">Product Name</th>
                    <th style="width:80px;">Unit Price</th>
                    <th style="width:60px;">Qty</th>
                    <th style="width:90px;">Qty-wise Price</th>
                </tr>
            </thead>

            <tbody>
            <?php if (empty($groups)): ?>
                <tr><td colspan="10" class="text-center">No records found for the selected filters.</td></tr>
            <?php else: ?>
                <?php $serial = 0; foreach ($groups as $g): $itemCount = count($g['items']); $serial++; ?>
                    <?php foreach ($g['items'] as $idx => $it): ?>
                    <tr class="<?= $idx === 0 ? 'group-start' : '' ?>">
                        <?php if ($idx === 0): ?>
                            <td rowspan="<?= $itemCount ?>" class="text-center"><?= $serial ?></td>
                            <td rowspan="<?= $itemCount ?>" class="text-center">
                                <?= htmlspecialchars($g['requisition_no']) ?>
                            </td>
                            <td rowspan="<?= $itemCount ?>" class="text-center">
                                <?= htmlspecialchars($g['date']) ?>
                            </td>
                            <td rowspan="<?= $itemCount ?>" class="emp-cell">
                                <div class="emp-name">
                                    <?= htmlspecialchars($g['user_name']) ?>
                                    <small>(<?= htmlspecialchars($g['emp_id']) ?>)</small>
                                </div>
                                <div class="emp-meta">
                                    <?= htmlspecialchars($g['designation']) ?><br>
                                    <?= htmlspecialchars($g['division_dept']) ?><br>
                                    <?= htmlspecialchars($g['place_of_posting']) ?>
                                </div>
                            </td>
                        <?php endif; ?>

                        <td class="text-center"><?= htmlspecialchars($it['product_id']) ?></td>
                        <td><?= htmlspecialchars($it['product_title']) ?></td>
                        <td class="text-end"><?= number_format((float)$it['price'], 2) ?></td>
                        <td class="text-end"><?= number_format($it['qty'], 2) ?></td>
                        <td class="text-end"><?= number_format($it['qty'] * (float)$it['price'], 2) ?></td>

                        <?php if ($idx === 0): ?>
                            <td rowspan="<?= $itemCount ?>" class="total-cell">
                                <?= number_format($g['subtotal_amount'], 2) ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="grand-total-bar">
        <span class="label">GRAND TOTAL</span>
        <span class="amount"><?= number_format($grand_total, 2) ?></span>
    </div>

</div>

<?php include('footer.php'); ?>