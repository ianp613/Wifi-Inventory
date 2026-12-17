<?php
/**
 * IP Access Filter.
 * When switched on, an account can sign in (and stay signed in) only from an authorized IP address,
 * unless the administrator has whitelisted that account to sign in from anywhere.
 */

const IP_FILTER_TABLES = [   // all small helper tables; created automatically on first use if the upgrade SQL was not imported
    "CREATE TABLE IF NOT EXISTS inv_settings (
       name  VARCHAR(40)  NOT NULL PRIMARY KEY,
       value VARCHAR(255) NOT NULL DEFAULT ''
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS inv_ip_allow (
       id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
       rule       VARCHAR(50)  NOT NULL UNIQUE,
       label      VARCHAR(100) NOT NULL DEFAULT '',
       created_by INT UNSIGNED NULL,
       created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS inv_ip_exempt (
       user_id INT UNSIGNED NOT NULL PRIMARY KEY
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS inv_user_prefs (
       user_id INT UNSIGNED NOT NULL PRIMARY KEY,
       theme   VARCHAR(20) NOT NULL DEFAULT 'system',
       fx      TINYINT(1)  NOT NULL DEFAULT 1
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

/** Runs a query; if the filter tables are missing (upgrade SQL not imported yet) it creates them once and retries. */
function ipf_run(string $sql, array $params = []): PDOStatement
{
    static $ensured = false;
    try {
        return db_run($sql, $params);
    } catch (PDOException $e) {
        if ($ensured || !in_array($e->getCode(), ['42S02', '1146'], true) && !str_contains($e->getMessage(), "doesn't exist")) throw $e;
        $ensured = true;
        foreach (IP_FILTER_TABLES as $ddl) {
            try { DB::conn()->exec($ddl); }
            catch (PDOException $x) { $GLOBALS['ipf_ddl_error'] = $x->getMessage(); error_log('DDC ICORE: could not create a helper table: ' . $x->getMessage()); }   // one failure must not block the others
        }
        return db_run($sql, $params);
    }
}

/* ---------- the visitor's address ---------- */

/** Picks the visitor's IP. X-Forwarded-For is believed only when the request comes from a proxy listed in TRUSTED_PROXIES. */
function pick_client_ip(string $remote, string $forwarded, array $trusted): string
{
    if ($remote === '' || !in_array($remote, $trusted, true) || $forwarded === '') return $remote;
    $chain = array_map('trim', explode(',', $forwarded));
    for ($i = count($chain) - 1; $i >= 0; $i--) {   // from the nearest hop; the first one that is not a trusted proxy is the client
        if (filter_var($chain[$i], FILTER_VALIDATE_IP) && !in_array($chain[$i], $trusted, true)) return $chain[$i];
    }
    return $remote;
}

/** A routable internet address: not private, loopback, link-local, reserved or carrier-grade NAT (100.64.0.0/10). */
function is_public_ip(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    return !ip_matches($ip, '100.64.0.0/10') && !ip_matches($ip, '169.254.0.0/16') && !ip_matches($ip, 'fe80::/10') && !ip_matches($ip, '::1');
}

/** Asks an outside service for this server's public IP (what whatismyipaddress.com would show). */
function lookup_public_ip(): ?string
{
    foreach (PUBLIC_IP_SERVICES as $url) {
        $body = false;
        if (function_exists('curl_init')) {
            $c = curl_init($url);
            curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_FOLLOWLOCATION => false]);
            $body = curl_exec($c);
            curl_close($c);
        } elseif (ini_get('allow_url_fopen')) {
            $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 3]]));
        }
        $ip = is_string($body) ? trim($body) : '';
        if (is_public_ip($ip)) return $ip;
    }
    return null;
}

/**
 * The public IP of this server's network, cached so pages stay fast. $fresh forces a new lookup (used at sign-in,
 * because a home or office connection can change its public IP). If the lookup fails, the last known value is kept.
 */
