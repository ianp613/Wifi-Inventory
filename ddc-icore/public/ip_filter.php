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
        default: throw new UserError('Unknown action.');
    }
}, 'ip_filter.php');

$on  = ip_filter_enabled_now();
$ip  = client_ip(true);   // fresh lookup so what you see is current
$local = local_ip();
$rules = ipf_run('SELECT a.*, u.userid FROM inv_ip_allow a LEFT JOIN inv_users u ON u.id = a.created_by ORDER BY a.created_at DESC, a.id DESC')->fetchAll(PDO::FETCH_ASSOC);
$exempt = array_flip(ipf_run('SELECT user_id FROM inv_ip_exempt')->fetchAll(PDO::FETCH_COLUMN));
$users = db_run('SELECT * FROM inv_users WHERE is_active = 1 ORDER BY last_name, first_name')->fetchAll(PDO::FETCH_ASSOC);
$mineAllowed = $ip !== null && ip_allowed($ip);
$mineExempt  = isset($exempt[$me['id']]);

page_start('IP Access Filter', 'settings-ip');
?>
<section class="card">
  <div class="toolbar">
    <div>
      <strong>Status:</strong>
      <span class="badge <?= $on ? 'ok' : '' ?>"><?= $on ? 'On' : 'Off' ?></span>
      <p class="muted small" style="margin:6px 0 0">
        <?= $on ? 'Only the authorized IP addresses below, and whitelisted accounts, can sign in.' : 'Anyone with a valid account can sign in from any address.' ?>
      </p>
    </div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $on ? 'off' : 'on' ?>">
      <button class="btn <?= $on ? 'danger' : 'primary' ?>"><?= $on ? 'Turn off' : 'Turn on' ?></button></form>
  </div>
  <p class="small" style="margin:12px 0 0">
  <?php if ($ip === null): ?>
    <span class="err">Your public IP address could not be detected.</span> The server needs internet access to look it up (see PUBLIC_IP_SERVICES in app/config.php).
  <?php else: ?>
    Your public IP address: <strong class="mono"><?= e($ip) ?></strong>
    — <?= $mineExempt ? 'your account is whitelisted' : ($mineAllowed ? 'authorized' : '<span class="err">not authorized</span>') ?>.
    <?php if ($ip !== $local): ?><span class="muted">(You reach the server from the local address <?= e($local) ?>; the public IP is the one your whole network shares.)</span><?php endif; ?>
  <?php endif; ?></p>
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
        <td class="mono"><strong><?= e($r['rule']) ?></strong><?= ($ip !== null && ip_matches($ip, $r['rule'])) ? ' <span class="badge ok">You</span>' : '' ?></td>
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
  <label>Public IP address<input name="rule" required maxlength="50" placeholder="203.177.127.150"></label>
  <label>Label<input name="label" maxlength="100" placeholder="e.g. Main office, Annex building"></label>
  <p class="muted small"><?php if ($ip !== null): ?><button type="button" class="btn small" data-fill="rule" data-value="<?= e($ip) ?>">Use my public IP (<?= e($ip) ?>)</button><br><?php endif; ?>
    Use the public IP shown by a site such as whatismyipaddress.com, a single address or a range like 203.0.113.0/24. Local addresses (127.0.0.1, 192.168.x.x) cannot be used.</p>
<?php dialog_end('Add');
dialog_start('d-remove', 'Remove IP address', 'remove'); echo '<p>People connecting from this address will no longer be able to sign in, unless their account is whitelisted.</p>'; dialog_end('Remove', 'danger');
page_end();
