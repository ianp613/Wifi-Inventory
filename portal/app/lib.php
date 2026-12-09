<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('DATA_DIR', getenv('PORTAL_DATA_DIR') ?: APP_ROOT . '/data');
define('PUBLIC_DIR', APP_ROOT . '/public');
define('UPLOAD_DIR', PUBLIC_DIR . '/uploads');
define('DB_PATH', DATA_DIR . '/portal.sqlite');
define('DEFAULT_ADMIN_USER', 'Administrator');
define('DEFAULT_ADMIN_PASS', 'CmoS23826867');
define('INSECURE_ADMIN_PASS', 'admin123'); // old built-in default: warn if still in use

date_default_timezone_set(getenv('PORTAL_TZ') ?: 'Asia/Manila');
require_once __DIR__ . '/Unifi.php';

/* ====================================================================== database */

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    if (!is_dir(DATA_DIR . '/cache')) {
        mkdir(DATA_DIR . '/cache', 0775, true);
    }
    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout=8000; PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL;');
    $ver = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($ver < 1) {
        migrate($pdo);
    }
    if ($ver < 2) {
        migrate_v2($pdo);
    }
    if ($ver < 3) {
        migrate_v3($pdo);
    }
    return $pdo;
}

function migrate(PDO $pdo): void
{
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS networks(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL, site_id TEXT NOT NULL, host TEXT NOT NULL,
        port INTEGER NOT NULL DEFAULT 8443, username TEXT NOT NULL, password TEXT NOT NULL,
        scheme TEXT NOT NULL DEFAULT 'https', enabled INTEGER NOT NULL DEFAULT 1,
        created_at INTEGER NOT NULL
    );
    CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT);
    CREATE TABLE IF NOT EXISTS vouchers(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE, name TEXT NOT NULL,
        type TEXT NOT NULL CHECK(type IN ('single','multiple','unlimited')),
        max_uses INTEGER, duration_minutes INTEGER NOT NULL, network_id INTEGER,
        created_at INTEGER NOT NULL
    );
    CREATE INDEX IF NOT EXISTS idx_vouchers_name ON vouchers(name);
    CREATE TABLE IF NOT EXISTS sessions(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        voucher_id INTEGER, voucher_code TEXT, voucher_name TEXT,
        network_id INTEGER, mac TEXT NOT NULL, ip TEXT, hostname TEXT, ssid TEXT, ap_mac TEXT,
        started_at INTEGER NOT NULL, expires_at INTEGER NOT NULL,
        status TEXT NOT NULL DEFAULT 'active',   -- active | expired | revoked
        ended_at INTEGER, ended_reason TEXT,
        cooldown_reset INTEGER NOT NULL DEFAULT 0, last_seen INTEGER
    );
    CREATE INDEX IF NOT EXISTS idx_sessions_mac ON sessions(mac);
    CREATE INDEX IF NOT EXISTS idx_sessions_voucher ON sessions(voucher_id);
    CREATE INDEX IF NOT EXISTS idx_sessions_status ON sessions(status, expires_at);
    CREATE TABLE IF NOT EXISTS attempts(k TEXT NOT NULL, ts INTEGER NOT NULL, ok INTEGER NOT NULL DEFAULT 0);
    CREATE INDEX IF NOT EXISTS idx_attempts ON attempts(k, ts);
    CREATE TABLE IF NOT EXISTS activity(
        id INTEGER PRIMARY KEY AUTOINCREMENT, ts INTEGER NOT NULL,
        network_id INTEGER, mac TEXT, action TEXT NOT NULL, detail TEXT
    );
    CREATE TABLE IF NOT EXISTS admins(
        id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL
    );
    ");

    $pdo->prepare("INSERT OR IGNORE INTO settings(k,v) VALUES('app_secret',?)")->execute([bin2hex(random_bytes(32))]);
    $pdo->prepare('INSERT OR IGNORE INTO admins(username,password_hash) VALUES(?,?)')
        ->execute([DEFAULT_ADMIN_USER, password_hash(DEFAULT_ADMIN_PASS, PASSWORD_DEFAULT)]);

    if ((int)$pdo->query('SELECT COUNT(*) FROM networks')->fetchColumn() === 0) {
        $file = APP_ROOT . '/app/config/controllers.json';
        $j = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        $ins = $pdo->prepare('INSERT INTO networks(name,site_id,host,port,username,password,scheme,enabled,created_at) VALUES(?,?,?,?,?,?,?,1,?)');
        foreach (($j['unifi'] ?? []) as $n) {
            $ins->execute([$n['name'], $n['site_id'], $n['host'], (int)($n['port'] ?? 8443),
                $n['username'], $n['password'], $n['scheme'] ?? 'https', time()]);
        }
    }
    $pdo->exec('PRAGMA user_version=1');
}