function server_public_ip(bool $fresh = false): ?string
{
    $cached = setting_get('public_ip');
    [$ip, $at] = array_pad(explode('|', $cached, 2), 2, '0');
    $age = time() - (int) $at;
    if ($ip !== '' && is_public_ip($ip) && ($age < ($fresh ? 30 : 600))) return $ip;
    if (time() - (int) setting_get('public_ip_fail', '0') < 60) return is_public_ip($ip) ? $ip : null;   // do not hammer a dead connection
    $found = lookup_public_ip();
    if ($found === null) {
        setting_set('public_ip_fail', (string) time());
        return is_public_ip($ip) ? $ip : null;
    }
    setting_set('public_ip', $found . '|' . time());
    return $found;
}

/** Last known public IP without any network call (null if never looked up). */
function public_ip_cached(): ?string
{
    $ip = explode('|', setting_get('public_ip'), 2)[0];
    return is_public_ip($ip) ? $ip : null;
}

/**
 * Works out who is really connecting. Returns [address, how]. how = cloudflare, proxy, direct or untrusted (see below).
 *  - From a Cloudflare edge address: the CF-Connecting-IP header (how = "cloudflare").
 *  - From this server itself (a tunnel such as cloudflared, or nginx/Apache in front) or a proxy in TRUSTED_PROXIES:
 *    CF-Connecting-IP, X-Real-IP or X-Forwarded-For (how = "proxy").
 *  - Anything else: the connecting address itself. Those headers are ignored, because anyone can type them.
 * $server is $_SERVER (a parameter so it can be tested).
 */
/** Addresses allowed to tell us the visitor's address: TRUSTED_PROXIES in app/config.php plus the ones an administrator trusted on the IP Access Filter page. */
function trusted_proxy_list(): array
{
    static $list = null;
    if ($list === null) {
        $stored = array_filter(array_map('trim', explode(',', setting_get('trusted_proxies'))), fn ($a) => filter_var($a, FILTER_VALIDATE_IP));
        $list = array_values(array_unique(array_merge(TRUSTED_PROXIES, $stored)));
    }
    return $list;
}

function resolve_client(array $server): array
{
    $remote = (string) ($server['REMOTE_ADDR'] ?? '');
    $cf  = trim((string) ($server['HTTP_CF_CONNECTING_IP'] ?? ''));
    $xri = trim((string) ($server['HTTP_X_REAL_IP'] ?? ''));
    $xff = (string) ($server['HTTP_X_FORWARDED_FOR'] ?? '');
    $trusted = array_merge(['127.0.0.1', '::1'], trusted_proxy_list());

    foreach (CLOUDFLARE_RANGES as $range) {
        if (ip_matches($remote, $range)) {
            return filter_var($cf, FILTER_VALIDATE_IP) ? [$cf, 'cloudflare'] : [$remote, 'direct'];
        }
    }
    if (in_array($remote, $trusted, true)) {
        foreach ([$cf, $xri] as $h) if (filter_var($h, FILTER_VALIDATE_IP)) return [$h, 'proxy'];
        $p = pick_client_ip($remote, $xff, $trusted);
        if ($p !== $remote) return [$p, 'proxy'];
    }
    // An inside address (a tunnel or proxy on another machine, like 192.168.33.222) that passes visitor headers but is
    // not trusted: those headers cannot be believed, and the visitor is certainly not the server. Fail closed.
    if (!is_public_ip($remote) && ($cf !== '' || $xri !== '' || $xff !== '')) return [$remote, 'untrusted'];
    return [$remote, 'direct'];
}

function client_origin(): array
{
    static $o = null;
    return $o ??= resolve_client($_SERVER);
}

/** How the visitor's address was found: cloudflare, proxy, direct (a public address connected straight to the server) or network (an inside address, so the network's public IP is used). */
function client_source(): string
{
    [$addr, $how] = client_origin();
    return ($how === 'direct' && !is_public_ip($addr)) ? 'network' : $how;
}

