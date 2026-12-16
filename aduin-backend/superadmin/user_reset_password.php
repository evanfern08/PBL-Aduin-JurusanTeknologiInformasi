<?php
/**
 * POST /superadmin/user_reset_password.php
 * Membuat password sementara acak, menyimpan hash-nya, dan menampilkan password
 * sementara satu kali di respons. Wajib konfirmasi password_admin.
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('POST');

try {
    $admin = ambil_superadmin($pdo);
    $input = get_input();

    $idTarget      = (int)($input['id_user'] ?? 0);
    $passwordAdmin = (string)($input['password_admin'] ?? '');

    if ($idTarget <= 0) {
        json_response(null, 'ID akun wajib diisi.', 400);
    }

    verifikasi_password_admin($pdo, (int)$admin['id_user'], $passwordAdmin);

    $stmt = $pdo->prepare("SELECT id_user, nama, email, role FROM users WHERE id_user = :id");
    $stmt->execute([':id' => $idTarget]);
    $target = $stmt->fetch();
    if (!$target) {
        json_response(null, 'Akun tidak ditemukan.', 404);
    }

    $passwordSementara = buat_password_sementara(12);
    $hashBaru          = password_hash($passwordSementara, PASSWORD_DEFAULT);

    $pdo->prepare("UPDATE users SET password = :p WHERE id_user = :id")
        ->execute([':p' => $hashBaru, ':id' => $idTarget]);

    catat_audit(
        $pdo,
        (int)$admin['id_user'],
        'reset_password',
        'users',
        (string)$idTarget,
        "Mereset password akun {$target['nama']} ({$target['email']}, peran {$target['role']})"
    );

    json_response([
        'id_user'            => (int)$target['id_user'],
        'nama'               => $target['nama'],
        'email'              => $target['email'],
        'role'               => $target['role'],
        'password_sementara' => $passwordSementara,
    ], 'Password sementara berhasil dibuat. Salin dan berikan langsung kepada pengguna.');

} catch (Throwable $e) {
    server_error($e, 'Gagal mereset password akun.');
}
