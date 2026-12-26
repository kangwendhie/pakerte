<?php
declare(strict_types=1);

/* Pembayaran iuran online: tagihan warga, verifikasi bendahara, pengaturan. */

$u = current_user();
$id = qint('id');

tagihan_expire_stale();

/** Ambil tagihan + cek hak akses. */
function tagihan_or_404(int $id): array
{
    $t = one('SELECT t.*, k.no_kk, k.alamat FROM tagihan_online t JOIN kk k ON k.id = t.kk_id WHERE t.id = ?', [$id]);
    if (!$t || !tagihan_bisa_diakses($t)) {
        not_found();
    }
    return $t;
}

function tagihan_is_owner(array $t): bool
{
    $u = current_user();
    return $u && (int) ($u['kk_id'] ?? 0) === (int) $t['kk_id'];
}

function metode_label(array $t): string
{
    return $t['metode'] === 'midtrans' ? 'Payment gateway (Midtrans)' : 'QRIS / Transfer + bukti';
}

function status_badge(string $s): string
{
    return badge($s, match ($s) {
        'Lunas' => 'green',
        'Menunggu Pembayaran' => 'amber',
        'Menunggu Verifikasi' => 'blue',
        'Ditolak', 'Gagal' => 'red',
        default => 'gray',
    });
}

