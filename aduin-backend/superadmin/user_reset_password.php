<?php
/**
 * POST /superadmin/user_reset_password.php
 * Menetapkan password baru untuk akun lain (diketik admin min. 8 karakter atau acak otomatis).
 * Wajib konfirmasi password_admin. Password acak ditampilkan satu kali di respons.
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
    $passwordBaru  = (string)($input['password_baru'] ?? $input['password'] ?? '');
    $autoPassword  = !empty($input['auto_password']) || $passwordBaru === '';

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

    $passwordSementara = null;
    if ($autoPassword) {
        $passwordSementara = buat_password_sementara(12);
        $passwordFinal     = $passwordSementara;
    } else {
        if (strlen($passwordBaru) < 8) {
            json_response(null, 'Password baru minimal 8 karakter.', 400);
        }
        $passwordFinal = $passwordBaru;
    }

    $pdo->prepare("UPDATE users SET password = :p WHERE id_user = :id")
        ->execute([':p' => password_hash($passwordFinal, PASSWORD_DEFAULT), ':id' => $idTarget]);

    catat_audit(
        $pdo,
        (int)$admin['id_user'],
        'reset_password',
        'users',
        (string)$idTarget,
        "Mereset kolom password akun {$target['nama']} ({$target['email']})"
    );

    $resp = [
        'id_user' => (int)$target['id_user'],
        'nama'    => $target['nama'],
        'email'   => $target['email'],
        'role'    => $target['role'],
    ];
    if ($passwordSementara !== null) {
        $resp['password_sementara'] = $passwordSementara;
    }

    json_response(
        $resp,
        $passwordSementara !== null
            ? 'Password sementara berhasil dibuat. Salin sekarang karena tidak akan ditampilkan lagi.'
            : 'Password akun berhasil diperbarui.'
    );

} catch (Throwable $e) {
    server_error($e, 'Gagal mereset password akun.');
}
