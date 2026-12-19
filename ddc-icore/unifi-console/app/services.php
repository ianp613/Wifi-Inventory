<?php
/* ---------- SQLite (this app's own data) ---------- */

const SCHEMA = <<<'SQL'
CREATE TABLE IF NOT EXISTS networks (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL UNIQUE,
  site_id TEXT NOT NULL,
  scheme TEXT NOT NULL DEFAULT 'https',
  host TEXT NOT NULL,
  port INTEGER NOT NULL DEFAULT 8443,
  username TEXT NOT NULL,
  password_enc TEXT NOT NULL,
  ctrl_type TEXT NOT NULL DEFAULT 'auto',
  verify_tls INTEGER NOT NULL DEFAULT 0,
  voucher_low INTEGER NOT NULL DEFAULT 10,
  is_active INTEGER NOT NULL DEFAULT 1,
  last_sync_at TEXT,
  last_error TEXT,
  created_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS ssids (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  network_id INTEGER NOT NULL REFERENCES networks(id) ON DELETE CASCADE,
  wlan_id TEXT NOT NULL,
  name TEXT NOT NULL,
  enabled INTEGER NOT NULL DEFAULT 1,
  mac_filter INTEGER NOT NULL DEFAULT 0,
  policy TEXT NOT NULL DEFAULT 'allow',
  is_guest INTEGER NOT NULL DEFAULT 0,
  voucher_portal INTEGER NOT NULL DEFAULT 0,
  macs TEXT NOT NULL DEFAULT '[]',
  UNIQUE (network_id, wlan_id)
);
CREATE TABLE IF NOT EXISTS registrations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  network_id INTEGER NOT NULL REFERENCES networks(id),
  wlan_id TEXT NOT NULL,
  ssid TEXT NOT NULL,
  mac TEXT NOT NULL,
  client_name TEXT NOT NULL,
  position TEXT NOT NULL,
  remarks TEXT NOT NULL DEFAULT '',
  added_by_uid INTEGER NOT NULL,
  added_by_name TEXT NOT NULL,
  created_at TEXT NOT NULL,
  removed_at TEXT,
  removed_by_name TEXT
);
CREATE UNIQUE INDEX IF NOT EXISTS reg_active ON registrations (network_id, wlan_id, mac) WHERE removed_at IS NULL;
CREATE INDEX IF NOT EXISTS reg_user ON registrations (added_by_uid);
CREATE TABLE IF NOT EXISTS vouchers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  network_id INTEGER NOT NULL REFERENCES networks(id),
  ctrl_id TEXT NOT NULL,
  code TEXT NOT NULL,
  duration INTEGER NOT NULL DEFAULT 0,
  quota INTEGER NOT NULL DEFAULT 1,
  used INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT '',
  valid INTEGER NOT NULL DEFAULT 1,
  present INTEGER NOT NULL DEFAULT 1,
  note TEXT NOT NULL DEFAULT '',
  created_ctrl INTEGER NOT NULL DEFAULT 0,
  limited INTEGER NOT NULL DEFAULT 0,
  assigned_at TEXT,
  assigned_uid INTEGER,
  assigned_name TEXT,
  client_name TEXT,
  position TEXT,
  remarks TEXT,
  UNIQUE (network_id, ctrl_id)
);
CREATE INDEX IF NOT EXISTS v_pool ON vouchers (network_id, present, valid, assigned_at);
CREATE TABLE IF NOT EXISTS logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  created_at TEXT NOT NULL,
  actor_uid INTEGER NOT NULL,
  actor_userid TEXT NOT NULL,
  actor_name TEXT NOT NULL,
  action TEXT NOT NULL,
  network_id INTEGER,
  network_name TEXT NOT NULL DEFAULT '',
  ssid TEXT NOT NULL DEFAULT '',
  target TEXT NOT NULL DEFAULT '',
  client_name TEXT NOT NULL DEFAULT '',
  details TEXT NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS log_time ON logs (created_at);
CREATE INDEX IF NOT EXISTS log_actor ON logs (actor_uid, created_at);
SQL;

