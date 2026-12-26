<?php
declare(strict_types=1);

/*
 * Pembayaran iuran online.
 *
 * Dua jalur yang bisa diaktifkan bersamaan:
 *  - "manual"   : warga membayar ke QRIS statis / rekening RT, mengunggah bukti,
 *                 lalu bendahara memverifikasi. Tanpa biaya & tanpa akun gateway.
 *                 Bila kode QRIS statis tersimpan, aplikasi membuat QRIS dengan
 *                 nominal otomatis sehingga warga tidak perlu mengetik jumlah.
 *  - "midtrans" : payment gateway Midtrans Snap (QRIS, e-wallet, virtual account).
 *                 Status lunas otomatis lewat notifikasi (webhook) atau cek status.
 */

const TAGIHAN_AKTIF = ['Menunggu Pembayaran', 'Menunggu Verifikasi'];
const DIBAYAR_VIA = ['QRIS', 'Transfer Bank', 'E-Wallet'];

/* ------------------------------------------------------------ Pengaturan */

function pay_manual_on(): bool
{
    return setting('pay_manual', '0') === '1';
}

function pay_midtrans_on(): bool
{
    return setting('pay_midtrans', '0') === '1' && midtrans_server_key() !== '';
}

function pay_enabled(): bool
{
    return pay_manual_on() || pay_midtrans_on();
}

/** Server key boleh disimpan di config.php (lebih aman) atau di pengaturan aplikasi. */
function midtrans_server_key(): string
{
    $cfg = (string) ($GLOBALS['config']['midtrans_server_key'] ?? '');
    return $cfg !== '' ? $cfg : setting('midtrans_server_key');
}

function midtrans_key_from_config(): bool
{
    return (string) ($GLOBALS['config']['midtrans_server_key'] ?? '') !== '';
}

function midtrans_production(): bool
{
    if (isset($GLOBALS['config']['midtrans_production'])) {
        return (bool) $GLOBALS['config']['midtrans_production'];
    }
    return setting('midtrans_mode', 'sandbox') === 'production';
}

function midtrans_snap_endpoint(): string
{
    return $GLOBALS['config']['midtrans_snap_url']
        ?? (midtrans_production() ? 'https://app.midtrans.com/snap/v1/transactions' : 'https://app.sandbox.midtrans.com/snap/v1/transactions');
}

