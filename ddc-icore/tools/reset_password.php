<?php
// Emergency password reset from the command line, for when no administrator can sign in.
//   php tools/reset_password.php USERID NEWPASSWORD
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/db_v3.php';
require __DIR__ . '/../app/repo.php';

[, $userid, $password] = $argv + [1 => '', 2 => ''];
if ($userid === '' || strlen($password) < MIN_PASSWORD) {
    exit('Usage: php tools/reset_password.php USERID NEWPASSWORD (at least ' . MIN_PASSWORD . " characters)\n");
}
$user = db_where('inv_users', 'userid', $userid)[0] ?? exit("No account with that User ID.\n");
db_modify('inv_users', (int) $user['id'], [
    'password' => password_hash($password, PASSWORD_ARGON2ID),
    'failed_attempts' => 0, 'locked_until' => null,
]);
echo "Password changed for {$user['userid']}.\n";
