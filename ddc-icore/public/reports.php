<?php
require __DIR__ . '/../app/bootstrap.php';
require_login('reports.view');

$view  = in_array(query('view'), ['daily', 'monthly', 'yearly'], true) ? query('view') : 'monthly';
$year  = max(2000, min(2100, (int) query('year', date('Y'))));
$month = max(1, min(12, (int) query('month', date('n'))));
$item  = max(0, (int) query('item', '0'));

$itemSql    = $item ? ' AND r.item_id = ?' : '';
$itemParams = $item ? [$item] : [];
if ($view === 'daily') {
    $from = sprintf('%04d-%02d-01', $year, $month);
    $to   = date('Y-m-d', strtotime("$from +1 month"));
    $bucket = 'DAY(r.claimed_at)';
    $labels = array_combine($r = range(1, (int) date('t', strtotime($from))), $r);
    $period = date('F Y', strtotime($from));
} elseif ($view === 'monthly') {
    $from = "$year-01-01"; $to = ($year + 1) . '-01-01';
    $bucket = 'MONTH(r.claimed_at)';
    $labels = [];
    for ($m = 1; $m <= 12; $m++) $labels[$m] = date('M', mktime(0, 0, 0, $m, 1));
    $period = (string) $year;
} else {
    $from = ($year - 4) . '-01-01'; $to = ($year + 1) . '-01-01';
    $bucket = 'YEAR(r.claimed_at)';
    $labels = array_combine($r = range($year - 4, $year), $r);
    $period = ($year - 4) . '–' . $year;
}
$base   = "FROM inv_requests r WHERE r.status = 'claimed' AND r.claimed_at >= ? AND r.claimed_at < ?$itemSql";
$params = array_merge([$from, $to], $itemParams);

$series = db_run("SELECT $bucket AS k, SUM(r.quantity) AS q $base GROUP BY k", $params)->fetchAll(PDO::FETCH_KEY_PAIR);
$topUsers = db_run(
    "SELECT u.first_name, u.middle_name, u.last_name, t.q FROM
       (SELECT r.user_id, SUM(r.quantity) AS q $base GROUP BY r.user_id) t
       JOIN inv_users u ON u.id = t.user_id ORDER BY t.q DESC LIMIT 8", $params)->fetchAll(PDO::FETCH_ASSOC);
$topItems = db_run(
    "SELECT i.name, i.unit, t.q FROM
       (SELECT r.item_id, SUM(r.quantity) AS q $base GROUP BY r.item_id) t
       JOIN inv_items i ON i.id = t.item_id ORDER BY t.q DESC LIMIT 8", $params)->fetchAll(PDO::FETCH_ASSOC);
$items = db_run('SELECT id, name FROM inv_items ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$max = max(1, ...array_values($series ?: [0]));
$total = array_sum($series);

function ranking(array $rows, callable $name): void
{
    if (!$rows) { echo '<p class="empty">No claims in this period.</p>'; return; }
    $top = $rows[0]['q'];
    echo '<ol class="ranking">';
    foreach ($rows as $r) {
        echo '<li><span>' . e($name($r)) . '</span><b>' . (int) $r['q'] . '</b><i style="width:' . round($r['q'] / $top * 100) . '%"></i></li>';
    }
    echo '</ol>';
}

page_start('Usage', 'reports');
?>
<form method="get" class="card filters">
  <label>Show<select name="view" data-autosubmit>
    <?php foreach (['daily' => 'Daily', 'monthly' => 'Monthly', 'yearly' => 'Yearly'] as $k => $v): ?>
    <option value="<?= $k ?>"<?= $k === $view ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
  </select></label>
  <?php if ($view === 'daily'): ?>
  <label>Month<select name="month" data-autosubmit>
    <?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>"<?= $m === $month ? ' selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option><?php endfor; ?>
  </select></label>
  <?php endif; ?>
  <label>Year<input type="number" name="year" value="<?= $year ?>" min="2000" max="2100" data-autosubmit></label>
  <label>Item<select name="item" data-autosubmit>
    <option value="0">All items</option>
    <?php foreach ($items as $id => $name): ?><option value="<?= (int) $id ?>"<?= (int) $id === $item ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
  </select></label>
  <button class="btn">Apply</button>
</form>

<section class="card">
  <h2>Quantity claimed · <?= e($period) ?> <span class="muted">(total <?= (int) $total ?>)</span></h2>
  <div class="scroll">
  <div class="chart">
    <?php foreach ($labels as $k => $label): $q = (int) ($series[$k] ?? 0); ?>
      <div class="col" title="<?= e("$label: $q") ?>">
        <div class="plot"><span class="val"><?= $q ?: '' ?></span><div class="bar" style="height:<?= round($q / $max * 85, 1) ?>%"></div></div>
        <span class="lbl"><?= e($label) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
  </div>
</section>

<div class="split">
  <section class="card"><h2>Top users</h2><?php ranking($topUsers, fn($r) => full_name($r)); ?></section>
  <section class="card"><h2>Most used items</h2><?php ranking($topItems, fn($r) => "{$r['name']} (" . unit_abbr($r['unit']) . ")"); ?></section>
</div>
<?php page_end();
