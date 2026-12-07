<?php
require_once __DIR__ . '/../fungsi.php';
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../auth_token.php';

cors();
require_method('POST');

try {
    $user = aduin_user_dari_access_token($pdo);
    $stmt = $pdo->prepare(
        'UPDATE notifikasi SET dibaca_pada = NOW()
         WHERE id_pelapor = :penerima AND dibaca_pada IS NULL'
    );
    $stmt->execute([':penerima' => $user['id_user']]);
    json_response(['updated' => $stmt->rowCount()], 'Semua notifikasi ditandai sudah dibaca.');
} catch (Throwable $e) {
    server_error($e, 'Gagal menandai semua notifikasi dibaca.');
}
