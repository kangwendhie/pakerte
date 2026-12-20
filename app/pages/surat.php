<?php
declare(strict_types=1);

$u = current_user();
$id = qint('id');
$proses = can('surat.process');

function nomor_surat_baru(): string
{
    $thn = date('Y');
    $urut = 1 + (int) val("SELECT COUNT(*) FROM surat WHERE nomor IS NOT NULL AND substr(tanggal_proses,1,4) = ?", [$thn]);
    return strtr(setting('format_nomor_surat', '{no}/RT{rt}/RW{rw}/{bln}/{thn}'), [
        '{no}' => str_pad((string) $urut, 3, '0', STR_PAD_LEFT),
        '{rt}' => setting('rt'), '{rw}' => setting('rw'),
        '{bln}' => romawi((int) date('n')), '{thn}' => $thn,
    ]);
}

/** Warga yang boleh dipilih pemohon: pengurus semua warga aktif, warga hanya anggota KK-nya. */
function warga_pilihan(array $u, bool $proses): array
{
    if ($proses) {
        return all("SELECT id, nama || ' — ' || nik AS label FROM warga WHERE status='Aktif' ORDER BY nama");
    }
    return all("SELECT id, nama AS label FROM warga WHERE kk_id = ? AND status='Aktif' ORDER BY nama", [(int) ($u['kk_id'] ?? 0)]);
}