function lite(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(STORAGE_DIR) && !mkdir(STORAGE_DIR, 0775, true) && !is_dir(STORAGE_DIR)) throw new RuntimeException('Cannot create the storage folder.');
    $pdo = new PDO('sqlite:' . STORAGE_DIR . '/unifi.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA busy_timeout = 30000; PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL; PRAGMA synchronous = NORMAL;');
    $pdo->exec(SCHEMA);   // every statement is IF NOT EXISTS
    $cols = array_column($pdo->query('PRAGMA table_info(vouchers)')->fetchAll(), 'name');
    if (!in_array('limited', $cols, true)) $pdo->exec('ALTER TABLE vouchers ADD COLUMN limited INTEGER NOT NULL DEFAULT 0');   // older installs
    return $pdo;
}

function lite_run(string $sql, array $params = []): PDOStatement
{
    $st = lite()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** One writer at a time: the lock is taken up front, so read-then-change steps cannot interleave. */
function lite_tx(callable $fn)
{
    static $depth = 0;
    if ($depth > 0) return $fn();
    $db = lite();
    $db->exec('BEGIN IMMEDIATE');
    $depth = 1;
    try {
        $result = $fn();
        $db->exec('COMMIT');
        return $result;
    } catch (Throwable $e) {
        try { $db->exec('ROLLBACK'); } catch (Throwable) {}
        throw $e;
    } finally {
        $depth = 0;
    }
}

/* ---------- saved controller passwords (encrypted, key kept in storage/secret.key) ---------- */

function secret_key(): string
{
    $file = STORAGE_DIR . '/secret.key';
    if (!is_file($file)) {
        $fh = @fopen($file, 'x');
        if ($fh) { fwrite($fh, bin2hex(random_bytes(32))); fclose($fh); @chmod($file, 0600); }
    }
    $key = is_file($file) ? hex2bin(trim((string) file_get_contents($file))) : false;
    if ($key === false || strlen($key) !== 32) throw new RuntimeException('storage/secret.key is missing or damaged.');
    return $key;
}

/** AES-256-GCM: random IV + authentication tag + ciphertext, base64 encoded. */
function encrypt_secret(string $plain): string
{
    $iv = random_bytes(12);
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) throw new RuntimeException('Could not encrypt the password.');
    return base64_encode($iv . $tag . $cipher);
}

function decrypt_secret(string $blob): string
{
    $raw = base64_decode($blob, true) ?: '';
    $plain = strlen($raw) > 28 ? openssl_decrypt(substr($raw, 28), 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)) : false;
    if ($plain === false) throw new UserError('The saved controller password cannot be read. Edit the network and enter the password again.');
    return $plain;
}

/* ---------- logging ---------- */

function log_action(string $action, ?array $net = null, string $ssid = '', string $target = '', string $client = '', string $details = ''): void
{
    $u = current_user();
    lite_run(
        'INSERT INTO logs (created_at, actor_uid, actor_userid, actor_name, action, network_id, network_name, ssid, target, client_name, details)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [date('Y-m-d H:i:s'), $u['id'], $u['userid'], full_name($u), $action, $net['id'] ?? null, $net['name'] ?? '',
         $ssid, $target, $client, mb_substr($details, 0, 500)]
    );
}

/** SQL condition that hides administrators' own log entries from everyone else (empty for administrators). */
function log_visibility(): string
{
    if (can('logs.clear')) return '';
    $ids = array_map('intval', db_run("SELECT id FROM inv_users WHERE privilege = 'administrator'")->fetchAll(PDO::FETCH_COLUMN));
    return $ids ? 'actor_uid NOT IN (' . implode(',', $ids) . ')' : '';
}

/** Administrator clears logs after confirming their own password. The record of the clearing itself is always kept. */
function logs_clear(string $range, string $password): void
{
    require_permission('logs.clear');
    if (!isset(LOG_CLEAR_RANGES[$range])) throw new UserError('Choose what to clear.');
    $me = current_user();
    if ($password === '' || !password_verify($password, (string) $me['password'])) {
        log_action('logs_clear_failed', null, '', '', '', 'Wrong password while trying to clear logs (' . LOG_CLEAR_RANGES[$range][0] . ')');
        throw new UserError('Wrong password. Logs were not cleared.');
    }
    [$label, $days] = LOG_CLEAR_RANGES[$range];
    $keep = "action NOT IN ('logs_cleared','logs_clear_failed')";
    if ($days === null) $n = lite_run("DELETE FROM logs WHERE $keep")->rowCount();
    else $n = lite_run("DELETE FROM logs WHERE $keep AND created_at >= ?", [date('Y-m-d 00:00:00', strtotime("-$days days"))])->rowCount();
    log_action('logs_cleared', null, '', '', '', "$label cleared ($n entries removed)");
    flash("$label cleared ($n entries).");
}

