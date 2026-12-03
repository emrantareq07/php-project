<?php
session_start();
require_once '../db.php';

if (!isset($_SESSION['role']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'sadmin')) {
    header("Location: ../login.php");
    exit;
}

// Handle Delete action
if (isset($_GET['delete_id'])) {
    $del_id = intval($_GET['delete_id']);
    $stmt = $pdo->prepare("DELETE FROM land_tbl WHERE id = ?");
    $stmt->execute([$del_id]);
    header("Location: dashboard.php");
    exit;
}

// Pagination Setup
$limit = 25;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// Total count
$total_stmt = $pdo->query("SELECT COUNT(*) FROM land_tbl");
$total_records = $total_stmt->fetchColumn();
$total_pages = ceil($total_records / $limit);

// Fetch paginated records
$stmt = $pdo->prepare("SELECT * FROM land_tbl ORDER BY id DESC LIMIT ? OFFSET ?");
$stmt->bindValue(1, $limit, PDO::PARAM_INT);
$stmt->bindValue(2, $offset, PDO::PARAM_INT);
$stmt->execute();
$lands = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard - BCIC Land DB</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar navbar-dark bg-dark">
        <div class="container-fluid">
            <span class="navbar-brand">🛠️ Admin Management Panel (Total: <?= $total_records; ?> records)</span>
            <div>
                <a href="../index.php" class="btn btn-outline-light btn-sm">Public Map</a>
                <a href="../logout.php" class="btn btn-danger btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container my-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Land Records Management</h3>
            <a href="add_land.php" class="btn btn-success">+ Add New Land Record</a>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Organization</th>
                                <th>Division</th>
                                <th>District</th>
                                <th>Upazila</th>
                                <th>Mouza</th>
                                <th>Land Size (Acre)</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($lands)): ?>
                                <tr><td colspan="8" class="text-center">No records found.</td></tr>
                            <?php else: ?>
                                <?php foreach($lands as $row): ?>
                                <tr>
                                    <td><?= $row['id']; ?></td>
                                    <td><?= htmlspecialchars($row['org_name']); ?></td>
                                    <td><?= htmlspecialchars($row['division']); ?></td>
                                    <td><?= htmlspecialchars($row['district']); ?></td>
                                    <td><?= htmlspecialchars($row['upazilla_thana']); ?></td>
                                    <td><?= htmlspecialchars($row['mouza']); ?></td>
                                    <td><?= htmlspecialchars($row['land_size']); ?></td>
                                    <td>
                                        <a href="edit_land.php?id=<?= $row['id']; ?>" class="btn btn-sm btn-warning">Edit</a>
                                        <a href="dashboard.php?delete_id=<?= $row['id']; ?>" onclick="return confirm('Are you sure you want to delete this record?');" class="btn btn-sm btn-danger">Delete</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Links -->
                <?php if($total_pages > 1): ?>
                <nav class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php for($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?= ($page == $i) ? 'active' : ''; ?>">
                                <a class="page-link" href="dashboard.php?page=<?= $i; ?>"><?= $i; ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
                <?php endif; ?>

            </div>
        </div>
    </div>
</body>
</html>