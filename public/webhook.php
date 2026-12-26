<?php
declare(strict_types=1);

/*
 * Penerima notifikasi pembayaran (HTTP notification) dari Midtrans.
 * Isikan alamat ini di Dashboard Midtrans → Settings → Payment → Notification URL:
 *   https://<domain-anda>/webhook.php
 */
require dirname(__DIR__) . '/app/bootstrap.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

function webhook_reply(int $code, string $msg): never
{
    http_response_code($code);
    echo json_encode(['message' => $msg]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    webhook_reply(405, 'Gunakan POST.');
}
if (midtrans_server_key() === '') {
    webhook_reply(503, 'Midtrans belum dikonfigurasi.');
}
$raw = (string) file_get_contents('php://input', false, null, 0, 65536);
$n = json_decode($raw, true);
if (!is_array($n) || empty($n['order_id']) || !is_string($n['order_id'])) {
    webhook_reply(400, 'Payload tidak valid.');
}
if (!midtrans_signature_ok($n)) {
    error_log('Webhook Midtrans: tanda tangan tidak valid untuk order ' . substr($n['order_id'], 0, 60));
    webhook_reply(403, 'Tanda tangan tidak valid.');
}

$t = one('SELECT * FROM tagihan_online WHERE kode = ?', [$n['order_id']]);
if (!$t) {
    // Mis. notifikasi uji dari dashboard Midtrans atau transaksi dari aplikasi lain.
    webhook_reply(200, 'Order tidak dikenal, diabaikan.');
}

// Konfirmasi ulang ke API Midtrans (sumber kebenaran). Bila API sedang tidak
// dapat dihubungi, gunakan isi notifikasi yang tanda tangannya sudah sah.
$status = midtrans_status($t['kode']) ?? $n;

try {
    $hasil = tagihan_terapkan_midtrans($t, $status);
} catch (Throwable $ex) {
    error_log((string) $ex);
    webhook_reply(500, 'Gagal memproses, silakan kirim ulang.');
}
webhook_reply(200, 'OK: ' . $hasil);
