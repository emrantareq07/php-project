<?php
// vendors.php
require_once 'config/db.php';
$pdo = getFactoryPDO();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("INSERT INTO vendors (vendor_name, address, phone_no, email, bin_number) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            trim($_POST['vendor_name']),
            trim($_POST['address']),
            trim($_POST['phone_no']),
            trim($_POST['email'] ?? ''),
            trim($_POST['bin_number'] ?? '')
        ]);
        $vendorId = $pdo->lastInsertId();

        if (!empty($_POST['person_name'])) {
            $cStmt = $pdo->prepare("INSERT INTO vendor_contacts (vendor_id, person_name, designation, phone_no, email) VALUES (?, ?, ?, ?, ?)");
            $cStmt->execute([
                $vendorId,
                trim($_POST['person_name']),
                trim($_POST['designation']),
                trim($_POST['contact_phone'] ?? ''),
                trim($_POST['contact_email'] ?? '')
            ]);
        }
        $pdo->commit();
        $msg = "Vendor & Contact Person saved.";
    } catch (Exception $e) {
        $pdo->rollBack();
        $msg = "Error: " . $e->getMessage();
    }
}

$vendors = $pdo->query("
    SELECT v.*, vc.person_name, vc.designation, vc.phone_no AS contact_phone
    FROM vendors v
    LEFT JOIN vendor_contacts vc ON v.id = vc.vendor_id
    ORDER BY v.id DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head><title>Vendor Management</title></head>
<body style="font-family:Arial,sans-serif; margin:20px;">
<?php include 'includes/navbar.php'; ?>

<h2>Vendor &amp; Supplier Directory</h2>
<?php if ($msg): ?><p style="color:green; font-weight:bold;"><?= htmlspecialchars($msg) ?></p><?php endif; ?>

<form method="POST" style="border:1px solid #ccc; padding:15px; background:#f9f9f9; margin-bottom:20px;">
    <h3>Creating New Vendor</h3>
    Name*: <input type="text" name="vendor_name" required>
    Address*: <input type="text" name="address" size="35" required>
    Phone Number*: <input type="text" name="phone_no" required><br><br>
    Email Address: <input type="email" name="email">
    BIN Number: <input type="text" name="bin_number"><br><br>

    <h4>For Contact Person:</h4>
    Person's Name*: <input type="text" name="person_name" required>
    Designation*: <input type="text" name="designation" required>
    Phone Number (Optional): <input type="text" name="contact_phone">
    Email Address: <input type="email" name="contact_email"><br><br>
    <button type="submit">Save Vendor</button>
</form>

<table border="1" cellpadding="6" cellspacing="0" width="100%">
    <tr style="background:#eee;"><th>Name</th><th>Address</th><th>BIN Number</th><th>Person's Name</th><th>Designation</th><th>Manage</th></tr>
    <?php foreach ($vendors as $v): ?>
    <tr>
        <td><strong><?= htmlspecialchars($v['vendor_name']) ?></strong></td>
        <td><?= htmlspecialchars($v['address']) ?></td>
        <td><?= htmlspecialchars($v['bin_number'] ?: '-') ?></td>
        <td><?= htmlspecialchars($v['person_name'] ?: '-') ?></td>
        <td><?= htmlspecialchars($v['designation'] ?: '-') ?></td>
        <td><?= $v['status'] ? 'Active' : 'Inactive' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
</body>
</html>