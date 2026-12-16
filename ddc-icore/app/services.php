<?php
/** Every change to stock, requests and accounts goes through here and is logged. */

function log_action(string $action, string $details, ?int $itemId = null, int $change = 0, ?int $after = null): void
{
    db_insert('inv_logs', [
        'actor_id'    => current_user()['id'],
        'action'      => $action,
        'item_id'     => $itemId,
        'qty_change'  => $change,
        'stock_after' => $after,
        'details'     => mb_substr($details, 0, 500),
    ]);
}

/** Items with the quantity already promised to approved, unclaimed requests. */
function items_with_reserved(): array
{
    return db_run(
        "SELECT i.*, COALESCE(SUM(r.quantity), 0) AS reserved
           FROM inv_items i
           LEFT JOIN inv_requests r ON r.item_id = i.id AND r.status = 'approved'
          WHERE i.is_archived = 0
          GROUP BY i.id
          ORDER BY i.name"
    )->fetchAll(PDO::FETCH_ASSOC);
}

function lock_item(int $id): array
{
    $item = db_run('SELECT * FROM inv_items WHERE id = ? AND is_archived = 0 FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC);
    if (!$item) throw new UserError('That item no longer exists.');
    return $item;
}

function reserved_qty(int $itemId): int
{
    return (int) db_run("SELECT COALESCE(SUM(quantity),0) FROM inv_requests WHERE item_id = ? AND status = 'approved'", [$itemId])->fetchColumn();
}

/* ---------- items ---------- */

function item_input(int $ignoreId = 0): array
{
    $data = [
        'name'             => field('name', 'Item name', 120),
        'measurement_type' => post('measurement_type'),
        'unit'             => post('unit'),
        'restock_point'    => int_field('restock_point', 'Restock point'),
    ];
    $units = MEASUREMENTS[$data['measurement_type']] ?? throw new UserError('Please select measurement.');
    if (!in_array($data['unit'], $units, true)) throw new UserError('Please select a unit for that measurement.');
    foreach (db_where('inv_items', 'name', $data['name']) as $row) {
        if ((int) $row['id'] !== $ignoreId) {
            throw new UserError($row['is_archived'] ? 'An archived item already uses that name.' : 'That item already exists.');
        }
    }
    return $data;
}

function item_create(): void
{
    $data  = item_input();
    $stock = int_field('stock', 'Opening stock');
    db_transaction(function () use ($data, $stock) {
        $id = db_insert('inv_items', $data + ['stock' => $stock]);
        log_action('item_added', "Added {$data['name']}", $id, $stock, $stock);
    });
    flash("{$data['name']} added.");
}

function item_edit(int $id): void
{
    $data = item_input($id);
    db_transaction(function () use ($id, $data) {
        $old = lock_item($id);
        $changes = [];
        foreach ($data as $k => $v) {
            if ((string) $old[$k] !== (string) $v) $changes[] = str_replace('_', ' ', $k) . ": '{$old[$k]}' → '$v'";
        }
        if (!$changes) return;
        db_modify('inv_items', $id, $data);
        log_action('item_edited', "{$old['name']}: " . implode('; ', $changes), $id, 0, (int) $old['stock']);
    });
    flash('Item saved.');
}

function item_restock(int $id): void
{
    $qty  = int_field('quantity', 'Quantity', 1);
    $note = field('note', 'Note', 200, false);
    db_transaction(function () use ($id, $qty, $note) {
        $item  = lock_item($id);
        $after = $item['stock'] + $qty;
        db_modify('inv_items', $id, ['stock' => $after]);
        log_action('restock', $note !== '' ? $note : 'Restocked', $id, $qty, $after);
    });
    flash('Stock added.');
}

function item_adjust(int $id): void
{
    $new    = int_field('stock', 'Actual count');
    $reason = field('note', 'Reason', 200);
    db_transaction(function () use ($id, $new, $reason) {
        $item = lock_item($id);
        if ($new < reserved_qty($id)) {
            throw new UserError('The count is lower than the quantity already approved. Decline some approved requests first.');
        }
        db_modify('inv_items', $id, ['stock' => $new]);
        log_action('adjustment', $reason, $id, $new - $item['stock'], $new);
    });
    flash('Stock count corrected.');
}

function item_archive(int $id): void
{
    db_transaction(function () use ($id) {
        $item = lock_item($id);
        $open = db_run("SELECT COUNT(*) FROM inv_requests WHERE item_id = ? AND status IN ('pending','approved')", [$id])->fetchColumn();
        if ($open) throw new UserError('This item still has open requests. Finish or decline them first.');
        db_modify('inv_items', $id, ['is_archived' => 1]);
        log_action('item_archived', "Archived {$item['name']}", $id, 0, (int) $item['stock']);
    });
    flash('Item archived. Its history is kept.');
}

/* ---------- requests ---------- */

function request_create(int $itemId): void
{
    $qty     = int_field('quantity', 'Quantity', 1);
    $remarks = field('remarks', 'Remarks', 255);
    db_transaction(function () use ($itemId, $qty, $remarks) {
        $item      = lock_item($itemId);
        $available = $item['stock'] - reserved_qty($itemId);
        if ($qty > $available) throw new UserError("Only $available " . unit_abbr($item['unit']) . " available.");
        db_insert('inv_requests', [
            'user_id' => current_user()['id'], 'item_id' => $itemId,
            'quantity' => $qty, 'remarks' => $remarks,
        ]);
        log_action('requested', "Requested $qty " . unit_abbr($item['unit']) . ": $remarks", $itemId, 0, (int) $item['stock']);
    });
    flash('Request sent for approval.');
}

/** $step is approve, decline or claim. Stock is deducted only on claim. */
function request_step(int $requestId, string $step): void
{
    $note = field('note', 'Note', 255, false);
    // Looked up before the transaction so the item can be locked first.
    $found = db_find('inv_requests', $requestId) ?? throw new UserError('Request not found.');

    db_transaction(function () use ($requestId, $step, $note, $found) {
        $item = lock_item((int) $found['item_id']);
        $req  = db_run('SELECT * FROM inv_requests WHERE id = ? FOR UPDATE', [$requestId])->fetch(PDO::FETCH_ASSOC);
        $qty  = (int) $req['quantity'];
        $who  = full_name(db_find('inv_users', (int) $req['user_id']));
        $now  = date('Y-m-d H:i:s');
        $stale = 'That request was already processed.';

        if ($step === 'approve') {
            if ($req['status'] !== 'pending') throw new UserError($stale);
            $available = $item['stock'] - reserved_qty((int) $item['id']);
            if ($qty > $available) throw new UserError("Not enough stock: only $available " . unit_abbr($item['unit']) . " available. Restock first.");
            db_modify('inv_requests', $requestId, ['status' => 'approved', 'decided_by' => current_user()['id'], 'decided_at' => $now, 'decision_note' => $note]);
            log_action('approved', "Approved $qty for $who", (int) $item['id'], 0, (int) $item['stock']);
        } elseif ($step === 'decline') {
            if (!in_array($req['status'], ['pending', 'approved'], true)) throw new UserError($stale);
            db_modify('inv_requests', $requestId, ['status' => 'declined', 'decided_by' => current_user()['id'], 'decided_at' => $now, 'decision_note' => $note]);
            log_action('declined', "Declined $qty for $who" . ($note !== '' ? ": $note" : ''), (int) $item['id'], 0, (int) $item['stock']);
        } elseif ($step === 'claim') {
            if ($req['status'] !== 'approved') throw new UserError($stale);
            if ($qty > $item['stock']) throw new UserError('Not enough stock on hand.');
            $after = $item['stock'] - $qty;
            db_modify('inv_items', (int) $item['id'], ['stock' => $after]);
            db_modify('inv_requests', $requestId, ['status' => 'claimed', 'claimed_at' => $now]);
            log_action('claimed', "Claimed by $who", (int) $item['id'], -$qty, $after);
        } else {
            throw new UserError('Unknown action.');
        }
    });
    flash(['approve' => 'Request approved.', 'decline' => 'Request declined.', 'claim' => 'Marked as claimed and stock deducted.'][$step]);
}

/* ---------- users ---------- */

function new_password(): string
{
    $p = $_POST['password'] ?? '';
    if (!is_string($p) || mb_strlen($p) < MIN_PASSWORD) throw new UserError('Password must be at least ' . MIN_PASSWORD . ' characters.');
    if (strlen($p) > 200) throw new UserError('Password is too long.');
    return password_hash($p, PASSWORD_ARGON2ID);
}

function user_input(int $ignoreId = 0): array
{
    $data = [
        'userid'      => field('userid', 'User ID', 30),
        'first_name'  => field('first_name', 'First name', 60),
        'middle_name' => field('middle_name', 'Middle name', 60, false),
        'last_name'   => field('last_name', 'Last name', 60),
        'email'       => field('email', 'Email', 120, false),
        'privilege'   => post('privilege'),
    ];
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $data['userid'])) throw new UserError('User ID may only use letters, numbers, dot, dash and underscore.');
    if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) throw new UserError('Enter a valid email address.');
    if (!isset(ROLES[$data['privilege']]))                   throw new UserError('Choose a privilege.');
    // Email may be blank or shared (e.g. a team mailbox); only the User ID must be unique.
    foreach (db_where('inv_users', 'userid', $data['userid']) as $row) {
        if ((int) $row['id'] !== $ignoreId) throw new UserError('User ID is already in use.');
    }
    return $data;
}

