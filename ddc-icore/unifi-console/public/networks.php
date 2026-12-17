<?php
require __DIR__ . '/../app/bootstrap.php';
require_login('network.manage');

handle_post(function (string $action) {
    if ($action === 'add') network_add();
    elseif ($action === 'edit') network_edit((int) post('id'));
    elseif ($action === 'disable') network_set_active((int) post('id'), 0);
    elseif ($action === 'enable') network_set_active((int) post('id'), 1);
    elseif ($action === 'sync') { sync_network((int) post('id')); flash('Synced.'); }
}, 'networks.php');

$nets = lite_run('SELECT n.*, (SELECT COUNT(*) FROM ssids WHERE network_id = n.id) AS ssids FROM networks n ORDER BY is_active DESC, name')->fetchAll();

page_start('Networks', 'networks');

$fields = function (bool $edit) { ?>
  <label>Name<input name="name" required maxlength="80" placeholder="Network 07 | Annex Building 2nd Floor"></label>
  <div class="row">
    <label>Site ID<input name="site_id" required maxlength="64" placeholder="default"></label>
    <label>Scheme<select name="scheme"><option>https</option><option>http</option></select></label>
  </div>
  <div class="row">
    <label>Host / IP<input name="host" required maxlength="253" placeholder="192.168.1.10"></label>
    <label>Port<input type="number" name="port" required min="1" max="65535" value="8443"></label>
  </div>
  <div class="row">
    <label>Username<input name="username" required maxlength="100" autocomplete="off"></label>
    <label>Password<input type="password" name="password" maxlength="200" autocomplete="new-password" <?= $edit ? 'placeholder="unchanged"' : 'required' ?>></label>
  </div>
  <div class="row">
    <label>Controller type<select name="ctrl_type"><option value="auto">Auto-detect</option><option value="classic">Classic (port 8443)</option><option value="unifios">UniFi OS (UDM / Cloud Key Gen2)</option></select></label>
    <label>Warn when vouchers left<input type="number" name="voucher_low" min="0" value="10"></label>
  </div>
  <label class="check"><input type="checkbox" name="verify_tls" value="1"> Verify the HTTPS certificate (leave off for the controller's self-signed certificate)</label>
<?php };
?>
<section class="card" data-table>
  <div class="toolbar"><input type="search" placeholder="Search networks…" aria-label="Search" data-search><button class="btn primary" data-open="d-add" data-port="8443" data-voucher_low="10" data-scheme="https">+ Add network</button></div>
  <div class="scroll">
  <table>
    <thead><tr><th data-sort>Name</th><th data-sort>Controller</th><th data-sort class="opt">Site ID</th><th data-sort class="num opt">SSIDs</th><th data-sort class="opt">Last sync</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($nets as $n):
        $data = '';
        foreach (['id', 'name', 'site_id', 'scheme', 'host', 'port', 'username', 'ctrl_type', 'voucher_low'] as $k) $data .= " data-$k=\"" . e($n[$k]) . '"';
        $data .= ' data-verify_tls="' . ($n['verify_tls'] ? '1' : '') . '" data-label="' . e($n['name']) . '"'; ?>
      <tr>
        <td><strong><?= e($n['name']) ?></strong> <?php if (!$n['is_active']): ?><span class="badge out">Disabled</span><?php endif; ?></td>
        <td class="mono"><?= e($n['scheme'] . '://' . $n['host'] . ':' . $n['port']) ?><br><span class="muted small"><?= e($n['username']) ?> · <?= e(['auto' => 'auto', 'classic' => 'classic', 'unifios' => 'UniFi OS'][$n['ctrl_type']] ?? $n['ctrl_type']) ?></span></td>
        <td class="opt"><?= e($n['site_id']) ?></td>
        <td class="num opt"><?= (int) $n['ssids'] ?></td>
        <td class="opt"><?= $n['last_error'] ? '<span class="err">' . e($n['last_error']) . '</span>' : e(ago($n['last_sync_at'])) ?></td>
        <td class="row-actions">
          <?php if ($n['is_active']): ?>
          <form method="post" class="inline" data-busy="Syncing with the controller…"><?= csrf_field() ?><input type="hidden" name="action" value="sync"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><button class="btn small">Sync</button></form>
          <?php endif; ?>
          <button class="btn small" data-open="d-edit"<?= $data ?>>Edit</button>
          <form method="post" class="inline" data-confirm-text="<?= $n['is_active'] ? 'Disable this network? Nobody can add MACs or request vouchers on it until it is enabled again.' : '' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $n['is_active'] ? 'disable' : 'enable' ?>"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><button class="btn small <?= $n['is_active'] ? 'danger' : 'success' ?>"><?= $n['is_active'] ? 'Disable' : 'Enable' ?></button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if (!$nets): ?><p class="empty">No networks yet. Add the controller details to begin.</p><?php endif; ?>
  <div class="pager" data-pager></div>
</section>
<?php
dialog_start('d-add', 'Add network', 'add', 'Testing the connection…'); $fields(false); ?>
<p class="muted small">The connection is tested before saving. The password is stored encrypted.</p>
<?php dialog_end('Test & save');
dialog_start('d-edit', 'Edit network', 'edit', 'Testing the connection…'); $fields(true); dialog_end('Save changes');
page_end();