/** v2: traffic history + security log (only creates new tables, safe on existing databases) */
function migrate_v2(PDO $pdo): void
{
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS traffic_samples(
        id INTEGER PRIMARY KEY AUTOINCREMENT, ts INTEGER NOT NULL, network_id INTEGER NOT NULL,
        clients INTEGER NOT NULL DEFAULT 0, guests INTEGER NOT NULL DEFAULT 0, aps INTEGER NOT NULL DEFAULT 0,
        rx INTEGER NOT NULL DEFAULT 0, tx INTEGER NOT NULL DEFAULT 0
    );
    CREATE INDEX IF NOT EXISTS idx_traffic_net_ts ON traffic_samples(network_id, ts);
    CREATE TABLE IF NOT EXISTS client_usage(
        day TEXT NOT NULL, network_id INTEGER NOT NULL, mac TEXT NOT NULL, name TEXT, ssid TEXT,
        rx INTEGER NOT NULL DEFAULT 0, tx INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY(day, network_id, mac)
    );
    CREATE TABLE IF NOT EXISTS client_last(
        network_id INTEGER NOT NULL, mac TEXT NOT NULL, rx INTEGER NOT NULL, tx INTEGER NOT NULL, ts INTEGER NOT NULL,
        PRIMARY KEY(network_id, mac)
    );
    CREATE TABLE IF NOT EXISTS security_events(
        id INTEGER PRIMARY KEY AUTOINCREMENT, ts INTEGER NOT NULL, type TEXT NOT NULL,
        mac TEXT, ip TEXT, network_id INTEGER, detail TEXT
    );
    CREATE INDEX IF NOT EXISTS idx_sec_ts ON security_events(ts);
    CREATE INDEX IF NOT EXISTS idx_sec_type ON security_events(type, ts);
    ");
    $pdo->exec('PRAGMA user_version=2');
}

/** v3: last known state of every access point / controller (for up-down alerts) */
function migrate_v3(PDO $pdo): void
{
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS ap_state(
        network_id INTEGER NOT NULL, mac TEXT NOT NULL, name TEXT, state INTEGER NOT NULL, since INTEGER NOT NULL, seen INTEGER NOT NULL,
        PRIMARY KEY(network_id, mac)
    );
    ");
    $pdo->exec('PRAGMA user_version=3');
}

function q(string $sql, array $p = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st;
}
function one(string $sql, array $p = []): ?array
{
    $r = q($sql, $p)->fetch();
    return $r === false ? null : $r;
}
function all(string $sql, array $p = []): array
{
    return q($sql, $p)->fetchAll();
}
function val(string $sql, array $p = [])
{
    return q($sql, $p)->fetchColumn();
}

/* ====================================================================== settings */

/** key => [default, type, arg]  (types: str,text,color,int,bool,enum,url,file) */
function setting_schema(): array
{
    return [
        // ---- captive portal look & feel
        'portal_page_title'       => ['Free WiFi', 'str', 120],
        'portal_title'            => ['DDC Free Wifi 🛜', 'str', 160],
        'portal_subtitle'         => ['', 'str', 300],
        'portal_logo'             => ['', 'file', 0],
        'portal_logo_size'        => [150, 'int', [24, 300]],
        'portal_bg_type'          => ['color', 'enum', ['color', 'gradient', 'image']],
        'portal_bg_color'         => ['#8fb8c1', 'color', 0],
        'portal_bg_color2'        => ['#0ea5e9', 'color', 0],
        'portal_bg_image'         => ['', 'file', 0],
        'portal_bg_overlay'       => [30, 'int', [0, 90]],
        'portal_card_bg'          => ['#ffffff', 'color', 0],
        'portal_card_opacity'     => [0, 'int', [0, 100]],
        'portal_text_color'       => ['#111827', 'color', 0],
        'portal_muted_color'      => ['#6b7280', 'color', 0],
        'portal_primary_color'    => ['#157482', 'color', 0],
        'portal_button_text_color' => ['#ffffff', 'color', 0],
        'portal_radius'           => [16, 'int', [0, 40]],
        'portal_font'             => ['system', 'enum', ['system', 'serif', 'rounded', 'mono']],
        'portal_input_label'      => ['Enter Access Code', 'str', 60],
        'portal_button_text'      => ['Get Wifi Access', 'str', 40],
        'portal_terms'            => ['', 'text', 1000],
        'portal_footer'           => ['Powered By: DDC Wifi Team', 'str', 300],
        'portal_footer_color'     => ['#5f6b73', 'color', 0],
        'portal_success_title'    => ["You're connected!", 'str', 120],
        'portal_success_message'  => ['Enjoy your WiFi. Your time ends in {time}.', 'str', 300],
        'portal_cooldown_title'   => ['Please wait', 'str', 120],
        'portal_cooldown_message' => ['Your free time has been used up. You can enter a new voucher in {time}.', 'str', 300],
        'portal_redirect_mode'    => ['original', 'enum', ['original', 'custom', 'none']],
        'portal_redirect_url'     => ['', 'url', 0],
        'portal_custom_css'       => ['', 'text', 4000],
        // ---- user rules
        'cooldown_minutes'        => [30, 'int', [0, 525600]],
        'max_attempts'            => [5, 'int', [0, 100]],
        'lockout_minutes'         => [5, 'int', [1, 1440]],
        'traffic_swap_direction'  => [0, 'bool', 0],
    ];
}

