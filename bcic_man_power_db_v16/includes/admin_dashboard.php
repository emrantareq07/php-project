<?php
session_name('man_power_db');
session_start();
include('../db/db.php');

if (!isset($_SESSION['username'])) {
    header("Location: ../index.php");
    exit;
}

// NOTE: You previously had hard-coded admin session assignment here.
// If you want real login behavior, remove the next two lines in production.
$_SESSION['username'] = 'admin';
$_SESSION['role'] = 'admin';

$username = $_SESSION['username'];
$is_admin = ($username === 'admin'); // Check if user is admin
$role = $_SESSION['role'] ?? ''; // ensure role exists

// Table names
$officer_tbl     = 'officers_tbl';
$staff_tbl       = 'staffs_tbl';
$worker_tbl      = 'workers_tbl';
$daily_basis_tbl = 'daily_basis_tbl';
$ansar_tbl       = 'ansar_tbl';
$vacant_statistics_tbl = 'vacant_statistics_tbl';

// Bangla number conversion
function englishToBanglaNumber($number) {
    $englishNumbers = ['0','1','2','3','4','5','6','7','8','9'];
    $banglaNumbers = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
    // ensure string
    return str_replace($englishNumbers, $banglaNumbers, (string)$number);
}

// Helper function for vacant statistics
function csvToArray($csv) {
    if (empty($csv)) return [];
    return array_map('intval', explode(',', $csv));
}

// ---------- HELPER FUNCTIONS ----------

// Parse CSV column of numbers and sum them (safe)
function sumCsvColumn($csv) {
    if ($csv === null || $csv === '') return 0;
    $parts = array_map('trim', explode(',', $csv));
    $sum = 0;
    foreach ($parts as $p) {
        // handle possible non-numeric chars - extract numbers
        $p = preg_replace('/\D+/', '', $p);
        if ($p === '') continue;
        $sum += intval($p);
    }
    return $sum;
}

// Sum male/female from tables where male/female columns store CSV numeric strings
// If $factory_name provided, restrict by factory_name
// If $yearMonth provided (format 'YYYY-MM'), restrict by date LIKE 'YYYY-MM%'
function getCsvTableGenderSum($conn, $table, $factory_name = null, $yearMonth = null) {
    $sumMale = 0;
    $sumFemale = 0;

    // Build SQL with optional filters
    $sql = "SELECT male, female FROM `$table`";
    $where = [];
    $params = [];
    $types = '';

    if ($factory_name) {
        $where[] = "factory_name = ?";
        $params[] = $factory_name;
        $types .= 's';
    }
    if ($yearMonth) {
        $where[] = "`date` LIKE ?";
        $params[] = $yearMonth . '%';
        $types .= 's';
    }
    if (!empty($where)) {
        $sql .= " WHERE " . implode(' AND ', $where);
    }

    // Prepared statement if we have params, otherwise simple query
    if (!empty($params)) {
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            // fallback to query
            $result = $conn->query($sql);
        } else {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
        }
    } else {
        $result = $conn->query($sql);
    }

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $sumMale += sumCsvColumn($row['male'] ?? '');
            $sumFemale += sumCsvColumn($row['female'] ?? '');
        }
    }

    return ['male' => $sumMale, 'female' => $sumFemale];
}

// Total people from CSV-style table (male+female)
function getCsvTotalPeopleCount($conn, $table, $factory_name = null, $yearMonth = null) {
    $g = getCsvTableGenderSum($conn, $table, $factory_name, $yearMonth);
    return ($g['male'] + $g['female']);
}

// Count rows (entries) with optional factory and yearMonth filters
function getTotalRows($conn, $table, $factory_name = null, $yearMonth = null) {
    $sql = "SELECT COUNT(*) AS total FROM `$table`";
    $where = [];
    $params = [];
    $types = '';

    if ($factory_name) {
        $where[] = "factory_name = ?";
        $params[] = $factory_name;
        $types .= 's';
    }
    if ($yearMonth) {
        $where[] = "`date` LIKE ?";
        $params[] = $yearMonth . '%';
        $types .= 's';
    }
    if (!empty($where)) {
        $sql .= " WHERE " . implode(' AND ', $where);
    }

    if (!empty($params)) {
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            $res = $conn->query($sql);
            $row = $res ? $res->fetch_assoc() : null;
        } else {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
        }
    } else {
        $res = $conn->query($sql);
        $row = $res ? $res->fetch_assoc() : null;
    }

    return $row['total'] ?? 0;
}

// Officers numeric columns summation (for CSV columns) - CORRECTED VERSION
function getOfficerGenderSum($conn, $table, $prefixList, $factory_name = null, $yearMonth = null) {
    $sumMale = 0;
    $sumFemale = 0;

    // Build SQL to fetch all records
    $sql = "SELECT * FROM `$table`";
    $where = [];
    $params = [];
    $types = '';

    if ($factory_name) {
        $where[] = "factory_name = ?";
        $params[] = $factory_name;
        $types .= 's';
    }
    if ($yearMonth) {
        $where[] = "`date` LIKE ?";
        $params[] = $yearMonth . '%';
        $types .= 's';
    }
    if (!empty($where)) {
        $sql .= " WHERE " . implode(' AND ', $where);
    }

    // Execute query
    if (!empty($params)) {
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            $result = $conn->query($sql);
        } else {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
        }
    } else {
        $result = $conn->query($sql);
    }

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            foreach ($prefixList as $prefix) {
                $maleKey = $prefix . '_m';
                $femaleKey = $prefix . '_f';
                
                // Sum male values from CSV
                if (isset($row[$maleKey]) && !empty(trim($row[$maleKey]))) {
                    $maleValues = explode(',', $row[$maleKey]);
                    $sumMale += array_sum(array_map('intval', $maleValues));
                }
                
                // Sum female values from CSV
                if (isset($row[$femaleKey]) && !empty(trim($row[$femaleKey]))) {
                    $femaleValues = explode(',', $row[$femaleKey]);
                    $sumFemale += array_sum(array_map('intval', $femaleValues));
                }
            }
        }
    }

    return ['male' => $sumMale, 'female' => $sumFemale];
}

// get distinct factories across all candidate tables
function getAllFactories($conn) {
    $factories = [];
    $tables = ['officers_tbl', 'staffs_tbl', 'workers_tbl', 'daily_basis_tbl', 'ansar_tbl'];
    foreach ($tables as $table) {
        $sql = "SELECT DISTINCT factory_name FROM `$table` WHERE factory_name IS NOT NULL AND factory_name != '' AND factory_name != 'admin'";
        $res = $conn->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $factory_name = $row['factory_name'];
                if (!in_array($factory_name, $factories)) {
                    $factories[] = $factory_name;
                }
            }
        }
    }
    sort($factories);
    return $factories;
}

