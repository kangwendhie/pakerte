<?php
declare(strict_types=1);

if (is_post()) {
    verify_csrf();
    logout();
    start_session();
    flash('success', 'Anda telah keluar.');
}
redirect(url('login'));
