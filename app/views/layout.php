<?php
declare(strict_types=1);

function nav_items(): array
{
    $items = [
        ['dashboard', 'Beranda', 'home', true],
        ['__Kependudukan', null, null, can('warga.view')],
        ['kk', 'Kartu Keluarga', 'kk', can('warga.view')],
        ['warga', 'Data Warga', 'users', can('warga.view')],
        ['mutasi', 'Mutasi Warga', 'swap', can('warga.view')],
        ['tamu', 'Tamu / Pendatang', 'guest', true],
        ['__Keuangan', null, null, true],
        ['iuran', can('iuran.view') ? 'Iuran Warga' : 'Iuran Saya', 'wallet', true],
        ['bayar', can('iuran.view') ? 'Pembayaran Online' : 'Tagihan Online', 'qr', can('iuran.view') || pay_enabled(), can('iuran.edit') ? jumlah_perlu_verifikasi() : 0],
        ['kas', 'Kas RT', 'cash', can('kas.view')],
        ['__Layanan', null, null, true],
        ['surat', 'Surat Pengantar', 'mail', true],
        ['pengaduan', 'Pengaduan', 'chat', true],
        ['__Informasi', null, null, true],
        ['pengumuman', 'Pengumuman', 'bell', true],
        ['kegiatan', 'Agenda Kegiatan', 'calendar', true],
        ['ronda', 'Jadwal Ronda', 'shield', true],
        ['inventaris', 'Inventaris RT', 'box', is_pengurus()],
        ['__Sistem', null, null, can('users.manage')],
        ['users', 'Pengguna', 'key', can('users.manage')],
        ['pengaturan', 'Pengaturan', 'gear', can('settings.manage')],
        ['log', 'Log Aktivitas', 'list', can('log.view')],
        ['backup', 'Cadangan Data', 'db', can('settings.manage')],
    ];
    return array_values(array_filter($items, fn($i) => $i[3]));
}

