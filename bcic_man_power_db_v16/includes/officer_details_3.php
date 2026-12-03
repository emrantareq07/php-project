<?php
session_name('man_power_db');
session_start();
include('../db/db.php');

if (!isset($_SESSION['username'])) {
    header("Location: ../index.php");
    exit;
}
 $_SESSION['username'] = 'admin';
 $_SESSION['role'] = 'admin'; 

 $username = $_SESSION['username'];
 $is_admin = ($username === 'admin');
 $role = $_SESSION['role'] ?? '';
 $table = 'officers_tbl';

// Handle actions
if (isset($_GET['delete_id'])) {
    $delete_id = $conn->real_escape_string($_GET['delete_id']);
    $delete_sql = "DELETE FROM $table WHERE id = '$delete_id'";
    if ($conn->query($delete_sql)) {
        $_SESSION['message'] = "Record deleted successfully!";
    } else {
        $_SESSION['error'] = "Error deleting record: " . $conn->error;
    }
    header("Location: officer_details.php");
    exit;
}

if (isset($_GET['clone_id'])) {
    $clone_id = $conn->real_escape_string($_GET['clone_id']);
    $clone_sql = "INSERT INTO $table (factory_name, date, designation, grade, sanctioned_post, male, female, total, status, created_at, updated_at)
                  SELECT factory_name, date, designation, grade, sanctioned_post, male, female, total, status, NOW(), NOW() 
                  FROM $table WHERE id = '$clone_id'";
    if ($conn->query($clone_sql)) {
        $_SESSION['message'] = "Record cloned successfully!";
    } else {
        $_SESSION['error'] = "Error cloning record: " . $conn->error;
    }
    header("Location: officer_details.php");
    exit;
}

// Fetch all officers from all factories
 $sql = "SELECT * FROM $table ORDER BY date DESC, factory_name ASC";
 $result = $conn->query($sql);

// Group records by month-year and factory for combine print functionality
 $monthFactoryGroups = [];
 $monthGroups = [];
if ($result && $result->num_rows > 0) {
    $result->data_seek(0); // Reset pointer
    while ($row = $result->fetch_assoc()) {
        $month_year = date("Y-m", strtotime($row['date']));
        $factory_name = $row['factory_name'];
        
        // Group by month for combine print
        if (!isset($monthGroups[$month_year])) {
            $monthGroups[$month_year] = [];
        }
        $monthGroups[$month_year][] = $row;
        
        // Group by month and factory for factory-wise combine print
        $key = $month_year . '|' . $factory_name;
        if (!isset($monthFactoryGroups[$key])) {
            $monthFactoryGroups[$key] = [];
        }
        $monthFactoryGroups[$key][] = $row;
    }
}

