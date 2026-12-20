<?php
// Jika folder proyek ini dijadikan document root (mis. XAMPP htdocs/pakerte
// atau public_html), arahkan pengunjung ke folder public/.
header('Location: public/', true, 302);
exit;
