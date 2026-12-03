
<?php
// ============================================================
// emp_crud.php
// CRUD for nps_tbl
//
// Database : nps_db
// Table    : nps_tbl
//
// grade_administrative = INDEPENDENT / MANUAL
// grade                  = NPS 2015 GRADE
// current_basic          = NPS 2015 BASIC SLOT
// ============================================================

session_start();


// ============================================================
// DATABASE CONNECTION
// ============================================================

$host = "localhost";
$db   = "nps_db";
$user = "root";
$pass = "";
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
// NPS 2015 PAY SCALE
// ============================================================

$nps_2015_slots = [

    'Grade_1' => [
        78000
    ],

    'Grade_2' => [
        66000, 68480, 71050, 73720, 76490
    ],

    'Grade_3' => [
        56500, 58760, 61120, 63570,
        66120, 68770, 71530, 74400
    ],

    'Grade_4' => [
        50000, 52000, 54080, 56250, 58500,
        60840, 63280, 65820, 68460, 71200
    ],

    'Grade_5' => [
        43000, 44940, 46970, 49090, 51300,
        53610, 56030, 58560, 61200, 63960,
        66840, 69850
    ],

    'Grade_6' => [
        35500, 37280, 39150, 41110, 43170,
        45330, 47600, 49980, 52480, 55110,
        57870, 60770, 63810, 67010
    ],

    'Grade_7' => [
        29000, 30450, 31980, 33580, 35260,
        37030, 38890, 40840, 42890, 45040,
        47300, 49670, 52160, 54770, 57510,
        60390, 63410
    ],

    'Grade_8' => [
        23000, 24150, 25360, 26630, 27970,
        29370, 30840, 32390, 34010, 35720,
        37510, 39390, 41360, 43430, 45610,
        47900, 50300, 52820, 55470
    ],

    'Grade_9' => [
        22000, 23100, 24260, 25480, 26760,
        28100, 29510, 30990, 32540, 34170,
        35880, 37680, 39570, 41550, 43630,
        45820, 48120, 50530, 53060
    ],

    'Grade_10' => [
        16000, 16800, 17640, 18530, 19460,
        20440, 21470, 22550, 23680, 24870,
        26120, 27430, 28810, 30260, 31780,
        33370, 35040, 36800, 38640
    ],

    'Grade_11' => [
        12500, 13130, 13790, 14480, 15210,
        15980, 16780, 17620, 18510, 19440,
        20420, 21450, 22530, 23660, 24850,
        26100, 27410, 28790, 30230
    ],

    'Grade_12' => [
        11300, 11870, 12470, 13100, 13760,
        14450, 15180, 15940, 16740, 17580,
        18460, 19390, 20360, 21380, 22450,
        23580, 24760, 26000, 27300
    ],

    'Grade_13' => [
        11000, 11550, 12130, 12740, 13380,
        14050, 14760, 15500, 16280, 17100,
        17960, 18860, 19810, 20810, 21860,
        22960, 24110, 25320, 26590
    ],

    'Grade_14' => [
        10200, 10710, 11250, 11820, 12420,
        13050, 13710, 14400, 15120, 15880,
        16680, 17520, 18400, 19320, 20290,
        21310, 22380, 23500, 24680
    ],

    'Grade_15' => [
        9700, 10190, 10700, 11240, 11810,
        12410, 13040, 13700, 14390, 15110,
        15870, 16670, 17510, 18390, 19310,
        20280, 21300, 22370, 23490
    ],

    'Grade_16' => [
        9300, 9770, 10260, 10780, 11320,
        11890, 12490, 13120, 13780, 14470,
        15200, 15960, 16760, 17600, 18480,
        19410, 20390, 21410, 22490
    ],

    'Grade_17' => [
        9000, 9450, 9930, 10430, 10960,
        11510, 12090, 12700, 13340, 14010,
        14720, 15460, 16240, 17060, 17920,
        18820, 19770, 20760, 21800
    ],

    'Grade_18' => [
        8800, 9240, 9710, 10200, 10710,
        11250, 11820, 12420, 13050, 13710,
        14400, 15120, 15880, 16680, 17520,
        18400, 19320, 20290, 21310
    ],

    'Grade_19' => [
        8500, 8930, 9380, 9850, 10350,
        10870, 11420, 12000, 12600, 13230,
        13900, 14600, 15330, 16100, 16910,
        17760, 18650, 19590, 20570
    ],

    'Grade_20' => [
        8250, 8670, 9110, 9570, 10050,
        10560, 11090, 11650, 12240, 12860,
        13510, 14190, 14900, 15650, 16440,
        17270, 18140, 19050, 20010
    ]
];


