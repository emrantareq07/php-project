<?php
// STEP 2: Helper functions

function e($v): string {                    // HTML-escape (prevents XSS)
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string {
    return rtrim(config('base_url'), '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): void {
    header('Location: ' . url($path));
    exit;
}

function flash(?string $type = null, ?string $msg = null) {
    if ($type !== null) { $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; return; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        die('Invalid CSRF token. Please go back and retry.');
    }
}

function audit(string $action, ?string $table = null, ?int $recordId = null, ?string $details = null): void {
    $st = db()->prepare('INSERT INTO audit_logs (user_id, action, table_name, record_id, details, ip_address)
                         VALUES (?,?,?,?,?,?)');
    $st->execute([$_SESSION['user']['id'] ?? null, $action, $table, $recordId, $details,
                  $_SERVER['REMOTE_ADDR'] ?? null]);
}

function fmt_qty($n, int $dec = 3): string {
    $s = number_format((float)$n, $dec);
    return strpos($s, '.') !== false ? rtrim(rtrim($s, '0'), '.') : $s;
}
