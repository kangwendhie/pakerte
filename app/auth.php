<?php
declare(strict_types=1);

const ROLES = [
    'admin'      => 'Ketua RT / Admin',
    'sekretaris' => 'Sekretaris',
    'bendahara'  => 'Bendahara',
    'warga'      => 'Warga',
];

const PERMISSIONS = [
    'admin'      => ['*'],
    'sekretaris' => ['warga.view', 'warga.edit', 'surat.process', 'konten.edit', 'pengaduan.process', 'tamu.manage', 'ronda.edit', 'inventaris.edit', 'kas.view', 'iuran.view'],
    'bendahara'  => ['warga.view', 'kas.view', 'kas.edit', 'iuran.view', 'iuran.edit', 'inventaris.edit'],
    'warga'      => [],
];

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('PAKRTSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false || isset($GLOBALS['__reload_user'])) {
        unset($GLOBALS['__reload_user']);
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = one(
                'SELECT u.*, w.kk_id, w.nama AS nama_warga FROM users u LEFT JOIN warga w ON w.id = u.warga_id WHERE u.id = ? AND u.aktif = 1',
                [$_SESSION['uid']]
            );
            if (!$user) {
                unset($_SESSION['uid']);
            }
        }
    }
    return $user;
}

function can(string $perm): bool
{
    $u = current_user();
    if (!$u) {
        return false;
    }
    $perms = PERMISSIONS[$u['role']] ?? [];
    if (in_array('*', $perms, true) || in_array($perm, $perms, true)) {
        return true;
    }
    // Transparansi kas untuk warga dapat diaktifkan di pengaturan.
    if ($perm === 'kas.view' && $u['role'] === 'warga' && setting('kas_publik', '1') === '1') {
        return true;
    }
    return false;
}

function is_pengurus(): bool
{
    $u = current_user();
    return $u && $u['role'] !== 'warga';
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect(url('login'));
    }
    return $u;
}

function require_perm(string $perm): void
{
    if (!can($perm)) {
        http_response_code(403);
        layout_start('Akses ditolak');
        echo '<div class="card empty"><h2>Akses ditolak</h2><p>Anda tidak memiliki izin untuk membuka halaman ini.</p><a class="btn" href="index.php">Kembali ke Beranda</a></div>';
        layout_end();
        exit;
    }
}

function attempt_login(string $username, string $password): bool|string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $since = date('Y-m-d H:i:s', time() - 15 * 60);
    $fails = (int) val('SELECT COUNT(*) FROM login_attempts WHERE (ip = ? OR username = ?) AND created_at > ?', [$ip, $username, $since]);
    if ($fails >= 5) {
        return 'Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit.';
    }
    $u = one('SELECT * FROM users WHERE username = ? COLLATE NOCASE', [$username]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        insert('login_attempts', ['ip' => $ip, 'username' => $username, 'created_at' => now()]);
        return 'Username atau password salah.';
    }
    if (!(int) $u['aktif']) {
        return 'Akun Anda dinonaktifkan. Hubungi pengurus RT.';
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $u['id'];
    q('UPDATE users SET last_login = ? WHERE id = ?', [now(), $u['id']]);
    q('DELETE FROM login_attempts WHERE username = ? OR created_at < ?', [$username, $since]);
    $GLOBALS['__reload_user'] = true;
    log_activity('login', 'Masuk ke sistem');
    return true;
}

function logout(): void
{
    if (current_user()) {
        log_activity('logout', 'Keluar dari sistem');
    }
    $_SESSION = [];
    session_regenerate_id(true);
    session_destroy();
}

function validate_password(string $pw): ?string
{
    if (mb_strlen($pw) < 8) {
        return 'Password minimal 8 karakter.';
    }
    return null;
}
