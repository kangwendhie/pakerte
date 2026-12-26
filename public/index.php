<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

start_session();

$pages = [
    'setup', 'login', 'logout', 'dashboard', 'profil',
    'kk', 'warga', 'mutasi', 'tamu',
    'iuran', 'bayar', 'kas',
    'surat', 'pengaduan',
    'pengumuman', 'kegiatan', 'ronda', 'inventaris',
    'users', 'pengaturan', 'log', 'backup',
];

$page = query('p', 'dashboard');
if (!in_array($page, $pages, true)) {
    $page = 'dashboard';
}

// Wizard instalasi sampai akun admin pertama dibuat.
if (!is_installed() && $page !== 'setup') {
    redirect(url('setup'));
}
if (!in_array($page, ['setup', 'login'], true)) {
    require_login();
}

$GLOBALS['__page'] = $page;
$action = query('a', 'index');

try {
    require APP_ROOT . '/app/pages/' . $page . '.php';
} catch (PDOException $ex) {
    if ($GLOBALS['config']['debug']) {
        throw $ex;
    }
    error_log((string) $ex);
    $msg = str_contains($ex->getMessage(), 'UNIQUE') ? 'Data yang sama sudah ada (duplikat).'
        : (str_contains($ex->getMessage(), 'FOREIGN KEY') ? 'Data tidak dapat dihapus karena masih dipakai oleh data lain.'
        : 'Terjadi kesalahan database.');
    flash('error', $msg);
    redirect(url($page));
}