function midtrans_api_base(): string
{
    return rtrim($GLOBALS['config']['midtrans_api_url']
        ?? (midtrans_production() ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com'), '/');
}

/** Biaya layanan gateway yang dibebankan ke warga (0 bila ditanggung kas RT). */
function biaya_layanan(int $subtotal): int
{
    $tetap = (int) preg_replace('/\D/', '', setting('pay_biaya_tetap', '0'));
    $persen = (float) str_replace(',', '.', setting('pay_biaya_persen', '0'));
    $persen = max(0.0, min(10.0, $persen));
    return $tetap + (int) ceil($subtotal * $persen / 100);
}

/** URL dasar aplikasi (untuk callback & webhook). Dapat ditetapkan lewat config.php → 'base_url'. */
function app_base_url(): string
{
    $cfg = rtrim((string) ($GLOBALS['config']['base_url'] ?? ''), '/');
    if ($cfg !== '') {
        return $cfg;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$|^\[[0-9a-fA-F:]+\](:\d+)?$/', $host)) {
        $host = 'localhost';
    }
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function is_public_https(string $baseUrl): bool
{
    $host = (string) parse_url($baseUrl, PHP_URL_HOST);
    return str_starts_with($baseUrl, 'https://') && $host !== '' && $host !== 'localhost'
        && !preg_match('/^(127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $host);
}

/* ----------------------------------------------------------------- QRIS */

/** CRC16/CCITT-FALSE sesuai spesifikasi EMVCo QR (tag 63). */
function qris_crc16(string $s): string
{
    $crc = 0xFFFF;
    $len = strlen($s);
    for ($i = 0; $i < $len; $i++) {
        $crc ^= ord($s[$i]) << 8;
        for ($b = 0; $b < 8; $b++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
            $crc &= 0xFFFF;
        }
    }
    return sprintf('%04X', $crc);
}

/** Pecah payload QRIS menjadi daftar [tag, nilai]. Null bila formatnya rusak. */
function qris_parse(string $payload): ?array
{
    $out = [];
    $i = 0;
    $len = strlen($payload);
    while ($i < $len) {
        if ($i + 4 > $len) {
            return null;
        }
        $tag = substr($payload, $i, 2);
        $n = substr($payload, $i + 2, 2);
        if (!ctype_digit($tag) || !ctype_digit($n) || $i + 4 + (int) $n > $len) {
            return null;
        }
        $out[] = [$tag, substr($payload, $i + 4, (int) $n)];
        $i += 4 + (int) $n;
    }
    return $out;
}

function qris_valid(string $payload): bool
{
    $payload = trim($payload);
    if (!str_starts_with($payload, '000201') || strlen($payload) < 30 || strlen($payload) > 512) {
        return false;
    }
    $tlv = qris_parse($payload);
    if (!$tlv || end($tlv)[0] !== '63') {
        return false;
    }
    return strtoupper(substr($payload, -4)) === qris_crc16(substr($payload, 0, -4));
}

function qris_tag(string $payload, string $tag): string
{
    foreach (qris_parse($payload) ?? [] as [$t, $v]) {
        if ($t === $tag) {
            return $v;
        }
    }
    return '';
}

/**
 * Ubah QRIS statis menjadi QRIS dengan nominal tetap (tag 54), sehingga
 * aplikasi bank/e-wallet langsung menampilkan jumlah yang harus dibayar.
 */
function qris_with_amount(string $payload, int $amount): string
{
    $tlv = qris_parse(trim($payload)) ?? [];
    $out = '';
    $inserted = false;
    foreach ($tlv as [$tag, $value]) {
        // Buang CRC lama, nominal lama, dan indikator tip/biaya (55-57).
        if (in_array($tag, ['54', '55', '56', '57', '63'], true)) {
            continue;
        }
        if ($tag === '01') {
            $value = '12'; // 12 = QR dinamis (nominal ditetapkan)
        }
        if (!$inserted && (int) $tag > 54) {
            $out .= '54' . sprintf('%02d', strlen((string) $amount)) . $amount;
            $inserted = true;
        }
        $out .= $tag . sprintf('%02d', strlen($value)) . $value;
    }
    if (!$inserted) {
        $out .= '54' . sprintf('%02d', strlen((string) $amount)) . $amount;
    }
    $out .= '6304';
    return $out . qris_crc16($out);
}

/* -------------------------------------------------------------- Upload */

function upload_dir(string $sub = ''): string
{
    $dir = dirname($GLOBALS['config']['db_path']) . '/uploads' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

/**
 * Simpan gambar unggahan (JPG/PNG/WebP) ke folder data/uploads/<sub>.
 * @return array{0:string,1:string}|string [nama file, mime] atau pesan galat.
 */
function save_image_upload(?array $f, string $sub, int $maxBytes = 4 * 1024 * 1024): array|string
{
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return 'Pilih file gambar terlebih dahulu.';
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        return in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'Ukuran file terlalu besar.' : 'Gagal mengunggah file. Coba lagi.';
    }
    if ($f['size'] > $maxBytes) {
        return 'Ukuran file maksimal ' . round($maxBytes / 1048576) . ' MB.';
    }
    $info = @getimagesize($f['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
    if (!$info || !$ext) {
        return 'File harus berupa gambar JPG, PNG, atau WebP.';
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], upload_dir($sub) . '/' . $name)) {
        return 'Gagal menyimpan file. Pastikan folder data/ dapat ditulisi.';
    }
    return [$name, $info['mime']];
}

function send_stored_file(string $path, string $mime): never
{
    if (!is_file($path)) {
        not_found();
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline');
    header('Cache-Control: private, max-age=3600');
    header("Content-Security-Policy: default-src 'none'");
    readfile($path);
    exit;
}

/* ------------------------------------------------------------- Midtrans */

/**
 * Panggil API Midtrans. Mengembalikan [kode HTTP, body JSON|null, pesan galat].
 */
function midtrans_http(string $method, string $url, ?array $body = null, array $extraHeaders = []): array
{
    $headers = array_merge([
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Basic ' . base64_encode(midtrans_server_key() . ':'),
    ], $extraHeaders);
    $payload = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 25,
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = $res === false ? curl_error($ch) : '';
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $payload ?? '',
            'timeout' => 25, 'ignore_errors' => true,
        ]]);
        $res = @file_get_contents($url, false, $ctx);
        $code = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $code = (int) $m[1];
            }
        }
        $err = $res === false ? 'Tidak dapat terhubung ke Midtrans.' : '';
    }
    if ($res === false || $res === '') {
        error_log('Midtrans ' . $method . ' ' . $url . ' gagal: ' . $err);
        return [0, null, $err ?: 'Tidak ada respons dari Midtrans.'];
    }
    $json = json_decode((string) $res, true);
    return [$code, is_array($json) ? $json : null, ''];
}

