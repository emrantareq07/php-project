<?php
// ==========================================
// 1. DATABASE CONNECTION & AJAX API HANDLER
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

// Handle AJAX Request for Dynamic Dashboard Updates
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');
    $app_type = $_GET['app_type'] ?? 'dnothi_user_id';

    $total_apps = 0;
    $status_counts = ['pending' => 0, 'complete' => 0];
    $emp_type_counts = ['Officer' => 0, 'Staff' => 0];
    $division_labels = [];
    $division_data = [];

    if ($app_type === 'egp_user_id') {
        // Query for e_gp_user_tbl
        $res = $conn->query("SELECT COUNT(*) as total FROM e_gp_user_tbl");
        if ($res) { $total_apps = $res->fetch_assoc()['total']; }

        // Status counts for E-GP using its status field ('pending', 'complete')
        $res = $conn->query("SELECT status, COUNT(*) as count FROM e_gp_user_tbl GROUP BY status");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $status = strtolower($row['status']);
                if (isset($status_counts[$status])) {
                    $status_counts[$status] = (int)$row['count'];
                }
            }
        }

        // Division chart breakdown for E-GP
        $res = $conn->query("SELECT division, COUNT(*) as count FROM e_gp_user_tbl WHERE division IS NOT NULL AND division != '' GROUP BY division");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $division_labels[] = $row['division'];
                $division_data[] = (int)$row['count'];
            }
        }
    } else {
        // Query for d_nothi_user_tbl filtered by app_type value
        $stmt = $conn->prepare("SELECT COUNT(*) as total FROM d_nothi_user_tbl WHERE app_type = ?");
        $stmt->bind_param("s", $app_type);
        $stmt->execute();
        $total_apps = $stmt->get_result()->fetch_assoc()['total'];
        $stmt->close();

        // Status counts
        $stmt = $conn->prepare("SELECT status, COUNT(*) as count FROM d_nothi_user_tbl WHERE app_type = ? GROUP BY status");
        $stmt->bind_param("s", $app_type);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $status = strtolower($row['status']);
            if (isset($status_counts[$status])) {
                $status_counts[$status] = (int)$row['count'];
            }
        }
        $stmt->close();

        // Officer / Staff counts
        $stmt = $conn->prepare("SELECT emp_type, COUNT(*) as count FROM d_nothi_user_tbl WHERE app_type = ? GROUP BY emp_type");
        $stmt->bind_param("s", $app_type);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            if (!empty($row['emp_type']) && isset($emp_type_counts[$row['emp_type']])) {
                $emp_type_counts[$row['emp_type']] = (int)$row['count'];
            }
        }
        $stmt->close();

        // Division chart breakdown
        $stmt = $conn->prepare("SELECT division, COUNT(*) as count FROM d_nothi_user_tbl WHERE app_type = ? AND division IS NOT NULL AND division != '' GROUP BY division");
        $stmt->bind_param("s", $app_type);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $division_labels[] = $row['division'];
            $division_data[] = (int)$row['count'];
        }
        $stmt->close();
    }

    echo json_encode([
        'app_type' => $app_type,
        'total_apps' => $total_apps,
        'status_counts' => $status_counts,
        'emp_type_counts' => $emp_type_counts,
        'division_labels' => $division_labels,
        'division_data' => $division_data
    ]);
    exit;
}

// ==========================================
// 2. INITIAL PAGE LOAD DEFAULT DATA (dnothi_user_id)
// ==========================================
$default_app_type = 'dnothi_user_id';

$res = $conn->query("SELECT COUNT(*) as total FROM d_nothi_user_tbl WHERE app_type = '$default_app_type'");
$total_apps = $res ? $res->fetch_assoc()['total'] : 0;

$status_counts = ['pending' => 0, 'complete' => 0];
$res = $conn->query("SELECT status, COUNT(*) as count FROM d_nothi_user_tbl WHERE app_type = '$default_app_type' GROUP BY status");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $status = strtolower($row['status']);
        if (isset($status_counts[$status])) $status_counts[$status] = $row['count'];
    }
}

$emp_type_counts = ['Officer' => 0, 'Staff' => 0];
$res = $conn->query("SELECT emp_type, COUNT(*) as count FROM d_nothi_user_tbl WHERE app_type = '$default_app_type' GROUP BY emp_type");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if (isset($emp_type_counts[$row['emp_type']])) $emp_type_counts[$row['emp_type']] = $row['count'];
    }
}