// Get factory-wise data for admin — use CSV parsers for CSV-storing tables
function getFactoryData($conn, $factory_name, $yearMonth = null) {
    $officerGrades = ['g2','g3','g4','g5','g6','g7','g8','g9','g10'];

    $data = [
        'factory_name' => $factory_name,
        // officers: numeric columns (support month filtering)
        'officer' => getOfficerGenderSum($conn, 'officers_tbl', $officerGrades, $factory_name, $yearMonth),
        // staff/worker/daily/ansar: CSV-style male/female columns
        'staff' => getCsvTableGenderSum($conn, 'staffs_tbl', $factory_name, $yearMonth),
        'worker' => getCsvTableGenderSum($conn, 'workers_tbl', $factory_name, $yearMonth),
        'daily_basis' => getCsvTableGenderSum($conn, 'daily_basis_tbl', $factory_name, $yearMonth),
        'ansar' => getCsvTableGenderSum($conn, 'ansar_tbl', $factory_name, $yearMonth)
    ];

    // Calculate totals
    $data['total_male'] = $data['officer']['male'] + $data['staff']['male'] + $data['worker']['male'] +
                          $data['daily_basis']['male'] + $data['ansar']['male'];
    $data['total_female'] = $data['officer']['female'] + $data['staff']['female'] + $data['worker']['female'] +
                            $data['daily_basis']['female'] + $data['ansar']['female'];
    $data['total_people'] = $data['total_male'] + $data['total_female'];

    return $data;
}

// ---------- FETCH VACANT STATISTICS DATA ----------
function getVacantStatisticsSummary($conn, $factory_name = null) {
    $sql = "SELECT * FROM `vacant_statistics_tbl`";
    if ($factory_name) {
        $sql .= " WHERE `factory_name` = '$factory_name'";
    }
    $sql .= " ORDER BY entry_date DESC, id DESC";
    
    $result = $conn->query($sql);
    $records = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $records[] = $row;
        }
    }
    
    // Calculate summary
    $total_granted = 0;
    $total_service = 0;
    $total_vacant = 0;
    $factory_summary = [];
    
    foreach ($records as $record) {
        $factory = $record['factory_name'];
        $granted_sum = array_sum(csvToArray($record['granted_post']));
        $service_sum = array_sum(csvToArray($record['in_service']));
        $promo_sum = array_sum(csvToArray($record['eligible_promotion']));
        $direct_sum = array_sum(csvToArray($record['direct_recruit']));
        $vacant_sum = $promo_sum + $direct_sum;
        
        $total_granted += $granted_sum;
        $total_service += $service_sum;
        $total_vacant += $vacant_sum;
        
        if (!isset($factory_summary[$factory])) {
            $factory_summary[$factory] = [
                'granted' => 0,
                'service' => 0,
                'vacant' => 0,
                'records' => 0,
                'latest_date' => $record['entry_date']
            ];
        }
        $factory_summary[$factory]['granted'] += $granted_sum;
        $factory_summary[$factory]['service'] += $service_sum;
        $factory_summary[$factory]['vacant'] += $vacant_sum;
        $factory_summary[$factory]['records']++;
        
        // Keep latest date
        if ($record['entry_date'] > $factory_summary[$factory]['latest_date']) {
            $factory_summary[$factory]['latest_date'] = $record['entry_date'];
        }
    }
    
    return [
        'records' => $records,
        'total_granted' => $total_granted,
        'total_service' => $total_service,
        'total_vacant' => $total_vacant,
        'total_records' => count($records),
        'factory_summary' => $factory_summary
    ];
}

// ---------- GET LAST UPDATED MONTH ----------
// For admin: across all factories & tables
// For factory: only for that factory

$tables = [$officer_tbl, $staff_tbl, $worker_tbl, $daily_basis_tbl, $ansar_tbl];

$lastDate = null;

foreach($tables as $t){
    // Build SQL depending on admin or single factory
    if ($is_admin) {
        $sql = "SELECT `date` FROM `$t` WHERE `date` IS NOT NULL AND `date` != '' ORDER BY `date` DESC LIMIT 1";
        $res = $conn->query($sql);
        $row = $res ? $res->fetch_assoc() : null;
    } else {
        $sql = "SELECT `date` FROM `$t` WHERE factory_name = ? AND `date` IS NOT NULL AND `date` != '' ORDER BY `date` DESC LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
    }

    if($row && !empty($row['date'])){
        // normalize date string
        $d = $row['date'];
        // ensure Y-m-d parseable
        $ts = strtotime($d);
        if ($ts !== false) {
            $formatted = date('Y-m-d', $ts);
        } else {
            // fallback if only YYYY-MM present
            $formatted = $d;
        }
        if(!$lastDate || $formatted > $lastDate){
            $lastDate = $formatted;
        }
    }
}

// if no data found, use today
if(!$lastDate){
    $lastDate = date('Y-m-d');
}

// convert to year-month
$m = date('m', strtotime($lastDate));
$y = date('Y', strtotime($lastDate));
$yearMonth = "$y-$m"; // for LIKE filter

// Bangla month/year
$monthNamesBn = [
    '01'=>'জানুয়ারি','02'=>'ফেব্রুয়ারি','03'=>'মার্চ','04'=>'এপ্রিল','05'=>'মে','06'=>'জুন',
    '07'=>'জুলাই','08'=>'আগস্ট','09'=>'সেপ্টেম্বর','10'=>'অক্টোবর','11'=>'নভেম্বর','12'=>'ডিসেম্বর'
];

$monthBn = $monthNamesBn[$m] ?? $m;
$yearBn  = englishToBanglaNumber($y);

// ---------- FETCH DATA ----------

$officerGrades = ['g2','g3','g4','g5','g6','g7','g8','g9','g10'];

