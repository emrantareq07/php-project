<?php
// ============================================================
// emp_crud.php  (RESPONSIVE, multi-table)
// CRUD for  nps_officer_tbl / nps_staff_tbl / nps_worker_tbl
//
// Columns (same in all three tables):
// id, ho_emp_id, factory_emp_id, name, designation, division,
// section, section_code, grade_administrative, grade,
// current_basic, pf, addl_pf, ot1, ot2, ot3,
// family_status, religion, re_status, mmyy, `last slot`, status
//
// Emp Type decides which table is used.
//
// REQUIRED SQL (run once for each of the 3 tables):
//   ALTER TABLE nps_officer_tbl
//     ADD COLUMN ot3 DECIMAL(10,2) NULL AFTER ot2,
//     ADD COLUMN religion VARCHAR(50) NULL AFTER family_status,
//     ADD COLUMN re_status VARCHAR(50) NULL AFTER religion;
//   (repeat for nps_staff_tbl and nps_worker_tbl)
// ============================================================

session_start();

// ============================================================
// DATABASE CONNECTION
// ============================================================

$host    = "localhost";
$db      = "nps_db";
$user    = "root";
$pass    = "";
$charset = "utf8mb4";

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// ============================================================
// EMP TYPES  (whitelist: key => label / table / badge colour)
// Table names are NEVER taken from user input, only from here.
// ============================================================

const EMP_TYPES = [
    'officer' => ['label' => 'Officer', 'table' => 'nps_officer_tbl', 'badge' => 'primary'],
    'staff'   => ['label' => 'Staff',   'table' => 'nps_staff_tbl',   'badge' => 'info'],
    'worker'  => ['label' => 'Worker',  'table' => 'nps_worker_tbl',  'badge' => 'secondary'],
];

// `last slot` has a space, so it is aliased to last_slot when reading
const SELECT_COLS = "id, ho_emp_id, factory_emp_id, name, designation, division, section, section_code,
                     grade_administrative, grade, current_basic, pf, addl_pf, ot1, ot2, ot3,
                     family_status, religion, re_status, mmyy, `last slot` AS last_slot, status";

// ============================================================
// NPS 2015 PAY SCALE
// ============================================================

$nps_2015_slots = [
    'Grade_1'  => [78000],
    'Grade_2'  => [66000, 68480, 71050, 73720, 76490],
    'Grade_3'  => [56500, 58760, 61120, 63570, 66120, 68770, 71530, 74400],
    'Grade_4'  => [50000, 52000, 54080, 56250, 58500, 60840, 63280, 65820, 68460, 71200],
    'Grade_5'  => [43000, 44940, 46970, 49090, 51300, 53610, 56030, 58560, 61200, 63960, 66840, 69850],
    'Grade_6'  => [35500, 37280, 39150, 41110, 43170, 45330, 47600, 49980, 52480, 55110, 57870, 60770, 63810, 67010],
    'Grade_7'  => [29000, 30450, 31980, 33580, 35260, 37030, 38890, 40840, 42890, 45040, 47300, 49670, 52160, 54770, 57510, 60390, 63410],
    'Grade_8'  => [23000, 24150, 25360, 26630, 27970, 29370, 30840, 32390, 34010, 35720, 37510, 39390, 41360, 43430, 45610, 47900, 50300, 52820, 55470],
    'Grade_9'  => [22000, 23100, 24260, 25480, 26760, 28100, 29510, 30990, 32540, 34170, 35880, 37680, 39570, 41550, 43630, 45820, 48120, 50530, 53060],
    'Grade_10' => [16000, 16800, 17640, 18530, 19460, 20440, 21470, 22550, 23680, 24870, 26120, 27430, 28810, 30260, 31780, 33370, 35040, 36800, 38640],
    'Grade_11' => [12500, 13130, 13790, 14480, 15210, 15980, 16780, 17620, 18510, 19440, 20420, 21450, 22530, 23660, 24850, 26100, 27410, 28790, 30230],
    'Grade_12' => [11300, 11870, 12470, 13100, 13760, 14450, 15180, 15940, 16740, 17580, 18460, 19390, 20360, 21380, 22450, 23580, 24760, 26000, 27300],
    'Grade_13' => [11000, 11550, 12130, 12740, 13380, 14050, 14760, 15500, 16280, 17100, 17960, 18860, 19810, 20810, 21860, 22960, 24110, 25320, 26590],
    'Grade_14' => [10200, 10710, 11250, 11820, 12420, 13050, 13710, 14400, 15120, 15880, 16680, 17520, 18400, 19320, 20290, 21310, 22380, 23500, 24680],
    'Grade_15' => [9700, 10190, 10700, 11240, 11810, 12410, 13040, 13700, 14390, 15110, 15870, 16670, 17510, 18390, 19310, 20280, 21300, 22370, 23490],
    'Grade_16' => [9300, 9770, 10260, 10780, 11320, 11890, 12490, 13120, 13780, 14470, 15200, 15960, 16760, 17600, 18480, 19410, 20390, 21410, 22490],
    'Grade_17' => [9000, 9450, 9930, 10430, 10960, 11510, 12090, 12700, 13340, 14010, 14720, 15460, 16240, 17060, 17920, 18820, 19770, 20760, 21800],
    'Grade_18' => [8800, 9240, 9710, 10200, 10710, 11250, 11820, 12420, 13050, 13710, 14400, 15120, 15880, 16680, 17520, 18400, 19320, 20290, 21310],
    'Grade_19' => [8500, 8930, 9380, 9850, 10350, 10870, 11420, 12000, 12600, 13230, 13900, 14600, 15330, 16100, 16910, 17760, 18650, 19590, 20570],
    'Grade_20' => [8250, 8670, 9110, 9570, 10050, 10560, 11090, 11650, 12240, 12860, 13510, 14190, 14900, 15650, 16440, 17270, 18140, 19050, 20010],
];

