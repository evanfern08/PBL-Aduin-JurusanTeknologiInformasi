<?php
/**
 * POST / PATCH /superadmin/user_toggle.php
 * Mengaktifkan atau menonaktifkan akun (kolom users.aktif).
 * Menolak menonaktifkan diri sendiri atau Super Admin terakhir yang aktif.
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('POST', 'PATCH');

try {
    $admin = ambil_superadmin($pdo);
    $input = get_input();

    $idTarget = (int)($input['id_user'] ?? 0);
    if ($idTarget <= 0) {
        json_response(null, 'ID akun wajib diisi.', 400);
    }

    $stmt = $pdo->prepare("SELECT id_user, nama, email, role, aktif FROM users WHERE id_user = :id");
    $stmt->execute([':id' => $idTarget]);
    $target = $stmt->fetch();
    if (!$target) {
        json_response(null, 'Akun tidak ditemukan.', 404);
    }

    $aktifSaatIni = pg_bool($target['aktif']);
    $aktifBaru    = array_key_exists('aktif', $input) ? pg_bool($input['aktif']) : !$aktifSaatIni;

    if (!$aktifBaru) {
        if ($idTarget === (int)$admin['id_user']) {
            json_response(null, 'Anda tidak dapat menonaktifkan akun Anda sendiri.', 409);
        }
        if ($target['role'] === 'superadmin') {
            $cek = $pdo->prepare(
                "SELECT COUNT(*) FROM users WHERE role = 'superadmin' AND aktif = TRUE AND id_user <> :id"
            );
            $cek->execute([':id' => $idTarget]);
            if ((int)$cek->fetchColumn() === 0) {
                json_response(null, 'Tidak dapat menonaktifkan Super Admin aktif terakhir.', 409);
            }
        }
    }

    $up = $pdo->prepare("UPDATE users SET aktif = :aktif WHERE id_user = :id");
    $up->bindValue(':aktif', $aktifBaru, PDO::PARAM_BOOL);
    $up->bindValue(':id', $idTarget, PDO::PARAM_INT);
    $up->execute();

    $aksi = $aktifBaru ? 'aktifkan_akun' : 'nonaktifkan_akun';
    $label = $aktifBaru ? 'Mengaktifkan' : 'Menonaktifkan';
    catat_audit(
        $pdo,
        (int)$admin['id_user'],
        $aksi,
        'users',
        (string)$idTarget,
        "$label akun {$target['nama']} ({$target['email']}, peran {$target['role']})"
    );

    json_response([
        'id_user' => (int)$target['id_user'],
        'nama'    => $target['nama'],
        'email'   => $target['email'],
        'role'    => $target['role'],
        'aktif'   => $aktifBaru,
    ], $aktifBaru ? 'Akun berhasil diaktifkan.' : 'Akun berhasil dinonaktifkan.');

} catch (Throwable $e) {
    server_error($e, 'Gagal mengubah status akun.');
}
