<?php
// Mengisi data contoh ke database yang sudah diinstal: php scripts/demo.php
if (PHP_SAPI !== 'cli') { exit("Jalankan dari command line.\n"); }
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_ROOT . '/app/demo.php';
if (!is_installed()) { exit("Lakukan instalasi lewat browser terlebih dahulu.\n"); }
if ((int) val('SELECT COUNT(*) FROM kk') > 0) { exit("Database sudah berisi data KK; data contoh tidak ditambahkan.\n"); }
db()->beginTransaction();
seed_demo();
db()->commit();
echo "Data contoh ditambahkan. Akun demo: sekretaris / bendahara / warga (password: demo1234)\n";
