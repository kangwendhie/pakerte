<?php
declare(strict_types=1);

require_perm('kas.view');
$id = qint('id');

if ($action === 'save' && is_post()) {
    require_perm('kas.edit');
    verify_csrf();
    if ($id && val('SELECT COUNT(*) FROM pembayaran_iuran WHERE kas_id = ?', [$id])) {
        flash('error', 'Transaksi dari pembayaran iuran hanya dapat diubah melalui menu Iuran.');
        redirect(url('kas'));
    }
    $data = [
        'tanggal'  => input('tanggal'),
        'jenis'    => input('jenis') === 'Keluar' ? 'Keluar' : 'Masuk',
        'kategori' => input('kategori'),
        'uraian'   => input('uraian'),
        'jumlah'   => money_input('jumlah'),
    ];
    if (!valid_date($data['tanggal']) || $data['uraian'] === '' || $data['kategori'] === '' || $data['jumlah'] <= 0) {
        keep_old();
        flash('error', 'Lengkapi tanggal, kategori, uraian, dan jumlah (> 0).');
        redirect(url('kas', ['a' => 'form', 'id' => $id]));
    }
    if ($id) {
        update('kas', $data, $id);
    } else {
        $data['user_id'] = current_user()['id'];
        $data['created_at'] = now();
        $id = insert('kas', $data);
    }
    log_activity('kas.simpan', "{$data['jenis']} " . rupiah($data['jumlah']) . " — {$data['uraian']}");
    flash('success', 'Transaksi kas disimpan.');
    redirect(url('kas', ['bulan' => substr($data['tanggal'], 0, 7)]));
}

if ($action === 'delete' && is_post()) {
    require_perm('kas.edit');
    verify_csrf();
    if (val('SELECT COUNT(*) FROM pembayaran_iuran WHERE kas_id = ?', [$id])) {
        flash('error', 'Transaksi ini berasal dari pembayaran iuran. Batalkan melalui menu Iuran.');
        redirect(url('kas'));
    }
    $k = one('SELECT * FROM kas WHERE id = ?', [$id]) ?? not_found();
    q('DELETE FROM kas WHERE id = ?', [$id]);
    log_activity('kas.hapus', "{$k['jenis']} " . rupiah($k['jumlah']) . " — {$k['uraian']}");
    flash('success', 'Transaksi dihapus.');
    redirect(url('kas', ['bulan' => substr($k['tanggal'], 0, 7)]));
}