function load_surat(int $id, array $u, bool $proses): array
{
    $s = one('SELECT s.*, w.nama, w.nik, w.jenis_kelamin, w.tempat_lahir, w.tanggal_lahir, w.agama, w.pekerjaan, w.status_kawin, w.kk_id, k.no_kk, k.alamat,
                pu.nama AS pemohon_akun, pr.nama AS pemroses
              FROM surat s JOIN warga w ON w.id = s.warga_id JOIN kk k ON k.id = w.kk_id
              LEFT JOIN users pu ON pu.id = s.diajukan_oleh LEFT JOIN users pr ON pr.id = s.diproses_oleh WHERE s.id = ?', [$id]);
    if (!$s || (!$proses && (int) $s['diajukan_oleh'] !== (int) $u['id'] && (int) $s['kk_id'] !== (int) ($u['kk_id'] ?? -1))) {
        not_found();
    }
    return $s;
}

if ($action === 'save' && is_post()) {
    verify_csrf();
    $wargaId = (int) ($_POST['warga_id'] ?? 0);
    $allowed = array_column(warga_pilihan($u, $proses), 'id');
    $data = [
        'warga_id' => $wargaId, 'jenis_surat' => input('jenis_surat'), 'keperluan' => input('keperluan'),
        'keterangan' => input('keterangan'), 'status' => 'Diajukan', 'diajukan_oleh' => $u['id'], 'tanggal_pengajuan' => now(),
    ];
    if (!in_array($wargaId, array_map('intval', $allowed), true) || !in_array($data['jenis_surat'], JENIS_SURAT, true) || $data['keperluan'] === '') {
        keep_old();
        flash('error', 'Lengkapi pemohon, jenis surat, dan keperluan.');
        redirect(url('surat', ['a' => 'form']));
    }
    if ($proses && !empty($_POST['langsung'])) {
        $data += ['status' => 'Disetujui', 'nomor' => nomor_surat_baru(), 'diproses_oleh' => $u['id'], 'tanggal_proses' => now()];
        $data['status'] = 'Disetujui';
    }
    $id = insert('surat', $data);
    log_activity('surat.ajukan', $data['jenis_surat']);
    flash('success', $data['status'] === 'Disetujui' ? 'Surat dibuat dengan nomor ' . $data['nomor'] . '.' : 'Pengajuan surat terkirim. Anda akan melihat statusnya di halaman ini.');
    redirect(url('surat', ['a' => 'detail', 'id' => $id]));
}

if ($action === 'proses' && is_post()) {
    require_perm('surat.process');
    verify_csrf();
    $s = load_surat($id, $u, true);
    if ($s['status'] !== 'Diajukan') {
        flash('error', 'Surat sudah diproses.');
        redirect(url('surat', ['a' => 'detail', 'id' => $id]));
    }
    $setuju = input('keputusan') === 'setuju';
    q('UPDATE surat SET status = ?, nomor = ?, catatan_rt = ?, diproses_oleh = ?, tanggal_proses = ? WHERE id = ?', [
        $setuju ? 'Disetujui' : 'Ditolak', $setuju ? nomor_surat_baru() : null, input('catatan_rt'), $u['id'], now(), $id,
    ]);
    log_activity('surat.' . ($setuju ? 'setuju' : 'tolak'), $s['jenis_surat'] . ' — ' . $s['nama']);
    flash('success', $setuju ? 'Surat disetujui dan siap dicetak.' : 'Pengajuan surat ditolak.');
    redirect(url('surat', ['a' => 'detail', 'id' => $id]));
}

if ($action === 'delete' && is_post()) {
    verify_csrf();
    $s = load_surat($id, $u, $proses);
    if (!$proses && $s['status'] !== 'Diajukan') {
        flash('error', 'Surat yang sudah diproses tidak dapat dibatalkan.');
        redirect(url('surat', ['a' => 'detail', 'id' => $id]));
    }
    q('DELETE FROM surat WHERE id = ?', [$id]);
    log_activity('surat.hapus', $s['jenis_surat'] . ' — ' . $s['nama']);
    flash('success', 'Surat dihapus.');
    redirect(url('surat'));
}

if ($action === 'cetak') {
    $s = load_surat($id, $u, $proses);
    if ($s['status'] !== 'Disetujui') {
        flash('error', 'Hanya surat yang disetujui yang dapat dicetak.');
        redirect(url('surat', ['a' => 'detail', 'id' => $id]));
    }
    print_page_start($s['jenis_surat'] . ' ' . $s['nama']);
    echo print_header();
    ?>
<h2 class="center u"><?= e(strtoupper($s['jenis_surat'])) ?></h2>
<p class="center">Nomor: <?= e($s['nomor']) ?></p>
<p>Yang bertanda tangan di bawah ini, Ketua Rukun Tetangga <?= e(setting('rt')) ?> Rukun Warga <?= e(setting('rw')) ?><?= setting('kelurahan') ? ' Kelurahan ' . e(setting('kelurahan')) : '' ?><?= setting('kecamatan') ? ' Kecamatan ' . e(setting('kecamatan')) : '' ?><?= setting('kota') ? ' ' . e(setting('kota')) : '' ?>, dengan ini menerangkan bahwa:</p>
<table class="biodata">
  <tr><td>Nama</td><td>:</td><td><strong><?= e(strtoupper($s['nama'])) ?></strong></td></tr>
  <tr><td>NIK</td><td>:</td><td><?= e($s['nik']) ?></td></tr>
  <tr><td>No. KK</td><td>:</td><td><?= e($s['no_kk']) ?></td></tr>
  <tr><td>Tempat, Tgl. Lahir</td><td>:</td><td><?= e($s['tempat_lahir']) ?>, <?= tgl($s['tanggal_lahir']) ?></td></tr>
  <tr><td>Jenis Kelamin</td><td>:</td><td><?= $s['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></td></tr>
  <tr><td>Agama</td><td>:</td><td><?= e($s['agama']) ?></td></tr>
  <tr><td>Status Perkawinan</td><td>:</td><td><?= e($s['status_kawin']) ?></td></tr>
  <tr><td>Pekerjaan</td><td>:</td><td><?= e($s['pekerjaan']) ?></td></tr>
  <tr><td>Alamat</td><td>:</td><td><?= e($s['alamat']) ?>, <?= e(rt_label()) ?></td></tr>
</table>
<p>Orang tersebut di atas adalah benar warga kami yang berdomisili di alamat tersebut. Surat ini diberikan untuk keperluan:</p>
<p class="keperluan"><strong><?= e($s['keperluan']) ?></strong></p>
<?php if ($s['keterangan']): ?><p>Keterangan: <?= nl2p($s['keterangan']) ?></p><?php endif; ?>
<p>Demikian surat ini dibuat untuk dapat dipergunakan sebagaimana mestinya.</p>
<div class="sign two">
  <div>Mengetahui,<br>Ketua RW <?= e(setting('rw')) ?><br><br><br><br><strong><?= e(setting('nama_ketua_rw', '..................')) ?></strong></div>
  <div><?= e(setting('kelurahan')) ?>, <?= tgl($s['tanggal_proses']) ?><br>Ketua RT <?= e(setting('rt')) ?><br><br><br><br><strong><?= e(setting('nama_ketua', '..................')) ?></strong></div>
</div>
<?php
    print_page_end();
    exit;
}

if ($action === 'form') {
    $wargaList = warga_pilihan($u, $proses);
    layout_start('Ajukan Surat Pengantar');
    if (!$wargaList) {
        echo '<div class="card empty"><p>Akun Anda belum terhubung dengan data Kartu Keluarga, sehingga belum dapat mengajukan surat. Hubungi pengurus RT.</p></div>';
        layout_end();
        exit;
    }
    ?>
<form method="post" action="<?= e(url('surat', ['a' => 'save'])) ?>" class="card form narrow">
  <?= csrf_field() ?>
  <label>Pemohon <span class="req">*</span><select name="warga_id" required><?php if ($proses): ?><option value="">— pilih warga —</option><?php endif; ?><?= options(array_column($wargaList, 'label', 'id'), old('warga_id', $u['warga_id'] ?? ''), true) ?></select></label>
  <label>Jenis Surat <span class="req">*</span><select name="jenis_surat" required><?= options(JENIS_SURAT, old('jenis_surat')) ?></select></label>
  <label>Keperluan <span class="req">*</span><input name="keperluan" required value="<?= e(old('keperluan')) ?>" placeholder="mis. Persyaratan membuat KTP baru"></label>
  <label>Keterangan Tambahan <textarea name="keterangan" rows="3"><?= e(old('keterangan')) ?></textarea></label>
  <?php if ($proses): ?><label class="check"><input type="checkbox" name="langsung" value="1"> Langsung setujui &amp; beri nomor surat</label><?php endif; ?>
  <div class="form-actions"><button class="btn btn-primary"><?= $proses ? 'Simpan' : 'Kirim Pengajuan' ?></button> <a class="btn" href="<?= e(url('surat')) ?>">Batal</a></div>
</form>
<?php
    layout_end();
    exit;
}

if ($action === 'detail') {
    $s = load_surat($id, $u, $proses);
    $actions = '';
    if ($s['status'] === 'Disetujui') {
        $actions .= '<a class="btn btn-primary" target="_blank" href="' . e(url('surat', ['a' => 'cetak', 'id' => $id])) . '">Cetak Surat</a> ';
    }
    if ($proses || $s['status'] === 'Diajukan') {
        $actions .= delete_button(url('surat', ['a' => 'delete', 'id' => $id]), $proses ? 'Hapus surat ini?' : 'Batalkan pengajuan ini?', $proses ? 'Hapus' : 'Batalkan');
    }
    layout_start($s['jenis_surat'], $actions);
    ?>
<div class="grid g2">
  <div class="card">
    <h2>Detail Pengajuan <?= badge($s['status']) ?></h2>
    <dl class="dl">
      <dt>Nomor Surat</dt><dd><?= e($s['nomor'] ?: '-') ?></dd>
      <dt>Pemohon</dt><dd><?= e($s['nama']) ?> (<?= e($s['nik']) ?>)</dd>
      <dt>Alamat</dt><dd><?= e($s['alamat']) ?></dd>
      <dt>Keperluan</dt><dd><?= e($s['keperluan']) ?></dd>
      <dt>Keterangan</dt><dd><?= nl2p($s['keterangan'] ?: '-') ?></dd>
      <dt>Diajukan</dt><dd><?= tgl_jam($s['tanggal_pengajuan']) ?> oleh <?= e($s['pemohon_akun'] ?: '-') ?></dd>
      <dt>Diproses</dt><dd><?= $s['tanggal_proses'] ? tgl_jam($s['tanggal_proses']) . ' oleh ' . e($s['pemroses']) : '-' ?></dd>
      <dt>Catatan RT</dt><dd><?= nl2p($s['catatan_rt'] ?: '-') ?></dd>
    </dl>
  </div>
  <?php if ($proses && $s['status'] === 'Diajukan'): ?>
  <form method="post" action="<?= e(url('surat', ['a' => 'proses', 'id' => $id])) ?>" class="card form">
    <?= csrf_field() ?>
    <h2>Proses Pengajuan</h2>
    <p class="muted">Periksa data pemohon di <a href="<?= e(url('warga', ['a' => 'detail', 'id' => $s['warga_id']])) ?>">biodata warga</a> sebelum menyetujui.</p>
    <label>Catatan untuk pemohon <textarea name="catatan_rt" rows="3" placeholder="mis. Silakan ambil surat bertanda tangan di rumah Ketua RT"></textarea></label>
    <div class="form-actions">
      <button class="btn btn-primary" name="keputusan" value="setuju">Setujui &amp; Beri Nomor</button>
      <button class="btn btn-danger" name="keputusan" value="tolak" data-confirm-click="Tolak pengajuan ini?">Tolak</button>
    </div>
  </form>
  <?php endif; ?>
</div>
<?php
    layout_end();
    exit;
}

// ----- daftar -----
$status = query('status');
$where = ['1=1'];
$params = [];
if (!$proses) {
    $where[] = '(s.diajukan_oleh = :uid OR w.kk_id = :kk)';
    $params += ['uid' => $u['id'], 'kk' => (int) ($u['kk_id'] ?? -1)];
}
if (in_array($status, ['Diajukan', 'Disetujui', 'Ditolak'], true)) {
    $where[] = 's.status = :st';
    $params['st'] = $status;
}
$cari = query('cari');
if ($cari !== '') {
    $where[] = '(w.nama LIKE :c OR s.nomor LIKE :c OR s.jenis_surat LIKE :c)';
    $params['c'] = "%$cari%";
}
$base = 'FROM surat s JOIN warga w ON w.id = s.warga_id WHERE ' . implode(' AND ', $where);
$pg = paginate((int) val("SELECT COUNT(*) $base", $params), 20);
$rows = all("SELECT s.*, w.nama $base ORDER BY s.status = 'Diajukan' DESC, s.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);

layout_start('Surat Pengantar', '<a class="btn btn-primary" href="' . e(url('surat', ['a' => 'form'])) . '">+ ' . ($proses ? 'Buat Surat' : 'Ajukan Surat') . '</a>');
?>
<form class="filters" method="get"><input type="hidden" name="p" value="surat">
  <input name="cari" placeholder="Cari nama, nomor, jenis…" value="<?= e($cari) ?>">
  <select name="status"><?= options(['' => 'Semua status', 'Diajukan' => 'Diajukan', 'Disetujui' => 'Disetujui', 'Ditolak' => 'Ditolak'], $status, true) ?></select>
  <button class="btn">Filter</button>
</form>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Tanggal</th><th>Jenis Surat</th><th>Pemohon</th><th>Keperluan</th><th>Nomor</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="nowrap"><?= tgl($r['tanggal_pengajuan']) ?></td>
        <td><a href="<?= e(url('surat', ['a' => 'detail', 'id' => $r['id']])) ?>"><?= e($r['jenis_surat']) ?></a></td>
        <td><?= e($r['nama']) ?></td><td><?= e(excerpt($r['keperluan'], 50)) ?></td><td class="nowrap"><?= e($r['nomor'] ?: '-') ?></td><td><?= badge($r['status']) ?></td>
        <td class="right"><?php if ($r['status'] === 'Disetujui'): ?><a class="btn btn-sm" target="_blank" href="<?= e(url('surat', ['a' => 'cetak', 'id' => $r['id']])) ?>">Cetak</a><?php elseif ($proses && $r['status'] === 'Diajukan'): ?><a class="btn btn-sm btn-primary" href="<?= e(url('surat', ['a' => 'detail', 'id' => $r['id']])) ?>">Proses</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" class="muted center">Belum ada surat.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= pager($pg) ?>
</div>
<?php
layout_end();
