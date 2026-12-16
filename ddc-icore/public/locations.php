<?php
require __DIR__ . '/../app/bootstrap.php';
require_login();
require_permission('equipment.edit');

handle_post(function (string $action) {
    switch ($action) {
        case 'building':      location_add_building(); break;
        case 'items':         location_add_items((int) post('id'), post('kind')); break;
        case 'remove':        location_remove_item((int) post('id'), post('kind')); break;
        case 'delbuilding':   require_permission('equipment.delete'); location_delete_building((int) post('id')); break;
        default: throw new UserError('Unknown action.');
    }
}, 'locations.php');

$catalog = location_catalog();
$canDelete = can('equipment.delete');

page_start('Locations', 'equip-locations');
?>
<section class="card compact">
  <div class="toolbar">
    <p class="muted" style="margin:0">Buildings, rooms and projects offered when you add or edit equipment. Equipment keeps the location it was saved with, even if you remove an entry here later.</p>
    <button class="btn primary" data-open="d-building" data-label="">+ Add building</button>
  </div>
</section>

<div class="loc-grid">
<?php foreach ($catalog as $name => $b): ?>
  <section class="card loc-card">
    <div class="loc-head">
      <h2><?= e($name) ?></h2>
      <?php if ($canDelete): ?><button class="btn small danger" data-open="d-delbuilding" data-id="<?= $b['id'] ?>" data-label="<?= e($name) ?>">Delete</button><?php endif; ?>
    </div>
    <?php foreach (['room' => ['Rooms', 'rooms'], 'project' => ['Projects', 'projects']] as $kind => [$title, $key]): ?>
      <div class="loc-sec">
        <h3><span><?= $title ?> (<?= count($b[$key]) ?>)</span>
          <button class="btn small" data-open="d-items" data-id="<?= $b['id'] ?>" data-kind="<?= $kind ?>" data-label="Add <?= $key ?> to <?= e($name) ?>">+ Add</button></h3>
        <div class="chips">
          <?php foreach ($b[$key] as $it): ?>
            <span class="chip"><?= e($it['name']) ?><button type="button" title="Remove" aria-label="Remove <?= e($it['name']) ?>" data-open="d-remove" data-id="<?= $it['id'] ?>" data-kind="<?= $kind ?>" data-label="<?= e($it['name'] . ' — ' . $name) ?>">×</button></span>
          <?php endforeach; ?>
          <?php if (!$b[$key]): ?><span class="muted small">None yet.</span><?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>
</div>
<?php if (!$catalog): ?><p class="empty">No buildings yet. Add one to get started.</p><?php endif; ?>
<?php
dialog_start('d-building', 'Add building', 'building'); ?>
  <label>Building name<input name="name" required maxlength="100" placeholder="e.g. 3rd Flr. Annex Building"></label>
  <label>Rooms <span class="muted">(one per line)</span><textarea name="rooms" rows="5" placeholder="Production Area&#10;Server Room"></textarea></label>
  <label>Projects <span class="muted">(one per line)</span><textarea name="projects" rows="5" placeholder="IT&#10;Utility"></textarea></label>
<?php dialog_end('Add building');
dialog_start('d-items', 'Add to building', 'items'); ?>
  <input type="hidden" name="kind">
  <label>Names <span class="muted">(one per line)</span><textarea name="names" required rows="5"></textarea></label>
<?php dialog_end('Add');
dialog_start('d-remove', 'Remove from list', 'remove'); ?>
  <input type="hidden" name="kind">
  <p>Equipment already saved with this keeps its location. It just won't be offered in the list any more.</p>
<?php dialog_end('Remove', 'danger');
if ($canDelete) {
    dialog_start('d-delbuilding', 'Delete building', 'delbuilding'); ?>
    <p>This removes the building and its rooms and projects from the list. Equipment already saved with it keeps its location.</p>
    <?php dialog_end('Delete', 'danger');
}
page_end();