// ================================================================ pengaturan
if ($action === 'pengaturan') {
    require_perm('iuran.edit');
    $bolehGateway = can('settings.manage');

    if (is_post()) {
        verify_csrf();
        $bagian = input('bagian');
        if ($bagian === 'manual') {
            // Kode QRIS: nama merchant boleh berisi spasi, jadi hanya buang baris baru.
            $payload = str_replace(["\r", "\n", "\t"], '', input('qris_payload'));
            if ($payload !== '' && !qris_valid($payload)) {
                flash('error', 'Kode QRIS tidak valid (CRC tidak cocok). Unggah ulang gambar QRIS yang jelas atau kosongkan kolom kode.');
                redirect(url('bayar', ['a' => 'pengaturan']));
            }
            // Gambar QRIS
            if (!empty($_FILES['qris_file']['name'])) {
                $up = save_image_upload($_FILES['qris_file'], 'qris', 3 * 1024 * 1024);
                if (is_string($up)) {
                    flash('error', $up);
                    redirect(url('bayar', ['a' => 'pengaturan']));
                }
                if (setting('qris_img')) {
                    @unlink(upload_dir('qris') . '/' . basename(setting('qris_img')));
                }
                set_setting('qris_img', $up[0]);
                set_setting('qris_img_mime', $up[1]);
            }
            if (isset($_POST['qris_hapus'])) {
                if (setting('qris_img')) {
                    @unlink(upload_dir('qris') . '/' . basename(setting('qris_img')));
                }
                set_setting('qris_img', '');
                set_setting('qris_payload', '');
            }
            if (!isset($_POST['qris_hapus'])) {
                set_setting('qris_payload', $payload);
            }
            set_setting('pay_info_rekening', mb_substr(input('pay_info_rekening'), 0, 1000));
            set_setting('pay_manual_jam', (string) max(1, min(168, (int) input('pay_manual_jam', '24'))));
            $on = isset($_POST['pay_manual']);
            if ($on && !setting('qris_img') && !setting('qris_payload') && trim(setting('pay_info_rekening')) === '') {
                $on = false;
                flash('error', 'Unggah gambar QRIS atau isi info rekening sebelum mengaktifkan pembayaran QRIS/transfer.');
            }
            set_setting('pay_manual', $on ? '1' : '0');
            log_activity('bayar.pengaturan', 'Pengaturan pembayaran QRIS/transfer');
            flash('success', 'Pengaturan QRIS / transfer disimpan.');
        } elseif ($bagian === 'midtrans' && $bolehGateway) {
            set_setting('midtrans_mode', input('midtrans_mode') === 'production' ? 'production' : 'sandbox');
            $key = trim(input('midtrans_server_key'));
            if (isset($_POST['midtrans_hapus_key'])) {
                set_setting('midtrans_server_key', '');
            } elseif ($key !== '') {
                set_setting('midtrans_server_key', $key);
            }
            set_setting('midtrans_metode', in_array(input('midtrans_metode'), ['semua', 'qris', 'qris_va'], true) ? input('midtrans_metode') : 'semua');
            set_setting('pay_biaya_tetap', (string) money_input('pay_biaya_tetap'));
            set_setting('pay_biaya_persen', (string) max(0, min(10, (float) str_replace(',', '.', input('pay_biaya_persen', '0')))));
            $on = isset($_POST['pay_midtrans']);
            if ($on && midtrans_server_key() === '') {
                $on = false;
                flash('error', 'Isi server key Midtrans sebelum mengaktifkan payment gateway.');
            }
            set_setting('pay_midtrans', $on ? '1' : '0');
            $k = midtrans_server_key();
            if ($k !== '' && (midtrans_production() xor !str_starts_with($k, 'SB-'))) {
                flash('error', 'Perhatian: server key ' . (str_starts_with($k, 'SB-') ? 'sandbox' : 'production') . ' dipakai dengan mode ' . (midtrans_production() ? 'production' : 'sandbox') . '. Pastikan keduanya sesuai.');
            }
            log_activity('bayar.pengaturan', 'Pengaturan Midtrans (mode ' . setting('midtrans_mode') . ')');
            flash('success', 'Pengaturan Midtrans disimpan.');
        } elseif ($bagian === 'uji' && $bolehGateway) {
            if (midtrans_server_key() === '') {
                flash('error', 'Server key belum diisi.');
            } else {
                [$code, $json, $err] = midtrans_http('GET', midtrans_api_base() . '/v2/PAKRT-UJI-' . bin2hex(random_bytes(4)) . '/status');
                if ($err === '' && ($json['status_code'] ?? '') === '404') {
                    flash('success', 'Koneksi ke Midtrans berhasil dan server key diterima (' . (midtrans_production() ? 'production' : 'sandbox') . ').');
                } else {
                    flash('error', midtrans_error_message($code, $json, $err));
                }
            }
        }
        redirect(url('bayar', ['a' => 'pengaturan']));
    }

    $base = app_base_url();
    $key = midtrans_server_key();
    page_script('assets/vendor/jsQR.min.js');
    page_script('assets/vendor/qrcode.min.js');
    layout_start('Pengaturan Pembayaran Online', '<a class="btn" href="' . e(url('bayar')) . '">← Kembali</a>');
    ?>
<div class="grid g2">
  <form method="post" enctype="multipart/form-data" action="<?= e(url('bayar', ['a' => 'pengaturan'])) ?>" class="card form">
    <?= csrf_field() ?><input type="hidden" name="bagian" value="manual">
    <h2>QRIS / Transfer dengan Bukti</h2>
    <p class="muted small">Warga membayar ke QRIS atau rekening RT, lalu mengunggah bukti. Bendahara memverifikasi, kemudian iuran &amp; kas tercatat otomatis. <strong>Tanpa biaya gateway.</strong></p>
    <label class="check"><input type="checkbox" name="pay_manual" value="1" <?= pay_manual_on() ? 'checked' : '' ?>> Aktifkan pembayaran QRIS / transfer</label>

    <fieldset>
      <legend>QRIS milik RT</legend>
      <?php if (setting('qris_payload') || setting('qris_img')): ?>
        <div class="qris-current">
          <?php if (setting('qris_payload')): ?>
            <div class="qr qr-sm" data-qris="<?= e(setting('qris_payload')) ?>"></div>
          <?php else: ?>
            <img src="<?= e(url('bayar', ['a' => 'qris_img'])) ?>" alt="QRIS RT" class="qr-img qr-sm">
          <?php endif; ?>
          <div>
            <?php if (setting('qris_payload')): ?>
              <strong><?= e(qris_tag(setting('qris_payload'), '59')) ?></strong><br>
              <small class="muted"><?= e(qris_tag(setting('qris_payload'), '60')) ?> · NMID terbaca ✓</small>
              <p class="small">Nominal akan dimasukkan otomatis ke QR untuk setiap tagihan.</p>
            <?php else: ?>
              <p class="small">Kode QRIS belum terbaca, warga akan melihat gambar QRIS asli dan mengetik nominal sendiri.</p>
            <?php endif; ?>
            <label class="check"><input type="checkbox" name="qris_hapus" value="1"> Hapus QRIS</label>
          </div>
        </div>
      <?php endif; ?>
      <label>Unggah gambar QRIS (foto/tangkapan layar stiker QRIS)
        <input type="file" name="qris_file" accept="image/png,image/jpeg,image/webp" data-qris-decode="#qris_payload">
        <small class="muted" data-qris-status>Kode QRIS dibaca otomatis dari gambar agar nominal bisa terisi otomatis.</small>
      </label>
      <label>Kode QRIS (terisi otomatis)
        <textarea name="qris_payload" id="qris_payload" rows="3" spellcheck="false" placeholder="000201010211…"><?= e(setting('qris_payload')) ?></textarea>
      </label>
    </fieldset>

    <label>Info rekening / e-wallet (opsional)
      <textarea name="pay_info_rekening" rows="3" placeholder="BRI 1234-01-000123-50-1 a.n. Kas RT 05&#10;DANA 0812xxxx a.n. Bendahara RT"><?= e(setting('pay_info_rekening')) ?></textarea>
    </label>
    <label>Batas waktu unggah bukti (jam)
      <input type="number" name="pay_manual_jam" min="1" max="168" value="<?= e(setting('pay_manual_jam', '24')) ?>">
    </label>
    <div class="form-actions"><button class="btn btn-primary">Simpan</button></div>
  </form>

  <?php if ($bolehGateway): ?>
  <div>
  <form method="post" action="<?= e(url('bayar', ['a' => 'pengaturan'])) ?>" class="card form">
    <?= csrf_field() ?><input type="hidden" name="bagian" value="midtrans">
    <h2>Payment Gateway Midtrans</h2>
    <p class="muted small">Warga membayar lewat QRIS (semua e-wallet &amp; m-banking), GoPay, ShopeePay, atau Virtual Account. Status lunas tercatat <strong>otomatis</strong> tanpa verifikasi manual. Butuh akun <a href="https://midtrans.com" target="_blank" rel="noopener">Midtrans</a>; ada potongan biaya per transaksi.</p>
    <label class="check"><input type="checkbox" name="pay_midtrans" value="1" <?= setting('pay_midtrans') === '1' ? 'checked' : '' ?>> Aktifkan Midtrans</label>
    <div class="grid g2">
      <label>Mode
        <select name="midtrans_mode" <?= isset($GLOBALS['config']['midtrans_production']) ? 'disabled' : '' ?>><?= options(['sandbox' => 'Sandbox (uji coba)', 'production' => 'Production (uang sungguhan)'], midtrans_production() ? 'production' : 'sandbox', true) ?></select>
      </label>
      <label>Metode yang ditampilkan
        <select name="midtrans_metode"><?= options(['semua' => 'Semua yang aktif di akun', 'qris' => 'QRIS & e-wallet saja', 'qris_va' => 'QRIS, e-wallet & Virtual Account'], setting('midtrans_metode', 'semua'), true) ?></select>
      </label>
    </div>
    <?php if (midtrans_key_from_config()): ?>
      <p class="alert alert-info small">Server key diambil dari <code>config.php</code>.</p>
    <?php else: ?>
      <label>Server key
        <input type="password" name="midtrans_server_key" autocomplete="off" placeholder="<?= $key ? 'Tersimpan: …' . e(substr($key, -4)) . ' (kosongkan bila tidak diganti)' : 'SB-Mid-server-… atau Mid-server-…' ?>">
        <small class="muted">Dashboard Midtrans → Settings → Access Keys. Jangan bagikan ke siapa pun.</small>
      </label>
      <?php if ($key): ?><label class="check"><input type="checkbox" name="midtrans_hapus_key" value="1"> Hapus server key</label><?php endif; ?>
    <?php endif; ?>
    <fieldset>
      <legend>Biaya layanan dibebankan ke warga (opsional)</legend>
      <div class="grid g2">
        <label>Tetap (Rp) <input name="pay_biaya_tetap" inputmode="numeric" data-money value="<?= e(setting('pay_biaya_tetap', '0')) ?>"></label>
        <label>Persentase (%) <input name="pay_biaya_persen" inputmode="decimal" value="<?= e(setting('pay_biaya_persen', '0')) ?>" placeholder="0,7"></label>
      </div>
      <small class="muted">Isi 0 bila biaya ditanggung kas RT. Contoh: QRIS ±0,7%, Virtual Account ±Rp4.000.</small>
    </fieldset>
    <div class="form-actions"><button class="btn btn-primary">Simpan</button></div>
  </form>
  <div class="card">
    <h2>Alamat untuk Dashboard Midtrans</h2>
    <dl class="dl">
      <dt>Notification URL</dt><dd><code class="break"><?= e($base) ?>/webhook.php</code></dd>
      <dt>Finish URL</dt><dd><code class="break"><?= e($base) ?>/index.php?p=bayar</code></dd>
    </dl>
    <?php if (!is_public_https($base)): ?>
      <p class="alert alert-info small">Aplikasi ini belum diakses lewat domain HTTPS publik, sehingga Midtrans tidak dapat mengirim notifikasi. Pembayaran tetap bisa dicek lewat tombol <em>Cek Status</em> atau otomatis saat warga kembali dari halaman pembayaran.</p>
    <?php endif; ?>
    <?php if ($key): ?>
      <form method="post" action="<?= e(url('bayar', ['a' => 'pengaturan'])) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="bagian" value="uji"><button class="btn">Uji Koneksi Midtrans</button></form>
    <?php endif; ?>
  </div>
  </div>
  <?php endif; ?>
</div>
<?php
    layout_end();
    exit;
}

