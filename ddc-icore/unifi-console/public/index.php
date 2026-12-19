<?php
require __DIR__ . '/../app/bootstrap.php';
$me = require_login();
$staff = can('view.all');

handle_post(function (string $action) {
    require_permission('sync');
    if ($action === 'sync_all') {
        [$ok, $errors] = sync_all();
        if ($errors) throw new UserError("Synced $ok network(s). Problems: " . implode(' | ', $errors));
        flash("Synced $ok network(s).");
    } elseif ($action === 'sync') {
        sync_network((int) post('id'));
        flash('Synced.');
    }
}, 'index.php');

$nets = lite_run('SELECT * FROM networks ORDER BY is_active DESC, name')->fetchAll();
$active = array_filter($nets, fn($n) => $n['is_active']);

$reg = [];   // network|wlan => count of active registrations
foreach (lite_run('SELECT network_id, wlan_id, COUNT(*) c FROM registrations WHERE removed_at IS NULL GROUP BY network_id, wlan_id') as $r) $reg[$r['network_id'] . '|' . $r['wlan_id']] = (int) $r['c'];
$regMacs = [];
foreach (lite_run('SELECT network_id, wlan_id, mac FROM registrations WHERE removed_at IS NULL') as $r) $regMacs[$r['network_id'] . '|' . $r['wlan_id']][] = $r['mac'];

