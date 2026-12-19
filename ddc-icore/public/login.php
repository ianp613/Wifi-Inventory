<?php
require __DIR__ . '/../app/bootstrap.php';

if (current_user()) redirect('index.php');
if (!db_run('SELECT COUNT(*) FROM inv_users')->fetchColumn()) redirect('setup.php');

handle_post(function () {
    $login = post('login');
    $pass  = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    // Email sign-in works only when one account has that address; otherwise use the User ID.
    $found = db_where('inv_users', str_contains($login, '@') ? 'email' : 'userid', $login);
    $user  = count($found) === 1 ? $found[0] : null;

    if ($user && $user['locked_until'] && strtotime($user['locked_until']) > time()) {
        throw new UserError('Too many attempts. Try again in a few minutes or ask the administrator to reset your password.');
    }
    if (!$user || !$user['is_active'] || !password_verify($pass, $user['password'])) {
        if ($user) {
            log_signin($user, 'login_failed', 'Failed sign-in from ' . ip_label() . ($user['is_active'] ? '' : ' (account deactivated)'));
            $fails = $user['failed_attempts'] + 1;
            db_modify('inv_users', (int) $user['id'], $fails >= 5
                ? ['failed_attempts' => 0, 'locked_until' => date('Y-m-d H:i:s', time() + 300)]
                : ['failed_attempts' => $fails]);
        }
        throw new UserError('Wrong User ID/Email or Password.');
    }
    // Right password: now check the connection. Checked after the password so a stranger learns nothing about accounts.
    $ip = ip_filter_enabled() ? client_ip(true) : null;   // fresh lookup: a connection's public IP can change (not needed while the filter is off)
    if (!connection_authorized($user, $ip)) {   // note: with the filter off this is always true
        log_signin($user, 'login_blocked', 'Blocked: unauthorized connection from ' . ip_label($ip));
        $where = ip_label($ip);
        flash(client_source() === 'untrusted'
            ? 'The server cannot confirm where this connection comes from, because the tunnel or proxy it passes through is not trusted yet. This attempt has been logged. Ask the administrator.'
            : ($ip === null
            ? 'The system could not detect your public IP address (it may have no internet access), so this sign-in cannot be verified. This attempt has been logged. Ask the administrator.'
            : "You tried to sign in from $where, which is not an authorized connection for your account. This attempt has been logged. Please sign in from your authorized network or ask the administrator."), 'blocked');
        return;
    }
    db_modify('inv_users', (int) $user['id'], ['failed_attempts' => 0, 'locked_until' => null]);
    $viaWhitelist = ip_filter_enabled() && !ip_rule_allows($ip);   // only whitelisted accounts get here from an unlisted address
    log_signin($user, 'login', 'Signed in from ' . ip_label($ip) . ($viaWhitelist ? ' (whitelisted account)' : ''));
    session_regenerate_id(true);
    try { $p = ipf_run('SELECT theme, fx FROM inv_user_prefs WHERE user_id = ?', [$user['id']])->fetch(PDO::FETCH_ASSOC); if ($p) theme_cookie(theme_clean($p['theme']), fx_clean($p['fx'])); } catch (Throwable) {}
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['seen'] = time();
    $_SESSION['pwh'] = hash('sha256', $user['password']);
    flash("Hello, {$user['first_name']}!", 'welcome');
}, 'login.php');

head_html('Sign in'); ?>
<p class="cpr-l"><?= e(APP_COPYRIGHT)?></p>
<body class="auth">
<form method="post" class="login-card">
  <?= csrf_field() ?>
  <h1><img src="assets/img/logo-login.png" alt="Leyte ICORE"></h1>
  <?php flashes(); ?>
  <p class="lead">Sign in to continue</p>
  <label for="login">User ID</label>
  <div class="field">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 21a8 8 0 00-16 0M12 11a4 4 0 100-8 4 4 0 000 8z"/></svg>
    <input id="login" name="login" placeholder="Enter User ID or Email" required autofocus autocomplete="username">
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
  <p class="system">
    <a href="https://203.177.127.134:23945/auth/login" target="blank" class="badge warn" style="width: 100%; text-align: left; text-decoration: none; margin-bottom: 8px;">@ LEYTE PRISM v1.5</a><br>
    <a href="https://203.177.127.155:24646/login" target="blank" class="badge warn" style="width: 100%; text-align: left; text-decoration: none; margin-bottom: 8px;">@ IT Technician Management System [ITTMS]</a><br>
    <a href="../unifi-console/index.php" target="blank" class="badge warn" style="width: 100%; text-align: left; text-decoration: none; margin-bottom: 8px;">@ Unifi Network Console</a>
  </p>
</form>
<div class="asst" data-assistant data-app="<?= e(APP_NAME) ?>" data-idle="<?= (int) IDLE_MINUTES ?>" data-minpw="<?= (int) MIN_PASSWORD ?>">
  <section class="asst-panel" data-panel hidden aria-label="Sign-in assistant">
    <div class="asst-head">
      <svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
      <div><strong>Sign-in assistant</strong><span>Ask about signing in</span></div>
      <button type="button" data-asst-close aria-label="Close assistant">&times;</button>
    </div>
    <div class="asst-log" data-log role="log" aria-live="polite"></div>
    <form class="asst-form" autocomplete="off">
      <input type="text" maxlength="200" placeholder="Type your question…" aria-label="Your question">
      <button>Send</button>
    </form>
    <p class="asst-note">I can&rsquo;t see or share any account data.</p>
  </section>
  <button type="button" class="asst-fab" data-toggle aria-expanded="false" aria-label="Open sign-in assistant">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12zM8.5 12h.01M12 12h.01M15.5 12h.01"/></svg>
  </button>
</div>
<script src="<?= e(asset('assets/assistant.js')) ?>" defer></script>
</body>
</html>