function user_create(): void
{
    $data = user_input();
    $hash = new_password();
    db_transaction(function () use ($data, $hash) {
        db_insert('inv_users', $data + ['password' => $hash]);
        log_action('user_added', "Added account {$data['userid']} ({$data['privilege']})");
    });
    flash('Account created.');
}

function user_edit(int $id): void
{
    $old  = db_find('inv_users', $id) ?? throw new UserError('Account not found.');
    $data = user_input($id);
    if ($id === (int) current_user()['id'] && $data['privilege'] !== 'administrator') {
        throw new UserError('You cannot remove your own administrator privilege.');
    }
    db_transaction(function () use ($id, $data, $old) {
        db_modify('inv_users', $id, $data);
        $role = $old['privilege'] !== $data['privilege'] ? " (privilege {$old['privilege']} → {$data['privilege']})" : '';
        log_action('user_edited', "Edited account {$data['userid']}$role");
    });
    flash('Account saved.');
}

function user_reset_password(int $id): void
{
    $user = db_find('inv_users', $id) ?? throw new UserError('Account not found.');
    $hash = new_password();
    db_transaction(function () use ($id, $hash, $user) {
        db_modify('inv_users', $id, ['password' => $hash, 'failed_attempts' => 0, 'locked_until' => null]);
        log_action('password_reset', "Reset password for {$user['userid']}");
    });
    if ($id === (int) current_user()['id']) $_SESSION['pwh'] = hash('sha256', $hash);
    flash("Password reset for {$user['userid']}.");
}