if ($is_admin) {
    // ADMIN VIEW: All factories data (for last month)
    $all_factories = getAllFactories($conn);
    $factory_data = [];
    $grand_totals = ['male' => 0, 'female' => 0, 'total' => 0];

    // DEBUG: Show what we're getting
    echo "<!-- DEBUG: Last month = $yearMonth -->";
    echo "<!-- DEBUG: Found " . count($all_factories) . " factories -->";
    
    foreach ($all_factories as $factory) {
        echo "<!-- DEBUG: Processing factory: $factory -->";
        $data = getFactoryData($conn, $factory, $yearMonth);
        
        // DEBUG: Show raw data
        echo "<!-- DEBUG for $factory: officer_male=" . $data['officer']['male'] . 
             ", officer_female=" . $data['officer']['female'] . 
             ", total_people=" . $data['total_people'] . " -->";
        
        $factory_data[$factory] = $data;

        $grand_totals['male'] += $data['total_male'];
        $grand_totals['female'] += $data['total_female'];
        $grand_totals['total'] += $data['total_people'];
    }

    // Overall totals for admin (for last month)
    $total_people = $grand_totals['total'];
    $total_people_male = $grand_totals['male'];
    $total_people_female = $grand_totals['female'];

    // For admin, also provide totals per-category aggregated across factories (for charts)
    $admin_officer = ['male'=>0,'female'=>0];
    $admin_staff   = ['male'=>0,'female'=>0];
    $admin_worker  = ['male'=>0,'female'=>0];
    $admin_daily   = ['male'=>0,'female'=>0];
    $admin_ansar   = ['male'=>0,'female'=>0];
    foreach ($factory_data as $f => $d) {
        $admin_officer['male'] += $d['officer']['male'];
        $admin_officer['female'] += $d['officer']['female'];
        $admin_staff['male'] += $d['staff']['male'];
        $admin_staff['female'] += $d['staff']['female'];
        $admin_worker['male'] += $d['worker']['male'];
        $admin_worker['female'] += $d['worker']['female'];
        $admin_daily['male'] += $d['daily_basis']['male'];
        $admin_daily['female'] += $d['daily_basis']['female'];
        $admin_ansar['male'] += $d['ansar']['male'];
        $admin_ansar['female'] += $d['ansar']['female'];
    }
    
    // Fetch vacant statistics for admin (all factories)
    $vacant_stats = getVacantStatisticsSummary($conn);
    $current_month_display = date('F Y');

} else {
    // FACTORY VIEW: Single factory data for last month
    // officers numeric
    $officerGender = getOfficerGenderSum($conn, $officer_tbl, $officerGrades, $username, $yearMonth);
    // staff/worker/daily/ansar CSV-style
    $staffGender = getCsvTableGenderSum($conn, $staff_tbl, $username, $yearMonth);
    $workerGender = getCsvTableGenderSum($conn, $worker_tbl, $username, $yearMonth);
    $dailyGender = getCsvTableGenderSum($conn, $daily_basis_tbl, $username, $yearMonth);
    $ansarGender = getCsvTableGenderSum($conn, $ansar_tbl, $username, $yearMonth);

    $total_officers = getTotalRows($conn, $officer_tbl, $username, $yearMonth);
    $total_staff = getTotalRows($conn, $staff_tbl, $username, $yearMonth);
    $total_workers = getTotalRows($conn, $worker_tbl, $username, $yearMonth);
    $total_daily = getTotalRows($conn, $daily_basis_tbl, $username, $yearMonth);
    $total_ansar = getTotalRows($conn, $ansar_tbl, $username, $yearMonth);

    // Gender totals
    $officer_male   = $officerGender['male'];
    $officer_female = $officerGender['female'];
    $staff_male     = $staffGender['male'];
    $staff_female   = $staffGender['female'];
    $worker_male    = $workerGender['male'];
    $worker_female  = $workerGender['female'];
    $daily_male     = $dailyGender['male'];
    $daily_female   = $dailyGender['female'];
    $ansar_male     = $ansarGender['male'];
    $ansar_female   = $ansarGender['female'];

    // Totals
    $total_people_male   = $officer_male + $staff_male + $worker_male + $daily_male + $ansar_male;
    $total_people_female = $officer_female + $staff_female + $worker_female + $daily_female + $ansar_female;
    $total_people        = $total_people_male + $total_people_female;
    
    // Fetch vacant statistics for single factory
    $vacant_stats = getVacantStatisticsSummary($conn, $username);
    $current_month_display = date('F Y');
}

// Convert to Bangla (ensure variables exist)
$total_people_b          = englishToBanglaNumber($total_people ?? 0);
$total_people_male_b     = englishToBanglaNumber($total_people_male ?? 0);
$total_people_female_b   = englishToBanglaNumber($total_people_female ?? 0);

if (!$is_admin) {
    // Factory-specific Bangla numbers (entries)
    $total_officers_b = englishToBanglaNumber($total_officers ?? 0);
    $total_staff_b    = englishToBanglaNumber($total_staff ?? 0);
    $total_workers_b  = englishToBanglaNumber($total_workers ?? 0);
    $total_daily_b    = englishToBanglaNumber($total_daily ?? 0);
    $total_ansar_b    = englishToBanglaNumber($total_ansar ?? 0);
}

// ---------- END DATA PREP ----------
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard | Man Power Management</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali&display=swap" rel="stylesheet">
<style>
.akaya-kanadaka-regular {
    font-family: "Akaya Kanadaka", system-ui;
    font-weight: 400;
    font-style: normal;
}

@import url('https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;700&display=swap');

* {
    font-family: 'Open Sans', 'Noto Sans Bengali', sans-serif;
}

body {
    font-family: 'Noto Sans Bengali', sans-serif;
    background: #f8f9fa;
    overflow-x: hidden;
}

@font-face {
    font-family: 'Nikosh';
    src: url('fonts/Nikosh.ttf') format('truetype'),
         url('fonts/Nikosh.woff') format('woff'),
         url('fonts/Nikosh.woff2') format('woff2');
    font-weight: normal;
    font-style: normal;
    font-display: swap;
}

/* ============ SIDEBAR ============ */
.sidebar {
    height: 100vh;
    width: 240px;
    position: fixed;
    background: #007bff;
    color: #fff;
    padding-top: 1rem;
    transition: all .3s ease;
    z-index: 1050;
    overflow-y: auto;
}

.sidebar.collapsed {
    width: 60px;
}

.sidebar a {
    color: #fff;
    text-decoration: none;
    display: block;
    padding: .75rem 1rem;
    border-radius: 5px;
    margin-bottom: .25rem;
    font-size: 0.9rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sidebar a:hover,
.sidebar a.active {
    background: #0056b3;
}

.sidebar i {
    width: 25px;
}

/* ============ MAIN CONTENT ============ */
.main-content {
    margin-left: 240px;
    padding: 1.5rem;
    transition: all .3s ease;
    width: calc(100% - 240px);
}

.main-content.collapsed {
    margin-left: 60px;
    width: calc(100% - 60px);
}

/* ============ CARDS ============ */
.card {
    border-radius: 15px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

.people-count {
    font-size: 1.1rem;
    font-weight: 600;
}

.factory-table th {
    background-color: #f8f9fa;
}

.factory-card {
    transition: transform 0.2s;
}

.factory-card:hover {
    transform: translateY(-2px);
}

.records-card {
    background: white;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
    margin-top: 30px;
}

.records-card .card-header {
    background: #2c5a7a;
    color: white;
    padding: 15px 20px;
    font-weight: 600;
}

.btn-action {
    padding: 4px 12px;
    margin: 0 3px;
    border-radius: 20px;
    font-size: 0.85rem;
}

.btn-clone {
    background: #17a2b8;
    color: white;
}

.btn-clone:hover {
    background: #138496;
    color: white;
}

.vacant-summary-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.summary-stats {
    display: inline-block;
    padding: 10px 20px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 10px;
    margin: 5px;
}

/* ============ MOBILE TOGGLE BUTTON ============ */
.mobile-menu-toggle {
    display: none;
    position: fixed;
    top: 15px;
    left: 15px;
    z-index: 1100;
    background: #007bff;
    color: white;
    border: none;
    border-radius: 5px;
    width: 42px;
    height: 42px;
    font-size: 1.2rem;
    cursor: pointer;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
}

.sidebar-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.5);
    z-index: 1040;
}