// ============================================================
// HELPERS
// ============================================================

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function nullIfEmpty($value)
{
    $value = trim((string)$value);
    return $value === '' ? null : $value;
}

function numOrNull($value)
{
    $value = trim((string)$value);
    return ($value !== '' && is_numeric($value)) ? $value : null;
}

function showNum($value, $decimals = 0)
{
    if ($value === null || $value === '') {
        return '<span class="text-muted">—</span>';
    }
    return number_format((float)$value, $decimals);
}

function showText($value)
{
    if ($value === null || $value === '') {
        return '<span class="text-muted">—</span>';
    }
    return e($value);
}

// Returns a valid emp type key or null
function typeFrom($value)
{
    $value = (string)$value;
    return isset(EMP_TYPES[$value]) ? $value : null;
}

// Rebuild the list URL (filter + search) from the "back" field, whitelisted
function backUrl($forceType = null)
{
    parse_str((string)($_POST['back'] ?? ''), $b);

    $q = [];

    $t = typeFrom($forceType ?? ($b['type'] ?? ''));
    if ($t) {
        $q['type'] = $t;
    }

    $s = trim((string)($b['search'] ?? ''));
    if ($s !== '') {
        $q['search'] = $s;
    }

    return 'emp_crud.php' . ($q ? '?' . http_build_query($q) : '');
}

function flash($msg, $type = 'success')
{
    $_SESSION['message']      = $msg;
    $_SESSION['message_type'] = $type;
}

// ============================================================
// DELETE (POST only)
// ============================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {

    $id   = (int)($_POST['id'] ?? 0);
    $type = typeFrom($_POST['emp_type'] ?? '');

    if ($id > 0 && $type) {
        $stmt = $pdo->prepare("DELETE FROM " . EMP_TYPES[$type]['table'] . " WHERE id = ?");
        $stmt->execute([$id]);

        flash(EMP_TYPES[$type]['label'] . " deleted successfully.");
    } else {
        flash("Invalid delete request.", "danger");
    }

    header("Location: " . backUrl());
    exit;
}

