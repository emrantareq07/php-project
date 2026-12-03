<?php
session_name('dnothi_egp_db');
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login.php");
    exit;
}

$host     = "localhost";
$dbname   = "dnothi_egp_db";
$username = "root";
$password = "";

$conn = new mysqli($host, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

$role = $_SESSION['admin_role']; // e.g., 'dnothi' or 'egp'
$is_dnothi = ($role === 'dnothi');

$success_msg = "";
$error_msg = "";

// Handle Edit / Update Submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action']) && $_POST['action'] === 'update') {
    $edit_id = intval($_POST['id']);
    $new_status = trim($_POST['status'] ?? 'pending');

    if ($is_dnothi) {
        $name_en = trim($_POST['name_en'] ?? '');
        $mobile_no = trim($_POST['mobile_no'] ?? '');
        $division = trim($_POST['division'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $dnothi_id = trim($_POST['dnothi_id'] ?? '');

        $stmt = $conn->prepare("UPDATE d_nothi_user_tbl SET name_en = ?, mobile_no = ?, division = ?, department = ?, dnothi_id = ?, status = ? WHERE id = ?");
        $stmt->bind_param("ssssssi", $name_en, $mobile_no, $division, $department, $dnothi_id, $new_status, $edit_id);
    } else {
        $name = trim($_POST['name'] ?? '');
        $mobile_no = trim($_POST['mobile_no'] ?? '');
        $division = trim($_POST['division'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $office_name = trim($_POST['office_name'] ?? '');

        $stmt = $conn->prepare("UPDATE e_gp_user_tbl SET name = ?, mobile_no = ?, division = ?, department = ?, office_name = ?, status = ? WHERE id = ?");
        $stmt->bind_param("ssssssi", $name, $mobile_no, $division, $department, $office_name, $new_status, $edit_id);
    }

    if ($stmt->execute()) {
        $success_msg = "Record updated successfully!";
    } else {
        $error_msg = "Error updating record: " . $stmt->error;
    }
    $stmt->close();
}

// Fetch Records
$records = [];

if ($is_dnothi) {
    $res = $conn->query("
        SELECT id, app_type, emp_type, emp_id, name_bn, name_en,
               nid_no, nid_attachment, dob, mobile_no, gender, division, department,
               designation_bn, designation_en, ref_no, ref_attachment, dnothi_id,
               status, created_at
        FROM d_nothi_user_tbl
        ORDER BY
            CASE
                WHEN status = 'pending' THEN 0
                ELSE 1
            END,
            id DESC
    ");
} else {
    $res = $conn->query("
        SELECT id, name, designation, mobile_no, email, nid_no, nid_attachment,
               division, department, office_name, ref_no, ref_attachment,
               status, created_at
        FROM e_gp_user_tbl
        ORDER BY
            CASE
                WHEN status = 'pending' THEN 0
                ELSE 1
            END,
            id DESC
    ");
}

if ($res) {
    while ($row = $res->fetch_assoc()) {
        $records[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Dashboard - <?php echo $is_dnothi ? 'D-Nothi' : 'E-GP'; ?> Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: #f4f7f6; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .navbar-brand { font-weight: 700; }
        .card-custom { border: none; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }
        .table-responsive { border-radius: 10px; overflow-x: auto; }
        .table th, .table td { vertical-align: middle; font-size: 0.9rem; }
    </style>
</head>
<body>

    <!-- NAVBAR -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
        <div class="container-fluid px-4">
            <a class="navbar-brand" href="#"><i class="fa-solid fa-gauge-high me-2"></i> Admin Panel (<?php echo strtoupper($role); ?>)</a>
            <div class="d-flex align-items-center gap-3">
                <span class="text-white small">Welcome, <strong><?php echo htmlspecialchars($_SESSION['admin_username']); ?></strong></span>
                <a href="logout.php" class="btn btn-light btn-sm fw-bold text-danger px-3"><i class="fa-solid fa-right-from-bracket me-1"></i> Logout</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4 px-4">
        
        <?php if ($success_msg !== ""): ?>
            <div class="alert alert-success alert-dismissible fade show"><?php echo $success_msg; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($error_msg !== ""): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?php echo $error_msg; ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <div class="card card-custom p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4 class="fw-bold text-secondary mb-0">
                    <i class="fa-solid fa-table-list me-2 text-primary"></i> 
                    <?php echo $is_dnothi ? 'D-Nothi Applications Table' : 'E-GP User Applications Table'; ?>
                </h4>
                <span class="badge bg-primary fs-6 px-3 py-2">Total Records: <?php echo count($records); ?></span>
            </div>

            <div class="table-responsive bg-white border shadow-sm">
                <table class="table table-hover table-striped align-middle mb-0 text-nowrap">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <?php if ($is_dnothi): ?>
                                <th>App Type</th>
                                <th>Emp Type</th>
                                <th>Emp ID</th>
                                <th>Name (BN)</th>
                                <th>Name (EN)</th>
                                <th>NID No</th>
                                <!-- <th>NID File</th> -->
                                <th>DOB</th>
                                <th>Mobile</th>
                                <th>Gender</th>
                                <th>Division</th>
                                <th>Department</th>
                                <th>Designation (EN)</th>
                                <th>Ref No</th>
                                <!-- <th>Ref File</th> -->
                                <th>D-Nothi ID</th>
                            <?php else: ?>
                                <th>Name</th>
                                <th>Designation</th>
                                <th>Mobile</th>
                                <th>Email</th>
                                <th>NID No</th>
                                <!-- <th>NID File</th> -->
                                <th>Division</th>
                                <th>Department</th>
                                <th>Office Name</th>
                                <th>Ref No</th>
                                <!-- <th>Ref File</th> -->
                            <?php endif; ?>
                            <th>Status</th>
                            <!-- <th>Created At</th> -->
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr><td colspan="20" class="text-center py-4 text-muted">No records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($records as $row): ?>
                                <tr>
                                    <td><?php echo $row['id']; ?></td>
                                    <?php if ($is_dnothi): ?>
                                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['app_type']); ?></span></td>
                                        <td><?php echo htmlspecialchars($row['emp_type']); ?></td>
                                        <td><?php echo htmlspecialchars($row['emp_id']); ?></td>
                                        <td><?php echo htmlspecialchars($row['name_bn']); ?></td>
                                        <td class="fw-bold"><?php echo htmlspecialchars($row['name_en']); ?></td>
                                        <td>
                                        <?php if (!empty($row['nid_attachment'])): ?>
                                            <a href="javascript:void(0);" 
                                               class="text-decoration-none fw-bold text-primary" 
                                               data-bs-toggle="modal" 
                                               data-bs-target="#previewModal" 
                                               data-file="<?php echo htmlspecialchars('/dnothi_egp_user_mgtm/' . ltrim($row['nid_attachment'], '/')); ?>" 
                                               data-title="NID Attachment (ID: <?php echo $row['id']; ?>)"
                                               title="Click to preview NID document">
                                               <i class="fa-solid id-card me-1 text-danger"></i> <?php echo htmlspecialchars($row['nid_no']); ?>
                                               <i class="fa-solid fa-arrow-up-right-from-square small ms-1 text-muted"></i>
                                            </a>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($row['nid_no']); ?> 
                                            <span class="text-muted small d-block">(No Attachment)</span>
                                        <?php endif; ?>
                                    </td>
                                        <td><?php echo htmlspecialchars($row['dob']); ?></td>
                                        <td><?php echo htmlspecialchars($row['mobile_no']); ?></td>
                                        <td><?php echo htmlspecialchars($row['gender']); ?></td>
                                        <td><?php echo htmlspecialchars($row['division']); ?></td>
                                        <td><?php echo htmlspecialchars($row['department']); ?></td>
                                        <td><?php echo htmlspecialchars($row['designation_en']); ?></td>
                                         <td>
                                        <?php if (!empty($row['ref_attachment'])): ?>
                                            <a href="javascript:void(0);" 
                                               class="text-decoration-none fw-bold text-success" 
                                               data-bs-toggle="modal" 
                                               data-bs-target="#previewModal" 
                                               data-file="<?php echo htmlspecialchars('/dnothi_egp_user_mgtm/' . ltrim($row['ref_attachment'], '/')); ?>" 
                                               data-title="Reference Attachment (ID: <?php echo $row['id']; ?>)"
                                               title="Click to preview reference document">
                                               <i class="fa-solid fa-file-lines me-1 text-success"></i> <?php echo htmlspecialchars($row['ref_no']); ?>
                                               <i class="fa-solid fa-arrow-up-right-from-square small ms-1 text-muted"></i>
                                            </a>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($row['ref_no']); ?> 
                                            <span class="text-muted small d-block">(No Attachment)</span>
                                        <?php endif; ?>
                                    </td>
                                        <td><?php echo htmlspecialchars($row['dnothi_id'] ?? 'N/A'); ?></td>
                                    <?php else: ?>
                                        <td class="fw-bold"><?php echo htmlspecialchars($row['name']); ?></td>
                                        <td><?php echo htmlspecialchars($row['designation']); ?></td>
                                        <td><?php echo htmlspecialchars($row['mobile_no']); ?></td>
                                        <td><?php echo htmlspecialchars($row['email']); ?></td>
                                        <td>
                                        <?php if (!empty($row['nid_attachment'])): ?>
                                            <a href="javascript:void(0);" 
                                               class="text-decoration-none fw-bold text-primary" 
                                               data-bs-toggle="modal" 
                                               data-bs-target="#previewModal" 
                                               data-file="<?php echo htmlspecialchars('/dnothi_egp_user_mgtm/' . ltrim($row['nid_attachment'], '/')); ?>" 
                                               data-title="NID Attachment (ID: <?php echo $row['id']; ?>)"
                                               title="Click to preview NID document">
                                               <i class="fa-solid id-card me-1 text-danger"></i> <?php echo htmlspecialchars($row['nid_no']); ?>
                                               <i class="fa-solid fa-arrow-up-right-from-square small ms-1 text-muted"></i>
                                            </a>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($row['nid_no']); ?> 
                                            <span class="text-muted small d-block">(No Attachment)</span>
                                        <?php endif; ?>
                                    </td>
                                        <!-- <td>                                           

                                            
                                        </td> -->
                                        <td><?php echo htmlspecialchars($row['division']); ?></td>
                                        <td><?php echo htmlspecialchars($row['department']); ?></td>
                                        <td><?php echo htmlspecialchars($row['office_name']); ?></td>
                                        <td>
                                        <?php if (!empty($row['ref_attachment'])): ?>
                                            <a href="javascript:void(0);" 
                                               class="text-decoration-none fw-bold text-success" 
                                               data-bs-toggle="modal" 
                                               data-bs-target="#previewModal" 
                                               data-file="<?php echo htmlspecialchars('/dnothi_egp_user_mgtm/' . ltrim($row['ref_attachment'], '/')); ?>" 
                                               data-title="Reference Attachment (ID: <?php echo $row['id']; ?>)"
                                               title="Click to preview reference document">
                                               <i class="fa-solid fa-file-lines me-1 text-success"></i> <?php echo htmlspecialchars($row['ref_no']); ?>
                                               <i class="fa-solid fa-arrow-up-right-from-square small ms-1 text-muted"></i>
                                            </a>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($row['ref_no']); ?> 
                                            <span class="text-muted small d-block">(No Attachment)</span>
                                        <?php endif; ?>
                                    </td>
                                    <!-- <td>                                            
                                            
                                        </td> -->
                                    <?php endif; ?>
                                    <td>
                                        <?php if (strtolower($row['status']) === 'complete'): ?>
                                            <span class="badge bg-success">Complete</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <!-- <td><?php //echo htmlspecialchars($row['created_at']); ?></td> -->
                                    <td class="text-center">
                                        <button class="btn btn-sm btn-outline-primary px-3 edit-btn" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editModal"
                                            data-id="<?php echo $row['id']; ?>"
                                            data-name="<?php echo htmlspecialchars($is_dnothi ? $row['name_en'] : $row['name']); ?>"
                                            data-mobile="<?php echo htmlspecialchars($row['mobile_no']); ?>"
                                            data-division="<?php echo htmlspecialchars($row['division']); ?>"
                                            data-department="<?php echo htmlspecialchars($row['department']); ?>"
                                            data-dnothiid="<?php echo htmlspecialchars($is_dnothi ? ($row['dnothi_id'] ?? '') : ''); ?>"
                                            data-office="<?php echo htmlspecialchars(!$is_dnothi ? ($row['office_name'] ?? '') : ''); ?>"
                                            data-status="<?php echo htmlspecialchars($row['status']); ?>">
                                            <i class="fa-solid fa-pen-to-square me-1"></i> Edit
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- FILE PREVIEW MODAL -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold" id="previewModalTitle"><i class="fa-solid fa-file-lines me-2"></i> Document Preview</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0 bg-light text-center d-flex align-items-center justify-content-center" style="height: 550px;" id="previewContainer">
                <!-- Dynamically injected preview element -->
            </div>
            <div class="modal-footer bg-white">
                <a id="downloadBtn" href="" target="_blank" class="btn btn-outline-primary btn-sm px-3"><i class="fa-solid fa-download me-1"></i> Open in New Tab</a>
                <button type="button" class="btn btn-secondary btn-sm px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

    <!-- EDIT MODAL -->
    <div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow rounded-4">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title fw-bold"><i class="fa-solid fa-user-pen me-2"></i> Edit Application Record</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Name</label>
                            <input type="text" class="form-control" name="name_en" id="edit_name" required>
                            <input type="hidden" name="name" id="edit_name_egp">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Mobile Number</label>
                            <input type="text" class="form-control" name="mobile_no" id="edit_mobile" required>
                        </div>
                        <div class="mb-3" id="field_dnothi_id">
                            <label class="form-label fw-semibold">D-Nothi ID</label>
                            <input type="text" class="form-control" name="dnothi_id" id="edit_dnothi_id">
                        </div>
                        <div class="mb-3" id="field_office_name" style="display:none;">
                            <label class="form-label fw-semibold">Office Name</label>
                            <input type="text" class="form-control" name="office_name" id="edit_office_name">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">Division</label>
                                <input type="text" class="form-control" name="division" id="edit_division">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label fw-semibold">Department</label>
                                <input type="text" class="form-control" name="department" id="edit_department">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Status</label>
                            <select class="form-select" name="status" id="edit_status" required>
                                <option value="pending">Pending</option>
                                <option value="complete">Complete</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary px-4 rounded-pill" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary px-4 rounded-pill shadow-sm">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const isDnothi = <?php echo $is_dnothi ? 'true' : 'false'; ?>;

    // Edit Modal Data Populate
    const editModal = document.getElementById('editModal');
    editModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        
        document.getElementById('edit_id').value = button.getAttribute('data-id');
        const nameVal = button.getAttribute('data-name');
        document.getElementById('edit_name').value = nameVal;
        document.getElementById('edit_name_egp').value = nameVal;
        document.getElementById('edit_mobile').value = button.getAttribute('data-mobile');
        document.getElementById('edit_division').value = button.getAttribute('data-division');
        document.getElementById('edit_department').value = button.getAttribute('data-department');
        document.getElementById('edit_status').value = button.getAttribute('data-status');

        if (isDnothi) {
            document.getElementById('field_dnothi_id').style.display = 'block';
            document.getElementById('edit_dnothi_id').value = button.getAttribute('data-dnothiid');
        } else {
            document.getElementById('field_dnothi_id').style.display = 'none';
            document.getElementById('field_office_name').style.display = 'block';
            document.getElementById('edit_office_name').value = button.getAttribute('data-office');
        }
    });

    // File Preview Modal Handler with Dynamic Fallback for Images vs PDFs
    const previewModal = document.getElementById('previewModal');
    previewModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        let filePath = button.getAttribute('data-file');
        const fileTitle = button.getAttribute('data-title');

        document.getElementById('previewModalTitle').innerText = fileTitle;
        
        const previewContainer = document.getElementById('previewContainer');
        
        // Check if file is image or PDF and render accordingly
        if (filePath.match(/\.(jpg|jpeg|png|gif)$/i)) {
            previewContainer.innerHTML = `<img src="${filePath}" class="img-fluid h-100 object-fit-contain" alt="Attachment Preview">`;
        } else {
            previewContainer.innerHTML = `<iframe src="${filePath}" width="100%" height="100%" style="border:none;"></iframe>`;
        }
        
        document.getElementById('downloadBtn').href = filePath;
    });

    // Clear container on close
    previewModal.addEventListener('hidden.bs.modal', function () {
        document.getElementById('previewContainer').innerHTML = '';
    });
</script>
</body>
</html>