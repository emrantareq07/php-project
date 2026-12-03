<?php
// STEP 1: One-time installer. Creates the admin user.
// Run once in browser:  http://localhost/inventory/install.php
// THEN DELETE THIS FILE.
require_once __DIR__ . '/includes/db.php';

$exists = db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($exists > 0) { die('Already installed. Delete install.php for safety.'); }

$hash = password_hash('Admin@123', PASSWORD_DEFAULT);
$st = db()->prepare("INSERT INTO users (name, username, password_hash, role) VALUES (?,?,?,?)");
$st->execute(['System Administrator', 'admin', $hash, 'admin']);

echo '<h3>Installed.</h3><p>Login: <b>admin</b> / <b>Admin@123</b></p>
      <p>Change the password after first login and <b>delete install.php</b>.</p>
      <a href="login.php">Go to login</a>';
