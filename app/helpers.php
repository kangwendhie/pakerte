<?php
declare(strict_types=1);

/* ------------------------------------------------------------------ DB */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $path = $GLOBALS['config']['db_path'];
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function insert(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql = sprintf(
        'INSERT INTO %s (%s) VALUES (%s)',
        $table,
        implode(',', $cols),
        implode(',', array_map(fn($c) => ':' . $c, $cols))
    );
    q($sql, $data);
    return (int) db()->lastInsertId();
}

function update(string $table, array $data, int $id): void
{
    $sets = implode(',', array_map(fn($c) => "$c = :$c", array_keys($data)));
    $data['__id'] = $id;
    q("UPDATE $table SET $sets WHERE id = :__id", $data);
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/* ------------------------------------------------------------ Settings */

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null || $key === '__reset') {
        $cache = [];
        foreach (all('SELECT key, value FROM settings') as $r) {
            $cache[$r['key']] = (string) $r['value'];
        }
        if ($key === '__reset') {
            return '';
        }
    }
    return $cache[$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    q('INSERT INTO settings(key, value) VALUES(?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
    setting('__reset'); // agar pembacaan berikutnya dalam request yang sama memakai nilai baru
}

function rt_label(): string
{
    return 'RT ' . setting('rt', '00') . ' / RW ' . setting('rw', '00');
}

/* ---------------------------------------------------------------- HTTP */

function e($s): string
{
    return htmlspecialchars((string) ($s ?? ''), ENT_QUOTES, 'UTF-8');
}

function url(string $page, array $params = []): string
{
    return 'index.php?' . http_build_query(['p' => $page] + $params);
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function back(string $fallback): never
{
    redirect($fallback);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function query(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function qint(string $key, int $default = 0): int
{
    $v = $_GET[$key] ?? $_POST[$key] ?? $default;
    return is_numeric($v) ? (int) $v : $default;
}

function money_input(string $key): int
{
    return (int) preg_replace('/\D/', '', input($key, '0'));
}

function nullable(string $v): ?string
{
    return $v === '' ? null : $v;
}

function valid_date(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** Simpan input lama agar form tidak kosong setelah validasi gagal. */
function keep_old(): void
{
    $_SESSION['old'] = $_POST;
    unset($_SESSION['old']['_csrf']);
}

function old(string $key, $default = '')
{
    static $old = null;
    if ($old === null) {
        $old = $_SESSION['old'] ?? [];
        unset($_SESSION['old']);
    }
    return $old[$key] ?? $default;
}

/* ---------------------------------------------------------------- CSRF */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        flash('error', 'Sesi formulir kedaluwarsa. Silakan coba lagi.');
        redirect(url(query('p', 'dashboard')));
    }
}

/* ---------------------------------------------------------- Formatting */

const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const BULAN_PENDEK = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const HARI = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

function rupiah($n): string
{
    $n = (int) $n;
    return ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs($n), 0, ',', '.');
}

function tgl(?string $date, bool $withDay = false): string
{
    if (!$date) {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return e($date);
    }
    $s = date('j', $ts) . ' ' . BULAN[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    if ($withDay) {
        $s = HARI[(int) date('N', $ts)] . ', ' . $s;
    }
    return $s;
}

function tgl_jam(?string $dt): string
{
    if (!$dt) {
        return '-';
    }
    return tgl($dt) . ' ' . date('H:i', strtotime($dt));
}

function periode_label(string $ym): string
{
    [$y, $m] = array_map('intval', explode('-', $ym) + [0, 1]);
    return (BULAN[$m] ?? '?') . ' ' . $y;
}

function romawi(int $m): string
{
    return [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$m] ?? '';
}

function umur(?string $tglLahir): ?int
{
    if (!$tglLahir || !valid_date($tglLahir)) {
        return null;
    }
    return (new DateTime($tglLahir))->diff(new DateTime('today'))->y;
}

function options(array $items, $selected, bool $assoc = false): string
{
    $html = '';
    foreach ($items as $k => $label) {
        $value = $assoc ? $k : $label;
        $sel = ((string) $value === (string) $selected) ? ' selected' : '';
        $html .= '<option value="' . e($value) . '"' . $sel . '>' . e($label) . '</option>';
    }
    return $html;
}

function badge(string $text, string $tone = ''): string
{
    $map = [
        'Aktif' => 'green', 'Disetujui' => 'green', 'Selesai' => 'green', 'Masuk' => 'green', 'Lunas' => 'green', 'Baik' => 'green',
        'Diajukan' => 'amber', 'Diproses' => 'amber', 'Baru' => 'blue', 'Rusak Ringan' => 'amber', 'Menginap' => 'blue',
        'Ditolak' => 'red', 'Keluar' => 'red', 'Meninggal' => 'gray', 'Pindah' => 'gray', 'Rusak Berat' => 'red', 'Hilang' => 'red', 'Belum' => 'red',
    ];
    $tone = $tone ?: ($map[$text] ?? 'gray');
    return '<span class="badge badge-' . e($tone) . '">' . e($text) . '</span>';
}

function excerpt(string $s, int $len = 140): string
{
    $s = trim(preg_replace('/\s+/', ' ', strip_tags($s)));
    return mb_strlen($s) > $len ? mb_substr($s, 0, $len) . '…' : $s;
}

function nl2p(string $s): string
{
    return nl2br(e($s));
}

/* ---------------------------------------------------------- Pagination */

function paginate(int $total, int $perPage = 20): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, qint('hal', 1)), $pages);
    return ['page' => $page, 'pages' => $pages, 'per' => $perPage, 'offset' => ($page - 1) * $perPage, 'total' => $total];
}

