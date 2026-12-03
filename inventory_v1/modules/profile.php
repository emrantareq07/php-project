<?php
// STEP 3: Change my own password
require_once __DIR__ . '/../includes/access.php';
require_login();
$pageTitle = 'My Password';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $old = $_POST['old'] ?? ''; $new = $_POST['new'] ?? ''; $new2 = $_POST['new2'] ?? '';
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([current_user()['id']]);
    if (!password_verify($old, (string)$st->fetchColumn())) $errors[] = 'Current password is wrong.';
    if (strlen($new) < 8) $errors[] = 'New password must be at least 8 characters.';
    if ($new !== $new2) $errors[] = 'New passwords do not match.';
    if (!$errors) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), current_user()['id']]);
        audit('password_change', 'users', (int)current_user()['id']);
        flash('success', 'Password changed.');
        redirect('index.php');
    }
}
require __DIR__ . '/../includes/header.php';
?>
<h2>Change My Password</h2>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<section class="panel" style="max-width:420px">
    <form method="post">
        <?= csrf_field() ?>
        <label>Current Password</label><input type="password" name="old" required>
        <label>New Password (min 8 characters)</label><input type="password" name="new" required>
        <label>Repeat New Password</label><input type="password" name="new2" required>
        <p><button type="submit">Change Password</button></p>
    </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