.sidebar-overlay.active {
    display: block;
}

/* ============ TABLE RESPONSIVE ============ */
.table-responsive {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

.table {
    min-width: 600px;
    font-size: 0.9rem;
}

.table th,
.table td {
    white-space: nowrap;
    padding: 0.6rem 0.5rem;
}

/* ==================================================== */
/* ============ LARGE DESKTOP (≥ 1200px) ============== */
/* ==================================================== */
@media (min-width: 1200px) {
    .main-content {
        padding: 2rem;
    }
}

/* ==================================================== */
/* ============ DESKTOP (992px - 1199px) ============== */
/* ==================================================== */
@media (max-width: 1199px) {
    .sidebar {
        width: 220px;
    }
    .main-content {
        margin-left: 220px;
        width: calc(100% - 220px);
    }
}

/* ==================================================== */
/* ============ TABLET (768px - 991px) ================ */
/* ==================================================== */
@media (max-width: 991px) {
    .sidebar {
        width: 240px;
        transform: translateX(-100%);
        box-shadow: 2px 0 20px rgba(0, 0, 0, 0.3);
    }

    .sidebar.active {
        transform: translateX(0);
    }

    .sidebar.collapsed {
        width: 240px;
    }

    .main-content {
        margin-left: 0;
        width: 100%;
        padding: 1rem;
        padding-top: 70px;
    }

    .main-content.collapsed {
        margin-left: 0;
        width: 100%;
    }

    .mobile-menu-toggle {
        display: flex;
        align-items: center;
        justify-content: center;
    }

    /* Header section */
    .main-content .d-flex.justify-content-between {
        flex-direction: column;
        align-items: flex-start !important;
        gap: 10px;
    }

    .main-content .d-flex.justify-content-between > * {
        width: 100%;
    }

    .akaya-kanadaka-regular {
        font-size: 0.8rem;
        text-align: center;
    }

    /* Chart containers */
    .col-md-6 {
        margin-bottom: 20px;
    }

    .card.p-4 {
        padding: 1rem !important;
    }

    /* Vacant summary card stats */
    .summary-stats {
        padding: 8px 12px;
        font-size: 0.85rem;
        margin: 3px;
    }
}

/* ==================================================== */
/* ============ MOBILE (≤ 767px) ====================== */
/* ==================================================== */
@media (max-width: 767px) {
    body {
        font-size: 14px;
    }

    .main-content {
        padding: 0.75rem;
        padding-top: 65px;
    }

    /* Header welcome */
    .main-content .d-flex.justify-content-between h4 {
        font-size: 1.1rem;
        margin-bottom: 5px;
    }

    .akaya-kanadaka-regular {
        font-size: 0.72rem;
        padding: 4px 10px !important;
    }

    /* Summary stat cards */
    .row.g-4 > div,
    .row.mb-4 > div {
        margin-bottom: 15px;
    }

    .card.p-3 {
        padding: 1rem !important;
    }

    .card.p-3 .fs-2 {
        font-size: 1.5rem !important;
    }

    .card.p-3 .fs-4 {
        font-size: 1.25rem !important;
    }

    .card.p-3 h5 {
        font-size: 0.95rem;
    }

    .people-count {
        font-size: 0.9rem;
    }

    .people-count .badge {
        font-size: 0.75rem;
        padding: 5px 8px;
        display: inline-block;
        margin: 2px;
    }

    /* Vacant summary card */
    .vacant-summary-card .d-flex {
        flex-direction: column;
        align-items: flex-start !important;
        gap: 10px;
    }

    .vacant-summary-card h5 {
        font-size: 1rem;
    }

    .summary-stats {
        display: block;
        width: 100%;
        margin: 4px 0;
        padding: 8px 12px;
        font-size: 0.85rem;
        text-align: center;
    }

    /* Tables */
    .table {
        font-size: 0.8rem;
        min-width: 700px;
    }

    .table th,
    .table td {
        padding: 0.5rem 0.4rem;
    }

    .btn-action {
        padding: 3px 8px;
        font-size: 0.75rem;
        margin: 2px;
        display: inline-block;
    }

    .btn-action i {
        font-size: 0.8rem;
    }

    /* Records card */
    .records-card .card-header {
        padding: 12px 15px;
        font-size: 0.9rem;
        flex-direction: column;
        align-items: flex-start !important;
        gap: 8px;
    }

    .records-card .card-header .badge {
        font-size: 0.75rem;
    }

    /* Chart cards */
    .card canvas {
        max-height: 280px;
    }

    .card h5 {
        font-size: 0.95rem;
    }

    /* Factory table */
    .factory-table {
        min-width: 800px;
    }
}

/* ==================================================== */
/* ============ SMALL MOBILE (≤ 480px) ================ */
/* ==================================================== */
@media (max-width: 480px) {
    .main-content {
        padding: 0.5rem;
        padding-top: 60px;
    }

    .mobile-menu-toggle {
        width: 38px;
        height: 38px;
        font-size: 1rem;
        top: 10px;
        left: 10px;
    }

    .card,
    .records-card {
        border-radius: 10px;
    }

    .card.p-3,
    .card.p-4 {
        padding: 0.75rem !important;
    }

    .card.p-3 .fs-2 {
        font-size: 1.3rem !important;
    }

    .card.p-3 .fs-4 {
        font-size: 1.1rem !important;
    }

    .card.p-3 h5,
    .card h5 {
        font-size: 0.85rem;
    }

    .people-count {
        font-size: 0.8rem;
    }

    .people-count .badge {
        font-size: 0.7rem;
        padding: 4px 6px;
    }

    /* Tables - smaller on tiny screens */
    .table {
        font-size: 0.72rem;
        min-width: 650px;
    }

    .table th,
    .table td {
        padding: 0.4rem 0.3rem;
    }

    .btn-action {
        padding: 2px 6px;
        font-size: 0.7rem;
        margin: 1px;
    }

    .btn-action span,
    .btn-action .d-none {
        display: none !important;
    }

    /* Only show icon on very small screens */
    .btn-action::after {
        content: "";
    }

    .summary-stats {
        font-size: 0.78rem;
        padding: 6px 10px;
    }

    .vacant-summary-card h5 {
        font-size: 0.9rem;
    }

    .akaya-kanadaka-regular {
        font-size: 0.65rem;
    }

    .main-content .d-flex.justify-content-between h4 {
        font-size: 1rem;
    }

    /* Chart heights */
    .card canvas {
        max-height: 220px;
    }
}

/* ==================================================== */
/* ============ VERY SMALL (≤ 360px) ================== */
/* ==================================================== */
@media (max-width: 360px) {
    .table {
        font-size: 0.68rem;
    }

    .card.p-3 .fs-2 {
        font-size: 1.1rem !important;
    }

    .card.p-3 .fs-4 {
        font-size: 1rem !important;
    }

    .summary-stats {
        font-size: 0.7rem;
        padding: 5px 8px;
    }
}
</style>
</head>
<body>
<!-- Mobile Menu Toggle Button -->
<button class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Toggle Menu">
    <i class="fa fa-bars"></i>
</button>
<!-- Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="sidebar d-flex flex-column" id="sidebar">
    <div class="text-center mb-4">
        <img src="../assets/bcic_logo.png" alt="Logo" width="50" class="mb-2">
        <h6 class="fs-6">BCIC</h6>
        <small>Man Power Management</small>
    </div>

    <a href="#" class="active"><i class="fa fa-home me-2"></i>Dashboard</a>
    <a href="officer_details.php"><i class="fa fa-user-tie me-2"></i>Officers Info.</a>
    <a href="staff_details.php"><i class="fa fa-users me-2"></i>Staff Info.</a>
    <a href="worker_details.php"><i class="fa fa-hard-hat me-2"></i>Worker Info.</a>
    <a href="daily_basis_details.php"><i class="fa fa-calendar-day me-2"></i>Daily Basis Info.</a>
    <a href="ansar_details.php"><i class="fa fa-shield-alt me-2"></i>Ansar Info.</a>    
    <a href="vacant_statistics_details.php"><i class="fa fa-chart-line me-2"></i>Vacant Statistics</a>
    <a href="reports.php"><i class="fa fa-chart-line me-2"></i>Reports</a>
    <a href="change_password.php"><i class="fa fa-cogs me-2"></i>Change Password</a>
    <?php  
    if($_SESSION['role'] == 'sadmin' && $_SESSION['username'] == 'sadmin') {
    ?>
    <a href="user_manage.php"><i class="fa fa-shield-alt me-2"></i> User Manage</a>
    <?php 
    }
    ?>
    <a href="logout.php"><i class="fa fa-sign-out-alt me-2"></i>Logout</a>
    <!-- <a href="#" id="toggleSidebar"><i class="fa fa-bars me-2"></i>Collapse</a> -->
</div>

<div class="main-content" id="mainContent">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4>স্বাগতম, <?php echo htmlspecialchars($username); ?>!</h4>
            <span class="akaya-kanadaka-regular bg-primary px-3 py-1 rounded text-white d-inline-block">
                <i class="fa fa-copyright"></i> <?php echo date("Y");?>  BCIC. [--Design & Developed by ICT Division, BCIC.--]
            </span>
            <span class="text-muted">
                <?php echo $is_admin ? 'সমস্ত কারখানা ড্যাশবোর্ড' : 'ড্যাশবোর্ড সারসংক্ষেপ'; ?>
            </span>
        </div>

        <!-- Vacant Statistics Summary Card -->
        <?php if ($vacant_stats['total_records'] > 0): ?>
        <div class="row mb-4">
            <div class="col-12">
                <div class="card vacant-summary-card p-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap">
                        <div>
                            <h5 class="mb-2"><i class="fas fa-chart-line me-2"></i>শূন্য পদ পরিসংখ্যান (সর্বমোট)</h5>
                            <div>
                                <span class="summary-stats"><i class="fas fa-tasks me-1"></i>মোট অনুমোদিত: <?= englishToBanglaNumber($vacant_stats['total_granted']) ?></span>
                                <span class="summary-stats"><i class="fas fa-user-friends me-1"></i>মোট কর্মরত: <?= englishToBanglaNumber($vacant_stats['total_service']) ?></span>
                                <span class="summary-stats"><i class="fas fa-chart-line me-1"></i>মোট শূন্য পদ: <?= englishToBanglaNumber($vacant_stats['total_vacant']) ?></span>
                                <span class="summary-stats"><i class="fas fa-calendar me-1"></i>মোট রেকর্ড: <?= englishToBanglaNumber($vacant_stats['total_records']) ?></span>
                            </div>
                        </div>
                        <a href="vacant_statistics.php" class="btn btn-light btn-sm mt-2 mt-md-0">
                            <i class="fas fa-plus me-1"></i>বিস্তারিত দেখুন
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($is_admin): ?>
        <!-- ADMIN VIEW: All Factories -->
        <div class="card p-4 mb-4">
            <h5 class="mb-3"><i class="fas fa-industry me-2"></i>সমস্ত কারখানা সারসংক্ষেপ</h5>

            <!-- Grand Total Card -->
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="card p-3 text-center text-white bg-primary">
                        <i class="fa fa-users fs-2"></i>
                        <h5 class="mt-2">মোট জনবল (<?= htmlspecialchars($monthBn) ?> <?= htmlspecialchars($yearBn) ?>)</h5>
                        <p class="fs-4"><?php echo $total_people_b; ?></p>
                        <div class="people-count">
                            <span class="badge bg-info">পুরুষ: <?php echo $total_people_male_b; ?></span>
                            <span class="badge bg-warning mt-1">মহিলা: <?php echo $total_people_female_b; ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card p-3 text-center text-white bg-success">
                        <i class="fa fa-industry fs-2"></i>
                        <h5 class="mt-2">মোট কারখানা</h5>
                        <p class="fs-4"><?php echo englishToBanglaNumber(count($all_factories)); ?></p>
                    </div>
                </div>
            </div>

            <!-- Factories Table -->
            <div class="table-responsive rounded">
                
                <table class="table table-bordered factory-table ">
                    <thead class="table-light text-center">
                       <tr>
                        <th colspan="9" class="bg-primary text-white fw-bold">
                            <h5 class="mb-1 float-start">
                                ক্যাটাগরি অনুযায়ী জনবলের সারসংক্ষেপ (<?= $monthBn ?> <?= $yearBn ?>)
                            </h5>
                        </th>
                    </tr>

                        <tr>
                            <th>কারখানা নাম</th>
                            <th>অফিসার</th>
                            <th>স্টাফ</th>
                            <th>ওয়ার্কার</th>
                            <th>দৈনিক ভিত্তিক</th>
                            <th>আনসার</th>
                            <th>মোট জনবল</th>
                            <th>পুরুষ</th>
                            <th>মহিলা</th>
                        </tr>
                    </thead>
                    <tbody class="text-center">
                   <?php
                    // Initialize totals
                    $total_officer = 0;
                    $total_staff = 0;
                    $total_worker = 0;
                    $total_daily_basis = 0;
                    $total_ansar = 0;
                    $total_people = 0;
                    $total_male = 0;
                    $total_female = 0;
                    ?>
                        <?php foreach ($factory_data as $factory => $data): ?>
                            <?php
                        // Add to totals
                        $total_officer += $data['officer']['male'] + $data['officer']['female'];
                        $total_staff += $data['staff']['male'] + $data['staff']['female'];
                        $total_worker += $data['worker']['male'] + $data['worker']['female'];
                        $total_daily_basis += $data['daily_basis']['male'] + $data['daily_basis']['female'];
                        $total_ansar += $data['ansar']['male'] + $data['ansar']['female'];
                        $total_people += $data['total_people'];
                        $total_male += $data['total_male'];
                        $total_female += $data['total_female'];
                        ?>
                        <tr>
                            <td class="text-uppercase"><strong><?php echo htmlspecialchars($factory); ?></strong></td>
                            <td class="text-center"><?php echo englishToBanglaNumber($data['officer']['male'] + $data['officer']['female']); ?></td>
                            <td class="text-center"><?php echo englishToBanglaNumber($data['staff']['male'] + $data['staff']['female']); ?></td>
                            <td class="text-center"><?php echo englishToBanglaNumber($data['worker']['male'] + $data['worker']['female']); ?></td>
                            <td class="text-center"><?php echo englishToBanglaNumber($data['daily_basis']['male'] + $data['daily_basis']['female']); ?></td>
                            <td class="text-center"><?php echo englishToBanglaNumber($data['ansar']['male'] + $data['ansar']['female']); ?></td>
                            <td class="text-center"><strong><?php echo englishToBanglaNumber($data['total_people']); ?></strong></td>
                            <td class="text-center text-primary"><?php echo englishToBanglaNumber($data['total_male']); ?></td>
                            <td class="text-center text-danger"><?php echo englishToBanglaNumber($data['total_female']); ?></td>
                        </tr>
                       
                        <?php endforeach; ?>
                         <!-- Totals Row -->
                        <tr class="fw-bold table-primary">
                            <td>Total = </td>
                            <td><?php echo englishToBanglaNumber($total_officer); ?></td>
                            <td><?php echo englishToBanglaNumber($total_staff); ?></td>
                            <td><?php echo englishToBanglaNumber($total_worker); ?></td>
                            <td><?php echo englishToBanglaNumber($total_daily_basis); ?></td>
                            <td><?php echo englishToBanglaNumber($total_ansar); ?></td>
                            <td><?php echo englishToBanglaNumber($total_people); ?></td>
                            <td class="text-primary"><?php echo englishToBanglaNumber($total_male); ?></td>
                            <td class="text-danger"><?php echo englishToBanglaNumber($total_female); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

<?php if ($vacant_stats['total_records'] > 0): ?>
        <div class="records-card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <span><i class="fas fa-chart-line me-2"></i>কারখানা অনুযায়ী শূন্য পদ পরিসংখ্যান (সর্বশেষ মাস)</span>
                <span class="badge bg-light text-dark">মোট: <?= englishToBanglaNumber(count($vacant_stats['factory_summary'])) ?> টি কারখানার রেকর্ড</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0">
                    <thead style="background: #e9ecef;">
                        <tr>
                            <th>ক্রম</th>
                            <th>কারখানার নাম</th>
                            <th>সর্বশেষ এন্ট্রির তারিখ</th>
                            <th>মাস/বছর</th>
                            <th>মোট অনুমোদিত</th>
                            <th>মোট কর্মরত</th>
                            <th>মোট শূন্য</th>
                            <th>অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        // Initialize counter
                        $i = 1;
                        // Get only the latest record for each factory
                        $latest_records = [];
                        $total_granted_all = 0;
                        $total_service_all = 0;
                        $total_vacant_all = 0;
                        
                        foreach ($vacant_stats['records'] as $record) {
                            $factory = $record['factory_name'];
                            // If we haven't stored a record for this factory yet, or this record is newer
                            if (!isset($latest_records[$factory]) || strtotime($record['entry_date']) > strtotime($latest_records[$factory]['entry_date'])) {
                                $latest_records[$factory] = $record;
                            }
                        }
                        
                        foreach ($latest_records as $factory => $record): 
                            $granted_array = csvToArray($record['granted_post']);
                            $service_array = csvToArray($record['in_service']);
                            $promo_array = csvToArray($record['eligible_promotion']);
                            $direct_array = csvToArray($record['direct_recruit']);
                            
                            $rec_granted = array_sum($granted_array);
                            $rec_service = array_sum($service_array);
                            $rec_promo = array_sum($promo_array);
                            $rec_direct = array_sum($direct_array);
                            $rec_vacant = $rec_promo + $rec_direct;
                            
                            // Add to totals
                            $total_granted_all += $rec_granted;
                            $total_service_all += $rec_service;
                            $total_vacant_all += $rec_vacant;
                            
                            $entry_date_display = !empty($record['entry_date']) ? date('d-m-Y', strtotime($record['entry_date'])) : date('d-m-Y', strtotime($record['created_at']));
                            $entry_month_year = !empty($record['entry_date']) ? date('F Y', strtotime($record['entry_date'])) : date('F Y', strtotime($record['created_at']));
                        ?>
                        <tr>
                            <td class="text-center"><?php echo englishToBanglaNumber($i++); ?></td>
                            <td class="text-uppercase"><strong><?php echo htmlspecialchars($factory); ?></strong></td>
                            <td class="text-center"><?php echo $entry_date_display; ?></td>
                            <td class="text-center"><?php echo $entry_month_year; ?></td>
                            <td class="text-center"><?php echo englishToBanglaNumber($rec_granted); ?></td>
                            <td class="text-center"><?php echo englishToBanglaNumber($rec_service); ?></td>
                            <td class="text-center text-danger fw-bold"><?php echo englishToBanglaNumber($rec_vacant); ?></td>
                            <td class="text-center">
                                <a href="vacant_statistics1.php?factory=<?php echo urlencode($factory); ?>" class="btn btn-sm btn-info btn-action" title="দেখুন">
                                    <i class="fas fa-eye"></i> দেখুন
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <!-- Total Row -->
                        <tr class="table-secondary fw-bold">
                            <td colspan="4" class="text-center"><strong>সর্বমোট</strong></td>
                            <td class="text-center"><strong><?php echo englishToBanglaNumber($total_granted_all); ?></strong></td>
                            <td class="text-center"><strong><?php echo englishToBanglaNumber($total_service_all); ?></strong></td>
                            <td class="text-center text-danger"><strong><?php echo englishToBanglaNumber($total_vacant_all); ?></strong></td>
                            <td class="text-center"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Factory-wise Charts -->
        <div class="row mb-4 mt-4">
            <div class="col-md-6">
                <div class="card p-4">
                    <h5 class="mb-3">কারখানা অনুযায়ী মোট কর্মী (<?= htmlspecialchars($monthBn) ?> <?= htmlspecialchars($yearBn) ?>)</h5>
                    <!-- <canvas id="factoryChart"></canvas> -->
                    <div style="position: relative; height: 350px;">
                        <canvas id="factoryChart"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card p-4">
                    <h5 class="mb-3">লিঙ্গভিত্তিক বণ্টন (সকল কারখানা)</h5>
                    <!-- <canvas id="adminGenderChart"></canvas> -->
                    <div style="position: relative; height: 350px;">
                        <canvas id="adminGenderChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <?php else: ?>
        <!-- FACTORY VIEW: Single Factory -->
        <!-- Total People Count -->
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="card p-3 text-center text-white bg-primary">
                    <i class="fa fa-users fs-2"></i>
                    <h5 class="mt-2">মোট কর্মী (<?= htmlspecialchars($monthBn) ?> <?= htmlspecialchars($yearBn) ?>)</h5>
                    <p class="fs-4"><?php echo $total_people_b; ?></p>
                    <div class="people-count">
                        <span class="badge bg-info">পুরুষ: <?php echo $total_people_male_b; ?></span>
                        <span class="badge bg-warning mt-1">মহিলা: <?php echo $total_people_female_b; ?></span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-3 text-center text-white bg-success">
                    <i class="fa fa-user-tie fs-2"></i>
                    <h5 class="mt-2">অফিসার এন্ট্রি</h5>
                    <p class="fs-4"><?php echo $total_officers_b; ?></p>
                    <div class="people-count">
                        <span class="badge bg-info">পুরুষ: <?php echo englishToBanglaNumber($officer_male); ?></span>
                        <span class="badge bg-warning mt-1">মহিলা: <?php echo englishToBanglaNumber($officer_female); ?></span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-3 text-center text-white bg-warning">
                    <i class="fa fa-user fs-2"></i>
                    <h5 class="mt-2">স্টাফ এন্ট্রি</h5>
                    <p class="fs-4"><?php echo $total_staff_b; ?></p>
                    <div class="people-count">
                        <span class="badge bg-info">পুরুষ: <?php echo englishToBanglaNumber($staff_male); ?></span>
                        <span class="badge bg-warning mt-1">মহিলা: <?php echo englishToBanglaNumber($staff_female); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="card p-3 text-center text-white bg-danger">
                    <i class="fa fa-hard-hat fs-2"></i>
                    <h5 class="mt-2">ওয়ার্কার এন্ট্রি</h5>
                    <p class="fs-4"><?php echo $total_workers_b; ?></p>
                    <div class="people-count">
                        <span class="badge bg-info">পুরুষ: <?php echo englishToBanglaNumber($worker_male); ?></span>
                        <span class="badge bg-warning mt-1">মহিলা: <?php echo englishToBanglaNumber($worker_female); ?></span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-3 text-center text-white bg-info">
                    <i class="fa fa-calendar-day fs-2"></i>
                    <h5 class="mt-2">দৈনিক ভিত্তি এন্ট্রি</h5>
                    <p class="fs-4"><?php echo $total_daily_b; ?></p>
                    <div class="people-count">
                        <span class="badge bg-primary">পুরুষ: <?php echo englishToBanglaNumber($daily_male); ?></span>
                        <span class="badge bg-warning mt-1">মহিলা: <?php echo englishToBanglaNumber($daily_female); ?></span>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-3 text-center text-white bg-secondary">
                    <i class="fa fa-shield-alt fs-2"></i>
                    <h5 class="mt-2">আনসার এন্ট্রি</h5>
                    <p class="fs-4"><?php echo $total_ansar_b; ?></p>
                    <div class="people-count">
                        <span class="badge bg-primary">পুরুষ: <?php echo englishToBanglaNumber($ansar_male); ?></span>
                        <span class="badge bg-warning mt-1">মহিলা: <?php echo englishToBanglaNumber($ansar_female); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Vacant Statistics Records Table for Single Factory -->
        <?php if ($vacant_stats['total_records'] > 0): ?>
        <div class="records-card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                <span><i class="fas fa-chart-line me-2"></i>শূন্য পদ পরিসংখ্যানের রেকর্ডসমূহ</span>
                <span class="badge bg-light text-dark">মোট: <?= englishToBanglaNumber($vacant_stats['total_records']) ?> টি রেকর্ড</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead style="background: #e9ecef;">
                        <tr>
                            <th>ID</th>
                            <th>এন্ট্রির তারিখ</th>
                            <th>মাস/বছর</th>
                            <th>মোট অনুমোদিত</th>
                            <th>মোট কর্মরত</th>
                            <th>মোট শূন্য</th>
                            <th>পদোন্নতিযোগ্য</th>
                            <th>সরাসরি নিয়োগ</th>
                            <th>অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vacant_stats['records'] as $record): 
                            $granted_array = csvToArray($record['granted_post']);
                            $service_array = csvToArray($record['in_service']);
                            $promo_array = csvToArray($record['eligible_promotion']);
                            $direct_array = csvToArray($record['direct_recruit']);
                            
                            $rec_granted = array_sum($granted_array);
                            $rec_service = array_sum($service_array);
                            $rec_promo = array_sum($promo_array);
                            $rec_direct = array_sum($direct_array);
                            $rec_vacant = $rec_promo + $rec_direct;
                            
                            $entry_date_display = !empty($record['entry_date']) ? date('d-m-Y', strtotime($record['entry_date'])) : date('d-m-Y', strtotime($record['created_at']));
                            $entry_month_year = !empty($record['entry_date']) ? date('F Y', strtotime($record['entry_date'])) : date('F Y', strtotime($record['created_at']));
                            $is_current_month_record = ($entry_month_year == $current_month_display);
                        ?>
                        <tr>
                            <td><?= $record['id'] ?></td>
                            <td><?= $entry_date_display ?>
                                <?php if ($is_current_month_record): ?>
                                    <span class="badge bg-success ms-1">বর্তমান মাস</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $entry_month_year ?></td>
                            <td><?= englishToBanglaNumber($rec_granted) ?></td>
                            <td><?= englishToBanglaNumber($rec_service) ?></td>
                            <td class="text-danger fw-bold"><?= englishToBanglaNumber($rec_vacant) ?></td>
                            <td><?= englishToBanglaNumber($rec_promo) ?></td>
                            <td><?= englishToBanglaNumber($rec_direct) ?></td>
                            <td>
                                <a href="vacant_statistics.php?edit_id=<?= $record['id'] ?>" class="btn btn-sm btn-warning btn-action" title="সম্পাদনা">
                                    <i class="fas fa-edit"></i> এডিট
                                </a>
                                <a href="vacant_statistics.php?clone_id=<?= $record['id'] ?>" class="btn btn-sm btn-clone btn-action" title="ক্লোন করুন" onclick="return confirm('এই রেকর্ডটি ক্লোন করতে চান?')">
                                    <i class="fas fa-copy"></i> ক্লোন
                                </a>
                                <a href="vacant_statistics.php?delete_id=<?= $record['id'] ?>" class="btn btn-sm btn-danger btn-action" title="মুছুন" onclick="return confirm('আপনি কি নিশ্চিত? এই রেকর্ড স্থায়ীভাবে মুছে যাবে!')">
                                    <i class="fas fa-trash"></i> ডিলিট
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php else: ?>
        <div class="records-card">
            <div class="card-header">
                <span><i class="fas fa-chart-line me-2"></i>শূন্য পদ পরিসংখ্যান</span>
            </div>
            <div class="text-center py-4">
                <i class="fas fa-database fa-2x mb-2 d-block text-muted"></i>
                <p class="text-muted">কোনো শূন্য পদ রেকর্ড পাওয়া যায়নি।</p>
                <a href="vacant_statistics.php" class="btn btn-sm btn-primary">নতুন রেকর্ড তৈরি করুন</a>
            </div>
        </div>
        <?php endif; ?>

        <!-- Gender Distribution Chart -->
        <div class="card p-4 mb-4 mt-4">
            <h5 class="mb-3">লিঙ্গভিত্তিক কর্মী বণ্টন</h5>
            <!-- <canvas id="genderChart"></canvas> -->
            <div style="position: relative; height: 350px;">
                <canvas id="genderChart"></canvas>
            </div>
        </div>

        <!-- Category Distribution Chart -->
        <div class="card p-4">
            <h5 class="mb-3">ক্যাটাগরি অনুযায়ী কর্মী বণ্টন</h5>
            <!-- <canvas id="categoryChart"></canvas> -->
            <div style="position: relative; height: 350px;">
                <canvas id="categoryChart"></canvas>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
