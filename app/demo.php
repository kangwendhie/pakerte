<?php
declare(strict_types=1);

/**
 * Data contoh untuk mencoba aplikasi. Dipanggil dari wizard instalasi
 * (opsi "isi data contoh") atau dari CLI: php scripts/demo.php
 * Akun demo: sekretaris / bendahara / warga — password: demo1234
 */
function seed_demo(): void
{
    mt_srand(2026);
    $now = now();
    $depan = ['Budi', 'Agus', 'Slamet', 'Hendra', 'Joko', 'Rudi', 'Dedi', 'Bambang', 'Eko', 'Yusuf', 'Andi', 'Irfan', 'Heru', 'Wahyu', 'Teguh', 'Fajar', 'Rizky', 'Arif'];
    $istri = ['Siti', 'Sri', 'Dewi', 'Rina', 'Yuni', 'Ani', 'Lestari', 'Wati', 'Nur', 'Fitri', 'Ratna', 'Endang', 'Maya', 'Indah'];
    $anakL = ['Rafi', 'Dimas', 'Bayu', 'Galih', 'Aditya', 'Fikri', 'Naufal', 'Raka'];
    $anakP = ['Aisyah', 'Putri', 'Nabila', 'Salsa', 'Zahra', 'Alya', 'Keisha', 'Citra'];
    $belakang = ['Santoso', 'Wijaya', 'Saputra', 'Hidayat', 'Pratama', 'Kurniawan', 'Setiawan', 'Gunawan', 'Nugroho', 'Susanto', 'Rahman', 'Firmansyah'];
    $kerja = ['Karyawan Swasta', 'Wiraswasta', 'PNS', 'Pedagang', 'Guru', 'Buruh', 'TNI/Polri', 'Pensiunan'];
    $jalan = ['Jl. Melati', 'Jl. Mawar', 'Jl. Kenanga'];

    $nikSeq = 3201010000000000;
    $nik = function (string $tgl, string $jk) use (&$nikSeq) {
        $nikSeq += 7;
        return (string) $nikSeq;
    };
    $tglLahir = fn(int $minUmur, int $maxUmur) => date('Y-m-d', strtotime('-' . mt_rand($minUmur * 365, $maxUmur * 365) . ' days'));

    $kepalaIds = [];
    $lakiDewasa = [];
    for ($i = 1; $i <= 18; $i++) {
        $blok = chr(64 + (int) ceil($i / 6)); // A, B, C
        $kkId = insert('kk', [
            'no_kk' => (string) (3201012000000000 + $i * 13),
            'alamat' => $jalan[($i - 1) % 3] . ' No. ' . $i,
            'blok' => $blok, 'no_rumah' => (string) $i,
            'status_rumah' => $i % 5 === 0 ? 'Kontrak/Sewa' : 'Milik Sendiri',
            'telepon' => '08' . mt_rand(1100000000, 1399999999),
            'created_at' => $now,
        ]);
        $nmBelakang = $belakang[$i % count($belakang)];
        $tgl = $tglLahir(28, 68);
        $kid = insert('warga', [
            'kk_id' => $kkId, 'nik' => $nik($tgl, 'L'), 'nama' => $depan[$i % count($depan)] . ' ' . $nmBelakang, 'jenis_kelamin' => 'L',
            'tempat_lahir' => ['Bandung', 'Jakarta', 'Bogor', 'Garut', 'Cirebon'][$i % 5], 'tanggal_lahir' => $tgl,
            'agama' => $i % 9 === 0 ? 'Kristen' : 'Islam', 'pendidikan' => PENDIDIKAN[mt_rand(4, 7)], 'pekerjaan' => $kerja[$i % count($kerja)],
            'status_kawin' => 'Kawin', 'hubungan_keluarga' => 'Kepala Keluarga', 'golongan_darah' => GOL_DARAH[mt_rand(1, 4)],
            'telepon' => '08' . mt_rand(1100000000, 1399999999), 'status_tinggal' => $i % 5 === 0 ? 'Kontrak' : 'Tetap', 'status' => 'Aktif', 'created_at' => $now,
        ]);
        $kepalaIds[$kkId] = $kid;
        $lakiDewasa[] = $kid;
        insert('warga', [
            'kk_id' => $kkId, 'nik' => $nik($tgl, 'P'), 'nama' => $istri[$i % count($istri)] . ' ' . ['Rahayu', 'Lestari', 'Wulandari', 'Handayani'][$i % 4], 'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Bandung', 'tanggal_lahir' => $tglLahir(25, 62), 'agama' => $i % 9 === 0 ? 'Kristen' : 'Islam', 'pendidikan' => PENDIDIKAN[mt_rand(4, 7)],
            'pekerjaan' => $i % 3 ? 'Mengurus Rumah Tangga' : 'Karyawan Swasta', 'status_kawin' => 'Kawin', 'hubungan_keluarga' => 'Istri',
            'golongan_darah' => GOL_DARAH[mt_rand(1, 4)], 'status_tinggal' => $i % 5 === 0 ? 'Kontrak' : 'Tetap', 'status' => 'Aktif', 'created_at' => $now,
        ]);
        for ($a = 0, $n = mt_rand(0, 3); $a < $n; $a++) {
            $jk = mt_rand(0, 1) ? 'L' : 'P';
            $tglA = $tglLahir(1, 24);
            $aid = insert('warga', [
                'kk_id' => $kkId, 'nik' => $nik($tglA, $jk), 'nama' => ($jk === 'L' ? $anakL[mt_rand(0, 7)] : $anakP[mt_rand(0, 7)]) . ' ' . $nmBelakang, 'jenis_kelamin' => $jk,
                'tempat_lahir' => 'Bandung', 'tanggal_lahir' => $tglA, 'agama' => $i % 9 === 0 ? 'Kristen' : 'Islam', 'pendidikan' => umur($tglA) > 18 ? 'SMA/Sederajat' : 'SD/Sederajat',
                'pekerjaan' => umur($tglA) > 18 ? 'Karyawan Swasta' : 'Pelajar/Mahasiswa', 'status_kawin' => 'Belum Kawin', 'hubungan_keluarga' => 'Anak',
                'golongan_darah' => GOL_DARAH[mt_rand(1, 4)], 'status_tinggal' => 'Tetap', 'status' => 'Aktif', 'created_at' => $now,
            ]);
            if ($jk === 'L' && umur($tglA) >= 18) {
                $lakiDewasa[] = $aid;
            }
        }
    }

    // Mutasi contoh
    $bayiKk = array_key_first($kepalaIds);
    $bayi = insert('warga', ['kk_id' => $bayiKk, 'nik' => $nik('', 'P'), 'nama' => 'Kirana Wijaya', 'jenis_kelamin' => 'P', 'tempat_lahir' => 'Bandung',
        'tanggal_lahir' => date('Y-m-d', strtotime('-40 days')), 'agama' => 'Islam', 'pendidikan' => 'Tidak/Belum Sekolah', 'pekerjaan' => 'Belum/Tidak Bekerja',
        'status_kawin' => 'Belum Kawin', 'hubungan_keluarga' => 'Anak', 'golongan_darah' => '-', 'status_tinggal' => 'Tetap', 'status' => 'Aktif', 'created_at' => $now]);
    insert('mutasi', ['warga_id' => $bayi, 'nama' => 'Kirana Wijaya', 'nik' => val('SELECT nik FROM warga WHERE id=?', [$bayi]), 'jenis' => 'Lahir', 'tanggal' => date('Y-m-d', strtotime('-40 days')), 'keterangan' => 'Lahir di RS Hermina', 'created_at' => $now]);

    // Akun demo
    $hash = password_hash('demo1234', PASSWORD_DEFAULT);
    $kk1 = array_key_first($kepalaIds);
    insert('users', ['username' => 'sekretaris', 'password_hash' => $hash, 'nama' => 'Sekretaris RT (demo)', 'role' => 'sekretaris', 'created_at' => $now]);
    insert('users', ['username' => 'bendahara', 'password_hash' => $hash, 'nama' => 'Bendahara RT (demo)', 'role' => 'bendahara', 'created_at' => $now]);
    $wargaUser = insert('users', ['username' => 'warga', 'password_hash' => $hash, 'nama' => val('SELECT nama FROM warga WHERE id=?', [$kepalaIds[$kk1]]), 'role' => 'warga', 'warga_id' => $kepalaIds[$kk1], 'created_at' => $now]);

    // Iuran: bulan-bulan tahun ini sampai bulan lalu, sebagian KK menunggak
    $jenis = all('SELECT * FROM jenis_iuran WHERE periode = \'Bulanan\'');
    $bulanIni = (int) date('n');
    $tahun = (int) date('Y');
    foreach (array_keys($kepalaIds) as $idx => $kkId) {
        $lunasSampai = $idx % 6 === 5 ? max(0, $bulanIni - 3) : ($idx % 4 === 0 ? $bulanIni : $bulanIni - 1);
        foreach ($jenis as $j) {
            for ($m = 1; $m <= $lunasSampai; $m++) {
                $per = sprintf('%04d-%02d', $tahun, $m);
                $tglBayar = sprintf('%04d-%02d-%02d', $tahun, $m, min(28, 3 + $idx));
                if ($tglBayar > date('Y-m-d')) {
                    $tglBayar = date('Y-m-d');
                }
                $kas = insert('kas', ['tanggal' => $tglBayar, 'jenis' => 'Masuk', 'kategori' => 'Iuran', 'uraian' => $j['nama'] . ' — ' . val('SELECT nama FROM warga WHERE id=?', [$kepalaIds[$kkId]]) . ' (' . periode_label($per) . ')', 'jumlah' => $j['nominal'], 'created_at' => $now]);
                insert('pembayaran_iuran', ['kk_id' => $kkId, 'jenis_iuran_id' => $j['id'], 'periode' => $per, 'jumlah' => $j['nominal'], 'tanggal_bayar' => $tglBayar, 'metode' => 'Tunai', 'kas_id' => $kas, 'created_at' => $now]);
            }
        }
    }
    insert('kas', ['tanggal' => "$tahun-01-02", 'jenis' => 'Masuk', 'kategori' => 'Lainnya', 'uraian' => 'Saldo kas tahun sebelumnya', 'jumlah' => 6250000, 'created_at' => $now]);

    // Pengeluaran rutin
    for ($m = 1; $m <= $bulanIni; $m++) {
        $d = fn($day) => sprintf('%04d-%02d-%02d', $tahun, $m, $day);
        if ($d(25) <= date('Y-m-d')) {
            insert('kas', ['tanggal' => $d(25), 'jenis' => 'Keluar', 'kategori' => 'Kebersihan', 'uraian' => 'Honor petugas sampah ' . BULAN[$m], 'jumlah' => 300000, 'created_at' => $now]);
            insert('kas', ['tanggal' => $d(26), 'jenis' => 'Keluar', 'kategori' => 'Keamanan', 'uraian' => 'Honor satpam ' . BULAN[$m], 'jumlah' => 550000, 'created_at' => $now]);
        }
        if ($m % 3 === 0 && $d(15) <= date('Y-m-d')) {
            insert('kas', ['tanggal' => $d(15), 'jenis' => 'Keluar', 'kategori' => 'Kegiatan', 'uraian' => 'Konsumsi kerja bakti', 'jumlah' => 350000, 'created_at' => $now]);
        }
    }
    insert('kas', ['tanggal' => date('Y-m-d', strtotime('-10 days')), 'jenis' => 'Keluar', 'kategori' => 'Perbaikan Fasilitas', 'uraian' => 'Ganti lampu jalan Gang 2 (3 buah)', 'jumlah' => 285000, 'created_at' => $now]);
    insert('kas', ['tanggal' => date('Y-m-d', strtotime('-20 days')), 'jenis' => 'Masuk', 'kategori' => 'Donasi', 'uraian' => 'Donasi warga untuk perbaikan pos ronda', 'jumlah' => 750000, 'created_at' => $now]);

    // Informasi
    insert('pengumuman', ['judul' => 'Kerja Bakti Akbar Menyambut Musim Hujan', 'isi' => "Diberitahukan kepada seluruh warga, akan diadakan kerja bakti membersihkan saluran air.\n\nMohon setiap KK mengirimkan minimal 1 perwakilan dan membawa peralatan kebersihan masing-masing.\n\nTerima kasih atas partisipasinya.", 'penting' => 1, 'created_at' => date('Y-m-d H:i:s', strtotime('-2 days'))]);
    insert('pengumuman', ['judul' => 'Jadwal Pengambilan Sampah Berubah', 'isi' => 'Mulai bulan ini, pengambilan sampah dilakukan setiap hari Senin, Rabu, dan Sabtu pagi. Mohon sampah dikeluarkan sebelum pukul 07.00.', 'penting' => 0, 'created_at' => date('Y-m-d H:i:s', strtotime('-6 days'))]);
    insert('pengumuman', ['judul' => 'Posyandu Balita & Lansia', 'isi' => 'Posyandu rutin dilaksanakan di rumah Ibu Ketua RT setiap tanggal 10. Bawa buku KIA/KMS.', 'penting' => 0, 'created_at' => date('Y-m-d H:i:s', strtotime('-12 days'))]);
    insert('kegiatan', ['judul' => 'Kerja Bakti Saluran Air', 'deskripsi' => 'Membersihkan selokan sepanjang Jl. Melati – Jl. Kenanga.', 'tanggal' => date('Y-m-d', strtotime('next sunday')), 'waktu' => '07.00 – selesai', 'lokasi' => 'Kumpul di Pos Ronda', 'created_at' => $now]);
    insert('kegiatan', ['judul' => 'Rapat Pengurus & Warga', 'deskripsi' => 'Evaluasi program tahunan dan rencana kegiatan tahun depan.', 'tanggal' => date('Y-m-d', strtotime('+12 days')), 'waktu' => '19.30', 'lokasi' => 'Balai Warga', 'created_at' => $now]);
    insert('kegiatan', ['judul' => 'Posyandu', 'tanggal' => date('Y-m-10', strtotime('first day of next month')), 'waktu' => '08.00 – 11.00', 'lokasi' => 'Rumah Ketua RT', 'created_at' => $now]);
    insert('kegiatan', ['judul' => 'Pengajian Bulanan', 'tanggal' => date('Y-m-d', strtotime('-9 days')), 'waktu' => 'Ba\'da Isya', 'lokasi' => 'Musholla Al-Ikhlas', 'created_at' => $now]);

    insert('pengaduan', ['user_id' => $wargaUser, 'judul' => 'Lampu jalan depan No. 7 mati', 'kategori' => 'Infrastruktur', 'isi' => 'Sudah 3 malam lampu jalan di depan rumah No. 7 mati, kondisi gelap dan rawan.', 'status' => 'Selesai', 'tanggapan' => 'Sudah diganti tanggal ' . tgl(date('Y-m-d', strtotime('-10 days'))) . '. Terima kasih laporannya.', 'created_at' => date('Y-m-d H:i:s', strtotime('-13 days')), 'updated_at' => date('Y-m-d H:i:s', strtotime('-10 days'))]);
    insert('pengaduan', ['user_id' => $wargaUser, 'judul' => 'Banyak motor parkir di bahu jalan', 'kategori' => 'Keamanan', 'isi' => 'Mohon diatur parkir kendaraan tamu di Jl. Mawar karena mengganggu akses mobil.', 'status' => 'Baru', 'created_at' => date('Y-m-d H:i:s', strtotime('-1 days'))]);

    insert('surat', ['warga_id' => $kepalaIds[$kk1], 'jenis_surat' => 'Surat Keterangan Domisili', 'keperluan' => 'Persyaratan pembukaan rekening bank', 'status' => 'Diajukan', 'diajukan_oleh' => $wargaUser, 'tanggal_pengajuan' => date('Y-m-d H:i:s', strtotime('-3 hours'))]);

    // Ronda: bagi laki-laki dewasa ke 7 malam
    foreach ($lakiDewasa as $i => $wid) {
        q('INSERT OR IGNORE INTO ronda (hari, warga_id) VALUES (?, ?)', [($i % 7) + 1, $wid]);
    }

    insert('tamu', ['nama' => 'Hasan Basri', 'nik' => '3273011201900003', 'alamat_asal' => 'Cimahi', 'kk_id' => array_keys($kepalaIds)[3], 'keperluan' => 'Berkunjung keluarga', 'tanggal_datang' => date('Y-m-d', strtotime('-1 days')), 'tanggal_pulang' => date('Y-m-d', strtotime('+3 days')), 'created_at' => $now]);

    foreach ([['Tenda 4x6 m', 2, 'unit', 'Baik', 'Gudang Balai Warga', '2022'], ['Kursi lipat', 60, 'buah', 'Baik', 'Gudang Balai Warga', '2021'], ['Sound system portable', 1, 'set', 'Rusak Ringan', 'Rumah Sekretaris', '2020'], ['Gerobak sampah', 2, 'unit', 'Baik', 'TPS', '2023'], ['Kentongan', 3, 'buah', 'Baik', 'Pos Ronda', '2019']] as [$n, $j, $s, $k, $l, $t]) {
        insert('inventaris', ['nama' => $n, 'jumlah' => $j, 'satuan' => $s, 'kondisi' => $k, 'lokasi' => $l, 'tahun' => $t, 'created_at' => $now]);
    }

    set_setting('nama_bendahara', setting('nama_bendahara') ?: 'Dewi Lestari');
    set_setting('nama_sekretaris', setting('nama_sekretaris') ?: 'Fajar Nugroho');
}
