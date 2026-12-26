# PakRT — Aplikasi Administrasi Rukun Tetangga

Aplikasi web lengkap untuk mengelola administrasi RT: data warga, iuran, kas,
surat pengantar, pengaduan, informasi, ronda, tamu, dan inventaris.
Dibuat dengan **PHP 8 + SQLite** tanpa dependensi tambahan, sehingga bisa
berjalan di shared hosting murah, VPS, maupun komputer/laptop pengurus RT.

> **Cara instalasi lengkap:** lihat [PANDUAN-INSTALASI.md](PANDUAN-INSTALASI.md).

## Fitur

| Modul | Isi |
|---|---|
| **Beranda** | Statistik warga (L/P, KK), saldo kas, grafik arus kas 6 bulan, komposisi umur, surat & pengaduan yang menunggu, pengumuman, agenda, petugas ronda malam ini. Warga melihat ringkasan keluarganya sendiri. |
| **Kartu Keluarga** | Data KK (no. KK, alamat, blok, status rumah), daftar anggota, riwayat iuran. |
| **Data Warga** | Biodata lengkap (NIK, TTL, agama, pendidikan, pekerjaan, status kawin, gol. darah, status tinggal), pencarian & filter, ekspor CSV (Excel). |
| **Mutasi Warga** | Pencatatan lahir, pindah datang, pindah keluar, meninggal + rekap per tahun. Status warga & akunnya diperbarui otomatis. |
| **Iuran Warga** | Jenis iuran bulanan/tahunan, matriks pembayaran per KK per bulan, bayar beberapa bulan sekaligus, pembatalan, daftar & cetak tunggakan. Pembayaran otomatis masuk ke kas. |
| **Pembayaran Online** | Warga mencentang bulan iuran lalu membayar dari HP. **QRIS/transfer + bukti**: QRIS statis RT otomatis diberi nominal, warga unggah bukti, bendahara verifikasi (tanpa biaya). **Midtrans**: QRIS, e-wallet, virtual account, lunas otomatis via webhook/cek status. Iuran & kas tercatat otomatis, bukti bayar dapat dicetak. |
| **Kas RT** | Pemasukan/pengeluaran berkategori, saldo berjalan, laporan bulanan/tahunan siap cetak dengan tanda tangan, ekspor CSV. Dapat ditampilkan ke warga (transparansi). |
| **Surat Pengantar** | Warga mengajukan online → pengurus menyetujui/menolak → nomor surat otomatis (format dapat diatur) → cetak/simpan PDF dengan kop surat. 10 jenis surat. |
| **Pengaduan** | Warga melapor, pengurus memberi status (Baru/Diproses/Selesai) dan tanggapan. |
| **Pengumuman & Agenda** | Pengumuman (bisa disematkan "Penting") dan agenda kegiatan. |
| **Jadwal Ronda** | Jadwal mingguan per malam, cetak, pengingat "malam ini giliran Anda". |
| **Tamu / Pendatang** | Wajib lapor tamu menginap 1×24 jam, oleh warga maupun pengurus. |
| **Inventaris** | Barang milik RT beserta jumlah, kondisi, dan lokasi. |
| **Pengguna** | 4 peran (Ketua/Admin, Sekretaris, Bendahara, Warga), pembuatan akun massal untuk semua kepala keluarga + cetak daftar password awal. |
| **Sistem** | Pengaturan identitas RT & pengurus, log aktivitas, unduh & pulihkan cadangan database. |

### Hak akses

| | Admin | Sekretaris | Bendahara | Warga |
|---|:-:|:-:|:-:|:-:|
| Data warga, KK, mutasi | ✔ | ✔ | lihat | — |
| Iuran | ✔ | lihat | ✔ | milik sendiri |
| Pembayaran online | ✔ (+ kunci Midtrans) | lihat | verifikasi & atur QRIS | bayar milik sendiri |
| Kas | ✔ | lihat | ✔ | lihat (bila diaktifkan) |
| Proses surat, pengaduan | ✔ | ✔ | — | ajukan |
| Pengumuman, agenda, ronda | ✔ | ✔ | lihat | lihat |
| Pengguna, pengaturan, cadangan | ✔ | — | — | — |

### Keamanan

Password di-hash (bcrypt), proteksi CSRF di semua formulir, query database
memakai prepared statement, output di-escape, cookie sesi `HttpOnly` +
`SameSite`, pembatasan percobaan login (5× gagal → kunci 15 menit), folder
`app/` dan `data/` diblokir dari akses web, dan log aktivitas pengguna.
Webhook pembayaran memeriksa tanda tangan SHA-512 Midtrans, mengonfirmasi ulang
ke API status, mencocokkan nominal, dan aman terhadap notifikasi ganda. Bukti
pembayaran disimpan di `data/uploads/` (tidak dapat diakses publik) dan hanya
dapat dibuka oleh keluarga pemilik serta pengurus.

## Mulai cepat (komputer sendiri)

Butuh PHP 8.1+ dengan ekstensi `pdo_sqlite` dan `mbstring`.

```bash
./jalankan.sh
```

Windows: klik dua kali `jalankan.bat` (otomatis memakai PHP dari XAMPP bila ada).
Buka http://localhost:8000, isi wizard instalasi, centang **"Isi dengan data
contoh"** bila ingin mencoba. Akun demo: `sekretaris`, `bendahara`, `warga`
dengan password `demo1234`.

## Membuat paket instalasi (ZIP)

```bash
./tools/build.sh
```

Menghasilkan `dist/pakerte-v1.0.0.zip` yang siap diunggah ke hosting.

## Struktur folder

```
public/        ← document root web (index.php, assets)
app/           ← kode aplikasi (bootstrap, helpers, auth, skema, halaman)
data/          ← database SQLite (dibuat otomatis, wajib dapat ditulisi)
scripts/       ← utilitas command line (data contoh, reset password)
tools/         ← skrip pembuat paket ZIP
```

## Utilitas command line

```bash
php scripts/reset-password.php admin PasswordBaru123
```

```bash
php scripts/demo.php
```
