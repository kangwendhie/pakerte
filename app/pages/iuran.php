<?php
declare(strict_types=1);

$u = current_user();
$tahun = qint('tahun', (int) date('Y'));
$id = qint('id');

/** KK yang masih berpenghuni (punya anggota aktif). */
function kk_aktif(): array
{
    return all("SELECT k.id, k.no_kk, k.alamat, k.blok, k.no_rumah,
        COALESCE((SELECT nama FROM warga w WHERE w.kk_id = k.id AND w.status='Aktif' ORDER BY w.hubungan_keluarga != 'Kepala Keluarga' LIMIT 1), '-') AS kepala
        FROM kk k WHERE EXISTS (SELECT 1 FROM warga w WHERE w.kk_id = k.id AND w.status='Aktif')
        ORDER BY k.blok, CAST(k.no_rumah AS INTEGER), k.alamat");
}

/** Daftar periode untuk satu jenis iuran dalam setahun. */
function periode_list(array $jenis, int $tahun): array
{
    if ($jenis['periode'] === 'Tahunan') {
        return [(string) $tahun => (string) $tahun];
    }
    $list = [];
    for ($m = 1; $m <= 12; $m++) {
        $list[sprintf('%04d-%02d', $tahun, $m)] = BULAN_PENDEK[$m];
    }
    return $list;
}

// ------------------------------------------------------------ jenis iuran
if ($action === 'jenis_save' && is_post()) {
    require_perm('iuran.edit');
    verify_csrf();
    $data = ['nama' => input('nama'), 'nominal' => money_input('nominal'), 'periode' => input('periode') === 'Tahunan' ? 'Tahunan' : 'Bulanan', 'aktif' => isset($_POST['aktif']) ? 1 : 0];
    if ($data['nama'] === '') {
        flash('error', 'Nama iuran wajib diisi.');
    } else {
        $id ? update('jenis_iuran', $data, $id) : insert('jenis_iuran', $data);
        log_activity('iuran.jenis', ($id ? 'Ubah' : 'Tambah') . ' jenis iuran ' . $data['nama']);
        flash('success', 'Jenis iuran disimpan.');
    }
    redirect(url('iuran', ['a' => 'jenis']));
}
if ($action === 'jenis_delete' && is_post()) {
    require_perm('iuran.edit');
    verify_csrf();
    if ((int) val('SELECT COUNT(*) FROM pembayaran_iuran WHERE jenis_iuran_id = ?', [$id]) || (int) val('SELECT COUNT(*) FROM tagihan_item WHERE jenis_iuran_id = ?', [$id])) {
        flash('error', 'Jenis iuran sudah memiliki pembayaran. Nonaktifkan saja.');
    } else {
        q('DELETE FROM jenis_iuran WHERE id = ?', [$id]);
        flash('success', 'Jenis iuran dihapus.');
    }
    redirect(url('iuran', ['a' => 'jenis']));
}
if ($action === 'jenis') {
    require_perm('iuran.edit');
    $edit = $id ? one('SELECT * FROM jenis_iuran WHERE id = ?', [$id]) : null;
    $rows = all('SELECT j.*, (SELECT COUNT(*) FROM pembayaran_iuran p WHERE p.jenis_iuran_id = j.id) n FROM jenis_iuran j ORDER BY aktif DESC, nama');
    layout_start('Jenis Iuran', '<a class="btn" href="' . e(url('iuran')) . '">← Kembali</a>');
    ?>
<div class="grid g2">
  <div class="card">
    <table class="table">
      <thead><tr><th>Nama</th><th>Periode</th><th class="right">Nominal</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td><?= e($r['nama']) ?></td><td><?= e($r['periode']) ?></td><td class="right"><?= rupiah($r['nominal']) ?></td><td><?= $r['aktif'] ? badge('Aktif') : badge('Nonaktif', 'gray') ?></td>
          <td class="right nowrap"><a class="btn btn-sm" href="<?= e(url('iuran', ['a' => 'jenis', 'id' => $r['id']])) ?>">Ubah</a> <?= $r['n'] ? '' : delete_button(url('iuran', ['a' => 'jenis_delete', 'id' => $r['id']])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <form method="post" action="<?= e(url('iuran', ['a' => 'jenis_save', 'id' => $edit['id'] ?? 0])) ?>" class="card form">
    <?= csrf_field() ?>
    <h2><?= $edit ? 'Ubah' : 'Tambah' ?> Jenis Iuran</h2>
    <label>Nama <input name="nama" required value="<?= e($edit['nama'] ?? '') ?>" placeholder="Iuran Kebersihan"></label>
    <label>Nominal (Rp) <input name="nominal" inputmode="numeric" data-money value="<?= e($edit['nominal'] ?? '') ?>"></label>
    <label>Periode <select name="periode"><?= options(['Bulanan', 'Tahunan'], $edit['periode'] ?? 'Bulanan') ?></select></label>
    <label class="check"><input type="checkbox" name="aktif" value="1" <?= ($edit['aktif'] ?? 1) ? 'checked' : '' ?>> Aktif</label>
    <div class="form-actions"><button class="btn btn-primary">Simpan</button><?php if ($edit): ?> <a class="btn" href="<?= e(url('iuran', ['a' => 'jenis'])) ?>">Batal</a><?php endif; ?></div>
  </form>
</div>
<?php
    layout_end();
    exit;
}

// ------------------------------------------------------------ pembayaran
if ($action === 'bayar_save' && is_post()) {
    require_perm('iuran.edit');
    verify_csrf();
    $kkId = (int) ($_POST['kk_id'] ?? 0);
    $jenis = one('SELECT * FROM jenis_iuran WHERE id = ?', [(int) ($_POST['jenis_iuran_id'] ?? 0)]);
    $periodes = array_filter((array) ($_POST['periode'] ?? []), 'is_string');
    $jumlah = money_input('jumlah');
    $tanggal = input('tanggal');
    $kk = one('SELECT * FROM kk WHERE id = ?', [$kkId]);
    $back = url('iuran', ['a' => 'bayar', 'kk_id' => $kkId, 'jenis' => $jenis['id'] ?? 0, 'tahun' => $tahun]);
    if (!$kk || !$jenis || !$periodes || $jumlah <= 0 || !valid_date($tanggal)) {
        flash('error', 'Lengkapi data pembayaran (periode, jumlah, tanggal).');
        redirect($back);
    }
    $valid = array_keys(periode_list($jenis, $tahun));
    $periodes = array_values(array_intersect($periodes, $valid));
    $sudah = array_column(all('SELECT periode FROM pembayaran_iuran WHERE kk_id = ? AND jenis_iuran_id = ?', [$kkId, $jenis['id']]), 'periode');
    $periodes = array_values(array_diff($periodes, $sudah));
    if (!$periodes) {
        flash('error', 'Periode yang dipilih sudah lunas.');
        redirect($back);
    }
    $kepala = val("SELECT nama FROM warga WHERE kk_id = ? AND status='Aktif' ORDER BY hubungan_keluarga != 'Kepala Keluarga' LIMIT 1", [$kkId]) ?: $kk['no_kk'];
    $label = implode(', ', array_map(fn($p) => strlen($p) === 4 ? $p : periode_label($p), $periodes));

    db()->beginTransaction();
    $kasId = insert('kas', [
        'tanggal' => $tanggal, 'jenis' => 'Masuk', 'kategori' => 'Iuran',
        'uraian' => "{$jenis['nama']} — $kepala ($label)", 'jumlah' => $jumlah * count($periodes),
        'user_id' => $u['id'], 'created_at' => now(),
    ]);
    foreach ($periodes as $p) {
        insert('pembayaran_iuran', [
            'kk_id' => $kkId, 'jenis_iuran_id' => $jenis['id'], 'periode' => $p, 'jumlah' => $jumlah,
            'tanggal_bayar' => $tanggal, 'metode' => input('metode'), 'catatan' => input('catatan'),
            'kas_id' => $kasId, 'user_id' => $u['id'], 'created_at' => now(),
        ]);
    }
    db()->commit();
    log_activity('iuran.bayar', "{$jenis['nama']} $kepala: $label");
    flash('success', "Pembayaran {$jenis['nama']} $kepala untuk $label dicatat (" . rupiah($jumlah * count($periodes)) . ').');
    redirect(url('iuran', ['jenis' => $jenis['id'], 'tahun' => $tahun]));
}

if ($action === 'hapus' && is_post()) {
    require_perm('iuran.edit');
    verify_csrf();
    $p = one('SELECT p.*, j.nama FROM pembayaran_iuran p JOIN jenis_iuran j ON j.id = p.jenis_iuran_id WHERE p.id = ?', [$id]) ?? not_found();
    db()->beginTransaction();
    q('DELETE FROM pembayaran_iuran WHERE id = ?', [$id]);
    if ($p['kas_id']) {
        q('UPDATE kas SET jumlah = MAX(0, jumlah - ?) WHERE id = ?', [$p['jumlah'], $p['kas_id']]);
        if (!(int) val('SELECT COUNT(*) FROM pembayaran_iuran WHERE kas_id = ?', [$p['kas_id']])) {
            q('DELETE FROM kas WHERE id = ?', [$p['kas_id']]);
        }
    }
    db()->commit();
    log_activity('iuran.hapus', "{$p['nama']} KK#{$p['kk_id']} {$p['periode']}");
    flash('success', 'Pembayaran dibatalkan dan kas disesuaikan.');
    redirect(url('iuran', ['a' => 'bayar', 'kk_id' => $p['kk_id'], 'jenis' => $p['jenis_iuran_id'], 'tahun' => substr($p['periode'], 0, 4)]));
}

if ($action === 'bayar') {
    require_perm('iuran.edit');
    $kkId = qint('kk_id');
    $jenisList = all('SELECT * FROM jenis_iuran WHERE aktif = 1 ORDER BY nama');
    $jenis = one('SELECT * FROM jenis_iuran WHERE id = ?', [qint('jenis')]) ?? ($jenisList[0] ?? null);
    $kkOpts = [];
    foreach (kk_aktif() as $k) {
        $kkOpts[$k['id']] = $k['kepala'] . ' — ' . $k['alamat'];
    }
    $paid = [];
    if ($kkId && $jenis) {
        foreach (all('SELECT * FROM pembayaran_iuran WHERE kk_id = ? AND jenis_iuran_id = ?', [$kkId, $jenis['id']]) as $p) {
            $paid[$p['periode']] = $p;
        }
    }
    $pre = query('periode');
    $proses = $kkId ? periode_dalam_proses($kkId) : [];
    layout_start('Catat Pembayaran Iuran', '<a class="btn" href="' . e(url('iuran', ['jenis' => $jenis['id'] ?? 0, 'tahun' => $tahun])) . '">← Kembali</a>');
    if (!$jenis) {
        echo '<div class="alert alert-info">Belum ada jenis iuran aktif. <a href="' . e(url('iuran', ['a' => 'jenis'])) . '">Tambahkan jenis iuran</a>.</div>';
        layout_end();
        exit;
    }
    ?>
<form method="get" class="filters">
  <input type="hidden" name="p" value="iuran"><input type="hidden" name="a" value="bayar">
  <select name="kk_id" onchange="this.form.submit()"><option value="">— pilih KK —</option><?= options($kkOpts, $kkId, true) ?></select>
  <select name="jenis" onchange="this.form.submit()"><?= options(array_column($jenisList, 'nama', 'id'), $jenis['id'], true) ?></select>
  <select name="tahun" onchange="this.form.submit()"><?php for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 4; $y--): ?><option <?= $y === $tahun ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?></select>
</form>
<?php if ($kkId && isset($kkOpts[$kkId])): ?>
<form method="post" action="<?= e(url('iuran', ['a' => 'bayar_save', 'tahun' => $tahun])) ?>" class="card form">
  <?= csrf_field() ?>
  <input type="hidden" name="kk_id" value="<?= $kkId ?>"><input type="hidden" name="jenis_iuran_id" value="<?= $jenis['id'] ?>">
  <h2><?= e($kkOpts[$kkId]) ?></h2>
  <p class="muted"><?= e($jenis['nama']) ?> · <?= rupiah($jenis['nominal']) ?> / <?= $jenis['periode'] === 'Tahunan' ? 'tahun' : 'bulan' ?>. Centang periode yang dibayar:</p>
  <div class="months">
    <?php foreach (periode_list($jenis, $tahun) as $p => $lbl): ?>
      <?php if (isset($paid[$p])): ?>
        <div class="month paid" title="Dibayar <?= e(tgl($paid[$p]['tanggal_bayar'])) ?>">
          <span><?= e($lbl) ?></span><small><?= rupiah($paid[$p]['jumlah']) ?></small>
          <?= post_button(url('iuran', ['a' => 'hapus', 'id' => $paid[$p]['id']]), 'Batalkan', 'link-danger', 'Batalkan pembayaran ' . $lbl . '? Kas akan disesuaikan.') ?>
        </div>
      <?php elseif (isset($proses[$jenis['id'] . '|' . $p])): ?>
        <label class="month pending" title="Sedang dibayar online: <?= e($proses[$jenis['id'] . '|' . $p]) ?>"><input type="checkbox" name="periode[]" value="<?= e($p) ?>"><span><?= e($lbl) ?></span><small>Online ⏳</small></label>
      <?php else: ?>
        <label class="month"><input type="checkbox" name="periode[]" value="<?= e($p) ?>" <?= $p === $pre ? 'checked' : '' ?>><span><?= e($lbl) ?></span><small>Belum</small></label>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <div class="grid g4">
    <label>Jumlah per periode (Rp) <input name="jumlah" required inputmode="numeric" data-money value="<?= (int) $jenis['nominal'] ?>"></label>
    <label>Tanggal Bayar <input type="date" name="tanggal" required value="<?= date('Y-m-d') ?>"></label>
    <label>Metode <select name="metode"><?= options(['Tunai', 'Transfer', 'QRIS'], 'Tunai') ?></select></label>
    <label>Catatan <input name="catatan"></label>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Simpan Pembayaran</button></div>
</form>
<?php endif; ?>
<?php
    layout_end();
    exit;
}

// ------------------------------------------------------------ tunggakan
if ($action === 'tunggakan') {
    require_perm('iuran.view');
    $jenisAktif = all("SELECT * FROM jenis_iuran WHERE aktif = 1 ORDER BY nama");
    $sampai = $tahun < (int) date('Y') ? 12 : ($tahun > (int) date('Y') ? 0 : (int) date('n'));
    $rows = [];
    foreach (kk_aktif() as $k) {
        $total = 0;
        $detail = [];
        foreach ($jenisAktif as $j) {
            $harus = $j['periode'] === 'Tahunan' ? ($sampai ? [(string) $tahun] : []) : array_map(fn($m) => sprintf('%04d-%02d', $tahun, $m), $sampai ? range(1, $sampai) : []);
            if (!$harus) {
                continue;
            }
            $sudah = array_column(all('SELECT periode FROM pembayaran_iuran WHERE kk_id = ? AND jenis_iuran_id = ?', [$k['id'], $j['id']]), 'periode');
            $kurang = array_diff($harus, $sudah);
            if ($kurang) {
                $detail[] = $j['nama'] . ': ' . count($kurang) . ' periode';
                $total += count($kurang) * (int) $j['nominal'];
            }
        }
        if ($total > 0) {
            $rows[] = $k + ['total' => $total, 'detail' => implode('; ', $detail)];
        }
    }
    usort($rows, fn($a, $b) => $b['total'] <=> $a['total']);
    if (query('cetak')) {
        print_page_start('Daftar Tunggakan Iuran ' . $tahun);
        echo print_header() . '<h2 class="center">DAFTAR TUNGGAKAN IURAN WARGA</h2><p class="center">Periode Januari – ' . e(BULAN[max(1, $sampai)]) . ' ' . $tahun . '</p>';
        echo '<table class="tbl"><thead><tr><th>No</th><th>Kepala Keluarga</th><th>Alamat</th><th>Rincian</th><th>Total</th></tr></thead><tbody>';
        foreach ($rows as $i => $r) {
            echo '<tr><td>' . ($i + 1) . '</td><td>' . e($r['kepala']) . '</td><td>' . e($r['alamat']) . '</td><td>' . e($r['detail']) . '</td><td class="r">' . rupiah($r['total']) . '</td></tr>';
        }
        echo '<tr><th colspan="4">TOTAL</th><th class="r">' . rupiah(array_sum(array_column($rows, 'total'))) . '</th></tr></tbody></table>';
        print_page_end();
        exit;
    }
    layout_start('Tunggakan Iuran ' . $tahun, '<a class="btn" target="_blank" href="' . e(url('iuran', ['a' => 'tunggakan', 'tahun' => $tahun, 'cetak' => 1])) . '">Cetak</a> <a class="btn" href="' . e(url('iuran', ['tahun' => $tahun])) . '">← Kembali</a>');
    ?>
<div class="card">
  <p class="muted">Dihitung dari Januari s.d. <?= e(BULAN[max(1, $sampai)]) ?> <?= $tahun ?> untuk seluruh jenis iuran aktif. Total tunggakan: <strong><?= rupiah(array_sum(array_column($rows, 'total'))) ?></strong> dari <?= count($rows) ?> KK.</p>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Kepala Keluarga</th><th>Alamat</th><th>Rincian</th><th class="right">Total</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['kepala']) ?></td><td><?= e($r['alamat']) ?></td><td class="small"><?= e($r['detail']) ?></td><td class="right"><?= rupiah($r['total']) ?></td>
        <td class="right"><?php if (can('iuran.edit')): ?><a class="btn btn-sm" href="<?= e(url('iuran', ['a' => 'bayar', 'kk_id' => $r['id'], 'tahun' => $tahun])) ?>">Bayar</a><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted center">Tidak ada tunggakan. 🎉</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php
    layout_end();
    exit;
}

