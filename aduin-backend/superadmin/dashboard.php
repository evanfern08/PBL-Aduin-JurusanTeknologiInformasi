<?php
/**
 * GET /superadmin/dashboard.php
 * Ringkasan Dashboard Super Admin:
 * - Jumlah akun per peran & status verifikasi/aktif
 * - Jumlah laporan per status tampilan
 * - 5 aktivitas audit terbaru
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('GET');

try {
    $admin = ambil_superadmin($pdo);

    $rowAkun = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            COUNT(*) FILTER (WHERE role IN ('mahasiswa', 'dosen')) AS pelapor,
            COUNT(*) FILTER (WHERE role = 'mahasiswa') AS mahasiswa,
            COUNT(*) FILTER (WHERE role = 'dosen') AS dosen,
            COUNT(*) FILTER (WHERE role = 'sekjur') AS verifikator,
            COUNT(*) FILTER (WHERE role = 'teknisi') AS teknisi,
            COUNT(*) FILTER (WHERE role = 'superadmin') AS superadmin,
            COUNT(*) FILTER (WHERE aktif) AS aktif,
            COUNT(*) FILTER (WHERE NOT aktif) AS nonaktif,
            COUNT(*) FILTER (WHERE role IN ('mahasiswa', 'dosen') AND NOT email_terverifikasi) AS belum_terverifikasi
         FROM users"
    )->fetch() ?: [];

    $statusUi = "lower(replace((" . sql_status_ui_case() . "), ' ', '_'))";
    $rowLaporan = $pdo->query(
        "SELECT
            COUNT(*) FILTER (WHERE lower(replace(p.status, ' ', '_')) = 'menunggu_verifikasi') AS menunggu_verifikasi,
            COUNT(*) FILTER (WHERE $statusUi = 'dalam_perbaikan') AS dalam_perbaikan,
            COUNT(*) FILTER (WHERE $statusUi = 'menunggu_review_hasil') AS menunggu_review_hasil,
            COUNT(*) FILTER (WHERE lower(replace(p.status, ' ', '_')) = 'diteruskan_ke_pusat') AS diteruskan_ke_pusat,
            COUNT(*) FILTER (WHERE lower(replace(p.status, ' ', '_')) = 'selesai') AS selesai,
            COUNT(*) FILTER (WHERE lower(replace(p.status, ' ', '_')) = 'ditolak') AS ditolak,
            COUNT(*) AS total
         FROM pengaduan p
         LEFT JOIN penanganan_tugas pt ON pt.id_pengaduan = p.id_pengaduan"
    )->fetch() ?: [];

    $aktivitas = [];
    try {
        $stmtAudit = $pdo->query(
            "SELECT al.id_log, al.id_admin, u.nama AS nama_admin, al.aksi, al.objek, al.id_objek, al.ringkasan, al.dibuat_at
             FROM audit_log al
             JOIN users u ON u.id_user = al.id_admin
             ORDER BY al.dibuat_at DESC, al.id_log DESC
             LIMIT 5"
        );
        foreach ($stmtAudit->fetchAll() as $a) {
            $aktivitas[] = [
                'id_log'     => (int)$a['id_log'],
                'id_admin'   => (int)$a['id_admin'],
                'nama_admin' => $a['nama_admin'],
                'aksi'       => $a['aksi'],
                'objek'      => $a['objek'],
                'id_objek'   => $a['id_objek'],
                'ringkasan'  => $a['ringkasan'],
                'dibuat_at'  => timestamp_iso8601_jakarta($a['dibuat_at']),
            ];
        }
    } catch (Throwable $e) {
        error_log('[ADUIN dashboard audit_log] ' . $e->getMessage());
    }

    json_response([
        'admin' => [
            'id_user' => (int)$admin['id_user'],
            'nama'    => $admin['nama'],
            'email'   => $admin['email'],
        ],
        'akun_per_peran' => [
            'total'               => (int)($rowAkun['total'] ?? 0),
            'pelapor'             => (int)($rowAkun['pelapor'] ?? 0),
            'mahasiswa'           => (int)($rowAkun['mahasiswa'] ?? 0),
            'dosen'               => (int)($rowAkun['dosen'] ?? 0),
            'verifikator'         => (int)($rowAkun['verifikator'] ?? 0),
            'teknisi'             => (int)($rowAkun['teknisi'] ?? 0),
            'superadmin'          => (int)($rowAkun['superadmin'] ?? 0),
            'aktif'               => (int)($rowAkun['aktif'] ?? 0),
            'nonaktif'            => (int)($rowAkun['nonaktif'] ?? 0),
            'belum_terverifikasi' => (int)($rowAkun['belum_terverifikasi'] ?? 0),
        ],
        'laporan_per_status' => [
            'menunggu_verifikasi'   => (int)($rowLaporan['menunggu_verifikasi'] ?? 0),
            'dalam_perbaikan'       => (int)($rowLaporan['dalam_perbaikan'] ?? 0),
            'menunggu_review_hasil' => (int)($rowLaporan['menunggu_review_hasil'] ?? 0),
            'diteruskan_ke_pusat'   => (int)($rowLaporan['diteruskan_ke_pusat'] ?? 0),
            'selesai'               => (int)($rowLaporan['selesai'] ?? 0),
            'ditolak'               => (int)($rowLaporan['ditolak'] ?? 0),
            'total'                 => (int)($rowLaporan['total'] ?? 0),
        ],
        'aktivitas_terbaru' => $aktivitas,
    ], 'Data dashboard Super Admin berhasil dimuat.');

} catch (Throwable $e) {
    server_error($e, 'Gagal memuat dashboard Super Admin.');
}