/* ---------- talking to a controller ---------- */

function with_client(array $net, callable $fn)
{
    $c = new UnifiClient($net);
    $c->login();
    if (($net['ctrl_type'] ?? 'auto') === 'auto' && $c->type() && !empty($net['id'])) {
        lite_run('UPDATE networks SET ctrl_type = ? WHERE id = ?', [$c->type(), $net['id']]);
    }
    try {
        return $fn($c);
    } finally {
        $c->logout();
    }
}

function network_conn(int $id): array
{
    $n = lite_run('SELECT * FROM networks WHERE id = ?', [$id])->fetch();
    if (!$n) throw new UserError('That network does not exist.');
    if (!$n['is_active']) throw new UserError('That network is disabled.');
    $n['password'] = decrypt_secret($n['password_enc']);
    return $n;
}

/** Reads SSIDs and vouchers from the controller. $net must carry the plain-text 'password'. */
function fetch_snapshot(array $net): array
{
    return with_client($net, function (UnifiClient $c) {
        $guest = $c->guestAccess();
        $portal = !empty($guest['portal_enabled']) && !empty($guest['voucher_enabled']);
        $ssids = [];
        foreach ($c->wlans() as $w) {
            if (empty($w['_id'])) continue;
            $isGuest = !empty($w['is_guest']);
            $ssids[] = [
                'wlan_id' => (string) $w['_id'], 'name' => (string) ($w['name'] ?? '?'),
                'enabled' => !empty($w['enabled']) ? 1 : 0,
                'mac_filter' => !empty($w['mac_filter_enabled']) ? 1 : 0,
                'policy' => ($w['mac_filter_policy'] ?? 'allow') === 'deny' ? 'deny' : 'allow',
                'is_guest' => $isGuest ? 1 : 0,
                'voucher_portal' => ($isGuest && $portal) ? 1 : 0,
                'macs' => array_values(array_map('strtolower', $w['mac_filter_list'] ?? [])),
            ];
        }
        return ['type' => $c->type(), 'ssids' => $ssids, 'vouchers' => $c->vouchers()];
    });
}

function store_vouchers(int $netId, array $list): void
{
    lite_run('UPDATE vouchers SET present = 0 WHERE network_id = ?', [$netId]);
    foreach ($list as $v) {
        if (empty($v['_id']) || empty($v['code'])) continue;
        $used = (int) ($v['used'] ?? 0);
        $status = (string) ($v['status'] ?? '');
        lite_run(
            'INSERT INTO vouchers (network_id, ctrl_id, code, duration, quota, used, status, valid, present, note, created_ctrl, limited)
             VALUES (?,?,?,?,?,?,?,?,1,?,?,?)
             ON CONFLICT (network_id, ctrl_id) DO UPDATE SET code = excluded.code, duration = excluded.duration, quota = excluded.quota,
               used = excluded.used, status = excluded.status, valid = excluded.valid, present = 1, note = excluded.note, created_ctrl = excluded.created_ctrl, limited = excluded.limited',
            [$netId, (string) $v['_id'], preg_replace('/\D/', '', (string) $v['code']), (int) ($v['duration'] ?? 0), (int) ($v['quota'] ?? 1), $used, $status,
             ($used === 0 && !preg_match('/^(USED|EXPIRED)/i', $status)) ? 1 : 0, mb_substr((string) ($v['note'] ?? ''), 0, 200), (int) ($v['create_time'] ?? 0),
             ((int) ($v['qos_usage_quota'] ?? 0) > 0 || (int) ($v['qos_rate_max_down'] ?? 0) > 0 || (int) ($v['qos_rate_max_up'] ?? 0) > 0) ? 1 : 0]
        );
    }
}