// ================================================================ berkas
if ($action === 'qris_img') {
    if (!setting('qris_img')) {
        not_found();
    }
    send_stored_file(upload_dir('qris') . '/' . basename(setting('qris_img')), setting('qris_img_mime', 'image/png'));
}

if ($action === 'bukti_file') {
    $t = tagihan_or_404($id);
    if (!$t['bukti_file']) {
        not_found();
    }
    send_stored_file(upload_dir('bukti') . '/' . basename($t['bukti_file']), (string) $t['bukti_mime']);
}

// ================================================================ buat tagihan
if ($action === 'buat' && is_post()) {
    verify_csrf();
    $kkId = (int) ($u['kk_id'] ?? 0);
    if (!$kkId) {
        flash('error', 'Akun Anda belum terhubung dengan Kartu Keluarga.');
        redirect(url('iuran'));
    }
    $res = tagihan_buat($u, $kkId, (array) ($_POST['item'] ?? []), input('metode'));
    if (is_string($res)) {
        flash('error', $res);
        redirect(url('iuran', ['tahun' => qint('tahun', (int) date('Y'))]));
    }
    if ($res['metode'] === 'midtrans') {
        redirect($res['redirect_url']);
    }
    redirect(url('bayar', ['a' => 'detail', 'id' => $res['id']]));
}