function icon(string $name): string
{
    $paths = [
        'home'     => 'M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10',
        'kk'       => 'M4 4h16v16H4zM8 9h8M8 13h8M8 17h5',
        'users'    => 'M16 19v-1a4 4 0 00-4-4H6a4 4 0 00-4 4v1M9 10a3 3 0 100-6 3 3 0 000 6M22 19v-1a4 4 0 00-3-3.9M16 4.1a3 3 0 010 5.8',
        'swap'     => 'M7 4L3 8l4 4M3 8h14M17 20l4-4-4-4M21 16H7',
        'guest'    => 'M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3',
        'wallet'   => 'M3 7h18v12H3zM3 7l3-4h12l3 4M16 13h2',
        'cash'     => 'M2 6h20v12H2zM12 15a3 3 0 100-6 3 3 0 000 6M6 12h.01M18 12h.01',
        'mail'     => 'M4 4h16v16H4zM4 6l8 7 8-7',
        'chat'     => 'M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z',
        'bell'     => 'M18 8a6 6 0 00-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 01-3.4 0',
        'calendar' => 'M3 5h18v16H3zM16 3v4M8 3v4M3 10h18',
        'shield'   => 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10',
        'box'      => 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
        'key'      => 'M21 2l-2 2m-7.6 7.6a5.5 5.5 0 11-7.8 7.8 5.5 5.5 0 017.8-7.8zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4',
        'gear'     => 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 01-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 010-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 014 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 010 4h-.1a1.7 1.7 0 00-1.5 1z',
        'list'     => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
        'db'       => 'M12 8c4.4 0 8-1.3 8-3s-3.6-3-8-3-8 1.3-8 3 3.6 3 8 3zM4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3',
        'logout'   => 'M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9',
        'user'     => 'M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2M12 11a4 4 0 100-8 4 4 0 000 8',
        'menu'     => 'M3 6h18M3 12h18M3 18h18',
        'qr'       => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h-3zM18 18h3v3h-3zM14 20h2M20 14v2M6 6h1M17 6h1M6 17h1',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . ($paths[$name] ?? '') . '"/></svg>';
}

function layout_start(string $title, string $actions = ''): void
{
    $u = current_user();
    $page = $GLOBALS['__page'] ?? 'dashboard';
    $flashes = take_flashes();
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(setting('nama_aplikasi', APP_NAME)) ?></title>
<link rel="stylesheet" href="assets/style.css?v=<?= APP_VERSION ?>">
<link rel="icon" href="assets/logo.svg">
</head>
<body class="<?= $u ? 'has-sidebar' : 'guest' ?>">
<?php if ($u): ?>
<aside class="sidebar" id="sidebar">
  <a class="brand" href="index.php">
    <img src="assets/logo.svg" alt="" width="34" height="34">
    <span><strong><?= e(setting('nama_aplikasi', APP_NAME)) ?></strong><small><?= e(rt_label()) ?></small></span>
  </a>
  <nav>
  <?php foreach (nav_items() as $item): [$key, $label, $ico] = $item; $count = (int) ($item[4] ?? 0); ?>
    <?php if (str_starts_with($key, '__')): ?>
      <div class="nav-heading"><?= e(substr($key, 2)) ?></div>
    <?php else: ?>
      <a href="<?= e(url($key)) ?>" class="<?= $page === $key ? 'active' : '' ?>"><?= icon($ico) ?><span><?= e($label) ?></span><?php if ($count): ?><b class="nav-count"><?= $count ?></b><?php endif; ?></a>
    <?php endif; ?>
  <?php endforeach; ?>
  </nav>
</aside>
<div class="backdrop" data-close-sidebar></div>
<?php endif; ?>
<div class="main">
<?php if ($u): ?>
  <header class="topbar">
    <button class="icon-btn menu-btn" type="button" data-toggle-sidebar aria-label="Menu"><?= icon('menu') ?></button>
    <div class="topbar-title"><?= e(setting('kelurahan') ? 'Kel. ' . setting('kelurahan') : '') ?></div>
    <div class="userbox">
      <a href="<?= e(url('profil')) ?>" class="user-link"><?= icon('user') ?><span><?= e($u['nama']) ?><small><?= e(ROLES[$u['role']] ?? $u['role']) ?></small></span></a>
      <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="icon-btn" title="Keluar" aria-label="Keluar"><?= icon('logout') ?></button></form>
    </div>
  </header>
<?php endif; ?>
  <main class="content">
<?php if ($u): ?>
    <div class="page-head">
      <h1><?= e($title) ?></h1>
      <?php if ($actions): ?><div class="page-actions"><?= $actions ?></div><?php endif; ?>
    </div>
<?php endif; ?>
<?php foreach ($flashes as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>" role="status"><?= e($f['msg']) ?></div>
<?php endforeach; ?>
<?php
}

function layout_end(): void
{
    ?>
  </main>
  <footer class="footer"><?= e(setting('nama_aplikasi', APP_NAME)) ?> v<?= APP_VERSION ?><?= setting('rt') ? ' · ' . e(rt_label()) : '' ?><?= setting('kelurahan') ? ' · Kel. ' . e(setting('kelurahan')) : '' ?></footer>
</div>
<?php foreach (array_unique($GLOBALS['__scripts'] ?? []) as $src): ?>
<script src="<?= e($src) ?>?v=<?= APP_VERSION ?>"></script>
<?php endforeach; ?>
<script src="assets/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
<?php
}

/** Muat skrip tambahan (mis. pustaka QR) hanya pada halaman yang membutuhkannya. */
function page_script(string $src): void
{
    $GLOBALS['__scripts'][] = $src;
}

/** Tombol hapus kecil dengan konfirmasi (POST + CSRF). */
function delete_button(string $action, string $confirm = 'Hapus data ini?', string $label = 'Hapus'): string
{
    return '<form method="post" action="' . e($action) . '" class="inline" data-confirm="' . e($confirm) . '">'
        . csrf_field() . '<button class="btn btn-sm btn-danger-ghost">' . e($label) . '</button></form>';
}

function post_button(string $action, string $label, string $class = 'btn btn-sm', string $confirm = ''): string
{
    $c = $confirm ? ' data-confirm="' . e($confirm) . '"' : '';
    return '<form method="post" action="' . e($action) . '" class="inline"' . $c . '>' . csrf_field() . '<button class="' . e($class) . '">' . e($label) . '</button></form>';
}

/** Kop surat / laporan untuk halaman cetak. */
function print_header(): string
{
    $wil = [];
    foreach (['kelurahan' => 'Kelurahan', 'kecamatan' => 'Kecamatan', 'kota' => ''] as $k => $lbl) {
        if (setting($k)) {
            $wil[] = trim($lbl . ' ' . setting($k));
        }
    }
    return '<div class="kop"><img src="assets/logo.svg" alt="" width="64" height="64"><div>'
        . '<div class="kop-1">RUKUN TETANGGA ' . e(setting('rt', '00')) . ' RUKUN WARGA ' . e(setting('rw', '00')) . '</div>'
        . '<div class="kop-2">' . e(strtoupper(implode(' · ', $wil))) . '</div>'
        . '<div class="kop-3">' . e(setting('alamat_sekretariat')) . '</div></div></div>';
}

function print_page_start(string $title): void
{
    ?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="assets/print.css?v=<?= APP_VERSION ?>">
</head><body>
<div class="toolbar no-print"><button onclick="window.print()">Cetak / Simpan PDF</button> <a href="javascript:history.back()">Kembali</a></div>
<div class="paper">
<?php
}

function print_page_end(): void
{
    echo '</div></body></html>';
}