function user_set_active(int $id, int $active): void
{
    $user = db_find('inv_users', $id) ?? throw new UserError('Account not found.');
    if ($id === (int) current_user()['id']) throw new UserError('You cannot deactivate your own account.');
    db_transaction(function () use ($id, $active, $user) {
        db_modify('inv_users', $id, ['is_active' => $active]);
        log_action($active ? 'user_enabled' : 'user_disabled', ($active ? 'Reactivated ' : 'Deactivated ') . $user['userid']);
    });
    flash($active ? 'Account reactivated.' : 'Account deactivated.');
}

/* ---------- equipment ---------- */

/** Device passwords must be readable again, so they are encrypted (AES-256-GCM), not hashed. The key lives in app/secret.key. */
function secret_key(): string
{
    $file = __DIR__ . '/secret.key';
    if (!is_file($file)) {
        $fh = @fopen($file, 'x');
        if (!$fh) throw new UserError('Cannot create app/secret.key. Make the app folder writable.');
        fwrite($fh, bin2hex(random_bytes(32)));
        fclose($fh);
        @chmod($file, 0600);
    }
    $key = hex2bin(trim((string) file_get_contents($file)));
    if ($key === false || strlen($key) !== 32) throw new UserError('app/secret.key is damaged.');
    return $key;
}