/** The visitor's address as the server sees it (may be private, like 192.168.1.20 or 127.0.0.1). */
function local_ip(): string { return client_origin()[0]; }

/**
 * The visitor's PUBLIC IP address, the one a site like whatismyipaddress.com reports.
 * A visitor on the same network as the server (localhost, 192.168.x.x, 10.x.x.x) shares the network's public IP,
 * so for them it is looked up from the internet instead of reading the local address.
 * Returns null when it cannot be determined.
 */
function client_ip(bool $fresh = false): ?string
{
    static $memo = [];
    $key = (int) $fresh;
    if (array_key_exists($key, $memo)) return $memo[$key];
    $ip = local_ip();
    if (client_source() === 'untrusted') return $memo[$key] = null;   // never guess: the server's own public IP is not the visitor's
    return $memo[$key] = is_public_ip($ip) ? $ip : server_public_ip($fresh);
}

/* ---------- rules ---------- */

/** "203.0.113.7", "203.0.113.0/24" or an IPv6 address/range -> normalized rule, or an error. */
function ip_rule_normalize(string $in): string
{
    $in = trim($in);
    $bits = null;
    if (str_contains($in, '/')) {
        [$in, $b] = explode('/', $in, 2);
        if (!ctype_digit($b)) throw new UserError('The range after “/” must be a number.');
        $bits = (int) $b;
    }
    $bin = filter_var($in, FILTER_VALIDATE_IP) ? @inet_pton($in) : false;
    if ($bin === false) throw new UserError('That is not a valid IP address. Example: 203.0.113.7');
    $max = strlen($bin) * 8;
    if ($bits !== null && ($bits < 0 || $bits > $max)) throw new UserError("The range must be 0 to $max for that kind of address.");
    if ($bits === 0) throw new UserError('A /0 range would allow every address. Use a smaller range.');
    $ip = inet_ntop($bin);
    if ($ip === '0.0.0.0' || $ip === '::' || ip_matches($ip, '224.0.0.0/4') || ip_matches($ip, 'ff00::/8') || $ip === '255.255.255.255') {
        throw new UserError('That address cannot be used. Enter a device or network address, like 203.177.127.150 or 192.168.1.0/24.');
    }
    if ($bits !== null && $bits < (strlen($bin) === 4 ? 8 : 16)) throw new UserError('That range is too wide. Use a smaller range (IPv4 /8 or narrower).');
    return ($bits === null || $bits === $max) ? $ip : "$ip/$bits";
}

function ip_matches(string $ip, string $rule): bool
{
    [$base, $bits] = array_pad(explode('/', $rule, 2), 2, null);
    $a = @inet_pton($ip);
    $b = @inet_pton($base);
    if ($a === false || $b === false) return false;
    // An IPv4 address that arrives in IPv6 form (::ffff:1.2.3.4) is treated as IPv4.
    if (strlen($a) === 16 && str_starts_with($a, "\0\0\0\0\0\0\0\0\0\0\xff\xff")) $a = substr($a, 12);
    if (strlen($a) !== strlen($b)) return false;
    $bits = $bits === null ? strlen($a) * 8 : (int) $bits;
    $full = intdiv($bits, 8);
    if (substr($a, 0, $full) !== substr($b, 0, $full)) return false;
    $rest = $bits % 8;
    if ($rest === 0) return true;
    $mask = (0xFF << (8 - $rest)) & 0xFF;
    return (ord($a[$full]) & $mask) === (ord($b[$full]) & $mask);
}

/* ---------- state ---------- */

function setting_get(string $name, string $default = ''): string
{
    $v = ipf_run('SELECT value FROM inv_settings WHERE name = ?', [$name])->fetchColumn();
    return $v === false ? $default : (string) $v;
}

