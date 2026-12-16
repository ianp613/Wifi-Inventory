<?php
require __DIR__ . '/../app/bootstrap.php';
require_login('logs.view');

$actions = [
    'restock' => 'Restock', 'claimed' => 'Claimed', 'adjustment' => 'Count correction',
    'requested' => 'Requested', 'approved' => 'Approved', 'declined' => 'Declined',
    'item_added' => 'Item added', 'item_edited' => 'Item edited', 'item_archived' => 'Item archived',
    'equipment_added' => 'Equipment added', 'equipment_edited' => 'Equipment edited', 'equipment_deleted' => 'Equipment deleted', 'location_added' => 'Location added', 'location_removed' => 'Location removed',
];
if (can('equipment.credentials')) $actions['credentials_viewed'] = 'Login viewed';
// Account activity is shown only to those who manage accounts.
if (can('users.manage')) {
    $actions += [
        'user_added' => 'Account added', 'user_edited' => 'Account edited', 'password_reset' => 'Password reset',
        'user_enabled' => 'Account reactivated', 'user_disabled' => 'Account deactivated',
        'login' => 'Signed in', 'login_blocked' => 'Sign-in blocked (IP)', 'login_failed' => 'Failed sign-in',
        'ipfilter_on' => 'IP filter on', 'ipfilter_off' => 'IP filter off', 'ip_added' => 'IP authorized', 'ip_removed' => 'IP removed',
        'ip_whitelisted' => 'Account whitelisted', 'ip_unwhitelisted' => 'Whitelist removed',
    ];
}
$action = isset($actions[query('action')]) ? query('action') : '';
$date = fn(string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
$from = $date(query('from'));
$to   = $date(query('to'));

$allowed = $action !== '' ? [$action] : array_keys($actions);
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
<form method="get" class="card filters">
  <label>Action<select name="action" data-autosubmit><option value="">All actions</option>
    <?php foreach ($actions as $k => $v): ?><option value="<?= $k ?>"<?= $k === $action ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select></label>
  <label>From<input type="date" name="from" value="<?= e($from) ?>" data-autosubmit></label>
  <label>To<input type="date" name="to" value="<?= e($to) ?>" data-autosubmit></label>
  <a class="btn" href="logs.php">Clear</a>
</form>
<section class="card" data-table>
  <div class="toolbar"><input type="search" placeholder="Search logs…" aria-label="Search logs" data-search><span class="muted small">Newest 1,000 entries</span></div>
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
<?php page_end();