// ================================================================ unggah bukti
if ($action === 'bukti' && is_post()) {
    verify_csrf();
    $t = tagihan_or_404($id);
    if (!tagihan_is_owner($t) || $t['metode'] !== 'manual' || !in_array($t['status'], ['Menunggu Pembayaran', 'Menunggu Verifikasi', 'Kedaluwarsa'], true)) {
        flash('error', 'Bukti tidak dapat diunggah untuk tagihan ini.');
        redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
    }
    $up = save_image_upload($_FILES['bukti'] ?? null, 'bukti');
    if (is_string($up)) {
        flash('error', $up);
        redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
    }
    if ($t['bukti_file']) {
        @unlink(upload_dir('bukti') . '/' . basename($t['bukti_file']));
    }
    $via = in_array(input('dibayar_via'), DIBAYAR_VIA, true) ? input('dibayar_via') : 'QRIS';
    update('tagihan_online', [
        'bukti_file' => $up[0], 'bukti_mime' => $up[1], 'dibayar_via' => $via,
        'catatan_warga' => mb_substr(input('catatan_warga'), 0, 300),
        'status' => 'Menunggu Verifikasi', 'updated_at' => now(),
    ], $id);
    log_activity('bayar.bukti', "Bukti pembayaran {$t['kode']}");
    flash('success', 'Bukti pembayaran terkirim. Bendahara akan memverifikasi; status iuran diperbarui setelah disetujui.');
    redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
}

// ================================================================ batal
if ($action === 'batal' && is_post()) {
    verify_csrf();
    $t = tagihan_or_404($id);
    if ((!tagihan_is_owner($t) && !can('iuran.edit')) || $t['status'] !== 'Menunggu Pembayaran') {
        flash('error', 'Tagihan ini tidak dapat dibatalkan.');
        redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
    }
    if ($t['metode'] === 'midtrans') {
        $s = midtrans_status($t['kode']);
        if ($s && in_array($s['transaction_status'] ?? '', ['settlement', 'capture'], true)) {
            tagihan_terapkan_midtrans($t, $s);
            flash('success', 'Tagihan ini ternyata sudah dibayar, sehingga tidak dibatalkan.');
            redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
        }
        if ($s) {
            midtrans_http('POST', midtrans_api_base() . '/v2/' . rawurlencode($t['kode']) . '/cancel');
        }
    }
    update('tagihan_online', ['status' => 'Dibatalkan', 'updated_at' => now()], $id);
    log_activity('bayar.batal', "Tagihan {$t['kode']} dibatalkan");
    flash('success', 'Tagihan dibatalkan.');
    $per = (string) val('SELECT periode FROM tagihan_item WHERE tagihan_id = ? ORDER BY periode LIMIT 1', [$id]);
    redirect(can('iuran.view') ? url('bayar') : url('iuran', ['tahun' => substr($per ?: date('Y'), 0, 4)]));
}

// ================================================================ cek status Midtrans
if ($action === 'cek' && is_post()) {
    verify_csrf();
    $t = tagihan_or_404($id);
    $msg = tagihan_cek_midtrans($t);
    if ($msg !== '') {
        flash(str_starts_with($msg, 'Pembayaran diterima') || str_starts_with($msg, 'Pembayaran sudah') ? 'success' : 'info', $msg);
    }
    redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
}

// ================================================================ verifikasi (bendahara)
if (in_array($action, ['terima', 'tolak'], true) && is_post()) {
    require_perm('iuran.edit');
    verify_csrf();
    $t = tagihan_or_404($id);
    if ($t['metode'] !== 'manual' || $t['status'] !== 'Menunggu Verifikasi') {
        flash('error', 'Tagihan ini tidak sedang menunggu verifikasi.');
        redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
    }
    if ($action === 'terima') {
        $tgl = input('tanggal');
        if (!valid_date($tgl) || $tgl > date('Y-m-d')) {
            flash('error', 'Tanggal diterima tidak valid.');
            redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
        }
        tagihan_lunas($id, $tgl, (string) ($t['dibayar_via'] ?: 'QRIS'), (int) $u['id'], input('catatan') !== '' ? 'Verifikasi: ' . input('catatan') : '');
        flash('success', "Pembayaran {$t['kode']} diterima. Iuran ditandai lunas dan kas bertambah " . rupiah($t['subtotal']) . '.');
    } else {
        $alasan = input('alasan');
        if ($alasan === '') {
            flash('error', 'Tuliskan alasan penolakan agar warga mengetahuinya.');
            redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
        }
        update('tagihan_online', ['status' => 'Ditolak', 'catatan_pengurus' => mb_substr($alasan, 0, 500), 'diverifikasi_oleh' => $u['id'], 'updated_at' => now()], $id);
        log_activity('bayar.tolak', "Tagihan {$t['kode']} ditolak: $alasan");
        flash('success', 'Pembayaran ditolak. Warga dapat melihat alasannya dan membuat tagihan baru.');
    }
    redirect(url('bayar', ['status' => 'Menunggu Verifikasi']));
}