function cast_setting($v, string $type)
{
    return match ($type) {
        'int', 'bool' => (int)$v,
        default => (string)$v,
    };
}

function settings(bool $fresh = false): array
{
    static $cache = null;
    if ($cache === null || $fresh) {
        $rows = db()->query('SELECT k,v FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
        $cache = [];
        foreach (setting_schema() as $k => [$def, $type]) {
            $cache[$k] = array_key_exists($k, $rows) ? cast_setting($rows[$k], $type) : $def;
        }
    }
    return $cache;
}

function clean_setting(string $k, $v)
{
    $schema = setting_schema();
    [$def, $type, $arg] = $schema[$k];
    switch ($type) {
        case 'str':
        case 'text':
            return mb_substr(trim((string)$v), 0, (int)$arg);
        case 'color':
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string)$v)) {
                throw new InvalidArgumentException("Invalid color for $k");
            }
            return strtolower((string)$v);
        case 'int':
            return max($arg[0], min($arg[1], (int)$v));
        case 'bool':
            return filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        case 'enum':
            if (!in_array($v, $arg, true)) {
                throw new InvalidArgumentException("Invalid value for $k");
            }
            return $v;
        case 'url':
            $v = trim((string)$v);
            if ($v !== '' && (!filter_var($v, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $v))) {
                throw new InvalidArgumentException('Redirect URL must start with http:// or https://');
            }
            return $v;
        case 'file':
            $v = (string)$v;
            if ($v !== '' && (!preg_match('/^[a-f0-9]{16,}\.(png|jpe?g|gif|webp)$/', $v) || !is_file(UPLOAD_DIR . '/' . $v))) {
                throw new InvalidArgumentException("Unknown uploaded file for $k");
            }
            return $v;
    }
    throw new InvalidArgumentException("Unsupported setting $k");
}

function save_settings(array $kv): void
{
    $schema = setting_schema();
    $st = db()->prepare('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v');
    db()->exec('BEGIN');
    try {
        foreach ($kv as $k => $v) {
            if (isset($schema[$k])) {
                $st->execute([$k, (string)clean_setting($k, $v)]);
            }
        }
        db()->exec('COMMIT');
    } catch (Throwable $e) {
        db()->exec('ROLLBACK');
        throw $e;
    }
    settings(true);
}

/* ====================================================================== small helpers */

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_out($data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function normalize_mac(string $m): string
{
    $m = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $m));
    return strlen($m) === 12 ? implode(':', str_split($m, 2)) : '';
}
function normalize_code(string $c): string
{
    return preg_replace('/\D/', '', $c);
}
function format_code(string $c): string
{
    return ctype_digit($c) ? $c : implode('-', str_split($c, 4));
}
function gen_code(): string
{
    return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}