// ============================================================
// CREATE BASIC => GRADE MAP
// ============================================================

$basicToGrade = [];

foreach ($nps_2015_slots as $grade => $slots) {

    foreach ($slots as $basic) {

        $basicToGrade[(int)$basic] = $grade;

    }

}


// ============================================================
// ESCAPE HTML
// ============================================================

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


// ============================================================
// DELETE
// ============================================================

if (isset($_GET['delete'])) {

    $id = (int)$_GET['delete'];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            DELETE FROM nps_tbl
            WHERE id = ?
        ");

        $stmt->execute([$id]);

        $_SESSION['message'] = "Employee deleted successfully.";
        $_SESSION['message_type'] = "success";
    }

    header("Location: emp_crud.php");
    exit;
}


// ============================================================
// ADD / UPDATE
// ============================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    $ho_emp_id = trim($_POST['ho_emp_id'] ?? '');
    $factory_emp_id = trim($_POST['factory_emp_id'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $designation = trim($_POST['designation'] ?? '');
    $division = trim($_POST['division'] ?? '');
    $section = trim($_POST['section'] ?? '');

    // ========================================================
    // ADMINISTRATIVE GRADE
    // THIS IS INDEPENDENT
    // ========================================================

    $grade_administrative =
        trim($_POST['grade_administrative'] ?? '');

    if ($grade_administrative === '') {
        $grade_administrative = null;
    }


    // ========================================================
    // NPS GRADE
    // Value will be like:
    //
    // Grade_6|43170
    // Grade_9|26760
    // ========================================================

    $nps_grade_value =
        trim($_POST['nps_grade'] ?? '');

    $grade = null;
    $current_basic = null;


    if ($nps_grade_value !== '') {

        $parts = explode('|', $nps_grade_value);

        if (count($parts) === 2) {

            $selectedGrade = $parts[0];
            $selectedBasic = (int)$parts[1];


            // Verify grade exists
            // Verify basic belongs to selected grade

            if (
                isset($nps_2015_slots[$selectedGrade]) &&
                in_array(
                    $selectedBasic,
                    $nps_2015_slots[$selectedGrade],
                    true
                )
            ) {

                $grade = $selectedGrade;
                $current_basic = $selectedBasic;

            }

        }

    }


    // ========================================================
    // ADD
    // ========================================================

    if ($action === 'add') {

        $stmt = $pdo->prepare("
            INSERT INTO nps_tbl
            (
                ho_emp_id,
                factory_emp_id,
                name,
                designation,
                division,
                section,
                grade_administrative,
                grade,
                current_basic
            )
            VALUES
            (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([

            $ho_emp_id !== ''
                ? $ho_emp_id
                : null,

            $factory_emp_id !== ''
                ? $factory_emp_id
                : null,

            $name !== ''
                ? $name
                : null,

            $designation !== ''
                ? $designation
                : null,

            $division !== ''
                ? $division
                : null,

            $section !== ''
                ? $section
                : null,

            $grade_administrative,

            $grade,

            $current_basic

        ]);

        $_SESSION['message'] =
            "Employee added successfully.";

        $_SESSION['message_type'] =
            "success";

        header("Location: emp_crud.php");
        exit;
    }


    // ========================================================
    // UPDATE
    // ========================================================

    if ($action === 'update') {

        $id = (int)($_POST['id'] ?? 0);

        if ($id > 0) {

            $stmt = $pdo->prepare("
                UPDATE nps_tbl
                SET
                    ho_emp_id = ?,
                    factory_emp_id = ?,
                    name = ?,
                    designation = ?,
                    division = ?,
                    section = ?,
                    grade_administrative = ?,
                    grade = ?,
                    current_basic = ?
                WHERE id = ?
            ");

            $stmt->execute([

                $ho_emp_id !== ''
                    ? $ho_emp_id
                    : null,

                $factory_emp_id !== ''
                    ? $factory_emp_id
                    : null,

                $name !== ''
                    ? $name
                    : null,

                $designation !== ''
                    ? $designation
                    : null,

                $division !== ''
                    ? $division
                    : null,

                $section !== ''
                    ? $section
                    : null,

                $grade_administrative,

                $grade,

                $current_basic,

                $id

            ]);

            $_SESSION['message'] =
                "Employee updated successfully.";

            $_SESSION['message_type'] =
                "success";
        }

        header("Location: emp_crud.php");
        exit;
    }

}


// ============================================================
// GET EDIT EMPLOYEE
// ============================================================

$editEmployee = null;

if (isset($_GET['edit'])) {

    $id = (int)$_GET['edit'];

    if ($id > 0) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM nps_tbl
            WHERE id = ?
        ");

        $stmt->execute([$id]);

        $editEmployee = $stmt->fetch();

    }

}


// ============================================================
// SEARCH
// ============================================================

$search = trim($_GET['search'] ?? '');

if ($search !== '') {

    $stmt = $pdo->prepare("
        SELECT *
        FROM nps_tbl
        WHERE
            name LIKE ?
            OR ho_emp_id LIKE ?
            OR factory_emp_id LIKE ?
            OR designation LIKE ?
            OR division LIKE ?
            OR section LIKE ?
            OR grade_administrative LIKE ?
            OR grade LIKE ?
        ORDER BY id DESC
    ");

    $like = "%{$search}%";

    $stmt->execute([
        $like,
        $like,
        $like,
        $like,
        $like,
        $like,
        $like,
        $like
    ]);

} else {

    $stmt = $pdo->query("
        SELECT *
        FROM nps_tbl
        ORDER BY id DESC
    ");

}

$employees = $stmt->fetchAll();


// ============================================================
// FLASH MESSAGE
// ============================================================

$message =
    $_SESSION['message'] ?? '';

$messageType =
    $_SESSION['message_type'] ?? '';

unset($_SESSION['message']);
unset($_SESSION['message_type']);

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>NPS Employee Management</title>


<!-- BOOTSTRAP -->

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">

<style>

body {
    background: #f4f6f9;
}

.container-fluid {
    padding: 25px;
}

.card {
    border: none;
    box-shadow: 0 2px 12px rgba(0,0,0,.08);
}

.table-responsive {
    max-height: 650px;
    overflow: auto;
}

.table thead th {
    position: sticky;
    top: 0;
    z-index: 5;
    white-space: nowrap;
}

.table td {
    vertical-align: middle;
}

.grade-badge {
    font-weight: 600;
}

.salary-option {
    font-family: monospace;
}

.form-label {
    font-weight: 600;
}

</style>

</head>


<body>


<div class="container-fluid">


<!-- ===================================================== -->
<!-- HEADER -->
<!-- ===================================================== -->

<div class="d-flex justify-content-between align-items-center mb-4">

    <div>

        <h2 class="mb-1">
            NPS Employee Management
        </h2>

        <div class="text-muted">
            Employee information and NPS 2015 Pay Scale
        </div>

    </div>


    <button
        type="button"
        class="btn btn-primary float-end"
        data-bs-toggle="modal"
        data-bs-target="#employeeModal"
        onclick="prepareAdd()"
    >
        + Add Employee
    </button>
	<a href="index.php" class="btn btn-success"><i class="fa fa-arrow-left"></i> Back</a>

</div>


<!-- ===================================================== -->
<!-- FLASH MESSAGE -->
<!-- ===================================================== -->

<?php if ($message): ?>

<div class="alert alert-<?php echo e($messageType); ?> alert-dismissible fade show">

    <?php echo e($message); ?>

    <button
        type="button"
        class="btn-close"
        data-bs-dismiss="alert">
    </button>

</div>

<?php endif; ?>


<!-- ===================================================== -->
<!-- SEARCH -->
<!-- ===================================================== -->

<div class="card mb-4">

<div class="card-body">

<form method="GET">

<div class="row g-2">

<div class="col-md-10">

<input
    type="text"
    name="search"
    class="form-control"
    placeholder="Search employee..."
    value="<?php echo e($search); ?>"
>

</div>


<div class="col-md-2 d-grid">

<button
    type="submit"
    class="btn btn-dark"
>
    Search
</button>

</div>

</div>

</form>

</div>

</div>


<!-- ===================================================== -->
<!-- EMPLOYEE TABLE -->
<!-- ===================================================== -->

<div class="card">

<div class="card-body">


<div class="d-flex justify-content-between mb-3">

<h5>
    Employee List
</h5>

<span class="badge bg-secondary">

<?php echo count($employees); ?>

records

</span>

</div>


<div class="table-responsive">

<table class="table table-bordered table-hover table-sm">


<thead class="table-dark">

<tr>

<th>ID</th>

<th>HO Emp ID</th>

<th>Factory Emp ID</th>

<th>Name</th>

<th>Designation</th>

<th>Division</th>

<th>Section</th>

<th>Administrative Grade</th>

<th>NPS Grade</th>

<th>Current Basic</th>

<th>Action</th>

</tr>

</thead>


<tbody>


<?php if (!$employees): ?>

<tr>

<td
    colspan="11"
    class="text-center text-muted py-4"
>

No employee found.

</td>

</tr>

<?php endif; ?>


<?php foreach ($employees as $employee): ?>

<tr>


<td>

<?php echo e($employee['id']); ?>

</td>


<td>

<?php echo e($employee['ho_emp_id']); ?>

</td>


<td>

<?php echo e($employee['factory_emp_id']); ?>

</td>


<td>

<strong>

<?php echo e($employee['name']); ?>

</strong>

</td>


<td>

<?php echo e($employee['designation']); ?>

</td>


<td>

<?php echo e($employee['division']); ?>

</td>


<td>

<?php echo e($employee['section']); ?>

</td>


<!-- ================================================= -->
<!-- ADMINISTRATIVE GRADE -->
<!-- ================================================= -->

<td>

<?php if (!empty($employee['grade_administrative'])): ?>

<span class="badge bg-secondary">

<?php
echo e(
    $employee['grade_administrative']
);
?>

</span>

<?php else: ?>

<span class="text-muted">
    —
</span>

<?php endif; ?>

</td>


<!-- ================================================= -->
<!-- NPS GRADE -->
<!-- ================================================= -->

<td>

<?php if (!empty($employee['grade'])): ?>

<span class="badge bg-success">

<?php echo e($employee['grade']); ?>

</span>

<?php else: ?>

<span class="badge bg-danger">

NULL

</span>

<?php endif; ?>

</td>


<!-- ================================================= -->
<!-- CURRENT BASIC -->
<!-- ================================================= -->

<td class="text-end">

<?php if ($employee['current_basic'] !== null): ?>

<?php
echo number_format(
    (int)$employee['current_basic']
);
?>

<?php else: ?>

<span class="text-danger">

NULL

</span>

<?php endif; ?>

</td>


<!-- ================================================= -->
<!-- ACTION -->
<!-- ================================================= -->

<td class="text-nowrap">

<a
    href="?edit=<?php echo (int)$employee['id']; ?>"
    class="btn btn-sm btn-warning"
>
    Edit
</a>


<a
    href="?delete=<?php echo (int)$employee['id']; ?>"
    class="btn btn-sm btn-danger"
    onclick="return confirm('Delete this employee?');"
>
    Delete
</a>

</td>


</tr>

<?php endforeach; ?>


</tbody>

</table>

</div>

</div>

</div>

</div>


<!-- ===================================================== -->
<!-- ADD / EDIT MODAL -->
<!-- ===================================================== -->

<div
    class="modal fade"
    id="employeeModal"
    tabindex="-1"
>

<div class="modal-dialog modal-xl modal-dialog-scrollable">

<div class="modal-content">


<form method="POST">


<div class="modal-header">

<h5 class="modal-title">

<?php

echo $editEmployee
    ? 'Edit Employee'
    : 'Add Employee';

?>

</h5>


<button
    type="button"
    class="btn-close"
    data-bs-dismiss="modal"
></button>

</div>


<div class="modal-body">


<input
    type="hidden"
    name="action"
    value="<?php

    echo $editEmployee
        ? 'update'
        : 'add';

    ?>"
>


<?php if ($editEmployee): ?>

<input
    type="hidden"
    name="id"
    value="<?php
    echo (int)$editEmployee['id'];
    ?>"
>

<?php endif; ?>


<div class="row g-3">


<!-- ================================================= -->
<!-- HO EMP ID -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

HO Employee ID

</label>

<input
    type="text"
    name="ho_emp_id"
    class="form-control"
    value="<?php
    echo e(
        $editEmployee['ho_emp_id'] ?? ''
    );
    ?>"
>

</div>


<!-- ================================================= -->
<!-- FACTORY EMP ID -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

Factory Employee ID

</label>

<input
    type="text"
    name="factory_emp_id"
    class="form-control"
    value="<?php
    echo e(
        $editEmployee['factory_emp_id'] ?? ''
    );
    ?>"
>

</div>


<!-- ================================================= -->
<!-- NAME -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

Name <span class="text-danger">*</span>

</label>

<input
    type="text"
    name="name"
    class="form-control"
    required
    value="<?php
    echo e(
        $editEmployee['name'] ?? ''
    );
    ?>"
>

</div>


<!-- ================================================= -->
<!-- DESIGNATION -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

Designation

</label>

<input
    type="text"
    name="designation"
    class="form-control"
    value="<?php
    echo e(
        $editEmployee['designation'] ?? ''
    );
    ?>"
>

</div>


<!-- ================================================= -->
<!-- DIVISION -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

Division

</label>

<input
    type="text"
    name="division"
    class="form-control"
    value="<?php
    echo e(
        $editEmployee['division'] ?? ''
    );
    ?>"
>

</div>


<!-- ================================================= -->
<!-- SECTION -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

Section

</label>

<input
    type="text"
    name="section"
    class="form-control"
    value="<?php
    echo e(
        $editEmployee['section'] ?? ''
    );
    ?>"
>

</div>


<!-- ================================================= -->
<!-- ADMINISTRATIVE GRADE -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

Administrative Grade

</label>


<select
    name="grade_administrative"
    class="form-select"
>

<option value="">

-- Select Administrative Grade --

</option>


<?php foreach ($nps_2015_slots as $adminGrade => $slots): ?>

<option
    value="<?php echo e($adminGrade); ?>"
    <?php

    if (
        isset(
            $editEmployee['grade_administrative']
        ) &&
        $editEmployee['grade_administrative']
        === $adminGrade
    ) {

        echo 'selected';

    }

    ?>
>

<?php echo e($adminGrade); ?>

</option>

<?php endforeach; ?>

</select>


<div class="form-text">

This is independent from current basic salary.

</div>

</div>


<!-- ================================================= -->
<!-- NPS GRADE + BASIC -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

NPS Grade / Basic

</label>


<select
    name="nps_grade"
    id="nps_grade"
    class="form-select"
>

<option value="">

-- Select NPS Grade & Basic --

</option>


<?php foreach ($nps_2015_slots as $gradeName => $slots): ?>


<optgroup
    label="<?php echo e($gradeName); ?>"
>


<?php foreach ($slots as $basic): ?>

<?php

$optionValue =
    $gradeName . '|' . $basic;

$isSelected = false;

if ($editEmployee) {

    if (
        $editEmployee['grade'] === $gradeName &&
        (int)$editEmployee['current_basic']
        === (int)$basic
    ) {

        $isSelected = true;

    }

}

?>


<option
    value="<?php echo e($optionValue); ?>"
    <?php echo $isSelected
        ? 'selected'
        : ''; ?>
>

<?php echo e($gradeName); ?>
 -
 <?php echo number_format($basic); ?>

</option>


<?php endforeach; ?>


</optgroup>


<?php endforeach; ?>

</select>


<div class="form-text">

Selecting an NPS slot automatically sets
<strong>Grade</strong> and
<strong>Current Basic</strong>.

</div>

</div>


<!-- ================================================= -->
<!-- CURRENT BASIC -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

Current Basic

</label>


<input
    type="number"
    id="current_basic"
    class="form-control"
    readonly
    value="<?php

    echo e(
        $editEmployee['current_basic'] ?? ''
    );

    ?>"
>


<div class="form-text">

Automatically populated from NPS Grade / Basic.

</div>

</div>


<!-- ================================================= -->
<!-- SELECTED NPS GRADE DISPLAY -->
<!-- ================================================= -->

<div class="col-md-6">

<label class="form-label">

Selected NPS Grade

</label>


<input
    type="text"
    id="selected_grade"
    class="form-control"
    readonly
    value="<?php

    echo e(
        $editEmployee['grade'] ?? ''
    );

    ?>"
>


</div>


</div>

</div>


<!-- ================================================= -->
<!-- FOOTER -->
<!-- ================================================= -->

<div class="modal-footer">

<button
    type="button"
    class="btn btn-secondary"
    data-bs-dismiss="modal"
>

Cancel

</button>


<button
    type="submit"
    class="btn btn-primary"
>

<?php

echo $editEmployee
    ? 'Update Employee'
    : 'Save Employee';

?>

</button>

</div>


</form>

</div>

</div>

</div>


<!-- ===================================================== -->
<!-- JAVASCRIPT -->
<!-- ===================================================== -->

<script
src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>


<script>


// ========================================================
// NPS GRADE DROPDOWN
// Automatically display grade + basic
// ========================================================

const npsGradeSelect =
    document.getElementById('nps_grade');

const currentBasic =
    document.getElementById('current_basic');

const selectedGrade =
    document.getElementById('selected_grade');


function updateNpsFields()
{

    const value =
        npsGradeSelect.value;


    if (!value) {

        currentBasic.value = '';
        selectedGrade.value = '';

        return;
    }


    const parts =
        value.split('|');


    if (parts.length === 2) {

        selectedGrade.value =
            parts[0];

        currentBasic.value =
            parts[1];

    }

}


npsGradeSelect.addEventListener(
    'change',
    updateNpsFields
);


// ========================================================
// PREPARE ADD
// ========================================================

function prepareAdd()
{

    const form =
        document.querySelector(
            '#employeeModal form'
        );


    form.reset();


    // Restore action to ADD

    form.querySelector(
        'input[name="action"]'
    ).value = 'add';


    // Remove edit ID

    const idInput =
        form.querySelector(
            'input[name="id"]'
        );

    if (idInput) {

        idInput.remove();

    }


    currentBasic.value = '';
    selectedGrade.value = '';

}


// ========================================================
// AUTO OPEN EDIT MODAL
// ========================================================

<?php if ($editEmployee): ?>

document.addEventListener(
    'DOMContentLoaded',
    function()
    {

        updateNpsFields();


        const modalElement =
            document.getElementById(
                'employeeModal'
            );


        const modal =
            new bootstrap.Modal(
                modalElement
            );


        modal.show();

    }
);

<?php endif; ?>


</script>


</body>

</html>