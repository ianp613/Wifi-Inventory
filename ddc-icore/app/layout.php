<?php
/** Asset URL with a version stamp, so browsers fetch the new file after an update instead of using an old cached copy. */
function asset(string $path): string
{
    $f = __DIR__ . '/../public/' . $path;
    return $path . (is_file($f) ? '?v=' . substr(md5_file($f), 0, 10) : '');   // changes whenever the file's content changes, so browsers never keep an old copy
}

function head_html(string $title): void
{
    $th = user_theme(); ?>
<!doctype html>
<html lang="en" data-theme="<?= e($th['theme']) ?>" data-fx="<?= (int) $th['fx'] ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="stylesheet" href="<?= e(asset('assets/vendor/sweetalert2/sweetalert2.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/themes.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
<script src="<?= e(asset('assets/vendor/sweetalert2/sweetalert2.min.js')) ?>" defer></script>
<script src="<?= e(asset('assets/app.js')) ?>" defer></script>
</head>
<?php }

/** Hands the messages to app.js, which shows them with SweetAlert2. */
function flashes(): void
{
    if (empty($_SESSION['flash'])) return;
    echo '<div id="flash-data" hidden data-app="' . e(APP_NAME) . '" data-messages="' . e(json_encode($_SESSION['flash'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"></div>';
    unset($_SESSION['flash']);
}

function icon(string $name): string
{
    $paths = [
        'warning'  => '<path d="M12 3L2 20h20L12 3zM12 10v4M12 17h.01"/>',
        'out'      => '<path d="M12 21a9 9 0 100-18 9 9 0 000 18zM9 9l6 6M15 9l-6 6"/>',
        'clock'    => '<path d="M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2"/>',
        'stock'    => '<path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/>',
        'requests' => '<path d="M9 4h6v3H9zM9 5H5v16h14V5h-4M8 13l3 3 5-6"/>',
        'reports'  => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'logs'     => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'users'    => '<path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8M22 21v-2a4 4 0 00-3-3.9M16 3.1a4 4 0 010 7.8"/>',
        'consumables' => '<path d="M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8"/>',
        'equipment' => '<path d="M3 5h18v10H3zM8 21h8M12 15v6"/>',
        'location' => '<path d="M12 21s7-6.2 7-11a7 7 0 10-14 0c0 4.8 7 11 7 11zM12 12a2 2 0 100-4 2 2 0 000 4z"/>',
        'manageable' => '<path d="M4 14h16v6H4zM7 14V9M12 14V6M17 14V9M8 17h.01M12 17h.01"/>',
        'unmanageable' => '<path d="M4 10h16M6 10V5h12v5M6 10v10M18 10v10M6 15h12"/>',
        'settings' => '<path d="M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z"/>',
        'shield'   => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3zM9 12l2 2 4-4"/>',
        'palette'  => '<path d="M12 3a9 9 0 100 18c1.1 0 1.8-.8 1.8-1.7 0-.5-.2-.9-.5-1.2-.3-.3-.5-.7-.5-1.2 0-.9.8-1.7 1.7-1.7H17a4 4 0 004-4c0-4.4-4-8.2-9-8.2zM7.5 12h.01M9.5 8h.01M14.5 8h.01"/>',
        'chevron'  => '<path d="M9 6l6 6-6 6"/>',
        'sign-out' => '<path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/>',
    ];
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' . $paths[$name] . '</svg>';
}

function page_start(string $title, string $active): void
{
    $u = current_user();
    $pending = can('request.decide') ? (int) db_run("SELECT COUNT(*) FROM inv_requests WHERE status = 'pending'")->fetchColumn() : 0;

    // Sections open and close like an accordion; only one is open at a time.
    $sections = [
        ['consumables', 'Consumables', $pending, [
            ['stock', 'index.php', 'Stock', 'stock', true],
            ['requests', 'requests.php', can('request.decide') ? 'Requests' : 'My requests', 'requests', true],
            ['reports', 'reports.php', 'Usage', 'reports', can('reports.view')],
        ]],
        ['equipment', 'Equipments', 0, [
            ['equip-manageable', 'equipment.php?category=manageable', 'Manageable', 'manageable', true],
            ['equip-unmanageable', 'equipment.php?category=unmanageable', 'Unmanageable', 'unmanageable', true],
            ['equip-locations', 'locations.php', 'Locations', 'location', can('equipment.edit')],
        ]],
        ['settings', 'Settings', 0, [
            ['settings-theme', 'theme.php', 'Theme', 'palette', true],
            ['settings-ip', 'ip_filter.php', 'IP Access Filter', 'shield', can('settings.manage')],
        ]],
    ];
    $single = [
        ['logs', 'logs.php', 'Logs', can('logs.view')],
        ['users', 'users.php', 'Users', can('users.manage')],
    ];
    head_html($title); ?>
<body>
<p class="cpr"><?= e(APP_COPYRIGHT)?></p>
<aside class="sidebar">
  <div class="brand">
    <img src="assets/img/logo-login.png" alt="Leyte ICORE">
    <small><?= e(APP_SUBTITLE." v".APP_VERSION) ?></small>
  </div>
  <nav>
  <?php foreach ($sections as [$gid, $gname, $badge, $links]):
      $open = in_array($active, array_column($links, 0), true); ?>
    <div class="group<?= $open ? ' open' : '' ?>" data-group>
      <button type="button" class="group-head" aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="g-<?= $gid ?>">
        <?= icon($gid) ?><span><?= e($gname) ?></span>
        <?php if ($badge): ?><b class="count" title="Waiting for approval"><?= $badge ?></b><?php endif; ?>
        <?= icon('chevron') ?>
      </button>
      <div class="group-body" id="g-<?= $gid ?>"<?= $open ? '' : ' inert' ?>><div>
      <?php foreach ($links as [$key, $href, $label, $ico, $show]): if (!$show) continue; ?>
        <a href="<?= e($href) ?>"<?= $key === $active ? ' class="active" aria-current="page"' : '' ?>><?= icon($ico) ?><span><?= e($label) ?></span>
          <?php if ($key === 'requests' && $pending): ?><b class="count"><?= $pending ?></b><?php endif; ?></a>
      <?php endforeach; ?>
      </div></div>
    </div>
  <?php endforeach; ?>
  <?php foreach ($single as [$key, $href, $label, $show]): if (!$show) continue; ?>
    <a href="<?= $href ?>"<?= $key === $active ? ' class="active" aria-current="page"' : '' ?>><?= icon($key) ?><span><?= e($label) ?></span></a>
  <?php endforeach; ?>
  </nav>
  <div class="me">
    <span class="avatar"><?= e(mb_strtoupper(mb_substr($u['first_name'], 0, 1) . mb_substr($u['last_name'], 0, 1))) ?></span>
    <span class="who"><strong><?= e($u['first_name'] . ' ' . $u['last_name']) ?></strong><small><?= e(ROLES[$u['privilege']]) ?></small></span>
    <form method="post" action="logout.php" data-confirm="Do you want to end your current session?"><?= csrf_field() ?><button class="btn ghost small"><?= icon("sign-out") ?> Sign out</button></form>
  </div>
</aside>
<main>
<h1><?= e($title) ?></h1>
<?php flashes();
}

function page_end(): void { echo "</main>\n</body>\n</html>"; }

/** Opens a <dialog> form; app.js fills its inputs from the clicked button's data-* attributes. */
function dialog_start(string $id, string $title, string $action, string $class = ''): void
{
    echo '<dialog id="' . e($id) . '"' . ($class !== '' ? ' class="' . e($class) . '"' : '') . '><form method="post">' . csrf_field()
       . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id">'
       . '<h2>' . e($title) . '</h2><p class="subject" data-text="label"></p>';
}

function dialog_end(string $submit, string $class = 'primary'): void
{
    echo '<div class="actions"><button type="button" class="btn ghost" data-close>Cancel</button>'
       . '<button class="btn ' . e($class) . '">' . e($submit) . '</button></div></form></dialog>';
}
