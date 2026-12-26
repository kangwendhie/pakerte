# Panduan Instalasi PakRT

PakRT hanya membutuhkan **PHP 8.1 atau lebih baru** dengan ekstensi
**pdo_sqlite** dan **mbstring** (sudah aktif di hampir semua hosting dan XAMPP).
Tidak perlu MySQL — data tersimpan dalam satu file database di folder `data/`.

Pilih cara instalasi yang sesuai:

- [A. Di komputer Windows (XAMPP)](#a-di-komputer-windows-xampp)
- [B. Di komputer Linux / macOS](#b-di-komputer-linux--macos)
- [C. Di shared hosting (cPanel / hPanel)](#c-di-shared-hosting-cpanel--hpanel)
- [D. Di VPS (Nginx / Apache)](#d-di-vps-nginx--apache)
- [E. Wizard instalasi (semua cara)](#e-wizard-instalasi)
- [F. Setelah instalasi](#f-setelah-instalasi)
- [G. Cadangan & pembaruan](#g-cadangan--pembaruan)
- [H. Mengatasi masalah](#h-mengatasi-masalah)

---

## A. Di komputer Windows (XAMPP)

1. Unduh dan pasang **XAMPP** (versi PHP 8.1+) dari situs resmi Apache Friends.
2. Ekstrak `pakerte-v1.0.0.zip`.

**Cara 1 — paling mudah (tanpa Apache):**

3. Buka folder hasil ekstrak, klik dua kali **`jalankan.bat`**.
4. Browser terbuka otomatis ke `http://localhost:8000`. Biarkan jendela hitam tetap terbuka selama aplikasi dipakai.

**Cara 2 — lewat Apache XAMPP:**

3. Pindahkan folder `pakerte-v1.0.0` ke `C:\xampp\htdocs\` dan ganti namanya menjadi `pakerte`.
4. Buka **XAMPP Control Panel**, klik **Start** pada Apache.
5. Buka `http://localhost/pakerte/` di browser.

Agar bisa diakses dari HP pengurus lain di jaringan Wi-Fi yang sama, gunakan
alamat IP komputer, misalnya `http://192.168.1.10/pakerte/` (lihat IP dengan
perintah `ipconfig`).

Lanjut ke [E. Wizard instalasi](#e-wizard-instalasi).

## B. Di komputer Linux / macOS

```bash
unzip pakerte-v1.0.0.zip
```

```bash
cd pakerte-v1.0.0 && ./jalankan.sh
```

Buka `http://localhost:8000`. Port lain: `./jalankan.sh 8080`.

Bila PHP belum ada — Ubuntu/Debian:

```bash
sudo apt install php-cli php-sqlite3 php-mbstring
```

macOS (Homebrew):

```bash
brew install php
```

## C. Di shared hosting (cPanel / hPanel)

Cocok untuk Niagahoster/Hostinger, Rumahweb, IDCloudHost, Dewaweb, dsb.

1. Masuk ke cPanel → **Select PHP Version** / **PHP Configuration**:
   pilih PHP **8.1 atau lebih baru** dan pastikan `pdo_sqlite` dan `mbstring` dicentang.
2. Buka **File Manager**, masuk ke `public_html`, klik **Upload**, unggah `pakerte-v1.0.0.zip`.
3. Klik kanan file zip → **Extract**. Akan muncul folder `public_html/pakerte-v1.0.0/`.
   Ganti namanya (Rename) menjadi `rt` atau nama lain yang Anda suka.
4. Pastikan folder `data` di dalamnya memiliki izin **755** (atau **775** bila 755 gagal):
   klik kanan → **Change Permissions**.
5. Buka `https://domainanda.com/rt/` di browser → wizard instalasi akan muncul.

**Rekomendasi (lebih aman): gunakan subdomain.** Buat subdomain, misalnya
`rt05.domainanda.com`, lalu atur **Document Root** subdomain tersebut ke folder
`.../rt/public`. Dengan cara ini folder `app/` dan `data/` berada di luar akses web.

> Folder `app/`, `data/`, dan `scripts/` sudah dilengkapi `.htaccess` yang
> memblokir akses dari browser (berlaku untuk hosting Apache/LiteSpeed). Untuk
> memastikan, buka `https://domainanda.com/rt/data/` — harus muncul **403 Forbidden**.

## D. Di VPS (Nginx / Apache)

Ekstrak ke misalnya `/var/www/pakerte`, lalu berikan izin tulis folder `data`
kepada user web server:

```bash
sudo chown -R www-data:www-data /var/www/pakerte/data && sudo chmod 775 /var/www/pakerte/data
```

**Nginx + PHP-FPM** — arahkan `root` ke folder `public`:

```nginx
server {
    listen 80;
    server_name rt05.domainanda.com;
    root /var/www/pakerte/public;
    index index.php;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ /\. { deny all; }
}
```

**Apache** — `DocumentRoot /var/www/pakerte/public`.

Aktifkan HTTPS (gratis) dengan Certbot:

```bash
sudo certbot --nginx -d rt05.domainanda.com
```

## E. Wizard instalasi

Saat pertama kali dibuka, aplikasi menampilkan wizard 3 langkah:

1. **Pemeriksaan server** — semua butir harus bertanda ✓. Bila ada ✗, ikuti petunjuk yang tampil.
2. **Data wilayah RT** — nomor RT/RW, kelurahan, kecamatan, kota, nama Ketua RT, alamat sekretariat.
   Data ini dipakai untuk kop surat dan laporan; dapat diubah kapan saja di menu **Pengaturan**.
3. **Akun administrator** — nama, username, dan password (minimal 8 karakter). **Catat baik-baik.**

Centang **"Isi dengan data contoh"** hanya jika ingin mencoba aplikasi terlebih
dahulu (18 KK fiktif + akun demo `sekretaris`/`bendahara`/`warga`, password
`demo1234`). Untuk pemakaian sungguhan, **jangan** centang opsi ini.

Klik **Install Sekarang** — Anda langsung masuk ke Beranda.

## F. Setelah instalasi

Urutan yang disarankan:

1. **Pengaturan** → lengkapi nama Sekretaris, Bendahara, dan Ketua RW (untuk tanda tangan).
2. **Iuran Warga → Jenis Iuran** → sesuaikan nama & nominal iuran (bawaan: Kebersihan Rp20.000, Keamanan Rp30.000, Kas Sosial Rp5.000).
3. **Kas RT → + Pemasukan** → catat saldo kas awal dengan kategori "Lainnya".
4. **Kartu Keluarga → + Tambah KK**, lalu **+ Anggota** untuk setiap anggota keluarga.
5. **Pengguna → + Tambah Pengguna** → buat akun Sekretaris & Bendahara.
6. **Pengguna → Buat Akun Semua KK** → membuat akun untuk setiap kepala keluarga
   (username = NIK, password acak). **Cetak/simpan halaman hasilnya** lalu bagikan ke warga.
7. **Jadwal Ronda → Atur Jadwal**.

Jika memakai data contoh dan ingin mulai dari nol: hapus file
`data/pakerte.sqlite` (beserta `pakerte.sqlite-wal` dan `pakerte.sqlite-shm` bila ada), lalu buka aplikasi lagi — wizard instalasi akan muncul kembali.

## F2. Pembayaran iuran online (opsional)

Buka **Pembayaran Online → Pengaturan**. Ada dua cara yang bisa dipakai
sendiri-sendiri atau bersamaan; warga memilih saat membayar.

### Cara 1 — QRIS / transfer dengan bukti (gratis, tanpa daftar apa pun)

Cocok bila RT sudah punya QRIS (mis. dari BRI/BNI/Mandiri, DANA Bisnis,
GoPay Merchant, dsb.) atau rekening kas.

1. Bendahara masuk → **Pembayaran Online → Pengaturan**.
2. **Unggah gambar QRIS** (foto/tangkapan layar stiker QRIS yang jelas). Kode
   QRIS dibaca otomatis; bila berhasil, muncul nama merchant dan tanda ✓.
   Dengan begitu setiap tagihan menampilkan QR yang **sudah berisi nominal**.
3. (Opsional) isi info rekening/e-wallet, lalu centang **Aktifkan** → **Simpan**.

Alurnya: warga membuka **Iuran Saya**, mencentang bulan, memilih *QRIS /
Transfer*, memindai QR, lalu mengunggah bukti. Bendahara mendapat penanda di
menu **Pembayaran Online**, mencocokkan dengan mutasi rekening/riwayat QRIS,
lalu menekan **Terima** (iuran lunas & kas bertambah otomatis) atau **Tolak**
dengan alasan.

### Cara 2 — Midtrans (otomatis lunas, ada biaya per transaksi)

1. Daftar di [midtrans.com](https://midtrans.com) (perorangan atau badan
   usaha) dan selesaikan verifikasi untuk mode *production*. Mode *sandbox*
   bisa langsung dipakai untuk uji coba.
2. Di Dashboard Midtrans → **Settings → Access Keys**, salin **Server Key**.
3. Admin (Ketua RT) masuk → **Pembayaran Online → Pengaturan** → isi server key,
   pilih mode, centang **Aktifkan Midtrans** → **Simpan** → **Uji Koneksi**.
   Server key juga bisa ditulis di `config.php` (`midtrans_server_key`) agar
   tidak tersimpan di database.
4. Di Dashboard Midtrans → **Settings → Payment → Notification URL**, isi
   alamat yang tertera di halaman pengaturan, contoh
   `https://rt05.domainanda.com/webhook.php`.
5. (Opsional) isi biaya layanan yang dibebankan ke warga, mis. `0,7` % untuk QRIS.

> Notifikasi otomatis hanya bisa diterima bila aplikasi dapat diakses lewat
> **domain HTTPS publik** (hosting/VPS). Bila PakRT dijalankan di komputer
> sendiri, pembayaran tetap tercatat saat warga kembali dari halaman Midtrans
> atau saat tombol **Cek Status Pembayaran** ditekan.

Uji coba sandbox: buat tagihan sebagai warga, lalu bayar memakai
[simulator Midtrans](https://simulator.sandbox.midtrans.com). Pastikan status
berubah menjadi **Lunas** dan transaksi muncul di **Kas RT**.

**Catatan:**

- Bulan yang sedang dibayar online ditandai ⏳ di matriks iuran dan tidak bisa
  dipilih warga lagi sampai tagihannya lunas, ditolak, dibatalkan, atau lewat batas waktu.
- Bila bulan yang sama terlanjur dibayar tunai dan online, sistem tetap
  mencatat uang yang masuk ke kas lalu memberi catatan *kelebihan bayar* pada tagihan.
- Refund dari Midtrans tidak membatalkan iuran secara otomatis; tagihan diberi
  catatan agar bendahara membatalkan pembayaran terkait di menu Iuran.

## G. Cadangan & pembaruan

**Cadangan:** menu **Cadangan Data → Unduh Cadangan Sekarang**. Lakukan minimal
sebulan sekali dan simpan di Google Drive/flashdisk. Pemulihan dilakukan dari
menu yang sama (data lama otomatis disalin ke folder `data/` sebelum ditimpa).
File bukti pembayaran dan gambar QRIS tidak termasuk di file cadangan database;
bila memakai pembayaran online, salin juga folder `data/uploads/` secara berkala.

**Memperbarui ke versi baru:**

1. Unduh cadangan terlebih dahulu.
2. Timpa folder `app/`, `public/`, dan `scripts/` dengan versi baru.
   **Jangan** menimpa/menghapus folder `data/` dan file `config.php` (jika ada).
3. Buka aplikasi — perubahan struktur database dijalankan otomatis.

## H. Mengatasi masalah

| Masalah | Solusi |
|---|---|
| Muncul "Server belum memenuhi syarat" | Ikuti petunjuk pada butir bertanda ✗: ganti versi PHP / aktifkan `pdo_sqlite` / ubah izin folder `data` menjadi 755 atau 775. |
| Error 500 setelah upload ke hosting | Periksa versi PHP (minimal 8.1). Jika masih error, ganti nama file `.htaccess` di folder utama menjadi `htaccess.bak` untuk menguji. |
| Halaman putih / tampilan berantakan | Pastikan seluruh isi folder `public/assets` ikut terunggah. |
| Lupa password admin | Jika ada admin lain: menu **Pengguna → Ubah**. Jika tidak, jalankan lewat Terminal/SSH: `php scripts/reset-password.php admin PasswordBaru123` |
| "Terlalu banyak percobaan gagal" | Tunggu 15 menit, atau atur ulang password dengan perintah di atas (sekaligus membuka kunci). |
| "Sesi formulir kedaluwarsa" | Halaman terlalu lama dibuka. Muat ulang halaman lalu kirim lagi. |
| Jam/tanggal tidak sesuai (WITA/WIT) | Salin `config.sample.php` menjadi `config.php`, ubah `timezone` ke `Asia/Makassar` atau `Asia/Jayapura`. |
| QRIS tidak terbaca saat diunggah | Gunakan tangkapan layar QRIS asli dari aplikasi bank/e-wallet (bukan foto miring/buram). Gambar tetap tersimpan; warga hanya perlu mengetik nominal sendiri. |
| Pembayaran Midtrans tidak berubah jadi Lunas | Periksa Notification URL di Dashboard Midtrans dan pastikan situs ber-HTTPS. Tekan **Cek Status Pembayaran** pada tagihan untuk menyinkronkan manual. |
| "Server key Midtrans ditolak" | Server key sandbox (`SB-Mid-server-…`) hanya untuk mode Sandbox; server key production untuk mode Production. |
| File CSV berantakan di Excel | Buka Excel → Data → From Text/CSV, pilih pemisah titik koma (`;`). |
