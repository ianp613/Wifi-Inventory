<?php
require __DIR__ . '/../app/bootstrap.php';
$me = require_login();
$staff = can('view.all');

handle_post(function (string $action) {
    if ($action === 'request') { require_permission('voucher.request'); voucher_request(); }
    elseif ($action === 'generate') { require_permission('voucher.generate'); voucher_generate(); }
    elseif ($action === 'sync') { require_permission('sync'); sync_all(); flash('Synced.'); }
}, 'vouchers.php');

// Only networks that actually have a voucher-portal SSID.
$nets = lite_run(
    'SELECT n.*, (SELECT GROUP_CONCAT(name, \', \') FROM ssids WHERE network_id = n.id AND voucher_portal = 1) AS portals,
            (SELECT COUNT(*) FROM vouchers v WHERE v.network_id = n.id AND present = 1 AND valid = 1 AND assigned_at IS NULL) AS remaining
       FROM networks n WHERE is_active = 1 AND EXISTS (SELECT 1 FROM ssids WHERE network_id = n.id AND voucher_portal = 1) ORDER BY name')->fetchAll();

$where = ['v.present = 1', 'v.assigned_at IS NOT NULL']; $params = [];
if (!$staff) { $where[] = 'v.assigned_uid = ?'; $params[] = $me['id']; }
$rows = lite_run('SELECT v.*, n.name AS net FROM vouchers v JOIN networks n ON n.id = v.network_id WHERE ' . implode(' AND ', $where) . ' ORDER BY v.assigned_at DESC, v.id DESC LIMIT 1000', $params)->fetchAll();

page_start('Vouchers', 'vouchers');
?>
<section class="chips">
  <?php foreach ($nets as $n): $low = $n['remaining'] <= $n['voucher_low']; ?>
    <div class="card chip<?= $low ? ' low' : '' ?>"><b><?= (int) $n['remaining'] ?></b><span><?= e($n['name']) ?><br><small class="muted"><?= e($n['portals']) ?></small></span></div>
  <?php endforeach; ?>
  <?php if (!$nets): ?><div class="card empty">No network has an SSID with a voucher portal yet.</div><?php endif; ?>
</section>

<section class="card" data-table>
  <div class="toolbar">
    <input type="search" placeholder="Search client, code…" aria-label="Search" data-search>
    <?php if (can('voucher.generate') && $nets): ?><button class="btn" data-open="d-gen">Generate vouchers</button><?php endif; ?>
    <?php if (can('voucher.request') && $nets): ?><button class="btn primary" data-open="d-req">+ Request voucher</button><?php endif; ?>
  </div>
  <div class="scroll">
  <table>
    <thead><tr><th data-sort>Code</th><th data-sort>Client</th><th data-sort class="opt">Position</th><th data-sort>Network</th><th data-sort class="opt">Valid for</th><th data-sort class="opt">Requested by</th><th data-sort class="opt">When</th><th data-sort>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="mono nowrap"><?= e(format_code($r['code'])) ?> <button class="btn small ghost" data-copy="<?= e(format_code($r['code'])) ?>" aria-label="Copy code">Copy</button></td>
        <td><strong><?= e($r['client_name']) ?></strong><?php if ((string) $r['remarks'] !== ''): ?><br><span class="muted small"><?= e($r['remarks']) ?></span><?php endif; ?></td>
        <td class="opt"><?= e($r['position']) ?></td>
        <td><?= e($r['net']) ?></td>
        <td class="opt"><?= e(duration_label((int) $r['duration'])) ?></td>
        <td class="opt"><?= e($r['assigned_name']) ?></td>
        <td class="nowrap opt"><?= e(substr($r['assigned_at'], 0, 16)) ?></td>
        <td><span class="badge <?= $r['valid'] ? 'info' : 'out' ?>"><?= $r['valid'] ? 'Not used yet' : 'Used / expired' ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if (!$rows): ?><p class="empty">No vouchers requested yet.</p><?php endif; ?>
  <div class="pager" data-pager></div>
</section>
<?php
if (can('voucher.request') && $nets) {
    dialog_start('d-req', 'Request voucher', 'request', 'Getting a voucher…'); ?>
    <label>Network<select name="network_id" required><?= network_options($nets) ?></select></label>
    <div class="row">
      <label>Client name<input name="client_name" required maxlength="100"></label>
      <label>Position / designation<input name="position" required maxlength="100"></label>
    </div>
    <label>Remarks<textarea name="remarks" maxlength="255" rows="2"></textarea></label>
    <?php dialog_end('Get voucher');
}
if (can('voucher.generate') && $nets) {
    dialog_start('d-gen', 'Add New Voucher', 'generate', 'Creating vouchers on the controller…'); ?>
    <label>Network<select name="network_id" required><?= network_options($nets) ?></select></label>
    <div class="row gen-top">
      <label>Name<input name="note" maxlength="100" placeholder="Created in DDC ICORE"></label>
      <label>Amount<input type="number" name="count" required min="1" max="200" value="10"></label>
    </div>
    <div class="radios" role="radiogroup" aria-label="Voucher type">
      <?php foreach (VOUCHER_TYPES as $k => $l): ?><label class="radio"><input type="radio" name="type" value="<?= $k ?>"<?= $k === 'single' ? ' checked' : '' ?>><span><?= e($l) ?></span></label><?php endforeach; ?>
    </div>
    <label data-uses hidden>Number of uses<input type="number" name="uses" min="2" max="1000" value="2"></label>
    <div class="row">
      <label>Expiration<input type="number" name="expiration" required min="1" value="24"></label>
      <label>Unit<select name="unit"><?php foreach (VOUCHER_UNITS as $k => [$l]): ?><option value="<?= $k ?>"<?= $k === 'hours' ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
    </div>
    <label>Data limit<span class="unit-in"><input type="number" name="data_mb" min="1" placeholder="Unlimited"><i>MB</i></span></label>
    <div class="row">
      <label>Download limit<span class="unit-in"><input type="number" name="down_mbps" min="1" placeholder="No limit"><i>Mbps</i></span></label>
      <label>Upload limit<span class="unit-in"><input type="number" name="up_mbps" min="1" placeholder="No limit"><i>Mbps</i></span></label>
    </div>
    <?php dialog_end('Add');
}
page_end();
