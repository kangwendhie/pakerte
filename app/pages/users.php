<?php
declare(strict_types=1);

require_perm('users.manage');
$me = current_user();
$id = qint('id');

if ($action === 'save' && is_post()) {
    verify_csrf();
    $data = [
        'nama'     => input('nama'),
        'username' => input('username'),
        'role'     => array_key_exists(input('role'), ROLES) ? input('role') : 'warga',
        'warga_id' => (int) ($_POST['warga_id'] ?? 0) ?: null,
        'aktif'    => isset($_POST['aktif']) ? 1 : 0,
    ];
    $pw = (string) ($_POST['password'] ?? '');
    $err = null;
    if ($data['nama'] === '' || !preg_match('/^[a-zA-Z0-9_.]{3,30}$/', $data['username'])) {
        $err = 'Nama wajib diisi; username 3–30 karakter (huruf, angka, titik, garis bawah).';
    } elseif (val('SELECT id FROM users WHERE username = ? COLLATE NOCASE AND id != ?', [$data['username'], $id])) {
        $err = 'Username sudah dipakai.';
    } elseif ((!$id || $pw !== '') && ($e = validate_password($pw))) {
        $err = $e;
    } elseif ($data['role'] === 'warga' && !$data['warga_id']) {
        $err = 'Akun warga harus dihubungkan dengan data warga.';
    } elseif ($data['warga_id'] && val('SELECT id FROM users WHERE warga_id = ? AND id != ?', [$data['warga_id'], $id])) {
        $err = 'Warga tersebut sudah memiliki akun.';
    } elseif ($id === (int) $me['id'] && ($data['role'] !== 'admin' || !$data['aktif'])) {
        $err = 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.';
    }
    if ($err) {
        keep_old();
        flash('error', $err);
        redirect(url('users', ['a' => 'form', 'id' => $id]));
    }
    if ($pw !== '') {
        $data['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
    }
    if ($id) {
        update('users', $data, $id);
    } else {
        $id = insert('users', $data + ['created_at' => now()]);
    }
    log_activity('users.simpan', $data['username'] . ' (' . $data['role'] . ')');
    flash('success', 'Akun pengguna disimpan.' . ($pw !== '' ? ' Sampaikan username & password kepada yang bersangkutan.' : ''));
    redirect(url('users'));
}

if ($action === 'delete' && is_post()) {
    verify_csrf();
    if ($id === (int) $me['id']) {
        flash('error', 'Anda tidak dapat menghapus akun sendiri.');
        redirect(url('users'));
    }
    $usr = one('SELECT username FROM users WHERE id = ?', [$id]) ?? not_found();
    q('DELETE FROM users WHERE id = ?', [$id]);
    log_activity('users.hapus', $usr['username']);
    flash('success', 'Akun dihapus.');
    redirect(url('users'));
}

if ($action === 'generate' && is_post()) {
    // Buat akun massal untuk setiap kepala keluarga yang belum punya akun.
    verify_csrf();
    $calon = all("SELECT w.id, w.nama, w.nik FROM warga w WHERE w.status='Aktif' AND w.hubungan_keluarga='Kepala Keluarga' AND NOT EXISTS (SELECT 1 FROM users u WHERE u.warga_id = w.id)");
    $hasil = [];
    foreach ($calon as $w) {
        $username = $w['nik'];
        if (val('SELECT id FROM users WHERE username = ?', [$username])) {
            continue;
        }
        $pw = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(9))), 0, 10);
        insert('users', ['username' => $username, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'nama' => $w['nama'], 'role' => 'warga', 'warga_id' => $w['id'], 'aktif' => 1, 'created_at' => now()]);
        $hasil[] = [$w['nama'], $username, $pw];
    }
    log_activity('users.generate', count($hasil) . ' akun warga dibuat');
    if (!$hasil) {
        flash('info', 'Semua kepala keluarga sudah memiliki akun.');
        redirect(url('users'));
    }
    print_page_start('Akun Warga Baru');
    echo print_header() . '<h2 class="center">DAFTAR AKUN APLIKASI WARGA</h2><p>Simpan/cetak halaman ini sekarang — password tidak dapat ditampilkan lagi. Bagikan kepada masing-masing kepala keluarga dan minta mereka mengganti password setelah masuk.</p>';
    echo '<table class="tbl"><thead><tr><th>No</th><th>Nama</th><th>Username</th><th>Password Awal</th></tr></thead><tbody>';
    foreach ($hasil as $i => [$n, $us, $p]) {
        echo '<tr><td>' . ($i + 1) . '</td><td>' . e($n) . '</td><td>' . e($us) . '</td><td><code>' . e($p) . '</code></td></tr>';
    }
    echo '</tbody></table>';
    print_page_end();
    exit;
}

