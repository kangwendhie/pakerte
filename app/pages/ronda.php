<?php
declare(strict_types=1);

$u = current_user();

if ($action === 'save' && is_post()) {
    require_perm('ronda.edit');
    verify_csrf();
    $valid = array_map('intval', array_column(all("SELECT id FROM warga WHERE status='Aktif'"), 'id'));
    db()->beginTransaction();
    q('DELETE FROM ronda');
    foreach (HARI as $h => $nama) {
        foreach ((array) ($_POST['hari'][$h] ?? []) as $wid) {
            if (in_array((int) $wid, $valid, true)) {
                q('INSERT OR IGNORE INTO ronda (hari, warga_id) VALUES (?, ?)', [$h, (int) $wid]);
            }
        }
    }
    db()->commit();
    log_activity('ronda.simpan', 'Memperbarui jadwal ronda');
    flash('success', 'Jadwal ronda disimpan.');
    redirect(url('ronda'));
}

$jadwal = [];
foreach (all("SELECT r.hari, w.id, w.nama, w.telepon, k.alamat FROM ronda r JOIN warga w ON w.id = r.warga_id JOIN kk k ON k.id = w.kk_id WHERE w.status='Aktif' ORDER BY w.nama") as $r) {
    $jadwal[$r['hari']][] = $r;
}

if ($action === 'edit') {
    require_perm('ronda.edit');
    $kandidat = all("SELECT w.id, w.nama, k.alamat FROM warga w JOIN kk k ON k.id = w.kk_id WHERE w.status='Aktif' AND w.jenis_kelamin='L' AND (w.tanggal_lahir IS NULL OR w.tanggal_lahir <= date('now','-17 years')) ORDER BY w.nama");
    layout_start('Atur Jadwal Ronda');
    ?>
<form method="post" action="<?= e(url('ronda', ['a' => 'save'])) ?>" class="form">
  <?= csrf_field() ?>
  <p class="muted">Pilih petugas untuk setiap malam. Daftar berisi warga laki-laki aktif berusia 17 tahun ke atas. Tahan Ctrl/⌘ untuk memilih lebih dari satu.</p>
  <div class="ronda-grid">
  <?php foreach (HARI as $h => $nama): $sel = array_column($jadwal[$h] ?? [], 'id'); ?>
    <div class="card"><h3><?= e($nama) ?></h3>
      <select name="hari[<?= $h ?>][]" multiple size="10" class="multi">
        <?php foreach ($kandidat as $k): ?><option value="<?= $k['id'] ?>" <?= in_array($k['id'], $sel) ? 'selected' : '' ?>><?= e($k['nama']) ?></option><?php endforeach; ?>
      </select>
    </div>
  <?php endforeach; ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Simpan Jadwal</button> <a class="btn" href="<?= e(url('ronda')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

$hariIni = (int) date('N');
$myHari = [];
if ($u['warga_id']) {
    $myHari = array_map('intval', array_column(all('SELECT hari FROM ronda WHERE warga_id = ?', [$u['warga_id']]), 'hari'));
}
$actions = '<a class="btn" href="' . e(url('ronda', ['a' => 'cetak'])) . '" target="_blank">Cetak</a>';
if (can('ronda.edit')) {
    $actions .= ' <a class="btn btn-primary" href="' . e(url('ronda', ['a' => 'edit'])) . '">Atur Jadwal</a>';
}

if ($action === 'cetak') {
    print_page_start('Jadwal Ronda');
    echo print_header() . '<h2 class="center">JADWAL RONDA MALAM</h2><table class="tbl"><thead><tr>';
    foreach (HARI as $nama) {
        echo '<th>' . e($nama) . '</th>';
    }
    echo '</tr></thead><tbody><tr>';
    foreach (HARI as $h => $nama) {
        echo '<td style="vertical-align:top">' . implode('<br>', array_map(fn($r) => e($r['nama']), $jadwal[$h] ?? [])) . '</td>';
    }
    echo '</tr></tbody></table><p>Petugas ronda dimohon hadir di pos kamling pukul 22.00 – 04.00.</p>';
    print_page_end();
    exit;
}

layout_start('Jadwal Ronda', $actions);
if ($myHari) {
    echo '<div class="alert alert-info">Jadwal ronda Anda: <strong>' . e(implode(', ', array_map(fn($h) => HARI[$h], $myHari))) . '</strong>' . (in_array($hariIni, $myHari, true) ? ' — <strong>malam ini giliran Anda!</strong>' : '') . '</div>';
}
?>
<div class="ronda-grid">
<?php foreach (HARI as $h => $nama): ?>
  <div class="card <?= $h === $hariIni ? 'today' : '' ?>">
    <h3><?= e($nama) ?><?= $h === $hariIni ? ' <small>(malam ini)</small>' : '' ?></h3>
    <?php if (!empty($jadwal[$h])): ?>
      <ul class="plain"><?php foreach ($jadwal[$h] as $r): ?><li><?= e($r['nama']) ?><?php if (is_pengurus() && $r['telepon']): ?> <small class="muted"><?= e($r['telepon']) ?></small><?php endif; ?></li><?php endforeach; ?></ul>
    <?php else: ?><p class="muted">Belum ada petugas.</p><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<?php
layout_end();
