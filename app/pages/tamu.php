<?php
declare(strict_types=1);

$u = current_user();
$id = qint('id');
$kelola = can('tamu.manage');

function load_tamu(int $id, array $u, bool $kelola): array
{
    $t = one('SELECT * FROM tamu WHERE id = ?', [$id]);
    if (!$t || (!$kelola && (int) $t['user_id'] !== (int) $u['id'])) {
        not_found();
    }
    return $t;
}

if ($action === 'save' && is_post()) {
    verify_csrf();
    if ($id) {
        load_tamu($id, $u, $kelola);
    }
    $kkId = $kelola ? (int) ($_POST['kk_id'] ?? 0) : (int) ($u['kk_id'] ?? 0);
    $data = [
        'nama' => input('nama'), 'nik' => preg_replace('/\D/', '', input('nik')), 'alamat_asal' => input('alamat_asal'),
        'telepon' => input('telepon'), 'kk_id' => $kkId ?: null, 'keperluan' => input('keperluan'),
        'tanggal_datang' => input('tanggal_datang'), 'tanggal_pulang' => nullable(input('tanggal_pulang')),
    ];
    if ($data['nama'] === '' || !valid_date($data['tanggal_datang']) || ($data['tanggal_pulang'] && (!valid_date($data['tanggal_pulang']) || $data['tanggal_pulang'] < $data['tanggal_datang']))) {
        keep_old();
        flash('error', 'Nama tamu dan tanggal kedatangan wajib diisi; tanggal pulang tidak boleh sebelum tanggal datang.');
        redirect(url('tamu', ['a' => 'form', 'id' => $id]));
    }
    if ($id) {
        update('tamu', $data, $id);
    } else {
        $id = insert('tamu', $data + ['user_id' => $u['id'], 'created_at' => now()]);
    }
    log_activity('tamu.lapor', $data['nama']);
    flash('success', 'Laporan tamu disimpan. Terima kasih telah melapor.');
    redirect(url('tamu'));
}

if ($action === 'pulang' && is_post()) {
    verify_csrf();
    load_tamu($id, $u, $kelola);
    q('UPDATE tamu SET tanggal_pulang = ? WHERE id = ?', [date('Y-m-d'), $id]);
    flash('success', 'Tamu ditandai sudah pulang.');
    redirect(url('tamu'));
}

if ($action === 'delete' && is_post()) {
    verify_csrf();
    load_tamu($id, $u, $kelola);
    q('DELETE FROM tamu WHERE id = ?', [$id]);
    flash('success', 'Data tamu dihapus.');
    redirect(url('tamu'));
}

if ($action === 'form') {
    $t = $id ? load_tamu($id, $u, $kelola) : ['tanggal_datang' => date('Y-m-d')];
    $v = fn($k) => e(old($k, $t[$k] ?? ''));
    layout_start($id ? 'Ubah Data Tamu' : 'Lapor Tamu Menginap');
    ?>
<form method="post" action="<?= e(url('tamu', ['a' => 'save', 'id' => $id])) ?>" class="card form">
  <?= csrf_field() ?>
  <p class="muted">Sesuai ketentuan, tamu yang menginap lebih dari 1×24 jam wajib dilaporkan kepada pengurus RT.</p>
  <div class="grid g2">
    <label>Nama Tamu <span class="req">*</span><input name="nama" required value="<?= $v('nama') ?>"></label>
    <label>NIK <input name="nik" inputmode="numeric" maxlength="16" value="<?= $v('nik') ?>"></label>
    <label>Alamat Asal <input name="alamat_asal" value="<?= $v('alamat_asal') ?>"></label>
    <label>Telepon <input name="telepon" value="<?= $v('telepon') ?>"></label>
    <?php if ($kelola): ?>
      <?php $kk = all("SELECT k.id, COALESCE((SELECT nama FROM warga w WHERE w.kk_id = k.id AND w.hubungan_keluarga='Kepala Keluarga' LIMIT 1), k.no_kk) || ' — ' || k.alamat AS label FROM kk k ORDER BY k.alamat"); ?>
      <label>Menginap di Rumah <select name="kk_id"><option value="">—</option><?= options(array_column($kk, 'label', 'id'), old('kk_id', $t['kk_id'] ?? ''), true) ?></select></label>
    <?php endif; ?>
    <label>Keperluan <input name="keperluan" value="<?= $v('keperluan') ?>" placeholder="mis. Berkunjung keluarga"></label>
    <label>Tanggal Datang <span class="req">*</span><input type="date" name="tanggal_datang" required value="<?= $v('tanggal_datang') ?>"></label>
    <label>Rencana Pulang <input type="date" name="tanggal_pulang" value="<?= $v('tanggal_pulang') ?>"></label>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Simpan</button> <a class="btn" href="<?= e(url('tamu')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

$today = date('Y-m-d');
$where = $kelola ? '1=1' : 't.user_id = :uid';
$params = $kelola ? [] : ['uid' => $u['id']];
$pg = paginate((int) val("SELECT COUNT(*) FROM tamu t WHERE $where", $params), 20);
$rows = all("SELECT t.*, k.alamat, (SELECT nama FROM warga w WHERE w.kk_id = t.kk_id AND w.hubungan_keluarga='Kepala Keluarga' LIMIT 1) AS tuan_rumah
             FROM tamu t LEFT JOIN kk k ON k.id = t.kk_id WHERE $where ORDER BY (t.tanggal_pulang IS NULL OR t.tanggal_pulang >= '$today') DESC, t.tanggal_datang DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);

layout_start('Tamu / Pendatang', '<a class="btn btn-primary" href="' . e(url('tamu', ['a' => 'form'])) . '">+ Lapor Tamu</a>');
?>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Nama Tamu</th><th>Asal</th><th>Tuan Rumah</th><th>Keperluan</th><th>Datang</th><th>Pulang</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $aktif = !$r['tanggal_pulang'] || $r['tanggal_pulang'] >= $today; ?>
      <tr>
        <td><?= e($r['nama']) ?><?php if ($kelola && $r['nik']): ?><br><small class="muted"><?= e($r['nik']) ?></small><?php endif; ?></td>
        <td><?= e($r['alamat_asal']) ?></td><td><?= e($r['tuan_rumah'] ?: ($r['alamat'] ?: '-')) ?></td><td><?= e($r['keperluan']) ?></td>
        <td class="nowrap"><?= tgl($r['tanggal_datang']) ?></td><td class="nowrap"><?= tgl($r['tanggal_pulang']) ?></td>
        <td><?= $aktif ? badge('Menginap') : badge('Pulang', 'gray') ?></td>
        <td class="right nowrap">
          <?php if ($aktif): ?><?= post_button(url('tamu', ['a' => 'pulang', 'id' => $r['id']]), 'Sudah Pulang') ?><?php endif; ?>
          <a class="btn btn-sm" href="<?= e(url('tamu', ['a' => 'form', 'id' => $r['id']])) ?>">Ubah</a>
          <?= delete_button(url('tamu', ['a' => 'delete', 'id' => $r['id']])) ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted center">Belum ada laporan tamu.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= pager($pg) ?>
</div>
<?php
layout_end();
