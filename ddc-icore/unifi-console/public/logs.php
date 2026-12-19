<?php
require __DIR__ . '/../app/bootstrap.php';
$me = require_login();
handle_post(function (string $action) {
    if ($action === 'clear') logs_clear(post('range'), is_string($_POST['password'] ?? null) ? $_POST['password'] : '');
}, 'logs.php');

$actions = ['mac_added' => 'MAC added', 'mac_removed' => 'MAC removed', 'voucher_requested' => 'Voucher requested', 'voucher_generated' => 'Vouchers generated'];
$actions += ['logs_cleared' => 'Logs cleared', 'logs_clear_failed' => 'Clear logs failed','network_added' => 'Network added', 'network_edited' => 'Network edited', 'network_disabled' => 'Network disabled', 'network_enabled' => 'Network enabled'];
$action = isset($actions[query('action')]) ? query('action') : '';
$netId = (int) query('network');
$date = fn(string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
$from = $date(query('from')); $to = $date(query('to'));

$where = ['action IN (' . implode(',', array_fill(0, count($action !== '' ? [1] : $actions), '?')) . ')'];
$params = $action !== '' ? [$action] : array_keys($actions);
if (($vis = log_visibility()) !== '') $where[] = $vis;
if ($netId) { $where[] = 'network_id = ?'; $params[] = $netId; }
if ($from !== '') { $where[] = 'created_at >= ?'; $params[] = "$from 00:00:00"; }
if ($to !== '')   { $where[] = 'created_at <= ?'; $params[] = "$to 23:59:59"; }
$rows = lite_run('SELECT * FROM logs WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT 1000', $params)->fetchAll();
$nets = lite_run('SELECT id, name FROM networks ORDER BY name')->fetchAll();

page_start('Logs', 'logs');
?>
<form method="get" class="card filters">
  <label>Action<select name="action"><option value="">All actions</option>
    <?php foreach ($actions as $k => $v): ?><option value="<?= $k ?>"<?= $k === $action ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
  <label>Network<select name="network"><option value="">All networks</option>
    <?php foreach ($nets as $n): ?><option value="<?= (int) $n['id'] ?>"<?= (int) $n['id'] === $netId ? ' selected' : '' ?>><?= e($n['name']) ?></option><?php endforeach; ?></select></label>
  <label>From<input type="date" name="from" value="<?= e($from) ?>"></label>
  <label>To<input type="date" name="to" value="<?= e($to) ?>"></label>
  <a class="btn" href="logs.php">Reset</a>
</form>
<section class="card" data-table>
  <div class="toolbar"><input type="search" placeholder="Search logs…" aria-label="Search logs" data-search><span class="muted small">Newest 1,000 entries</span><?php if (can('logs.clear')): ?><button class="btn danger" data-open="d-clear">Clear logs</button><?php endif; ?></div>
  <div class="scroll">
  <table>
    <thead><tr><th data-sort>When</th><th data-sort>By</th><th data-sort>Action</th><th data-sort>Network</th><th data-sort class="opt">SSID</th><th data-sort>MAC / voucher</th><th data-sort class="opt">Client</th><th class="opt">Details</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="nowrap"><?= e(substr($r['created_at'], 0, 16)) ?></td>
        <td><?= e($r['actor_name']) ?><br><span class="muted small"><?= e($r['actor_userid']) ?></span></td>
        <td><?= e($actions[$r['action']] ?? $r['action']) ?></td>
        <td><?= e($r['network_name']) ?></td>
        <td class="opt"><?= e($r['ssid']) ?></td>
        <td class="mono"><?= e($r['target']) ?></td>
        <td class="opt"><?= e($r['client_name']) ?></td>
        <td class="opt"><?= e($r['details']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if (!$rows): ?><p class="empty">No log entries match.</p><?php endif; ?>
  <div class="pager" data-pager></div>
</section>
<?php if (can('logs.clear')) {
    dialog_start('d-clear', 'Clear logs', 'clear'); ?>
    <label>What to clear<select name="range" required>
      <?php foreach (LOG_CLEAR_RANGES as $k => [$l]): ?><option value="<?= e((string) $k) ?>"><?= e($l) ?></option><?php endforeach; ?>
    </select></label>
    <label>Your password<input type="password" name="password" required autocomplete="current-password"></label>
    <p class="muted small">Only administrators can do this. The clearing itself is recorded and cannot be cleared.</p>
    <?php dialog_end('Clear logs', 'danger');
}
page_end();