// Sidebar toggle (desktop collapse + mobile drawer)
 $('#toggleSidebar').click(function() {
    $('#sidebar').toggleClass('collapsed');
    $('#mainContent').toggleClass('collapsed');
});

// Mobile menu toggle
 $('#mobileMenuToggle').click(function() {
    $('#sidebar').toggleClass('active');
    $('#sidebarOverlay').toggleClass('active');
});

// Close sidebar when overlay clicked (mobile)
 $('#sidebarOverlay').click(function() {
    $('#sidebar').removeClass('active');
    $('#sidebarOverlay').removeClass('active');
});

// Close sidebar when a link is clicked (mobile)
 $('.sidebar a').click(function() {
    if ($(window).width() <= 991) {
        $('#sidebar').removeClass('active');
        $('#sidebarOverlay').removeClass('active');
    }
});

// Handle resize
 $(window).resize(function() {
    if ($(window).width() > 991) {
        $('#sidebar').removeClass('active');
        $('#sidebarOverlay').removeClass('active');
    }
});

<?php if ($is_admin): ?>
// ADMIN CHARTS
const factoryCtx = document.getElementById('factoryChart').getContext('2d');
new Chart(factoryCtx, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode(array_keys($factory_data)); ?>,
        datasets: [{
            label: 'মোট কর্মী',
            backgroundColor: '#28a745',
            data: <?php 
                $vals = array_map(function($d){ return $d['total_people']; }, $factory_data);
                echo json_encode(array_values($vals));
            ?>
        }]
    },
    options: { 
        responsive: true, 
        maintainAspectRatio: false,
        scales: { y: { beginAtZero: true } },
        plugins: { legend: { display: false } }
    }
});