// ------------------------------------------------------------ tampilan warga
if (!can('iuran.view')) {
    $kkId = (int) ($u['kk_id'] ?? 0);
    $jenisAktif = all('SELECT * FROM jenis_iuran WHERE aktif = 1 ORDER BY nama');
    $online = pay_enabled() && $kkId;
    $actions = $online ? '<a class="btn" href="' . e(url('bayar')) . '">Riwayat Tagihan Online</a>' : '';
    layout_start('Iuran Saya ' . $tahun, $actions);
    if (!$kkId) {
        echo '<div class="card empty"><p>Akun Anda belum terhubung dengan Kartu Keluarga. Hubungi pengurus RT.</p></div>';
        layout_end();
        exit;
    }
    $proses = periode_dalam_proses($kkId);
    $aktif = all("SELECT * FROM tagihan_online WHERE kk_id = ? AND status IN ('Menunggu Pembayaran','Menunggu Verifikasi') ORDER BY id DESC", [$kkId]);
    foreach ($aktif as $t) {
        echo '<div class="alert alert-info">Tagihan <a href="' . e(url('bayar', ['a' => 'detail', 'id' => $t['id']])) . '"><strong>' . e($t['kode']) . '</strong></a> (' . rupiah($t['total']) . ') — '
            . e($t['status']) . '. ' . ($t['status'] === 'Menunggu Pembayaran' ? '<a href="' . e(url('bayar', ['a' => 'detail', 'id' => $t['id']])) . '">Lanjutkan pembayaran →</a>' : 'Bendahara sedang memeriksa bukti Anda.') . '</div>';
    }
    echo '<form class="filters" method="get"><input type="hidden" name="p" value="iuran"><select name="tahun" onchange="this.form.submit()">';
    for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 4; $y--) {
        echo '<option' . ($y === $tahun ? ' selected' : '') . '>' . $y . '</option>';
    }
    echo '</select></form>';
    if ($online) {
        echo '<form method="post" action="' . e(url('bayar', ['a' => 'buat', 'tahun' => $tahun])) . '" data-pay-form>' . csrf_field();
    }
    foreach ($jenisAktif as $j) {
        $paid = [];
        foreach (all('SELECT * FROM pembayaran_iuran WHERE kk_id = ? AND jenis_iuran_id = ?', [$kkId, $j['id']]) as $p) {
            $paid[$p['periode']] = $p;
        }
        echo '<div class="card"><h2>' . e($j['nama']) . ' <small class="muted">' . rupiah($j['nominal']) . ' / ' . ($j['periode'] === 'Tahunan' ? 'tahun' : 'bulan') . '</small></h2><div class="months">';
        foreach (periode_list($j, $tahun) as $p => $lbl) {
            $key = $j['id'] . '|' . $p;
            if (isset($paid[$p])) {
                echo '<div class="month paid"><span>' . e($lbl) . '</span><small>Lunas ' . e(date('d/m', strtotime($paid[$p]['tanggal_bayar']))) . '</small></div>';
            } elseif (isset($proses[$key])) {
                echo '<div class="month pending" title="' . e($proses[$key]) . '"><span>' . e($lbl) . '</span><small>Diproses</small></div>';
            } elseif ($online && (int) $j['nominal'] > 0) {
                echo '<label class="month"><input type="checkbox" name="item[]" value="' . e($key) . '" data-nominal="' . (int) $j['nominal'] . '"><span>' . e($lbl) . '</span><small>Belum</small></label>';
            } else {
                echo '<div class="month"><span>' . e($lbl) . '</span><small>Belum</small></div>';
            }
        }
        echo '</div></div>';
    }
    if ($online) {
        $metode = [];
        if (pay_manual_on()) {
            $metode['manual'] = ['QRIS / Transfer', 'Bayar ke QRIS RT lalu unggah bukti · tanpa biaya'];
        }
        if (pay_midtrans_on()) {
            $fee = trim(setting('pay_biaya_tetap', '0') . setting('pay_biaya_persen', '0'), '0.,') !== '';
            $metode['midtrans'] = ['Bayar Otomatis', 'QRIS, e-wallet, virtual account · langsung lunas' . ($fee ? ' · ada biaya layanan' : '')];
        }
        echo '<div class="card pay-bar"><div class="pay-sum"><span class="muted">Total dipilih</span><strong data-pay-total>Rp 0</strong><small class="muted" data-pay-count>Centang bulan yang ingin dibayar</small></div>';
        echo '<div class="pay-methods">';
        $first = true;
        foreach ($metode as $k => [$judul, $ket]) {
            echo '<label class="pay-method"><input type="radio" name="metode" value="' . e($k) . '"' . ($first ? ' checked' : '') . '><span><strong>' . e($judul) . '</strong><small>' . e($ket) . '</small></span></label>';
            $first = false;
        }
        echo '</div><button class="btn btn-primary" data-pay-submit disabled>Bayar Sekarang</button></div></form>';
        echo '<p class="muted small">Iuran juga tetap dapat dibayar tunai kepada bendahara RT.</p>';
    } else {
        echo '<p class="muted small">Pembayaran dilakukan kepada bendahara RT. Status akan diperbarui setelah bendahara mencatat pembayaran Anda.</p>';
    }
    layout_end();
    exit;
}

