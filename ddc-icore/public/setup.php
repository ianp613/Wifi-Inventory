<?php
// Creates the first administrator. Works only while there are no accounts, and only on the server itself.
require __DIR__ . '/../app/bootstrap.php';

if (db_run('SELECT COUNT(*) FROM inv_users')->fetchColumn()) redirect('login.php');
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Open this page from the server itself (http://localhost/...) to create the first administrator.');
}

handle_post(function () {
    $_POST['privilege'] = 'administrator';
    $data = user_input();
    db_insert('inv_users', $data + ['password' => new_password()]);
    flash('Administrator created. You can sign in now.');
}, 'setup.php');

head_html('First-time setup'); ?>
<body class="auth">
<form method="post" class="card wide">
  <?= csrf_field() ?>
  <h1>First-time setup</h1>
  <p class="muted">Create the administrator account.</p>
  <?php flashes(); ?>
  <label>User ID<input name="userid" required maxlength="30"></label>
  <div class="row three">
    <label>First name<input name="first_name" required maxlength="60"></label>
    <label>Middle name<input name="middle_name" maxlength="60"></label>
    <label>Last name<input name="last_name" required maxlength="60"></label>
  </div>
  <label>Email (optional)<input type="email" name="email" maxlength="120"></label>
  <label>Password<input type="password" name="password" required minlength="<?= MIN_PASSWORD ?>" autocomplete="new-password"></label>
  <button class="btn primary block">Create administrator</button>
</form>
</body>
</html>
