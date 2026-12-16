<?php
/**
 * POST / DELETE /superadmin/user_delete.php
 * Menghapus akun yang belum memiliki data terkait (laporan, tugas, riwayat, audit).
 * Wajib konfirmasi password_admin. Tidak bisa menghapus diri sendiri atau Super Admin terakhir.
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('POST', 'DELETE');

try {
    $admin = ambil_superadmin($pdo);
    $input = get_input();

    $idTarget      = (int)($input['id_user'] ?? $_GET['id_user'] ?? 0);
    $passwordAdmin = (string)($input['password_admin'] ?? '');

    if ($idTarget <= 0) {
        json_response(null, 'ID akun wajib diisi.', 400);
    }

    verifikasi_password_admin($pdo, (int)$admin['id_user'], $passwordAdmin);

    if ($idTarget === (int)$admin['id_user']) {
        json_response(null, 'Anda tidak dapat menghapus akun Anda sendiri.', 409);
    }

    $stmt = $pdo->prepare("SELECT id_user, nama, email, role FROM users WHERE id_user = :id");
    $stmt->execute([':id' => $idTarget]);
    $target = $stmt->fetch();
    if (!$target) {
        json_response(null, 'Akun tidak ditemukan.', 404);
    }

    if ($target['role'] === 'superadmin') {
        $cekSuper = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'superadmin' AND aktif = TRUE AND id_user <> :id");
        $cekSuper->execute([':id' => $idTarget]);
        if ((int)$cekSuper->fetchColumn() === 0) {
            json_response(null, 'Tidak dapat menghapus Super Admin aktif terakhir.', 409);
        }
    }

    $kaitan = cek_keterkaitan_user($pdo, $idTarget);
    $daftarTerkait = [];
    if ($kaitan['laporan'] > 0) $daftarTerkait[] = $kaitan['laporan'] . ' laporan pengaduan';
    if ($kaitan['tugas'] > 0)   $daftarTerkait[] = $kaitan['tugas'] . ' tugas teknisi';
    if ($kaitan['riwayat'] > 0) $daftarTerkait[] = $kaitan['riwayat'] . ' riwayat status';
    if ($kaitan['audit'] > 0)   $daftarTerkait[] = $kaitan['audit'] . ' catatan audit';

    if ($daftarTerkait) {
        json_response(
            ['keterkaitan' => $kaitan],
            'Akun tidak dapat dihapus karena masih memiliki ' . implode(', ', $daftarTerkait)
            . '. Gunakan aksi Nonaktifkan agar riwayat data tetap utuh.',
            409
        );
    }

    $pdo->beginTransaction();
    $tabelMap = [
        'mahasiswa' => 'mahasiswa',
        'dosen'     => 'dosen',
        'sekjur'    => 'sekjur',
        'teknisi'   => 'teknisi',
    ];
    if (isset($tabelMap[$target['role']])) {
        $t = $tabelMap[$target['role']];
        $pdo->prepare("DELETE FROM $t WHERE id_user = :id")->execute([':id' => $idTarget]);
    }
    $pdo->prepare("DELETE FROM users WHERE id_user = :id")->execute([':id' => $idTarget]);
    $pdo->commit();

    catat_audit(
        $pdo,
        (int)$admin['id_user'],
        'hapus_akun',
        'users',
        (string)$idTarget,
        "Menghapus akun {$target['nama']} ({$target['email']}, peran {$target['role']})"
    );

    json_response(['id_user' => $idTarget], 'Akun berhasil dihapus permanen.');

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $code = (string)$e->getCode();
    if (in_array($code, ['23503', '23505'], true)) {
        json_response(
            null,
            terjemahkan_error_db($e, 'Akun tidak dapat dihapus karena masih terkait data lain. Gunakan aksi Nonaktifkan.'),
            409
        );
    }
    if (in_array($code, ['23502', '22P02'], true)) {
        json_response(null, terjemahkan_error_db($e, 'Parameter tidak valid.'), 422);
    }
    server_error($e, 'Gagal menghapus akun.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    server_error($e, 'Gagal menghapus akun.');
}