// ================================================================ kwitansi
if ($action === 'kwitansi') {
    $t = tagihan_or_404($id);
    if ($t['status'] !== 'Lunas') {
        not_found();
    }
    $items = all('SELECT i.*, j.nama FROM tagihan_item i JOIN jenis_iuran j ON j.id = i.jenis_iuran_id WHERE i.tagihan_id = ? ORDER BY j.nama, i.periode', [$id]);
    print_page_start('Bukti Pembayaran ' . $t['kode']);
    echo print_header();
    echo '<h2 class="center u">BUKTI PEMBAYARAN IURAN</h2><p class="center">No. ' . e($t['kode']) . '</p>';
    echo '<table class="biodata"><tr><td>Telah terima dari</td><td>: ' . e(kepala_keluarga((int) $t['kk_id'])) . '</td></tr>'
        . '<tr><td>Alamat</td><td>: ' . e($t['alamat']) . '</td></tr>'
        . '<tr><td>No. KK</td><td>: ' . e($t['no_kk']) . '</td></tr>'
        . '<tr><td>Tanggal lunas</td><td>: ' . tgl_jam($t['paid_at']) . '</td></tr>'
        . '<tr><td>Metode</td><td>: Online · ' . e($t['dibayar_via'] ?: metode_label($t)) . '</td></tr></table>';
    echo '<table class="tbl"><thead><tr><th>No</th><th>Jenis Iuran</th><th>Periode</th><th>Jumlah</th></tr></thead><tbody>';
    foreach ($items as $i => $it) {
        echo '<tr><td class="center">' . ($i + 1) . '</td><td>' . e($it['nama']) . '</td><td>' . e(strlen($it['periode']) === 4 ? $it['periode'] : periode_label($it['periode'])) . '</td><td class="r">' . rupiah($it['jumlah']) . '</td></tr>';
    }
    if ((int) $t['biaya'] > 0) {
        echo '<tr><td></td><td colspan="2">Biaya layanan pembayaran</td><td class="r">' . rupiah($t['biaya']) . '</td></tr>';
    }
    echo '<tr><th colspan="3">TOTAL DIBAYAR</th><th class="r">' . rupiah($t['total']) . '</th></tr></tbody></table>';
    echo '<p><strong>Status: LUNAS.</strong> Bukti ini dibuat otomatis oleh sistem ' . e(setting('nama_aplikasi', APP_NAME)) . ' dan sah tanpa tanda tangan.</p>';
    echo '<div class="sign"><div>' . e(setting('kota') ?: '') . ($t['paid_at'] ? ', ' . tgl($t['paid_at']) : '') . '<br>Bendahara ' . e(rt_label()) . '<br><br><br><br><strong>' . e(setting('nama_bendahara') ?: '……………………') . '</strong></div></div>';
    print_page_end();
    exit;
}

