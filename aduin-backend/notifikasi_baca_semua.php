<?php
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/fungsi.php';

cors();
require_method('POST');

try {
    $pelapor = autentikasi_token($pdo, ['mahasiswa', 'dosen']);
    $update = $pdo->prepare(
        'UPDATE notifikasi SET dibaca_pada = NOW()
         WHERE id_pelapor = :id_pelapor AND dibaca_pada IS NULL'
    );
    $update->execute([':id_pelapor' => (int)$pelapor['id_user']]);
    json_response(['ditandai' => $update->rowCount()], 'Semua notifikasi ditandai sudah dibaca.');
} catch (Throwable $e) {
    error_log('[ADUIN] Gagal menandai semua notifikasi dibaca: ' . $e->getMessage());
    json_response(null, 'Gagal menandai notifikasi dibaca.', 500);
}