function midtrans_error_message(int $code, ?array $json, string $err): string
{
    if ($err !== '') {
        return 'Gagal terhubung ke Midtrans: ' . $err;
    }
    if ($code === 401) {
        return 'Server key Midtrans ditolak. Periksa server key dan mode (sandbox/production) di pengaturan.';
    }
    $msg = $json['error_messages'][0] ?? $json['status_message'] ?? ('HTTP ' . $code);
    return 'Midtrans menolak permintaan: ' . $msg;
}

/** Status transaksi dari API Midtrans. Null bila gagal dihubungi atau transaksi belum ada. */
function midtrans_status(string $orderId): ?array
{
    [$code, $json] = midtrans_http('GET', midtrans_api_base() . '/v2/' . rawurlencode($orderId) . '/status');
    if (!$json || ($json['status_code'] ?? '') === '404' || empty($json['transaction_status'])) {
        return null;
    }
    return $json;
}

function midtrans_signature_ok(array $n): bool
{
    $sig = (string) ($n['signature_key'] ?? '');
    if ($sig === '' || midtrans_server_key() === '') {
        return false;
    }
    $calc = hash('sha512', ($n['order_id'] ?? '') . ($n['status_code'] ?? '') . ($n['gross_amount'] ?? '') . midtrans_server_key());
    return hash_equals($calc, $sig);
}

function midtrans_enabled_payments(): ?array
{
    return match (setting('midtrans_metode', 'semua')) {
        'qris'    => ['other_qris', 'gopay', 'shopeepay'],
        'qris_va' => ['other_qris', 'gopay', 'shopeepay', 'bca_va', 'bni_va', 'bri_va', 'permata_va', 'cimb_va', 'echannel', 'other_va'],
        default   => null, // semua metode yang aktif di akun Midtrans
    };
}

function payment_type_label(?string $type, array $s = []): string
{
    $bank = (string) ($s['va_numbers'][0]['bank'] ?? (isset($s['permata_va_number']) ? 'permata' : ''));
    $bank = strtoupper($bank);
    return match ((string) $type) {
        'qris'          => 'QRIS',
        'gopay'         => 'GoPay',
        'shopeepay'     => 'ShopeePay',
        'bank_transfer' => 'Virtual Account' . ($bank ? ' ' . $bank : ''),
        'echannel'      => 'Mandiri Bill',
        'cstore'        => 'Gerai ' . ucfirst((string) ($s['store'] ?? 'retail')),
        'credit_card'   => 'Kartu Kredit',
        ''              => '-',
        default         => ucwords(str_replace('_', ' ', (string) $type)),
    };
}

/* --------------------------------------------------------------- Tagihan */

