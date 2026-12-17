<?php
$missing = array_filter(['curl', 'pdo_sqlite', 'pdo_mysql', 'openssl', 'mbstring'], fn($x) => !extension_loaded($x));
if ($missing) {
    http_response_code(500);
    exit('Missing PHP extension(s): ' . implode(', ', $missing) . '. Enable them in php.ini and restart the web server.');
}

require __DIR__ . '/config.php';
require __DIR__ . '/errors.php';
require __DIR__ . '/db_v3.php';
require __DIR__ . '/repo.php';
require __DIR__ . '/unifi.php';
require __DIR__ . '/services.php';
require __DIR__ . '/layout.php';

date_default_timezone_set(APP_TIMEZONE);
ini_set('display_errors', '0');

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
    'path'     => '/',
]);
session_name('unifi_session');
ini_set('session.gc_maxlifetime', '43200');
session_start();
register_shutdown_function(function () { unset($_SESSION['soleexceptionerror']); });

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'");
header('Cache-Control: no-store');

set_exception_handler(function (Throwable $e) {
    error_log((string) $e);
    http_response_code(500);
    echo 'Something went wrong. Please check the PHP error log.';
});

if (DB::conn() === null) {
    http_response_code(500);
    exit('Cannot connect to the user database. Check the settings in app/db_v3.php.');
}
DB::conn()->exec('SET NAMES utf8mb4');

/* ---------- helpers ---------- */

function e($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

function redirect(string $to): never { header("Location: $to"); exit; }

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'][] = [$type, $message];
}

function post(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? $v : $default;
}

function field(string $key, string $label, int $max, bool $required = true): string
{
    $v = post($key);
    if ($required && $v === '') throw new UserError("$label is required.");
    if (mb_strlen($v) > $max)   throw new UserError("$label must be $max characters or fewer.");
    return $v;
}

function int_field(string $key, string $label, int $min = 0, int $max = 1000000): int
{
    $v = filter_var(post($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($v === false) throw new UserError("$label must be a whole number from $min to $max.");
    return $v;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/* ---------- authentication (users live in ddc_inv.inv_users) ---------- */

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $row = db_find('inv_users', (int) $_SESSION['uid']);
        $idle = time() - ($_SESSION['seen'] ?? 0) > IDLE_MINUTES * 60;
        if (!$idle && $row && $row['is_active'] && isset(ROLES[$row['privilege']]) && hash_equals($_SESSION['pwh'] ?? '', hash('sha256', $row['password']))) {
            $user = $row;
            $_SESSION['seen'] = time();
        } else {
            unset($_SESSION['uid'], $_SESSION['pwh']);
        }
    }
    return $user;
}

function can(string $permission): bool
{
    $u = current_user();
    return $u && in_array($u['privilege'], PERMISSIONS[$permission] ?? [], true);
}

function deny(): never
{
    http_response_code(403);
    page_start('Not allowed', '');
    echo '<div class="card empty">Your account does not have access to this.</div>';
    page_end();
    exit;
}

function require_login(?string $permission = null): array
{
    $u = current_user();
    if (!$u) redirect('login.php');
    if ($permission && !can($permission)) deny();
    return $u;
}

function require_permission(string $permission): void
{
    if (!can($permission)) deny();
}

function handle_post(callable $fn, string $back): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    if (!hash_equals(csrf_token(), post('csrf'))) {
        flash('Your session expired. Please try again.', 'error');
        redirect($back);
    }
    try {
        $fn(post('action'));
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'error');
    }
    redirect($back);
}

function full_name(array $u): string
{
    $mi = ($u['middle_name'] ?? '') !== '' ? ' ' . mb_substr($u['middle_name'], 0, 1) . '.' : '';
    return $u['last_name'] . ', ' . $u['first_name'] . $mi;
}

function ago(?string $when): string
{
    if (!$when) return 'never';
    $s = max(0, time() - strtotime($when));
    if ($s < 60) return 'just now';
    if ($s < 3600) return floor($s / 60) . ' min ago';
    if ($s < 86400) return floor($s / 3600) . ' h ago';
    return floor($s / 86400) . ' d ago';
}