function store_snapshot(int $netId, array $snap): void
{
    lite_tx(function () use ($netId, $snap) {
        $keep = array_column($snap['ssids'], 'wlan_id');
        foreach (lite_run('SELECT wlan_id FROM ssids WHERE network_id = ?', [$netId])->fetchAll(PDO::FETCH_COLUMN) as $w) {
            if (!in_array($w, $keep, true)) lite_run('DELETE FROM ssids WHERE network_id = ? AND wlan_id = ?', [$netId, $w]);
        }
        foreach ($snap['ssids'] as $s) {
            lite_run(
                'INSERT INTO ssids (network_id, wlan_id, name, enabled, mac_filter, policy, is_guest, voucher_portal, macs) VALUES (?,?,?,?,?,?,?,?,?)
                 ON CONFLICT (network_id, wlan_id) DO UPDATE SET name = excluded.name, enabled = excluded.enabled, mac_filter = excluded.mac_filter,
                   policy = excluded.policy, is_guest = excluded.is_guest, voucher_portal = excluded.voucher_portal, macs = excluded.macs',
                [$netId, $s['wlan_id'], $s['name'], $s['enabled'], $s['mac_filter'], $s['policy'], $s['is_guest'], $s['voucher_portal'], json_encode($s['macs'])]
            );
        }
        store_vouchers($netId, $snap['vouchers']);
        lite_run('UPDATE networks SET last_sync_at = ?, last_error = NULL WHERE id = ?', [date('Y-m-d H:i:s'), $netId]);
    });
}

function sync_network(int $id): void
{
    $net = network_conn($id);
    try {
        $snap = fetch_snapshot($net);
    } catch (UnifiError $e) {
        lite_run('UPDATE networks SET last_error = ? WHERE id = ?', [$e->getMessage(), $id]);
        throw $e;
    }
    store_snapshot($id, $snap);
}

/** @return array{0:int,1:string[]} number synced, error messages */
function sync_all(): array
{
    $ok = 0; $errors = [];
    foreach (lite_run('SELECT id, name FROM networks WHERE is_active = 1 ORDER BY name')->fetchAll() as $n) {
        try { sync_network((int) $n['id']); $ok++; } catch (UserError $e) { $errors[] = "{$n['name']}: {$e->getMessage()}"; }
    }
    return [$ok, $errors];
}

/* ---------- networks ---------- */

function network_input(int $ignoreId = 0): array
{
    $d = [
        'name'        => field('name', 'Name', 80),
        'site_id'     => field('site_id', 'Site ID', 64),
        'scheme'      => post('scheme'),
        'host'        => field('host', 'Host / IP', 253),
        'port'        => int_field('port', 'Port', 1, 65535),
        'username'    => field('username', 'Username', 100),
        'ctrl_type'   => post('ctrl_type') ?: 'auto',
        'verify_tls'  => post('verify_tls') === '1' ? 1 : 0,
        'voucher_low' => int_field('voucher_low', 'Low-voucher warning', 0, 100000),
    ];
    if (!preg_match('/^[A-Za-z0-9_.-]+$/', $d['site_id'])) throw new UserError('Site ID may only use letters, numbers, dot, dash and underscore. For the default site use "default".');
    if (!in_array($d['scheme'], ['http', 'https'], true))    throw new UserError('Choose http or https.');
    if (!preg_match('/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$/', $d['host'])) throw new UserError('Host / IP must be a host name or IPv4 address.');
    if (!in_array($d['ctrl_type'], ['auto', 'classic', 'unifios'], true)) throw new UserError('Choose a controller type.');
    foreach (lite_run('SELECT id FROM networks WHERE name = ? COLLATE NOCASE', [$d['name']])->fetchAll() as $row) {
        if ((int) $row['id'] !== $ignoreId) throw new UserError('A network with that name already exists.');
    }
    return $d;
}

function plain_password(bool $required): string
{
    $p = $_POST['password'] ?? '';
    $p = is_string($p) ? $p : '';
    if ($required && $p === '') throw new UserError('Password is required.');
    if (strlen($p) > 200) throw new UserError('Password is too long.');
    return $p;
}

function network_add(): void
{
    $d = network_input();
    $pass = plain_password(true);
    try {
        $snap = fetch_snapshot($d + ['id' => 0, 'password' => $pass]);
    } catch (UnifiError $e) {
        throw new UserError('Not saved. ' . $e->getMessage());
    }
    lite_tx(function () use ($d, $pass, $snap) {
        lite_run(
            'INSERT INTO networks (name, site_id, scheme, host, port, username, password_enc, ctrl_type, verify_tls, voucher_low, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$d['name'], $d['site_id'], $d['scheme'], $d['host'], $d['port'], $d['username'], encrypt_secret($pass),
             $d['ctrl_type'] === 'auto' ? ($snap['type'] ?? 'auto') : $d['ctrl_type'], $d['verify_tls'], $d['voucher_low'], date('Y-m-d H:i:s')]
        );
        $id = (int) lite()->lastInsertId();
        store_snapshot($id, $snap);
        log_action('network_added', ['id' => $id, 'name' => $d['name']], '', "{$d['scheme']}://{$d['host']}:{$d['port']}", '', 'Site ' . $d['site_id']);
    });
    flash('Network added. ' . count($snap['ssids']) . ' SSIDs and ' . count($snap['vouchers']) . ' vouchers found.');
}

