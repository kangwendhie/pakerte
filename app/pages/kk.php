<?php
declare(strict_types=1);

require_perm('warga.view');
$id = qint('id');

if ($action === 'save' && is_post()) {
    require_perm('warga.edit');
    verify_csrf();
    $data = [
        'no_kk'        => preg_replace('/\D/', '', input('no_kk')),
        'alamat'       => input('alamat'),
        'blok'         => input('blok'),
        'no_rumah'     => input('no_rumah'),
        'status_rumah' => input('status_rumah'),
        'telepon'      => input('telepon'),
    ];
    $err = null;
    if (strlen($data['no_kk']) !== 16) {
        $err = 'Nomor KK harus 16 digit.';
    } elseif ($data['alamat'] === '') {
        $err = 'Alamat wajib diisi.';
    } elseif (val('SELECT id FROM kk WHERE no_kk = ? AND id != ?', [$data['no_kk'], $id])) {
        $err = 'Nomor KK sudah terdaftar.';
    }
    if ($err) {
        keep_old();
        flash('error', $err);
        redirect(url('kk', ['a' => 'form', 'id' => $id]));
    }
    if ($id) {
        $data['updated_at'] = now();
        update('kk', $data, $id);
        log_activity('kk.ubah', 'No KK ' . $data['no_kk']);
    } else {
        $data['created_at'] = now();
        $id = insert('kk', $data);
        log_activity('kk.tambah', 'No KK ' . $data['no_kk']);
    }
    flash('success', 'Data Kartu Keluarga disimpan.');
    redirect(url('kk', ['a' => 'detail', 'id' => $id]));
}

if ($action === 'delete' && is_post()) {
    require_perm('warga.edit');
    verify_csrf();
    if ((int) val('SELECT COUNT(*) FROM warga WHERE kk_id = ?', [$id])) {
        flash('error', 'KK masih memiliki anggota. Pindahkan/hapus anggota terlebih dahulu.');
        redirect(url('kk', ['a' => 'detail', 'id' => $id]));
    }
    $no = val('SELECT no_kk FROM kk WHERE id = ?', [$id]);
    q('DELETE FROM kk WHERE id = ?', [$id]);
    log_activity('kk.hapus', 'No KK ' . $no);
    flash('success', 'Kartu Keluarga dihapus.');
    redirect(url('kk'));
}

