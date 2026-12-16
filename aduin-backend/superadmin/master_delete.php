<?php
/**
 * POST / DELETE /superadmin/master_delete.php
 * Menghapus data master (ruangan | kategori) jika tidak dipakai oleh laporan mana pun.
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('POST', 'DELETE');

try {
    $admin = ambil_superadmin($pdo);
    $input = get_input();

    $jenis = trim((string)($input['jenis'] ?? $_GET['jenis'] ?? ''));
    if (!in_array($jenis, ['ruangan', 'kategori'], true)) {
        json_response(null, 'Jenis data master harus ruangan atau kategori.', 400);
    }

    if ($jenis === 'ruangan') {
        $id = (int)($input['id'] ?? $input['id_ruangan'] ?? $_GET['id'] ?? $_GET['id_ruangan'] ?? 0);
        if ($id <= 0) {
            json_response(null, 'ID ruangan wajib diisi.', 400);
        }

        $cek = $pdo->prepare("SELECT nama_ruangan, lantai FROM ruangan WHERE id_ruangan = :id");
        $cek->execute([':id' => $id]);
        $lama = $cek->fetch();
        if (!$lama) {
            json_response(null, 'Ruangan tidak ditemukan.', 404);
        }

        $pakai = $pdo->prepare("SELECT COUNT(*) FROM pengaduan WHERE id_ruangan = :id");
        $pakai->execute([':id' => $id]);
        $jumlah = (int)$pakai->fetchColumn();
        if ($jumlah > 0) {
            json_response(
                ['jumlah_laporan' => $jumlah],
                "Dipakai oleh $jumlah laporan, tidak bisa dihapus.",
                409
            );
        }

        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM ruangan WHERE id_ruangan = :id")->execute([':id' => $id]);
        $pdo->commit();

        catat_audit(
            $pdo,
            (int)$admin['id_user'],
            'hapus_master',
            'ruangan',
            (string)$id,
            "Menghapus ruangan \"{$lama['nama_ruangan']}\" (Lantai {$lama['lantai']})"
        );

        json_response(['id' => $id, 'jenis' => 'ruangan'], 'Ruangan berhasil dihapus.');
    }

    // ===== KATEGORI / SARPRAS =====
    $id = (int)($input['id'] ?? $input['id_fasilitas'] ?? $_GET['id'] ?? $_GET['id_fasilitas'] ?? 0);
    if ($id <= 0) {
        json_response(null, 'ID kategori/sarpras wajib diisi.', 400);
    }

    $cek = $pdo->prepare("SELECT nama_kategori FROM kategori_fasilitas WHERE id_fasilitas = :id");
    $cek->execute([':id' => $id]);
    $lama = $cek->fetch();
    if (!$lama) {
        json_response(null, 'Kategori/sarpras tidak ditemukan.', 404);
    }

    $pakai = $pdo->prepare("SELECT COUNT(*) FROM pengaduan WHERE id_fasilitas = :id");
    $pakai->execute([':id' => $id]);
    $jumlah = (int)$pakai->fetchColumn();
    if ($jumlah > 0) {
        json_response(
            ['jumlah_laporan' => $jumlah],
            "Dipakai oleh $jumlah laporan, tidak bisa dihapus.",
            409
        );
    }

    $pdo->beginTransaction();
    $pdo->prepare("DELETE FROM kategori_fasilitas WHERE id_fasilitas = :id")->execute([':id' => $id]);
    $pdo->commit();

    catat_audit(
        $pdo,
        (int)$admin['id_user'],
        'hapus_master',
        'kategori_fasilitas',
        (string)$id,
        "Menghapus kategori/sarpras \"{$lama['nama_kategori']}\""
    );

    json_response(['id' => $id, 'jenis' => 'kategori'], 'Kategori/sarpras berhasil dihapus.');

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (in_array((string)$e->getCode(), ['23503', '23505', '22P02'], true)) {
        json_response(
            null,
            terjemahkan_error_db($e, 'Data masih dipakai oleh laporan, tidak bisa dihapus.'),
            409
        );
    }
    server_error($e, 'Gagal menghapus data master.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    server_error($e, 'Gagal menghapus data master.');
}