// ================================================================ detail
if ($action === 'detail') {
    $t = tagihan_or_404($id);
    // Kembali dari halaman Midtrans: sinkronkan status langsung (berguna bila webhook tidak dapat menjangkau server).
    if (query('cek') && $t['metode'] === 'midtrans' && $t['status'] !== 'Lunas') {
        $msg = tagihan_cek_midtrans($t);
        if ($msg !== '') {
            flash(str_starts_with($msg, 'Pembayaran diterima') ? 'success' : 'info', $msg);
        }
        redirect(url('bayar', ['a' => 'detail', 'id' => $id]));
    }
    $items = all('SELECT i.*, j.nama FROM tagihan_item i JOIN jenis_iuran j ON j.id = i.jenis_iuran_id WHERE i.tagihan_id = ? ORDER BY j.nama, i.periode', [$id]);
    $owner = tagihan_is_owner($t);
    $verifier = $t['diverifikasi_oleh'] ? val('SELECT nama FROM users WHERE id = ?', [$t['diverifikasi_oleh']]) : null;
    $back = can('iuran.view') ? url('bayar') : url('iuran', ['tahun' => substr($items[0]['periode'] ?? date('Y'), 0, 4)]);
    $actions = '<a class="btn" href="' . e($back) . '">← Kembali</a>';
    if ($t['status'] === 'Lunas') {
        $actions .= ' <a class="btn" target="_blank" href="' . e(url('bayar', ['a' => 'kwitansi', 'id' => $id])) . '">Cetak Bukti</a>';
    }
    $payload = setting('qris_payload');
    if ($t['metode'] === 'manual' && $payload) {
        page_script('assets/vendor/qrcode.min.js');
    }
    layout_start('Tagihan ' . $t['kode'], $actions);
    ?>
<div class="grid g2">
  <div class="card">
    <h2>Rincian Tagihan <?= status_badge($t['status']) ?></h2>
    <dl class="dl">
      <dt>Keluarga</dt><dd><?= e(kepala_keluarga((int) $t['kk_id'])) ?><br><small class="muted"><?= e($t['alamat']) ?></small></dd>
      <dt>Dibuat</dt><dd><?= tgl_jam($t['created_at']) ?></dd>
      <dt>Metode</dt><dd><?= e(metode_label($t)) ?><?= $t['dibayar_via'] ? ' · ' . e($t['dibayar_via']) : '' ?></dd>
      <?php if ($t['status'] === 'Menunggu Pembayaran' && $t['expires_at']): ?><dt>Bayar sebelum</dt><dd><?= tgl_jam($t['expires_at']) ?></dd><?php endif; ?>
      <?php if ($t['paid_at']): ?><dt>Lunas</dt><dd><?= tgl_jam($t['paid_at']) ?><?= $verifier ? ' · diverifikasi ' . e($verifier) : '' ?></dd><?php endif; ?>
    </dl>
    <table class="table compact">
      <thead><tr><th>Iuran</th><th>Periode</th><th class="right">Jumlah</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <tr><td><?= e($it['nama']) ?></td><td><?= e(strlen($it['periode']) === 4 ? $it['periode'] : periode_label($it['periode'])) ?></td><td class="right"><?= rupiah($it['jumlah']) ?></td></tr>
      <?php endforeach; ?>
      <?php if ((int) $t['biaya'] > 0): ?><tr><td colspan="2" class="muted">Biaya layanan</td><td class="right"><?= rupiah($t['biaya']) ?></td></tr><?php endif; ?>
      <tr><th colspan="2">Total</th><th class="right total-amount"><?= rupiah($t['total']) ?></th></tr>
      </tbody>
    </table>
    <?php if ($t['catatan_pengurus'] && ($t['status'] === 'Ditolak' || can('iuran.view') || $t['metode'] === 'midtrans')): ?>
      <div class="reply"><strong><?= $t['status'] === 'Ditolak' ? 'Alasan penolakan' : 'Catatan' ?>:</strong><br><?= nl2p($t['catatan_pengurus']) ?></div>
    <?php endif; ?>
    <?php if ($t['status'] === 'Menunggu Pembayaran' && ($owner || can('iuran.edit'))): ?>
      <p class="mt"><?= post_button(url('bayar', ['a' => 'batal', 'id' => $id]), 'Batalkan Tagihan', 'btn btn-sm btn-danger-ghost', 'Batalkan tagihan ini?') ?></p>
    <?php endif; ?>
  </div>

  <div class="pay-col">
  <?php if ($t['status'] === 'Lunas'): ?>
    <div class="card pay-done">
      <div class="big-check">✓</div>
      <h2>Pembayaran Lunas</h2>
      <p class="muted">Iuran sudah tercatat lunas dan masuk ke kas RT. Terima kasih!</p>
      <a class="btn btn-primary" target="_blank" href="<?= e(url('bayar', ['a' => 'kwitansi', 'id' => $id])) ?>">Cetak / Simpan Bukti</a>
    </div>

  <?php elseif ($t['metode'] === 'midtrans'): ?>
    <div class="card">
      <h2>Pembayaran Online</h2>
      <?php if ($t['status'] === 'Menunggu Pembayaran'): ?>
        <p>Selesaikan pembayaran <strong><?= rupiah($t['total']) ?></strong> melalui halaman pembayaran aman Midtrans (QRIS, e-wallet, atau virtual account).</p>
        <div class="form-actions">
          <?php if ($owner && $t['redirect_url']): ?><a class="btn btn-primary" href="<?= e($t['redirect_url']) ?>">Lanjutkan Pembayaran</a><?php endif; ?>
          <?= post_button(url('bayar', ['a' => 'cek', 'id' => $id]), 'Cek Status Pembayaran', 'btn') ?>
        </div>
        <p class="muted small">Status diperbarui otomatis begitu pembayaran diterima. Bila sudah membayar tetapi status belum berubah, tekan <em>Cek Status Pembayaran</em>.</p>
      <?php else: ?>
        <p>Tagihan ini <?= e(mb_strtolower($t['status'])) ?>. <?= $owner ? 'Silakan buat tagihan baru dari halaman Iuran Saya.' : '' ?></p>
        <?= post_button(url('bayar', ['a' => 'cek', 'id' => $id]), 'Cek Ulang ke Midtrans', 'btn btn-sm') ?>
      <?php endif; ?>
    </div>

  <?php else: /* manual */ ?>
    <?php if (can('iuran.edit') && $t['status'] === 'Menunggu Verifikasi'): ?>
      <div class="card">
        <h2>Verifikasi Pembayaran</h2>
        <p>Cocokkan bukti dengan mutasi rekening / riwayat QRIS RT sebesar <strong><?= rupiah($t['total']) ?></strong>.</p>
        <?php if ($t['bukti_file']): ?><a href="<?= e(url('bayar', ['a' => 'bukti_file', 'id' => $id])) ?>" target="_blank"><img class="bukti" src="<?= e(url('bayar', ['a' => 'bukti_file', 'id' => $id])) ?>" alt="Bukti pembayaran"></a><?php endif; ?>
        <dl class="dl"><dt>Dibayar via</dt><dd><?= e($t['dibayar_via'] ?: '-') ?></dd><dt>Diunggah</dt><dd><?= tgl_jam($t['updated_at']) ?></dd><?php if ($t['catatan_warga']): ?><dt>Catatan warga</dt><dd><?= nl2p($t['catatan_warga']) ?></dd><?php endif; ?></dl>
        <form method="post" action="<?= e(url('bayar', ['a' => 'terima', 'id' => $id])) ?>" class="form" data-confirm="Terima pembayaran ini? Iuran akan ditandai lunas dan kas bertambah.">
          <?= csrf_field() ?>
          <div class="grid g2">
            <label>Tanggal dana diterima <input type="date" name="tanggal" required max="<?= date('Y-m-d') ?>" value="<?= e(substr((string) $t['updated_at'], 0, 10)) ?>"></label>
            <label>Catatan (opsional) <input name="catatan"></label>
          </div>
          <button class="btn btn-primary">✓ Terima &amp; Tandai Lunas</button>
        </form>
        <form method="post" action="<?= e(url('bayar', ['a' => 'tolak', 'id' => $id])) ?>" class="form mt">
          <?= csrf_field() ?>
          <label>Alasan penolakan <input name="alasan" required placeholder="Mis. nominal tidak sesuai / dana belum masuk"></label>
          <button class="btn btn-danger-ghost">Tolak</button>
        </form>
      </div>
    <?php elseif ($t['status'] === 'Menunggu Verifikasi'): ?>
      <div class="card">
        <h2>Menunggu Verifikasi</h2>
        <p>Bukti pembayaran sudah diterima pada <?= tgl_jam($t['updated_at']) ?>. Bendahara akan mencocokkan dengan dana yang masuk; status iuran berubah menjadi lunas setelah disetujui.</p>
        <?php if ($t['bukti_file']): ?><img class="bukti" src="<?= e(url('bayar', ['a' => 'bukti_file', 'id' => $id])) ?>" alt="Bukti pembayaran"><?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($owner && in_array($t['status'], ['Menunggu Pembayaran', 'Kedaluwarsa', 'Menunggu Verifikasi'], true)): ?>
      <div class="card pay-box">
        <?php if ($t['status'] !== 'Menunggu Verifikasi'): ?>
          <h2>Bayar <?= rupiah($t['total']) ?></h2>
          <?php if ($t['status'] === 'Kedaluwarsa'): ?><p class="alert alert-info small">Batas waktu tagihan sudah lewat. Bila Anda sudah membayar, tetap unggah buktinya di bawah.</p><?php endif; ?>
          <?php if ($payload): ?>
            <div class="qr" data-qris="<?= e(qris_with_amount($payload, (int) $t['total'])) ?>" role="img" aria-label="Kode QRIS pembayaran"></div>
            <p class="center"><strong><?= e(qris_tag($payload, '59')) ?></strong><br><small class="muted">Nominal <?= rupiah($t['total']) ?> sudah tertera otomatis saat dipindai.</small></p>
            <p class="center"><button type="button" class="btn btn-sm" data-qris-download="qris-<?= e($t['kode']) ?>">Simpan Gambar QR</button></p>
          <?php elseif (setting('qris_img')): ?>
            <img class="qr-img" src="<?= e(url('bayar', ['a' => 'qris_img'])) ?>" alt="QRIS RT">
            <p class="center small">Pindai QRIS lalu ketik nominal <strong><?= rupiah($t['total']) ?></strong> persis.</p>
          <?php endif; ?>
          <?php if (trim(setting('pay_info_rekening')) !== ''): ?>
            <div class="rekening"><strong>Atau transfer ke:</strong><br><?= nl2p(setting('pay_info_rekening')) ?></div>
          <?php endif; ?>
          <ol class="steps small">
            <li>Pindai QRIS dengan aplikasi m-banking / e-wallet apa pun<?= trim(setting('pay_info_rekening')) !== '' ? ', atau transfer ke rekening di atas' : '' ?>.</li>
            <li>Bayar tepat <strong><?= rupiah($t['total']) ?></strong>, lalu simpan tangkapan layar bukti.</li>
            <li>Unggah bukti di bawah ini.</li>
          </ol>
        <?php else: ?>
          <h2>Ganti Bukti</h2>
          <p class="muted small">Salah unggah? Kirim ulang bukti yang benar.</p>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" action="<?= e(url('bayar', ['a' => 'bukti', 'id' => $id])) ?>" class="form">
          <?= csrf_field() ?>
          <label>Bukti pembayaran (foto / tangkapan layar) <input type="file" name="bukti" accept="image/png,image/jpeg,image/webp" required></label>
          <div class="grid g2">
            <label>Dibayar via <select name="dibayar_via"><?= options(DIBAYAR_VIA, $t['dibayar_via'] ?: 'QRIS') ?></select></label>
            <label>Catatan (opsional) <input name="catatan_warga" maxlength="300" value="<?= e($t['catatan_warga']) ?>"></label>
          </div>
          <button class="btn btn-primary btn-block">Kirim Bukti Pembayaran</button>
        </form>
      </div>
    <?php elseif (!in_array($t['status'], TAGIHAN_AKTIF, true)): ?>
      <div class="card"><p>Tagihan ini <?= e(mb_strtolower($t['status'])) ?>.<?= $owner ? ' Silakan buat tagihan baru dari halaman <a href="' . e(url('iuran')) . '">Iuran Saya</a>.' : '' ?></p></div>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</div>
<?php
    layout_end();
    exit;
}