function tagihan_kode(): string
{
    return 'IUR-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

/** Tandai tagihan yang lewat batas waktu. Pembayaran yang tetap masuk setelahnya tetap diterima. */
function tagihan_expire_stale(): void
{
    q("UPDATE tagihan_online SET status = 'Kedaluwarsa', updated_at = ? WHERE status = 'Menunggu Pembayaran' AND expires_at IS NOT NULL AND expires_at < ?", [now(), now()]);
}

/** Periode yang sedang dalam proses pembayaran online: ["jenisId|periode" => kode tagihan]. */
function periode_dalam_proses(int $kkId, ?int $exceptTagihan = null): array
{
    $rows = all(
        'SELECT i.jenis_iuran_id, i.periode, t.kode FROM tagihan_item i JOIN tagihan_online t ON t.id = i.tagihan_id
         WHERE t.kk_id = ? AND t.status IN (' . implode(',', array_fill(0, count(TAGIHAN_AKTIF), '?')) . ') AND t.id != ?',
        array_merge([$kkId], TAGIHAN_AKTIF, [$exceptTagihan ?? 0])
    );
    $map = [];
    foreach ($rows as $r) {
        $map[$r['jenis_iuran_id'] . '|' . $r['periode']] = $r['kode'];
    }
    return $map;
}

function periode_valid_for(array $jenis, string $periode): bool
{
    $minY = (int) date('Y') - 5;
    $maxY = (int) date('Y') + 1;
    if ($jenis['periode'] === 'Tahunan') {
        return (bool) preg_match('/^\d{4}$/', $periode) && (int) $periode >= $minY && (int) $periode <= $maxY;
    }
    if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $periode, $m)) {
        return false;
    }
    return (int) $m[1] >= $minY && (int) $m[1] <= $maxY;
}

function kepala_keluarga(int $kkId): string
{
    return (string) (val("SELECT nama FROM warga WHERE kk_id = ? AND status='Aktif' ORDER BY hubungan_keluarga != 'Kepala Keluarga' LIMIT 1", [$kkId])
        ?: val('SELECT no_kk FROM kk WHERE id = ?', [$kkId]) ?: '-');
}

function periode_singkat(string $p): string
{
    return strlen($p) === 4 ? $p : BULAN_PENDEK[(int) substr($p, 5, 2)] . ' ' . substr($p, 0, 4);
}

/** Ringkasan rincian tagihan, mis. "Kebersihan: Jan 2026, Feb 2026; Keamanan: Jan 2026". */
function tagihan_rincian(int $tagihanId): string
{
    $by = [];
    foreach (all('SELECT i.periode, j.nama FROM tagihan_item i JOIN jenis_iuran j ON j.id = i.jenis_iuran_id WHERE i.tagihan_id = ? ORDER BY j.nama, i.periode', [$tagihanId]) as $r) {
        $by[$r['nama']][] = periode_singkat($r['periode']);
    }
    return implode('; ', array_map(fn($n, $ps) => $n . ': ' . implode(', ', $ps), array_keys($by), $by));
}

/**
 * Buat tagihan dari daftar item ["jenisId|periode", ...].
 * @return array|string baris tagihan, atau pesan galat untuk ditampilkan.
 */