if ($action === 'form') {
    require_perm('warga.edit');
    $kk = $id ? one('SELECT * FROM kk WHERE id = ?', [$id]) : [];
    if ($id && !$kk) {
        not_found();
    }
    $v = fn($k) => e(old($k, $kk[$k] ?? ''));
    layout_start($id ? 'Ubah Kartu Keluarga' : 'Tambah Kartu Keluarga');
    ?>
<form method="post" action="<?= e(url('kk', ['a' => 'save', 'id' => $id])) ?>" class="card form">
  <?= csrf_field() ?>
  <div class="grid g2">
    <label>Nomor KK <span class="req">*</span><input name="no_kk" required inputmode="numeric" maxlength="16" pattern="\d{16}" value="<?= $v('no_kk') ?>"></label>
    <label>Telepon <input name="telepon" value="<?= $v('telepon') ?>"></label>
    <label class="span2">Alamat <span class="req">*</span><input name="alamat" required value="<?= $v('alamat') ?>" placeholder="Jl. Melati No. 12"></label>
    <label>Blok / Gang <input name="blok" value="<?= $v('blok') ?>"></label>
    <label>No. Rumah <input name="no_rumah" value="<?= $v('no_rumah') ?>"></label>
    <label>Status Rumah <select name="status_rumah"><?= options(STATUS_RUMAH, old('status_rumah', $kk['status_rumah'] ?? '')) ?></select></label>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Simpan</button> <a class="btn" href="<?= e($id ? url('kk', ['a' => 'detail', 'id' => $id]) : url('kk')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

if ($action === 'detail') {
    $kk = one('SELECT * FROM kk WHERE id = ?', [$id]);
    if (!$kk) {
        not_found();
    }
    $anggota = all("SELECT * FROM warga WHERE kk_id = ? ORDER BY status='Aktif' DESC, CASE hubungan_keluarga WHEN 'Kepala Keluarga' THEN 0 WHEN 'Istri' THEN 1 WHEN 'Suami' THEN 1 ELSE 2 END, tanggal_lahir", [$id]);
    $iuranTahun = all('SELECT p.*, j.nama FROM pembayaran_iuran p JOIN jenis_iuran j ON j.id = p.jenis_iuran_id WHERE p.kk_id = ? ORDER BY p.periode DESC LIMIT 12', [$id]);
    $actions = can('warga.edit')
        ? '<a class="btn btn-primary" href="' . e(url('warga', ['a' => 'form', 'kk_id' => $id])) . '">+ Anggota</a> <a class="btn" href="' . e(url('kk', ['a' => 'form', 'id' => $id])) . '">Ubah</a> ' . delete_button(url('kk', ['a' => 'delete', 'id' => $id]), 'Hapus KK ini?')
        : '';
    layout_start('KK ' . $kk['no_kk'], $actions);
    ?>
<div class="card">
  <dl class="dl cols">
    <dt>Nomor KK</dt><dd><?= e($kk['no_kk']) ?></dd>
    <dt>Alamat</dt><dd><?= e($kk['alamat']) ?><?= $kk['blok'] ? ', Blok ' . e($kk['blok']) : '' ?><?= $kk['no_rumah'] ? ' No. ' . e($kk['no_rumah']) : '' ?></dd>
    <dt>Status Rumah</dt><dd><?= e($kk['status_rumah'] ?: '-') ?></dd>
    <dt>Telepon</dt><dd><?= e($kk['telepon'] ?: '-') ?></dd>
  </dl>
</div>
<div class="card">
  <h2>Anggota Keluarga (<?= count($anggota) ?>)</h2>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Nama</th><th>NIK</th><th>Hubungan</th><th>L/P</th><th>Umur</th><th>Pekerjaan</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($anggota as $a): ?>
      <tr><td><a href="<?= e(url('warga', ['a' => 'detail', 'id' => $a['id']])) ?>"><?= e($a['nama']) ?></a></td><td><?= e($a['nik']) ?></td><td><?= e($a['hubungan_keluarga']) ?></td><td><?= e($a['jenis_kelamin']) ?></td><td><?= umur($a['tanggal_lahir']) ?? '-' ?></td><td><?= e($a['pekerjaan']) ?></td><td><?= badge($a['status']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$anggota): ?><tr><td colspan="7" class="muted center">Belum ada anggota.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php if (can('iuran.view')): ?>
<div class="card">
  <h2>Riwayat Iuran Terakhir</h2>
  <div class="table-wrap"><table class="table compact">
    <thead><tr><th>Periode</th><th>Iuran</th><th class="right">Jumlah</th><th>Tanggal Bayar</th></tr></thead>
    <tbody>
    <?php foreach ($iuranTahun as $p): ?><tr><td><?= e(periode_label($p['periode'])) ?></td><td><?= e($p['nama']) ?></td><td class="right"><?= rupiah($p['jumlah']) ?></td><td><?= tgl($p['tanggal_bayar']) ?></td></tr><?php endforeach; ?>
    <?php if (!$iuranTahun): ?><tr><td colspan="4" class="muted center">Belum ada pembayaran.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>
<?php
    layout_end();
    exit;
}

// ----- daftar -----
$cari = query('cari');
$where = '1=1';
$params = [];
if ($cari !== '') {
    $where = '(k.no_kk LIKE :c OR k.alamat LIKE :c OR k.blok LIKE :c OR EXISTS (SELECT 1 FROM warga w2 WHERE w2.kk_id = k.id AND w2.nama LIKE :c))';
    $params['c'] = "%$cari%";
}
$total = (int) val("SELECT COUNT(*) FROM kk k WHERE $where", $params);
$pg = paginate($total, 25);
$rows = all(
    "SELECT k.*,
        (SELECT nama FROM warga w WHERE w.kk_id = k.id AND w.hubungan_keluarga = 'Kepala Keluarga' AND w.status='Aktif' LIMIT 1) AS kepala,
        (SELECT COUNT(*) FROM warga w WHERE w.kk_id = k.id AND w.status='Aktif') AS jml
     FROM kk k WHERE $where ORDER BY k.blok, CAST(k.no_rumah AS INTEGER), k.alamat LIMIT {$pg['per']} OFFSET {$pg['offset']}",
    $params
);

$actions = can('warga.edit') ? '<a class="btn btn-primary" href="' . e(url('kk', ['a' => 'form'])) . '">+ Tambah KK</a>' : '';
layout_start('Kartu Keluarga', $actions);
?>
<form class="filters" method="get">
  <input type="hidden" name="p" value="kk">
  <input name="cari" placeholder="Cari no. KK, alamat, nama anggota…" value="<?= e($cari) ?>">
  <button class="btn">Cari</button>
</form>
<div class="card">
  <p class="muted small"><?= $total ?> Kartu Keluarga</p>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>No. KK</th><th>Kepala Keluarga</th><th>Alamat</th><th>Blok/No</th><th>Anggota</th><th>Status Rumah</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= e(url('kk', ['a' => 'detail', 'id' => $r['id']])) ?>"><?= e($r['no_kk']) ?></a></td>
        <td><?= e($r['kepala'] ?: '-') ?></td>
        <td><?= e($r['alamat']) ?></td>
        <td><?= e(trim(($r['blok'] ?? '') . ' / ' . ($r['no_rumah'] ?? ''), ' /')) ?></td>
        <td><?= (int) $r['jml'] ?> orang</td>
        <td><?= e($r['status_rumah']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="muted center">Tidak ada data.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= pager($pg) ?>
</div>
<?php
layout_end();