$division_labels = [];
$division_data = [];
$res = $conn->query("SELECT division, COUNT(*) as count FROM d_nothi_user_tbl WHERE app_type = '$default_app_type' AND division IS NOT NULL AND division != '' GROUP BY division");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $division_labels[] = $row['division'];
        $division_data[] = $row['count'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <title>D-Nothi & E-GP User Account / ID Management System</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e8eb 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #333;
            min-height: 100vh;
        }

        .hero-header {
            background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%);
            color: white;
            padding: 35px 20px;
            border-radius: 0 0 25px 25px;
            box-shadow: 0 6px 20px rgba(13, 110, 253, 0.2);
            position: relative;
        }

        .main-container {
            max-width: 1100px;
            margin: -35px auto 40px auto;
        }

        .card-custom {
            border: none;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.06);
            background: white;
            transition: transform 0.2s ease;
        }

        .stat-card {
            border-left: 6px solid #0d6efd;
            padding: 22px;
            background: #ffffff;
            border-radius: 14px;
        }

        .stat-card.complete { border-left-color: #198754; }
        .stat-card.pending { border-left-color: #ffc107; }
        .stat-card.officer { border-left-color: #0dcaf0; }

        .stat-number {
            font-size: 2.1rem;
            font-weight: 800;
            color: #2c3e50;
        }

        .application-link {
            display: block;
            padding: 16px;
            margin-bottom: 12px;
            text-decoration: none;
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            color: #084298;
            font-weight: 600;
            transition: all 0.25s ease;
        }

        .application-link:hover {
            background: #0d6efd;
            color: white;
            transform: translateX(6px);
            box-shadow: 0 4px 12px rgba(13, 110, 253, 0.3);
        }

        .footer {
            text-align: center;
            padding: 20px;
            background: #ffffff;
            color: #6c757d;
            border-top: 1px solid #eaeaea;
            border-radius: 0 0 16px 16px;
        }
    </style>
</head>

<body>

    <!-- HERO HEADER -->
    <div class="hero-header text-center">
        <div class="container d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="text-start">
                <h2><i class="fa-solid fa-id-badge me-2"></i> D-Nothi & E-GP</h2>
                <p class="lead mb-0 text-white-100 fs-6">User Account & ID Management System Analytics Dashboard</p>
            </div>
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="btn btn-light btn-lg px-4 shadow-sm text-primary fw-bold" data-bs-toggle="modal" data-bs-target="#onlineModal">
                    <i class="fa-solid fa-list-check me-2"></i> Online Application Menu
                </button>
                <a href="login.php" class="btn btn-outline-light btn-lg px-3 shadow-sm">
                    <i class="fa-solid fa-sign-in me-1"></i> Admin Login
                </a>
            </div>
        </div>
    </div>

    <div class="container main-container">

        <!-- MAIN ACTION CARD (SELECT APPLICATION TYPE) -->
        <div class="card card-custom mb-4 border-top border-4 border-primary">
            <div class="card-body p-4 p-md-4">
                <div class="mb-0">
                    <label class="form-label fw-bold text-primary mb-2"><i class="fa-solid fa-filter me-2"></i> Select Application Type to Filter Dashboard Analytics</label>
                    <select class="form-select form-select-lg shadow-sm border-2" id="app_type" required>
                        <option value="dnothi_user_id" selected>For D-Nothi New User ID</option>
                        <option value="dnothi_user_assign">For D-Nothi Doptor Assign</option>
                        <option value="egp_user_id">For E-GP New User ID</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- ANALYTIC METRIC CARDS -->
        <div class="row g-4 mb-4">
            <div class="col-md-3 col-sm-6">
                <div class="card card-custom stat-card">
                    <div class="text-muted small fw-bold text-uppercase">Total Applications</div>
                    <div class="stat-number" id="card_total"><?php echo number_format($total_apps); ?></div>
                    <div class="text-muted mt-1"><i class="fa-solid fa-users text-primary me-1"></i> Records Found</div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="card card-custom stat-card complete">
                    <div class="text-muted small fw-bold text-uppercase">Completed Status</div>
                    <div class="stat-number text-success" id="card_complete"><?php echo number_format($status_counts['complete']); ?></div>
                    <div class="text-muted mt-1"><i class="fa-solid fa-circle-check text-success me-1"></i> Approved IDs</div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="card card-custom stat-card pending">
                    <div class="text-muted small fw-bold text-uppercase">Pending Status</div>
                    <div class="stat-number text-warning" id="card_pending"><?php echo number_format($status_counts['pending']); ?></div>
                    <div class="text-muted mt-1"><i class="fa-solid fa-clock text-warning me-1"></i> Under Review</div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6" id="officer_staff_card_container">
                <div class="card card-custom stat-card officer">
                    <div class="text-muted small fw-bold text-uppercase">Officers / Staff</div>
                    <div class="stat-number text-info" id="card_officer_staff"><?php echo number_format($emp_type_counts['Officer']); ?> <span class="fs-6 text-muted">/</span> <?php echo number_format($emp_type_counts['Staff']); ?></div>
                    <div class="text-muted mt-1"><i class="fa-solid fa-user-tie text-info me-1"></i> Type Breakdown</div>
                </div>
            </div>
        </div>

        <!-- GRAPHICAL ANALYTICS CHARTS ROW -->
        <div class="row g-4 mb-4">
            <!-- Pie Chart: Status Breakdown -->
            <div class="col-lg-5">
                <div class="card card-custom p-4 h-100">
                    <h5 class="fw-bold mb-3 text-secondary"><i class="fa-solid fa-chart-pie me-2 text-primary"></i> Application Status Ratio</h5>
                    <div style="position: relative; height: 260px; width: 100%;">
                        <canvas id="statusChart"></canvas>
                    </div>
                </div>
            </div>
            <!-- Bar Chart: Division Analytics -->
            <div class="col-lg-7">
                <div class="card card-custom p-4 h-100">
                    <h5 class="fw-bold mb-3 text-secondary"><i class="fa-solid fa-chart-column me-2 text-primary"></i> Applications by Division</h5>
                    <div style="position: relative; height: 260px; width: 100%;">
                        <canvas id="divisionChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- FOOTER -->
        <div class="footer">
            <small>&copy; <?php echo date('Y'); ?> | D-Nothi & E-GP User Account / ID Management System </small><br>
            <small>Design & Developed by ICT Division | BCIC</small>
        </div>

    </div>

    <!-- ONLINE APPLICATION MODAL -->
    <div class="modal fade" id="onlineModal" tabindex="-1" aria-labelledby="onlineModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-header bg-primary text-white px-4 py-3">
                    <h5 class="modal-title fw-bold" id="onlineModalLabel">
                        <i class="fa-solid fa-globe me-2"></i> Online Application Services
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="text-muted mb-3">Select a service option below to proceed directly:</p>
                    <a href="d_nothi_user.php?app_type=dnothi_user_id" class="application-link">
                        <i class="fa-solid fa-user-plus text-primary me-2"></i> 1. D-Nothi New User ID
                    </a>
                    <a href="d_nothi_assign.php?app_type=dnothi_user_assign" class="application-link">
                        <i class="fa-solid fa-sitemap text-primary me-2"></i> 2. D-Nothi Doptor Assign
                    </a>
                    <a href="e_gp_user.php" class="application-link">
                        <i class="fa-solid fa-file-contract text-primary me-2"></i> 3. E-GP New User ID
                    </a>
                </div>
                <div class="modal-footer bg-light px-4 py-3">
                    <button type="button" class="btn btn-secondary px-4 rounded-pill" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

    <!-- CHART.JS & DYNAMIC AJAX FILTER LOGIC -->
    <script>
        // Initialize Status Chart
        const ctxStatus = document.getElementById('statusChart').getContext('2d');
        const statusChart = new Chart(ctxStatus, {
            type: 'doughnut',
            data: {
                labels: ['Complete', 'Pending'],
                datasets: [{
                    data: [<?php echo $status_counts['complete']; ?>, <?php echo $status_counts['pending']; ?>],
                    backgroundColor: ['#198754', '#ffc107'],
                    borderWidth: 3,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom' } }
            }
        });

        // Initialize Division Chart
        const ctxDivision = document.getElementById('divisionChart').getContext('2d');
        const divisionChart = new Chart(ctxDivision, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($division_labels); ?>,
                datasets: [{
                    label: 'Applications',
                    data: <?php echo json_encode($division_data); ?>,
                    backgroundColor: '#0d6efd',
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });

        // Listen for change on application type select to fetch metrics instantly
        document.getElementById('app_type').addEventListener('change', function() {
            const selectedType = this.value;
            if (!selectedType) return;

            const officerStaffContainer = document.getElementById('officer_staff_card_container');

            if (selectedType === 'egp_user_id') {
                officerStaffContainer.style.display = 'none';
            } else {
                officerStaffContainer.style.display = 'block';
            }

            fetch('?ajax=1&app_type=' + encodeURIComponent(selectedType))
                .then(response => response.json())
                .then(data => {
                    // Update Text Metric Cards
                    document.getElementById('card_total').innerText = Number(data.total_apps).toLocaleString();
                    document.getElementById('card_complete').innerText = Number(data.status_counts.complete).toLocaleString();
                    document.getElementById('card_pending').innerText = Number(data.status_counts.pending).toLocaleString();
                    
                    if (data.app_type !== 'egp_user_id') {
                        document.getElementById('card_officer_staff').innerHTML = `${Number(data.emp_type_counts.Officer).toLocaleString()} <span class="fs-6 text-muted">/</span> ${Number(data.emp_type_counts.Staff).toLocaleString()}`;
                    }

                    // Update Status Pie/Doughnut Chart
                    statusChart.data.datasets[0].data = [data.status_counts.complete, data.status_counts.pending];
                    statusChart.update();

                    // Update Division Bar Chart
                    divisionChart.data.labels = data.division_labels;
                    divisionChart.data.datasets[0].data = data.division_data;
                    divisionChart.update();
                })
                .catch(error => console.error('Error fetching analytics:', error));
        });
    </script>

</body>
</html>