function tagihan_buat(array $user, int $kkId, array $keys, string $metode): array|string
{
    if (!in_array($metode, ['manual', 'midtrans'], true) || ($metode === 'manual' && !pay_manual_on()) || ($metode === 'midtrans' && !pay_midtrans_on())) {
        return 'Metode pembayaran tidak tersedia.';
    }
    tagihan_expire_stale();
    $jenisAll = [];
    foreach (all('SELECT * FROM jenis_iuran WHERE aktif = 1') as $j) {
        $jenisAll[(int) $j['id']] = $j;
    }
    $paid = [];
    foreach (all('SELECT jenis_iuran_id, periode FROM pembayaran_iuran WHERE kk_id = ?', [$kkId]) as $p) {
        $paid[$p['jenis_iuran_id'] . '|' . $p['periode']] = true;
    }
    $proses = periode_dalam_proses($kkId);

    $items = [];
    foreach (array_unique(array_filter($keys, 'is_string')) as $key) {
        [$jid, $per] = array_pad(explode('|', $key, 2), 2, '');
        $jenis = $jenisAll[(int) $jid] ?? null;
        if (!$jenis || !periode_valid_for($jenis, $per)) {
            continue;
        }
        $k = (int) $jid . '|' . $per;
        if (isset($paid[$k])) {
            return 'Sebagian periode yang dipilih sudah lunas. Muat ulang halaman.';
        }
        if (isset($proses[$k])) {
            return 'Periode ' . periode_singkat($per) . ' sedang dalam proses pembayaran (' . $proses[$k] . ').';
        }
        if ((int) $jenis['nominal'] <= 0) {
            continue;
        }
        $items[] = ['jenis' => $jenis, 'periode' => $per, 'jumlah' => (int) $jenis['nominal']];
    }
    if (!$items) {
        return 'Pilih minimal satu periode iuran yang akan dibayar.';
    }
    if (count($items) > 60) {
        return 'Terlalu banyak periode dalam satu tagihan (maksimal 60).';
    }
    usort($items, fn($a, $b) => [$a['jenis']['nama'], $a['periode']] <=> [$b['jenis']['nama'], $b['periode']]);

    $subtotal = array_sum(array_column($items, 'jumlah'));
    $biaya = $metode === 'midtrans' ? biaya_layanan($subtotal) : 0;
    $total = $subtotal + $biaya;
    $jam = $metode === 'midtrans' ? 3 : max(1, min(168, (int) setting('pay_manual_jam', '24')));
    $kode = tagihan_kode();

    db()->beginTransaction();
    $id = insert('tagihan_online', [
        'kode' => $kode, 'kk_id' => $kkId, 'user_id' => $user['id'], 'metode' => $metode,
        'subtotal' => $subtotal, 'biaya' => $biaya, 'total' => $total, 'status' => 'Menunggu Pembayaran',
        'expires_at' => date('Y-m-d H:i:s', time() + $jam * 3600), 'created_at' => now(),
    ]);
    foreach ($items as $it) {
        insert('tagihan_item', ['tagihan_id' => $id, 'jenis_iuran_id' => $it['jenis']['id'], 'periode' => $it['periode'], 'jumlah' => $it['jumlah']]);
    }
    db()->commit();

    if ($metode === 'midtrans') {
        $details = [];
        foreach ($items as $it) {
            $details[] = [
                'id' => 'J' . $it['jenis']['id'] . '-' . $it['periode'],
                'price' => $it['jumlah'], 'quantity' => 1,
                'name' => mb_substr($it['jenis']['nama'] . ' ' . periode_singkat($it['periode']), 0, 50),
            ];
        }
        if ($biaya > 0) {
            $details[] = ['id' => 'BIAYA', 'price' => $biaya, 'quantity' => 1, 'name' => 'Biaya layanan pembayaran'];
        }
        $kk = one('SELECT * FROM kk WHERE id = ?', [$kkId]);
        $customer = ['first_name' => mb_substr(kepala_keluarga($kkId), 0, 100)];
        if (!empty($kk['telepon'])) {
            $customer['phone'] = preg_replace('/[^\d+]/', '', $kk['telepon']);
        }
        $base = app_base_url();
        $req = [
            'transaction_details' => ['order_id' => $kode, 'gross_amount' => $total],
            'item_details' => $details,
            'customer_details' => $customer,
            'callbacks' => ['finish' => $base . '/index.php?' . http_build_query(['p' => 'bayar', 'a' => 'detail', 'id' => $id, 'cek' => 1])],
            'expiry' => ['unit' => 'minutes', 'duration' => $jam * 60],
        ];
        if ($ep = midtrans_enabled_payments()) {
            $req['enabled_payments'] = $ep;
        }
        // Situs ber-HTTPS publik: arahkan notifikasi langsung ke webhook aplikasi ini.
        $hdr = is_public_https($base) ? ['X-Override-Notification: ' . $base . '/webhook.php'] : [];
        [$code, $json, $err] = midtrans_http('POST', midtrans_snap_endpoint(), $req, $hdr);
        if (empty($json['redirect_url']) || !in_array($code, [200, 201], true)) {
            update('tagihan_online', ['status' => 'Gagal', 'catatan_pengurus' => mb_substr(midtrans_error_message($code, $json, $err), 0, 300), 'updated_at' => now()], $id);
            return midtrans_error_message($code, $json, $err);
        }
        update('tagihan_online', ['redirect_url' => $json['redirect_url'], 'gateway_ref' => $json['token'] ?? null, 'updated_at' => now()], $id);
    }
    log_activity('bayar.buat', "Tagihan $kode " . rupiah($total) . " ($metode)");
    return one('SELECT * FROM tagihan_online WHERE id = ?', [$id]);
}