// ============================================================
// ADD / UPDATE
// ============================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $type   = typeFrom($_POST['emp_type'] ?? '');

    if (!$type) {
        flash("Please select Emp Type.", "danger");
        header("Location: " . backUrl());
        exit;
    }

    $table = EMP_TYPES[$type]['table'];

    $ho_emp_id            = nullIfEmpty($_POST['ho_emp_id'] ?? '');
    $factory_emp_id       = nullIfEmpty($_POST['factory_emp_id'] ?? '');
    $name                 = nullIfEmpty($_POST['name'] ?? '');
    $designation          = nullIfEmpty($_POST['designation'] ?? '');
    $division             = nullIfEmpty($_POST['division'] ?? '');
    $section              = nullIfEmpty($_POST['section'] ?? '');
    $section_code         = nullIfEmpty($_POST['section_code'] ?? '');
    $grade_administrative = nullIfEmpty($_POST['grade_administrative'] ?? '');

    $pf      = numOrNull($_POST['pf'] ?? '');
    $addl_pf = numOrNull($_POST['addl_pf'] ?? '');
    $ot1     = numOrNull($_POST['ot1'] ?? '');
    $ot2     = numOrNull($_POST['ot2'] ?? '');
    $ot3     = numOrNull($_POST['ot3'] ?? '');

    $family_status = nullIfEmpty($_POST['family_status'] ?? '');
    $religion      = nullIfEmpty($_POST['religion'] ?? '');
    $re_status     = nullIfEmpty($_POST['re_status'] ?? '');
    $mmyy          = nullIfEmpty($_POST['mmyy'] ?? '');
    $last_slot     = nullIfEmpty($_POST['last_slot'] ?? '');
    $status        = nullIfEmpty($_POST['status'] ?? '');

    if ($name === null) {
        flash("Name is required.", "danger");
        header("Location: " . backUrl());
        exit;
    }

    // --------------------------------------------------------
    // NPS GRADE  (value like "Grade_6|43170")
    // --------------------------------------------------------

    $nps_grade_value = trim($_POST['nps_grade'] ?? '');

    $grade         = null;
    $current_basic = null;

    if ($nps_grade_value !== '') {

        $parts = explode('|', $nps_grade_value);

        if (count($parts) === 2) {

            $selectedGrade = $parts[0];
            $selectedBasic = (int)$parts[1];

            if (
                isset($nps_2015_slots[$selectedGrade]) &&
                in_array($selectedBasic, $nps_2015_slots[$selectedGrade], true)
            ) {
                $grade         = $selectedGrade;
                $current_basic = $selectedBasic;
            }
        }
    }

    // 21 values - order must match the column lists below
    $params = [
        $ho_emp_id, $factory_emp_id, $name, $designation,
        $division, $section, $section_code,
        $grade_administrative, $grade, $current_basic,
        $pf, $addl_pf, $ot1, $ot2, $ot3,
        $family_status, $religion, $re_status,
        $mmyy, $last_slot, $status,
    ];

    // --------------------------------------------------------
    // ADD
    // --------------------------------------------------------

    if ($action === 'add') {

        $stmt = $pdo->prepare("
            INSERT INTO $table
            (
                ho_emp_id, factory_emp_id, name, designation,
                division, section, section_code,
                grade_administrative, grade, current_basic,
                pf, addl_pf, ot1, ot2, ot3,
                family_status, religion, re_status,
                mmyy, `last slot`, status
            )
            VALUES (" . implode(', ', array_fill(0, 21, '?')) . ")
        ");

        $stmt->execute($params);

        flash(EMP_TYPES[$type]['label'] . " added successfully.");

        // show the list of the type that was just added
        header("Location: " . backUrl($type));
        exit;
    }

    // --------------------------------------------------------
    // UPDATE
    // --------------------------------------------------------

    if ($action === 'update') {

        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0) {

            $stmt = $pdo->prepare("
                UPDATE $table
                SET
                    ho_emp_id            = ?,
                    factory_emp_id       = ?,
                    name                 = ?,
                    designation          = ?,
                    division             = ?,
                    section              = ?,
                    section_code         = ?,
                    grade_administrative = ?,
                    grade                = ?,
                    current_basic        = ?,
                    pf                   = ?,
                    addl_pf              = ?,
                    ot1                  = ?,
                    ot2                  = ?,
                    ot3                  = ?,
                    family_status        = ?,
                    religion             = ?,
                    re_status            = ?,
                    mmyy                 = ?,
                    `last slot`          = ?,
                    status               = ?
                WHERE id = ?
            ");

            $params[] = $id;
            $stmt->execute($params);

            flash(EMP_TYPES[$type]['label'] . " updated successfully.");
        }

        header("Location: " . backUrl());
        exit;
    }
}

// ============================================================
// FILTER (emp type) + SEARCH
// ============================================================

$filterType = typeFrom($_GET['type'] ?? '');   // null = all types
$search     = trim($_GET['search'] ?? '');

$backQuery = http_build_query(array_filter([
    'type'   => $filterType,
    'search' => $search,
], fn($v) => $v !== null && $v !== ''));

// ============================================================
// GET EDIT EMPLOYEE  (?edit=ID&etype=officer)
// ============================================================

$editEmployee = null;

$editType = typeFrom($_GET['etype'] ?? '');
$editId   = (int)($_GET['edit'] ?? 0);

if ($editType && $editId > 0) {
    $stmt = $pdo->prepare("SELECT " . SELECT_COLS . " FROM " . EMP_TYPES[$editType]['table'] . " WHERE id = ?");
    $stmt->execute([$editId]);
    $editEmployee = $stmt->fetch() ?: null;

    if ($editEmployee) {
        $editEmployee['emp_type'] = $editType;
    }
}

// ============================================================
// LIST  (one table, or UNION of all three)
// ============================================================

$searchColumns = [
    'name', 'ho_emp_id', 'factory_emp_id', 'designation',
    'division', 'section', 'section_code',
    'grade_administrative', 'grade', 'family_status',
    'religion', 're_status', 'mmyy', 'status',
];

$conds = [];
foreach ($searchColumns as $col) {
    $conds[] = "$col LIKE ?";
}

$typesToQuery = $filterType ? [$filterType] : array_keys(EMP_TYPES);

