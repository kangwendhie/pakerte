<?php
declare(strict_types=1);

/**
 * Migrasi skema database. Versi disimpan di PRAGMA user_version,
 * sehingga pembaruan aplikasi cukup menambah blok baru di bawah.
 */
function migrate(PDO $pdo): void
{
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();

    if ($version < 1) {
        $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS settings (
            key   TEXT PRIMARY KEY,
            value TEXT
        );

        CREATE TABLE IF NOT EXISTS kk (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            no_kk        TEXT NOT NULL UNIQUE,
            alamat       TEXT NOT NULL,
            blok         TEXT,
            no_rumah     TEXT,
            status_rumah TEXT,
            telepon      TEXT,
            created_at   TEXT NOT NULL,
            updated_at   TEXT
        );

        CREATE TABLE IF NOT EXISTS warga (
            id                INTEGER PRIMARY KEY AUTOINCREMENT,
            kk_id             INTEGER NOT NULL REFERENCES kk(id) ON DELETE RESTRICT,
            nik               TEXT NOT NULL UNIQUE,
            nama              TEXT NOT NULL,
            jenis_kelamin     TEXT NOT NULL CHECK (jenis_kelamin IN ('L','P')),
            tempat_lahir      TEXT,
            tanggal_lahir     TEXT,
            agama             TEXT,
            pendidikan        TEXT,
            pekerjaan         TEXT,
            status_kawin      TEXT,
            hubungan_keluarga TEXT,
            golongan_darah    TEXT,
            telepon           TEXT,
            status_tinggal    TEXT DEFAULT 'Tetap',
            status            TEXT NOT NULL DEFAULT 'Aktif',
            keterangan        TEXT,
            created_at        TEXT NOT NULL,
            updated_at        TEXT
        );
        CREATE INDEX IF NOT EXISTS idx_warga_kk ON warga(kk_id);
        CREATE INDEX IF NOT EXISTS idx_warga_status ON warga(status);

        CREATE TABLE IF NOT EXISTS users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            username      TEXT NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT NOT NULL,
            nama          TEXT NOT NULL,
            role          TEXT NOT NULL DEFAULT 'warga',
            warga_id      INTEGER REFERENCES warga(id) ON DELETE SET NULL,
            aktif         INTEGER NOT NULL DEFAULT 1,
            last_login    TEXT,
            created_at    TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS login_attempts (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            ip         TEXT,
            username   TEXT,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS mutasi (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            warga_id    INTEGER REFERENCES warga(id) ON DELETE SET NULL,
            nama        TEXT NOT NULL,
            nik         TEXT,
            jenis       TEXT NOT NULL,
            tanggal     TEXT NOT NULL,
            keterangan  TEXT,
            user_id     INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at  TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS jenis_iuran (
            id      INTEGER PRIMARY KEY AUTOINCREMENT,
            nama    TEXT NOT NULL,
            nominal INTEGER NOT NULL DEFAULT 0,
            periode TEXT NOT NULL DEFAULT 'Bulanan',
            aktif   INTEGER NOT NULL DEFAULT 1
        );

        CREATE TABLE IF NOT EXISTS kas (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            tanggal    TEXT NOT NULL,
            jenis      TEXT NOT NULL CHECK (jenis IN ('Masuk','Keluar')),
            kategori   TEXT NOT NULL,
            uraian     TEXT NOT NULL,
            jumlah     INTEGER NOT NULL CHECK (jumlah >= 0),
            user_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_kas_tanggal ON kas(tanggal);

        CREATE TABLE IF NOT EXISTS pembayaran_iuran (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            kk_id          INTEGER NOT NULL REFERENCES kk(id) ON DELETE CASCADE,
            jenis_iuran_id INTEGER NOT NULL REFERENCES jenis_iuran(id) ON DELETE CASCADE,
            periode        TEXT NOT NULL,
            jumlah         INTEGER NOT NULL,
            tanggal_bayar  TEXT NOT NULL,
            metode         TEXT,
            catatan        TEXT,
            kas_id         INTEGER REFERENCES kas(id) ON DELETE SET NULL,
            user_id        INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at     TEXT NOT NULL,
            UNIQUE (kk_id, jenis_iuran_id, periode)
        );

        CREATE TABLE IF NOT EXISTS surat (
            id                INTEGER PRIMARY KEY AUTOINCREMENT,
            nomor             TEXT,
            warga_id          INTEGER NOT NULL REFERENCES warga(id) ON DELETE CASCADE,
            jenis_surat       TEXT NOT NULL,
            keperluan         TEXT NOT NULL,
            keterangan        TEXT,
            status            TEXT NOT NULL DEFAULT 'Diajukan',
            catatan_rt        TEXT,
            diajukan_oleh     INTEGER REFERENCES users(id) ON DELETE SET NULL,
            diproses_oleh     INTEGER REFERENCES users(id) ON DELETE SET NULL,
            tanggal_pengajuan TEXT NOT NULL,
            tanggal_proses    TEXT
        );

        CREATE TABLE IF NOT EXISTS pengumuman (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            judul      TEXT NOT NULL,
            isi        TEXT NOT NULL,
            penting    INTEGER NOT NULL DEFAULT 0,
            user_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS kegiatan (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            judul      TEXT NOT NULL,
            deskripsi  TEXT,
            tanggal    TEXT NOT NULL,
            waktu      TEXT,
            lokasi     TEXT,
            created_at TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS pengaduan (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
            judul      TEXT NOT NULL,
            kategori   TEXT,
            isi        TEXT NOT NULL,
            status     TEXT NOT NULL DEFAULT 'Baru',
            tanggapan  TEXT,
            created_at TEXT NOT NULL,
            updated_at TEXT
        );

        CREATE TABLE IF NOT EXISTS ronda (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            hari     INTEGER NOT NULL CHECK (hari BETWEEN 1 AND 7),
            warga_id INTEGER NOT NULL REFERENCES warga(id) ON DELETE CASCADE,
            UNIQUE (hari, warga_id)
        );

        CREATE TABLE IF NOT EXISTS tamu (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            nama           TEXT NOT NULL,
            nik            TEXT,
            alamat_asal    TEXT,
            telepon        TEXT,
            kk_id          INTEGER REFERENCES kk(id) ON DELETE SET NULL,
            keperluan      TEXT,
            tanggal_datang TEXT NOT NULL,
            tanggal_pulang TEXT,
            user_id        INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at     TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS inventaris (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            nama        TEXT NOT NULL,
            jumlah      INTEGER NOT NULL DEFAULT 1,
            satuan      TEXT,
            kondisi     TEXT NOT NULL DEFAULT 'Baik',
            lokasi      TEXT,
            tahun       TEXT,
            keterangan  TEXT,
            created_at  TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS activity_log (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
            aksi       TEXT NOT NULL,
            detail     TEXT,
            ip         TEXT,
            created_at TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_log_created ON activity_log(created_at);
        SQL);
        $pdo->exec('PRAGMA user_version = 1');
    }

    if ($version < 2) {
        // Pembayaran iuran online: tagihan yang dibuat warga, dibayar lewat
        // QRIS/transfer (verifikasi bendahara) atau payment gateway Midtrans.
        $pdo->exec(<<<SQL
        CREATE TABLE IF NOT EXISTS tagihan_online (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            kode             TEXT NOT NULL UNIQUE,
            kk_id            INTEGER NOT NULL REFERENCES kk(id) ON DELETE CASCADE,
            user_id          INTEGER REFERENCES users(id) ON DELETE SET NULL,
            metode           TEXT NOT NULL CHECK (metode IN ('manual','midtrans')),
            subtotal         INTEGER NOT NULL,
            biaya            INTEGER NOT NULL DEFAULT 0,
            total            INTEGER NOT NULL,
            status           TEXT NOT NULL DEFAULT 'Menunggu Pembayaran',
            redirect_url     TEXT,
            gateway_ref      TEXT,
            payment_type     TEXT,
            bukti_file       TEXT,
            bukti_mime       TEXT,
            dibayar_via      TEXT,
            catatan_warga    TEXT,
            catatan_pengurus TEXT,
            kas_id           INTEGER REFERENCES kas(id) ON DELETE SET NULL,
            expires_at       TEXT,
            paid_at          TEXT,
            diverifikasi_oleh INTEGER REFERENCES users(id) ON DELETE SET NULL,
            created_at       TEXT NOT NULL,
            updated_at       TEXT
        );
        CREATE INDEX IF NOT EXISTS idx_tagihan_status ON tagihan_online(status);
        CREATE INDEX IF NOT EXISTS idx_tagihan_kk ON tagihan_online(kk_id);

        CREATE TABLE IF NOT EXISTS tagihan_item (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            tagihan_id     INTEGER NOT NULL REFERENCES tagihan_online(id) ON DELETE CASCADE,
            jenis_iuran_id INTEGER NOT NULL REFERENCES jenis_iuran(id) ON DELETE CASCADE,
            periode        TEXT NOT NULL,
            jumlah         INTEGER NOT NULL,
            UNIQUE (tagihan_id, jenis_iuran_id, periode)
        );
        CREATE INDEX IF NOT EXISTS idx_tagihan_item_periode ON tagihan_item(jenis_iuran_id, periode);
        SQL);
        $pdo->exec('PRAGMA user_version = 2');
    }
}

function is_installed(): bool
{
    return (int) val('SELECT COUNT(*) FROM users') > 0;
}
