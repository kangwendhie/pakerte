<?php
declare(strict_types=1);

require_perm('warga.view');
$id = qint('id');

if ($action === 'save' && is_post()) {
    require_perm('warga.edit');
    verify_csrf();
    $data = [
        'kk_id'             => qint('kk_id'),
        'nik'               => preg_replace('/\D/', '', input('nik')),
        'nama'              => input('nama'),
        'jenis_kelamin'     => input('jenis_kelamin'),
        'tempat_lahir'      => input('tempat_lahir'),
        'tanggal_lahir'     => nullable(input('tanggal_lahir')),
        'agama'             => input('agama'),
        'pendidikan'        => input('pendidikan'),
        'pekerjaan'         => input('pekerjaan'),
        'status_kawin'      => input('status_kawin'),
        'hubungan_keluarga' => input('hubungan_keluarga'),
        'golongan_darah'    => input('golongan_darah'),
        'telepon'           => input('telepon'),
        'status_tinggal'    => input('status_tinggal', 'Tetap'),
        'keterangan'        => input('keterangan'),
    ];
    $data['kk_id'] = (int) ($_POST['kk_id'] ?? 0);
    $err = null;
    if (!one('SELECT id FROM kk WHERE id = ?', [$data['kk_id']])) {
        $err = 'Pilih Kartu Keluarga.';
    } elseif (strlen($data['nik']) !== 16) {
        $err = 'NIK harus 16 digit.';
    } elseif ($data['nama'] === '') {
        $err = 'Nama wajib diisi.';
    } elseif (!in_array($data['jenis_kelamin'], ['L', 'P'], true)) {
        $err = 'Pilih jenis kelamin.';
    } elseif ($data['tanggal_lahir'] && (!valid_date($data['tanggal_lahir']) || $data['tanggal_lahir'] > date('Y-m-d'))) {
        $err = 'Tanggal lahir tidak valid.';
    } elseif (val('SELECT id FROM warga WHERE nik = ? AND id != ?', [$data['nik'], $id])) {
        $err = 'NIK sudah terdaftar.';
    }
    if ($err) {
        keep_old();
        flash('error', $err);
        redirect(url('warga', ['a' => 'form', 'id' => $id, 'kk_id' => $data['kk_id']]));
    }
    if ($id) {
        $data['updated_at'] = now();
        update('warga', $data, $id);
        log_activity('warga.ubah', $data['nama'] . ' (' . $data['nik'] . ')');
    } else {
        $data['created_at'] = now();
        $id = insert('warga', $data);
        $jenis = input('pencatatan');
        if (in_array($jenis, ['Lahir', 'Datang'], true)) {
            $tglMutasi = valid_date(input('tanggal_mutasi')) ? input('tanggal_mutasi') : date('Y-m-d');
            insert('mutasi', [
                'warga_id' => $id, 'nama' => $data['nama'], 'nik' => $data['nik'], 'jenis' => $jenis,
                'tanggal' => $tglMutasi, 'keterangan' => input('keterangan_mutasi'),
                'user_id' => current_user()['id'], 'created_at' => now(),
            ]);
        }
        log_activity('warga.tambah', $data['nama'] . ' (' . $data['nik'] . ')');
    }
    flash('success', 'Data warga disimpan.');
    redirect(url('warga', ['a' => 'detail', 'id' => $id]));
}

if ($action === 'delete' && is_post()) {
    require_perm('warga.edit');
    verify_csrf();
    $w = one('SELECT * FROM warga WHERE id = ?', [$id]) ?? not_found();
    q('DELETE FROM warga WHERE id = ?', [$id]);
    log_activity('warga.hapus', $w['nama'] . ' (' . $w['nik'] . ')');
    flash('success', 'Data warga dihapus.');
    redirect(url('kk', ['a' => 'detail', 'id' => $w['kk_id']]));
}

