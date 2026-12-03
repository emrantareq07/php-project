
<?php
session_start();

// ==========================================
// 1. DATABASE CONNECTION
// ==========================================

$host = "localhost";
$dbname = "dnothi_egp_db";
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
// 3. DIVISION AND DEPARTMENT DROPDOWNS
// ==========================================

$divisions = $conn->query("
    SELECT id, division
    FROM division
    ORDER BY division ASC
");

$departments = $conn->query("
    SELECT id, department_en
    FROM department
    ORDER BY department_en ASC
");

if (!$divisions || !$departments) {
    die("Dropdown Error: " . $conn->error);
}

// ==========================================
// 4. UPLOAD DIRECTORIES
// ==========================================

$nidDir = "uploads/nid_egp/";
$refDir = "uploads/ref_egp/";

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
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("File upload failed.");
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception("Maximum file size is 5 MB.");
    }

    $allowedTypes = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png'
    ];

    $extension = strtolower(
        pathinfo($file['name'], PATHINFO_EXTENSION)
    );

    if (!isset($allowedTypes[$extension])) {
        throw new Exception("Only PDF, JPG, JPEG and PNG files are allowed.");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if ($mime !== $allowedTypes[$extension]) {
        throw new Exception("Invalid attachment file.");
    }

    $newName = bin2hex(random_bytes(16)) . "." . $extension;

    $destination = $directory . $newName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new Exception("Unable to save attachment.");
    }

    return $destination;
}

