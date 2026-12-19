<?php
/** Asset URL with a version stamp, so browsers fetch the new file after an update instead of using an old cached copy. */
function asset(string $path): string
{
    $f = __DIR__ . '/../public/' . $path;
    return $path . (is_file($f) ? '?v=' . substr(md5_file($f), 0, 10) : '');
}

function head_html(string $title): void
{ ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e(asset('assets/img/favicon.svg')) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/vendor/sweetalert2/sweetalert2.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
<script src="<?= e(asset('assets/vendor/sweetalert2/sweetalert2.min.js')) ?>" defer></script>
<script src="<?= e(asset('assets/app.js')) ?>" defer></script>
</head>
<?php }

function flashes(): void
{
    if (empty($_SESSION['flash'])) return;
    echo '<div id="flash-data" hidden data-app="' . e(APP_NAME) . '" data-messages="' . e(json_encode($_SESSION['flash'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"></div>';
    unset($_SESSION['flash']);
}

function icon(string $name): string
{
    $paths = [
        'warning'   => '<path d="M12 3L2 20h20L12 3zM12 10v4M12 17h.01"/>',
        'out'       => '<path d="M12 21a9 9 0 100-18 9 9 0 000 18zM9 9l6 6M15 9l-6 6"/>',
        'clock'     => '<path d="M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2"/>',
        'logs'      => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'dashboard' => '<path d="M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z"/>',
        'macs'      => '<path d="M5 12.5a10 10 0 0114 0M8.5 16a5 5 0 017 0M12 19.5h.01M2 9a15 15 0 0120 0"/>',
        'vouchers'  => '<path d="M3 8a2 2 0 012-2h14a2 2 0 012 2v2a2 2 0 000 4v2a2 2 0 01-2 2H5a2 2 0 01-2-2v-2a2 2 0 000-4V8zM13 6v12"/>',
        'networks'  => '<path d="M4 4h16v6H4zM4 14h16v6H4zM8 7h.01M8 17h.01"/>',
        'chip'      => '<path d="M7 7h10v10H7zM9 3v4M15 3v4M9 17v4M15 17v4M3 9h4M3 15h4M17 9h4M17 15h4"/>',
    ];
    return '<svg viewBox="0 0 24 24" aria-hidden="true">' . $paths[$name] . '</svg>';
}

function page_start(string $title, string $active): void
{
    $u = current_user();
    $nav = [
        ['dashboard', 'index.php', 'Dashboard', true],
        ['macs', 'macs.php', 'MAC addresses', true],
        ['vouchers', 'vouchers.php', 'Vouchers', true],
        ['networks', 'networks.php', 'Networks', can('network.manage')],
        ['logs', 'logs.php', 'Logs', true],
    ];
    head_html($title); ?>
<body>
<p class="cpr"><?= e(APP_COPYRIGHT)?></p>
<header class="topbar">
  <a class="brand" href="index.php"><span class="mark"><?= icon('macs') ?></span><b>Network Console</b></a>
  <nav>
  <?php foreach ($nav as [$key, $href, $label, $show]): if (!$show) continue; ?>
    <a href="<?= $href ?>"<?= $key === $active ? ' class="active" aria-current="page"' : '' ?>><?= icon($key) ?><span><?= e($label) ?></span></a>
  <?php endforeach; ?>
  </nav>
  <?php if ($u): ?>
  <div class="me">
    <span class="avatar"><?= e(mb_strtoupper(mb_substr($u['first_name'], 0, 1) . mb_substr($u['last_name'], 0, 1))) ?></span>
    <span class="who"><strong><?= e($u['first_name'] . ' ' . $u['last_name']) ?></strong><small><?= e(ROLES[$u['privilege']] ?? '') ?></small></span>
    <form method="post" action="logout.php" data-confirm="Do you want to end your current session?"><?= csrf_field() ?><button class="btn small">Sign out</button></form>
  </div>
  <?php endif; ?>
</header>
<main>
<h1><?= e($title) ?></h1>
<?php flashes();
}

function page_end(): void { echo "</main>\n</body>\n</html>"; }

/** Opens a <dialog> form. $busy (optional) is the text shown while a slow controller call runs. */
function dialog_start(string $id, string $title, string $action, string $busy = ''): void
{
    echo '<dialog id="' . e($id) . '"><form method="post"' . ($busy !== '' ? ' data-busy="' . e($busy) . '"' : '') . '>' . csrf_field()
       . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id">'
       . '<h2>' . e($title) . '</h2><p class="subject" data-text="label"></p>';
}

function dialog_end(string $submit, string $class = 'primary'): void
{
    echo '<div class="actions"><button type="button" class="btn ghost" data-close>Cancel</button>'
       . '<button class="btn ' . e($class) . '">' . e($submit) . '</button></div></form></dialog>';
}

/** <option>s for networks. */
function network_options(array $nets, string $placeholder = '-- Select Network --'): string
{
    $h = '<option value="">' . e($placeholder) . '</option>';
    foreach ($nets as $n) $h .= '<option value="' . (int) $n['id'] . '">' . e($n['name']) . '</option>';
    return $h;
}