const adminGenderCtx = document.getElementById('adminGenderChart').getContext('2d');
new Chart(adminGenderCtx, {
    type: 'pie',
    data: {
        labels: ['পুরুষ', 'মহিলা'],
        datasets: [{
            data: [<?php echo intval($total_people_male) . ',' . intval($total_people_female); ?>],
            backgroundColor: ['#0d6efd', '#fd7e14']
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } }
    }
});

<?php else: ?>
// FACTORY CHARTS
const genderCtx = document.getElementById('genderChart').getContext('2d');
new Chart(genderCtx, {
    type: 'bar',
    data: {
        labels: ['অফিসার', 'স্টাফ', 'ওয়ার্কার', 'দৈনিক ভিত্তি', 'আনসার'],
        datasets: [
            { 
                label: 'পুরুষ', 
                backgroundColor: '#0d6efd', 
                data: [<?= intval($officer_male) ?>, <?= intval($staff_male) ?>, <?= intval($worker_male) ?>, <?= intval($daily_male) ?>, <?= intval($ansar_male) ?>] 
            },
            { 
                label: 'মহিলা', 
                backgroundColor: '#fd7e14', 
                data: [<?= intval($officer_female) ?>, <?= intval($staff_female) ?>, <?= intval($worker_female) ?>, <?= intval($daily_female) ?>, <?= intval($ansar_female) ?>] 
            }
        ]
    },
    options: { 
        responsive: true, 
        maintainAspectRatio: false,
        scales: { y: { beginAtZero: true } },
        plugins: { legend: { labels: { font: { size: 14 } } } }
    }
});

const categoryCtx = document.getElementById('categoryChart').getContext('2d');
new Chart(categoryCtx, {
    type: 'pie',
    data: {
        labels: ['অফিসার', 'স্টাফ', 'ওয়ার্কার', 'দৈনিক ভিত্তি', 'আনসার'],
        datasets: [{
            data: [
                <?= intval($officer_male + $officer_female) ?>,
                <?= intval($staff_male + $staff_female) ?>,
                <?= intval($worker_male + $worker_female) ?>,
                <?= intval($daily_male + $daily_female) ?>,
                <?= intval($ansar_male + $ansar_female) ?>
            ],
            backgroundColor: ['#28a745', '#ffc107', '#dc3545', '#17a2b8', '#6c757d']
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { font: { size: 14 } } } }
    }
});
<?php endif; ?>
</script>
</body>
</html>