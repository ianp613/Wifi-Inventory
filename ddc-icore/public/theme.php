<?php
require __DIR__ . '/../app/bootstrap.php';
require_login();

handle_post(function (string $action) {
    if ($action !== 'save') throw new UserError('Unknown action.');
    $theme = post('theme');
    if (!isset(THEMES[$theme])) throw new UserError('Choose a theme.');
    theme_save($theme, post('fx') === '1' ? (post('fx_force') === '1' ? 2 : 1) : 0);
}, 'theme.php');

$cur = user_theme();
$groups = [];
foreach (THEMES as $key => $t) $groups[$t[2]][$key] = $t;

page_start('Theme', 'settings-theme');
?>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <p class="muted" style="margin-top:0">Pick how the system looks for you. It is saved to your account, so it follows you to other computers.</p>
  <?php foreach ($groups as $group => $items): ?>
    <h2><?= e($group) ?></h2>
    <div class="themes">
    <?php foreach ($items as $key => [$label, $desc, , [$n, $b, $c, $a]]): ?>
      <label class="theme">
        <input type="radio" name="theme" value="<?= e($key) ?>" <?= $key === $cur['theme'] ? 'checked' : '' ?> data-autosubmit>
        <span class="prev<?= $key === 'system' ? ' sys' : '' ?>" style="--pn:<?= e($n) ?>;--pb:<?= e($b) ?>;--pc:<?= e($c) ?>;--pa:<?= e($a) ?>">
          <i class="pn"></i><span class="pm"><i class="pc"></i><i class="pa"></i></span>
        </span>
        <strong><?= e($label) ?></strong>
        <small><?= e($desc) ?></small>
      </label>
    <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
  <label class="check fxopt"><input type="checkbox" name="fx" value="1" <?= $cur['fx'] ? 'checked' : '' ?> data-autosubmit>
    <span>Show falling decorations on seasonal themes (snow, hearts, leaves…).</span></label>
  <label class="check fxopt motion-note" data-motion-note <?= $cur['fx'] === 2 ? '' : 'hidden' ?>><input type="checkbox" name="fx_force" value="1" <?= $cur['fx'] === 2 ? 'checked' : '' ?> data-autosubmit>
    <span><strong>Your device is set to reduce motion</strong> (for example Windows “Show animations” is off), so decorations are hidden. Tick this to show them anyway.</span></label>
</form>
<?php page_end();
