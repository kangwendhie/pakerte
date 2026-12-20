<?php
declare(strict_types=1);

if (is_installed()) {
    redirect(url('login'));
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $f = [
        'nama_aplikasi' => input('nama_aplikasi') ?: APP_NAME,
        'rt'            => input('rt'),
        'rw'            => input('rw'),
        'kelurahan'     => input('kelurahan'),
        'kecamatan'     => input('kecamatan'),
        'kota'          => input('kota'),
        'provinsi'      => input('provinsi'),
        'alamat_sekretariat' => input('alamat_sekretariat'),
        'nama_ketua'    => input('nama_ketua'),
    ];
    $nama = input('nama');
    $username = input('username');
    $pw = $_POST['password'] ?? '';
    $pw2 = $_POST['password2'] ?? '';

    if (!preg_match('/^\d{1,3}$/', $f['rt']) || !preg_match('/^\d{1,3}$/', $f['rw'])) {
        $errors[] = 'Nomor RT dan RW wajib diisi angka (contoh: 005).';
    }
    if ($f['kelurahan'] === '') {
        $errors[] = 'Nama kelurahan/desa wajib diisi.';
    }
    if ($nama === '' || !preg_match('/^[a-zA-Z0-9_.]{3,30}$/', $username)) {
        $errors[] = 'Nama admin wajib diisi dan username 3–30 karakter (huruf, angka, titik, garis bawah).';
    }
    if ($e = validate_password(is_string($pw) ? $pw : '')) {
        $errors[] = $e;
    } elseif ($pw !== $pw2) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }

    if (!$errors) {
        db()->beginTransaction();
        foreach ($f as $k => $v) {
            set_setting($k, $v);
        }
        set_setting('kas_publik', '1');
        set_setting('format_nomor_surat', '{no}/RT{rt}/RW{rw}/{bln}/{thn}');
        set_setting('installed_at', now());
        insert('users', [
            'username'      => $username,
            'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
            'nama'          => $nama,
            'role'          => 'admin',
            'created_at'    => now(),
        ]);
        foreach ([['Iuran Kebersihan', 20000], ['Iuran Keamanan', 30000], ['Kas Sosial', 5000]] as [$n, $nom]) {
            insert('jenis_iuran', ['nama' => $n, 'nominal' => $nom, 'periode' => 'Bulanan', 'aktif' => 1]);
        }
        if (!empty($_POST['demo'])) {
            require APP_ROOT . '/app/demo.php';
            seed_demo();
        }
        db()->commit();
        setting('__reset');
        attempt_login($username, $pw);
        flash('success', 'Instalasi selesai. Selamat datang di ' . $f['nama_aplikasi'] . '!');
        redirect(url('dashboard'));
    }
}

layout_start('Instalasi');
?>
<div class="auth-wrap wide">
  <form method="post" class="card auth-card setup" autocomplete="off">
    <?= csrf_field() ?>
    <div class="auth-logo"><img src="assets/logo.svg" alt="" width="56" height="56"></div>
    <h1>Instalasi <?= e(APP_NAME) ?></h1>
    <p class="muted">Aplikasi Administrasi Rukun Tetangga. Lengkapi data di bawah untuk memulai.</p>

    <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

    <h3 class="step"><span>1</span> Pemeriksaan server</h3>
    <ul class="checks">
      <?php foreach (requirement_checks() as [$label, $ok]): ?>
        <li class="<?= $ok ? 'ok' : 'fail' ?>"><?= e($label) ?></li>
      <?php endforeach; ?>
    </ul>

    <h3 class="step"><span>2</span> Data wilayah RT</h3>
    <div class="grid g3">
      <label>RT <input name="rt" required maxlength="3" inputmode="numeric" placeholder="005" value="<?= e(input('rt')) ?>"></label>
      <label>RW <input name="rw" required maxlength="3" inputmode="numeric" placeholder="002" value="<?= e(input('rw')) ?>"></label>
      <label>Nama Aplikasi <input name="nama_aplikasi" value="<?= e(input('nama_aplikasi', APP_NAME)) ?>"></label>
      <label>Kelurahan / Desa <input name="kelurahan" required value="<?= e(input('kelurahan')) ?>"></label>
      <label>Kecamatan <input name="kecamatan" value="<?= e(input('kecamatan')) ?>"></label>
      <label>Kota / Kabupaten <input name="kota" value="<?= e(input('kota')) ?>"></label>
      <label>Provinsi <input name="provinsi" value="<?= e(input('provinsi')) ?>"></label>
      <label>Nama Ketua RT <input name="nama_ketua" value="<?= e(input('nama_ketua')) ?>"></label>
      <label>Alamat Sekretariat <input name="alamat_sekretariat" value="<?= e(input('alamat_sekretariat')) ?>"></label>
    </div>

    <h3 class="step"><span>3</span> Akun administrator</h3>
    <div class="grid g2">
      <label>Nama Lengkap <input name="nama" required value="<?= e(input('nama')) ?>"></label>
      <label>Username <input name="username" required pattern="[a-zA-Z0-9_.]{3,30}" value="<?= e(input('username', 'admin')) ?>"></label>
      <label>Password <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
      <label>Ulangi Password <input type="password" name="password2" required minlength="8" autocomplete="new-password"></label>
    </div>

    <label class="check"><input type="checkbox" name="demo" value="1" <?= !empty($_POST['demo']) ? 'checked' : '' ?>> Isi dengan data contoh (untuk mencoba aplikasi; dapat dihapus nanti)</label>

    <button class="btn btn-primary btn-block">Install Sekarang</button>
  </form>
</div>
<?php
layout_end();
