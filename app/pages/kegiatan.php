<?php
declare(strict_types=1);

$id = qint('id');
$edit = can('konten.edit');

if ($action === 'save' && is_post()) {
    require_perm('konten.edit');
    verify_csrf();
    $data = ['judul' => input('judul'), 'deskripsi' => input('deskripsi'), 'tanggal' => input('tanggal'), 'waktu' => input('waktu'), 'lokasi' => input('lokasi')];
    if ($data['judul'] === '' || !valid_date($data['tanggal'])) {
        keep_old();
        flash('error', 'Nama kegiatan dan tanggal wajib diisi.');
        redirect(url('kegiatan', ['a' => 'form', 'id' => $id]));
    }
    $id ? update('kegiatan', $data, $id) : insert('kegiatan', $data + ['created_at' => now()]);
    log_activity('kegiatan.simpan', $data['judul']);
    flash('success', 'Agenda kegiatan disimpan.');
    redirect(url('kegiatan'));
}

if ($action === 'delete' && is_post()) {
    require_perm('konten.edit');
    verify_csrf();
    q('DELETE FROM kegiatan WHERE id = ?', [$id]);
    flash('success', 'Agenda dihapus.');
    redirect(url('kegiatan'));
}

if ($action === 'form') {
    require_perm('konten.edit');
    $k = $id ? (one('SELECT * FROM kegiatan WHERE id = ?', [$id]) ?? not_found()) : [];
    layout_start($id ? 'Ubah Agenda' : 'Tambah Agenda');
    ?>
<form method="post" action="<?= e(url('kegiatan', ['a' => 'save', 'id' => $id])) ?>" class="card form narrow">
  <?= csrf_field() ?>
  <label>Nama Kegiatan <input name="judul" required value="<?= e(old('judul', $k['judul'] ?? '')) ?>" placeholder="mis. Kerja bakti bulanan"></label>
  <div class="grid g2">
    <label>Tanggal <input type="date" name="tanggal" required value="<?= e(old('tanggal', $k['tanggal'] ?? '')) ?>"></label>
    <label>Waktu <input name="waktu" value="<?= e(old('waktu', $k['waktu'] ?? '')) ?>" placeholder="07.00 – selesai"></label>
  </div>
  <label>Lokasi <input name="lokasi" value="<?= e(old('lokasi', $k['lokasi'] ?? '')) ?>"></label>
  <label>Deskripsi <textarea name="deskripsi" rows="5"><?= e(old('deskripsi', $k['deskripsi'] ?? '')) ?></textarea></label>
  <div class="form-actions"><button class="btn btn-primary">Simpan</button> <a class="btn" href="<?= e(url('kegiatan')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

$today = date('Y-m-d');
$mendatang = all('SELECT * FROM kegiatan WHERE tanggal >= ? ORDER BY tanggal, waktu', [$today]);
$lalu = all('SELECT * FROM kegiatan WHERE tanggal < ? ORDER BY tanggal DESC LIMIT 20', [$today]);

$render = function (array $rows, bool $past) use ($edit) {
    foreach ($rows as $k) {
        $ts = strtotime($k['tanggal']);
        echo '<div class="agenda big' . ($past ? ' past' : '') . '"><div class="date"><b>' . date('j', $ts) . '</b><small>' . BULAN_PENDEK[(int) date('n', $ts)] . ' ' . date('Y', $ts) . '</small></div><div class="grow">'
            . '<strong>' . e($k['judul']) . '</strong><br><small class="muted">' . e(HARI[(int) date('N', $ts)]) . ($k['waktu'] ? ', ' . e($k['waktu']) : '') . ($k['lokasi'] ? ' · ' . e($k['lokasi']) : '') . '</small>'
            . ($k['deskripsi'] ? '<p>' . nl2p($k['deskripsi']) . '</p>' : '') . '</div>';
        if ($edit) {
            echo '<div class="nowrap"><a class="btn btn-sm" href="' . e(url('kegiatan', ['a' => 'form', 'id' => $k['id']])) . '">Ubah</a> ' . delete_button(url('kegiatan', ['a' => 'delete', 'id' => $k['id']])) . '</div>';
        }
        echo '</div>';
    }
    if (!$rows) {
        echo '<p class="muted">Tidak ada.</p>';
    }
};

layout_start('Agenda Kegiatan', $edit ? '<a class="btn btn-primary" href="' . e(url('kegiatan', ['a' => 'form'])) . '">+ Tambah Agenda</a>' : '');
echo '<div class="card"><h2>Akan Datang</h2>';
$render($mendatang, false);
echo '</div><div class="card"><h2>Sudah Berlalu</h2>';
$render($lalu, true);
echo '</div>';
layout_end();
