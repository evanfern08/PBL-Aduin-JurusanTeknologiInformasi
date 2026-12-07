<?php
require_once __DIR__ . '/../fungsi.php';
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../auth_token.php';
require_once __DIR__ . '/../notifikasi_helper.php';

cors();
require_method('POST');

$input = get_input();
$idNotifikasi = filter_var($input['id_notifikasi'] ?? null, FILTER_VALIDATE_INT);
if (!$idNotifikasi || $idNotifikasi <= 0) {
    json_response(null, 'ID notifikasi tidak valid.', 400);
}

try {
    $user = aduin_user_dari_access_token($pdo);
    $stmt = $pdo->prepare(
        'UPDATE notifikasi SET dibaca_pada = COALESCE(dibaca_pada, NOW())
         WHERE id_notifikasi = :id AND id_pelapor = :penerima
         RETURNING id_notifikasi, dibaca_pada'
    );
    $stmt->execute([':id' => $idNotifikasi, ':penerima' => $user['id_user']]);
    $row = $stmt->fetch();
    if (!$row) {
        json_response(null, 'Notifikasi tidak ditemukan.', 404);
    }
    json_response([
        'id_notifikasi' => (int)$row['id_notifikasi'],
        'dibaca_pada' => notif_waktu_iso8601($row['dibaca_pada']),
    ], 'Notifikasi ditandai sudah dibaca.');
} catch (Throwable $e) {
    server_error($e, 'Gagal menandai notifikasi dibaca.');
}