function encrypt_secret(string $plain): string
{
    if ($plain === '') return '';
    if (!function_exists('openssl_encrypt')) throw new UserError('The PHP openssl extension is needed to store device passwords.');
    $iv = random_bytes(12);
    $ct = openssl_encrypt($plain, 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}

function decrypt_secret(string $blob): string
{
    if ($blob === '') return '';
    $raw = base64_decode($blob, true) ?: '';
    $plain = strlen($raw) > 28 ? openssl_decrypt(substr($raw, 28), 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)) : false;
    if ($plain === false) throw new UserError('The saved password cannot be read (was app/secret.key replaced?). Edit the equipment and enter it again.');
    return $plain;
}

/** A building, room or project taken from its dropdown, or typed in when "Others" was chosen. */
function place_part(string $key, string $label, bool $required): string
{
    $v = post($key);
    if ($v === PLACE_OTHER) $v = post($key . '_other');
    if ($required && $v === '') throw new UserError("$label is required.");
    if (mb_strlen($v) > 100) throw new UserError("$label must be 100 characters or fewer.");
    return $v;
}

function place_input(): array
{
    return [
        'building' => place_part('building', 'Building', true),
        'room'     => place_part('room', 'Room', true),
        'project'  => place_part('project', 'Project', false),
    ];
}

function place_save(int $equipmentId, array $p): void
{
    db_run('INSERT INTO inv_equipment_place (equipment_id, building, room, project) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE building = VALUES(building), room = VALUES(room), project = VALUES(project)',
        [$equipmentId, $p['building'], $p['room'], $p['project']]);
}

function equipment_input(int $ignoreId = 0): array
{
    $cat = post('category');
    if (!isset(EQUIPMENT_CATEGORIES[$cat])) throw new UserError('Choose a category.');
    $status = post('status');
    if (!in_array($status, EQUIPMENT_STATUSES, true)) throw new UserError('Choose a status.');

    $d = [
        'category'    => $cat,
        'name'        => field('name', 'Name', 120),
        'type'        => field('type', 'Type', 60),
        'brand'       => field('brand', 'Brand', 60, false),
        'model'       => field('model', 'Model', 80, false),
        'serial_no'   => field('serial_no', 'Serial no.', 80, false),
        'status'      => $status,
        'quantity'    => 1,
        'location'    => '',   // filled in below from building / room / project
        'assigned_to' => field('assigned_to', 'Assigned to', 120, false),
        'remarks'     => field('remarks', 'Remarks', 500, false),
        'ip_address' => '', 'mac_address' => '', 'vlan' => '', 'mgmt_port' => null, 'mgmt_protocol' => '', 'firmware' => '', 'username' => '',
    ];
    $d['place'] = place_input();
    $d['location'] = mb_substr(implode(' › ', array_filter($d['place'])), 0, 120);
    if ($cat === 'unmanageable') {
        $d['quantity'] = int_field('quantity', 'Quantity', 1, 100000);
        return $d;
    }

    // Manageable devices: network details.
    $ip = post('ip_address');
    if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP)) throw new UserError('IP address is not valid.');
    $d['ip_address'] = $ip;
    if ($ip !== '') {
        foreach (db_run('SELECT id, name FROM inv_equipment WHERE ip_address = ?', [$ip])->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ((int) $row['id'] !== $ignoreId) throw new UserError("That IP address is already used by {$row['name']}.");
        }
    }
    $mac = post('mac_address');
    if ($mac !== '') {
        $hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $mac));
        if (strlen($hex) !== 12 || preg_match('/[^0-9A-Fa-f:.\- ]/', $mac)) throw new UserError('MAC address must be like AA:BB:CC:DD:EE:FF.');
        $mac = implode(':', str_split($hex, 2));
    }
    $d['mac_address'] = $mac;
    $vlan = post('vlan');
    if ($vlan !== '' && !preg_match('/^\d{1,4}([ ,\-]+\d{1,4})*$/', $vlan)) throw new UserError('VLAN may only contain numbers, commas and dashes, like 1, 10, 20.');
    $d['vlan'] = mb_substr($vlan, 0, 60);
    $port = post('mgmt_port');
    $d['mgmt_port'] = $port === '' ? null : int_field('mgmt_port', 'Management port', 1, 65535);
    $proto = post('mgmt_protocol');
    if ($proto !== '' && !in_array($proto, MANAGEMENT_PROTOCOLS, true)) throw new UserError('Choose a management protocol.');
    $d['mgmt_protocol'] = $proto;
    $d['firmware'] = field('firmware', 'Firmware', 60, false);
    return $d;
}

