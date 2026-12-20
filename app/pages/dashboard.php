<?php
declare(strict_types=1);

$u = current_user();
$today = date('Y-m-d');
$ym = date('Y-m');

$saldo = (int) val("SELECT COALESCE(SUM(CASE WHEN jenis='Masuk' THEN jumlah ELSE -jumlah END),0) FROM kas");
$pengumuman = all('SELECT * FROM pengumuman ORDER BY penting DESC, created_at DESC LIMIT 4');
$kegiatan = all('SELECT * FROM kegiatan WHERE tanggal >= ? ORDER BY tanggal, waktu LIMIT 5', [$today]);
$hariIni = (int) date('N');
$rondaHariIni = all('SELECT w.nama FROM ronda r JOIN warga w ON w.id = r.warga_id WHERE r.hari = ? AND w.status = \'Aktif\' ORDER BY w.nama', [$hariIni]);

layout_start('Beranda');

echo '<p class="greet">Selamat datang, <strong>' . e($u['nama']) . '</strong> · ' . tgl($today, true) . '</p>';

if (is_pengurus()) {
    $stat = one("SELECT COUNT(*) total, SUM(jenis_kelamin='L') l, SUM(jenis_kelamin='P') p FROM warga WHERE status='Aktif'");
    $jmlKK = (int) val("SELECT COUNT(*) FROM kk WHERE id IN (SELECT kk_id FROM warga WHERE status='Aktif')");
    $masukBln = (int) val("SELECT COALESCE(SUM(jumlah),0) FROM kas WHERE jenis='Masuk' AND substr(tanggal,1,7)=?", [$ym]);
    $keluarBln = (int) val("SELECT COALESCE(SUM(jumlah),0) FROM kas WHERE jenis='Keluar' AND substr(tanggal,1,7)=?", [$ym]);
    $suratPending = (int) val("SELECT COUNT(*) FROM surat WHERE status='Diajukan'");
    $aduanBaru = (int) val("SELECT COUNT(*) FROM pengaduan WHERE status!='Selesai'");
    $tamuAktif = (int) val('SELECT COUNT(*) FROM tamu WHERE tanggal_pulang IS NULL OR tanggal_pulang >= ?', [$today]);

    // Demografi kelompok umur
    $kelompok = ['Balita (0-4)' => [0, 4], 'Anak (5-12)' => [5, 12], 'Remaja (13-17)' => [13, 17], 'Dewasa (18-59)' => [18, 59], 'Lansia (60+)' => [60, 200]];
    $umurCount = array_fill_keys(array_keys($kelompok), 0);
    foreach (all("SELECT tanggal_lahir FROM warga WHERE status='Aktif'") as $r) {
        $um = umur($r['tanggal_lahir']);
        if ($um === null) {
            continue;
        }
        foreach ($kelompok as $k => [$a, $b]) {
            if ($um >= $a && $um <= $b) {
                $umurCount[$k]++;
                break;
            }
        }
    }

    // Arus kas 6 bulan terakhir
    $bulan = [];
    for ($i = 5; $i >= 0; $i--) {
        $p = date('Y-m', strtotime("first day of -$i month"));
        $bulan[$p] = ['m' => 0, 'k' => 0];
    }
    foreach (all("SELECT substr(tanggal,1,7) p, jenis, SUM(jumlah) s FROM kas WHERE substr(tanggal,1,7) >= ? GROUP BY p, jenis", [array_key_first($bulan)]) as $r) {
        if (isset($bulan[$r['p']])) {
            $bulan[$r['p']][$r['jenis'] === 'Masuk' ? 'm' : 'k'] = (int) $r['s'];
        }
    }
    $maxKas = max(1, ...array_values(array_map(fn($b) => max($b['m'], $b['k']), $bulan)));
    $maxUmur = max(1, ...array_values($umurCount));
    ?>
<div class="stats">
  <a class="stat" href="<?= e(url('warga')) ?>"><span>Warga Aktif</span><strong><?= (int) $stat['total'] ?></strong><small>L <?= (int) $stat['l'] ?> · P <?= (int) $stat['p'] ?></small></a>
  <a class="stat" href="<?= e(url('kk')) ?>"><span>Kepala Keluarga</span><strong><?= $jmlKK ?></strong><small>KK berpenghuni</small></a>
  <a class="stat" href="<?= e(url('kas')) ?>"><span>Saldo Kas</span><strong class="<?= $saldo < 0 ? 'neg' : '' ?>"><?= rupiah($saldo) ?></strong><small>Bulan ini +<?= rupiah($masukBln) ?> / −<?= rupiah($keluarBln) ?></small></a>
  <a class="stat <?= $suratPending ? 'attn' : '' ?>" href="<?= e(url('surat', ['status' => 'Diajukan'])) ?>"><span>Surat Menunggu</span><strong><?= $suratPending ?></strong><small>perlu diproses</small></a>
  <a class="stat <?= $aduanBaru ? 'attn' : '' ?>" href="<?= e(url('pengaduan')) ?>"><span>Pengaduan Terbuka</span><strong><?= $aduanBaru ?></strong><small>belum selesai</small></a>
  <a class="stat" href="<?= e(url('tamu')) ?>"><span>Tamu Menginap</span><strong><?= $tamuAktif ?></strong><small>saat ini</small></a>
  <?php if (can('iuran.view') && (pay_enabled() || jumlah_perlu_verifikasi())): ?>
  <a class="stat <?= jumlah_perlu_verifikasi() ? 'attn' : '' ?>" href="<?= e(url('bayar', ['status' => 'Menunggu Verifikasi'])) ?>"><span>Pembayaran Online</span><strong><?= jumlah_perlu_verifikasi() ?></strong><small>bukti perlu diverifikasi</small></a>
  <?php endif; ?>
</div>

<div class="grid g2">
  <div class="card">
    <h2>Arus Kas 6 Bulan</h2>
    <div class="bars">
      <?php foreach ($bulan as $p => $b): [$y, $m] = explode('-', $p); ?>
        <div class="bar-group" title="<?= e(periode_label($p)) ?>: masuk <?= rupiah($b['m']) ?>, keluar <?= rupiah($b['k']) ?>">
          <div class="bar-pair">
            <div class="bar in" style="height:<?= round($b['m'] / $maxKas * 100) ?>%"></div>
            <div class="bar out" style="height:<?= round($b['k'] / $maxKas * 100) ?>%"></div>
          </div>
          <small><?= BULAN_PENDEK[(int) $m] ?></small>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="legend"><span class="lg in"></span>Pemasukan <span class="lg out"></span>Pengeluaran</div>
  </div>
  <div class="card">
    <h2>Komposisi Umur Warga</h2>
    <div class="hbars">
      <?php foreach ($umurCount as $k => $n): ?>
        <div class="hbar"><span><?= e($k) ?></span><div><i style="width:<?= round($n / $maxUmur * 100) ?>%"></i></div><b><?= $n ?></b></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php
} else {
    // ---------------- Dashboard warga ----------------
    $kk = $u['kk_id'] ? one('SELECT * FROM kk WHERE id = ?', [$u['kk_id']]) : null;
    $anggota = $kk ? all("SELECT * FROM warga WHERE kk_id = ? AND status='Aktif' ORDER BY CASE hubungan_keluarga WHEN 'Kepala Keluarga' THEN 0 ELSE 1 END, tanggal_lahir", [$kk['id']]) : [];
    $belum = [];
    if ($kk) {
        foreach (all("SELECT * FROM jenis_iuran WHERE aktif=1 AND periode='Bulanan'") as $j) {
            $paid = (int) val('SELECT COUNT(*) FROM pembayaran_iuran WHERE kk_id=? AND jenis_iuran_id=? AND periode=?', [$kk['id'], $j['id'], $ym]);
            if (!$paid) {
                $belum[] = $j;
            }
        }
    }
    $suratSaya = all('SELECT s.*, w.nama FROM surat s JOIN warga w ON w.id = s.warga_id WHERE s.diajukan_oleh = ? ORDER BY s.id DESC LIMIT 5', [$u['id']]);
    ?>
<div class="stats">
  <a class="stat <?= $belum ? 'attn' : '' ?>" href="<?= e(url('iuran')) ?>"><span>Iuran <?= e(periode_label($ym)) ?></span><strong><?= $belum ? 'Belum Lunas' : 'Lunas' ?></strong><small><?= $belum ? e(implode(', ', array_column($belum, 'nama'))) . (pay_enabled() ? ' · bayar online →' : '') : 'Terima kasih!' ?></small></a>
  <a class="stat" href="<?= e(url('surat', ['a' => 'form'])) ?>"><span>Layanan</span><strong>Ajukan Surat</strong><small>Pengantar RT online</small></a>
  <a class="stat" href="<?= e(url('pengaduan', ['a' => 'form'])) ?>"><span>Aspirasi</span><strong>Buat Pengaduan</strong><small>Sampaikan ke pengurus</small></a>
  <?php if (can('kas.view')): ?><a class="stat" href="<?= e(url('kas')) ?>"><span>Saldo Kas RT</span><strong><?= rupiah($saldo) ?></strong><small>Transparansi keuangan</small></a><?php endif; ?>
</div>
<div class="grid g2">
  <div class="card">
    <h2>Keluarga Saya</h2>
    <?php if ($kk): ?>
      <p class="muted">No. KK <?= e($kk['no_kk']) ?> · <?= e($kk['alamat']) ?></p>
      <table class="table compact"><tbody>
      <?php foreach ($anggota as $a): ?><tr><td><?= e($a['nama']) ?></td><td><?= e($a['hubungan_keluarga']) ?></td><td><?= umur($a['tanggal_lahir']) ?> th</td></tr><?php endforeach; ?>
      </tbody></table>
    <?php else: ?><p class="muted">Akun Anda belum terhubung dengan data Kartu Keluarga. Hubungi pengurus RT.</p><?php endif; ?>
  </div>
  <div class="card">
    <h2>Pengajuan Surat Saya</h2>
    <?php if ($suratSaya): ?>
      <table class="table compact"><tbody>
      <?php foreach ($suratSaya as $s): ?><tr><td><a href="<?= e(url('surat', ['a' => 'detail', 'id' => $s['id']])) ?>"><?= e($s['jenis_surat']) ?></a><br><small class="muted"><?= e($s['nama']) ?> · <?= tgl($s['tanggal_pengajuan']) ?></small></td><td class="right"><?= badge($s['status']) ?></td></tr><?php endforeach; ?>
      </tbody></table>
    <?php else: ?><p class="muted">Belum ada pengajuan.</p><?php endif; ?>
  </div>
</div>
<?php
}
?>
<div class="grid g3">
  <div class="card">
    <h2>Pengumuman</h2>
    <?php foreach ($pengumuman as $p): ?>
      <article class="news">
        <h3><a href="<?= e(url('pengumuman', ['a' => 'detail', 'id' => $p['id']])) ?>"><?= $p['penting'] ? badge('Penting', 'red') . ' ' : '' ?><?= e($p['judul']) ?></a></h3>
        <p><?= e(excerpt($p['isi'], 110)) ?></p><small class="muted"><?= tgl($p['created_at']) ?></small>
      </article>
    <?php endforeach; ?>
    <?php if (!$pengumuman): ?><p class="muted">Belum ada pengumuman.</p><?php endif; ?>
  </div>
  <div class="card">
    <h2>Agenda Mendatang</h2>
    <?php foreach ($kegiatan as $k): $ts = strtotime($k['tanggal']); ?>
      <div class="agenda"><div class="date"><b><?= date('j', $ts) ?></b><small><?= BULAN_PENDEK[(int) date('n', $ts)] ?></small></div>
        <div><strong><?= e($k['judul']) ?></strong><br><small class="muted"><?= e(HARI[(int) date('N', $ts)]) ?><?= $k['waktu'] ? ', ' . e($k['waktu']) : '' ?><?= $k['lokasi'] ? ' · ' . e($k['lokasi']) : '' ?></small></div></div>
    <?php endforeach; ?>
    <?php if (!$kegiatan): ?><p class="muted">Tidak ada agenda terdekat.</p><?php endif; ?>
  </div>
  <div class="card">
    <h2>Ronda Malam Ini</h2>
    <p class="muted"><?= e(HARI[$hariIni]) ?></p>
    <?php if ($rondaHariIni): ?>
      <ul class="plain"><?php foreach ($rondaHariIni as $r): ?><li><?= e($r['nama']) ?></li><?php endforeach; ?></ul>
    <?php else: ?><p class="muted">Belum ada petugas terjadwal.</p><?php endif; ?>
    <a class="btn btn-sm" href="<?= e(url('ronda')) ?>">Lihat jadwal lengkap</a>
  </div>
</div>
<?php
layout_end();
