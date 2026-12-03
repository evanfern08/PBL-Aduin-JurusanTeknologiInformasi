<?php
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/fungsi.php';

cors();
require_method('POST');

try {
    $pelapor = autentikasi_token($pdo, ['mahasiswa', 'dosen']);
    $input = get_input();
    $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || $id <= 0) {
        json_response(null, 'ID notifikasi tidak valid.', 400);
    }

    $update = $pdo->prepare(
        'UPDATE notifikasi SET dibaca_pada = NOW()
         WHERE id_notifikasi = :id AND id_pelapor = :id_pelapor AND dibaca_pada IS NULL'
    );
    $update->execute([':id' => $id, ':id_pelapor' => (int)$pelapor['id_user']]);
    if ($update->rowCount() === 0) {
        $exists = $pdo->prepare(
            'SELECT 1 FROM notifikasi WHERE id_notifikasi = :id AND id_pelapor = :id_pelapor'
        );
        $exists->execute([':id' => $id, ':id_pelapor' => (int)$pelapor['id_user']]);
        if (!$exists->fetchColumn()) {
            json_response(null, 'Notifikasi tidak ditemukan.', 404);
        }
    }

    json_response(['id' => $id, 'dibaca' => true], 'Notifikasi ditandai sudah dibaca.');
} catch (Throwable $e) {
    error_log('[ADUIN] Gagal menandai notifikasi dibaca: ' . $e->getMessage());
    json_response(null, 'Gagal menandai notifikasi dibaca.', 500);
}
