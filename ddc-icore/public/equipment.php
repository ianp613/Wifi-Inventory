<?php
require __DIR__ . '/../app/bootstrap.php';
require_login();

$cat = query('category', 'manageable');
if (!isset(EQUIPMENT_CATEGORIES[$cat])) $cat = 'manageable';
$managed = $cat === 'manageable';
$canEdit = can('equipment.edit');
$canCred = can('equipment.credentials');

handle_post(function (string $action) {
    $id = (int) post('id');
    switch ($action) {
        case 'save':   require_permission('equipment.edit');        $id ? equipment_edit($id) : equipment_create(); break;
        case 'delete': require_permission('equipment.delete');      equipment_delete($id); break;
        case 'reveal': require_permission('equipment.credentials'); equipment_reveal($id); break;
        default: throw new UserError('Unknown action.');
    }
}, 'equipment.php?category=' . $cat);

$rows = db_run('SELECT e.*, COALESCE(p.building, \'\') AS building, COALESCE(p.room, \'\') AS room, COALESCE(p.project, \'\') AS project
    FROM inv_equipment e LEFT JOIN inv_equipment_place p ON p.equipment_id = e.id WHERE e.category = ? ORDER BY e.name', [$cat])->fetchAll(PDO::FETCH_ASSOC);
$units = array_sum(array_column($rows, 'quantity'));
$active = count(array_filter($rows, fn($r) => $r['status'] === 'Active'));
$bad = count(array_filter($rows, fn($r) => $r['status'] === 'Defective'));
$title = EQUIPMENT_CATEGORIES[$cat] . ' equipment';
$statusClass = ['Active' => 'ok', 'Spare' => 'spare', 'Defective' => 'out', 'Retired' => ''];

$catalog = [];
foreach (location_catalog() as $bName => $b) {
    $catalog[$bName] = ['rooms' => array_column($b['rooms'], 'name'), 'projects' => array_column($b['projects'], 'name')];
}

page_start($title, 'equip-' . $cat);
?>
<section class="stats">
  <div class="card stat"><i><?= icon($cat) ?></i><b><?= $managed ? count($rows) : (int) $units ?></b><span><?= $managed ? 'Devices' : 'Units' ?></span></div>
  <div class="card stat info"><i><?= icon('requests') ?></i><b><?= $active ?></b><span>Active</span></div>
  <div class="card stat bad"><i><?= icon('warning') ?></i><b><?= $bad ?></b><span>Defective</span></div>
</section>

<section class="card compact" data-table>
  <div class="toolbar">
    <input type="search" placeholder="Search equipment…" aria-label="Search equipment" data-search>
    <?php if ($canEdit): ?><button class="btn primary" data-open="d-form" data-label="Add new equipment" data-category="<?= e($cat) ?>" data-status="Active" data-quantity="1" data-mgmt_protocol="<?= $managed ? 'HTTPS' : '' ?>">+ Add equipment</button><?php endif; ?>
  </div>
  <div class="scroll">
  <table>
    <thead><tr>
      <th data-sort>Name</th><th data-sort class="opt">Type</th>
      <?php if ($managed): ?><th data-sort>IP address</th><th data-sort class="opt">VLAN</th><th data-sort class="opt">Port</th><?php else: ?><th data-sort class="num">Qty</th><?php endif; ?>
      <th data-sort>Location</th><th data-sort class="opt">Assigned to</th><th data-sort class="opt">Status</th><th class="opt">Remarks</th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $data = '';
        $keys = ['id', 'category', 'name', 'type', 'brand', 'model', 'serial_no', 'status', 'quantity', 'building', 'room', 'project', 'assigned_to', 'remarks', 'ip_address', 'mac_address', 'vlan', 'mgmt_port', 'mgmt_protocol', 'firmware'];
        if ($canCred) $keys[] = 'username';
        foreach ($keys as $k) $data .= " data-$k=\"" . e($r[$k] ?? '') . '"';
        if ($r['building'] === '') $data .= ' data-legacy="' . e($r['location']) . '"';   // saved before buildings existed
        $data .= ' data-label="' . e($r['name']) . '"';
        $hasLogin = $r['username'] !== '' || $r['password_enc'] !== ''; ?>
      <tr>
        <td><strong><?= e($r['name']) ?></strong><?php $sub = trim($r['brand'] . ' ' . $r['model']); if ($sub !== ''): ?><br><span class="muted small"><?= e($sub) ?></span><?php endif; ?></td>
        <td class="opt"><?= e($r['type']) ?></td>
        <?php if ($managed): ?>
          <td class="mono"><?= e($r['ip_address'] ?: '—') ?></td><td class="opt"><?= e($r['vlan'] ?: '—') ?></td><td class="opt"><?= $r['mgmt_port'] ? (int) $r['mgmt_port'] : '—' ?></td>
        <?php else: ?><td class="num"><?= (int) $r['quantity'] ?></td><?php endif; ?>
        <td><?php if ($r['building'] !== ''): ?><?= e($r['building']) ?><br><span class="muted small"><?= e($r['room'] . ($r['project'] !== '' ? ' › ' . $r['project'] : '')) ?></span><?php else: ?><?= e($r['location']) ?><?php endif; ?></td>
        <td class="opt"><?= e($r['assigned_to'] ?: '—') ?></td>
        <td class="opt" data-value="<?= e($r['status']) ?>"><span class="badge <?= $statusClass[$r['status']] ?? '' ?>"><?= e($r['status']) ?></span></td>
        <td class="opt"><span class="muted small"><?= e($r['remarks']) ?></span></td>
        <td class="row-actions">
          <?php if ($canCred && $managed && $hasLogin): ?>
            <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="reveal"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small">Login</button></form>
          <?php endif; ?>
          <?php if ($canEdit): ?><button class="btn small" data-open="d-form"<?= $data ?>>Edit</button><?php endif; ?>
          <?php if (can('equipment.delete')): ?><button class="btn small danger" data-open="d-delete"<?= $data ?>>Delete</button><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if (!$rows): ?><p class="empty">No <?= e(strtolower(EQUIPMENT_CATEGORIES[$cat])) ?> equipment yet.</p><?php endif; ?>
  <div class="pager" data-pager></div>
</section>
<?php
if ($canEdit) {
    dialog_start('d-form', 'Equipment', 'save', 'wide'); ?>
    <div class="row">
      <label>Category<select name="category">
        <?php foreach (EQUIPMENT_CATEGORIES as $k => $v): ?><option value="<?= $k ?>"><?= e($v) ?></option><?php endforeach; ?>
      </select></label>
      <label>Status<select name="status"><?php foreach (EQUIPMENT_STATUSES as $s): ?><option><?= e($s) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="row">
      <label>Name<input name="name" required maxlength="120" placeholder="e.g. Core Switch 1"></label>
      <label>Type<input name="type" required maxlength="60" list="type-list" placeholder="Router, Switch, Table…"></label>
      <datalist id="type-list" data-types="<?= e(json_encode(EQUIPMENT_TYPES)) ?>"></datalist>
    </div>
    <div class="row three">
      <label>Brand<input name="brand" maxlength="60"></label>
      <label>Model<input name="model" maxlength="80"></label>
      <label>Serial no.<input name="serial_no" maxlength="80"></label>
    </div>
    <div class="row">
      <label>Assigned to<input name="assigned_to" maxlength="120"></label>
    </div>
    <p class="muted small place-note">Location: pick the building, room and project. Choose <strong>Others…</strong> when it is not in the list.</p>
    <div class="place" data-place data-catalog="<?= e(json_encode($catalog, JSON_UNESCAPED_UNICODE)) ?>">
      <div class="row three">
        <label>Building<select name="building" required></select><input name="building_other" maxlength="100" placeholder="Type the building" hidden></label>
        <label>Room<select name="room" required></select><input name="room_other" maxlength="100" placeholder="Type the room" hidden></label>
        <label>Project <span class="muted">(optional)</span><select name="project"></select><input name="project_other" maxlength="100" placeholder="Type the project" hidden></label>
      </div>
    </div>
    <fieldset data-category="unmanageable"><legend>Quantity</legend>
      <label>Number of units<input type="number" name="quantity" min="1" max="100000" value="1"></label>
    </fieldset>
    <fieldset data-category="manageable"><legend>Management details</legend>
      <div class="row">
        <label>IP address<input name="ip_address" maxlength="45" placeholder="192.168.1.2"></label>
        <label>MAC address<input name="mac_address" maxlength="17" placeholder="AA:BB:CC:DD:EE:FF"></label>
      </div>
      <div class="row three">
        <label>VLAN<input name="vlan" maxlength="60" placeholder="1, 10, 20"></label>
        <label>Management port<input type="number" name="mgmt_port" min="1" max="65535"></label>
        <label>Protocol<select name="mgmt_protocol"><option value="">—</option><?php foreach (MANAGEMENT_PROTOCOLS as $p): ?><option><?= e($p) ?></option><?php endforeach; ?></select></label>
      </div>
      <label>Firmware version<input name="firmware" maxlength="60"></label>
      <?php if ($canCred): ?>
      <div class="row">
        <label>Username<input name="username" maxlength="100" autocomplete="off"></label>
        <label>Password<input type="password" name="password" autocomplete="new-password" placeholder="leave blank to keep"></label>
      </div>
      <p class="muted small">Passwords are stored encrypted and shown only to administrators; each time one is viewed it is logged.</p>
      <?php endif; ?>
    </fieldset>
    <label>Remarks<textarea name="remarks" maxlength="500" rows="2"></textarea></label>
    <?php dialog_end('Save');
}
if (can('equipment.delete')) {
    dialog_start('d-delete', 'Delete equipment', 'delete'); echo '<p>This removes it from the list for good. The deletion is kept in the logs.</p>'; dialog_end('Delete', 'danger');
}
page_end();
