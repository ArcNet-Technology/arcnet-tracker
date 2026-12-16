<?php
defined('ARC') or exit;

const DENY_HTACCESS = "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n";

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function now(): string { return gmdate('Y-m-d H:i:s'); }

function url(string $p = 'home', array $params = []): string {
    $q = $p === 'home' ? $params : array_merge(['p' => $p], $params);
    return 'index.php' . ($q ? '?' . http_build_query($q) : '');
}

function redirect(string $to): void { header('Location: ' . $to, true, 303); exit; }

function flash(?string $msg = null, string $kind = 'ok') {
    if ($msg !== null) { $_SESSION['flash'][] = [$kind, $msg]; return null; }
    $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_check(): void {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(400);
        if (is_ajax()) json_out(['ok' => false, 'error' => 'Your session expired. Reload the page.'], 400);
        exit('Your session expired or the form was out of date. Go back, reload the page and try again.');
    }
}
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }
function is_ajax(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'; }
function json_out(array $data, int $code = 200): void {
    http_response_code($code); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data); exit;
}

function post(string $k, $default = '') { $v = $_POST[$k] ?? $default; return is_string($v) ? trim($v) : $default; }
function get(string $k, $default = '') { $v = $_GET[$k] ?? $default; return is_string($v) ? trim($v) : $default; }

function client_ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }

// UTC 'Y-m-d H:i:s' -> local display
function when(?string $utc, string $fmt = 'j M Y, H:i'): string {
    if (!$utc) return '';
    try {
        $d = new DateTime($utc, new DateTimeZone('UTC'));
        $d->setTimezone(new DateTimeZone(cfg('timezone')));
        return $d->format($fmt);
    } catch (Exception $e) { return h($utc); }
}
function ago(?string $utc): string {
    if (!$utc) return '';
    $s = time() - strtotime($utc . ' UTC');
    if ($s < 60) return 'just now';
    if ($s < 3600) return floor($s / 60) . ' min ago';
    if ($s < 86400) return floor($s / 3600) . ' h ago';
    if ($s < 86400 * 7) return floor($s / 86400) . ' d ago';
    return when($utc, 'j M Y');
}
function nice_date(?string $ymd): string {
    if (!$ymd) return '';
    $t = strtotime($ymd); return $t ? date('j M Y', $t) : h($ymd);
}
function valid_date(string $s): bool {
    return $s === '' || (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && checkdate((int)substr($s, 5, 2), (int)substr($s, 8, 2), (int)substr($s, 0, 4)));
}

function initials(?string $name): string {
    $name = trim((string)$name); if ($name === '') return '?';
    $parts = preg_split('/\s+/', $name);
    $i = mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '');
    return mb_strtoupper($i);
}
function avatar(?array $u, string $extra = ''): string {
    if (!$u) return '<span class="av av-none ' . h($extra) . '" title="Unassigned">–</span>';
    return '<span class="av av' . ((int)$u['id'] % 8) . ' ' . h($extra) . '" title="' . h($u['name']) . '">' . h(initials($u['name'])) . '</span>';
}

// Small, safe text formatting: everything is escaped first.
// Supports ```code blocks```, `code`, **bold**, "- " lists, links, and issue keys (ARC-12).
function fmt_text(?string $text): string {
    $text = str_replace("\r\n", "\n", (string)$text);
    if (trim($text) === '') return '';
    $blocks = [];
    $text = preg_replace_callback('/```(?:[a-z0-9]*\n)?(.*?)```/s', function ($m) use (&$blocks) {
        $blocks[] = '<pre><code>' . h(rtrim($m[1], "\n")) . '</code></pre>';
        return "\x00B" . (count($blocks) - 1) . "\x00";
    }, $text);
    $out = []; $inList = false;
    foreach (explode("\n", $text) as $line) {
        if (preg_match('/^\s*[-*]\s+(.*)$/', $line, $m)) {
            if (!$inList) { $out[] = '<ul>'; $inList = true; }
            $out[] = '<li>' . fmt_inline($m[1]) . '</li>';
            continue;
        }
        if ($inList) { $out[] = '</ul>'; $inList = false; }
        if (preg_match('/^\x00B(\d+)\x00$/', trim($line), $m)) { $out[] = $blocks[(int)$m[1]]; continue; }
        $out[] = fmt_inline($line) . '<br>';
    }
    if ($inList) $out[] = '</ul>';
    $html = implode("\n", $out);
    $html = preg_replace_callback('/\x00B(\d+)\x00/', fn($m) => $blocks[(int)$m[1]], $html);
    return preg_replace('/(<br>\s*)+$/', '', $html);
}
function fmt_inline(string $s): string {
    $codes = [];
    $s = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) {
        $codes[] = '<code>' . h($m[1]) . '</code>'; return "\x00C" . (count($codes) - 1) . "\x00";
    }, $s);
    $s = h($s);
    $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
    $s = preg_replace_callback('~\bhttps?://[^\s<>"\']+~i', function ($m) use (&$codes) {
        $u = $m[0]; $trail = '';
        while ($u !== '' && strpos('.,;:!?)', substr($u, -1)) !== false) { $trail = substr($u, -1) . $trail; $u = substr($u, 0, -1); }
        $codes[] = '<a href="' . $u . '" target="_blank" rel="noopener noreferrer">' . $u . '</a>';
        return "\x00C" . (count($codes) - 1) . "\x00" . $trail;
    }, $s);
    $s = preg_replace_callback('/(?<![\w\/-])([A-Z][A-Z0-9]{1,9})-(\d{1,7})\b/', function ($m) {
        static $keys = null;
        if ($keys === null) $keys = array_flip(array_column(db_all('SELECT pkey FROM projects'), 'pkey'));
        if (!isset($keys[$m[1]])) return $m[0];
        return '<a class="ikey" href="' . h(url('issue', ['key' => $m[0]])) . '">' . $m[0] . '</a>';
    }, $s);
    return preg_replace_callback('/\x00C(\d+)\x00/', fn($m) => $codes[(int)$m[1]], $s);
}

function csv_cell($v): string {
    $v = (string)$v;
    if ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) $v = "'" . $v;
    return $v;
}

function render(string $__name, array $__vars = []): void {
    extract($__vars, EXTR_SKIP);
    $__view = __DIR__ . '/views/' . $__name . '.php';
    ob_start(); require $__view; $content = ob_get_clean();
    require __DIR__ . '/views/layout.php';
    exit;
}
function render_bare(string $__name, array $__vars = []): void {
    extract($__vars, EXTR_SKIP);
    $bare = true;
    ob_start(); require __DIR__ . '/views/' . $__name . '.php'; $content = ob_get_clean();
    require __DIR__ . '/views/layout.php';
    exit;
}
function not_found(string $what = 'Page'): void {
    http_response_code(404);
    render('message', ['title' => "$what not found", 'message' => "That $what does not exist or was deleted."]);
}
function forbidden(): void {
    http_response_code(403);
    render('message', ['title' => 'Not allowed', 'message' => 'Your role does not allow this. Ask an ArcNet Tracker admin.']);
}

function sel(array $options, $current, bool $withBlank = false, string $blank = '—'): string {
    $o = $withBlank ? '<option value="">' . h($blank) . '</option>' : '';
    foreach ($options as $v => $label) {
        $o .= '<option value="' . h($v) . '"' . ((string)$v === (string)$current ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    return $o;
}
