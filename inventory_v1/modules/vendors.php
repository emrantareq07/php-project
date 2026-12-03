<?php
// STEP 3: Vendors / suppliers
require_once __DIR__ . '/../includes/access.php';
require_role('store_officer');
$pageTitle = 'Vendors';
$pdo = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id', 0);
    $f = [post('name'), post('contact_person') ?: null, post('phone') ?: null,
          post('email') ?: null, post('address') ?: null, isset($_POST['is_active']) ? 1 : 0];
    if ($f[0] === '') $errors[] = 'Vendor name is required.';
    if ($f[3] && !filter_var($f[3], FILTER_VALIDATE_EMAIL)) $errors[] = 'Email address is not valid.';
    if (!$errors) {
        if ($id) {
            $pdo->prepare('UPDATE vendors SET name=?, contact_person=?, phone=?, email=?, address=?, is_active=? WHERE id=?')
                ->execute([...$f, $id]);
            audit('update', 'vendors', $id, $f[0]);
        } else {
            $pdo->prepare('INSERT INTO vendors (name, contact_person, phone, email, address, is_active) VALUES (?,?,?,?,?,?)')
                ->execute($f);
            audit('create', 'vendors', (int)$pdo->lastInsertId(), $f[0]);
        }
        flash('success', 'Vendor saved.');
        redirect('modules/vendors.php');
    }
}

$edit = null;
if (isset($_GET['edit']) || isset($_GET['new'])) {
    $edit = ['id'=>0,'name'=>'','contact_person'=>'','phone'=>'','email'=>'','address'=>'','is_active'=>1];
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM vendors WHERE id = ?');
        $st->execute([(int)$_GET['edit']]);
        $edit = $st->fetch() ?: $edit;
    }
    if ($errors) $edit = array_merge($edit, $_POST, ['is_active' => isset($_POST['is_active']) ? 1 : 0]);
}

$q = trim($_GET['q'] ?? '');
$st = $pdo->prepare('SELECT * FROM vendors WHERE name LIKE ? OR phone LIKE ? ORDER BY name');
$st->execute(["%$q%", "%$q%"]);
$rows = $st->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Vendors</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>

<?php if ($edit): ?>
<section class="panel">
    <h3><?= $edit['id'] ? 'Edit Vendor' : 'Add Vendor' ?></h3>
    <form method="post" class="formgrid">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <div><label>Name *</label><input type="text" name="name" required value="<?= e($edit['name']) ?>"></div>
        <div><label>Contact Person</label><input type="text" name="contact_person" value="<?= e($edit['contact_person']) ?>"></div>
        <div><label>Phone</label><input type="text" name="phone" value="<?= e($edit['phone']) ?>"></div>
        <div><label>Email</label><input type="text" name="email" value="<?= e($edit['email']) ?>"></div>
        <div class="full"><label>Address</label><input type="text" name="address" value="<?= e($edit['address']) ?>"></div>
        <div><label><input type="checkbox" name="is_active" value="1"<?= chk($edit['is_active']) ?>> Active</label></div>
        <div class="full"><button type="submit">Save</button> <a class="btn secondary" href="vendors.php">Cancel</a></div>
    </form>
</section>
<?php endif; ?>

<section class="panel">
    <form method="get" class="inline">
        <input type="text" name="q" placeholder="Search name / phone" value="<?= e($q) ?>">
        <button>Search</button> <a class="btn" href="?new=1">+ Add Vendor</a>
    </form>
    <table>
        <thead><tr><th>Name</th><th>Contact</th><th>Phone</th><th>Email</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= e($r['name']) ?></td><td><?= e($r['contact_person']) ?></td><td><?= e($r['phone']) ?></td>
                <td><?= e($r['email']) ?></td>
                <td><?= $r['is_active'] ? 'Active' : '<span class="muted">Inactive</span>' ?></td>
                <td><a href="?edit=<?= (int)$r['id'] ?>">Edit</a></td></tr>
        <?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted">No vendors found.</td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
