<?php
require __DIR__ . '/../app/bootstrap.php';
$me = require_login();
$decide = can('request.decide');

$tabs = ['' => 'All', 'pending' => 'For approval', 'approved' => 'Approved', 'claimed' => 'Claimed', 'declined' => 'Declined'];
$status = query('status');
if (!isset($tabs[$status])) $status = '';

handle_post(function (string $action) {
    require_permission('request.decide');
    request_step((int) post('id'), $action);
}, 'requests.php' . ($status !== '' ? "?status=$status" : ''));

$where = []; $params = [];
if (!$decide)       { $where[] = 'r.user_id = ?'; $params[] = $me['id']; }   // users see only their own
if ($status !== '') { $where[] = 'r.status = ?';  $params[] = $status; }
$rows = db_run(
    'SELECT r.*, i.name AS item, i.unit, u.first_name, u.middle_name, u.last_name,
            d.first_name AS d_first, d.last_name AS d_last
       FROM inv_requests r
       JOIN inv_items i ON i.id = r.item_id
       JOIN inv_users u ON u.id = r.user_id
  LEFT JOIN inv_users d ON d.id = r.decided_by '
    . ($where ? 'WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY r.created_at DESC, r.id DESC',
    $params
)->fetchAll(PDO::FETCH_ASSOC);

page_start($decide ? 'Requests' : 'My requests', 'requests');
?>
<nav class="tabs">
  <?php foreach ($tabs as $key => $label): ?>
    <a href="requests.php<?= $key !== '' ? "?status=$key" : '' ?>"<?= $key === $status ? ' class="active"' : '' ?>><?= $label ?></a>
  <?php endforeach; ?>
</nav>
<section class="card" data-table>
  <div class="toolbar"><input type="search" placeholder="Search requests…" aria-label="Search requests" data-search></div>
  <div class="scroll">
  <table>
    <thead><tr>
      <?php if ($decide): ?><th data-sort>Requested by</th><?php endif; ?>
      <th data-sort>Item</th><th data-sort class="num">Qty</th><th data-sort>Remarks</th><th data-sort>Status</th><th data-sort>Date</th>
      <?php if ($decide): ?><th></th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $data = ' data-id="' . (int) $r['id'] . '" data-label="' . e("{$r['quantity']} " . unit_abbr($r['unit']) . " of {$r['item']} for " . full_name($r)) . '"'; ?>
      <tr>
        <?php if ($decide): ?><td><?= e(full_name($r)) ?></td><?php endif; ?>
        <td><?= e($r['item']) ?></td>
        <td class="num" data-value="<?= (int) $r['quantity'] ?>"><?= (int) $r['quantity'] ?> <span class="muted"><?= e(unit_abbr($r['unit'])) ?></span></td>
        <td><?= e($r['remarks']) ?><?php if ($r['decision_note'] !== ''): ?><small>Note: <?= e($r['decision_note']) ?></small><?php endif; ?></td>
        <td><span class="badge <?= e($r['status']) ?>"><?= $tabs[$r['status']] ?></span>
            <?php if ($r['d_first']): ?><small>by <?= e($r['d_first'] . ' ' . $r['d_last']) ?></small><?php endif; ?></td>
        <td class="nowrap"><?= e(substr($r['created_at'], 0, 16)) ?></td>
        <?php if ($decide): ?>
        <td class="row-actions">
          <?php if ($r['status'] === 'pending'): ?>
            <button class="btn small primary" data-open="d-approve"<?= $data ?>>Approve</button>
            <button class="btn small danger" data-open="d-decline"<?= $data ?>>Decline</button>
          <?php elseif ($r['status'] === 'approved'): ?>
            <button class="btn small success" data-open="d-claim"<?= $data ?>>Mark as claimed</button>
            <button class="btn small danger" data-open="d-decline"<?= $data ?>>Decline</button>
          <?php endif; ?>
        </td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if (!$rows): ?><p class="empty">No requests here<?= $decide ? '' : '. Request an item from the Stock page' ?>.</p><?php endif; ?>
  <div class="pager" data-pager></div>
</section>
<?php
if ($decide) {
    dialog_start('d-approve', 'Approve request', 'approve'); dialog_end('Approve');
    dialog_start('d-decline', 'Decline request', 'decline');
    echo '<label>Reason (shown to the requester)<input name="note" maxlength="255"></label>';
    dialog_end('Decline', 'danger');
    dialog_start('d-claim', 'Mark as claimed', 'claim');
    echo '<p>The quantity will be deducted from stock.</p>';
    dialog_end('Confirm claim', 'success');
}
page_end();
