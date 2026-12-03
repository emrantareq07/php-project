
<?php
session_start();

/* =====================================================
   DATABASE CONNECTION
===================================================== */

$host = "localhost";
$username = "root";
$password = "";
$database = "dnothi_egp_db";

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");


/* =====================================================
   APPLICATION TYPE
===================================================== */

// Only these two application types are accepted.
$allowed_app_types = [
    'dnothi_user_id',
    'dnothi_user_assign'
];

$app_type = $_POST['app_type']
    ?? $_GET['app_type']
    ?? 'dnothi_user_assign';

if (!in_array($app_type, $allowed_app_types, true)) {
    die("Invalid application type.");
}

$show_dnothi_id = ($app_type === 'dnothi_user_assign');


/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =====================================================
   HELPER FUNCTIONS
===================================================== */

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function uploadFile($file, $folder) {

    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("File upload failed.");
    }

    // Maximum 5 MB
    $maxSize = 5 * 1024 * 1024;

    if ($file['size'] > $maxSize) {
        throw new Exception("File size must not exceed 5 MB.");
    }

    $allowedMimeTypes = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    if (!isset($allowedMimeTypes[$mimeType])) {
        throw new Exception(
            "Only PDF, JPG, JPEG and PNG files are allowed."
        );
    }

    if (!is_dir($folder)) {
        if (!mkdir($folder, 0750, true) && !is_dir($folder)) {
            throw new Exception("Unable to create upload folder.");
        }
    }

    $newFileName = bin2hex(random_bytes(16))
                 . '.'
                 . $allowedMimeTypes[$mimeType];

    $destination = $folder . '/' . $newFileName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new Exception("Unable to save uploaded file.");
    }

    return $newFileName;
}


/* =====================================================
   FETCH DROPDOWN DATA
===================================================== */

$divisions = [];
$departments = [];
$designations = [];

$result = $conn->query(
    "SELECT id, division FROM division ORDER BY division ASC"
);

if (!$result) {
    die("Division query failed: " . $conn->error);
}

while ($row = $result->fetch_assoc()) {
    $divisions[] = $row;
}


$result = $conn->query(
    "SELECT id, department_en FROM department ORDER BY department_en ASC"
);

if (!$result) {
    die("Department query failed: " . $conn->error);
}

while ($row = $result->fetch_assoc()) {
    $departments[] = $row;
}


$result = $conn->query(
    "SELECT id, designation_en, designtaion_bn
     FROM designation
     ORDER BY designation_en ASC"
);

if (!$result) {
    die("Designation query failed: " . $conn->error);
}

while ($row = $result->fetch_assoc()) {
    $designations[] = $row;
}


/* =====================================================
   FORM SUBMISSION
===================================================== */