function equipment_create(): void
{
    $d = equipment_input();
    if (can('equipment.credentials')) {
        $d['username'] = field('username', 'Username', 100, false);
        $d['password_enc'] = encrypt_secret((string) ($_POST['password'] ?? ''));
    }
    $place = $d['place']; unset($d['place']);
    db_transaction(function () use ($d, $place) {
        place_save(db_insert('inv_equipment', $d), $place);
        log_action('equipment_added', "Added {$d['category']} equipment {$d['name']} ({$d['type']}) at {$d['location']}; status {$d['status']}"
            . ($d['category'] === 'unmanageable' ? "; quantity {$d['quantity']}" : ($d['ip_address'] !== '' ? "; IP {$d['ip_address']}" : ''))
            . ($d['assigned_to'] !== '' ? "; assigned to {$d['assigned_to']}" : '') . (!empty($d['username']) ? '; login saved' : ''));
    });
    flash("{$d['name']} added.");
}

function equipment_edit(int $id): void
{
    $old = db_find('inv_equipment', $id) ?: throw new UserError('That equipment no longer exists.');
    $d = equipment_input($id);
    $pwChanged = false;
    if (can('equipment.credentials')) {
        $d['username'] = field('username', 'Username', 100, false);
        $pw = (string) ($_POST['password'] ?? '');
        if ($pw !== '') { $d['password_enc'] = encrypt_secret($pw); $pwChanged = true; }
        if ($d['category'] === 'unmanageable') { $d['username'] = ''; $d['password_enc'] = ''; }
    } else {
        unset($d['username']);   // supervisors cannot touch login details
        if ($d['category'] === 'unmanageable') $d['password_enc'] = '';
    }
    $place = $d['place']; unset($d['place']);
    $oldPlace = db_run('SELECT building, room, project FROM inv_equipment_place WHERE equipment_id = ?', [$id])->fetch(PDO::FETCH_ASSOC) ?: ['building' => '', 'room' => '', 'project' => ''];
    $changes = [];
    foreach ($d as $k => $v) {
        if ($k !== 'password_enc' && (string) ($old[$k] ?? '') !== (string) ($v ?? '')) $changes[] = str_replace('_', ' ', $k) . ": '" . ($old[$k] ?? '') . "' → '" . ($v ?? '') . "'";
    }
    if ($pwChanged) $changes[] = 'password changed';
    if ($place !== $oldPlace && !preg_grep('/^location:/', $changes)) $changes[] = "location: '{$old['location']}' → '{$d['location']}'";
    if (!$changes) { flash('No changes.'); return; }
    db_transaction(function () use ($id, $d, $old, $changes, $place) {
        db_modify('inv_equipment', $id, $d);
        place_save($id, $place);
        log_action('equipment_edited', "{$old['name']}: " . implode('; ', $changes));
    });
    flash('Equipment saved.');
}

function equipment_delete(int $id): void
{
    $old = db_find('inv_equipment', $id) ?: throw new UserError('That equipment was already deleted.');
    db_transaction(function () use ($id, $old) {
        db_run('DELETE FROM inv_equipment WHERE id = ?', [$id]);
        db_run('DELETE FROM inv_equipment_place WHERE equipment_id = ?', [$id]);
        log_action('equipment_deleted', "Deleted {$old['category']} equipment {$old['name']} ({$old['type']}) at {$old['location']}"
            . ($old['ip_address'] !== '' ? "; IP {$old['ip_address']}" : '') . ($old['category'] === 'unmanageable' ? "; quantity {$old['quantity']}" : ''));
    });
    flash("{$old['name']} deleted.");
}