function setting_set(string $name, string $value): void
{
    ipf_run('INSERT INTO inv_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$name, $value]);
}

function ip_filter_enabled(): bool
{
    static $on = null;
    return $on ??= setting_get('ip_filter') === '1';
}

function ip_allowed(?string $ip): bool
{
    if ($ip === null) return false;
    foreach (ipf_run('SELECT rule FROM inv_ip_allow')->fetchAll(PDO::FETCH_COLUMN) as $rule) {
        if (ip_matches($ip, $rule)) return true;
    }
    return false;
}

function ip_exempt(int $userId): bool
{
    return (bool) ipf_run('SELECT 1 FROM inv_ip_exempt WHERE user_id = ?', [$userId])->fetchColumn();
}

/** Does any rule in $rules cover $ip? */
function ip_in_rules(?string $ip, array $rules): bool
{
    if ($ip === null) return false;
    foreach ($rules as $rule) if (ip_matches($ip, $rule)) return true;
    return false;
}

/**
 * Is this visitor covered by the allow list? The public IP is ALWAYS required to be allowed, and only then is the
 * local address looked at:
 *  1. The visitor's public IP must match a PUBLIC rule (203.177.127.150, 203.0.113.0/24). No public match = blocked,
 *     whatever the local address is. A list with only local rules therefore allows nobody.
 *  2. Then, if the list has LOCAL rules (192.168.1.0/24, 127.0.0.1) and the visitor is on a local network, their
 *     local address must match one of them too, so it narrows down which devices of an allowed network may sign in.
 * A visitor whose address is already public (for example through Cloudflare) has no separate local address,
 * so for them only step 1 applies.
 */
function ip_rule_allows(?string $public = null): bool
{
    $pubRules = $locRules = [];
    foreach (ipf_run('SELECT rule FROM inv_ip_allow')->fetchAll(PDO::FETCH_COLUMN) as $rule) {
        if (is_public_ip(explode('/', $rule)[0])) $pubRules[] = $rule; else $locRules[] = $rule;
    }
    if (!$pubRules) return false;                                                     // no public rule: nobody is authorized
    if (!ip_in_rules($public ?? client_ip(), $pubRules)) return false;                // 1. public IP first
    $local = local_ip();
    if ($locRules && !is_public_ip($local) && !ip_in_rules($local, $locRules)) return false;  // 2. then the local address
    return true;
}

/** May this account use the system from this connection right now? */
function connection_authorized(array $user, ?string $ip = null): bool
{
    if (!ip_filter_enabled()) return true;
    return ip_exempt((int) $user['id']) || ip_rule_allows($ip);
}

/** For the logs and warnings: the public IP, plus the local address when it differs ("203.0.113.5 (local 192.168.1.20)"). */
function ip_label(?string $public = null): string
{
    $local = local_ip();
    // With the filter off nothing depends on the public IP, so never wait for the internet just to write a log line.
    $public ??= is_public_ip($local) ? $local : (client_source() === 'untrusted' ? null : (ip_filter_enabled() ? client_ip() : public_ip_cached()));
    if ($public === null) return "unknown public IP (local $local)";
    return $public === $local ? $public : "$public (local $local)";
}

/* ---------- sign-in log (the person is not signed in yet, so the user is passed in) ---------- */

function log_signin(array $user, string $action, string $details): void
{
    db_insert('inv_logs', [
        'actor_id' => (int) $user['id'],
        'action'   => $action,
        'details'  => mb_substr($details, 0, 500),
    ]);
}

/* ---------- administrator actions ---------- */

/** Refuses a change that would shut the administrator out of the system. */
function ip_guard_self(): void
{
    $me = current_user();
    if (ip_filter_enabled_now() && !ip_exempt((int) $me['id']) && !ip_rule_allows()) {
        throw new UserError('That would lock you out: your own public IP (' . (client_ip() ?? 'unknown') . ') would no longer be authorized. Add your address or whitelist your account first.');
    }
}

function ip_filter_enabled_now(): bool { return setting_get('ip_filter') === '1'; }

function ip_filter_toggle(bool $on): void
{
    db_transaction(function () use ($on) {
        setting_set('ip_filter', $on ? '1' : '0');
        ip_guard_self();
        log_action($on ? 'ipfilter_on' : 'ipfilter_off', $on ? 'IP Access Filter turned on' : 'IP Access Filter turned off');
    });
    flash($on ? 'IP Access Filter is on.' : 'IP Access Filter is off.');
}

function ip_rule_add(): void
{
    $rule  = ip_rule_normalize(post('rule'));
    $label = field('label', 'Label', 100, false);
    db_transaction(function () use ($rule, $label) {
        if (ipf_run('SELECT 1 FROM inv_ip_allow WHERE rule = ?', [$rule])->fetchColumn()) throw new UserError('That address is already in the list.');
        db_insert('inv_ip_allow', ['rule' => $rule, 'label' => $label, 'created_by' => current_user()['id']]);
        log_action('ip_added', "Authorized $rule" . ($label !== '' ? " ($label)" : ''));
    });
    flash("$rule authorized.");
}

function ip_rule_delete(int $id): void
{
    db_transaction(function () use ($id) {
        $row = ipf_run('SELECT * FROM inv_ip_allow WHERE id = ? FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC) ?: throw new UserError('That address was already removed.');
        ipf_run('DELETE FROM inv_ip_allow WHERE id = ?', [$id]);
        ip_guard_self();
        log_action('ip_removed', "Removed {$row['rule']}" . ($row['label'] !== '' ? " ({$row['label']})" : ''));
    });
    flash('Address removed.');
}

/** Trust (or stop trusting) the address your tunnel or reverse proxy connects from, so the visitor addresses it passes on are believed. */
function proxy_trust(string $action, string $addr): void
{
    if (!filter_var($addr, FILTER_VALIDATE_IP)) throw new UserError('That is not a valid address.');
    $now = array_values(array_filter(array_map('trim', explode(',', setting_get('trusted_proxies')))));
    if ($action === 'trust') {
        if (client_source() !== 'untrusted' || $addr !== ($_SERVER['REMOTE_ADDR'] ?? '')) throw new UserError('Only the address you are connecting through right now can be trusted from here.');
        if (!in_array($addr, $now, true)) $now[] = $addr;
        setting_set('trusted_proxies', implode(',', $now));
        log_action('proxy_trusted', "Trusted $addr as the tunnel / reverse proxy that passes on visitor addresses");
        flash("$addr is now trusted. Visitor addresses passed on by it are used.");
    } else {
        $me = current_user();
        if ($addr === ($_SERVER['REMOTE_ADDR'] ?? '') && !ip_exempt((int) $me['id'])) throw new UserError('You are connecting through this address. Whitelist your account first, or you would be locked out.');
        setting_set('trusted_proxies', implode(',', array_diff($now, [$addr])));
        log_action('proxy_untrusted', "Stopped trusting $addr as a tunnel / reverse proxy");
        flash("$addr is no longer trusted.");
    }
}

function ip_exempt_set(int $userId, bool $on): void
{
    $u = db_find('inv_users', $userId) ?: throw new UserError('That account does not exist.');
    db_transaction(function () use ($u, $userId, $on) {
        if ($on) ipf_run('INSERT IGNORE INTO inv_ip_exempt (user_id) VALUES (?)', [$userId]);
        else     ipf_run('DELETE FROM inv_ip_exempt WHERE user_id = ?', [$userId]);
        ip_guard_self();
        log_action($on ? 'ip_whitelisted' : 'ip_unwhitelisted', ($on ? 'Whitelisted ' : 'Removed whitelist of ') . $u['userid'] . ' (can sign in from anywhere: ' . ($on ? 'yes' : 'no') . ')');
    });
    flash($on ? "{$u['userid']} can now sign in from anywhere." : "{$u['userid']} must now sign in from an authorized address.");
}
