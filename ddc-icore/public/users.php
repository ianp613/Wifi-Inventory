<?php
require __DIR__ . '/../app/bootstrap.php';
$me = require_login('users.manage');

handle_post(function (string $action) {
    $id = (int) post('id');
    switch ($action) {
        case 'create':     user_create();            break;
        case 'edit':       user_edit($id);           break;
        case 'reset':      user_reset_password($id); break;
        case 'deactivate': user_set_active($id, 0);  break;
        case 'activate':   user_set_active($id, 1);  break;
        default: throw new UserError('Unknown action.');
    }
}, 'users.php');

$users = DB::all(new Model('inv_users'), 'last_name', 'asc');
page_start('Users', 'users');
?>
<section class="card" data-table>
  <div class="toolbar">
    <input type="search" placeholder="Search users…" aria-label="Search users" data-search>
    <button class="btn primary" data-open="d-create" data-privilege="user">+ Add user</button>
  </div>
  <div class="scroll">
  <table>
    <thead><tr><th data-sort>User ID</th><th data-sort>Name</th><th data-sort>Email</th><th data-sort>Privilege</th><th data-sort>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u):
        $data = '';
        foreach (['id', 'userid', 'first_name', 'middle_name', 'last_name', 'email', 'privilege'] as $k) $data .= " data-$k=\"" . e($u[$k]) . '"';
        $data .= ' data-label="' . e(full_name($u) . " ({$u['userid']})") . '"'; ?>
      <tr<?= $u['is_active'] ? '' : ' class="inactive"' ?>>
        <td><strong><?= e($u['userid']) ?></strong></td>
        <td><?= e(full_name($u)) ?></td>
        <td><?= e($u['email'] ?: '—') ?></td>
        <td><span class="badge role-<?= e($u['privilege']) ?>"><?= e(ROLES[$u['privilege']]) ?></span></td>
        <td><?= $u['is_active'] ? 'Active' : 'Deactivated' ?></td>
        <td class="row-actions">
          <button class="btn small" data-open="d-edit"<?= $data ?>>Edit</button>
          <button class="btn small" data-open="d-reset"<?= $data ?>>Reset password</button>
          <?php if ((int) $u['id'] !== (int) $me['id']): ?>
            <button class="btn small <?= $u['is_active'] ? 'danger' : 'success' ?>" data-open="<?= $u['is_active'] ? 'd-off' : 'd-on' ?>"<?= $data ?>><?= $u['is_active'] ? 'Deactivate' : 'Reactivate' ?></button>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div class="pager" data-pager></div>
</section>
<?php
$userFields = function () { ?>
  <label>User ID<input name="userid" required maxlength="30" pattern="[A-Za-z0-9._\-]+"></label>
  <div class="row three">
    <label>First name<input name="first_name" required maxlength="60"></label>
    <label>Middle name<input name="middle_name" maxlength="60"></label>
    <label>Last name<input name="last_name" required maxlength="60"></label>
  </div>
  <label>Email (optional)<input type="email" name="email" maxlength="120"></label>
  <label>Privilege<select name="privilege">
    <?php foreach (ROLES as $k => $v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?>
  </select></label>
<?php };
$passwordField = function (string $label) { ?>
  <label><?= $label ?>
    <span class="inline"><input type="password" name="password" required minlength="<?= MIN_PASSWORD ?>" autocomplete="new-password">
    <button type="button" class="btn small" data-reveal>Show</button></span>
  </label>
<?php };

dialog_start('d-create', 'Add user', 'create'); $userFields(); $passwordField('Password'); dialog_end('Create account');
dialog_start('d-edit', 'Edit user', 'edit'); $userFields(); dialog_end('Save changes');
dialog_start('d-reset', 'Reset password', 'reset'); $passwordField('New password'); dialog_end('Reset password');
dialog_start('d-off', 'Deactivate account', 'deactivate'); echo '<p>They will be signed out and cannot sign in. Their history is kept.</p>'; dialog_end('Deactivate', 'danger');
dialog_start('d-on', 'Reactivate account', 'activate'); dialog_end('Reactivate', 'success');
page_end();