function network_edit(int $id): void
{
    $old = lite_run('SELECT * FROM networks WHERE id = ?', [$id])->fetch() ?: throw new UserError('That network does not exist.');
    $d = network_input($id);
    $pass = plain_password(false);
    if ($d['site_id'] !== $old['site_id'] && lite_run('SELECT 1 FROM registrations WHERE network_id = ? AND removed_at IS NULL LIMIT 1', [$id])->fetch()) {
        throw new UserError('The Site ID cannot change while MAC addresses are registered on this network. Add it as a new network instead.');
    }
    $connChanged = $pass !== '' || array_diff_assoc(
        array_intersect_key($d, array_flip(['site_id', 'scheme', 'host', 'port', 'username', 'ctrl_type', 'verify_tls'])),
        array_intersect_key($old, array_flip(['site_id', 'scheme', 'host', 'port', 'username', 'ctrl_type', 'verify_tls']))
    );
    $snap = null;
    if ($connChanged) {   // test the new settings before keeping them
        try {
            $snap = fetch_snapshot($d + ['id' => $id, 'password' => $pass !== '' ? $pass : decrypt_secret($old['password_enc'])]);
        } catch (UnifiError $e) {
            throw new UserError('Not saved. ' . $e->getMessage());
        }
    }
    lite_tx(function () use ($id, $d, $pass, $old, $snap) {
        lite_run(
            'UPDATE networks SET name=?, site_id=?, scheme=?, host=?, port=?, username=?, ctrl_type=?, verify_tls=?, voucher_low=? WHERE id=?',
            [$d['name'], $d['site_id'], $d['scheme'], $d['host'], $d['port'], $d['username'],
             $d['ctrl_type'] === 'auto' ? ($snap['type'] ?? 'auto') : $d['ctrl_type'], $d['verify_tls'], $d['voucher_low'], $id]
        );
        if ($pass !== '') lite_run('UPDATE networks SET password_enc = ? WHERE id = ?', [encrypt_secret($pass), $id]);
        if ($snap) store_snapshot($id, $snap);
        log_action('network_edited', ['id' => $id, 'name' => $d['name']], '', "{$d['scheme']}://{$d['host']}:{$d['port']}", '',
            $pass !== '' ? 'Password changed' : ($old['name'] !== $d['name'] ? "Renamed from {$old['name']}" : ''));
    });
    flash('Network saved.');
}

function network_set_active(int $id, int $active): void
{
    $n = lite_run('SELECT * FROM networks WHERE id = ?', [$id])->fetch() ?: throw new UserError('That network does not exist.');
    lite_tx(function () use ($id, $active, $n) {
        lite_run('UPDATE networks SET is_active = ? WHERE id = ?', [$active, $id]);
        log_action($active ? 'network_enabled' : 'network_disabled', $n);
    });
    flash($active ? 'Network enabled.' : 'Network disabled. Its history is kept.');
}

/* ---------- MAC addresses ---------- */

function normalize_mac(string $in): string
{
    $in = trim($in);
    if ($in === '' || preg_match('/[^0-9A-Fa-f:.\- ]/', $in)) throw new UserError('Enter a MAC address like AA:BB:CC:DD:EE:FF.');
    $hex = strtolower(preg_replace('/[^0-9a-f]/i', '', $in));
    if (strlen($hex) !== 12) throw new UserError('A MAC address has 12 hex digits, like AA:BB:CC:DD:EE:FF.');
    if ($hex === str_repeat('0', 12) || $hex === str_repeat('f', 12)) throw new UserError('That is not a usable MAC address.');
    if (hexdec(substr($hex, 0, 2)) & 1) throw new UserError('That is a group (multicast) address, not a device address.');
    return implode(':', str_split($hex, 2));
}

