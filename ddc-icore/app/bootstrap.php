<?php
require __DIR__ . '/config.php';
require __DIR__ . '/db_v3.php';
require __DIR__ . '/repo.php';
require __DIR__ . '/services.php';
require __DIR__ . '/ipfilter.php';
require __DIR__ . '/theme.php';
require __DIR__ . '/layout.php';

date_default_timezone_set(APP_TIMEZONE);
ini_set('display_errors', '0');

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
    'path'     => '/',
]);
session_name('inv_session');
ini_set('session.gc_maxlifetime', '43200');   // keep session files for 12 hours
session_start();
// db_v3.php puts exception objects in the session; they are already in the error log.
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
    exit('Cannot connect to the database. Check the settings in app/db_v3.php.');
}
DB::conn()->exec('SET NAMES utf8mb4');   // keeps names such as "Muñoz" intact
db_run('SET time_zone = ?', [date('P')]);

/* ---------- helpers ---------- */

class UserError extends Exception {}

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

/** A required, length-limited text field. */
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

/* ---------- authentication ---------- */

/** Re-read on every request, so disabling an account or resetting its password takes effect at once. */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $row = db_find('inv_users', (int) $_SESSION['uid']);
        $idle = time() - ($_SESSION['seen'] ?? 0) > IDLE_MINUTES * 60;
        if (!$idle && $row && $row['is_active'] && hash_equals($_SESSION['pwh'] ?? '', hash('sha256', $row['password']))) {
            if (connection_authorized($row)) {
                $user = $row;
                $_SESSION['seen'] = time();
            } else {   // the filter was switched on, or this address was removed, while signed in
                unset($_SESSION['uid'], $_SESSION['pwh']);
                flash('Your connection (' . ip_label() . ') is not authorized to use this system. You have been signed out.', 'blocked');
            }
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

/** Runs a POST action with a CSRF check, then redirects so refresh cannot resubmit. */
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

/** "Piece (pc)" -> "pc" */
function unit_abbr(string $unit): string
{
    return preg_match('/\(([^()]*)\)$/u', $unit, $m) ? $m[1] : $unit;
}

function full_name(array $u): string
{
    $mi = $u['middle_name'] !== '' ? ' ' . mb_substr($u['middle_name'], 0, 1) . '.' : '';
    return $u['last_name'] . ', ' . $u['first_name'] . $mi;
}