// ==========================================
// 6. INSERT DATA
// ==========================================

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $uploadedFiles = [];

    try {

        // CSRF Validation
        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
        ) {
            throw new Exception("Invalid form request. Please refresh.");
        }

        // Get Form Data
        $name = trim($_POST['name'] ?? '');
        $designation = trim($_POST['designation'] ?? '');
        $mobile_no = trim($_POST['mobile_no'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $nid_no = trim($_POST['nid_no'] ?? '');

        $division = trim($_POST['division'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $office_name = trim($_POST['office_name'] ?? '');

        $ref_no = trim($_POST['ref_no'] ?? '');

        // Required Field Validation
        if ($name === '') {
            throw new Exception("Please enter name.");
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Please enter a valid email address.");
        }

        // Validate Division
        if ($division !== '') {

            $check = $conn->prepare("
                SELECT id FROM division WHERE division = ?
            ");

            $check->bind_param("s", $division);
            $check->execute();
            $check->store_result();

            if ($check->num_rows === 0) {
                throw new Exception("Invalid division selected.");
            }

            $check->close();
        }

        // Validate Department
        if ($department !== '') {

            $check = $conn->prepare("
                SELECT id FROM department WHERE department_en = ?
            ");

            $check->bind_param("s", $department);
            $check->execute();
            $check->store_result();

            if ($check->num_rows === 0) {
                throw new Exception("Invalid department selected.");
            }

            $check->close();
        }

        // Upload NID
        $nid_attachment = uploadFile(
            $_FILES['nid_attachment'] ?? null,
            $nidDir
        );

        if ($nid_attachment) {
            $uploadedFiles[] = $nid_attachment;
        }

        // Upload Forwarding Letter
        $ref_attachment = uploadFile(
            $_FILES['ref_attachment'] ?? null,
            $refDir
        );

        if ($ref_attachment) {
            $uploadedFiles[] = $ref_attachment;
        }

        // ==================================
        // INSERT QUERY
        // ==================================

        $sql = "
            INSERT INTO e_gp_user_tbl
            (
                name,
                designation,
                mobile_no,
                email,
                nid_no,
                nid_attachment,
                division,
                department,
                office_name,
                ref_no,
                ref_attachment
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            throw new Exception("SQL Error: " . $conn->error);
        }

        $stmt->bind_param(
            "sssssssssss",
            $name,
            $designation,
            $mobile_no,
            $email,
            $nid_no,
            $nid_attachment,
            $division,
            $department,
            $office_name,
            $ref_no,
            $ref_attachment
        );

        if (!$stmt->execute()) {
            throw new Exception("Insert Error: " . $stmt->error);
        }

        $stmt->close();

        $message = "E-GP user information saved successfully!";
        $messageType = "success";

        // New CSRF token
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    } catch (Throwable $e) {

        // Remove uploaded files if insertion fails
        foreach ($uploadedFiles as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }

        $message = "Error: " . $e->getMessage();
        $messageType = "danger";
    }
}

// ==========================================
// 7. HTML ESCAPE FUNCTION
// ==========================================

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1">

<title>E-GP User Registration</title>

<!-- Bootstrap CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet">

<!-- Select2 CSS -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css"
      rel="stylesheet">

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
    font-weight: bold;
    margin-bottom: 5px;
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

.select2-container--default
.select2-selection--single
.select2-selection__rendered {
    line-height: 38px !important;
    padding-left: 12px !important;
}

.select2-container--default
.select2-selection--single
.select2-selection__arrow {
    height: 38px !important;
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

        <h3>E-GP User Registration Form</h3>

        <h6>E-GP User Information Entry System</h6>

    </div>

    <div class="card-body p-4">

        <!-- SUCCESS / ERROR MESSAGE -->

        <?php if ($message !== ''): ?>

            <div class="alert alert-<?php echo e($messageType); ?> alert-dismissible fade show">

                <?php echo e($message); ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert">
                </button>

            </div>

        <?php endif; ?>


        <form method="POST"
              action=""
              enctype="multipart/form-data">

            <input type="hidden"
                   name="csrf_token"
                   value="<?php echo e($_SESSION['csrf_token']); ?>">

            <!-- ==================================
                 1. PERSONAL INFORMATION
            =================================== -->

            <div class="section-title">
                1. Personal Information
            </div>

            <div class="row g-3">

                <!-- Name -->
                <div class="col-md-6">

                    <label class="form-label">
                        Name <span class="required">*</span>
                    </label>

                    <input type="text"
                           name="name"
                           class="form-control"
                           placeholder="Enter Full Name"
                           required>

                </div>


                <!-- Designation -->
                <div class="col-md-6">

                    <label class="form-label">
                        Designation
                    </label>

                    <input type="text"
                           name="designation"
                           class="form-control"
                           placeholder="Enter Designation">

                </div>


                <!-- Mobile -->
                <div class="col-md-6">

                    <label class="form-label">
                        Mobile Number
                    </label>

                    <input type="tel"
                           name="mobile_no"
                           class="form-control"
                           maxlength="20"
                           placeholder="01XXXXXXXXX">

                </div>


                <!-- Email -->
                <div class="col-md-6">

                    <label class="form-label">
                        Email Address
                    </label>

                    <input type="email"
                           name="email"
                           class="form-control"
                           placeholder="example@gmail.com">

                </div>

            </div>


            <!-- ==================================
                 2. NID INFORMATION
            =================================== -->

            <div class="section-title">
                2. National ID Information
            </div>

            <div class="row g-3">

                <!-- NID Number -->
                <div class="col-md-6">

                    <label class="form-label">
                        NID Number
                    </label>

                    <input type="text"
                           name="nid_no"
                           class="form-control"
                           placeholder="Enter NID Number">

                </div>


                <!-- NID Attachment -->
                <div class="col-md-6">

                    <label class="form-label">
                        NID Attachment
                    </label>

                    <input type="file"
                           name="nid_attachment"
                           class="form-control"
                           accept=".pdf,.jpg,.jpeg,.png">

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

                <!-- Division -->
                <div class="col-md-6">

                    <label class="form-label">
                        Division
                    </label>

                    <select name="division"
                            id="division"
                            class="form-select searchable">

                        <option value="">Select Division</option>

                        <?php while ($row = $divisions->fetch_assoc()): ?>

                            <option value="<?php echo e($row['division']); ?>">

                                <?php echo e($row['division']); ?>

                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>


                <!-- Department -->
                <div class="col-md-6">

                    <label class="form-label">
                        Department
                    </label>

                    <select name="department"
                            id="department"
                            class="form-select searchable">

                        <option value="">Select Department</option>

                        <?php while ($row = $departments->fetch_assoc()): ?>

                            <option value="<?php echo e($row['department_en']); ?>">

                                <?php echo e($row['department_en']); ?>

                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>


                <!-- Office Name -->
                <div class="col-md-12">

                    <label class="form-label">
                        Office Name
                    </label>

                    <input type="text"
                           name="office_name"
                           class="form-control"
                           placeholder="Enter Office Name">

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

                    <input type="text"
                           name="ref_no"
                           class="form-control"
                           placeholder="Enter Forwarding Letter Reference Number">

                </div>


                <!-- Forwarding Letter Attachment -->
                <div class="col-md-6">

                    <label class="form-label">
                        Forwarding Letter Attachment
                    </label>

                    <input type="file"
                           name="ref_attachment"
                           class="form-control"
                           accept=".pdf,.jpg,.jpeg,.png">

                    <small class="text-muted">
                        PDF, JPG, JPEG, PNG (Maximum 5 MB)
                    </small>

                </div>

            </div>


            <!-- ==================================
                 5. BUTTONS
            =================================== -->

            <div class="text-center mt-5 mb-3">

                <button type="submit"
                        class="btn btn-primary btn-lg px-5">

                    Save E-GP User

                </button>

                <button type="reset"
                        class="btn btn-warning btn-lg px-4">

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
     JAVASCRIPT
=================================== -->

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>

$(document).ready(function () {

    // Searchable Division and Department
    $('.searchable').select2({

        placeholder: "Search and select",

        allowClear: true,

        width: '100%'

    });

    // Reset searchable dropdowns
    $('form').on('reset', function () {

        setTimeout(function () {

            $('.searchable').val(null).trigger('change');

        }, 10);

    });

});

</script>

</body>
</html>
