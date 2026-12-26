<?php
declare(strict_types=1);

require_perm('settings.manage');
$dbPath = $GLOBALS['config']['db_path'];

if ($action === 'download' && is_post()) {
    verify_csrf();
    $tmp = tempnam(sys_get_temp_dir(), 'pakrt');
    @unlink($tmp);
    // VACUUM INTO menghasilkan salinan yang konsisten meskipun database sedang dipakai.
    db()->exec('VACUUM INTO ' . db()->quote($tmp));
    log_activity('backup.unduh', 'Mengunduh cadangan database');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="pakerte-backup-' . date('Ymd-His') . '.sqlite"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}

if ($action === 'restore' && is_post()) {
    verify_csrf();
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        flash('error', 'Pilih file cadangan (.sqlite) yang valid.');
        redirect(url('backup'));
    }
    if (file_get_contents($f['tmp_name'], false, null, 0, 16) !== "SQLite format 3\0") {
        flash('error', 'File bukan database SQLite.');
        redirect(url('backup'));
    }
    try {
        $test = new PDO('sqlite:' . $f['tmp_name'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $ok = $test->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name IN ('users','warga','kk','kas','settings')")->fetchColumn();
        $admins = $ok == 5 ? (int) $test->query("SELECT COUNT(*) FROM users WHERE role='admin' AND aktif=1")->fetchColumn() : 0;
        $test = null;
    } catch (Throwable $ex) {
        $ok = 0;
    }
    if ($ok != 5 || !$admins) {
        flash('error', 'File bukan cadangan aplikasi ini atau tidak memiliki akun admin aktif.');
        redirect(url('backup'));
    }
    // Simpan salinan database saat ini sebelum ditimpa.
    $safety = dirname($dbPath) . '/sebelum-restore-' . date('Ymd-His') . '.sqlite';
    db()->exec('VACUUM INTO ' . db()->quote($safety));
    log_activity('backup.pulihkan', 'Memulihkan database dari file ' . basename($f['name']));
    db()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    if (!move_uploaded_file($f['tmp_name'], $dbPath . '.restore')) {
        flash('error', 'Gagal menyimpan file unggahan.');
        redirect(url('backup'));
    }
    @unlink($dbPath . '-wal');
    @unlink($dbPath . '-shm');
    rename($dbPath . '.restore', $dbPath);
    $_SESSION = [];
    session_destroy();
    start_session();
    flash('success', 'Database berhasil dipulihkan. Silakan masuk kembali. Salinan lama tersimpan di folder data/.');
    redirect(url('login'));
}

$size = is_file($dbPath) ? filesize($dbPath) : 0;
layout_start('Cadangan Data');
?>
<div class="grid g2">
  <div class="card">
    <h2>Unduh Cadangan</h2>
    <p>Seluruh data aplikasi tersimpan dalam satu file database (<?= number_format($size / 1024, 0, ',', '.') ?> KB). Unduh secara berkala dan simpan di tempat aman (Google Drive, flashdisk, dll.).</p>
    <?php if (is_dir(dirname($GLOBALS['config']['db_path']) . '/uploads')): ?><p class="muted small">Bukti pembayaran online &amp; gambar QRIS tersimpan terpisah di folder <code>data/uploads/</code>; salin folder tersebut bila ingin mencadangkannya.</p><?php endif; ?>
    <?= post_button(url('backup', ['a' => 'download']), 'Unduh Cadangan Sekarang', 'btn btn-primary') ?>
  </div>
  <form method="post" action="<?= e(url('backup', ['a' => 'restore'])) ?>" enctype="multipart/form-data" class="card form" data-confirm="Pulihkan database dari file ini? Semua data saat ini akan diganti.">
    <?= csrf_field() ?>
    <h2>Pulihkan dari Cadangan</h2>
    <p class="muted">Data saat ini akan <strong>diganti</strong> dengan isi file cadangan. Salinan data sebelum pemulihan disimpan otomatis di folder <code>data/</code>.</p>
    <label>File cadangan (.sqlite) <input type="file" name="file" accept=".sqlite,.db" required></label>
    <button class="btn btn-danger">Pulihkan</button>
  </form>
</div>
<?php
layout_end();
