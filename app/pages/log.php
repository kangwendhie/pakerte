<?php
declare(strict_types=1);

require_perm('log.view');

$pg = paginate((int) val('SELECT COUNT(*) FROM activity_log'), 50);
$rows = all("SELECT l.*, u.nama, u.username FROM activity_log l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");

layout_start('Log Aktivitas');
?>
<div class="card">
  <div class="table-wrap"><table class="table compact">
    <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Detail</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="nowrap"><?= tgl_jam($r['created_at']) ?></td><td><?= e($r['nama'] ?: '-') ?></td><td><code><?= e($r['aksi']) ?></code></td><td><?= e($r['detail']) ?></td><td class="muted"><?= e($r['ip']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= pager($pg) ?>
</div>
<?php
layout_end();