// Departments and Grades
 $sections1 = [
    'Administration', 'Security', 'Technical (Production, Safety & Environment)',
    'Technical (Forest/FRM)', 'Technical (Engineering-Mechanical)',
    'Technical (Engineering-Electrical/Instrument/Others)', 'Technical (Engineering-Civil)',
    'Medical', 'Commercial', 'Accounts & Finance', 'ICT',
    'Educational Institution-College', 'Educational Institution-School', 'Library'
];

 $sections = [
    'প্রশাসন', 'নিরাপত্তা', 'কারিগরি (প্রোডাকশন, সেফটি এন্ড এনভায়রনমেন্ট)', 'কারিগরি (বন/এফআরএম)',
    'কারিগরি (ইঞ্জিনিয়ারিং - মেকানিক্যাল)', 'কারিগরি (ইঞ্জিনিয়ারিং - ইলেকট্রিক্যাল/ইন্সট্রুমেন্ট/অন্যান্য)',
    'কারিগরি (ইঞ্জিনিয়ারিং - সিভিল)', 'চিকিৎসা', 'বাণিজ্যিক', 'হিসাব ও অর্থ', 'আইসিটি',
    'শিক্ষা প্রতিষ্ঠান - কলেজ', 'শিক্ষা প্রতিষ্ঠান - স্কুল', 'লাইব্রেরি'
];

 $grades = ['g2', 'g3', 'g4', 'g5', 'g6', 'g9', 'g10'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <title>Dashboard | Man Power Management</title>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
  <style type="text/css">
    @import url('https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;700&display=swap');

    * {
      font-family: 'Noto Sans Bengali', 'SolaimanLipi', Arial, sans-serif;
    }
    
    /* Accordion Customization */
    .accordion-button:not(.collapsed) {
      background-color: #e9ecef;
      color: #212529;
      box-shadow: none;
    }
    .accordion-button:focus {
      box-shadow: none;
    }
    .month-badge {
      font-size: 0.85rem;
      padding: 5px 10px;
    }
    
    /* Massive Data Table Internal Scroll Fix */
    .table-container-fix {
        max-height: 65vh; /* Limits table height so page doesn't stretch infinitely */
        overflow-y: auto;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    .table-container-fix table {
        min-width: 1000px;
        font-size: 0.9rem;
    }
    .table-container-fix thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background-color: #343a40;
        color: white;
    }
    
    .print-btn {
        background: linear-gradient(135deg, #17a2b8 0%, #138496 100%);
        border: none; color: white;
    }
    .combine-print-btn {
        background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        border: none; color: white;
    }
    .btn-sm { padding: 0.25rem 0.5rem; font-size: 0.75rem; }
    
    /* Print Rules: Force show all hidden accordions when printing */
    @media print {
        .no-print, .btn, .alert, .modal, .navbar { display: none !important; }
        body * { visibility: hidden; }
        .print-section, .print-section * { visibility: visible; }
        .print-section { position: absolute; left: 0; top: 0; width: 100%; }
        
        .accordion-collapse { display: block !important; height: auto !important; overflow: visible !important; }
        .table-container-fix { overflow: visible !important; max-height: none !important; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #000; padding: 8px; text-align: left; }
    }
  </style>
</head>
<body>

<div class="container-fluid mt-3 shadow rounded p-3 p-md-4">
  <h2 class="text-muted text-center text-uppercase fw-bold mb-4">সকল কর্মকর্তা জনবল বিস্তারিত</h2>
  
  <?php if (isset($_SESSION['message'])): ?>
    <div class="alert alert-success alert-dismissible fade show">
      <?php echo $_SESSION['message']; unset($_SESSION['message']); ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>
  
  <?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show">
      <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endif; ?>

  <div class="mb-3 no-print d-flex flex-wrap gap-2">   
    <button class="btn btn-success" onclick="printAllRecords()">
      <i class="fas fa-print"></i> Print All
    </button>
    <button class="btn combine-print-btn" onclick="printCombineRecords()">
      <i class="fas fa-copy"></i> Print All Combine
    </button>
    <a href="add_officer.php" class="btn btn-primary">
      <i class="fas fa-plus"></i> Add New
    </a>
    <a href="admin_dashboard.php" class="btn btn-primary">
      <i class="fas fa-arrow-left"></i> Back
    </a>
  </div>

  <!-- ACCORDION STARTS: To prevent massive scrolling -->
  <div class="accordion print-section" id="monthsAccordion">
    <?php 
    $monthIndex = 0;
    if (!empty($monthGroups)):
        foreach ($monthGroups as $month_key => $records): 
            $month_year_display = date("F' Y", strtotime($records[0]['date']));
            $month_record_count = count($records);
            $isFirst = ($monthIndex === 0); // Auto-expand latest month only
            $monthIndex++;
    ?>
      <div class="accordion-item mb-2 border rounded">
        <h2 class="accordion-header" id="heading-<?php echo $month_key; ?>">
          <button class="accordion-button <?php echo !$isFirst ? 'collapsed' : ''; ?> d-flex align-items-center" 
                  type="button" 
                  data-bs-toggle="collapse" 
                  data-bs-target="#collapse-<?php echo $month_key; ?>" 
                  aria-expanded="<?php echo $isFirst ? 'true' : 'false'; ?>" 
                  aria-controls="collapse-<?php echo $month_key; ?>"
                  style="flex-wrap: wrap; gap: 10px;">
            
            <div class="d-flex align-items-center me-3">
              <strong>Month: <?php echo $month_year_display; ?></strong>
              <span class="badge bg-primary month-badge ms-2"><?php echo $month_record_count; ?> record<?php echo $month_record_count > 1 ? 's' : ''; ?></span>
            </div>
            
            <!-- Print Button inside Accordion Header -->
            <button class="btn btn-sm combine-print-btn no-print" 
                    data-month-key="<?php echo $month_key; ?>" 
                    data-month-name="<?php echo $month_year_display; ?>"
                    onclick="event.stopPropagation();">
              <i class="fas fa-print"></i> Print Combine
            </button>
            
          </button>
        </h2>
        <div id="collapse-<?php echo $month_key; ?>" class="accordion-collapse collapse <?php echo $isFirst ? 'show' : ''; ?>" aria-labelledby="heading-<?php echo $month_key; ?>" data-bs-parent="#monthsAccordion">
          <div class="accordion-body p-0">
            
            <!-- Table Container with Internal Scroll to prevent page stretching -->
            <div class="table-container-fix">
              <table class="table table-bordered table-hover align-middle mb-0">
                <thead>
                  <tr>
                    <th style="min-width: 50px;">ID</th>
                    <th style="min-width: 80px;">Date</th>
                    <th style="min-width: 100px;">Month' Year</th>
                    <th style="min-width: 150px;">Factory Name</th>
                    <th style="min-width: 130px;">Created at</th>
                    <th style="min-width: 130px;">Updated at</th>
                    <th class="no-print" style="min-width: 220px;">Actions</th>
                    <th class="no-print" style="min-width: 100px;">Print</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($records as $row): 
                    $factory_name = $row['factory_name'];
                  ?>
                    <tr>
                      <td><?php echo $row['id']; ?></td>
                      <td><?php echo date('d-m-Y', strtotime($row['date'])); ?></td>
                      <td><?php echo date("F' Y", strtotime($row['date'])); ?></td>
                      <td><?php echo htmlspecialchars($factory_name); ?></td>
                      <td><?php echo date('d-m-Y H:i', strtotime($row['created_at'])); ?></td>
                      <td><?php echo date('d-m-Y H:i', strtotime($row['updated_at'])); ?></td>
                      <td class="no-print">
                        <div class="d-flex gap-1 flex-wrap">
                          <button class="btn btn-info btn-sm" onclick="viewOfficer(<?php echo $row['id']; ?>)" title="View">
                            <i class="fas fa-eye"></i>
                          </button>
                          <a href="officers_info.php?id=<?php echo $row['id']; ?>&factory_name=<?php echo urlencode($factory_name); ?>" class="btn btn-warning btn-sm" title="Edit">
                            <i class="fas fa-edit"></i>
                          </a>
                          <a href="?clone_id=<?php echo $row['id']; ?>" class="btn btn-secondary btn-sm" title="Clone" onclick="return confirm('Clone this record?')">
                            <i class="fas fa-copy"></i>
                          </a>
                          <a href="?delete_id=<?php echo $row['id']; ?>" class="btn btn-danger btn-sm" title="Delete" onclick="return confirm('Delete this record?')">
                            <i class="fas fa-trash"></i>
                          </a>
                        </div>
                      </td>
                      <td class="no-print">
                        <button class="btn btn-success btn-sm print-btn w-100" data-id="<?php echo $row['id']; ?>" title="Print this record">
                          <i class="fas fa-print"></i> Print
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>

          </div>
        </div>
      </div>
    <?php 
        endforeach; 
    else:
    ?>
      <div class="alert alert-warning text-center mb-0">No officers found</div>
    <?php endif; ?>
  </div>
</div>

<!-- View Modal -->
<div class="modal fade" id="viewModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Officer Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="viewModalBody">
        <!-- Content loaded via AJAX -->
      </div>
    </div>
  </div>
</div>

<script>
// Print all records
function printAllRecords() {
    window.print();
}

// Print combine records for all months
function printCombineRecords() {
    const monthKeys = <?php echo json_encode(array_keys($monthGroups)); ?>;
    if (monthKeys.length === 0) {
        alert('No records found to print.');
        return;
    }
    const $printBtn = $('.combine-print-btn:not(.month-print-btn):not(.factory-print-btn)');
    $printBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>Loading...');
    processMonthsForPrint(monthKeys, 0, []);
}

function processMonthsForPrint(monthKeys, index, allData) {
    if (index >= monthKeys.length) {
        generateCombinePrintView(allData);
        $('.combine-print-btn:not(.month-print-btn):not(.factory-print-btn)').prop('disabled', false).html('<i class="fas fa-copy"></i> Print All Combine');
        return;
    }
    const monthKey = monthKeys[index];
    const monthName = getMonthName(monthKey);
    $.ajax({
        url: 'get_combine_officer_data.php', type: 'POST',
        data: { month_key: monthKey, action: 'get_combine_data' },
        success: function(response) {
            try {
                if (typeof response !== 'object') response = JSON.parse(response);
                if (response.success) {
                    allData.push({ month_key: monthKey, month_name: monthName, data: response.data, records_count: response.records_count, month: response.month });
                }
            } catch (e) { console.error('Parsing error:', e); }
            processMonthsForPrint(monthKeys, index + 1, allData);
        },
        error: function() { processMonthsForPrint(monthKeys, index + 1, allData); }
    });
}

function getMonthName(monthKey) {
    const [year, month] = monthKey.split('-');
    return new Date(year, month - 1).toLocaleString('en', { month: 'long', year: 'numeric' });
}

 $(document).ready(function() {
    // Individual print buttons
    $(document).on('click', '.print-btn', function(e) {
        e.preventDefault();
        const id = $(this).data('id');
        const $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
        $.ajax({
            url: 'get_record.php', type: 'POST', data: { id: id },
            success: function(response) {
                try {
                    if (typeof response !== 'object') response = JSON.parse(response);
                    if (response.success) generatePrintView(response.data, response.records_count, response.month);
                } catch (e) { console.error(e); }
                $btn.prop('disabled', false).html('<i class="fas fa-print"></i>');
            }
        });
    });
    
    // Month-specific combine print buttons
    $(document).on('click', '.combine-print-btn[data-month-key]', function(e) {
        e.preventDefault();
        const monthKey = $(this).data('month-key');
        const monthName = $(this).data('month-name');
        const $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');
        $.ajax({
            url: 'get_combine_officer_data.php', type: 'POST',
            data: { month_key: monthKey, action: 'get_combine_data' },
            success: function(response) {
                try {
                    if (typeof response !== 'object') response = JSON.parse(response);
                    if (response.success) generateCombinePrintView([{ month_key: monthKey, month_name: monthName, data: response.data, records_count: response.records_count, month: response.month }]);
                } catch (e) { console.error(e); }
                $btn.prop('disabled', false).html('<i class="fas fa-print"></i> Print Combine');
            }
        });
    });
});

// Print View Generators (Reconstructed seamlessly)
function generatePrintViewContent(data, recordsCount = 1, month = '') {
    let printContent = `<style>
        .print-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 12px; }
        .print-table th, .print-table td { border: 1px solid #dee2e6; padding: 4px; text-align: center; word-break: break-word; vertical-align: middle; }
        .print-table th { background-color: #e9ecef; }
        .department-cell { text-align: left; font-weight: bold; background-color: #f8f9fa !important; min-width: 150px; }
        .male-col { background-color: #e3f2fd !important; }
        .female-col { background-color: #fce4ec !important; }
        .grand-total { background-color: #495057 !important; color: white !important; }
    </style><table class="print-table"><thead><tr><th rowspan="2">ক্রম</th><th rowspan="2">বিভাগ</th>`;
    
    const grades = <?php echo json_encode($grades); ?>;
    const sections = <?php echo json_encode($sections); ?>;
    
    grades.forEach(grade => {
        printContent += `<th colspan="3">গ্রেড ${englishToBanglaNumber(grade.replace('g',''))}</th>`;
    });
    printContent += `<th colspan="3">সর্বমোট</th></tr><tr>`;
    grades.forEach(() => printContent += `<th class="male-col">পুরুষ</th><th class="female-col">মহিলা</th><th>মোট</th>`);
    printContent += `<th class="male-col">পুরুষ</th><th class="female-col">মহিলা</th><th>মোট</th></tr></thead><tbody>`;

    let grandMaleTotal = 0, grandFemaleTotal = 0, grandTotal = 0, serialNumber = 1;

    sections.forEach((section, index) => {
        let sectionMaleTotal = 0, sectionFemaleTotal = 0, sectionTotal = 0;
        grades.forEach(grade => {
            const grade_m = data[grade + '_m'] ? (data[grade + '_m'].split(',')[index] || 0) : 0;
            const grade_f = data[grade + '_f'] ? (data[grade + '_f'].split(',')[index] || 0) : 0;
            sectionMaleTotal += parseInt(grade_m);
            sectionFemaleTotal += parseInt(grade_f);
            sectionTotal += parseInt(grade_m) + parseInt(grade_f);
        });
        grandMaleTotal += sectionMaleTotal; grandFemaleTotal += sectionFemaleTotal; grandTotal += sectionTotal;

        printContent += `<tr><td>${englishToBanglaNumber(serialNumber)}</td><td class="department-cell">${section}</td>`;
        grades.forEach(grade => {
            const grade_m = data[grade + '_m'] ? (data[grade + '_m'].split(',')[index] || 0) : 0;
            const grade_f = data[grade + '_f'] ? (data[grade + '_f'].split(',')[index] || 0) : 0;
            printContent += `<td class="male-col">${englishToBanglaNumber(grade_m)}</td><td class="female-col">${englishToBanglaNumber(grade_f)}</td><td>${englishToBanglaNumber(parseInt(grade_m)+parseInt(grade_f))}</td>`;
        });
        printContent += `<td class="male-col">${englishToBanglaNumber(sectionMaleTotal)}</td><td class="female-col">${englishToBanglaNumber(sectionFemaleTotal)}</td><td>${englishToBanglaNumber(sectionTotal)}</td></tr>`;
        serialNumber++;
    });

    printContent += `<tr class="grand-total"><td></td><td><strong>সর্বমোট</strong></td>`;
    grades.forEach(grade => {
        let gMale = data[grade + '_m'] ? data[grade + '_m'].split(',').reduce((a,b) => a+parseInt(b||0),0) : 0;
        let gFemale = data[grade + '_f'] ? data[grade + '_f'].split(',').reduce((a,b) => a+parseInt(b||0),0) : 0;
        printContent += `<td><strong>${englishToBanglaNumber(gMale)}</strong></td><td><strong>${englishToBanglaNumber(gFemale)}</strong></td><td><strong>${englishToBanglaNumber(gMale+gFemale)}</strong></td>`;
    });
    printContent += `<td><strong>${englishToBanglaNumber(grandMaleTotal)}</strong></td><td><strong>${englishToBanglaNumber(grandFemaleTotal)}</strong></td><td><strong>${englishToBanglaNumber(grandTotal)}</strong></td></tr></tbody></table>`;
    return printContent;
}

function generatePrintView(data, recordsCount = 1, month = '') {
    let printContent = `<!DOCTYPE html><html><head><title>Report</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{font-family:'Noto Sans Bengali',sans-serif;margin:20px;}.print-header{text-align:center;margin-bottom:20px;}</style></head><body><div class="container"><div class="print-header"><h3>বাংলাদেশ কেমিক্যাল ইন্ডাস্ট্রিজ কর্পোরেশন</h3><h5>${data.factory_name}</h5><h6>তারিখ: ${convertDateToBangla(data.date)}</h6></div>`;
    printContent += generatePrintViewContent(data, recordsCount, month);
    printContent += `<div class="text-center mt-4"><button class="btn btn-primary no-print" onclick="window.print()">প্রিন্ট করুন</button></div></div></body></html>`;
    const printWindow = window.open('', '_blank', 'width=1200,height=800');
    printWindow.document.write(printContent);
    printWindow.document.close();
    printWindow.focus();
}

function generateCombinePrintView(monthsData) {
    let printContent = `<!DOCTYPE html><html><head><title>Combined Report</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><style>body{font-family:'Noto Sans Bengali',sans-serif;margin:20px;}.print-header{text-align:center;margin-bottom:20px;}.month-section{margin-bottom:30px;}</style></head><body><div class="container"><div class="print-header"><h3>সমন্বিত রিপোর্ট</h3></div>`;
    monthsData.forEach(monthData => {
        if (!monthData.data || monthData.data.length === 0) return;
        const combinedData = { date: monthData.month_name.split("'")[0].trim() + ' 01', factory_name: 'সমস্ত কারখানা' };
        const sections = <?php echo json_encode($sections); ?>;
        const grades = <?php echo json_encode($grades); ?>;
        
        grades.forEach(grade => {
            combinedData[grade + '_m'] = Array(sections.length).fill(0);
            combinedData[grade + '_f'] = Array(sections.length).fill(0);
        });
        monthData.data.forEach(record => {
            grades.forEach(grade => {
                if (record[grade + '_m']) record[grade + '_m'].split(',').forEach((v, i) => combinedData[grade + '_m'][i] += parseInt(v||0));
                if (record[grade + '_f']) record[grade + '_f'].split(',').forEach((v, i) => combinedData[grade + '_f'][i] += parseInt(v||0));
            });
        });
        grades.forEach(grade => {
            combinedData[grade + '_m'] = combinedData[grade + '_m'].join(',');
            combinedData[grade + '_f'] = combinedData[grade + '_f'].join(',');
        });
        
        printContent += `<div class="month-section"><h4>মাস: ${convertToBanglaMonth(monthData.month_name)}</h4>`;
        printContent += generatePrintViewContent(combinedData, monthData.records_count, monthData.month_name);
        printContent += `</div>`;
    });
    printContent += `<div class="text-center mt-4 no-print"><button class="btn btn-primary" onclick="window.print()">প্রিন্ট করুন</button></div></div></body></html>`;
    const printWindow = window.open('', '_blank', 'width=1200,height=800');
    printWindow.document.write(printContent);
    printWindow.document.close();
    printWindow.focus();
}
</script>
</body>
</html>