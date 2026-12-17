<?php
require __DIR__ . '/../app/bootstrap.php';
$me = require_login('settings.manage');

handle_post(function (string $action) {
    switch ($action) {
        case 'on':       ip_filter_toggle(true);                          break;
        case 'off':      ip_filter_toggle(false);                         break;
        case 'add':      ip_rule_add();                                   break;
        case 'remove':   ip_rule_delete((int) post('id'));                break;
        case 'exempt':   ip_exempt_set((int) post('id'), true);           break;
        case 'unexempt': ip_exempt_set((int) post('id'), false);          break;
        case 'trust':    proxy_trust('trust', post('addr'));              break;
        case 'untrust':  proxy_trust('untrust', post('addr'));            break;
        default: throw new UserError('Unknown action.');
    }
}, 'ip_filter.php');

$on  = ip_filter_enabled_now();
$ip  = client_ip(true);   // fresh lookup so what you see is current
$local = local_ip();
$rules = ipf_run('SELECT a.*, u.userid FROM inv_ip_allow a LEFT JOIN inv_users u ON u.id = a.created_by ORDER BY a.created_at DESC, a.id DESC')->fetchAll(PDO::FETCH_ASSOC);
$exempt = array_flip(ipf_run('SELECT user_id FROM inv_ip_exempt')->fetchAll(PDO::FETCH_COLUMN));
$users = db_run('SELECT * FROM inv_users WHERE is_active = 1 ORDER BY last_name, first_name')->fetchAll(PDO::FETCH_ASSOC);
$mineAllowed = ip_rule_allows($ip);
$mineExempt  = isset($exempt[$me['id']]);

page_start('IP Access Filter', 'settings-ip');
?>
<section class="card">
  <div class="toolbar">
    <div>
      <strong>Status:</strong>
      <span class="badge <?= $on ? 'ok' : '' ?>"><?= $on ? 'On' : 'Off' ?></span>
      <p class="muted small" style="margin:6px 0 0">
        <?= $on ? 'Only connections matching the addresses below, and whitelisted accounts, can sign in. The public IP must always be allowed first. Local rules (like 192.168.1.0/24) then limit which devices on that network can sign in.' : 'Anyone with a valid account can sign in from any address.' ?>
      </p>
    </div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $on ? 'off' : 'on' ?>">
      <button class="btn <?= $on ? 'danger' : 'primary' ?>"><?= $on ? 'Turn off' : 'Turn on' ?></button></form>
  </div>
  <?php $how = client_source(); ?>
  <?php if ($how === 'untrusted'): ?>
  <div class="notice warn" style="margin:12px 0 0">
    <strong>Visitor addresses are not trusted yet.</strong>
    <p class="small" style="margin:6px 0">Requests reach the server through <strong class="mono"><?= e($_SERVER['REMOTE_ADDR'] ?? '') ?></strong>, which passes on visitor addresses
      (<?= e(implode(', ', array_filter([isset($_SERVER['HTTP_CF_CONNECTING_IP']) ? 'CF-Connecting-IP ' . $_SERVER['HTTP_CF_CONNECTING_IP'] : '', isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? 'X-Forwarded-For ' . $_SERVER['HTTP_X_FORWARDED_FOR'] : '']))) ?>),
      but is not a trusted proxy. Until it is trusted, the real address of each visitor is unknown, so accounts that are not whitelisted are <strong>blocked</strong>.</p>
    <p class="small" style="margin:6px 0">If <span class="mono"><?= e($_SERVER['REMOTE_ADDR'] ?? '') ?></span> is your Cloudflare tunnel (cloudflared) or reverse proxy, trust it:</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="trust"><input type="hidden" name="addr" value="<?= e($_SERVER['REMOTE_ADDR'] ?? '') ?>">
      <button class="btn primary">Trust <?= e($_SERVER['REMOTE_ADDR'] ?? '') ?></button></form>
  </div>
  <?php endif; ?>
  <p class="small" style="margin:12px 0 0">
  <?php if ($how === 'untrusted'): ?>
    <span class="err">Your public IP address cannot be known until the proxy above is trusted.</span>
  <?php elseif ($ip === null): ?>
    <span class="err">Your public IP address could not be detected.</span> The server needs internet access to look it up (see PUBLIC_IP_SERVICES in app/config.php).
  <?php else: ?>
    Your public IP address: <strong class="mono"><?= e($ip) ?></strong>
    — <?= $mineExempt ? 'your account is whitelisted' : ($mineAllowed ? 'authorized' : '<span class="err">not authorized</span>') ?>.
    <?php if ($ip !== $local): ?><span class="muted">(Your address as the server sees it: <?= e($local) ?>.)</span><?php endif; ?>
  <?php endif; ?></p>
  <?php $notes = [
      'untrusted'  => 'Visitor addresses passed on by the proxy are being ignored until you trust it.',
      'cloudflare' => 'Detected through Cloudflare (the visitor address Cloudflare passes on).',
      'proxy'      => 'Detected from the address your reverse proxy or tunnel passes on.',
      'direct'     => 'Detected from a direct connection to the server.',
      'network'    => 'You reach the server from inside its own network, so the network\'s public IP is used. Everyone connecting this way shares that one address.']; ?>
  <p class="muted small" style="margin:6px 0 0"><?= e($notes[$how]) ?></p>
  <details class="small" style="margin-top:8px"><summary class="muted" style="cursor:pointer">Connection details (for troubleshooting)</summary>
    <table style="margin-top:6px"><tbody>
    <?php foreach (['REMOTE_ADDR' => 'Connecting address', 'HTTP_CF_CONNECTING_IP' => 'CF-Connecting-IP', 'HTTP_X_FORWARDED_FOR' => 'X-Forwarded-For', 'HTTP_X_REAL_IP' => 'X-Real-IP'] as $k => $label): ?>
      <tr><td><?= e($label) ?></td><td class="mono"><?= e($_SERVER[$k] ?? '—') ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  </details>
  <?php if ($stored = array_filter(array_map('trim', explode(',', setting_get('trusted_proxies'))))): ?>
  <p class="small" style="margin:10px 0 4px"><strong>Trusted tunnel / proxy addresses</strong></p>
  <?php foreach ($stored as $addr): ?>
    <form method="post" class="small" style="display:flex;gap:10px;align-items:center;margin:4px 0"><?= csrf_field() ?><input type="hidden" name="action" value="untrust"><input type="hidden" name="addr" value="<?= e($addr) ?>">
      <span class="mono"><?= e($addr) ?></span><button class="btn small">Stop trusting</button></form>
  <?php endforeach; endif; ?>