function mac_add(): void
{
    $netId  = int_field('network_id', 'Network', 1);
    $wlanId = field('wlan_id', 'SSID', 64);
    $mac    = normalize_mac(post('mac'));
    $client = field('client_name', 'Client name', 100);
    $pos    = field('position', 'Position / designation', 100);
    $remarks = field('remarks', 'Remarks', 255, false);
    $u = current_user();

    $ssidName = lite_tx(function () use ($netId, $wlanId, $mac, $client, $pos, $remarks, $u) {
        $net = network_conn($netId);
        $dup = lite_run('SELECT client_name FROM registrations WHERE network_id = ? AND wlan_id = ? AND mac = ? AND removed_at IS NULL', [$netId, $wlanId, $mac])->fetch();
        if ($dup) throw new UserError("That MAC address is already registered on this SSID for {$dup['client_name']}.");

        [$ssid, $list] = with_client($net, function (UnifiClient $c) use ($wlanId, $mac) {
            $w = null;
            foreach ($c->wlans() as $x) if (($x['_id'] ?? '') === $wlanId) $w = $x;
            if (!$w) throw new UserError('That SSID no longer exists on the controller. Sync the network and try again.');
            if (empty($w['mac_filter_enabled'])) throw new UserError("MAC filtering is turned off on \"{$w['name']}\" in UniFi.");
            if (($w['mac_filter_policy'] ?? 'allow') !== 'allow') throw new UserError("\"{$w['name']}\" uses a block list, so adding a MAC would block the device. Only allow-list SSIDs can be used here.");
            $list = array_values($w['mac_filter_list'] ?? []);
            if (in_array($mac, array_map('strtolower', $list), true)) {
                throw new UserError("That MAC address is already allowed on \"{$w['name']}\" (it was not added through this console).");
            }
            $list[] = $mac;
            $c->setMacList($wlanId, $list);
            return [$w['name'], $list];
        });

        lite_run(
            'INSERT INTO registrations (network_id, wlan_id, ssid, mac, client_name, position, remarks, added_by_uid, added_by_name, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$netId, $wlanId, $ssid, $mac, $client, $pos, $remarks, $u['id'], full_name($u), date('Y-m-d H:i:s')]
        );
        lite_run('UPDATE ssids SET macs = ? WHERE network_id = ? AND wlan_id = ?', [json_encode(array_map('strtolower', $list)), $netId, $wlanId]);
        log_action('mac_added', $net, $ssid, $mac, $client, "$pos" . ($remarks !== '' ? " — $remarks" : ''));
        return $ssid;
    });
    flash("$mac added to $ssidName.");
}

function mac_remove(int $regId): void
{
    lite_tx(function () use ($regId) {
        $r = lite_run('SELECT * FROM registrations WHERE id = ? AND removed_at IS NULL', [$regId])->fetch() ?: throw new UserError('That registration was already removed.');
        $net = network_conn((int) $r['network_id']);
        with_client($net, function (UnifiClient $c) use ($r) {
            foreach ($c->wlans() as $w) {
                if (($w['_id'] ?? '') !== $r['wlan_id']) continue;
                $list = array_values($w['mac_filter_list'] ?? []);
                $new = array_values(array_filter($list, fn($m) => strtolower($m) !== $r['mac']));
                if (count($new) !== count($list)) $c->setMacList($r['wlan_id'], $new);
                lite_run('UPDATE ssids SET macs = ? WHERE network_id = ? AND wlan_id = ?', [json_encode(array_map('strtolower', $new)), $r['network_id'], $r['wlan_id']]);
            }
        });
        lite_run('UPDATE registrations SET removed_at = ?, removed_by_name = ? WHERE id = ?', [date('Y-m-d H:i:s'), full_name(current_user()), $regId]);
        log_action('mac_removed', $net, $r['ssid'], $r['mac'], $r['client_name']);
    });
    flash('MAC address removed.');
}

/* ---------- vouchers ---------- */

function format_code(string $code): string
{
    return strlen($code) === 10 ? substr($code, 0, 5) . '-' . substr($code, 5) : $code;
}

function duration_label(int $minutes): string
{
    if ($minutes <= 0) return '—';
    if ($minutes % 1440 === 0) return ($minutes / 1440) . ($minutes === 1440 ? ' day' : ' days');
    if ($minutes % 60 === 0)   return ($minutes / 60) . ($minutes === 60 ? ' hour' : ' hours');
    return "$minutes min";
}

