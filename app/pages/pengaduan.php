<?php
declare(strict_types=1);

$u = current_user();
$id = qint('id');
$proses = can('pengaduan.process');

function load_aduan(int $id, array $u, bool $proses): array
{
    $p = one('SELECT p.*, u.nama AS pelapor FROM pengaduan p LEFT JOIN users u ON u.id = p.user_id WHERE p.id = ?', [$id]);
    if (!$p || (!$proses && (int) $p['user_id'] !== (int) $u['id'])) {
        not_found();
    }
    return $p;
}

if ($action === 'save' && is_post()) {
    verify_csrf();
    $data = ['judul' => input('judul'), 'kategori' => input('kategori'), 'isi' => input('isi')];
    if ($data['judul'] === '' || $data['isi'] === '' || !in_array($data['kategori'], KATEGORI_PENGADUAN, true)) {
        keep_old();
        flash('error', 'Judul, kategori, dan isi pengaduan wajib diisi.');
        redirect(url('pengaduan', ['a' => 'form']));
    }
    $id = insert('pengaduan', $data + ['user_id' => $u['id'], 'status' => 'Baru', 'created_at' => now()]);
    log_activity('pengaduan.buat', $data['judul']);
    flash('success', 'Pengaduan terkirim. Terima kasih atas laporan Anda.');
    redirect(url('pengaduan', ['a' => 'detail', 'id' => $id]));
}

if ($action === 'tanggapi' && is_post()) {
    require_perm('pengaduan.process');
    verify_csrf();
    $p = load_aduan($id, $u, true);
    $status = in_array(input('status'), ['Baru', 'Diproses', 'Selesai'], true) ? input('status') : $p['status'];
    q('UPDATE pengaduan SET status = ?, tanggapan = ?, updated_at = ? WHERE id = ?', [$status, input('tanggapan'), now(), $id]);
    log_activity('pengaduan.tanggapi', $p['judul'] . ' → ' . $status);
    flash('success', 'Tanggapan disimpan.');
    redirect(url('pengaduan', ['a' => 'detail', 'id' => $id]));
}

if ($action === 'delete' && is_post()) {
    verify_csrf();
    $p = load_aduan($id, $u, $proses);
    if (!$proses && $p['status'] !== 'Baru') {
        flash('error', 'Pengaduan yang sudah diproses tidak dapat dihapus.');
        redirect(url('pengaduan', ['a' => 'detail', 'id' => $id]));
    }
    q('DELETE FROM pengaduan WHERE id = ?', [$id]);
    flash('success', 'Pengaduan dihapus.');
    redirect(url('pengaduan'));
}

if ($action === 'form') {
    layout_start('Buat Pengaduan');
    ?>
<form method="post" action="<?= e(url('pengaduan', ['a' => 'save'])) ?>" class="card form narrow">
  <?= csrf_field() ?>
  <label>Judul <span class="req">*</span><input name="judul" required maxlength="150" value="<?= e(old('judul')) ?>" placeholder="mis. Lampu jalan Gang 3 mati"></label>
  <label>Kategori <select name="kategori"><?= options(KATEGORI_PENGADUAN, old('kategori')) ?></select></label>
  <label>Isi Pengaduan <span class="req">*</span><textarea name="isi" rows="6" required placeholder="Jelaskan lokasi, waktu, dan detail kejadian"><?= e(old('isi')) ?></textarea></label>
  <div class="form-actions"><button class="btn btn-primary">Kirim</button> <a class="btn" href="<?= e(url('pengaduan')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

if ($action === 'detail') {
    $p = load_aduan($id, $u, $proses);
    $canDelete = $proses || $p['status'] === 'Baru';
    layout_start('Pengaduan', $canDelete ? delete_button(url('pengaduan', ['a' => 'delete', 'id' => $id]), 'Hapus pengaduan ini?') : '');
    ?>
<div class="grid g2">
  <div class="card">
    <h2><?= e($p['judul']) ?> <?= badge($p['status']) ?></h2>
    <p class="muted small"><?= e($p['kategori']) ?> · <?= tgl_jam($p['created_at']) ?> · oleh <?= e($p['pelapor'] ?: '-') ?></p>
    <div class="prose"><?= nl2p($p['isi']) ?></div>
    <?php if ($p['tanggapan']): ?>
      <div class="reply"><strong>Tanggapan pengurus</strong> <small class="muted"><?= tgl_jam($p['updated_at']) ?></small><div><?= nl2p($p['tanggapan']) ?></div></div>
    <?php endif; ?>
  </div>
  <?php if ($proses): ?>
  <form method="post" action="<?= e(url('pengaduan', ['a' => 'tanggapi', 'id' => $id])) ?>" class="card form">
    <?= csrf_field() ?>
    <h2>Tindak Lanjut</h2>
    <label>Status <select name="status"><?= options(['Baru', 'Diproses', 'Selesai'], $p['status']) ?></select></label>
    <label>Tanggapan <textarea name="tanggapan" rows="5"><?= e($p['tanggapan']) ?></textarea></label>
    <button class="btn btn-primary">Simpan</button>
  </form>
  <?php endif; ?>
</div>
<?php
    layout_end();
    exit;
}

$status = query('status');
$where = ['1=1'];
$params = [];
if (!$proses) {
    $where[] = 'p.user_id = :uid';
    $params['uid'] = $u['id'];
}
if (in_array($status, ['Baru', 'Diproses', 'Selesai'], true)) {
    $where[] = 'p.status = :st';
    $params['st'] = $status;
}
$base = 'FROM pengaduan p LEFT JOIN users u ON u.id = p.user_id WHERE ' . implode(' AND ', $where);
$pg = paginate((int) val("SELECT COUNT(*) $base", $params), 20);
$rows = all("SELECT p.*, u.nama AS pelapor $base ORDER BY CASE p.status WHEN 'Baru' THEN 0 WHEN 'Diproses' THEN 1 ELSE 2 END, p.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);

layout_start($proses ? 'Pengaduan Warga' : 'Pengaduan Saya', '<a class="btn btn-primary" href="' . e(url('pengaduan', ['a' => 'form'])) . '">+ Buat Pengaduan</a>');
?>
<form class="filters" method="get"><input type="hidden" name="p" value="pengaduan">
  <select name="status" onchange="this.form.submit()"><?= options(['' => 'Semua status', 'Baru' => 'Baru', 'Diproses' => 'Diproses', 'Selesai' => 'Selesai'], $status, true) ?></select>
</form>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Tanggal</th><th>Judul</th><th>Kategori</th><?php if ($proses): ?><th>Pelapor</th><?php endif; ?><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="nowrap"><?= tgl($r['created_at']) ?></td><td><a href="<?= e(url('pengaduan', ['a' => 'detail', 'id' => $r['id']])) ?>"><?= e($r['judul']) ?></a></td><td><?= e($r['kategori']) ?></td><?php if ($proses): ?><td><?= e($r['pelapor']) ?></td><?php endif; ?><td><?= badge($r['status']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted center">Belum ada pengaduan.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= pager($pg) ?>
</div>
<?php
layout_end();
