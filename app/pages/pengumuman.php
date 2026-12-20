<?php
declare(strict_types=1);

$id = qint('id');
$edit = can('konten.edit');

if ($action === 'save' && is_post()) {
    require_perm('konten.edit');
    verify_csrf();
    $data = ['judul' => input('judul'), 'isi' => input('isi'), 'penting' => isset($_POST['penting']) ? 1 : 0];
    if ($data['judul'] === '' || $data['isi'] === '') {
        keep_old();
        flash('error', 'Judul dan isi wajib diisi.');
        redirect(url('pengumuman', ['a' => 'form', 'id' => $id]));
    }
    if ($id) {
        update('pengumuman', $data, $id);
    } else {
        $id = insert('pengumuman', $data + ['user_id' => current_user()['id'], 'created_at' => now()]);
    }
    log_activity('pengumuman.simpan', $data['judul']);
    flash('success', 'Pengumuman disimpan.');
    redirect(url('pengumuman'));
}

if ($action === 'delete' && is_post()) {
    require_perm('konten.edit');
    verify_csrf();
    q('DELETE FROM pengumuman WHERE id = ?', [$id]);
    flash('success', 'Pengumuman dihapus.');
    redirect(url('pengumuman'));
}

if ($action === 'form') {
    require_perm('konten.edit');
    $p = $id ? (one('SELECT * FROM pengumuman WHERE id = ?', [$id]) ?? not_found()) : [];
    layout_start($id ? 'Ubah Pengumuman' : 'Buat Pengumuman');
    ?>
<form method="post" action="<?= e(url('pengumuman', ['a' => 'save', 'id' => $id])) ?>" class="card form">
  <?= csrf_field() ?>
  <label>Judul <input name="judul" required maxlength="200" value="<?= e(old('judul', $p['judul'] ?? '')) ?>"></label>
  <label>Isi <textarea name="isi" rows="10" required><?= e(old('isi', $p['isi'] ?? '')) ?></textarea></label>
  <label class="check"><input type="checkbox" name="penting" value="1" <?= old('penting', $p['penting'] ?? 0) ? 'checked' : '' ?>> Tandai sebagai penting (disematkan di atas)</label>
  <div class="form-actions"><button class="btn btn-primary">Simpan</button> <a class="btn" href="<?= e(url('pengumuman')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

if ($action === 'detail') {
    $p = one('SELECT p.*, u.nama AS penulis FROM pengumuman p LEFT JOIN users u ON u.id = p.user_id WHERE p.id = ?', [$id]) ?? not_found();
    layout_start('Pengumuman', $edit ? '<a class="btn" href="' . e(url('pengumuman', ['a' => 'form', 'id' => $id])) . '">Ubah</a> ' . delete_button(url('pengumuman', ['a' => 'delete', 'id' => $id])) : '');
    ?>
<article class="card prose-card">
  <h2><?= $p['penting'] ? badge('Penting', 'red') . ' ' : '' ?><?= e($p['judul']) ?></h2>
  <p class="muted small"><?= tgl_jam($p['created_at']) ?> · <?= e($p['penulis'] ?: 'Pengurus RT') ?></p>
  <div class="prose"><?= nl2p($p['isi']) ?></div>
</article>
<?php
    layout_end();
    exit;
}

$pg = paginate((int) val('SELECT COUNT(*) FROM pengumuman'), 10);
$rows = all("SELECT p.*, u.nama AS penulis FROM pengumuman p LEFT JOIN users u ON u.id = p.user_id ORDER BY p.penting DESC, p.created_at DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
layout_start('Pengumuman', $edit ? '<a class="btn btn-primary" href="' . e(url('pengumuman', ['a' => 'form'])) . '">+ Buat Pengumuman</a>' : '');
foreach ($rows as $p): ?>
<article class="card news-card">
  <h2><a href="<?= e(url('pengumuman', ['a' => 'detail', 'id' => $p['id']])) ?>"><?= $p['penting'] ? badge('Penting', 'red') . ' ' : '' ?><?= e($p['judul']) ?></a></h2>
  <p class="muted small"><?= tgl_jam($p['created_at']) ?> · <?= e($p['penulis'] ?: 'Pengurus RT') ?></p>
  <p><?= e(excerpt($p['isi'], 280)) ?></p>
  <?php if ($edit): ?><div class="row-actions"><a class="btn btn-sm" href="<?= e(url('pengumuman', ['a' => 'form', 'id' => $p['id']])) ?>">Ubah</a> <?= delete_button(url('pengumuman', ['a' => 'delete', 'id' => $p['id']])) ?></div><?php endif; ?>
</article>
<?php endforeach;
if (!$rows) {
    echo '<div class="card empty"><p>Belum ada pengumuman.</p></div>';
}
echo pager($pg);
layout_end();
