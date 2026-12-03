<?php
session_start();

// ==========================================
// 1. DATABASE CONNECTION
// ==========================================

$host     = "localhost";
$dbname   = "dnothi_egp_db";
$username = "root";
$password = "";

$conn = new mysqli($host, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

// ==========================================
// 2. CSRF TOKEN
// ==========================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ==========================================
// 3. FETCH DROPDOWN DATA
// ==========================================

// Division
$divisions = $conn->query("
    SELECT id, division
    FROM division
    ORDER BY division ASC
");

// Department
$departments = $conn->query("
    SELECT id, department_en
    FROM department
    ORDER BY department_en ASC
");

// Designation
$designations = $conn->query("
    SELECT id, designation_en, designtaion_bn
    FROM designation
    ORDER BY designation_en ASC
");

if (!$divisions || !$departments || !$designations) {
    die("Dropdown query error: " . $conn->error);
}

// ==========================================
// 4. FILE UPLOAD DIRECTORIES
// ==========================================

$nidDir = "uploads/nid/";
$refDir = "uploads/ref/";

foreach ([$nidDir, $refDir] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

// ==========================================
// 5. FILE UPLOAD FUNCTION
// ==========================================

function uploadFile($file, $directory)
{
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("File upload failed.");
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception("Maximum file size is 5 MB.");
    }

    $allowedTypes = [
        'pdf'  => ['application/pdf'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png']
    ];

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!isset($allowedTypes[$extension])) {
        throw new Exception("Only PDF, JPG, JPEG and PNG files are allowed.");
    }

    // Verify actual file MIME type
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);

    if (!in_array($mime, $allowedTypes[$extension], true)) {
        throw new Exception("Invalid file content.");
    }

    $newName     = bin2hex(random_bytes(16)) . '.' . $extension;
    $destination = $directory . $newName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new Exception("Unable to save uploaded file.");
    }

    return $destination;
}

// ==========================================
// 6. INSERT EMPLOYEE DATA
// ==========================================

$message     = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $uploadedFiles = [];

    try {

        // CSRF validation
        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
        ) {
            throw new Exception("Invalid form request. Please refresh the page.");
        }

        // Employee Information
        $emp_type  = $_POST['emp_type'] ?? '';
        $emp_id    = trim($_POST['emp_id'] ?? '');
        $dnothi_id = trim($_POST['dnothi_id'] ?? ''); // Added dnothi_id

        $name_bn = trim($_POST['name_bn'] ?? '');
        $name_en = trim($_POST['name_en'] ?? '');

        $nid_no = trim($_POST['nid_no'] ?? '');

        $dob = !empty($_POST['dob']) ? $_POST['dob'] : null;

        $mobile_no = trim($_POST['mobile_no'] ?? '');
        $gender    = $_POST['gender'] ?? '';

        // Office Information
        $division   = trim($_POST['division'] ?? '');
        $department = trim($_POST['department'] ?? '');

        $designation_bn = trim($_POST['designation_bn'] ?? '');
        $designation_en = trim($_POST['designation_en'] ?? '');

        // Reference Information
        $ref_no = trim($_POST['ref_no'] ?? '');

        // Validate required fields
        if (!in_array($emp_type, ['Officer', 'Staff'], true)) {
            throw new Exception("Please select employee type.");
        }

        if (!in_array($gender, ['Male', 'Female'], true)) {
            throw new Exception("Please select gender.");
        }

        if (
            $emp_id === '' ||
            $name_bn === '' ||
            $name_en === '' ||
            $nid_no === ''
        ) {
            throw new Exception("Please fill all required fields.");
        }

        // Validate DOB
        if ($dob !== null) {
            $date = DateTime::createFromFormat('Y-m-d', $dob);

            if (!$date || $date->format('Y-m-d') !== $dob) {
                throw new Exception("Invalid date of birth.");
            }
        }

        // Validate dropdown selections against database
        $check = $conn->prepare("SELECT id FROM division WHERE division = ?");
        $check->bind_param("s", $division);
        $check->execute();
        $check->store_result();

        if ($division !== '' && $check->num_rows === 0) {
            throw new Exception("Invalid division selected.");
        }
        $check->close();

        $check = $conn->prepare("SELECT id FROM department WHERE department_en = ?");
        $check->bind_param("s", $department);
        $check->execute();
        $check->store_result();

        if ($department !== '' && $check->num_rows === 0) {
            throw new Exception("Invalid department selected.");
        }
        $check->close();

        $check = $conn->prepare("
            SELECT id, designtaion_bn
            FROM designation
            WHERE designation_en = ?
        ");
        $check->bind_param("s", $designation_en);
        $check->execute();
        $check->bind_result($designationId, $dbDesignationBn);

        $designationFound = $check->fetch();
        $check->close();

        if ($designation_en !== '' && !$designationFound) {
            throw new Exception("Invalid designation selected.");
        }

        // Get Bangla designation directly from database
        if ($designation_en !== '') {
            $designation_bn = $dbDesignationBn;
        } else {
            $designation_bn = '';
        }

        // Upload NID attachment
        $nid_attachment = uploadFile($_FILES['nid_attachment'] ?? null, $nidDir);
        if ($nid_attachment) {
            $uploadedFiles[] = $nid_attachment;
        }

        // Upload Reference attachment
        $ref_attachment = uploadFile($_FILES['ref_attachment'] ?? null, $refDir);
        if ($ref_attachment) {
            $uploadedFiles[] = $ref_attachment;
        }

        // INSERT QUERY (Updated to include dnothi_id)
        $sql = "
            INSERT INTO d_nothi_user_tbl
            (
                emp_type,
                emp_id,
                dnothi_id,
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
                ref_attachment
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("SQL Prepare Error: " . $conn->error);
        }

        $stmt->bind_param(
            "ssssssssssssssss",
            $emp_type,
            $emp_id,
            $dnothi_id,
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
            $ref_attachment
        );

        if (!$stmt->execute()) {
            throw new Exception("Insert Error: " . $stmt->error);
        }

        $stmt->close();

        $message     = "Employee information inserted successfully!";
        $messageType = "success";

        // Generate new token after successful submission
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    } catch (Throwable $e) {

        // Remove uploaded files if insertion fails
        foreach ($uploadedFiles as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }

        $message     = "Error: " . $e->getMessage();
        $messageType = "danger";
    }
}

// HTML escaping helper
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>D-Nothi Employee Registration</title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Select2 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">

    <style>
        body {
            background: #f2f5f9;
            font-family: Arial, sans-serif;
        }
        .main-card {
            max-width: 1100px;
            margin: 30px auto;
            border: none;
            border-radius: 12px;
            overflow: hidden;
        }
        .header {
            background: #0d6efd;
            color: white;
            padding: 22px;
            text-align: center;
        }
        .header h3 {
            margin-bottom: 5px;
            font-weight: bold;
        }
        .section-title {
            background: #e9f2ff;
            padding: 11px 15px;
            font-weight: bold;
            color: #084298;
            margin: 25px 0 18px;
            border-left: 5px solid #0d6efd;
        }
        .form-label {
            font-weight: 600;
            margin-bottom: 7px;
        }
        .required {
            color: red;
        }
        .form-control,
        .form-select {
            min-height: 40px;
        }
        .select2-container {
            width: 100% !important;
        }
        .select2-container .select2-selection--single {
            height: 40px !important;
            border: 1px solid #ced4da !important;
            border-radius: 6px !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 38px !important;
            padding-left: 12px !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 38px !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__placeholder {
            color: #6c757d;
        }
        .btn-save {
            min-width: 160px;
        }
        .footer {
            background: #f8f9fa;
            padding: 15px;
            text-align: center;
            color: #6c757d;
        }
    </style>
</head>
<body>

<div class="container-fluid">
    <div class="card shadow main-card">

        <!-- HEADER -->
        <div class="header">
            <h3>D-Nothi Employee Registration Form</h3>
            <h6>Employee Information Entry System</h6>
        </div>

        <div class="card-body p-4">

            <!-- MESSAGE -->
            <?php if ($message !== ''): ?>
                <div class="alert alert-<?php echo e($messageType); ?> alert-dismissible fade show">
                    <?php echo e($message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST" action="" enctype="multipart/form-data">

                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">

                <!-- ==================================
                     1. EMPLOYEE INFORMATION
                =================================== -->
                <div class="section-title">
                    1. Employee Information
                </div>

                <div class="row g-3">

                    <!-- Employee Type -->
                    <div class="col-md-4">
                        <label class="form-label">
                            Employee Type <span class="required">*</span>
                        </label>
                        <select name="emp_type" class="form-select" required>
                            <option value="">Select Type</option>
                            <option value="Officer">Officer</option>
                            <option value="Staff">Staff</option>
                        </select>
                    </div>

                    <!-- Employee ID -->
                    <div class="col-md-4">
                        <label class="form-label">
                            Employee ID <span class="required">*</span>
                        </label>
                        <input type="text" name="emp_id" class="form-control" placeholder="Enter Employee ID" required>
                    </div>

                    <!-- D-Nothi ID (Added Field) -->
                    <div class="col-md-4">
                        <label class="form-label">
                            D-Nothi ID
                        </label>
                        <input type="text" name="dnothi_id" class="form-control" placeholder="Enter D-Nothi ID">
                    </div>

                    <!-- Gender -->
                    <div class="col-md-4">
                        <label class="form-label">
                            Gender <span class="required">*</span>
                        </label>
                        <select name="gender" class="form-select" required>
                            <option value="">Select Gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>

                    <!-- Bangla Name -->
                    <div class="col-md-4">
                        <label class="form-label">
                            Employee Name (Bangla) <span class="required">*</span>
                        </label>
                        <input type="text" name="name_bn" class="form-control" placeholder="কর্মচারীর নাম লিখুন" required>
                    </div>

                    <!-- English Name -->
                    <div class="col-md-4">
                        <label class="form-label">
                            Employee Name (English) <span class="required">*</span>
                        </label>
                        <input type="text" name="name_en" class="form-control" placeholder="Enter Employee Name" required>
                    </div>

                    <!-- DOB -->
                    <div class="col-md-6">
                        <label class="form-label">
                            Date of Birth
                        </label>
                        <input type="date" name="dob" class="form-control">
                    </div>

                    <!-- Mobile -->
                    <div class="col-md-6">
                        <label class="form-label">
                            Mobile Number
                        </label>
                        <input type="tel" name="mobile_no" class="form-control" maxlength="20" placeholder="01XXXXXXXXX">
                    </div>

                </div>

                <!-- ==================================
                     2. NATIONAL ID INFORMATION
                =================================== -->
                <div class="section-title">
                    2. National ID Information
                </div>

                <div class="row g-3">

                    <!-- NID Number -->
                    <div class="col-md-6">
                        <label class="form-label">
                            NID Number <span class="required">*</span>
                        </label>
                        <input type="text" name="nid_no" class="form-control" placeholder="Enter NID Number" required>
                    </div>

                    <!-- NID Attachment -->
                    <div class="col-md-6">
                        <label class="form-label">
                            NID Attachment
                        </label>
                        <input type="file" name="nid_attachment" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                        <small class="text-muted">
                            PDF, JPG, JPEG, PNG (Maximum 5 MB)
                        </small>
                    </div>

                </div>

                <!-- ==================================
                     3. OFFICE INFORMATION
                =================================== -->
                <div class="section-title">
                    3. Office Information
                </div>

                <div class="row g-3">

                    <!-- DIVISION DROPDOWN -->
                    <div class="col-md-6">
                        <label class="form-label">
                            Division
                        </label>
                        <select name="division" id="division" class="form-select searchable">
                            <option value="">Select Division</option>
                            <?php while ($row = $divisions->fetch_assoc()): ?>
                                <option value="<?php echo e($row['division']); ?>">
                                    <?php echo e($row['division']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <!-- DEPARTMENT DROPDOWN -->
                    <div class="col-md-6">
                        <label class="form-label">
                            Department
                        </label>
                        <select name="department" id="department" class="form-select searchable">
                            <option value="">Select Department</option>
                            <?php while ($row = $departments->fetch_assoc()): ?>
                                <option value="<?php echo e($row['department_en']); ?>">
                                    <?php echo e($row['department_en']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <!-- DESIGNATION ENGLISH -->
                    <div class="col-md-6">
                        <label class="form-label">
                            Designation (English)
                        </label>
                        <select name="designation_en" id="designation" class="form-select searchable">
                            <option value="">Select Designation</option>
                            <?php while ($row = $designations->fetch_assoc()): ?>
                                <option value="<?php echo e($row['designation_en']); ?>" data-bn="<?php echo e($row['designtaion_bn']); ?>">
                                    <?php echo e($row['designation_en']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <!-- DESIGNATION BANGLA -->
                    <div class="col-md-6">
                        <label class="form-label">
                            Designation (Bangla)
                        </label>
                        <select name="designation_bn" id="designation_bn_select" class="form-select searchable">
                            <option value="">Select Designation</option>
                            <?php 
                            // Rewind or re-query if needed, but since we already looped once, let's output fresh query if required or handle via JS. 
                            // Keeping original layout implementation logic here:
                            $designations->data_seek(0);
                            while ($row = $designations->fetch_assoc()): 
                            ?>
                                <option value="<?php echo e($row['designtaion_bn']); ?>" data-bn="<?php echo e($row['designtaion_bn']); ?>">
                                    <?php echo e($row['designtaion_bn']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                </div>

                <!-- ==================================
                     4. REFERENCE INFORMATION
                =================================== -->
                <div class="section-title">
                    4. Reference Information
                </div>

                <div class="row g-3">

                    <!-- Reference Number -->
                    <div class="col-md-6">
                        <label class="form-label">
                            Reference Number
                        </label>
                        <input type="text" name="ref_no" class="form-control" placeholder="Enter IDN / Forwarding Letter Number">
                    </div>

                    <!-- Reference Attachment -->
                    <div class="col-md-6">
                        <label class="form-label">
                            IDN / Forwarding Letter Attachment
                        </label>
                        <input type="file" name="ref_attachment" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                        <small class="text-muted">
                            PDF, JPG, JPEG, PNG (Maximum 5 MB)
                        </small>
                    </div>

                </div>

                <!-- ==================================
                     5. FORM BUTTONS
                =================================== -->
                <div class="text-center mt-5 mb-3">
                    <button type="submit" class="btn btn-primary btn-lg btn-save">
                        Save Employee
                    </button>
                    <button type="reset" class="btn btn-warning btn-lg px-4">
                        Reset
                    </button>
                    <a href="index.php"class="btn btn-secondary btn-lg px-4">Back  </a>
                </div>

            </form>

        </div>

        <div class="footer">
           <small>Design & Developed by ICT Division, BCIC.</small> 
        </div>

    </div>
</div>

<!-- ==================================
     JAVASCRIPT LIBRARIES
=================================== -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<!-- ==================================
     SELECT2 SEARCHABLE DROPDOWNS
=================================== -->
<script>
$(document).ready(function () {

    // Initialize all searchable dropdowns
    $('.searchable').select2({
        placeholder: "Search and select",
        allowClear: true,
        width: '100%'
    });

    // Automatically fill Bangla designation
    $('#designation').on('change', function () {
        let selectedOption = $(this).find(':selected');
        let banglaName     = selectedOption.attr('data-bn') || '';
        $('#designation_bn_select').val(banglaName).trigger('change');
    });

    // Clear selections when form is reset
    $('form').on('reset', function () {
        setTimeout(function () {
            $('.searchable').val(null).trigger('change');
        }, 10);
    });

});
</script>

</body>
</html>