if ($action === 'form') {
    $usr = $id ? (one('SELECT * FROM users WHERE id = ?', [$id]) ?? not_found()) : ['role' => qint('warga_id') ? 'warga' : 'warga', 'aktif' => 1, 'warga_id' => qint('warga_id') ?: null];
    if (!$id && $usr['warga_id']) {
        $w = one('SELECT nama, nik FROM warga WHERE id = ?', [$usr['warga_id']]);
        $usr['nama'] = $w['nama'] ?? '';
        $usr['username'] = $w['nik'] ?? '';
    }
    $wargaList = all("SELECT id, nama || ' — ' || nik AS label FROM warga WHERE status='Aktif' ORDER BY nama");
    layout_start($id ? 'Ubah Pengguna' : 'Tambah Pengguna');
    ?>
<form method="post" action="<?= e(url('users', ['a' => 'save', 'id' => $id])) ?>" class="card form narrow" autocomplete="off">
  <?= csrf_field() ?>
  <label>Nama <input name="nama" required value="<?= e(old('nama', $usr['nama'] ?? '')) ?>"></label>
  <label>Username <input name="username" required pattern="[a-zA-Z0-9_.]{3,30}" value="<?= e(old('username', $usr['username'] ?? '')) ?>"></label>
  <label>Password <?= $id ? '<small class="muted">(kosongkan jika tidak diubah)</small>' : '' ?><input type="password" name="password" <?= $id ? '' : 'required' ?> minlength="8" autocomplete="new-password"></label>
  <label>Peran <select name="role"><?= options(ROLES, old('role', $usr['role']), true) ?></select></label>
  <label>Data Warga <small class="muted">(wajib untuk peran Warga)</small><select name="warga_id"><option value="">— tidak dihubungkan —</option><?= options(array_column($wargaList, 'label', 'id'), old('warga_id', $usr['warga_id'] ?? ''), true) ?></select></label>
  <label class="check"><input type="checkbox" name="aktif" value="1" <?= old('aktif', $usr['aktif']) ? 'checked' : '' ?>> Akun aktif</label>
  <div class="form-actions"><button class="btn btn-primary">Simpan</button> <a class="btn" href="<?= e(url('users')) ?>">Batal</a></div>
</form>
<div class="card narrow">
  <h3>Hak akses per peran</h3>
  <ul class="small">
    <li><strong>Ketua RT / Admin</strong> — semua fitur termasuk pengguna, pengaturan, dan cadangan data.</li>
    <li><strong>Sekretaris</strong> — data warga, mutasi, surat, pengumuman, agenda, pengaduan, tamu, ronda, inventaris; melihat kas & iuran.</li>
    <li><strong>Bendahara</strong> — iuran, kas, inventaris; melihat data warga.</li>
    <li><strong>Warga</strong> — melihat iuran keluarganya, mengajukan surat, pengaduan, lapor tamu, melihat informasi & transparansi kas.</li>
  </ul>
</div>
<?php
    layout_end();
    exit;
}

$rows = all('SELECT u.*, w.nama AS nama_warga FROM users u LEFT JOIN warga w ON w.id = u.warga_id ORDER BY CASE u.role WHEN \'admin\' THEN 0 WHEN \'sekretaris\' THEN 1 WHEN \'bendahara\' THEN 2 ELSE 3 END, u.nama');
$actions = post_button(url('users', ['a' => 'generate']), 'Buat Akun Semua KK', 'btn', 'Buat akun untuk setiap kepala keluarga yang belum punya akun? Username = NIK, password acak akan ditampilkan sekali untuk dicetak.')
    . ' <a class="btn btn-primary" href="' . e(url('users', ['a' => 'form'])) . '">+ Tambah Pengguna</a>';
layout_start('Pengguna', $actions);
?>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Nama</th><th>Username</th><th>Peran</th><th>Data Warga</th><th>Login Terakhir</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['nama']) ?></td><td><?= e($r['username']) ?></td><td><?= e(ROLES[$r['role']] ?? $r['role']) ?></td><td><?= e($r['nama_warga'] ?: '-') ?></td><td class="nowrap"><?= tgl_jam($r['last_login']) ?></td><td><?= $r['aktif'] ? badge('Aktif') : badge('Nonaktif', 'gray') ?></td>
        <td class="right nowrap"><a class="btn btn-sm" href="<?= e(url('users', ['a' => 'form', 'id' => $r['id']])) ?>">Ubah</a> <?= (int) $r['id'] !== (int) $me['id'] ? delete_button(url('users', ['a' => 'delete', 'id' => $r['id']]), 'Hapus akun ' . $r['username'] . '?') : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php
layout_end();