function pager(array $pg): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    $params = $_GET;
    $html = '<nav class="pager">';
    for ($i = 1; $i <= $pg['pages']; $i++) {
        if ($pg['pages'] > 10 && abs($i - $pg['page']) > 2 && $i !== 1 && $i !== $pg['pages']) {
            if (abs($i - $pg['page']) === 3) {
                $html .= '<span>…</span>';
            }
            continue;
        }
        $params['hal'] = $i;
        $cls = $i === $pg['page'] ? ' class="active"' : '';
        $html .= '<a' . $cls . ' href="index.php?' . e(http_build_query($params)) . '">' . $i . '</a>';
    }
    return $html . '</nav>';
}

/* -------------------------------------------------------------- Misc */

function log_activity(string $aksi, string $detail = ''): void
{
    $u = current_user();
    insert('activity_log', [
        'user_id'    => $u['id'] ?? null,
        'aksi'       => $aksi,
        'detail'     => mb_substr($detail, 0, 500),
        'ip'         => $_SERVER['REMOTE_ADDR'] ?? '',
        'created_at' => now(),
    ]);
}

function csv_download(string $filename, array $header, iterable $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
    fputcsv($out, $header, ';');
    foreach ($rows as $r) {
        // Cegah CSV/formula injection saat dibuka di spreadsheet.
        $r = array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, array_values($r));
        fputcsv($out, $r, ';');
    }
    fclose($out);
    exit;
}

function not_found(): never
{
    http_response_code(404);
    layout_start('Tidak ditemukan');
    echo '<div class="card empty"><h2>404</h2><p>Halaman atau data tidak ditemukan.</p><a class="btn" href="index.php">Kembali ke Beranda</a></div>';
    layout_end();
    exit;
}

/* ------------------------------------------------------- Master data */

const AGAMA = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu', 'Kepercayaan Lain'];
const PENDIDIKAN = ['Tidak/Belum Sekolah', 'Belum Tamat SD', 'SD/Sederajat', 'SMP/Sederajat', 'SMA/Sederajat', 'D1/D2', 'D3', 'S1/D4', 'S2', 'S3'];
const STATUS_KAWIN = ['Belum Kawin', 'Kawin', 'Cerai Hidup', 'Cerai Mati'];
const HUBUNGAN = ['Kepala Keluarga', 'Istri', 'Suami', 'Anak', 'Menantu', 'Cucu', 'Orang Tua', 'Mertua', 'Famili Lain', 'Pembantu', 'Lainnya'];
const GOL_DARAH = ['-', 'A', 'B', 'AB', 'O'];
const STATUS_TINGGAL = ['Tetap', 'Kontrak', 'Kos'];
const STATUS_RUMAH = ['Milik Sendiri', 'Kontrak/Sewa', 'Kos', 'Menumpang', 'Lainnya'];
const JENIS_SURAT = [
    'Surat Pengantar KTP',
    'Surat Pengantar Kartu Keluarga',
    'Surat Pengantar SKCK',
    'Surat Keterangan Domisili',
    'Surat Keterangan Usaha',
    'Surat Keterangan Tidak Mampu',
    'Surat Pengantar Nikah',
    'Surat Keterangan Kematian',
    'Surat Keterangan Pindah',
    'Surat Pengantar Lainnya',
];
const KATEGORI_KAS_MASUK = ['Iuran', 'Donasi', 'Sumbangan Kegiatan', 'Bantuan Pemerintah', 'Sewa Inventaris', 'Lainnya'];
const KATEGORI_KAS_KELUAR = ['Kebersihan', 'Keamanan', 'Kegiatan', 'Sosial/Duka', 'Perbaikan Fasilitas', 'ATK & Administrasi', 'Listrik & Air', 'Lainnya'];
const KATEGORI_PENGADUAN = ['Keamanan', 'Kebersihan', 'Infrastruktur', 'Sosial', 'Administrasi', 'Lainnya'];
const KONDISI_BARANG = ['Baik', 'Rusak Ringan', 'Rusak Berat', 'Hilang'];