// ================================================================ daftar
$statusList = ['Menunggu Verifikasi', 'Menunggu Pembayaran', 'Lunas', 'Ditolak', 'Kedaluwarsa', 'Dibatalkan', 'Gagal'];

if (!can('iuran.view')) {
    // Riwayat tagihan milik keluarga sendiri.
    $kkId = (int) ($u['kk_id'] ?? 0);
    $rows = $kkId ? all('SELECT * FROM tagihan_online WHERE kk_id = ? ORDER BY id DESC LIMIT 100', [$kkId]) : [];
    layout_start('Tagihan Online Saya', '<a class="btn btn-primary" href="' . e(url('iuran')) . '">+ Bayar Iuran</a>');
    ?>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Kode</th><th>Tanggal</th><th>Rincian</th><th class="right">Total</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><a href="<?= e(url('bayar', ['a' => 'detail', 'id' => $r['id']])) ?>"><?= e($r['kode']) ?></a></td><td><?= tgl_jam($r['created_at']) ?></td>
        <td class="small"><?= e(tagihan_rincian((int) $r['id'])) ?></td><td class="right"><?= rupiah($r['total']) ?></td><td><?= status_badge($r['status']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="muted center">Belum ada tagihan online. Pilih bulan yang ingin dibayar di halaman <a href="<?= e(url('iuran')) ?>">Iuran Saya</a>.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php
    layout_end();
    exit;
}

$status = query('status', jumlah_perlu_verifikasi() ? 'Menunggu Verifikasi' : '');
if ($status !== '' && !in_array($status, $statusList, true)) {
    $status = '';
}
$where = $status !== '' ? 'WHERE t.status = ?' : '';
$params = $status !== '' ? [$status] : [];
$pg = paginate((int) val("SELECT COUNT(*) FROM tagihan_online t $where", $params), 25);
$rows = all("SELECT t.*, k.alamat FROM tagihan_online t JOIN kk k ON k.id = t.kk_id $where ORDER BY CASE t.status WHEN 'Menunggu Verifikasi' THEN 0 ELSE 1 END, t.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}", $params);
$bulanIni = (int) val("SELECT COALESCE(SUM(subtotal),0) FROM tagihan_online WHERE status='Lunas' AND substr(paid_at,1,7) = ?", [date('Y-m')]);
$jmlBulanIni = (int) val("SELECT COUNT(*) FROM tagihan_online WHERE status='Lunas' AND substr(paid_at,1,7) = ?", [date('Y-m')]);

$actions = can('iuran.edit') ? '<a class="btn" href="' . e(url('bayar', ['a' => 'pengaturan'])) . '">Pengaturan</a>' : '';
layout_start('Pembayaran Online', $actions);
if (!pay_enabled()) {
    echo '<div class="alert alert-info">Pembayaran online belum aktif. ' . (can('iuran.edit') ? '<a href="' . e(url('bayar', ['a' => 'pengaturan'])) . '">Aktifkan QRIS / transfer atau Midtrans</a> agar warga bisa membayar iuran dari HP.' : 'Hubungi bendahara untuk mengaktifkannya.') . '</div>';
}
?>
<div class="stats">
  <a class="stat <?= jumlah_perlu_verifikasi() ? 'attn' : '' ?>" href="<?= e(url('bayar', ['status' => 'Menunggu Verifikasi'])) ?>"><span>Perlu Verifikasi</span><strong><?= jumlah_perlu_verifikasi() ?></strong><small>bukti QRIS / transfer</small></a>
  <div class="stat"><span>Lunas <?= e(periode_label(date('Y-m'))) ?></span><strong><?= rupiah($bulanIni) ?></strong><small><?= $jmlBulanIni ?> tagihan online</small></div>
  <div class="stat"><span>Metode Aktif</span><strong class="small-strong"><?= e(implode(' + ', array_filter([pay_manual_on() ? 'QRIS/Transfer' : '', pay_midtrans_on() ? 'Midtrans' . (midtrans_production() ? '' : ' (sandbox)') : ''])) ?: '—') ?></strong><small>dapat diubah di Pengaturan</small></div>
</div>
<form class="filters" method="get">
  <input type="hidden" name="p" value="bayar">
  <select name="status" onchange="this.form.submit()"><option value="">Semua status</option><?= options($statusList, $status) ?></select>
</form>
<div class="card">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Kode</th><th>Tanggal</th><th>Keluarga</th><th>Rincian</th><th>Metode</th><th class="right">Total</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="nowrap"><?= e($r['kode']) ?></td>
        <td class="nowrap small"><?= tgl_jam($r['created_at']) ?></td>
        <td><?= e(kepala_keluarga((int) $r['kk_id'])) ?><br><small class="muted"><?= e($r['alamat']) ?></small></td>
        <td class="small"><?= e(tagihan_rincian((int) $r['id'])) ?></td>
        <td class="small"><?= $r['metode'] === 'midtrans' ? 'Midtrans' : 'QRIS/Transfer' ?><?= $r['dibayar_via'] ? '<br><span class="muted">' . e($r['dibayar_via']) . '</span>' : '' ?></td>
        <td class="right nowrap"><?= rupiah($r['total']) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td class="right"><a class="btn btn-sm <?= $r['status'] === 'Menunggu Verifikasi' && can('iuran.edit') ? 'btn-primary' : '' ?>" href="<?= e(url('bayar', ['a' => 'detail', 'id' => $r['id']])) ?>"><?= $r['status'] === 'Menunggu Verifikasi' && can('iuran.edit') ? 'Verifikasi' : 'Detail' ?></a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted center">Tidak ada tagihan<?= $status ? ' dengan status ' . e($status) : '' ?>.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= pager($pg) ?>
</div>
<?php
layout_end();