if ($action === 'form') {
    require_perm('warga.edit');
    $w = $id ? one('SELECT * FROM warga WHERE id = ?', [$id]) : [];
    if ($id && !$w) {
        not_found();
    }
    $kkList = all("SELECT k.id, k.no_kk || ' — ' || k.alamat || COALESCE(' (' || (SELECT nama FROM warga x WHERE x.kk_id = k.id AND x.hubungan_keluarga='Kepala Keluarga' LIMIT 1) || ')', '') AS label FROM kk k ORDER BY k.alamat");
    $kkOpts = array_column($kkList, 'label', 'id');
    $v = fn($k, $d = '') => old($k, $w[$k] ?? $d);
    layout_start($id ? 'Ubah Data Warga' : 'Tambah Warga');
    if (!$kkOpts) {
        echo '<div class="alert alert-info">Belum ada Kartu Keluarga. <a href="' . e(url('kk', ['a' => 'form'])) . '">Tambahkan KK terlebih dahulu</a>.</div>';
    }
    ?>
<form method="post" action="<?= e(url('warga', ['a' => 'save', 'id' => $id])) ?>" class="card form">
  <?= csrf_field() ?>
  <div class="grid g3">
    <label class="span3">Kartu Keluarga <span class="req">*</span>
      <select name="kk_id" required><option value="">— pilih KK —</option><?= options($kkOpts, $v('kk_id', qint('kk_id')), true) ?></select>
    </label>
    <label>NIK <span class="req">*</span><input name="nik" required inputmode="numeric" maxlength="16" pattern="\d{16}" value="<?= e($v('nik')) ?>"></label>
    <label class="span2">Nama Lengkap <span class="req">*</span><input name="nama" required value="<?= e($v('nama')) ?>"></label>
    <label>Jenis Kelamin <span class="req">*</span><select name="jenis_kelamin" required><?= options(['' => '—', 'L' => 'Laki-laki', 'P' => 'Perempuan'], $v('jenis_kelamin'), true) ?></select></label>
    <label>Tempat Lahir <input name="tempat_lahir" value="<?= e($v('tempat_lahir')) ?>"></label>
    <label>Tanggal Lahir <input type="date" name="tanggal_lahir" max="<?= date('Y-m-d') ?>" value="<?= e($v('tanggal_lahir')) ?>"></label>
    <label>Hubungan dalam KK <select name="hubungan_keluarga"><?= options(HUBUNGAN, $v('hubungan_keluarga')) ?></select></label>
    <label>Agama <select name="agama"><?= options(AGAMA, $v('agama')) ?></select></label>
    <label>Status Perkawinan <select name="status_kawin"><?= options(STATUS_KAWIN, $v('status_kawin')) ?></select></label>
    <label>Pendidikan <select name="pendidikan"><?= options(PENDIDIKAN, $v('pendidikan')) ?></select></label>
    <label>Pekerjaan <input name="pekerjaan" list="pekerjaan-list" value="<?= e($v('pekerjaan')) ?>"></label>
    <label>Golongan Darah <select name="golongan_darah"><?= options(GOL_DARAH, $v('golongan_darah')) ?></select></label>
    <label>Telepon / WA <input name="telepon" value="<?= e($v('telepon')) ?>"></label>
    <label>Status Tinggal <select name="status_tinggal"><?= options(STATUS_TINGGAL, $v('status_tinggal', 'Tetap')) ?></select></label>
    <label class="span2">Keterangan <input name="keterangan" value="<?= e($v('keterangan')) ?>"></label>
  </div>
  <datalist id="pekerjaan-list"><?php foreach (['Belum/Tidak Bekerja', 'Pelajar/Mahasiswa', 'Mengurus Rumah Tangga', 'Karyawan Swasta', 'PNS', 'TNI/Polri', 'Wiraswasta', 'Pedagang', 'Buruh', 'Guru', 'Pensiunan'] as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?></datalist>
  <?php if (!$id): ?>
  <fieldset>
    <legend>Pencatatan</legend>
    <div class="grid g3">
      <label>Jenis Pencatatan <select name="pencatatan"><?= options(['Data Awal' => 'Data awal (warga lama)', 'Lahir' => 'Kelahiran baru', 'Datang' => 'Pindah datang'], old('pencatatan', 'Data Awal'), true) ?></select></label>
      <label>Tanggal Peristiwa <input type="date" name="tanggal_mutasi" value="<?= e(old('tanggal_mutasi', date('Y-m-d'))) ?>"></label>
      <label>Keterangan Peristiwa <input name="keterangan_mutasi" value="<?= e(old('keterangan_mutasi')) ?>" placeholder="mis. pindahan dari Bandung"></label>
    </div>
  </fieldset>
  <?php endif; ?>
  <div class="form-actions"><button class="btn btn-primary">Simpan</button> <a class="btn" href="<?= e($id ? url('warga', ['a' => 'detail', 'id' => $id]) : url('warga')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

if ($action === 'detail') {
    $w = one('SELECT w.*, k.no_kk, k.alamat, k.blok, k.no_rumah FROM warga w JOIN kk k ON k.id = w.kk_id WHERE w.id = ?', [$id]);
    if (!$w) {
        not_found();
    }
    $mutasi = all('SELECT * FROM mutasi WHERE warga_id = ? ORDER BY tanggal DESC', [$id]);
    $akun = one('SELECT id, username, aktif FROM users WHERE warga_id = ?', [$id]);
    $actions = '';
    if (can('warga.edit')) {
        $actions .= '<a class="btn" href="' . e(url('warga', ['a' => 'form', 'id' => $id])) . '">Ubah</a> ';
        if ($w['status'] === 'Aktif') {
            $actions .= '<a class="btn" href="' . e(url('mutasi', ['a' => 'form', 'warga_id' => $id, 'jenis' => 'Pindah'])) . '">Catat Pindah</a> ';
            $actions .= '<a class="btn" href="' . e(url('mutasi', ['a' => 'form', 'warga_id' => $id, 'jenis' => 'Meninggal'])) . '">Catat Meninggal</a> ';
        }
        $actions .= delete_button(url('warga', ['a' => 'delete', 'id' => $id]), 'Hapus permanen data warga ini? Untuk warga pindah/meninggal sebaiknya gunakan pencatatan mutasi.');
    }
    layout_start($w['nama'], $actions);
    $um = umur($w['tanggal_lahir']);
    ?>
<div class="grid g2">
  <div class="card">
    <h2>Biodata <?= badge($w['status']) ?></h2>
    <dl class="dl">
      <dt>NIK</dt><dd><?= e($w['nik']) ?></dd>
      <dt>Nama</dt><dd><?= e($w['nama']) ?></dd>
      <dt>Jenis Kelamin</dt><dd><?= $w['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></dd>
      <dt>Tempat/Tgl Lahir</dt><dd><?= e($w['tempat_lahir'] ?: '-') ?>, <?= tgl($w['tanggal_lahir']) ?><?= $um !== null ? " ($um tahun)" : '' ?></dd>
      <dt>Agama</dt><dd><?= e($w['agama']) ?></dd>
      <dt>Pendidikan</dt><dd><?= e($w['pendidikan']) ?></dd>
      <dt>Pekerjaan</dt><dd><?= e($w['pekerjaan'] ?: '-') ?></dd>
      <dt>Status Kawin</dt><dd><?= e($w['status_kawin']) ?></dd>
      <dt>Gol. Darah</dt><dd><?= e($w['golongan_darah'] ?: '-') ?></dd>
      <dt>Telepon</dt><dd><?= e($w['telepon'] ?: '-') ?></dd>
      <dt>Keterangan</dt><dd><?= e($w['keterangan'] ?: '-') ?></dd>
    </dl>
  </div>
  <div>
    <div class="card">
      <h2>Keluarga & Domisili</h2>
      <dl class="dl">
        <dt>No. KK</dt><dd><a href="<?= e(url('kk', ['a' => 'detail', 'id' => $w['kk_id']])) ?>"><?= e($w['no_kk']) ?></a></dd>
        <dt>Hubungan</dt><dd><?= e($w['hubungan_keluarga']) ?></dd>
        <dt>Alamat</dt><dd><?= e($w['alamat']) ?><?= $w['blok'] ? ', Blok ' . e($w['blok']) : '' ?><?= $w['no_rumah'] ? ' No. ' . e($w['no_rumah']) : '' ?></dd>
        <dt>Status Tinggal</dt><dd><?= e($w['status_tinggal']) ?></dd>
      </dl>
    </div>
    <div class="card">
      <h2>Akun Aplikasi</h2>
      <?php if ($akun): ?>
        <p>Username: <strong><?= e($akun['username']) ?></strong> <?= $akun['aktif'] ? badge('Aktif') : badge('Nonaktif', 'gray') ?></p>
      <?php else: ?>
        <p class="muted">Warga ini belum memiliki akun.</p>
        <?php if (can('users.manage')): ?><a class="btn btn-sm" href="<?= e(url('users', ['a' => 'form', 'warga_id' => $id])) ?>">Buatkan Akun</a><?php endif; ?>
      <?php endif; ?>
    </div>
    <div class="card">
      <h2>Riwayat Mutasi</h2>
      <?php foreach ($mutasi as $m): ?><p><?= badge($m['jenis'], 'blue') ?> <?= tgl($m['tanggal']) ?> <span class="muted"><?= e($m['keterangan']) ?></span></p><?php endforeach; ?>
      <?php if (!$mutasi): ?><p class="muted">Tidak ada.</p><?php endif; ?>
    </div>
  </div>
</div>
<?php
    layout_end();
    exit;
}

// ----- daftar & export -----
$f = ['cari' => query('cari'), 'status' => query('status', 'Aktif'), 'jk' => query('jk'), 'tinggal' => query('tinggal'), 'agama' => query('agama')];
$where = ['1=1'];
$params = [];
if ($f['cari'] !== '') {
    $where[] = '(w.nama LIKE :c OR w.nik LIKE :c OR k.no_kk LIKE :c OR k.alamat LIKE :c)';
    $params['c'] = '%' . $f['cari'] . '%';
}
foreach (['status' => 'w.status', 'jk' => 'w.jenis_kelamin', 'tinggal' => 'w.status_tinggal', 'agama' => 'w.agama'] as $k => $col) {
    if ($f[$k] !== '') {
        $where[] = "$col = :$k";
        $params[$k] = $f[$k];
    }
}
$whereSql = implode(' AND ', $where);
$base = "FROM warga w JOIN kk k ON k.id = w.kk_id WHERE $whereSql";

if ($action === 'export') {
    $rows = q("SELECT w.nik, w.nama, w.jenis_kelamin, w.tempat_lahir, w.tanggal_lahir, w.agama, w.pendidikan, w.pekerjaan, w.status_kawin, w.hubungan_keluarga, w.golongan_darah, w.telepon, w.status_tinggal, w.status, k.no_kk, k.alamat, k.blok, k.no_rumah $base ORDER BY k.alamat, w.kk_id", $params);
    log_activity('warga.export', 'Ekspor CSV data warga');
    csv_download('data-warga-' . date('Ymd') . '.csv', ['NIK', 'Nama', 'L/P', 'Tempat Lahir', 'Tanggal Lahir', 'Agama', 'Pendidikan', 'Pekerjaan', 'Status Kawin', 'Hubungan', 'Gol Darah', 'Telepon', 'Status Tinggal', 'Status', 'No KK', 'Alamat', 'Blok', 'No Rumah'], $rows);
}

$total = (int) val("SELECT COUNT(*) $base", $params);
$pg = paginate($total, 25);
$rows = all("SELECT w.*, k.no_kk, k.alamat $base ORDER BY w.nama LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);

$actions = '<a class="btn" href="' . e('index.php?' . http_build_query(['a' => 'export'] + $_GET)) . '">Ekspor CSV</a>';
if (can('warga.edit')) {
    $actions .= ' <a class="btn btn-primary" href="' . e(url('warga', ['a' => 'form'])) . '">+ Tambah Warga</a>';
}
layout_start('Data Warga', $actions);
?>
<form class="filters" method="get">
  <input type="hidden" name="p" value="warga">
  <input name="cari" placeholder="Cari nama, NIK, no. KK, alamat…" value="<?= e($f['cari']) ?>">
  <select name="status"><?= options(['' => 'Semua status', 'Aktif' => 'Aktif', 'Pindah' => 'Pindah', 'Meninggal' => 'Meninggal'], $f['status'], true) ?></select>
  <select name="jk"><?= options(['' => 'L/P', 'L' => 'Laki-laki', 'P' => 'Perempuan'], $f['jk'], true) ?></select>
  <select name="tinggal"><option value="">Status tinggal</option><?= options(STATUS_TINGGAL, $f['tinggal']) ?></select>
  <select name="agama"><option value="">Agama</option><?= options(AGAMA, $f['agama']) ?></select>
  <button class="btn">Filter</button>
</form>
<div class="card">
  <p class="muted small"><?= $total ?> warga</p>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Nama</th><th>NIK</th><th>L/P</th><th>Umur</th><th>Hubungan</th><th>Alamat</th><th>Tinggal</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= e(url('warga', ['a' => 'detail', 'id' => $r['id']])) ?>"><?= e($r['nama']) ?></a></td>
        <td><?= e($r['nik']) ?></td><td><?= e($r['jenis_kelamin']) ?></td><td><?= umur($r['tanggal_lahir']) ?? '-' ?></td>
        <td><?= e($r['hubungan_keluarga']) ?></td><td><?= e($r['alamat']) ?></td><td><?= e($r['status_tinggal']) ?></td><td><?= badge($r['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted center">Tidak ada data.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= pager($pg) ?>
</div>
<?php
layout_end();
