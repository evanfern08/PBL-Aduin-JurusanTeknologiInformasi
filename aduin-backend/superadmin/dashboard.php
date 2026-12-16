<?php
/**
 * GET /superadmin/dashboard.php
 * Endpoint uji Fase 1 khusus Super Admin: mengembalikan ringkasan jumlah akun per peran.
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('GET');

try {
    $admin = ambil_superadmin($pdo);

    $stmt = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            COUNT(*) FILTER (WHERE role IN ('mahasiswa', 'dosen')) AS pelapor,
            COUNT(*) FILTER (WHERE role = 'mahasiswa') AS mahasiswa,
            COUNT(*) FILTER (WHERE role = 'dosen') AS dosen,
            COUNT(*) FILTER (WHERE role = 'sekjur') AS verifikator,
            COUNT(*) FILTER (WHERE role = 'teknisi') AS teknisi,
            COUNT(*) FILTER (WHERE role = 'superadmin') AS superadmin,
            COUNT(*) FILTER (WHERE NOT aktif) AS nonaktif,
            COUNT(*) FILTER (WHERE role IN ('mahasiswa', 'dosen') AND NOT email_terverifikasi) AS belum_terverifikasi
         FROM users"
    );
    $row = $stmt->fetch();

    json_response([
        'admin' => [
            'id_user' => (int)$admin['id_user'],
            'nama'    => $admin['nama'],
            'email'   => $admin['email'],
        ],
        'akun_per_peran' => [
            'total'               => (int)($row['total'] ?? 0),
            'pelapor'             => (int)($row['pelapor'] ?? 0),
            'mahasiswa'           => (int)($row['mahasiswa'] ?? 0),
            'dosen'               => (int)($row['dosen'] ?? 0),
            'verifikator'         => (int)($row['verifikator'] ?? 0),
            'teknisi'             => (int)($row['teknisi'] ?? 0),
            'superadmin'          => (int)($row['superadmin'] ?? 0),
            'nonaktif'            => (int)($row['nonaktif'] ?? 0),
            'belum_terverifikasi' => (int)($row['belum_terverifikasi'] ?? 0),
        ],
    ], 'Data dashboard Super Admin berhasil dimuat.');

} catch (Throwable $e) {
    server_error($e, 'Gagal memuat dashboard Super Admin.');
}
