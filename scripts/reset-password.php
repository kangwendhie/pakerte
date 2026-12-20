<?php
// Atur ulang password pengguna yang lupa: php scripts/reset-password.php <username> <password-baru>
if (PHP_SAPI !== 'cli') { exit("Jalankan dari command line.\n"); }
require dirname(__DIR__) . '/app/bootstrap.php';
[$_, $username, $pw] = $argv + [null, null, null];
if (!$username || !$pw) { exit("Pemakaian: php scripts/reset-password.php <username> <password-baru>\n"); }
if ($err = validate_password($pw)) { exit($err . "\n"); }
$u = one('SELECT id FROM users WHERE username = ? COLLATE NOCASE', [$username]);
if (!$u) { exit("Pengguna '$username' tidak ditemukan.\n"); }
q('UPDATE users SET password_hash = ?, aktif = 1 WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
q('DELETE FROM login_attempts WHERE username = ?', [$username]);
echo "Password untuk '$username' berhasil diatur ulang.\n";
