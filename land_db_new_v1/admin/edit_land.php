<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['role']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'sadmin')) {
    header("Location: ../login.php");
    exit;
}

$id = intval($_GET['id'] ?? 0);
$message = '';
$error = '';

// Fetch record
$stmt = $pdo->prepare("SELECT * FROM land_tbl WHERE id = ?");
$stmt->execute([$id]);
$land = $stmt->fetch();

if (!$land) {
    die("Record not found!");
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        $stmt = $pdo->prepare("UPDATE land_tbl SET 
            org_name=?, land_type=?, division=?, district=?, upazilla_thana=?, jl_no=?, mouza=?, 
            owner_name=?, khatian_cs=?, khatian_rs=?, khatian_as=?, khatian_bs=?, 
            dag_cs=?, dag_rs=?, dag_as=?, dag_bs=?, land_size=?, proprietary_source=?, 
            namjaree_caseno_date=?, land_development_taxpayment=?, boundary_wall=? 
            WHERE id=?");

        $stmt->execute([
            $_POST['org_name'], $_POST['land_type'], $_POST['division'], $_POST['district'], 
            $_POST['upazilla_thana'], $_POST['jl_no'], $_POST['mouza'], $_POST['owner_name'], 
            $_POST['khatian_cs'], $_POST['khatian_rs'], $_POST['khatian_as'], $_POST['khatian_bs'], 
            $_POST['dag_cs'], $_POST['dag_rs'], $_POST['dag_as'], $_POST['dag_bs'], 
            $_POST['land_size'], $_POST['proprietary_source'], $_POST['namjaree_caseno_date'], 
            $_POST['land_development_taxpayment'], $_POST['boundary_wall'], $id
        ]);

        $message = "Land record updated successfully!";
        // Refresh data
        $stmt = $pdo->prepare("SELECT * FROM land_tbl WHERE id = ?");
        $stmt->execute([$id]);
        $land = $stmt->fetch();
    } catch (\PDOException $e) {
        $error = "Database Error: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Land Record - BCIC Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-dark">
        <div class="container-fluid">
            <span class="navbar-brand">✏️ Edit Land Asset (#<?= $id; ?>)</span>
            <a href="dashboard.php" class="btn btn-outline-light btn-sm">Back to Dashboard</a>
        </div>
    </nav>

    <div class="container my-4">
        <div class="card shadow-sm">
            <div class="card-body">
                <?php if($message): ?><div class="alert alert-success"><?= $message; ?></div><?php endif; ?>
                <?php if($error): ?><div class="alert alert-danger"><?= $error; ?></div><?php endif; ?>

                <form method="POST" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Organization Name</label>
                        <input type="text" name="org_name" value="<?= htmlspecialchars($land['org_name']); ?>" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Land Type</label>
                        <input type="text" name="land_type" value="<?= htmlspecialchars($land['land_type']); ?>" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Division</label>
                        <input type="text" name="division" value="<?= htmlspecialchars($land['division']); ?>" class="form-control" required>
                    </div>
                    
                    <div class="col-md-4">
                        <label class="form-label">District</label>
                        <input type="text" name="district" value="<?= htmlspecialchars($land['district']); ?>" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Upazilla / Thana</label>
                        <input type="text" name="upazilla_thana" value="<?= htmlspecialchars($land['upazilla_thana']); ?>" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">JL No</label>
                        <input type="text" name="jl_no" value="<?= htmlspecialchars($land['jl_no']); ?>" class="form-control">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Mouza</label>
                        <input type="text" name="mouza" value="<?= htmlspecialchars($land['mouza']); ?>" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Owner Name</label>
                        <input type="text" name="owner_name" value="<?= htmlspecialchars($land['owner_name']); ?>" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Land Size (Acre)</label>
                        <input type="text" name="land_size" value="<?= htmlspecialchars($land['land_size']); ?>" class="form-control" required>
                    </div>

                    <h5 class="mt-4 text-secondary">Khatian Details</h5>
                    <div class="col-md-3"><label class="form-label">Khatian CS</label><input type="text" name="khatian_cs" value="<?= htmlspecialchars($land['khatian_cs']); ?>" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Khatian RS</label><input type="text" name="khatian_rs" value="<?= htmlspecialchars($land['khatian_rs']); ?>" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Khatian AS</label><input type="text" name="khatian_as" value="<?= htmlspecialchars($land['khatian_as']); ?>" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Khatian BS</label><input type="text" name="khatian_bs" value="<?= htmlspecialchars($land['khatian_bs']); ?>" class="form-control"></div>

                    <h5 class="mt-4 text-secondary">Dag Details</h5>
                    <div class="col-md-3"><label class="form-label">Dag CS</label><input type="text" name="dag_cs" value="<?= htmlspecialchars($land['dag_cs']); ?>" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Dag RS</label><input type="text" name="dag_rs" value="<?= htmlspecialchars($land['dag_rs']); ?>" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Dag AS</label><input type="text" name="dag_as" value="<?= htmlspecialchars($land['dag_as']); ?>" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Dag BS</label><input type="text" name="dag_bs" value="<?= htmlspecialchars($land['dag_bs']); ?>" class="form-control"></div>

                    <h5 class="mt-4 text-secondary">Legal & Tax Status</h5>
                    <div class="col-md-6">
                        <label class="form-label">Proprietary Source</label>
                        <textarea name="proprietary_source" class="form-control" rows="2"><?= htmlspecialchars($land['proprietary_source']); ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Namjaree Case No & Date</label>
                        <textarea name="namjaree_caseno_date" class="form-control" rows="2"><?= htmlspecialchars($land['namjaree_caseno_date']); ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Land Development Tax Payment Status</label>
                        <textarea name="land_development_taxpayment" class="form-control" rows="2"><?= htmlspecialchars($land['land_development_taxpayment']); ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Boundary Wall Status</label>
                        <textarea name="boundary_wall" class="form-control" rows="2"><?= htmlspecialchars($land['boundary_wall']); ?></textarea>
                    </div>

                    <div class="col-12 mt-4">
                        <button type="submit" class="btn btn-warning w-100">Update Land Record</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>