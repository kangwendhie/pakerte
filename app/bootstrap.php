<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_NAME', 'PakRT');
define('APP_VERSION', '1.1.0');

$config = [
    'db_path'  => APP_ROOT . '/data/pakerte.sqlite',
    'timezone' => 'Asia/Jakarta',
    'debug'    => false,
];
// Konfigurasi lokal (opsional) untuk menimpa nilai di atas.
if (is_file(APP_ROOT . '/config.php')) {
    $config = array_merge($config, (array) require APP_ROOT . '/config.php');
}
$GLOBALS['config'] = $config;

date_default_timezone_set($config['timezone']);
error_reporting(E_ALL);
ini_set('display_errors', $config['debug'] ? '1' : '0');

require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/schema.php';
require __DIR__ . '/payment.php';
require __DIR__ . '/views/layout.php';

/** Pemeriksaan kebutuhan server sebelum database disentuh (dipakai juga oleh wizard instalasi). */
function requirement_checks(): array
{
    $dataDir = dirname($GLOBALS['config']['db_path']);
    return [
        ['PHP versi 8.1 atau lebih baru', version_compare(PHP_VERSION, '8.1.0', '>='), 'Versi saat ini: ' . PHP_VERSION],
        ['Ekstensi PDO SQLite (pdo_sqlite)', extension_loaded('pdo_sqlite'), 'Aktifkan ekstensi pdo_sqlite di pengaturan PHP hosting.'],
        ['Ekstensi mbstring', extension_loaded('mbstring'), 'Aktifkan ekstensi mbstring.'],
        ['Folder data/ dapat ditulisi', is_dir($dataDir) ? is_writable($dataDir) : is_writable(dirname($dataDir)), 'Ubah izin folder ' . $dataDir . ' menjadi 775 / 755 (dapat ditulis oleh web server).'],
    ];
}

$failed = array_filter(requirement_checks(), fn($c) => !$c[1]);
if ($failed) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalasi PakRT</title>'
        . '<link rel="stylesheet" href="assets/style.css"></head><body class="guest"><div class="auth-wrap"><div class="card auth-card">'
        . '<h1>Server belum memenuhi syarat</h1><p>Perbaiki hal berikut, lalu muat ulang halaman ini:</p><ul class="checks">';
    foreach (requirement_checks() as [$label, $ok, $hint]) {
        echo '<li class="' . ($ok ? 'ok' : 'fail') . '"><strong>' . htmlspecialchars($label) . '</strong>'
            . ($ok ? '' : '<br><small>' . htmlspecialchars($hint) . '</small>') . '</li>';
    }
    echo '</ul></div></div></body></html>';
    exit;
}

migrate(db());