</section>

<section class="card compact" data-table>
  <div class="toolbar">
    <strong>Authorized IP addresses</strong>
    <button class="btn primary" data-open="d-add">+ Add IP address</button>
  </div>
  <div class="scroll"><table>
    <thead><tr><th>IP address / range</th><th>Label</th><th class="opt">Added by</th><th class="opt">Added</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rules as $r): ?>
      <tr>
        <td class="mono"><strong><?= e($r['rule']) ?></strong> <span class="badge"><?= is_public_ip(explode('/', $r['rule'])[0]) ? 'Public' : 'Local' ?></span><?= (ip_matches($local, $r['rule']) || ($ip !== null && ip_matches($ip, $r['rule']))) ? ' <span class="badge ok">You</span>' : '' ?></td>
        <td><?= e($r['label'] ?: '—') ?></td>
        <td class="opt"><?= e($r['userid'] ?? '—') ?></td>
        <td class="opt nowrap"><?= e(substr($r['created_at'], 0, 16)) ?></td>
        <td class="row-actions"><button class="btn small danger" data-open="d-remove" data-id="<?= (int) $r['id'] ?>" data-label="<?= e($r['rule'] . ($r['label'] ? ' — ' . $r['label'] : '')) ?>">Remove</button></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if (!$rules): ?><p class="empty">No authorized addresses yet.</p><?php endif; ?>
  <div class="pager" data-pager></div>
</section>

<section class="card compact" data-table>
  <div class="toolbar">
    <div><strong>Whitelisted accounts</strong><p class="muted small" style="margin:2px 0 0">These accounts can sign in from anywhere, whatever the filter says.</p></div>
    <input type="search" placeholder="Search accounts…" aria-label="Search accounts" data-search>
  </div>
  <div class="scroll"><table>
    <thead><tr><th data-sort>User ID</th><th data-sort>Name</th><th data-sort class="opt">Privilege</th><th data-sort>Sign in from</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): $w = isset($exempt[$u['id']]); ?>
      <tr>
        <td><strong><?= e($u['userid']) ?></strong></td>
        <td><?= e(full_name($u)) ?></td>
        <td class="opt"><span class="badge role-<?= e($u['privilege']) ?>"><?= e(ROLES[$u['privilege']]) ?></span></td>
        <td data-value="<?= $w ? 'a' : 'b' ?>"><?= $w ? '<span class="badge ok">Anywhere</span>' : 'Authorized IPs only' ?></td>
        <td class="row-actions">
          <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $w ? 'unexempt' : 'exempt' ?>"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
            <button class="btn small <?= $w ? '' : 'success' ?>"><?= $w ? 'Remove whitelist' : 'Whitelist' ?></button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="pager" data-pager></div>
</section>
<?php
dialog_start('d-add', 'Add authorized IP address', 'add'); ?>
  <label>IP address or range<input name="rule" required maxlength="50" placeholder="203.177.127.150 or 192.168.1.0/24"></label>
  <label>Label<input name="label" maxlength="100" placeholder="e.g. Main office, Annex building"></label>
  <p class="muted small">
    <?php if ($ip !== null): ?><button type="button" class="btn small" data-fill="rule" data-value="<?= e($ip) ?>">Use my public IP (<?= e($ip) ?>)</button><?php endif; ?>
    <?php if ($local !== $ip): ?> <button type="button" class="btn small" data-fill="rule" data-value="<?= e($local) ?>">Use my local IP (<?= e($local) ?>)</button><?php endif; ?><br>
    A <strong>public</strong> IP is the one whatismyipaddress.com shows for your network. A <strong>local</strong> address is the one inside your network, like 192.168.1.20 or a range like 192.168.1.0/24, so you can limit which devices inside the network may sign in. A local rule alone allows nobody: there must be a public rule too, and the visitor must match both.</p>
<?php dialog_end('Add');
dialog_start('d-remove', 'Remove IP address', 'remove'); echo '<p>People connecting from this address will no longer be able to sign in, unless their account is whitelisted.</p>'; dialog_end('Remove', 'danger');
page_end();
