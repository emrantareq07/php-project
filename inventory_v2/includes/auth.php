<?php
// STEP 2: Session, login and role checks
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// Auto logout after 30 min of inactivity
const SESSION_TIMEOUT = 1800;
if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > SESSION_TIMEOUT) {
    session_unset(); session_destroy(); session_start();
    flash('warning', 'Session expired. Please login again.');
}
$_SESSION['last_activity'] = time();

function current_user(): ?array { return $_SESSION['user'] ?? null; }

function require_login(): void {
    if (!current_user()) redirect('login.php');
}

/** Role hierarchy: higher number = more power */
function role_level(string $role): int {
    return ['store_keeper' => 1, 'store_officer' => 2, 'manager' => 3, 'admin' => 4][$role] ?? 0;
}

function has_role(string $minRole): bool {
    $u = current_user();
    return $u && role_level($u['role']) >= role_level($minRole);
}

function require_role(string $minRole): void {
    require_login();
    if (!has_role($minRole)) {
        http_response_code(403);
        die('<h3>403 - You do not have permission to access this page.</h3>');
    }
}

function attempt_login(string $username, string $password): bool {
    $st = db()->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1');
    $st->execute([$username]);
    $u = $st->fetch();
    if ($u && password_verify($password, $u['password_hash'])) {
        session_regenerate_id(true);
        unset($u['password_hash']);
        $_SESSION['user'] = $u;
        audit('login', 'users', (int)$u['id']);
        return true;
    }
    return false;
}