/** Shows a device's login in a popup; every look is logged. */
function equipment_reveal(int $id): void
{
    $row = db_find('inv_equipment', $id) ?: throw new UserError('That equipment no longer exists.');
    $pw = decrypt_secret($row['password_enc']);
    log_action('credentials_viewed', "Viewed login of {$row['name']}");
    flash(json_encode([$row['name'], $row['username'], $pw], JSON_UNESCAPED_UNICODE), 'credential');
}

// ---- Locations: buildings with their rooms and projects (the choices in the equipment form) ----

/** [building => ['rooms' => [...], 'projects' => [...]]] in the order they were added. */
function location_catalog(): array
{
    $out = [];
    foreach (db_run('SELECT id, name FROM inv_buildings ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $out[$b['name']] = ['id' => (int) $b['id'], 'rooms' => [], 'projects' => []];
        $byId[(int) $b['id']] = $b['name'];
    }
    foreach (['rooms' => 'inv_building_rooms', 'projects' => 'inv_building_projects'] as $key => $table) {
        foreach (db_run("SELECT id, building_id, name FROM $table ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (isset($byId[(int) $r['building_id']])) $out[$byId[(int) $r['building_id']]][$key][] = ['id' => (int) $r['id'], 'name' => $r['name']];
        }
    }
    return $out;
}

/** One name per line, trimmed, without blanks or repeats. */
function name_lines(string $text, string $label): array
{
    $names = [];
    foreach (preg_split('/\R/u', $text) as $line) {
        $n = trim($line);
        if ($n === '') continue;
        if (mb_strlen($n) > 100) throw new UserError("$label \"" . mb_substr($n, 0, 30) . "…\" is longer than 100 characters.");
        $names[mb_strtolower($n)] ??= $n;
    }
    if (count($names) > 200) throw new UserError('That is too many at once (200 at most).');
    return array_values($names);
}

function location_kind(string $kind): array
{
    return match ($kind) {
        'room'    => ['inv_building_rooms', 'room'],
        'project' => ['inv_building_projects', 'project'],
        default   => throw new UserError('Unknown kind.'),
    };
}

function location_add_building(): void
{
    $name = field('name', 'Building name', 100);
    $rooms = name_lines(post('rooms'), 'Room');
    $projects = name_lines(post('projects'), 'Project');
    if (db_run('SELECT 1 FROM inv_buildings WHERE name = ?', [$name])->fetchColumn()) throw new UserError("There is already a building named $name.");
    db_transaction(function () use ($name, $rooms, $projects) {
        $id = db_insert('inv_buildings', ['name' => $name]);
        foreach ($rooms as $n) db_run('INSERT IGNORE INTO inv_building_rooms (building_id, name) VALUES (?, ?)', [$id, $n]);
        foreach ($projects as $n) db_run('INSERT IGNORE INTO inv_building_projects (building_id, name) VALUES (?, ?)', [$id, $n]);
        log_action('location_added', "Added building $name with " . count($rooms) . ' rooms and ' . count($projects) . ' projects');
    });
    flash("$name added.");
}

function location_add_items(int $buildingId, string $kind): void
{
    [$table, $word] = location_kind($kind);
    $b = db_find('inv_buildings', $buildingId) ?: throw new UserError('That building no longer exists.');
    $names = name_lines(post('names'), ucfirst($word));
    if (!$names) throw new UserError('Type at least one ' . $word . ', one per line.');
    $added = [];
    db_transaction(function () use ($table, $buildingId, $names, $b, $word, &$added) {
        foreach ($names as $n) {
            if (db_run("INSERT IGNORE INTO $table (building_id, name) VALUES (?, ?)", [$buildingId, $n])->rowCount()) $added[] = $n;
        }
        if ($added) log_action('location_added', "Added {$word}s to {$b['name']}: " . implode(', ', $added));
    });
    flash($added ? count($added) . " {$word}(s) added to {$b['name']}." : 'They were all in the list already.');
}

function location_remove_item(int $id, string $kind): void
{
    [$table, $word] = location_kind($kind);
    $row = db_run("SELECT t.name, b.name AS building FROM $table t JOIN inv_buildings b ON b.id = t.building_id WHERE t.id = ?", [$id])->fetch(PDO::FETCH_ASSOC)
        ?: throw new UserError('That was already removed.');
    db_transaction(function () use ($table, $id, $row, $word) {
        db_run("DELETE FROM $table WHERE id = ?", [$id]);
        log_action('location_removed', "Removed $word {$row['name']} from {$row['building']}");
    });
    flash("{$row['name']} removed.");
}

function location_delete_building(int $id): void
{
    $b = db_find('inv_buildings', $id) ?: throw new UserError('That building was already removed.');
    db_transaction(function () use ($id, $b) {
        db_run('DELETE FROM inv_building_rooms WHERE building_id = ?', [$id]);
        db_run('DELETE FROM inv_building_projects WHERE building_id = ?', [$id]);
        db_run('DELETE FROM inv_buildings WHERE id = ?', [$id]);
        log_action('location_removed', "Removed building {$b['name']} with its rooms and projects");
    });
    flash("{$b['name']} removed from the list.");
}

// ---- Clearing the logs (administrator, password required) ----

const LOG_CLEAR_RANGES = [
    'today' => ['Today', 'created_at >= CURDATE()'],
    '7'     => ['the last 7 days', 'created_at >= NOW() - INTERVAL 7 DAY'],
    '30'    => ['the last 30 days', 'created_at >= NOW() - INTERVAL 30 DAY'],
    'all'   => ['all logs', '1 = 1'],
];

/** Log entries about consumables: stock, requests and items. Everything else (equipment, accounts, sign-ins, settings) is "system". */
const CONSUMABLE_LOG_ACTIONS = ['restock', 'claimed', 'adjustment', 'requested', 'approved', 'declined', 'item_added', 'item_edited', 'item_archived'];

function logs_clear(): void
{
    $scope = post('tab') === 'system' ? 'system' : 'consumables';
    $in = "'" . implode("','", CONSUMABLE_LOG_ACTIONS) . "'";
    $scopeCond = $scope === 'consumables' ? "action IN ($in)" : "action NOT IN ($in)";
    $scopeName = $scope === 'consumables' ? 'consumable logs' : 'equipment and system logs';

    $me = current_user();
    $range = post('range');
    if (!isset(LOG_CLEAR_RANGES[$range])) throw new UserError('Choose what to clear.');
    $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if ($pw === '') throw new UserError('Enter your password to confirm.');

    // Too many wrong passwords in a short time: stop guessing.
    $recent = (int) db_run("SELECT COUNT(*) FROM inv_logs WHERE actor_id = ? AND action = 'logs_clear_failed' AND created_at >= NOW() - INTERVAL 10 MINUTE", [$me['id']])->fetchColumn();
    if ($recent >= 5) throw new UserError('Too many wrong passwords. Try again in a few minutes.');

    $hash = (string) db_run('SELECT password FROM inv_users WHERE id = ?', [$me['id']])->fetchColumn();
    if (!password_verify($pw, $hash)) {
        log_action('logs_clear_failed', "Wrong password when trying to clear $scopeName (" . LOG_CLEAR_RANGES[$range][0] . ') from ' . ip_label());
        throw new UserError('Wrong password. Nothing was cleared.');
    }
    [$label, $cond] = LOG_CLEAR_RANGES[$range];
    $removed = 0;
    db_transaction(function () use ($cond, $label, $scopeCond, $scopeName, &$removed) {
        $removed = db_run("DELETE FROM inv_logs WHERE ($cond) AND $scopeCond")->rowCount();
        // Written after the delete, so the record of who cleared what always stays (it is kept with the system logs).
        log_action('logs_cleared', "Cleared $scopeName: " . ($label === 'Today' ? 'today' : $label) . " ($removed entries removed) from " . ip_label());
    });
    flash($removed ? "$removed log entries cleared ($scopeName, $label)." : "No log entries to clear ($scopeName, $label).");
}