$parts  = [];
$params = [];

foreach ($typesToQuery as $t) {

    $sql = "SELECT '$t' AS emp_type, " . SELECT_COLS . " FROM " . EMP_TYPES[$t]['table'];

    if ($search !== '') {
        $sql .= " WHERE " . implode(' OR ', $conds);

        foreach ($searchColumns as $_) {
            $params[] = "%{$search}%";
        }
    }

    $parts[] = "($sql)";
}

$stmt = $pdo->prepare(implode(' UNION ALL ', $parts) . " ORDER BY emp_type, id DESC");
$stmt->execute($params);
$employees = $stmt->fetchAll();

// ============================================================
// FLASH MESSAGE
// ============================================================

$message     = $_SESSION['message'] ?? '';
$messageType = $_SESSION['message_type'] ?? '';

unset($_SESSION['message'], $_SESSION['message_type']);

// Emp type pre-selected in the modal
$modalType = $editEmployee['emp_type'] ?? ($filterType ?? '');

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>NPS Employee Management</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">

<style>

body { background: #f4f6f9; }

.page-wrap { padding: 25px; }

.card { border: none; box-shadow: 0 2px 12px rgba(0,0,0,.08); }

.form-label { font-weight: 600; font-size: .9rem; }

.form-section-title {
    font-weight: 700;
    border-bottom: 1px solid #dee2e6;
    padding-bottom: 4px;
    margin-top: 10px;
}

.table-responsive { max-height: 650px; overflow: auto; }

.table thead th {
    position: sticky;
    top: 0;
    z-index: 5;
    white-space: nowrap;
}

.table td { vertical-align: middle; }

@media (max-width: 991.98px) {
    .page-wrap { padding: 15px; }
    .page-title { font-size: 1.5rem; }
}

/* ---------- Phones: table rows become cards ---------- */

@media (max-width: 767.98px) {

    .page-wrap { padding: 10px; }
    .page-title { font-size: 1.25rem; }

    .table-responsive { max-height: none; overflow: visible; }

    table.responsive-table,
    table.responsive-table tbody,
    table.responsive-table tr,
    table.responsive-table td { display: block; width: 100%; }

    table.responsive-table thead { display: none; }
    table.responsive-table { border: 0; }

    table.responsive-table tr.emp-row {
        background: #fff;
        border: 1px solid #dee2e6;
        border-radius: 10px;
        margin-bottom: 14px;
        padding: 6px 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,.06);
    }

    table.responsive-table td {
        border: 0;
        border-bottom: 1px dashed #e5e7eb;
        padding: 7px 0;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        text-align: right !important;
    }

    table.responsive-table td:last-child { border-bottom: 0; }

    table.responsive-table td::before {
        content: attr(data-label);
        font-weight: 600;
        font-size: .8rem;
        color: #6c757d;
        text-align: left;
        flex-shrink: 0;
    }

    table.responsive-table td.cell-action { justify-content: flex-end; padding-top: 10px; }
    table.responsive-table td.cell-action::before { display: none; }

    table.responsive-table td.cell-empty { display: block; text-align: center !important; }
    table.responsive-table td.cell-empty::before { display: none; }
}

/* ---------- Modal scrolling (form sits between content and body) ---------- */

#employeeModal .modal-dialog-scrollable .modal-content { max-height: 100%; overflow: hidden; }

#employeeModal .modal-content > form {
    display: flex;
    flex-direction: column;
    min-height: 0;
    max-height: 100%;
    overflow: hidden;
}

#employeeModal .modal-header,
#employeeModal .modal-footer { flex-shrink: 0; background: #fff; }

#employeeModal .modal-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;
}

#employeeModal .modal-body::-webkit-scrollbar { width: 8px; }
#employeeModal .modal-body::-webkit-scrollbar-track { background: #f1f1f1; }
#employeeModal .modal-body::-webkit-scrollbar-thumb { background: #adb5bd; border-radius: 4px; }
#employeeModal .modal-body::-webkit-scrollbar-thumb:hover { background: #868e96; }

</style>

</head>

<body>

<div class="container-fluid page-wrap">

<!-- HEADER -->

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">

    <div>
        <h2 class="page-title mb-1">NPS Employee Management</h2>
        <div class="text-muted small">Officer / Staff / Worker information and NPS 2015 Pay Scale</div>
    </div>

    <div class="d-flex gap-2">
        <button type="button" class="btn btn-primary" onclick="prepareAdd()">
            <i class="fa fa-plus"></i> Add Employee
        </button>

        <a href="index.php" class="btn btn-success">
            <i class="fa fa-arrow-left"></i> Back
        </a>
    </div>

</div>

<!-- FLASH MESSAGE -->

