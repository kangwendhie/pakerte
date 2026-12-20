<?php
declare(strict_types=1);

if (current_user()) {
    redirect(url('dashboard'));
}

$error = '';
if (is_post()) {
    verify_csrf();
    $res = attempt_login(input('username'), (string) ($_POST['password'] ?? ''));
    if ($res === true) {
        redirect(url('dashboard'));
    }
    $error = $res;
}

layout_start('Masuk');
?>
<div class="auth-wrap">
  <form method="post" class="card auth-card">
    <?= csrf_field() ?>
    <div class="auth-logo"><img src="assets/logo.svg" alt="" width="64" height="64"></div>
    <h1><?= e(setting('nama_aplikasi', APP_NAME)) ?></h1>
    <p class="muted center"><?= e(rt_label()) ?><?= setting('kelurahan') ? ' · Kel. ' . e(setting('kelurahan')) : '' ?></p>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <label>Username <input name="username" required autofocus autocomplete="username" value="<?= e(input('username')) ?>"></label>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn btn-primary btn-block">Masuk</button>
    <p class="muted small center">Belum punya akun? Hubungi pengurus RT untuk dibuatkan akun warga.</p>
  </form>
</div>
<?php
layout_end();