/**
 * Tandai tagihan lunas: catat pembayaran iuran per periode + satu transaksi kas masuk.
 * Aman dipanggil berulang (notifikasi ganda) — hanya diproses sekali.
 */
function tagihan_lunas(int $id, string $tanggal, string $metodeLabel, ?int $oleh = null, string $catatan = ''): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $t = one('SELECT * FROM tagihan_online WHERE id = ?', [$id]);
        if (!$t || $t['status'] === 'Lunas') {
            $pdo->rollBack();
            return false;
        }
        $st = q("UPDATE tagihan_online SET status = 'Lunas', paid_at = ?, updated_at = ?, diverifikasi_oleh = ? WHERE id = ? AND status != 'Lunas'", [now(), now(), $oleh, $id]);
        if ($st->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }
        $items = all('SELECT i.*, j.nama FROM tagihan_item i JOIN jenis_iuran j ON j.id = i.jenis_iuran_id WHERE i.tagihan_id = ?', [$id]);
        $kepala = kepala_keluarga((int) $t['kk_id']);
        $kasId = insert('kas', [
            'tanggal' => valid_date($tanggal) ? $tanggal : date('Y-m-d'), 'jenis' => 'Masuk', 'kategori' => 'Iuran',
            'uraian' => mb_substr("Iuran online {$t['kode']} — $kepala (" . tagihan_rincian($id) . ") via $metodeLabel", 0, 500),
            'jumlah' => (int) $t['subtotal'], 'user_id' => $oleh ?? $t['user_id'], 'created_at' => now(),
        ]);
        $dobel = [];
        foreach ($items as $it) {
            $ada = val('SELECT id FROM pembayaran_iuran WHERE kk_id = ? AND jenis_iuran_id = ? AND periode = ?', [$t['kk_id'], $it['jenis_iuran_id'], $it['periode']]);
            if ($ada) {
                $dobel[] = $it['nama'] . ' ' . periode_singkat($it['periode']) . ' (' . rupiah($it['jumlah']) . ')';
                continue;
            }
            insert('pembayaran_iuran', [
                'kk_id' => $t['kk_id'], 'jenis_iuran_id' => $it['jenis_iuran_id'], 'periode' => $it['periode'],
                'jumlah' => $it['jumlah'], 'tanggal_bayar' => valid_date($tanggal) ? $tanggal : date('Y-m-d'),
                'metode' => mb_substr('Online · ' . $metodeLabel, 0, 60), 'catatan' => $t['kode'],
                'kas_id' => $kasId, 'user_id' => $oleh ?? $t['user_id'], 'created_at' => now(),
            ]);
        }
        $note = trim($catatan . ($dobel ? "\nKelebihan bayar — periode berikut sudah lunas sebelumnya: " . implode(', ', $dobel) . '. Dana tetap tercatat di kas; kembalikan atau alihkan sesuai kesepakatan.' : ''));
        update('tagihan_online', ['kas_id' => $kasId, 'catatan_pengurus' => $note !== '' ? mb_substr(trim(($t['catatan_pengurus'] ?? '') . "\n" . $note), 0, 1000) : $t['catatan_pengurus']], $id);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    log_activity('bayar.lunas', "Tagihan {$t['kode']} lunas " . rupiah($t['total']) . " via $metodeLabel");
    return true;
}

/**
 * Terapkan status transaksi Midtrans (dari webhook atau API cek status) ke tagihan.
 * @return string status tagihan setelah diproses.
 */
