<?php
require_once '../db.php';
header('Content-Type: application/json');

function bnToEnNumber($str) {
    $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    return str_replace($bn, $en, $str);
}

$division = trim($_GET['division'] ?? '');
$district = trim($_GET['district'] ?? '');
$org_name = trim($_GET['org_name'] ?? '');
$search   = trim($_GET['search'] ?? '');

$sql = "SELECT l.*, d.lat, d.lon FROM land_tbl l 
        LEFT JOIN districts d ON TRIM(l.district) = TRIM(d.name) OR TRIM(l.district) = TRIM(d.bn_name) 
        WHERE 1=1";
$params = [];

if (!empty($division)) {
    $sql .= " AND TRIM(l.division) = ?";
    $params[] = $division;
}
if (!empty($district)) {
    $sql .= " AND TRIM(l.district) = ?";
    $params[] = $district;
}
if (!empty($org_name)) {
    $sql .= " AND TRIM(l.org_name) = ?";
    $params[] = $org_name;
}
if (!empty($search)) {
    $sql .= " AND (l.org_name LIKE ? OR l.mouza LIKE ? OR l.upazilla_thana LIKE ? OR l.district LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$lands = $stmt->fetchAll();

$features = [];
foreach ($lands as $row) {
    $status = 'Secure'; 
    $color = '#198754'; // Green
    
    if (strpos($row['boundary_wall'], 'মামলা') !== false || strpos($row['namjaree_caseno_date'], 'না') !== false) {
        $status = 'Disputed / Case Ongoing'; 
        $color = '#dc3545'; // Red
    } elseif (strpos($row['land_development_taxpayment'], 'প্রক্রিয়াধীন') !== false) {
        $status = 'Tax / Process Pending'; 
        $color = '#ffc107'; // Yellow/Orange
    }

    $lat = floatval($row['lat']);
    $lon = floatval($row['lon']);

    if ($lat != 0 && $lon != 0) {
        // Coordinate offset for overlapping markers
        $lat += (($row['id'] % 17) - 8) * 0.0012;
        $lon += (($row['id'] % 13) - 6) * 0.0012;

        // Construct requested title format: mouza (JL No: jl_no), upazilla_thana
        $jl_text = !empty($row['jl_no']) ? " (JL No: {$row['jl_no']})" : "";
        $formatted_location_title = "{$row['mouza']}{$jl_text}, {$row['upazilla_thana']}";

        $features[] = [
            'id' => $row['id'],
            'location_title' => $formatted_location_title,
            'org_name' => $row['org_name'],
            'land_type' => $row['land_type'] ?: 'N/A',
            'division' => $row['division'],
            'district' => $row['district'],
            'upazila' => $row['upazilla_thana'],
            'jl_no' => $row['jl_no'] ?: '-',
            'mouza' => $row['mouza'],
            'owner_name' => $row['owner_name'] ?: 'BCIC / Government',
            'khatian' => "CS: {$row['khatian_cs']} | RS: {$row['khatian_rs']} | BS: {$row['khatian_bs']}",
            'dag' => "CS: {$row['dag_cs']} | RS: {$row['dag_rs']} | BS: {$row['dag_bs']}",
            'land_size' => bnToEnNumber($row['land_size']),
            'source' => $row['proprietary_source'],
            'namjaree' => $row['namjaree_caseno_date'],
            'tax' => $row['land_development_taxpayment'],
            'boundary' => $row['boundary_wall'],
            'lat' => $lat,
            'lon' => $lon,
            'status' => $status,
            'color' => $color
        ];
    }
}

echo json_encode($features);
?>