<?php
defined('ARC') or exit;

const ROLES = ['viewer' => 'Viewer (read and comment)', 'member' => 'Member (create and edit work)', 'admin' => 'Admin (also users and projects)'];
const ROLE_RANK = ['viewer' => 1, 'member' => 2, 'admin' => 3];
const LOGIN_MAX_FAILS = 5;
const LOGIN_LOCK_MINUTES = 15;

function current_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $u = db_one('SELECT * FROM users WHERE id = ? AND active = 1', [(int)$_SESSION['uid']]);
        if (!$u) unset($_SESSION['uid']);
    }
    return $u;
}
function require_login(): array {
    $u = current_user();
    if (!$u) {
        if (is_ajax()) json_out(['ok' => false, 'error' => 'Signed out. Reload the page.'], 401);
        $back = $_SERVER['REQUEST_URI'] ?? '';
        redirect(url('login', $back && is_string($back) ? ['next' => $back] : []));
    }
    return $u;
}
function can(string $role): bool {
    $u = current_user();
    return $u && (ROLE_RANK[$u['role']] ?? 0) >= ROLE_RANK[$role];
}
function require_role(string $role): array {
    $u = require_login();
    if (!can($role)) { if (is_ajax()) json_out(['ok' => false, 'error' => 'Not allowed for your role.'], 403); forbidden(); }
    return $u;
}

function email_allowed(string $email): bool {
    $domains = cfg('allowed_email_domains');
    if (!$domains) return true;
    $d = strtolower(substr(strrchr($email, '@') ?: '', 1));
    foreach ($domains as $ok) if ($d === strtolower($ok)) return true;
    return false;
}
function validate_new_user(string $name, string $email, ?string $password, ?int $ignoreId = null): array {
    $err = [];
    if ($name === '' || mb_strlen($name) > 120) $err[] = 'Enter a name (up to 120 characters).';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $err[] = 'Enter a valid email address.';
    elseif (!email_allowed($email)) $err[] = 'Only ' . implode(', ', array_map(fn($d) => "@$d", cfg('allowed_email_domains'))) . ' addresses can have accounts.';
    elseif (db_val('SELECT id FROM users WHERE LOWER(email) = ? AND id <> ?', [strtolower($email), $ignoreId ?? 0])) $err[] = 'Someone already has that email.';
    if ($password !== null && (strlen($password) < 10 || strlen($password) > 200)) $err[] = 'Passwords must be at least 10 characters.';
    return $err;
}

function login_locked(): bool {
    $since = gmdate('Y-m-d H:i:s', time() - LOGIN_LOCK_MINUTES * 60);
    db_q('DELETE FROM login_attempts WHERE attempted_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
    return (int)db_val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at >= ?', [client_ip(), $since]) >= LOGIN_MAX_FAILS;
}
function attempt_login(string $email, string $password): ?array {
    $u = db_one('SELECT * FROM users WHERE LOWER(email) = ?', [strtolower($email)]);
    $hash = $u['password_hash'] ?? '$2y$10$IC0lPVTBY65shK1rJxAVBuYTzubGpgOUQzKhzqpU3/UmcWw8Xehdi';
    $ok = password_verify($password, $hash) && $u && (int)$u['active'] === 1;
    if (!$ok) { db_insert('login_attempts', ['ip' => client_ip(), 'attempted_at' => now()]); return null; }
    db_q('DELETE FROM login_attempts WHERE ip = ?', [client_ip()]);
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        db_update('users', (int)$u['id'], ['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
    }
    db_update('users', (int)$u['id'], ['last_login' => now()]);
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$u['id'], 'seen' => time()];
    return $u;
}

function users_list(bool $activeOnly = true): array {
    static $cache = [];
    $k = $activeOnly ? 1 : 0;
    if (!isset($cache[$k])) $cache[$k] = db_all('SELECT id, name, email, role, active FROM users' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY name');
    return $cache[$k];
}
function user_by_id(?int $id): ?array {
    if (!$id) return null;
    static $all = null;
    if ($all === null) { $all = []; foreach (users_list(false) as $u) $all[(int)$u['id']] = $u; }
    return $all[$id] ?? null;
}
function user_options(): array { $o = []; foreach (users_list() as $u) $o[$u['id']] = $u['name']; return $o; }
