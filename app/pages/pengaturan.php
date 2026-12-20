<?php
declare(strict_types=1);

require_perm('settings.manage');

$fields = [
    'Identitas' => [
        'nama_aplikasi' => ['Nama Aplikasi', 'text'],
        'rt' => ['Nomor RT', 'text'],
        'rw' => ['Nomor RW', 'text'],
        'kelurahan' => ['Kelurahan / Desa', 'text'],
        'kecamatan' => ['Kecamatan', 'text'],
        'kota' => ['Kota / Kabupaten', 'text'],
        'provinsi' => ['Provinsi', 'text'],
        'alamat_sekretariat' => ['Alamat Sekretariat', 'text'],
    ],
    'Pengurus (untuk tanda tangan surat & laporan)' => [
        'nama_ketua' => ['Nama Ketua RT', 'text'],
        'nama_sekretaris' => ['Nama Sekretaris', 'text'],
        'nama_bendahara' => ['Nama Bendahara', 'text'],
        'nama_ketua_rw' => ['Nama Ketua RW', 'text'],
    ],
    'Lainnya' => [
        'format_nomor_surat' => ['Format Nomor Surat', 'text', 'Variabel: {no} {rt} {rw} {bln} (romawi) {thn}'],
        'kas_publik' => ['Tampilkan laporan kas kepada warga', 'check'],
    ],
];

if (is_post()) {
    verify_csrf();
    foreach ($fields as $group) {
        foreach ($group as $key => $def) {
            set_setting($key, $def[1] === 'check' ? (isset($_POST[$key]) ? '1' : '0') : input($key));
        }
    }
    log_activity('pengaturan', 'Memperbarui pengaturan');
    flash('success', 'Pengaturan disimpan.');
    redirect(url('pengaturan'));
}

layout_start('Pengaturan');
?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <?php foreach ($fields as $title => $group): ?>
    <div class="card">
      <h2><?= e($title) ?></h2>
      <div class="grid g2">
      <?php foreach ($group as $key => $def): ?>
        <?php if ($def[1] === 'check'): ?>
          <label class="check"><input type="checkbox" name="<?= e($key) ?>" value="1" <?= setting($key) === '1' ? 'checked' : '' ?>> <?= e($def[0]) ?></label>
        <?php else: ?>
          <label><?= e($def[0]) ?><input name="<?= e($key) ?>" value="<?= e(setting($key)) ?>"><?php if (!empty($def[2])): ?><small class="muted"><?= e($def[2]) ?></small><?php endif; ?></label>
        <?php endif; ?>
      <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
  <div class="form-actions"><button class="btn btn-primary">Simpan Pengaturan</button></div>
</form>
<?php
layout_end();