$success = "";
$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        /* CSRF validation */
        if (
            empty($_POST['csrf_token']) ||
            !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
        ) {
            throw new Exception("Invalid form submission. Please try again.");
        }

        /* Application type validation */
        $app_type = $_POST['app_type'] ?? '';

        if (!in_array($app_type, $allowed_app_types, true)) {
            throw new Exception("Invalid application type.");
        }

        $show_dnothi_id = ($app_type === 'dnothi_user_assign');


        /* Collect form values */

        $emp_type = trim($_POST['emp_type'] ?? '');
        $emp_id = trim($_POST['emp_id'] ?? '');

        $name_bn = trim($_POST['name_bn'] ?? '');
        $name_en = trim($_POST['name_en'] ?? '');

        $nid_no = trim($_POST['nid_no'] ?? '');
        $dob = trim($_POST['dob'] ?? '');

        $mobile_no = trim($_POST['mobile_no'] ?? '');
        $gender = trim($_POST['gender'] ?? '');

        $division = trim($_POST['division'] ?? '');
        $department = trim($_POST['department'] ?? '');

        $designation_en = trim($_POST['designation_en'] ?? '');
        $designation_bn = '';

        $ref_no = trim($_POST['ref_no'] ?? '');

        // D-Nothi ID is only collected for Doptor Assign.
        $dnothi_id = null;

        if ($show_dnothi_id) {
            $dnothi_id = trim($_POST['dnothi_id'] ?? '');

            if ($dnothi_id === '') {
                throw new Exception("D-Nothi ID is required.");
            }
        }


        /* Validate required fields */

        if (!in_array($emp_type, ['Officer', 'Staff'], true)) {
            throw new Exception("Please select Employee Type.");
        }

        if ($emp_id === '') {
            throw new Exception("Employee ID is required.");
        }

        if ($name_bn === '' || $name_en === '') {
            throw new Exception("Both Bangla and English names are required.");
        }

        if ($nid_no === '') {
            throw new Exception("NID Number is required.");
        }

        if (!in_array($gender, ['Male', 'Female'], true)) {
            throw new Exception("Please select Gender.");
        }

        if ($division === '' || $department === '') {
            throw new Exception("Please select Division and Department.");
        }

        if ($designation_en === '') {
            throw new Exception("Please select Designation.");
        }


        /* Validate division against database */

        $stmt = $conn->prepare(
            "SELECT division FROM division WHERE division = ? LIMIT 1"
        );

        $stmt->bind_param("s", $division);
        $stmt->execute();

        if (!$stmt->get_result()->fetch_assoc()) {
            throw new Exception("Invalid Division selected.");
        }

        $stmt->close();


        /* Validate department against database */

        $stmt = $conn->prepare(
            "SELECT department_en FROM department
             WHERE department_en = ? LIMIT 1"
        );

        $stmt->bind_param("s", $department);
        $stmt->execute();

        if (!$stmt->get_result()->fetch_assoc()) {
            throw new Exception("Invalid Department selected.");
        }

        $stmt->close();


        /* Fetch Bangla designation from database */

        $stmt = $conn->prepare(
            "SELECT designtaion_bn
             FROM designation
             WHERE designation_en = ?
             LIMIT 1"
        );

        $stmt->bind_param("s", $designation_en);
        $stmt->execute();

        $designationRow = $stmt->get_result()->fetch_assoc();

        if (!$designationRow) {
            throw new Exception("Invalid Designation selected.");
        }

        $designation_bn = $designationRow['designtaion_bn'] ?? '';

        $stmt->close();


        /* Validate date */

        if ($dob !== '') {
            $date = DateTime::createFromFormat('Y-m-d', $dob);

            if (!$date || $date->format('Y-m-d') !== $dob) {
                throw new Exception("Invalid Date of Birth.");
            }
        } else {
            $dob = null;
        }


        /* Upload attachments */

        $nid_attachment = uploadFile(
            $_FILES['nid_attachment'] ?? null,
            'uploads/nid'
        );

        $ref_attachment = uploadFile(
            $_FILES['ref_attachment'] ?? null,
            'uploads/ref'
        );


        /* =================================================
           INSERT DATA
        ================================================= */

        $sql = "INSERT INTO d_nothi_user_tbl (
                    app_type,
                    emp_type,
                    emp_id,
                    name_bn,
                    name_en,
                    nid_no,
                    nid_attachment,
                    dob,
                    mobile_no,
                    gender,
                    division,
                    department,
                    designation_bn,
                    designation_en,
                    ref_no,
                    ref_attachment,
                    dnothi_id
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                )";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("SQL Prepare Failed: " . $conn->error);
        }

        $stmt->bind_param(
            "sssssssssssssssss",
            $app_type,
            $emp_type,
            $emp_id,
            $name_bn,
            $name_en,
            $nid_no,
            $nid_attachment,
            $dob,
            $mobile_no,
            $gender,
            $division,
            $department,
            $designation_bn,
            $designation_en,
            $ref_no,
            $ref_attachment,
            $dnothi_id
        );

        if (!$stmt->execute()) {
            throw new Exception("Database Insert Failed: " . $stmt->error);
        }

        $stmt->close();

        $success = "Application submitted successfully.";

        // Generate a new CSRF token after successful submission.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    } catch (Throwable $ex) {

        $error = $ex->getMessage();

    }
}


/* =====================================================
   PAGE TITLE
===================================================== */

$pageTitle = $show_dnothi_id
    ? "D-Nothi Doptor Assign Application"
    : "D-Nothi New User ID Application";

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?></title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Select2 -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css"
          rel="stylesheet">

    <style>

        body {
            background: #f1f5f9;
        }

        .main-container {
            max-width: 1100px;
            margin: 35px auto;
        }

        .form-card {
            border: none;
            border-radius: 12px;
            overflow: hidden;
        }

        .form-header {
            background: #0d6efd;
            color: white;
            padding: 25px;
            text-align: center;
        }

        .form-section {
            background: #eaf2ff;
            padding: 10px 15px;
            border-left: 4px solid #0d6efd;
            margin-top: 20px;
            margin-bottom: 18px;
            font-weight: 600;
        }

        .form-label {
            font-weight: 600;
        }

        .form-control,
        .form-select {
            min-height: 43px;
        }

        .select2-container {
            width: 100% !important;
        }

        .select2-container .select2-selection--single {
            height: 43px;
            padding: 7px;
            border: 1px solid #dee2e6;
        }

        .select2-selection__arrow {
            height: 40px !important;
        }

        .required {
            color: red;
        }

    </style>

</head>

<body>

