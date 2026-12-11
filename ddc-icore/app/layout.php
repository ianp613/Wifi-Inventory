<?php
function head_html(string $title): void
{ ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="icon" type="image/png" href="assets/img/favicon.png">
<link rel="stylesheet" href="assets/vendor/sweetalert2/sweetalert2.min.css">
<link rel="stylesheet" href="assets/app.css">
<script src="assets/vendor/sweetalert2/sweetalert2.min.js" defer></script>
<script src="assets/app.js" defer></script>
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
    ];
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' . $paths[$name] . '</svg>';
}

function page_start(string $title, string $active): void
{
    $u = current_user();
    $nav = [['stock', 'index.php', 'Stock', true]];
    $nav[] = ['requests', 'requests.php', can('request.decide') ? 'Requests' : 'My requests', true];
    $nav[] = ['reports', 'reports.php', 'Usage', can('reports.view')];
    $nav[] = ['logs', 'logs.php', 'Logs', can('logs.view')];
    $nav[] = ['users', 'users.php', 'Users', can('users.manage')];
    $pending = can('request.decide') ? (int) db_run("SELECT COUNT(*) FROM inv_requests WHERE status = 'pending'")->fetchColumn() : 0;
    head_html($title); ?>
<body>
<aside class="sidebar">
  <div class="brand">
    <img src="assets/img/logo-login.png" alt="Leyte ICORE">
    <small><?= e(APP_SUBTITLE) ?></small>
  </div>
  <nav>
  <?php foreach ($nav as [$key, $href, $label, $show]): if (!$show) continue; ?>
    <a href="<?= $href ?>"<?= $key === $active ? ' class="active" aria-current="page"' : '' ?>><?= icon($key) ?><span><?= e($label) ?></span>
      <?php if ($key === 'requests' && $pending): ?><b class="count"><?= $pending ?></b><?php endif; ?></a>
  <?php endforeach; ?>
  </nav>
  <div class="me">
    <span class="avatar"><?= e(mb_strtoupper(mb_substr($u['first_name'], 0, 1) . mb_substr($u['last_name'], 0, 1))) ?></span>
    <span class="who"><strong><?= e($u['first_name'] . ' ' . $u['last_name']) ?></strong><small><?= e(ROLES[$u['privilege']]) ?></small></span>
    <form method="post" action="logout.php" data-confirm="Do you want to end your current session?"><?= csrf_field() ?><button class="btn ghost small">Sign out</button></form>
  </div>
</aside>
<main>
<h1><?= e($title) ?></h1>
<?php flashes();
}

function page_end(): void { echo "</main>\n</body>\n</html>"; }

/** Opens a <dialog> form; app.js fills its inputs from the clicked button's data-* attributes. */
function dialog_start(string $id, string $title, string $action): void
{
    echo '<dialog id="' . e($id) . '"><form method="post">' . csrf_field()
       . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id">'
       . '<h2>' . e($title) . '</h2><p class="subject" data-text="label"></p>';
}

function dialog_end(string $submit, string $class = 'primary'): void
{
    echo '<div class="actions"><button type="button" class="btn ghost" data-close>Cancel</button>'
       . '<button class="btn ' . e($class) . '">' . e($submit) . '</button></div></form></dialog>';
}
