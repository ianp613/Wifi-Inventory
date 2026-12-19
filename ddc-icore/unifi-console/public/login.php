<?php
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) redirect('index.php');
$noAccounts = !db_run('SELECT COUNT(*) FROM inv_users')->fetchColumn();

handle_post(function () use ($noAccounts) {
    if ($noAccounts) throw new UserError('No accounts exist yet. Create the administrator in the DDC ICORE inventory system first.');
    $login = post('login');
    $pass  = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $found = db_where('inv_users', str_contains($login, '@') ? 'email' : 'userid', $login);
    $user  = count($found) === 1 ? $found[0] : null;

    if ($user && $user['locked_until'] && strtotime($user['locked_until']) > time()) {
        throw new UserError('Too many attempts. Try again in a few minutes or ask the administrator to reset your password.');
    }
    if (!$user || !$user['is_active'] || !isset(ROLES[$user['privilege']]) || !password_verify($pass, $user['password'])) {
        if ($user) {
            $fails = $user['failed_attempts'] + 1;
            db_modify('inv_users', (int) $user['id'], $fails >= 5
                ? ['failed_attempts' => 0, 'locked_until' => date('Y-m-d H:i:s', time() + 300)]
                : ['failed_attempts' => $fails]);
        }
        throw new UserError('Wrong User ID/email or password.');
    }
    db_modify('inv_users', (int) $user['id'], ['failed_attempts' => 0, 'locked_until' => null]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['seen'] = time();
    $_SESSION['pwh'] = hash('sha256', $user['password']);
    flash("Hello, {$user['first_name']}!", 'welcome');
}, 'login.php');

head_html('Sign in'); ?>
<p class="cpr"><?= e(APP_COPYRIGHT)?></p>
<body class="auth">
<form method="post" class="login-card">
  <?= csrf_field() ?>
  <h1 class="logo"><span class="mark"><?= icon('macs') ?></span>Network Console</h1>
  <?php flashes(); ?>
  <p class="lead">Sign in to continue</p>
  <label for="login">User ID</label>
  <div class="field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21a8 8 0 00-16 0M12 11a4 4 0 100-8 4 4 0 000 8z"/></svg>
    <input id="login" name="login" placeholder="Enter User ID" required autofocus autocomplete="username">
  </div>
  <label for="password">Password</label>
  <div class="field password">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 11h12a1 1 0 011 1v8a1 1 0 01-1 1H6a1 1 0 01-1-1v-8a1 1 0 011-1zM8 11V7a4 4 0 018 0v4"/></svg>
    <input type="password" id="password" name="password" placeholder="Enter Password" required autocomplete="current-password">
    <button type="button" data-eye aria-label="Show password" aria-pressed="false">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z"/><path class="slash" d="M4 21L20 3"/></svg>
    </button>
  </div>
  <p class="caps" role="status" hidden>Caps Lock is on</p>
  <button class="login-btn"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg> <span>Sign in</span></button>
  <button type="button" class="forgot" data-info="Please ask your system administrator to reset your password.">Forgot password?</button>
  <p class="system"><?= e(APP_SUBTITLE) ?> v<?= e(APP_VERSION) ?></p>
  <p style="text-align: center; font-size: 11px; margin: 0px; color: orange; font-style: italic;">Integrated with <a style="text-decoration: none; color: orangered; font-weight: bolder;" href="../../../">DDC LEYTE ICORE v2.0</a> Credentials</p>
</form>
</body>
</html>