function client_ip(): string
{
    // Behind a reverse proxy / tunnel every request comes from the proxy's IP. Set PORTAL_TRUST_PROXY=1 to use
    // the forwarded header instead (only do this when the proxy is the only way to reach the server).
    if (getenv('PORTAL_TRUST_PROXY')) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
            if (!empty($_SERVER[$h])) {
                $ip = trim(explode(',', (string)$_SERVER[$h])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
    }
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

function fmt_duration(int $sec): string
{
    $sec = max(0, $sec);
    $d = intdiv($sec, 86400);
    $h = intdiv($sec % 86400, 3600);
    $m = intdiv($sec % 3600, 60);
    $s = $sec % 60;
    if ($d) return "{$d}d {$h}h";
    if ($h) return "{$h}h {$m}m";
    if ($m) return $m . 'm' . ($sec < 600 ? " {$s}s" : '');
    return "{$s}s";
}

function log_error(string $msg): void
{
    $f = DATA_DIR . '/error.log';
    if (is_file($f) && filesize($f) > 1048576) {
        @rename($f, $f . '.1');
    }
    @file_put_contents($f, date('c') . "\t" . $msg . "\n", FILE_APPEND | LOCK_EX);
}

function log_security(string $type, ?string $mac = null, ?int $networkId = null, string $detail = '', ?string $ip = null): void
{
    q('INSERT INTO security_events(ts,type,mac,ip,network_id,detail) VALUES(?,?,?,?,?,?)',
        [time(), $type, $mac, $ip ?? client_ip(), $networkId, mb_substr($detail, 0, 200)]);
}

function log_activity(?int $networkId, ?string $mac, string $action, string $detail = ''): void
{
    q('INSERT INTO activity(ts,network_id,mac,action,detail) VALUES(?,?,?,?,?)', [time(), $networkId, $mac, $action, $detail]);
    // Keep a permanent copy for the Security event log (the dashboard activity list can be cleared).
    if ($action !== 'voucher_rejected') { // wrong codes are already logged as security events
        $who = isset($_SESSION['admin_user']) ? 'by ' . $_SESSION['admin_user'] . ': ' : '';
        log_security($action, $mac, $networkId, $who . $detail);
    }
}

/* ====================================================================== networks */

function networks(bool $onlyEnabled = false): array
{
    return all('SELECT * FROM networks' . ($onlyEnabled ? ' WHERE enabled=1' : '') . ' ORDER BY name COLLATE NOCASE');
}
function network_by_id(int $id): ?array
{
    return one('SELECT * FROM networks WHERE id=?', [$id]);
}
function network_by_site(string $site): ?array
{
    return one('SELECT * FROM networks WHERE site_id=? AND enabled=1 ORDER BY id LIMIT 1', [$site]);
}
function network_public(array $n): array
{
    unset($n['password']);
    return $n;
}
function unifi_for(array $net): Unifi
{
    return new Unifi($net);
}

/* ====================================================================== sessions / cooldown */

function cooldown_seconds(): int
{
    return settings()['cooldown_minutes'] * 60;
}

/**
 * State of a device: free | active | cooldown.
 * The clock of a session is wall-clock time: it runs whether or not the device is connected.
 */
function mac_state(string $mac): array
{
    $now = time();
    $s = one('SELECT * FROM sessions WHERE mac=? ORDER BY id DESC LIMIT 1', [$mac]);
    if (!$s) {
        return ['state' => 'free'];
    }
    if ($s['status'] === 'active') {
        if ((int)$s['expires_at'] > $now) {
            return ['state' => 'active', 'session' => $s, 'remaining' => (int)$s['expires_at'] - $now];
        }
        q("UPDATE sessions SET status='expired', ended_at=expires_at, ended_reason='time' WHERE id=?", [$s['id']]);
        $s['status'] = 'expired';
        $s['ended_at'] = $s['expires_at'];
    }
    $endedAt = (int)($s['ended_at'] ?: $s['expires_at']);
    $cd = cooldown_seconds();
    if (!(int)$s['cooldown_reset'] && $cd > 0 && $now < $endedAt + $cd) {
        return ['state' => 'cooldown', 'session' => $s, 'cooldown_until' => $endedAt + $cd, 'remaining' => $endedAt + $cd - $now];
    }
    return ['state' => 'free', 'last' => $s];
}

function expire_sessions(): int
{
    return q("UPDATE sessions SET status='expired', ended_at=expires_at, ended_reason='time' WHERE status='active' AND expires_at<=?", [time()])->rowCount();
}

/* ====================================================================== vouchers */

function voucher_rows(array $f = []): array
{
    $now = time();
    $rows = all("SELECT v.*, n.name AS network_name,
        (SELECT COUNT(*) FROM sessions s WHERE s.voucher_id=v.id) AS uses,
        (SELECT COUNT(*) FROM sessions s WHERE s.voucher_id=v.id AND s.status='active' AND s.expires_at>?) AS active_uses
        FROM vouchers v LEFT JOIN networks n ON n.id=v.network_id ORDER BY v.id DESC", [$now]);
    $out = [];
    $qs = strtoupper(trim((string)($f['q'] ?? '')));
    $qn = normalize_code($qs);
    foreach ($rows as $r) {
        $r['status'] = voucher_status($r);
        if (!empty($f['status']) && $r['status'] !== $f['status']) continue;
        if (!empty($f['type']) && $r['type'] !== $f['type']) continue;
        if (isset($f['name']) && $f['name'] !== '' && $r['name'] !== $f['name']) continue;
        if ($qs !== '' && stripos($r['name'], $qs) === false && ($qn === '' || strpos($r['code'], $qn) === false)) continue;
        $r['code_fmt'] = format_code($r['code']);
        $out[] = $r;
    }
    return $out;
}

function voucher_status(array $v): string
{
    $uses = (int)$v['uses'];
    if ((int)$v['active_uses'] > 0) return 'in_use';
    if ($uses === 0) return 'unused';
    $exhausted = $v['type'] === 'single' ? $uses >= 1 : ($v['type'] === 'multiple' ? $uses >= (int)$v['max_uses'] : false);
    return $exhausted ? 'used' : 'partial';
}

/* ====================================================================== signed tokens (portal context) */

function app_secret(): string
{
    static $s = null;
    return $s ??= (string)val("SELECT v FROM settings WHERE k='app_secret'");
}
function b64u_enc(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}
function b64u_dec(string $s): string
{
    return (string)base64_decode(strtr($s, '-_', '+/'));
}
function sign(string $payload): string
{
    return b64u_enc(hash_hmac('sha256', $payload, app_secret(), true));
}
function make_ctx(array $d): string
{
    $p = b64u_enc(json_encode($d));
    return $p . '.' . sign($p);
}
function read_ctx(string $t, int $maxAge = 21600): ?array
{
    $parts = explode('.', $t);
    if (count($parts) !== 2 || !hash_equals(sign($parts[0]), $parts[1])) return null;
    $d = json_decode(b64u_dec($parts[0]), true);
    if (!is_array($d) || empty($d['m']) || empty($d['s']) || time() - (int)($d['t'] ?? 0) > $maxAge) return null;
    return $d;
}

/* ====================================================================== brute-force protection */

function attempt_keys(string $mac): array
{
    return [$mac, 'ip:' . client_ip()];
}
function lockout_remaining(array $keys): int
{
    $s = settings();
    if ($s['max_attempts'] <= 0) return 0;
    $win = $s['lockout_minutes'] * 60;
    $worst = 0;
    foreach ($keys as $k) {
        $r = one('SELECT COUNT(*) c, MAX(ts) m FROM attempts WHERE k=? AND ok=0 AND ts>?', [$k, time() - $win]);
        if ((int)$r['c'] >= $s['max_attempts']) {
            $worst = max($worst, (int)$r['m'] + $win - time());
        }
    }
    return $worst;
}
function record_attempt(array $keys, bool $ok): void
{
    foreach ($keys as $k) {
        if ($ok) {
            q('DELETE FROM attempts WHERE k=?', [$k]);
        } else {
            q('INSERT INTO attempts(k,ts,ok) VALUES(?,?,0)', [$k, time()]);
        }
    }
}

/* ====================================================================== portal flow */

function fail(string $msg, string $code = 'invalid'): array
{
    return ['ok' => false, 'error' => $msg, 'code' => $code];
}

/** Validates a voucher and creates the session row atomically. Does not talk to UniFi. */
function redeem_voucher(array $net, array $ctx, string $rawCode): array
{
    $code = normalize_code($rawCode);
    if (strlen($code) !== 6) {
        return fail('Please enter the 6-digit voucher code.');
    }
    $pdo = db();
    $now = time();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $rollback = function (string $msg, string $c) use ($pdo): array {
            $pdo->exec('ROLLBACK');
            return fail($msg, $c);
        };
        $v = one('SELECT * FROM vouchers WHERE code=?', [$code]);
        if (!$v) return $rollback('Invalid voucher code. Please check it and try again.', 'invalid');
        if ($v['network_id'] && (int)$v['network_id'] !== (int)$net['id']) {
            return $rollback('This voucher cannot be used on this network.', 'network');
        }
        $uses = (int)val('SELECT COUNT(*) FROM sessions WHERE voucher_id=?', [$v['id']]);
        $macUsed = (int)val('SELECT COUNT(*) FROM sessions WHERE voucher_id=? AND mac=?', [$v['id'], $ctx['m']]);
        if ($v['type'] === 'single' && $uses >= 1) {
            return $rollback('This voucher has already been used.', 'used');
        }
        if ($v['type'] === 'multiple') {
            if ($macUsed) return $rollback('You have already used this voucher on this device.', 'used');
            if ($uses >= (int)$v['max_uses']) return $rollback('This voucher has reached its usage limit.', 'used');
        }
        q('INSERT INTO sessions(voucher_id,voucher_code,voucher_name,network_id,mac,ip,ssid,ap_mac,started_at,expires_at,status,last_seen)
           VALUES(?,?,?,?,?,?,?,?,?,?,?,?)', [
            $v['id'], $v['code'], $v['name'], $net['id'], $ctx['m'], client_ip(), $ctx['ss'] ?? null, $ctx['a'] ?? null,
            $now, $now + (int)$v['duration_minutes'] * 60, 'active', $now,
        ]);
        $sid = (int)$pdo->lastInsertId();
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        try { $pdo->exec('ROLLBACK'); } catch (Throwable) {}
        throw $e;
    }
    return ['ok' => true, 'session' => one('SELECT * FROM sessions WHERE id=?', [$sid])];
}

/** Authorize (or re-authorize) a device on the controller for the time that is left on its session. */
function grant_access(array $net, array $ctx, array $session): array
{
    $remaining = max(1, (int)$session['expires_at'] - time());
    try {
        unifi_for($net)->authorize($ctx['m'], (int)ceil($remaining / 60), $ctx['a'] ?? null);
    } catch (Throwable $e) {
        log_activity((int)$net['id'], $ctx['m'], 'authorize_failed', $e->getMessage());
        return fail('We could not reach the network controller. Please try again in a moment.', 'controller');
    }
    q('UPDATE sessions SET network_id=?, ssid=COALESCE(?,ssid), ap_mac=COALESCE(?,ap_mac), ip=?, last_seen=? WHERE id=?',
        [$net['id'], $ctx['ss'] ?? null, $ctx['a'] ?? null, client_ip(), time(), $session['id']]);
    return success_payload($ctx, $remaining);
}

function success_payload(array $ctx, int $remaining): array
{
    $s = settings();
    $url = null;
    if ($s['portal_redirect_mode'] === 'custom' && $s['portal_redirect_url'] !== '') {
        $url = $s['portal_redirect_url'];
    } elseif ($s['portal_redirect_mode'] === 'original' && !empty($ctx['u']) && preg_match('#^https?://#i', (string)$ctx['u'])) {
        $url = $ctx['u'];
    }
    return [
        'ok' => true,
        'remaining' => $remaining,
        'redirect' => $url,
        'title' => $s['portal_success_title'],
        'message' => str_replace('{time}', fmt_duration($remaining), $s['portal_success_message']),
    ];
}

/* ====================================================================== admin session */

function admin_session_start(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_name('UPADMIN');
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/', 'secure' => !empty($_SERVER['HTTPS'])]);
        session_start();
    }
}
function admin_logged_in(): bool
{
    admin_session_start();
    return !empty($_SESSION['admin_id']);
}