$vstat = [];
foreach (lite_run(
    'SELECT network_id,
            SUM(present = 1 AND valid = 1 AND assigned_at IS NULL) remaining,
            SUM(present = 1 AND valid = 1 AND assigned_at IS NOT NULL) assigned,
            SUM(present = 1 AND valid = 0) used,
            SUM(present = 1) total
       FROM vouchers GROUP BY network_id') as $r) $vstat[$r['network_id']] = array_map('intval', $r);

$totalMacs = array_sum($reg);
$totalRemaining = 0; $attention = 0;
foreach ($active as $n) {
    $v = $vstat[$n['id']] ?? ['remaining' => 0];
    $totalRemaining += $v['remaining'];
    $hasPortal = (int) lite_run('SELECT COUNT(*) FROM ssids WHERE network_id = ? AND voucher_portal = 1', [$n['id']])->fetchColumn();
    if ($n['last_error'] || ($hasPortal && $v['remaining'] <= $n['voucher_low'])) $attention++;
}

$logWhere = ($vis = log_visibility()) !== '' ? "WHERE $vis" : '';
$recent = lite_run("SELECT * FROM logs $logWhere ORDER BY id DESC LIMIT 8")->fetchAll();
$labels = [
    'mac_added' => 'Added MAC', 'mac_removed' => 'Removed MAC', 'voucher_requested' => 'Requested voucher',
    'voucher_generated' => 'Generated vouchers', 'network_added' => 'Added network', 'network_edited' => 'Edited network',
    'network_disabled' => 'Disabled network', 'network_enabled' => 'Enabled network',
    'logs_cleared' => 'Cleared logs', 'logs_clear_failed' => 'Clear logs failed',
];

page_start('Dashboard', 'dashboard');
?>
<section class="stats">
  <div class="card stat"><i><?= icon('networks') ?></i><b><?= count($active) ?></b><span>Networks</span></div>
  <div class="card stat info"><i><?= icon('macs') ?></i><b><?= $totalMacs ?></b><span>Registered MACs</span></div>
  <div class="card stat ok"><i><?= icon('vouchers') ?></i><b><?= $totalRemaining ?></b><span>Vouchers remaining</span></div>
  <div class="card stat warn"><i><?= icon('warning') ?></i><b><?= $attention ?></b><span>Needs attention</span></div>
</section>

<?php if (can('sync') && $active): ?>
<form method="post" class="actions-bar" data-busy="Syncing with the controllers…"><?= csrf_field() ?><input type="hidden" name="action" value="sync_all"><button class="btn">Sync all networks</button></form>
<?php endif; ?>

<?php if (!$nets): ?>
  <div class="card empty">No networks yet.<?php if (can('network.manage')): ?> <a href="networks.php">Add the first one</a>.<?php else: ?> Ask the administrator to add one.<?php endif; ?></div>
<?php endif; ?>

<?php foreach ($nets as $n):
    $v = $vstat[$n['id']] ?? ['remaining' => 0, 'assigned' => 0, 'used' => 0, 'total' => 0];
    $ssids = lite_run('SELECT * FROM ssids WHERE network_id = ? ORDER BY name', [$n['id']])->fetchAll();
    $hasPortal = (bool) array_filter($ssids, fn($s) => $s['voucher_portal']);
    $low = $hasPortal && $v['remaining'] <= $n['voucher_low'];
    $pct = fn(int $x) => $v['total'] > 0 ? round($x * 100 / $v['total'], 1) : 0; ?>
<section class="card net<?= $n['is_active'] ? '' : ' off' ?>">
  <header>
    <div>
      <h2><?= e($n['name']) ?> <?php if (!$n['is_active']): ?><span class="badge out">Disabled</span><?php endif; ?></h2>
      <p class="muted small">Site <?= e($n['site_id']) ?> · <?= $n['last_error'] ? '<span class="err">Last sync failed: ' . e($n['last_error']) . '</span>' : 'synced ' . e(ago($n['last_sync_at'])) ?></p>
    </div>
    <?php if (can('sync') && $n['is_active']): ?>
    <form method="post" data-busy="Syncing with the controller…"><?= csrf_field() ?><input type="hidden" name="action" value="sync"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><button class="btn small">Sync</button></form>
    <?php endif; ?>
  </header>

  <?php if ($hasPortal): ?>
  <div class="vmeter">
    <div class="vhead"><strong><?= $v['remaining'] ?></strong> vouchers remaining <?php if ($low): ?><span class="badge low">Running low</span><?php endif; ?></div>
    <div class="bar" role="img" aria-label="<?= $v['remaining'] ?> remaining, <?= $v['assigned'] ?> handed out, <?= $v['used'] ?> used">
      <span class="rem" style="width:<?= $pct($v['remaining']) ?>%"></span><span class="asg" style="width:<?= $pct($v['assigned']) ?>%"></span><span class="usd" style="width:<?= $pct($v['used']) ?>%"></span>
    </div>
    <p class="legend small"><span class="k rem"></span>Remaining <?= $v['remaining'] ?> <span class="k asg"></span>Handed out <?= $v['assigned'] ?> <span class="k usd"></span>Used / expired <?= $v['used'] ?> <span class="muted">· <?= $v['total'] ?> on the controller</span></p>
  </div>
  <?php endif; ?>

  <div class="scroll">
  <table>
    <thead><tr><th>SSID</th><th>MAC filter</th><th class="num">Registered here</th><th class="num opt">On controller</th><th class="num opt">Not recorded</th><th class="num opt">Missing</th></tr></thead>
    <tbody>
    <?php foreach ($ssids as $s):
        $key = $n['id'] . '|' . $s['wlan_id'];
        $onCtrl = json_decode($s['macs'], true) ?: [];
        $mine = $regMacs[$key] ?? [];
        $notRecorded = count(array_diff($onCtrl, $mine));
        $missing = count(array_diff($mine, $onCtrl)); ?>
      <tr>
        <td><strong><?= e($s['name']) ?></strong>
          <?php if (!$s['enabled']): ?><span class="badge out">Off</span><?php endif; ?>
          <?php if ($s['voucher_portal']): ?><span class="badge info">Voucher portal</span><?php elseif ($s['is_guest']): ?><span class="badge">Guest</span><?php endif; ?></td>
        <td><?php if ($s['mac_filter']): ?><span class="badge <?= $s['policy'] === 'allow' ? 'ok' : 'warn' ?>"><?= $s['policy'] === 'allow' ? 'Allow list' : 'Block list' ?></span><?php else: ?><span class="muted">Off</span><?php endif; ?></td>
        <td class="num"><strong><?= $s['mac_filter'] ? ($reg[$key] ?? 0) : '—' ?></strong></td>
        <td class="num opt"><?= $s['mac_filter'] ? count($onCtrl) : '—' ?></td>
        <td class="num opt"><?= $s['mac_filter'] ? $notRecorded : '—' ?></td>
        <td class="num opt"><?= $s['mac_filter'] && $missing ? '<span class="err">' . $missing . '</span>' : ($s['mac_filter'] ? 0 : '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if (!$ssids): ?><p class="empty">No SSIDs found. Try Sync.</p><?php endif; ?>
  <p class="muted small note">Vouchers belong to the whole site in UniFi, not to one SSID, so they are counted per network. “Not recorded” are MACs already on the controller that were not added here; “Missing” were added here but are no longer on the controller.</p>
</section>
<?php endforeach; ?>

<section class="card compact">
  <div class="toolbar"><strong>Recent activity</strong><a class="btn small" href="logs.php">All logs</a></div>
  <div class="scroll"><table>
    <thead><tr><th>When</th><th>By</th><th>Action</th><th>Network / SSID</th><th class="opt">Client</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $r): ?>
      <tr><td class="nowrap"><?= e(substr($r['created_at'], 0, 16)) ?></td><td><?= e($r['actor_name']) ?></td><td><?= e($labels[$r['action']] ?? $r['action']) ?> <span class="mono"><?= e($r['target']) ?></span></td>
        <td><?= e($r['network_name']) ?><?= $r['ssid'] !== '' ? ' · ' . e($r['ssid']) : '' ?></td><td class="opt"><?= e($r['client_name']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if (!$recent): ?><p class="empty">Nothing yet.</p><?php endif; ?>
</section>
<?php page_end();