function tagihan_terapkan_midtrans(array $t, array $s): string
{
    if (($s['order_id'] ?? '') !== $t['kode'] || $t['metode'] !== 'midtrans') {
        return $t['status'];
    }
    $ts = (string) ($s['transaction_status'] ?? '');
    $fraud = (string) ($s['fraud_status'] ?? 'accept');
    $type = (string) ($s['payment_type'] ?? '');
    $label = payment_type_label($type, $s);
    $amount = (int) round((float) ($s['gross_amount'] ?? 0));

    update('tagihan_online', ['payment_type' => $type ?: $t['payment_type'], 'dibayar_via' => $type ? $label : $t['dibayar_via'],
        'gateway_ref' => $s['transaction_id'] ?? $t['gateway_ref'], 'updated_at' => now()], (int) $t['id']);

    if ($ts === 'settlement' || ($ts === 'capture' && $fraud === 'accept')) {
        if ($amount !== (int) $t['total']) {
            update('tagihan_online', ['catatan_pengurus' => mb_substr(trim(($t['catatan_pengurus'] ?? '') . "\nPERINGATAN: nominal dari Midtrans (" . rupiah($amount) . ') berbeda dengan tagihan. Periksa di dashboard Midtrans.'), 0, 1000)], (int) $t['id']);
            log_activity('bayar.selisih', "Tagihan {$t['kode']}: nominal Midtrans $amount ≠ {$t['total']}");
            return $t['status'];
        }
        $waktu = (string) ($s['settlement_time'] ?? $s['transaction_time'] ?? '');
        tagihan_lunas((int) $t['id'], $waktu !== '' ? substr($waktu, 0, 10) : date('Y-m-d'), $label);
        return 'Lunas';
    }
    if ($t['status'] === 'Menunggu Pembayaran') {
        $new = match ($ts) {
            'expire' => 'Kedaluwarsa',
            'cancel', 'deny', 'failure' => 'Gagal',
            default => null,
        };
        if ($new) {
            update('tagihan_online', ['status' => $new, 'updated_at' => now()], (int) $t['id']);
            return $new;
        }
    }
    if (in_array($ts, ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'], true) && $t['status'] === 'Lunas'
        && !str_contains((string) $t['catatan_pengurus'], 'REFUND')) {
        update('tagihan_online', ['catatan_pengurus' => mb_substr(trim(($t['catatan_pengurus'] ?? '') . "\nREFUND: dana dikembalikan lewat Midtrans ($ts). Batalkan pembayaran iuran terkait di menu Iuran bila perlu."), 0, 1000)], (int) $t['id']);
        log_activity('bayar.refund', "Tagihan {$t['kode']}: $ts");
    }
    return $t['status'];
}

/** Sinkronkan tagihan Midtrans dengan API status. Mengembalikan pesan untuk pengguna. */
function tagihan_cek_midtrans(array $t): string
{
    if ($t['metode'] !== 'midtrans' || midtrans_server_key() === '') {
        return '';
    }
    $s = midtrans_status($t['kode']);
    if (!$s) {
        return $t['status'] === 'Lunas' ? 'Pembayaran sudah lunas.' : 'Belum ada pembayaran yang diterima untuk tagihan ini.';
    }
    $status = tagihan_terapkan_midtrans($t, $s);
    return match ($status) {
        'Lunas' => 'Pembayaran diterima. Terima kasih!',
        'Kedaluwarsa' => 'Batas waktu pembayaran sudah habis.',
        'Gagal' => 'Pembayaran gagal atau dibatalkan.',
        default => 'Menunggu pembayaran (' . payment_type_label((string) ($s['payment_type'] ?? ''), $s) . ').',
    };
}

function tagihan_bisa_diakses(array $t): bool
{
    $u = current_user();
    return can('iuran.view') || ($u && (int) ($u['kk_id'] ?? 0) === (int) $t['kk_id']);
}

function jumlah_perlu_verifikasi(): int
{
    static $n = null;
    return $n ??= (int) val("SELECT COUNT(*) FROM tagihan_online WHERE status = 'Menunggu Verifikasi'");
}