/* ====================================================================== traffic history */

function traffic_due(int $networkId, int $interval = 300): bool
{
    $last = (int)val('SELECT MAX(ts) FROM traffic_samples WHERE network_id=?', [$networkId]);
    return time() - $last >= $interval - 30;
}

/**
 * Store one traffic sample for a network and add per-device usage to today's totals.
 * UniFi's tx/rx byte counters are cumulative per association, so we store the difference to the previous reading.
 */
function collect_traffic(array $net, array $clients, int $aps): array
{
    $now = time();
    $prev = (int)val('SELECT MAX(ts) FROM traffic_samples WHERE network_id=?', [$net['id']]);
    $day = date('Y-m-d', $now);
    $rxSum = $txSum = $cl = $gu = 0;
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $getLast = $pdo->prepare('SELECT rx,tx FROM client_last WHERE network_id=? AND mac=?');
        $setLast = $pdo->prepare('INSERT INTO client_last(network_id,mac,rx,tx,ts) VALUES(?,?,?,?,?)
            ON CONFLICT(network_id,mac) DO UPDATE SET rx=excluded.rx, tx=excluded.tx, ts=excluded.ts');
        $use = $pdo->prepare('INSERT INTO client_usage(day,network_id,mac,name,ssid,rx,tx) VALUES(?,?,?,?,?,?,?)
            ON CONFLICT(day,network_id,mac) DO UPDATE SET rx=rx+excluded.rx, tx=tx+excluded.tx,
              name=COALESCE(excluded.name,name), ssid=COALESCE(excluded.ssid,ssid)');
        foreach ($clients as $c) {
            if (!empty($c['is_wired'])) continue;
            $mac = normalize_mac((string)($c['mac'] ?? ''));
            if (!$mac) continue;
            $cl++;
            if (!empty($c['is_guest'])) $gu++;
            $rx = (int)($c['rx_bytes'] ?? 0);
            $tx = (int)($c['tx_bytes'] ?? 0);
            $getLast->execute([$net['id'], $mac]);
            $l = $getLast->fetch();
            if ($l) {
                $drx = $rx >= (int)$l['rx'] ? $rx - (int)$l['rx'] : $rx; // counter went down = new association
                $dtx = $tx >= (int)$l['tx'] ? $tx - (int)$l['tx'] : $tx;
            } else {
                // First time we see this device: count its bytes only if it associated after our previous sample.
                $fresh = $prev > 0 && (int)($c['uptime'] ?? PHP_INT_MAX) <= ($now - $prev) + 30;
                $drx = $fresh ? $rx : 0;
                $dtx = $fresh ? $tx : 0;
            }
            $setLast->execute([$net['id'], $mac, $rx, $tx, $now]);
            if ($drx || $dtx) {
                $use->execute([$day, $net['id'], $mac, $c['name'] ?? $c['hostname'] ?? null, $c['essid'] ?? null, $drx, $dtx]);
            }
            $rxSum += $drx;
            $txSum += $dtx;
        }
        $pdo->prepare('INSERT INTO traffic_samples(ts,network_id,clients,guests,aps,rx,tx) VALUES(?,?,?,?,?,?,?)')
            ->execute([$now, $net['id'], $cl, $gu, $aps, $rxSum, $txSum]);
        $pdo->prepare('DELETE FROM client_last WHERE network_id=? AND ts<?')->execute([$net['id'], $now - 3 * 86400]);
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        try { $pdo->exec('ROLLBACK'); } catch (Throwable) {}
        throw $e;
    }
    return ['clients' => $cl, 'guests' => $gu, 'aps' => $aps, 'rx' => $rxSum, 'tx' => $txSum];
}

/** Collect for every enabled network (only the ones that are due unless $force). */
function run_traffic_collection(bool $force = false): array
{
    $out = [];
    foreach (networks(true) as $net) {
        if (!$force && !traffic_due((int)$net['id'])) continue;
        try {
            $u = unifi_for($net);
            $clients = $u->clients();
            try { $aps = count($u->accessPoints()); } catch (Throwable) { $aps = 0; }
            $out[$net['name']] = collect_traffic($net, $clients, $aps);
        } catch (Throwable $e) {
            log_error("traffic {$net['name']}: " . $e->getMessage());
            $out[$net['name']] = ['error' => $e->getMessage()];
        }
    }
    return $out;
}

function purge_old_history(): void
{
    q('DELETE FROM traffic_samples WHERE ts<?', [time() - 90 * 86400]);
    q('DELETE FROM client_usage WHERE day<?', [date('Y-m-d', time() - 365 * 86400)]);
    q('DELETE FROM security_events WHERE ts<?', [time() - 180 * 86400]);
}


/* ====================================================================== site / access point monitoring */

function ap_state_label(int $st): array
{
    // UniFi device states: 1 connected, 0 disconnected, 4 upgrading, 5 provisioning, 6 heartbeat missed, 7 adopting, 9 adoption failed, 11 isolated
    return match ($st) {
        1 => ['online', 'Online'],
        4 => ['busy', 'Updating'],
        5 => ['busy', 'Provisioning'],
        7 => ['busy', 'Adopting'],
        6 => ['offline', 'Heartbeat missed'],
        9 => ['offline', 'Adoption failed'],
        11 => ['offline', 'Isolated'],
        default => ['offline', 'Offline'],
    };
}

/** Live status of one site: access points (state, clients, SSIDs) and totals. Never throws. */
function site_snapshot(array $net): array
{
    $t0 = microtime(true);
    $out = ['id' => (int)$net['id'], 'name' => $net['name'], 'ok' => false, 'aps' => [], 'ssids' => [], 'clients' => 0, 'guests' => 0];
    try {
        $u = unifi_for($net);
        $devs = $u->accessPoints();
        $clients = array_values(array_filter($u->clients(), fn($c) => empty($c['is_wired'])));
        $ssids = [];
        foreach ($clients as $c) {
            $out['clients']++;
            if (!empty($c['is_guest'])) $out['guests']++;
            $e = (string)($c['essid'] ?? '');
            if ($e !== '') $ssids[$e] = ($ssids[$e] ?? 0) + 1;
        }
        $byAp = [];
        foreach ($clients as $c) {
            $am = strtolower((string)($c['ap_mac'] ?? ''));
            if ($am !== '') $byAp[$am][(string)($c['essid'] ?? '?')] = ($byAp[$am][(string)($c['essid'] ?? '?')] ?? 0) + 1;
        }
        foreach ($devs as $d) {
            $mac = strtolower((string)($d['mac'] ?? ''));
            $st = (int)($d['state'] ?? 0);
            [$cls, $label] = ap_state_label($st);
            $aps = $byAp[$mac] ?? [];
            if (!$aps && $cls === 'online') { // fall back to the AP's own SSID table
                foreach ($d['vap_table'] ?? [] as $v) {
                    if (!empty($v['essid']) && (int)($v['num_sta'] ?? 0) > 0) $aps[$v['essid']] = ($aps[$v['essid']] ?? 0) + (int)$v['num_sta'];
                }
            }
            $all = [];
            foreach ($d['vap_table'] ?? [] as $v) {
                if (!empty($v['essid'])) $all[$v['essid']] = true;
            }
            $out['aps'][] = [
                'mac' => $mac, 'name' => (string)($d['name'] ?? $mac), 'ip' => (string)($d['ip'] ?? ''), 'model' => (string)($d['model'] ?? ''),
                'state' => $st, 'status' => $cls, 'label' => $label, 'clients' => $cls === 'online' ? array_sum($aps) : 0,
                'ssids' => $cls === 'online' ? $aps : [], 'broadcasting' => array_keys($all),
                'uptime' => $cls === 'online' ? (int)($d['uptime'] ?? 0) : 0, 'version' => (string)($d['version'] ?? ''),
                'last_seen' => (int)($d['last_seen'] ?? 0),
            ];
        }
        usort($out['aps'], fn($a, $b) => [$a['status'] === 'online', $a['name']] <=> [$b['status'] === 'online', $b['name']]);
        arsort($ssids);
        foreach ($ssids as $n => $c) $out['ssids'][] = ['ssid' => $n, 'count' => $c];
        $out['ok'] = true;
    } catch (Throwable $e) {
        $out['error'] = $e->getMessage();
    }
    $out['ms'] = (int)((microtime(true) - $t0) * 1000);
    return $out;
}

/** Compare a snapshot with the last known state and log up/down changes. */
function record_site_state(array $snap): void
{
    $nid = (int)$snap['id'];
    $now = time();
    $set = function (string $mac, string $name, int $state) use ($nid, $now, $snap) {
        $prev = one('SELECT * FROM ap_state WHERE network_id=? AND mac=?', [$nid, $mac]);
        $isCtl = $mac === 'controller';
        $up = $state === 1;
        if (!$prev) {
            q('INSERT INTO ap_state(network_id,mac,name,state,since,seen) VALUES(?,?,?,?,?,?)', [$nid, $mac, $name, $state, $now, $now]);
            if (!$up && !($state >= 4 && $state <= 7 && $state !== 6)) log_security($isCtl ? 'controller_down' : 'ap_down', $mac, $nid, $name, '');
            return;
        }
        $wasUp = (int)$prev['state'] === 1;
        $transitional = in_array($state, [4, 5, 7], true);
        if ($transitional) { // updating/provisioning: not an outage, keep the previous state
            q('UPDATE ap_state SET seen=?, name=? WHERE network_id=? AND mac=?', [$now, $name, $nid, $mac]);
            return;
        }
        if ($wasUp !== $up) {
            $dur = $now - (int)$prev['since'];
            log_security($isCtl ? ($up ? 'controller_up' : 'controller_down') : ($up ? 'ap_up' : 'ap_down'), $mac, $nid,
                $name . ($up ? ' back after ' . fmt_duration($dur) : ''), '');
            q('UPDATE ap_state SET state=?, since=?, seen=?, name=? WHERE network_id=? AND mac=?', [$state, $now, $now, $name, $nid, $mac]);
        } else {
            q('UPDATE ap_state SET seen=?, name=?, state=? WHERE network_id=? AND mac=?', [$now, $name, $state, $nid, $mac]);
        }
    };
    if (!$snap['ok']) {
        $set('controller', $snap['name'], 0);
        return;
    }
    $set('controller', $snap['name'], 1);
    foreach ($snap['aps'] as $a) $set($a['mac'], $a['name'], (int)$a['state']);
}

function run_site_check(): void
{
    foreach (networks(true) as $net) record_site_state(site_snapshot($net));
}
