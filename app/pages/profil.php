<?php
declare(strict_types=1);

$u = current_user();

if (is_post()) {
    verify_csrf();
    $lama = (string) ($_POST['password_lama'] ?? '');
    $baru = (string) ($_POST['password_baru'] ?? '');
    $ulang = (string) ($_POST['password_ulang'] ?? '');
    $nama = input('nama');
    $hash = val('SELECT password_hash FROM users WHERE id = ?', [$u['id']]);

    if ($nama === '') {
        flash('error', 'Nama tidak boleh kosong.');
    } elseif ($baru !== '' && !password_verify($lama, (string) $hash)) {
        flash('error', 'Password lama salah.');
    } elseif ($baru !== '' && ($err = validate_password($baru))) {
        flash('error', $err);
    } elseif ($baru !== $ulang) {
        flash('error', 'Konfirmasi password baru tidak sama.');
    } else {
        q('UPDATE users SET nama = ? WHERE id = ?', [$nama, $u['id']]);
        if ($baru !== '') {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($baru, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            log_activity('profil', 'Mengganti password');
        }
        flash('success', 'Profil berhasil diperbarui.');
    }
    redirect(url('profil'));
}

$warga = $u['warga_id'] ? one('SELECT w.*, k.no_kk, k.alamat FROM warga w JOIN kk k ON k.id = w.kk_id WHERE w.id = ?', [$u['warga_id']]) : null;

layout_start('Profil Saya');
?>
<div class="grid g2">
  <form method="post" class="card">
    <?= csrf_field() ?>
    <h2>Akun</h2>
    <dl class="dl">
      <dt>Username</dt><dd><?= e($u['username']) ?></dd>
      <dt>Peran</dt><dd><?= e(ROLES[$u['role']]) ?></dd>
      <dt>Login terakhir</dt><dd><?= tgl_jam($u['last_login']) ?></dd>
    </dl>
    <label>Nama Tampilan <input name="nama" required value="<?= e($u['nama']) ?>"></label>
    <h3>Ganti Password</h3>
    <p class="muted small">Kosongkan jika tidak ingin mengganti password.</p>
    <label>Password Lama <input type="password" name="password_lama" autocomplete="current-password"></label>
    <label>Password Baru <input type="password" name="password_baru" minlength="8" autocomplete="new-password"></label>
    <label>Ulangi Password Baru <input type="password" name="password_ulang" minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-primary">Simpan</button>
  </form>
  <div class="card">
    <h2>Data Kependudukan</h2>
    <?php if ($warga): ?>
      <dl class="dl">
        <dt>Nama</dt><dd><?= e($warga['nama']) ?></dd>
        <dt>NIK</dt><dd><?= e($warga['nik']) ?></dd>
        <dt>No. KK</dt><dd><?= e($warga['no_kk']) ?></dd>
        <dt>Alamat</dt><dd><?= e($warga['alamat']) ?></dd>
        <dt>Tempat/Tgl Lahir</dt><dd><?= e($warga['tempat_lahir']) ?>, <?= tgl($warga['tanggal_lahir']) ?></dd>
        <dt>Pekerjaan</dt><dd><?= e($warga['pekerjaan']) ?></dd>
      </dl>
      <p class="muted small">Jika ada data yang keliru, sampaikan kepada pengurus RT.</p>
    <?php else: ?>
      <p class="muted">Akun ini tidak terhubung dengan data warga.</p>
    <?php endif; ?>
  </div>
</div>
<?php
layout_end();
