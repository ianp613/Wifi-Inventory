<?php
require __DIR__ . '/../app/bootstrap.php';
require_login();

handle_post(function (string $action) {
    $id = (int) post('id');
    switch ($action) {
        case 'request': require_permission('request.create'); request_create($id); break;
        case 'create':  require_permission('item.create');    item_create();       break;
        case 'edit':    require_permission('item.edit');      item_edit($id);      break;
        case 'restock': require_permission('item.restock');   item_restock($id);   break;
        case 'adjust':  require_permission('item.adjust');    item_adjust($id);    break;
        case 'archive': require_permission('item.archive');   item_archive($id);   break;
        default: throw new UserError('Unknown action.');
    }
}, 'index.php');

$items = items_with_reserved();
$staff = can('item.restock') || can('item.edit') || can('request.decide');
$low = $out = 0;
foreach ($items as &$i) {
    $i['available'] = (int) $i['stock'] - (int) $i['reserved'];
    $i['level'] = $i['available'] <= 0 ? 'out' : ($i['available'] <= $i['restock_point'] ? 'low' : 'ok');
    if ($i['level'] === 'out') $out++;
    if ($i['level'] === 'low') $low++;
}
unset($i);
// Most urgent first: out of stock, restock needed, then in stock; each group A-Z.
$rank = ['out' => 0, 'low' => 1, 'ok' => 2];
usort($items, fn($a, $b) => [$rank[$a['level']], mb_strtolower($a['name'])] <=> [$rank[$b['level']], mb_strtolower($b['name'])]);
$labels = ['ok' => 'In stock', 'low' => 'Restock needed', 'out' => 'Out of stock'];

page_start('Consumable stock', 'stock');
?>
<section class="stats">
  <div class="card stat"><i><?= icon('stock') ?></i><b><?= count($items) ?></b><span>Items</span></div>
  <div class="card stat warn"><i><?= icon('warning') ?></i><b><?= $low ?></b><span>Restock needed</span></div>
  <div class="card stat bad"><i><?= icon('out') ?></i><b><?= $out ?></b><span>Out of stock</span></div>
  <?php if (can('request.decide')): ?>
  <a class="card stat info" href="requests.php?status=pending"><i><?= icon('clock') ?></i><b><?= (int) db_run("SELECT COUNT(*) FROM inv_requests WHERE status='pending'")->fetchColumn() ?></b><span>For approval</span></a>
  <?php endif; ?>
</section>

<section class="card compact" data-table>
  <div class="toolbar">
    <input type="search" placeholder="Search items…" aria-label="Search items" data-search>
    <?php if (can('item.create')): ?><button class="btn primary" data-open="d-create" data-restock_point="5" data-stock="0">+ Add item</button><?php endif; ?>
  </div>
  <div class="scroll">
  <table>
    <thead><tr>
      <th data-sort>Item</th><th data-sort class="opt">Measurement</th><th data-sort class="opt">Unit</th>
      <?php if ($staff): ?><th data-sort class="num">On hand</th><th data-sort class="num">Reserved</th><?php endif; ?>
      <th data-sort class="num"><?= $staff ? 'Available' : 'Remaining' ?></th><th data-sort class="num opt">Restock point</th><th data-sort class="opt">Status</th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($items as $i):
        $data = '';
        foreach (['id', 'name', 'measurement_type', 'unit', 'restock_point', 'stock'] as $k) $data .= " data-$k=\"" . e($i[$k]) . '"';
        $data .= ' data-label="' . e($i['name']) . '"'; ?>
      <tr>
        <td><strong><?= e($i['name']) ?></strong></td>
        <td class="opt"><?= e($i['measurement_type']) ?></td>
        <td class="opt"><?= e($i['unit']) ?></td>
        <?php if ($staff): ?><td class="num"><?= (int) $i['stock'] ?></td><td class="num"><?= (int) $i['reserved'] ?></td><?php endif; ?>
        <td class="num" data-value="<?= $i['available'] ?>"><strong><?= $i['available'] ?></strong> <span class="muted sm-only"><?= e(unit_abbr($i['unit'])) ?></span></td>
        <td class="num opt"><?= (int) $i['restock_point'] ?></td>
        <td class="opt"><span class="badge <?= $i['level'] ?>"><?= $labels[$i['level']] ?></span></td>
        <td class="row-actions">
          <?php if (can('request.create')): ?><button class="btn small primary" data-open="d-request"<?= $data ?><?= $i['available'] <= 0 ? ' disabled' : '' ?>>Request</button><?php endif; ?>
          <?php if (can('item.restock')): ?><button class="btn small success" data-open="d-restock"<?= $data ?>>Restock</button><?php endif; ?>
          <?php if (can('item.edit')): ?><button class="btn small" data-open="d-edit"<?= $data ?>>Edit</button><?php endif; ?>
          <?php if (can('item.adjust')): ?><button class="btn small" data-open="d-adjust"<?= $data ?>>Count</button><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if (!$items): ?><p class="empty">No items yet.</p><?php endif; ?>
  <div class="pager" data-pager></div>
</section>

<?php
$itemFields = function () { ?>
  <label>Item name<input name="name" required maxlength="120"></label>
  <div class="row">
    <label>Measurement<select name="measurement_type" required>
      <option value="">-- Select Measurement --</option>
      <?php foreach (array_keys(MEASUREMENTS) as $m): ?><option><?= e($m) ?></option><?php endforeach; ?>
    </select></label>
    <label>Unit<select name="unit" required data-units="<?= e(json_encode(MEASUREMENTS, JSON_UNESCAPED_UNICODE)) ?>">
      <option value="">-- Select Unit --</option>
    </select></label>
  </div>
  <label>Restock point<input type="number" name="restock_point" required min="0"></label>
<?php };

if (can('request.create')) {
    dialog_start('d-request', 'Request item', 'request'); ?>
    <label>Quantity<input type="number" name="quantity" required min="1" value="1"></label>
    <label>Remarks / purpose<textarea name="remarks" required maxlength="255" rows="3"></textarea></label>
    <?php dialog_end('Send request');
}
if (can('item.create')) {
    dialog_start('d-create', 'Add item', 'create'); $itemFields(); ?>
    <label>Opening stock<input type="number" name="stock" required min="0"></label>
    <?php dialog_end('Add item');
}
if (can('item.edit'))    { dialog_start('d-edit', 'Edit item', 'edit'); $itemFields(); dialog_end('Save changes'); }
if (can('item.restock')) {
    dialog_start('d-restock', 'Restock', 'restock'); ?>
    <label>Quantity to add<input type="number" name="quantity" required min="1"></label>
    <label>Note (supplier, reference no.)<input name="note" maxlength="200"></label>
    <?php dialog_end('Add stock', 'success');
}
if (can('item.adjust')) {
    dialog_start('d-adjust', 'Correct stock count', 'adjust'); ?>
    <label>Actual count on hand<input type="number" name="stock" required min="0"></label>
    <label>Reason<input name="note" required maxlength="200"></label>
    <?php dialog_end('Save count');
}
page_end();
