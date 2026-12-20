<?php
declare(strict_types=1);

if (!is_pengurus()) {
    require_perm('inventaris.edit');
}
$id = qint('id');
$edit = can('inventaris.edit');

if ($action === 'save' && is_post()) {
    require_perm('inventaris.edit');
    verify_csrf();
    $data = [
        'nama' => input('nama'), 'jumlah' => max(0, (int) input('jumlah', '1')), 'satuan' => input('satuan'),
        'kondisi' => in_array(input('kondisi'), KONDISI_BARANG, true) ? input('kondisi') : 'Baik',
        'lokasi' => input('lokasi'), 'tahun' => input('tahun'), 'keterangan' => input('keterangan'),
    ];
    if ($data['nama'] === '') {
        keep_old();
        flash('error', 'Nama barang wajib diisi.');
        redirect(url('inventaris', ['a' => 'form', 'id' => $id]));
    }
    $id ? update('inventaris', $data, $id) : insert('inventaris', $data + ['created_at' => now()]);
    log_activity('inventaris.simpan', $data['nama']);
    flash('success', 'Data inventaris disimpan.');
    redirect(url('inventaris'));
}

if ($action === 'delete' && is_post()) {
    require_perm('inventaris.edit');
    verify_csrf();
    q('DELETE FROM inventaris WHERE id = ?', [$id]);
    flash('success', 'Barang dihapus.');
    redirect(url('inventaris'));
}

if ($action === 'form') {
    require_perm('inventaris.edit');
    $b = $id ? (one('SELECT * FROM inventaris WHERE id = ?', [$id]) ?? not_found()) : [];
    $v = fn($k, $d = '') => e(old($k, $b[$k] ?? $d));
    layout_start($id ? 'Ubah Inventaris' : 'Tambah Inventaris');
    ?>
<form method="post" action="<?= e(url('inventaris', ['a' => 'save', 'id' => $id])) ?>" class="card form">
  <?= csrf_field() ?>
  <div class="grid g3">
    <label class="span2">Nama Barang <input name="nama" required value="<?= $v('nama') ?>" placeholder="mis. Tenda 4x6 m"></label>
    <label>Tahun Perolehan <input name="tahun" maxlength="4" value="<?= $v('tahun') ?>"></label>
    <label>Jumlah <input type="number" min="0" name="jumlah" value="<?= $v('jumlah', '1') ?>"></label>
    <label>Satuan <input name="satuan" value="<?= $v('satuan', 'unit') ?>"></label>
    <label>Kondisi <select name="kondisi"><?= options(KONDISI_BARANG, old('kondisi', $b['kondisi'] ?? 'Baik')) ?></select></label>
    <label>Lokasi Penyimpanan <input name="lokasi" value="<?= $v('lokasi') ?>"></label>
    <label class="span2">Keterangan <input name="keterangan" value="<?= $v('keterangan') ?>"></label>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Simpan</button> <a class="btn" href="<?= e(url('inventaris')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

$rows = all("SELECT * FROM inventaris ORDER BY nama");
layout_start('Inventaris RT', $edit ? '<a class="btn btn-primary" href="' . e(url('inventaris', ['a' => 'form'])) . '">+ Tambah Barang</a>' : '');
?>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Nama Barang</th><th class="right">Jumlah</th><th>Kondisi</th><th>Lokasi</th><th>Tahun</th><th>Keterangan</th><?php if ($edit): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['nama']) ?></td><td class="right"><?= (int) $r['jumlah'] ?> <?= e($r['satuan']) ?></td><td><?= badge($r['kondisi']) ?></td><td><?= e($r['lokasi']) ?></td><td><?= e($r['tahun']) ?></td><td><?= e($r['keterangan']) ?></td>
        <?php if ($edit): ?><td class="right nowrap"><a class="btn btn-sm" href="<?= e(url('inventaris', ['a' => 'form', 'id' => $r['id']])) ?>">Ubah</a> <?= delete_button(url('inventaris', ['a' => 'delete', 'id' => $r['id']])) ?></td><?php endif; ?></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted center">Belum ada data inventaris.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php
layout_end();