if ($action === 'form') {
    require_perm('kas.edit');
    $k = $id ? one('SELECT * FROM kas WHERE id = ?', [$id]) : ['jenis' => query('jenis', 'Masuk') === 'Keluar' ? 'Keluar' : 'Masuk', 'tanggal' => date('Y-m-d')];
    if (!$k) {
        not_found();
    }
    $jenis = old('jenis', $k['jenis']);
    layout_start($id ? 'Ubah Transaksi Kas' : 'Tambah Transaksi Kas');
    ?>
<form method="post" action="<?= e(url('kas', ['a' => 'save', 'id' => $id])) ?>" class="card form narrow">
  <?= csrf_field() ?>
  <div class="seg">
    <label><input type="radio" name="jenis" value="Masuk" <?= $jenis === 'Masuk' ? 'checked' : '' ?> data-kategori-switch> Pemasukan</label>
    <label><input type="radio" name="jenis" value="Keluar" <?= $jenis === 'Keluar' ? 'checked' : '' ?> data-kategori-switch> Pengeluaran</label>
  </div>
  <label>Tanggal <input type="date" name="tanggal" required value="<?= e(old('tanggal', $k['tanggal'])) ?>"></label>
  <label>Kategori <input name="kategori" required list="kategori-list" value="<?= e(old('kategori', $k['kategori'] ?? '')) ?>"></label>
  <datalist id="kategori-list" data-masuk="<?= e(json_encode(KATEGORI_KAS_MASUK)) ?>" data-keluar="<?= e(json_encode(KATEGORI_KAS_KELUAR)) ?>">
    <?php foreach ($jenis === 'Keluar' ? KATEGORI_KAS_KELUAR : KATEGORI_KAS_MASUK as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?>
  </datalist>
  <label>Uraian <input name="uraian" required value="<?= e(old('uraian', $k['uraian'] ?? '')) ?>" placeholder="mis. Beli kantong sampah"></label>
  <label>Jumlah (Rp) <input name="jumlah" required inputmode="numeric" data-money value="<?= e(old('jumlah', $k['jumlah'] ?? '')) ?>"></label>
  <div class="form-actions"><button class="btn btn-primary">Simpan</button> <a class="btn" href="<?= e(url('kas')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

// ----- filter periode -----
$bulan = query('bulan', date('Y-m'));  // 'YYYY-MM' atau 'YYYY' (setahun)
if (!preg_match('/^\d{4}(-\d{2})?$/', $bulan)) {
    $bulan = date('Y-m');
}
$isTahun = strlen($bulan) === 4;
$len = $isTahun ? 4 : 7;
$labelPeriode = $isTahun ? "Tahun $bulan" : periode_label($bulan);
$awal = $isTahun ? "$bulan-01-01" : "$bulan-01";

$saldoAwal = (int) val("SELECT COALESCE(SUM(CASE WHEN jenis='Masuk' THEN jumlah ELSE -jumlah END),0) FROM kas WHERE tanggal < ?", [$awal]);
$rows = all("SELECT k.*, u.nama AS petugas, (SELECT COUNT(*) FROM pembayaran_iuran p WHERE p.kas_id = k.id) AS dari_iuran FROM kas k LEFT JOIN users u ON u.id = k.user_id WHERE substr(k.tanggal,1,$len) = ? ORDER BY k.tanggal, k.id", [$bulan]);
$masuk = array_sum(array_map(fn($r) => $r['jenis'] === 'Masuk' ? (int) $r['jumlah'] : 0, $rows));
$keluar = array_sum(array_map(fn($r) => $r['jenis'] === 'Keluar' ? (int) $r['jumlah'] : 0, $rows));
$saldoAkhir = $saldoAwal + $masuk - $keluar;

if ($action === 'export') {
    $saldo = $saldoAwal;
    $out = [['', 'Saldo awal', '', '', '', '', $saldoAwal]];
    foreach ($rows as $r) {
        $saldo += $r['jenis'] === 'Masuk' ? $r['jumlah'] : -$r['jumlah'];
        $out[] = [$r['tanggal'], $r['uraian'], $r['kategori'], $r['jenis'] === 'Masuk' ? $r['jumlah'] : '', $r['jenis'] === 'Keluar' ? $r['jumlah'] : '', $r['petugas'], $saldo];
    }
    csv_download("kas-rt-$bulan.csv", ['Tanggal', 'Uraian', 'Kategori', 'Masuk', 'Keluar', 'Petugas', 'Saldo'], $out);
}

if ($action === 'cetak') {
    $perKategori = [];
    foreach ($rows as $r) {
        $perKategori[$r['jenis']][$r['kategori']] = ($perKategori[$r['jenis']][$r['kategori']] ?? 0) + (int) $r['jumlah'];
    }
    print_page_start('Laporan Kas ' . $labelPeriode);
    echo print_header();
    echo '<h2 class="center">LAPORAN KEUANGAN KAS RT</h2><p class="center">Periode ' . e($labelPeriode) . '</p>';
    echo '<table class="tbl"><thead><tr><th>Tanggal</th><th>Uraian</th><th>Kategori</th><th>Masuk</th><th>Keluar</th><th>Saldo</th></tr></thead><tbody>';
    echo '<tr><td></td><td colspan="4"><em>Saldo awal</em></td><td class="r">' . rupiah($saldoAwal) . '</td></tr>';
    $saldo = $saldoAwal;
    foreach ($rows as $r) {
        $saldo += $r['jenis'] === 'Masuk' ? $r['jumlah'] : -$r['jumlah'];
        echo '<tr><td class="nowrap">' . e(date('d/m/Y', strtotime($r['tanggal']))) . '</td><td>' . e($r['uraian']) . '</td><td>' . e($r['kategori']) . '</td><td class="r">'
            . ($r['jenis'] === 'Masuk' ? rupiah($r['jumlah']) : '') . '</td><td class="r">' . ($r['jenis'] === 'Keluar' ? rupiah($r['jumlah']) : '') . '</td><td class="r">' . rupiah($saldo) . '</td></tr>';
    }
    echo '<tr><th colspan="3">JUMLAH</th><th class="r">' . rupiah($masuk) . '</th><th class="r">' . rupiah($keluar) . '</th><th class="r">' . rupiah($saldoAkhir) . '</th></tr></tbody></table>';
    echo '<h3>Ringkasan per Kategori</h3><table class="tbl half"><tbody>';
    foreach (['Masuk' => 'Pemasukan', 'Keluar' => 'Pengeluaran'] as $j => $lbl) {
        foreach ($perKategori[$j] ?? [] as $kat => $sum) {
            echo '<tr><td>' . $lbl . ' — ' . e($kat) . '</td><td class="r">' . rupiah($sum) . '</td></tr>';
        }
    }
    echo '</tbody></table>';
    echo '<div class="sign two"><div>Mengetahui,<br>Ketua ' . e(rt_label()) . '<br><br><br><br><strong>' . e(setting('nama_ketua', '..................')) . '</strong></div>'
        . '<div>' . e(setting('kelurahan')) . ', ' . tgl(date('Y-m-d')) . '<br>Bendahara<br><br><br><br><strong>' . e(setting('nama_bendahara', '..................')) . '</strong></div></div>';
    print_page_end();
    exit;
}

$periodeOpts = [];
for ($i = 0; $i < 24; $i++) {
    $p = date('Y-m', strtotime("first day of -$i month"));
    $periodeOpts[$p] = periode_label($p);
}
for ($y = (int) date('Y'); $y >= (int) date('Y') - 3; $y--) {
    $periodeOpts[(string) $y] = "Setahun $y";
}
if (!isset($periodeOpts[$bulan])) {
    $periodeOpts[$bulan] = $labelPeriode;
}

$actions = '<a class="btn" target="_blank" href="' . e(url('kas', ['a' => 'cetak', 'bulan' => $bulan])) . '">Cetak Laporan</a> <a class="btn" href="' . e(url('kas', ['a' => 'export', 'bulan' => $bulan])) . '">Ekspor CSV</a>';
if (can('kas.edit')) {
    $actions .= ' <a class="btn btn-primary" href="' . e(url('kas', ['a' => 'form', 'jenis' => 'Masuk'])) . '">+ Pemasukan</a> <a class="btn btn-danger" href="' . e(url('kas', ['a' => 'form', 'jenis' => 'Keluar'])) . '">+ Pengeluaran</a>';
}
layout_start('Kas RT', $actions);
?>
<form class="filters" method="get"><input type="hidden" name="p" value="kas">
  <select name="bulan" onchange="this.form.submit()"><?= options($periodeOpts, $bulan, true) ?></select>
</form>
<div class="stats">
  <div class="stat"><span>Saldo Awal</span><strong><?= rupiah($saldoAwal) ?></strong><small><?= e($labelPeriode) ?></small></div>
  <div class="stat"><span>Pemasukan</span><strong class="pos"><?= rupiah($masuk) ?></strong><small><?= count(array_filter($rows, fn($r) => $r['jenis'] === 'Masuk')) ?> transaksi</small></div>
  <div class="stat"><span>Pengeluaran</span><strong class="neg"><?= rupiah($keluar) ?></strong><small><?= count(array_filter($rows, fn($r) => $r['jenis'] === 'Keluar')) ?> transaksi</small></div>
  <div class="stat"><span>Saldo Akhir</span><strong><?= rupiah($saldoAkhir) ?></strong><small>per akhir periode</small></div>
</div>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Tanggal</th><th>Uraian</th><th>Kategori</th><th class="right">Masuk</th><th class="right">Keluar</th><th class="right">Saldo</th><?php if (can('kas.edit')): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
      <tr class="muted"><td></td><td colspan="4"><em>Saldo awal</em></td><td class="right"><?= rupiah($saldoAwal) ?></td><?php if (can('kas.edit')): ?><td></td><?php endif; ?></tr>
      <?php $saldo = $saldoAwal; foreach ($rows as $r): $saldo += $r['jenis'] === 'Masuk' ? $r['jumlah'] : -$r['jumlah']; ?>
        <tr>
          <td class="nowrap"><?= tgl($r['tanggal']) ?></td>
          <td><?= e($r['uraian']) ?><?php if ($r['petugas'] && is_pengurus()): ?><br><small class="muted">oleh <?= e($r['petugas']) ?></small><?php endif; ?></td>
          <td><?= e($r['kategori']) ?></td>
          <td class="right pos"><?= $r['jenis'] === 'Masuk' ? rupiah($r['jumlah']) : '' ?></td>
          <td class="right neg"><?= $r['jenis'] === 'Keluar' ? rupiah($r['jumlah']) : '' ?></td>
          <td class="right nowrap"><?= rupiah($saldo) ?></td>
          <?php if (can('kas.edit')): ?><td class="right nowrap">
            <?php if (!$r['dari_iuran']): ?><a class="btn btn-sm" href="<?= e(url('kas', ['a' => 'form', 'id' => $r['id']])) ?>">Ubah</a> <?= delete_button(url('kas', ['a' => 'delete', 'id' => $r['id']])) ?>
            <?php else: ?><small class="muted" title="Kelola melalui menu Iuran">dari iuran</small><?php endif; ?>
          </td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="muted center">Belum ada transaksi pada periode ini.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php
layout_end();
