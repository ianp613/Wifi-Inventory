<?php
require __DIR__ . '/../app/bootstrap.php';
require_login('logs.view');

$tab = query('tab') === 'system' ? 'system' : 'consumables';

$consumable = [
    'restock' => 'Restock', 'claimed' => 'Claimed', 'adjustment' => 'Count correction',
    'requested' => 'Requested', 'approved' => 'Approved', 'declined' => 'Declined',
    'item_added' => 'Item added', 'item_edited' => 'Item edited', 'item_archived' => 'Item archived',
];
$system = [
    'equipment_added' => 'Equipment added', 'equipment_edited' => 'Equipment edited', 'equipment_deleted' => 'Equipment deleted',
    'location_added' => 'Location added', 'location_removed' => 'Location removed',
];
if (can('equipment.credentials')) $system['credentials_viewed'] = 'Login viewed';
$system['logs_cleared'] = 'Logs cleared';
if (can('logs.clear')) $system['logs_clear_failed'] = 'Clear logs: wrong password';
// Account activity is shown only to those who manage accounts.
if (can('users.manage')) {
    $system += [
        'user_added' => 'Account added', 'user_edited' => 'Account edited', 'password_reset' => 'Password reset',
        'user_enabled' => 'Account reactivated', 'user_disabled' => 'Account deactivated',
        'login' => 'Signed in', 'login_blocked' => 'Sign-in blocked (IP)', 'login_failed' => 'Failed sign-in',
        'ipfilter_on' => 'IP filter on', 'ipfilter_off' => 'IP filter off', 'ip_added' => 'IP authorized', 'ip_removed' => 'IP removed',
        'ip_whitelisted' => 'Account whitelisted', 'ip_unwhitelisted' => 'Whitelist removed',
        'proxy_trusted' => 'Proxy trusted', 'proxy_untrusted' => 'Proxy trust removed',
    ];
}
$actions = $tab === 'system' ? $system : $consumable;
// "All equipment activity" in one choice.
$groups = $tab === 'system' ? ['equipment' => ['Equipment (all activity)', ['equipment_added', 'equipment_edited', 'equipment_deleted', 'credentials_viewed', 'location_added', 'location_removed']]] : [];

handle_post(function (string $action) {
    require_permission('logs.clear');
    if ($action !== 'clear') throw new UserError('Unknown action.');
    logs_clear();
}, 'logs.php?tab=' . $tab);

$action = isset($actions[query('action')]) || isset($groups[query('action')]) ? query('action') : '';
$date = fn(string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
$from = $date(query('from'));
$to   = $date(query('to'));

$allowed = $action === '' ? array_keys($actions) : (isset($groups[$action]) ? array_values(array_intersect($groups[$action][1], array_keys($actions))) : [$action]);
$where  = ['l.action IN (' . implode(',', array_fill(0, count($allowed), '?')) . ')'];
$params = $allowed;
if ($from !== '') { $where[] = 'l.created_at >= ?'; $params[] = $from; }
if ($to !== '')   { $where[] = 'l.created_at < DATE_ADD(?, INTERVAL 1 DAY)'; $params[] = $to; }

$rows = db_run(
    'SELECT l.*, i.name AS item, u.first_name, u.middle_name, u.last_name
       FROM inv_logs l
       JOIN inv_users u ON u.id = l.actor_id
  LEFT JOIN inv_items i ON i.id = l.item_id
      WHERE ' . implode(' AND ', $where) . ' ORDER BY l.created_at DESC, l.id DESC LIMIT 1000', $params
)->fetchAll(PDO::FETCH_ASSOC);

page_start('Logs', 'logs');
?>
<nav class="seg" aria-label="Log type">
  <a href="logs.php?tab=consumables"<?= $tab === 'consumables' ? ' class="active" aria-current="page"' : '' ?>><?= icon('stock') ?>Consumables</a>
  <a href="logs.php?tab=system"<?= $tab === 'system' ? ' class="active" aria-current="page"' : '' ?>><?= icon('equipment') ?>Equipment &amp; system</a>
</nav>
<form method="get" class="card filters">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <label>Action<select name="action" data-autosubmit><option value="">All actions</option>
    <?php foreach ($groups as $k => [$gl]): ?><option value="<?= $k ?>"<?= $k === $action ? ' selected' : '' ?>><?= e($gl) ?></option><?php endforeach; ?>
    <?php foreach ($actions as $k => $v): ?><option value="<?= $k ?>"<?= $k === $action ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select></label>
  <label>From<input type="date" name="from" value="<?= e($from) ?>" data-autosubmit></label>
  <label>To<input type="date" name="to" value="<?= e($to) ?>" data-autosubmit></label>
  <a class="btn" href="logs.php?tab=<?= e($tab) ?>">Reset</a>
</form>
<section class="card" data-table>
  <div class="toolbar"><input type="search" placeholder="Search logs…" aria-label="Search logs" data-search><span class="muted small">Newest 1,000 entries</span>
    <?php if (can('logs.clear')): ?><button class="btn danger" data-open="d-clear" data-label="" data-range="7"><?= $tab === 'system' ? 'Clear equipment &amp; system logs…' : 'Clear consumable logs…' ?></button><?php endif; ?></div>
  <div class="scroll">
  <table>
    <thead><tr><th data-sort>Date</th><th data-sort>By</th><th data-sort>Action</th><th data-sort>Item</th><th data-sort class="num">Change</th><th data-sort class="num">Stock after</th><th>Details</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $c = (int) $r['qty_change']; ?>
      <tr>
        <td class="nowrap"><?= e(substr($r['created_at'], 0, 16)) ?></td>
        <td><?= e(full_name($r)) ?></td>
        <td><?= e($actions[$r['action']] ?? $r['action']) ?></td>
        <td><?= e($r['item'] ?? '—') ?></td>
        <td class="num <?= $c > 0 ? 'plus' : ($c < 0 ? 'minus' : '') ?>" data-value="<?= $c ?>"><?= $c > 0 ? "+$c" : ($c ?: '—') ?></td>
        <td class="num"><?= e($r['stock_after'] ?? '—') ?></td>
        <td><?= e($r['details']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if (!$rows): ?><p class="empty">No log entries match.</p><?php endif; ?>
  <div class="pager" data-pager></div>
</section>
<?php
if (can('logs.clear')) {
    dialog_start('d-clear', $tab === 'system' ? 'Clear equipment & system logs' : 'Clear consumable logs', 'clear'); ?>
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <?php if ($tab === 'consumables'): ?>
    <p><strong>These are your stock history.</strong> Clearing them permanently removes the restock, claim, request and item records shown here. This cannot be undone.</p>
    <?php else: ?>
    <p>Permanently deletes equipment, account, sign-in and settings log entries. Consumable logs are not touched. This cannot be undone.</p>
    <?php endif; ?>
    <p class="muted small">A record of who cleared what, and when, is kept in the Equipment &amp; system tab.</p>
    <label>What to clear<select name="range">
      <option value="today">Today</option>
      <option value="7">Last 7 days</option>
      <option value="30">Last 30 days</option>
      <option value="all">Clear all</option>
    </select></label>
    <p class="muted small">"Last 7 days" removes entries from the past 7 days and keeps older ones.</p>
    <label>Your password<input type="password" name="password" required autocomplete="current-password" placeholder="Confirm with your password"></label>
    <?php dialog_end('Clear', 'danger');
}
page_end();