<?php if ($message): ?>
<div class="alert alert-<?php echo e($messageType); ?> alert-dismissible fade show">
    <?php echo e($message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- FILTER + SEARCH -->

<div class="card mb-4">
<div class="card-body">

<form method="GET">
<div class="row g-2">

    <div class="col-12 col-md-3 col-lg-2">
        <select name="type" class="form-select" onchange="this.form.submit()">
            <option value="">All Emp Types</option>
            <?php foreach (EMP_TYPES as $key => $info): ?>
            <option value="<?php echo e($key); ?>" <?php echo $filterType === $key ? 'selected' : ''; ?>>
                <?php echo e($info['label']); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-12 col-md-5 col-lg-7">
        <input
            type="text"
            name="search"
            class="form-control"
            placeholder="Search employee..."
            value="<?php echo e($search); ?>"
        >
    </div>

    <div class="col-6 col-md-2 d-grid">
        <button type="submit" class="btn btn-dark">Search</button>
    </div>

    <?php if ($search !== '' || $filterType): ?>
    <div class="col-6 col-md-2 col-lg-1 d-grid">
        <a href="emp_crud.php" class="btn btn-outline-secondary">Clear</a>
    </div>
    <?php endif; ?>

</div>
</form>

</div>
</div>

<!-- EMPLOYEE TABLE -->

<div class="card">
<div class="card-body">

<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0">
        Employee List
        <?php if ($filterType): ?>
            <span class="badge bg-<?php echo e(EMP_TYPES[$filterType]['badge']); ?>">
                <?php echo e(EMP_TYPES[$filterType]['label']); ?>
            </span>
        <?php endif; ?>
    </h5>
    <span class="badge bg-secondary"><?php echo count($employees); ?> records</span>
</div>

<div class="table-responsive">

<table class="table table-bordered table-hover table-sm responsive-table mb-0">

<thead class="table-dark">
<tr>
    <!-- <th>ID</th> -->
    <th>Emp Type</th>
    <th>HO Emp ID</th>
    <th>Factory Emp ID</th>
    <th>Name</th>
    <th>Designation</th>
    <!-- <th>Division</th> -->
    <th>Section</th>
    <!--<th>Section Code</th>-->
    <th>Admin Grade</th>
    <th>NPS Grade</th>
    <th>Current Basic</th>
    <!--<th>PF</th>
    <th>Addl PF</th>-->
    <th>OT1</th>
    <th>OT2</th>
    <th>OT3</th>
    <th>Family Status</th>
    <th>Religion</th>
    <th>Re Status</th>
    <!-- <th>MMYY</th>
    <th>Last Slot</th> -->
    <th>Status</th>
    <th>Action</th>
</tr>
</thead>

<tbody>

<?php if (!$employees): ?>
<tr>
    <td colspan="17" class="cell-empty text-center text-muted py-4">No employee found.</td>
</tr>
<?php endif; ?>

<?php foreach ($employees as $employee): ?>
<?php
$rowType = $employee['emp_type'];

$editQuery = http_build_query(array_filter([
    'edit'   => (int)$employee['id'],
    'etype'  => $rowType,
    'type'   => $filterType,
    'search' => $search,
], fn($v) => $v !== null && $v !== ''));
?>
<tr class="emp-row">

    <!-- <td data-label="ID"><?php echo e($employee['id']); ?></td> -->

    <td data-label="Emp Type">
        <span class="badge bg-<?php echo e(EMP_TYPES[$rowType]['badge']); ?>">
            <?php echo e(EMP_TYPES[$rowType]['label']); ?>
        </span>
    </td>

    <td data-label="HO Emp ID"><?php echo showText($employee['ho_emp_id']); ?></td>

    <td data-label="Factory Emp ID"><?php echo showText($employee['factory_emp_id']); ?></td>

    <td data-label="Name"><strong><?php echo e($employee['name']); ?></strong></td>

    <td data-label="Designation"><?php echo showText($employee['designation']); ?></td>

    <!-- <td data-label="Division"><?php echo showText($employee['division']); ?></td> -->

    <td data-label="Section"><?php echo showText($employee['section']); ?></td>

    <!--<td data-label="Section Code"><?php echo showText($employee['section_code']); ?></td>-->

    <td data-label="Administrative Grade">
        <?php if (!empty($employee['grade_administrative'])): ?>
            <span class="badge bg-secondary"><?php echo e($employee['grade_administrative']); ?></span>
        <?php else: ?>
            <span class="text-muted">—</span>
        <?php endif; ?>
    </td>

    <td data-label="NPS Grade">
        <?php if (!empty($employee['grade'])): ?>
            <span class="badge bg-success"><?php echo e($employee['grade']); ?></span>
        <?php else: ?>
            <span class="badge bg-danger">NULL</span>
        <?php endif; ?>
    </td>

    <td data-label="Current Basic" class="text-end">
        <?php if ($employee['current_basic'] !== null): ?>
            <?php echo number_format((int)$employee['current_basic']); ?>
        <?php else: ?>
            <span class="text-danger">NULL</span>
        <?php endif; ?>
    </td>

    <!--<td data-label="PF" class="text-end"><?php echo showNum($employee['pf']); ?></td>
    <td data-label="Addl PF" class="text-end"><?php echo showNum($employee['addl_pf']); ?></td>-->

    <td data-label="OT (July)" class="text-end"><?php echo showNum($employee['ot1']); ?></td>

    <td data-label="OT (August)" class="text-end"><?php echo showNum($employee['ot2']); ?></td>

    <td data-label="OT3" class="text-end"><?php echo showNum($employee['ot3']); ?></td>

    <td data-label="Family Status"><?php echo showText($employee['family_status']); ?></td>

    <td data-label="Religion"><?php echo showText($employee['religion']); ?></td>

    <td data-label="Re Status"><?php echo showText($employee['re_status']); ?></td>

    <!-- <td data-label="MMYY"><?php echo showText($employee['mmyy']); ?></td>

    <td data-label="Last Slot"><?php echo showText($employee['last_slot']); ?></td> -->

    <td data-label="Status">
        <?php if (!empty($employee['status'])): ?>
            <span class="badge bg-<?php echo strtoupper(trim($employee['status'])) === 'PRL' ? 'warning text-dark' : 'light text-dark border'; ?>">
                <?php echo e($employee['status']); ?>
            </span>
        <?php else: ?>
            <span class="text-muted">—</span>
        <?php endif; ?>
    </td>

    <td class="text-nowrap cell-action">

        <a href="?<?php echo e($editQuery); ?>" class="btn btn-sm btn-warning">
            <i class="fa fa-pencil"></i> Edit
        </a>

        <form
            method="POST"
            class="d-inline"
            onsubmit="return confirm('Delete this employee?');"
        >
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?php echo (int)$employee['id']; ?>">
            <input type="hidden" name="emp_type" value="<?php echo e($rowType); ?>">
            <input type="hidden" name="back" value="<?php echo e($backQuery); ?>">
            <button type="submit" class="btn btn-sm btn-danger">
                <i class="fa fa-trash"></i> Delete
            </button>
        </form>

    </td>

</tr>
<?php endforeach; ?>

</tbody>
</table>

</div>
</div>
</div>

</div>

<!-- ADD / EDIT MODAL (fullscreen on phones) -->

<div class="modal fade" id="employeeModal" tabindex="-1">
<div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-md-down">
<div class="modal-content">

<form method="POST" id="employeeForm">

<div class="modal-header">
    <h5 class="modal-title" id="modalTitle">
       <i class="fa fa-users"></i> <?php echo $editEmployee ? 'Edit Employee' : 'Add Employee'; ?>
    </h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>

<div class="modal-body">

<input type="hidden" name="action" id="form_action"
       value="<?php echo $editEmployee ? 'update' : 'add'; ?>">

<input type="hidden" name="id" id="form_id"
       value="<?php echo $editEmployee ? (int)$editEmployee['id'] : ''; ?>">

<input type="hidden" name="back" value="<?php echo e($backQuery); ?>">

<div class="row g-2 p-2">

    <!-- ===== EMP TYPE ===== -->

    <!-- <div class="col-12 form-section-title">Employee Type</div> -->

    <div class="col-12 col-md-6">
        <label class="form-label">Emp Type <span class="text-danger">*</span></label>

        <select name="emp_type" id="emp_type" class="form-select" required>
            <option value="" <?php echo $editEmployee ? 'disabled' : ''; ?>>-- Select Emp Type --</option>

            <?php foreach (EMP_TYPES as $key => $info): ?>
            <option
                value="<?php echo e($key); ?>"
                <?php echo $modalType === $key ? 'selected' : ''; ?>
                <?php echo ($editEmployee && $editEmployee['emp_type'] !== $key) ? 'disabled' : ''; ?>
            >
                <?php echo e($info['label']); ?>
            </option>
            <?php endforeach; ?>
        </select>

        <div class="form-text">Decides which table the employee is saved in. Locked while editing.</div>
    </div>

    <!-- ===== EMPLOYEE INFORMATION ===== -->

    <div class="col-12 form-section-title">Employee Information</div>

    <div class="col-12 col-md-4">
        <label class="form-label">HO Employee ID</label>
        <input type="text" name="ho_emp_id" class="form-control"
               value="<?php echo e($editEmployee['ho_emp_id'] ?? ''); ?>">
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label">Factory Employee ID</label>
        <input type="text" name="factory_emp_id" class="form-control"
               value="<?php echo e($editEmployee['factory_emp_id'] ?? ''); ?>">
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label">Name <span class="text-danger">*</span></label>
        <input type="text" name="name" class="form-control" required
               value="<?php echo e($editEmployee['name'] ?? ''); ?>">
    </div>

    <div class="col-12 col-md-4">
        <label class="form-label">Designation</label>
        <input type="text" name="designation" class="form-control"
               value="<?php echo e($editEmployee['designation'] ?? ''); ?>">
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Division</label>
        <input type="text" name="division" class="form-control"
               value="<?php echo e($editEmployee['division'] ?? ''); ?>">
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Section</label>
        <input type="text" name="section" class="form-control"
               value="<?php echo e($editEmployee['section'] ?? ''); ?>">
    </div>

    <div class="col-12 col-md-2">
        <label class="form-label">Section Code</label>
        <input type="text" name="section_code" class="form-control"
               value="<?php echo e($editEmployee['section_code'] ?? ''); ?>">
    </div>

    <!-- ===== GRADE & BASIC ===== -->

    <div class="col-12 form-section-title">Grade &amp; Basic</div>

    <div class="col-12 col-md-3">
        <label class="form-label">Administrative Grade</label>

        <select name="grade_administrative" class="form-select">
            <option value="">-- Select Administrative Grade --</option>

            <?php foreach ($nps_2015_slots as $adminGrade => $slots): ?>
            <option
                value="<?php echo e($adminGrade); ?>"
                <?php
                if (
                    isset($editEmployee['grade_administrative']) &&
                    $editEmployee['grade_administrative'] === $adminGrade
                ) {
                    echo 'selected';
                }
                ?>
            >
                <?php echo e($adminGrade); ?>
            </option>
            <?php endforeach; ?>
        </select>

        <div class="form-text">This is independent from current basic salary.</div>
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">NPS Grade / Basic</label>

        <select name="nps_grade" id="nps_grade" class="form-select">
            <option value="">-- Select NPS Grade &amp; Basic --</option>

            <?php foreach ($nps_2015_slots as $gradeName => $slots): ?>
            <optgroup label="<?php echo e($gradeName); ?>">

                <?php foreach ($slots as $basic): ?>
                <?php
                $optionValue = $gradeName . '|' . $basic;

                $isSelected = (
                    $editEmployee &&
                    $editEmployee['grade'] === $gradeName &&
                    (int)$editEmployee['current_basic'] === (int)$basic
                );
                ?>
                <option
                    value="<?php echo e($optionValue); ?>"
                    <?php echo $isSelected ? 'selected' : ''; ?>
                >
                    <?php echo e($gradeName); ?> - <?php echo number_format($basic); ?>
                </option>
                <?php endforeach; ?>

            </optgroup>
            <?php endforeach; ?>
        </select>

        <div class="form-text">
            Selecting an NPS slot automatically sets <strong>Grade</strong> and <strong>Current Basic</strong>.
        </div>
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Selected NPS Grade</label>
        <input type="text" id="selected_grade" class="form-control" readonly
               value="<?php echo e($editEmployee['grade'] ?? ''); ?>">
    </div>

    <div class="col-12 col-md-3">
        <label class="form-label">Current Basic</label>
        <input type="number" id="current_basic" class="form-control" readonly
               value="<?php echo e($editEmployee['current_basic'] ?? ''); ?>">
        <div class="form-text">Automatically populated from NPS Grade / Basic.</div>
    </div>

    <!-- ===== PF & OVERTIME ===== -->

    <div class="col-12 form-section-title">PF &amp; Overtime</div>

    <div class="col-6 col-md-3">
        <label class="form-label">PF</label>
        <input type="number" step="0.01" inputmode="decimal" name="pf" class="form-control"
               value="<?php echo e($editEmployee['pf'] ?? ''); ?>">
    </div>

    <div class="col-6 col-md-3">
        <label class="form-label">Additional PF</label>
        <input type="number" step="0.01" inputmode="decimal" name="addl_pf" class="form-control"
               value="<?php echo e($editEmployee['addl_pf'] ?? ''); ?>">
    </div>

    <div class="col-4 col-md-2">
        <label class="form-label">OT (July)</label>
        <input type="number" step="0.01" inputmode="decimal" name="ot1" class="form-control"
               value="<?php echo e($editEmployee['ot1'] ?? ''); ?>">
    </div>

    <div class="col-4 col-md-2">
        <label class="form-label">OT (August)</label>
        <input type="number" step="0.01" inputmode="decimal" name="ot2" class="form-control"
               value="<?php echo e($editEmployee['ot2'] ?? ''); ?>">
    </div>

    <div class="col-4 col-md-2">
        <label class="form-label">OT3</label>
        <input type="number" step="0.01" inputmode="decimal" name="ot3" class="form-control"
               value="<?php echo e($editEmployee['ot3'] ?? ''); ?>">
    </div>

    <!-- ===== OTHER INFORMATION ===== -->

    <div class="col-12 form-section-title">Other Information</div>

    <div class="col-6 col-md-2">
        <label class="form-label">Family Status</label>
        <input type="text" name="family_status" class="form-control" maxlength="50"
               value="<?php echo e($editEmployee['family_status'] ?? ''); ?>">
    </div>

    <div class="col-6 col-md-2">
        <label class="form-label">Religion</label>
        <input type="text" name="religion" class="form-control" maxlength="50"
               value="<?php echo e($editEmployee['religion'] ?? ''); ?>">
    </div>

    <div class="col-6 col-md-2">
        <label class="form-label">Re-creation Status</label>
        <input type="text" name="re_status" class="form-control" maxlength="50"
               value="<?php echo e($editEmployee['re_status'] ?? ''); ?>">
    </div>

    <div class="col-6 col-md-2">
        <label class="form-label">MMYY</label>
        <input type="text" name="mmyy" class="form-control" maxlength="20"
               value="<?php echo e($editEmployee['mmyy'] ?? ''); ?>">
    </div>

    <div class="col-6 col-md-2">
        <label class="form-label">Last Slot</label>
        <input type="text" name="last_slot" class="form-control" maxlength="50"
               value="<?php echo e($editEmployee['last_slot'] ?? ''); ?>">
    </div>

    <div class="col-6 col-md-2">
        <label class="form-label">Status</label>
        <input type="text" name="status" class="form-control" maxlength="50" list="statusList"
               value="<?php echo e($editEmployee['status'] ?? ''); ?>">
        <datalist id="statusList">
            <option value="PRL">
        </datalist>
    </div>

</div>
</div>

<div class="modal-footer">

    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

    <button type="submit" class="btn btn-primary" id="submitBtn">
        <?php echo $editEmployee ? 'Update Employee' : 'Save Employee'; ?>
    </button>

</div>

</form>

</div>
</div>
</div>

<!-- JAVASCRIPT -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

const employeeModalEl = document.getElementById('employeeModal');
const employeeModal   = new bootstrap.Modal(employeeModalEl);

const employeeForm   = document.getElementById('employeeForm');
const npsGradeSelect = document.getElementById('nps_grade');
const currentBasic   = document.getElementById('current_basic');
const selectedGrade  = document.getElementById('selected_grade');
const empTypeSelect  = document.getElementById('emp_type');

// emp type currently used as list filter ('' = all)
const defaultType = <?php echo json_encode($filterType ?? ''); ?>;

// ========================================================
// NPS GRADE DROPDOWN -> grade + basic display
// ========================================================

function updateNpsFields()
{
    const value = npsGradeSelect.value;

    if (!value) {
        currentBasic.value  = '';
        selectedGrade.value = '';
        return;
    }

    const parts = value.split('|');

    if (parts.length === 2) {
        selectedGrade.value = parts[0];
        currentBasic.value  = parts[1];
    }
}

npsGradeSelect.addEventListener('change', updateNpsFields);

// ========================================================
// PREPARE ADD
// (form.reset() would restore the EDIT values when the page
//  was opened with ?edit=, so fields are cleared manually)
// ========================================================

function prepareAdd()
{
    employeeForm
        .querySelectorAll('input[type="text"], input[type="number"]')
        .forEach(function (input) {
            input.value = '';
        });

    employeeForm
        .querySelectorAll('select')
        .forEach(function (select) {
            select.selectedIndex = 0;
        });

    // unlock emp type (it is locked while editing) and pre-select the list filter
    Array.from(empTypeSelect.options).forEach(function (opt) {
        opt.disabled = false;
    });
    empTypeSelect.value = defaultType;

    document.getElementById('form_action').value = 'add';
    document.getElementById('form_id').value     = '';

    document.getElementById('modalTitle').textContent = 'Add Employee';
    document.getElementById('submitBtn').textContent  = 'Save Employee';

    employeeModal.show();
}

// ========================================================
// AUTO OPEN EDIT MODAL
// ========================================================

<?php if ($editEmployee): ?>

document.addEventListener('DOMContentLoaded', function () {
    updateNpsFields();
    employeeModal.show();
});

// Clean ?edit= / ?etype= from the URL (keep type + search filter)

employeeModalEl.addEventListener('hidden.bs.modal', function () {
    if (window.location.search.indexOf('edit=') !== -1) {
        window.history.replaceState({}, '', 'emp_crud.php' + <?php echo json_encode($backQuery !== '' ? '?' . $backQuery : ''); ?>);
    }
});

<?php endif; ?>

</script>

</body>
</html>