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
