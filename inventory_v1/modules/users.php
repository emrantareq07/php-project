<?php
// STEP 3: User management (admin only)
require_once __DIR__ . '/../includes/access.php';
require_role('admin');
$pageTitle = 'Users';
$pdo = db();
$errors = [];
$me = current_user();

$roles = ['store_keeper'=>'Store Keeper', 'store_officer'=>'Store Officer', 'manager'=>'Manager', 'admin'=>'Admin'];
$factories = $pdo->query('SELECT * FROM factories ORDER BY code')->fetchAll();
$stores = $pdo->query('SELECT s.id, s.code, s.name, f.code AS fc FROM stores s JOIN factories f ON f.id=s.factory_id ORDER BY f.code, s.code')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('id', 0);
    $name = post('name'); $username = post('username'); $pass = $_POST['password'] ?? '';
    $role = post('role'); $factoryId = (int)post('factory_id', 0) ?: null; $storeId = (int)post('store_id', 0) ?: null;
    $active = isset($_POST['is_active']) ? 1 : 0;

    if ($name === '' || $username === '' || !isset($roles[$role])) $errors[] = 'Name, username and role are required.';
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) $errors[] = 'Username: 3-50 letters, numbers, dot, dash or underscore.';
    if (!$id && strlen($pass) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($id && $pass !== '' && strlen($pass) < 8) $errors[] = 'New password must be at least 8 characters.';
    if ($id === (int)$me['id'] && (!$active || $role !== 'admin')) $errors[] = 'You cannot deactivate or demote your own account.';
    if ($role === 'store_keeper' && !$storeId) $errors[] = 'A store keeper must be assigned to a store.';

    if (!$errors) {
        try {
            if ($id) {
                $pdo->prepare('UPDATE users SET name=?, username=?, role=?, factory_id=?, store_id=?, is_active=? WHERE id=?')
                    ->execute([$name, $username, $role, $factoryId, $storeId, $active, $id]);
                if ($pass !== '') {
                    $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                }
                audit('update', 'users', $id, "$username ($role)");
            } else {
                $pdo->prepare('INSERT INTO users (name, username, password_hash, role, factory_id, store_id, is_active) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$name, $username, password_hash($pass, PASSWORD_DEFAULT), $role, $factoryId, $storeId, $active]);
                audit('create', 'users', (int)$pdo->lastInsertId(), "$username ($role)");
            }
            flash('success', 'User saved.');
            redirect('modules/users.php');
        } catch (PDOException $ex) {
            $errors[] = ($ex->errorInfo[1] ?? 0) == 1062 ? 'This username is already taken.' : 'Database error: ' . $ex->getMessage();
        }
    }
}

$edit = null;
if (isset($_GET['edit']) || isset($_GET['new'])) {
    $edit = ['id'=>0,'name'=>'','username'=>'','role'=>'store_keeper','factory_id'=>'','store_id'=>'','is_active'=>1];
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([(int)$_GET['edit']]);
        $edit = $st->fetch() ?: $edit;
    }
    if ($errors) $edit = array_merge($edit, $_POST, ['is_active' => isset($_POST['is_active']) ? 1 : 0]);
}
$rows = $pdo->query('SELECT u.*, f.code AS factory, s.code AS store FROM users u
                     LEFT JOIN factories f ON f.id=u.factory_id LEFT JOIN stores s ON s.id=u.store_id
                     ORDER BY u.username')->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<h2>Users</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>

<?php if ($edit): ?>
<section class="panel">
    <h3><?= $edit['id'] ? 'Edit User' : 'Add User' ?></h3>
    <form method="post" class="formgrid" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <div><label>Full Name *</label><input type="text" name="name" required value="<?= e($edit['name']) ?>"></div>
        <div><label>Username *</label><input type="text" name="username" required value="<?= e($edit['username']) ?>"></div>
        <div><label>Password <?= $edit['id'] ? '(leave blank to keep)' : '*' ?></label><input type="password" name="password" autocomplete="new-password"></div>
        <div><label>Role *</label>
            <select name="role"><?php foreach ($roles as $k => $l): ?><option value="<?= e($k) ?>"<?= sel($edit['role'], $k) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div><label>Factory (blank = all)</label>
            <select name="factory_id"><option value="">-- all --</option>
            <?php foreach ($factories as $f): ?><option value="<?= (int)$f['id'] ?>"<?= sel($edit['factory_id'], $f['id']) ?>><?= e($f['code']) ?></option><?php endforeach; ?></select></div>
        <div><label>Assigned Store (required for Store Keeper)</label>
            <select name="store_id"><option value="">-- none --</option>
            <?php foreach ($stores as $s): ?><option value="<?= (int)$s['id'] ?>"<?= sel($edit['store_id'], $s['id']) ?>><?= e($s['fc'] . ' / ' . $s['code'] . ' - ' . $s['name']) ?></option><?php endforeach; ?></select></div>
        <div><label><input type="checkbox" name="is_active" value="1"<?= chk($edit['is_active']) ?>> Active</label></div>
        <div class="full"><button type="submit">Save User</button> <a class="btn secondary" href="users.php">Cancel</a></div>
    </form>
</section>
<?php endif; ?>

<section class="panel">
    <p><a class="btn" href="?new=1">+ Add User</a></p>
    <table>
        <thead><tr><th>Username</th><th>Name</th><th>Role</th><th>Factory</th><th>Store</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr><td><?= e($r['username']) ?></td><td><?= e($r['name']) ?></td>
                <td><?= e($roles[$r['role']] ?? $r['role']) ?></td><td><?= e($r['factory'] ?: 'All') ?></td><td><?= e($r['store'] ?: '-') ?></td>
                <td><?= $r['is_active'] ? 'Active' : '<span class="muted">Inactive</span>' ?></td>
                <td><a href="?edit=<?= (int)$r['id'] ?>">Edit</a></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