function voucher_request(): void
{
    $netId  = int_field('network_id', 'Network', 1);
    $client = field('client_name', 'Client name', 100);
    $pos    = field('position', 'Position / designation', 100);
    $remarks = field('remarks', 'Remarks', 255, false);
    $u = current_user();

    $v = lite_tx(function () use ($netId, $client, $pos, $remarks, $u) {
        $net = network_conn($netId);
        $ssids = lite_run('SELECT name FROM ssids WHERE network_id = ? AND voucher_portal = 1 ORDER BY name', [$netId])->fetchAll(PDO::FETCH_COLUMN);
        if (!$ssids) throw new UserError('This network has no SSID with a voucher portal.');
        store_vouchers($netId, with_client($net, fn(UnifiClient $c) => $c->vouchers()));   // fresh list, so a voucher used elsewhere is never handed out
        $v = lite_run(
            'SELECT * FROM vouchers WHERE network_id = ? AND present = 1 AND valid = 1 AND quota = 1 AND limited = 0 AND assigned_at IS NULL ORDER BY created_ctrl, id LIMIT 1', [$netId]
        )->fetch();
        if (!$v) throw new UserError("No vouchers are left for {$net['name']}. Ask an administrator or supervisor to generate more.");
        lite_run(
            'UPDATE vouchers SET assigned_at = ?, assigned_uid = ?, assigned_name = ?, client_name = ?, position = ?, remarks = ? WHERE id = ?',
            [date('Y-m-d H:i:s'), $u['id'], full_name($u), $client, $pos, $remarks, $v['id']]
        );
        log_action('voucher_requested', $net, implode(', ', $ssids), '…' . substr($v['code'], -4), $client, "$pos" . ($remarks !== '' ? " — $remarks" : ''));
        return $v + ['net_name' => $net['name']];
    });
    flash(format_code($v['code']) . '|' . $v['net_name'] . '|' . duration_label((int) $v['duration']), 'voucher');
}

function voucher_generate(): void
{
    $netId = int_field('network_id', 'Network', 1);
    $count = int_field('count', 'Amount', 1, 200);
    $type  = post('type');
    if (!isset(VOUCHER_TYPES[$type])) throw new UserError('Choose single-use, multi-use or unlimited.');
    $quota = $type === 'single' ? 1 : ($type === 'unlimited' ? 0 : int_field('uses', 'Number of uses', 2, 1000));
    $unit  = post('unit');
    if (!isset(VOUCHER_UNITS[$unit])) throw new UserError('Choose the expiration unit.');
    $minutes = int_field('expiration', 'Expiration', 1, 100000) * VOUCHER_UNITS[$unit][1];
    if ($minutes > 525600) throw new UserError('Expiration can be at most 1 year.');
    $opt = function (string $key, string $label, int $max) {
        $v = trim(post($key));
        return $v === '' ? 0 : int_field($key, $label, 1, $max);
    };
    $dataMb = $opt('data_mb', 'Data limit', 10000000);
    $down   = $opt('down_mbps', 'Download limit', 10000);
    $up     = $opt('up_mbps', 'Upload limit', 10000);
    $note = field('note', 'Name', 100, false);
    lite_tx(function () use ($netId, $count, $quota, $minutes, $dataMb, $down, $up, $note, $type) {
        $net = network_conn($netId);
        store_vouchers($netId, with_client($net, function (UnifiClient $c) use ($count, $quota, $minutes, $dataMb, $down, $up, $note) {
            $c->createVouchers($count, $minutes, $note !== '' ? $note : 'Created in DDC ICORE', $quota, $dataMb, $down * 1000, $up * 1000);
            return $c->vouchers();
        }));
        $bits = [VOUCHER_TYPES[$type] . ($type === 'multi' ? " ($quota uses)" : ''), 'valid ' . duration_label($minutes)];
        if ($dataMb) $bits[] = "$dataMb MB data";
        if ($down)   $bits[] = "$down Mbps down";
        if ($up)     $bits[] = "$up Mbps up";
        log_action('voucher_generated', $net, '', "$count vouchers", $note, implode(', ', $bits));
    });
    flash("$count voucher" . ($count > 1 ? 's' : '') . ' generated.');
}
