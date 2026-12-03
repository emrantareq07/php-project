<?php
// STEP 2: Login page
require_once __DIR__ . '/includes/auth.php';

if (current_user()) redirect('index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (attempt_login(trim($_POST['username'] ?? ''), $_POST['password'] ?? '')) {
        redirect('index.php');
    }
    $error = 'Invalid username or password.';
}
$flash = flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - <?= e(config('app_name')) ?></title>
<link rel="stylesheet" href="<?= url('assets/style.css') ?>">
</head>
<body class="login-page">
<form method="post" class="login-box">
    <h2><?= e(config('app_name')) ?></h2>
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['msg']) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <label>Username</label>
    <input type="text" name="username" required autofocus>
    <label>Password</label>
    <input type="password" name="password" required>
    <button type="submit">Login</button>
</form>
</body>
</html>
