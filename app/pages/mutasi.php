<?php
declare(strict_types=1);

require_perm('warga.view');
$id = qint('id');

if ($action === 'save' && is_post()) {
    require_perm('warga.edit');
    verify_csrf();
    $wargaId = (int) ($_POST['warga_id'] ?? 0);
    $jenis = input('jenis');
    $tanggal = input('tanggal');
    $w = one("SELECT * FROM warga WHERE id = ? AND status = 'Aktif'", [$wargaId]);
    if (!$w || !in_array($jenis, ['Pindah', 'Meninggal'], true) || !valid_date($tanggal)) {
        flash('error', 'Data mutasi tidak lengkap atau warga tidak aktif.');
        redirect(url('mutasi', ['a' => 'form', 'warga_id' => $wargaId, 'jenis' => $jenis]));
    }
    db()->beginTransaction();
    insert('mutasi', [
        'warga_id' => $wargaId, 'nama' => $w['nama'], 'nik' => $w['nik'], 'jenis' => $jenis,
        'tanggal' => $tanggal, 'keterangan' => input('keterangan'), 'user_id' => current_user()['id'], 'created_at' => now(),
    ]);
    q('UPDATE warga SET status = ?, updated_at = ? WHERE id = ?', [$jenis, now(), $wargaId]);
    // Akun warga yang pindah/meninggal dinonaktifkan.
    q('UPDATE users SET aktif = 0 WHERE warga_id = ? AND role = \'warga\'', [$wargaId]);
    db()->commit();
    log_activity('mutasi.' . strtolower($jenis), $w['nama']);
    flash('success', "Mutasi $jenis untuk {$w['nama']} dicatat.");
    redirect(url('warga', ['a' => 'detail', 'id' => $wargaId]));
}

if ($action === 'delete' && is_post()) {
    require_perm('warga.edit');
    verify_csrf();
    $m = one('SELECT * FROM mutasi WHERE id = ?', [$id]) ?? not_found();
    db()->beginTransaction();
    q('DELETE FROM mutasi WHERE id = ?', [$id]);
    if ($m['warga_id'] && in_array($m['jenis'], ['Pindah', 'Meninggal'], true)) {
        q("UPDATE warga SET status = 'Aktif' WHERE id = ? AND status = ?", [$m['warga_id'], $m['jenis']]);
    }
    db()->commit();
    log_activity('mutasi.hapus', $m['jenis'] . ' ' . $m['nama']);
    flash('success', 'Catatan mutasi dihapus' . (in_array($m['jenis'], ['Pindah', 'Meninggal'], true) ? ' dan status warga dikembalikan menjadi Aktif.' : '.'));
    redirect(url('mutasi'));
}

if ($action === 'form') {
    require_perm('warga.edit');
    $jenis = in_array(query('jenis'), ['Pindah', 'Meninggal'], true) ? query('jenis') : 'Pindah';
    $wargaList = all("SELECT id, nama || ' — ' || nik AS label FROM warga WHERE status = 'Aktif' ORDER BY nama");
    layout_start('Catat Mutasi Keluar');
    ?>
<form method="post" action="<?= e(url('mutasi', ['a' => 'save'])) ?>" class="card form narrow">
  <?= csrf_field() ?>
  <p class="muted">Untuk mencatat kelahiran atau warga pindah datang, gunakan menu <a href="<?= e(url('warga', ['a' => 'form'])) ?>">Tambah Warga</a> dan pilih jenis pencatatannya.</p>
  <label>Warga <span class="req">*</span><select name="warga_id" required><option value="">— pilih —</option><?= options(array_column($wargaList, 'label', 'id'), qint('warga_id'), true) ?></select></label>
  <label>Jenis Mutasi <select name="jenis"><?= options(['Pindah' => 'Pindah keluar', 'Meninggal' => 'Meninggal dunia'], $jenis, true) ?></select></label>
  <label>Tanggal <input type="date" name="tanggal" required value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
  <label>Keterangan <textarea name="keterangan" rows="3" placeholder="Alamat tujuan pindah / sebab & tempat meninggal"></textarea></label>
  <div class="form-actions"><button class="btn btn-primary">Simpan</button> <a class="btn" href="<?= e(url('mutasi')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

$tahun = qint('tahun', (int) date('Y'));
$rekap = array_fill_keys(['Lahir', 'Datang', 'Pindah', 'Meninggal'], 0);
foreach (all("SELECT jenis, COUNT(*) n FROM mutasi WHERE substr(tanggal,1,4) = ? GROUP BY jenis", [(string) $tahun]) as $r) {
    $rekap[$r['jenis']] = (int) $r['n'];
}
$rows = all("SELECT m.*, u.nama AS petugas FROM mutasi m LEFT JOIN users u ON u.id = m.user_id WHERE substr(m.tanggal,1,4) = ? ORDER BY m.tanggal DESC, m.id DESC", [(string) $tahun]);
$tahunList = array_column(all("SELECT DISTINCT substr(tanggal,1,4) t FROM mutasi UNION SELECT strftime('%Y','now') ORDER BY t DESC"), 't');

$actions = can('warga.edit') ? '<a class="btn btn-primary" href="' . e(url('mutasi', ['a' => 'form'])) . '">+ Catat Pindah/Meninggal</a> <a class="btn" href="' . e(url('warga', ['a' => 'form'])) . '">+ Lahir/Datang</a>' : '';
layout_start('Mutasi Warga', $actions);
?>
<form class="filters" method="get"><input type="hidden" name="p" value="mutasi">
  <select name="tahun" onchange="this.form.submit()"><?= options(array_combine($tahunList, $tahunList), $tahun, true) ?></select>
</form>
<div class="stats">
  <?php foreach ($rekap as $k => $n): ?><div class="stat"><span><?= $k === 'Datang' ? 'Pindah Datang' : ($k === 'Pindah' ? 'Pindah Keluar' : $k) ?></span><strong><?= $n ?></strong><small>tahun <?= $tahun ?></small></div><?php endforeach; ?>
</div>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Tanggal</th><th>Jenis</th><th>Nama</th><th>NIK</th><th>Keterangan</th><th>Petugas</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= tgl($r['tanggal']) ?></td><td><?= badge($r['jenis'], in_array($r['jenis'], ['Lahir', 'Datang']) ? 'green' : 'gray') ?></td>
        <td><?= $r['warga_id'] ? '<a href="' . e(url('warga', ['a' => 'detail', 'id' => $r['warga_id']])) . '">' . e($r['nama']) . '</a>' : e($r['nama']) ?></td>
        <td><?= e($r['nik']) ?></td><td><?= e($r['keterangan']) ?></td><td><?= e($r['petugas']) ?></td>
        <td class="right"><?= can('warga.edit') ? delete_button(url('mutasi', ['a' => 'delete', 'id' => $r['id']]), 'Hapus catatan mutasi ini?') : '' ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted center">Belum ada mutasi pada tahun ini.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php
layout_end();
