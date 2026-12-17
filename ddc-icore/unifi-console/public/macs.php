<?php
require __DIR__ . '/../app/bootstrap.php';
$me = require_login();
$staff = can('view.all');
$tab = query('tab') === 'removed' ? 'removed' : 'active';

handle_post(function (string $action) {
    if ($action === 'add') { require_permission('mac.add'); mac_add(); }
    elseif ($action === 'remove') { require_permission('mac.remove'); mac_remove((int) post('id')); }
}, 'macs.php' . ($tab === 'removed' ? '?tab=removed' : ''));

$where = [$tab === 'removed' ? 'r.removed_at IS NOT NULL' : 'r.removed_at IS NULL']; $params = [];
if (!$staff) { $where[] = 'r.added_by_uid = ?'; $params[] = $me['id']; }
$rows = lite_run('SELECT r.*, n.name AS net FROM registrations r JOIN networks n ON n.id = r.network_id WHERE ' . implode(' AND ', $where) . ' ORDER BY r.id DESC', $params)->fetchAll();

$nets = lite_run('SELECT id, name FROM networks WHERE is_active = 1 ORDER BY name')->fetchAll();
$opts = [];   // network id => [[wlan_id, name], ...] — only SSIDs where adding a MAC works
foreach (lite_run('SELECT network_id, wlan_id, name FROM ssids WHERE mac_filter = 1 AND policy = \'allow\' ORDER BY name') as $s) $opts[$s['network_id']][] = [$s['wlan_id'], $s['name']];

page_start($staff ? 'MAC addresses' : 'My MAC addresses', 'macs');
?>
<nav class="tabs">
  <a href="macs.php"<?= $tab === 'active' ? ' class="on"' : '' ?>>Active</a>
  <a href="macs.php?tab=removed"<?= $tab === 'removed' ? ' class="on"' : '' ?>>Removed</a>
</nav>
<section class="card" data-table>
  <div class="toolbar">
    <input type="search" placeholder="Search MAC, client, SSID…" aria-label="Search" data-search>
    <?php if (can('mac.add')): ?><button class="btn primary" data-open="d-add">+ Add MAC address</button><?php endif; ?>
  </div>
  <div class="scroll">
  <table>
    <thead><tr><th data-sort>MAC address</th><th data-sort>Client</th><th data-sort class="opt">Position</th><th data-sort>Network / SSID</th><th data-sort class="opt">Added by</th><th data-sort class="opt">Added</th><?php if ($tab === 'removed'): ?><th class="opt">Removed</th><?php endif; ?><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="mono nowrap"><?= e($r['mac']) ?></td>
        <td><strong><?= e($r['client_name']) ?></strong><?php if ($r['remarks'] !== ''): ?><br><span class="muted small"><?= e($r['remarks']) ?></span><?php endif; ?></td>
        <td class="opt"><?= e($r['position']) ?></td>
        <td><?= e($r['net']) ?><br><span class="muted small"><?= e($r['ssid']) ?></span></td>
        <td class="opt"><?= e($r['added_by_name']) ?></td>
        <td class="nowrap opt"><?= e(substr($r['created_at'], 0, 16)) ?></td>
        <?php if ($tab === 'removed'): ?><td class="nowrap opt"><?= e(substr((string) $r['removed_at'], 0, 16)) ?><br><span class="muted small"><?= e($r['removed_by_name']) ?></span></td><?php endif; ?>
        <td class="row-actions"><?php if ($tab === 'active' && can('mac.remove')): ?>
          <button class="btn small danger" data-open="d-remove" data-id="<?= (int) $r['id'] ?>" data-label="<?= e($r['mac'] . ' — ' . $r['client_name'] . ' (' . $r['ssid'] . ')') ?>">Remove</button><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if (!$rows): ?><p class="empty"><?= $tab === 'removed' ? 'Nothing removed yet.' : 'No MAC addresses registered yet.' ?></p><?php endif; ?>
  <div class="pager" data-pager></div>
</section>
<?php
if (can('mac.add')) {
    dialog_start('d-add', 'Add MAC address', 'add', 'Adding to the controller…'); ?>
    <div class="row">
      <label>Network<select name="network_id" required data-child="wlan_id"><?= network_options($nets) ?></select></label>
      <label>SSID<select name="wlan_id" required data-parent="network_id" data-options="<?= e(json_encode($opts)) ?>"><option value="">-- Select SSID --</option></select></label>
    </div>
    <label>MAC address<input name="mac" required maxlength="17" placeholder="AA:BB:CC:DD:EE:FF" autocomplete="off" spellcheck="false"></label>
    <div class="row">
      <label>Client name<input name="client_name" required maxlength="100"></label>
      <label>Position / designation<input name="position" required maxlength="100"></label>
    </div>
    <label>Remarks<textarea name="remarks" maxlength="255" rows="2"></textarea></label>
    <p class="muted small">Only SSIDs with MAC filtering turned on and set to “allow” are listed. Phones with a private Wi-Fi address use a different MAC per network; use the one shown for this SSID.</p>
    <?php dialog_end('Add MAC');
}
if (can('mac.remove')) {
    dialog_start('d-remove', 'Remove MAC address', 'remove', 'Removing from the controller…'); ?>
    <p>This device will no longer be allowed on the SSID.</p>
    <?php dialog_end('Remove', 'danger');
}
page_end();
