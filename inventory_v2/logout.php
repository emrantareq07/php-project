<?php
// STEP 2: Logout
require_once __DIR__ . '/includes/auth.php';
if (current_user()) audit('logout', 'users', (int)current_user()['id']);
session_unset();
session_destroy();
session_start();
flash('success', 'You have been logged out.');
redirect('login.php');