// ------------------------------------------------------------ matriks pengurus
$jenisList = all('SELECT * FROM jenis_iuran ORDER BY aktif DESC, nama');
$jenis = one('SELECT * FROM jenis_iuran WHERE id = ?', [qint('jenis')]) ?? ($jenisList[0] ?? null);
$actions = '<a class="btn" href="' . e(url('iuran', ['a' => 'tunggakan', 'tahun' => $tahun])) . '">Tunggakan</a> <a class="btn" href="' . e(url('bayar')) . '">Pembayaran Online' . (can('iuran.edit') && jumlah_perlu_verifikasi() ? ' (' . jumlah_perlu_verifikasi() . ')' : '') . '</a>';
if (can('iuran.edit')) {
    $actions .= ' <a class="btn" href="' . e(url('iuran', ['a' => 'jenis'])) . '">Jenis Iuran</a> <a class="btn btn-primary" href="' . e(url('iuran', ['a' => 'bayar', 'jenis' => $jenis['id'] ?? 0, 'tahun' => $tahun])) . '">+ Catat Pembayaran</a>';
}
layout_start('Iuran Warga', $actions);
if (!$jenis) {
    echo '<div class="card empty"><p>Belum ada jenis iuran.</p></div>';
    layout_end();
    exit;
}
$kks = kk_aktif();
$periodes = periode_list($jenis, $tahun);
$paid = [];
foreach (all('SELECT kk_id, periode, jumlah, tanggal_bayar, metode FROM pembayaran_iuran WHERE jenis_iuran_id = ? AND substr(periode,1,4) = ?', [$jenis['id'], (string) $tahun]) as $p) {
    $paid[$p['kk_id']][$p['periode']] = $p;
}
$proses = [];
foreach (all("SELECT t.kk_id, i.periode, t.kode, t.status FROM tagihan_item i JOIN tagihan_online t ON t.id = i.tagihan_id
    WHERE i.jenis_iuran_id = ? AND substr(i.periode,1,4) = ? AND t.status IN ('Menunggu Pembayaran','Menunggu Verifikasi')", [$jenis['id'], (string) $tahun]) as $p) {
    $proses[$p['kk_id']][$p['periode']] = $p;
}
$totalTahun = (int) val('SELECT COALESCE(SUM(jumlah),0) FROM pembayaran_iuran WHERE jenis_iuran_id = ? AND substr(periode,1,4) = ?', [$jenis['id'], (string) $tahun]);
$curPeriode = $jenis['periode'] === 'Tahunan' ? (string) $tahun : date('Y-m');
$lunasNow = count(array_filter($kks, fn($k) => isset($paid[$k['id']][$curPeriode])));
?>
<form class="filters" method="get">
  <input type="hidden" name="p" value="iuran">
  <select name="jenis" onchange="this.form.submit()"><?= options(array_map(fn($j) => $j['nama'] . ($j['aktif'] ? '' : ' (nonaktif)'), array_column($jenisList, null, 'id')), $jenis['id'], true) ?></select>
  <select name="tahun" onchange="this.form.submit()"><?php for ($y = (int) date('Y') + 1; $y >= (int) date('Y') - 4; $y--): ?><option <?= $y === $tahun ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?></select>
</form>
<div class="stats">
  <div class="stat"><span>Nominal</span><strong><?= rupiah($jenis['nominal']) ?></strong><small>per <?= $jenis['periode'] === 'Tahunan' ? 'tahun' : 'bulan' ?></small></div>
  <div class="stat"><span>Terkumpul <?= $tahun ?></span><strong><?= rupiah($totalTahun) ?></strong><small><?= e($jenis['nama']) ?></small></div>
  <?php if (str_starts_with($curPeriode, (string) $tahun)): ?>
  <div class="stat"><span>Lunas <?= e(strlen($curPeriode) === 4 ? $curPeriode : periode_label($curPeriode)) ?></span><strong><?= $lunasNow ?> / <?= count($kks) ?></strong><small>KK</small></div>
  <?php endif; ?>
</div>
<div class="card">
  <div class="table-wrap"><table class="table matrix">
    <thead><tr><th>Kepala Keluarga</th><?php foreach ($periodes as $lbl): ?><th class="center"><?= e($lbl) ?></th><?php endforeach; ?><th class="right">Total</th></tr></thead>
    <tbody>
    <?php foreach ($kks as $k): $sum = 0; ?>
      <tr>
        <td><a href="<?= e(url('kk', ['a' => 'detail', 'id' => $k['id']])) ?>"><?= e($k['kepala']) ?></a><br><small class="muted"><?= e($k['alamat']) ?></small></td>
        <?php foreach ($periodes as $p => $lbl): $pp = $paid[$k['id']][$p] ?? null; $sum += $pp['jumlah'] ?? 0; ?>
          <td class="center">
            <?php if ($pp): ?>
              <span class="cell paid" title="<?= e(rupiah($pp['jumlah']) . ' · ' . tgl($pp['tanggal_bayar']) . ($pp['metode'] ? ' · ' . $pp['metode'] : '')) ?>">✓</span>
            <?php elseif ($pr = $proses[$k['id']][$p] ?? null): ?>
              <a class="cell pending" title="<?= e('Online ' . $pr['kode'] . ': ' . $pr['status']) ?>" href="<?= e(url('bayar', ['status' => $pr['status']])) ?>">⏳</a>
            <?php elseif (can('iuran.edit')): ?>
              <a class="cell todo" title="Catat pembayaran <?= e($lbl) ?>" href="<?= e(url('iuran', ['a' => 'bayar', 'kk_id' => $k['id'], 'jenis' => $jenis['id'], 'tahun' => $tahun, 'periode' => $p])) ?>">·</a>
            <?php else: ?><span class="cell todo">·</span><?php endif; ?>
          </td>
        <?php endforeach; ?>
        <td class="right nowrap"><?= rupiah($sum) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$kks): ?><tr><td colspan="<?= count($periodes) + 2 ?>" class="muted center">Belum ada KK berpenghuni.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <p class="muted small">✓ = lunas · ⏳ = sedang dibayar online · klik titik untuk mencatat pembayaran.</p>
</div>
<?php
layout_end();
