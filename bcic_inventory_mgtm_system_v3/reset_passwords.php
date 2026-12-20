<?php
// reset_passwords.php - Run once in browser, then delete this file!
require_once 'config/db.php';

$pdo = getMasterPDO();

// Generate a fresh, 100% valid hash using your exact local PHP version
$freshHash = password_hash('123456', PASSWORD_DEFAULT);

$stmt = $pdo->prepare("UPDATE users SET password = ?, status = 1");
$stmt->execute([$freshHash]);

echo "<h3>Success!</h3>";
echo "<p>Updated " . $stmt->rowCount() . " users with a fresh PHP hash for password: <strong>123456</strong></p>";
echo "<p>Generated Hash: <code>$freshHash</code></p>";
echo "<p><a href='login.php'>Click here to go to Login Page</a></p>";