<div class="container main-container">

    <div class="card shadow form-card">

        <!-- HEADER -->

        <div class="form-header">

            <h3 class="fw-bold">
                Jamuna Fertilizer Company Limited
            </h3>

            <h5 class="mb-0">
                <?= e($pageTitle) ?>
            </h5>

        </div>


        <div class="card-body p-4">

            <!-- SUCCESS MESSAGE -->

            <?php if ($success): ?>

                <div class="alert alert-success">
                    <?= e($success) ?>
                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if ($error): ?>

                <div class="alert alert-danger">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>


            <form method="POST"
                  enctype="multipart/form-data">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="app_type"
                       value="<?= e($app_type) ?>">


                <!-- EMPLOYEE INFORMATION -->

                <div class="form-section">
                    Employee Information
                </div>


                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">
                            Employee Type <span class="required">*</span>
                        </label>

                        <select name="emp_type"
                                class="form-select"
                                required>

                            <option value="">Select Employee Type</option>

                            <option value="Officer">Officer</option>
                            <option value="Staff">Staff</option>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Employee ID <span class="required">*</span>
                        </label>

                        <input type="text"
                               name="emp_id"
                               class="form-control"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Employee Name (Bangla)
                            <span class="required">*</span>
                        </label>

                        <input type="text"
                               name="name_bn"
                               class="form-control"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Employee Name (English)
                            <span class="required">*</span>
                        </label>

                        <input type="text"
                               name="name_en"
                               class="form-control"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            NID Number <span class="required">*</span>
                        </label>

                        <input type="text"
                               name="nid_no"
                               class="form-control"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Date of Birth
                        </label>

                        <input type="date"
                               name="dob"
                               class="form-control">

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Mobile Number
                        </label>

                        <input type="text"
                               name="mobile_no"
                               class="form-control">

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Gender <span class="required">*</span>
                        </label>

                        <select name="gender"
                                class="form-select"
                                required>

                            <option value="">Select Gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>

                        </select>

                    </div>

                </div>


                <!-- D-NOTHI ID: ONLY FOR ASSIGN -->

                <?php if ($show_dnothi_id): ?>

                    <div class="form-section">
                        D-Nothi Assignment Information
                    </div>

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label">
                                D-Nothi ID
                                <span class="required">*</span>
                            </label>

                            <input type="text"
                                   name="dnothi_id"
                                   class="form-control"
                                   placeholder="Enter D-Nothi ID"
                                   required>

                        </div>

                    </div>

                <?php endif; ?>


                <!-- OFFICE INFORMATION -->

                <div class="form-section">
                    Office Information
                </div>


                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">
                            Division <span class="required">*</span>
                        </label>

                        <select name="division"
                                id="division"
                                class="form-select"
                                required>

                            <option value="">Select Division</option>

                            <?php foreach ($divisions as $row): ?>

                                <option value="<?= e($row['division']) ?>">
                                    <?= e($row['division']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Department <span class="required">*</span>
                        </label>

                        <select name="department"
                                id="department"
                                class="form-select"
                                required>

                            <option value="">Select Department</option>

                            <?php foreach ($departments as $row): ?>

                                <option value="<?= e($row['department_en']) ?>">
                                    <?= e($row['department_en']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Designation (English)
                            <span class="required">*</span>
                        </label>

                        <select name="designation_en"
                                id="designation_en"
                                class="form-select"
                                required>

                            <option value="">Select Designation</option>

                            <?php foreach ($designations as $row): ?>

                                <option
                                    value="<?= e($row['designation_en']) ?>"
                                    data-bn="<?= e($row['designtaion_bn']) ?>">

                                    <?= e($row['designation_en']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Designation (Bangla)
                        </label>

                        <input type="text"
                               name="designation_bn"
                               id="designation_bn"
                               class="form-control"
                               readonly>

                    </div>

                </div>


                <!-- DOCUMENT INFORMATION -->

                <div class="form-section">
                    Document Information
                </div>


                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">
                            NID Attachment
                        </label>

                        <input type="file"
                               name="nid_attachment"
                               class="form-control"
                               accept=".pdf,.jpg,.jpeg,.png">

                        <small class="text-secondary">
                            PDF, JPG, JPEG or PNG. Maximum 5 MB.
                        </small>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Reference Number
                        </label>

                        <input type="text"
                               name="ref_no"
                               class="form-control">

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Reference Attachment
                        </label>

                        <input type="file"
                               name="ref_attachment"
                               class="form-control"
                               accept=".pdf,.jpg,.jpeg,.png">

                        <small class="text-secondary">
                            PDF, JPG, JPEG or PNG. Maximum 5 MB.
                        </small>

                    </div>

                </div>


                <!-- BUTTONS -->

                <div class="text-center mt-4">

                    <button type="submit"
                            class="btn btn-primary btn-lg px-5">

                        Submit Application

                    </button>

                    <a href="index.php"
                       class="btn btn-secondary btn-lg px-4">

                        Back

                    </a>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- JAVASCRIPT -->

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>


<script>

$(document).ready(function () {

    // Searchable dropdowns

    $('#division').select2({
        placeholder: 'Select Division',
        allowClear: true
    });

    $('#department').select2({
        placeholder: 'Select Department',
        allowClear: true
    });

    $('#designation_en').select2({
        placeholder: 'Select Designation',
        allowClear: true
    });


    // Automatically fill Bangla designation

    $('#designation_en').on('change', function () {

        let selectedOption = $(this).find(':selected');

        let banglaDesignation = selectedOption.attr('data-bn') || '';

        $('#designation_bn').val(banglaDesignation);

    });

});

</script>

</body>
</html>

