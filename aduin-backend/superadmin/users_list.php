<?php
/**
 * GET /superadmin/users_list.php
 * Daftar akun dengan pencarian (nama, email, NIM/NIP), filter peran & status aktif, dan paginasi.
 * Tidak pernah mengembalikan kolom password.
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('GET');

try {
    ambil_superadmin($pdo);

    $q     = trim((string)($_GET['q'] ?? ''));
    $role  = trim((string)($_GET['role'] ?? ''));
    $aktif = trim((string)($_GET['aktif'] ?? ''));
    $page  = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? 20);
    if ($limit <= 0) $limit = 20;
    if ($limit > 50) $limit = 50;

    $where  = ['1 = 1'];
    $params = [];

    if ($q !== '') {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $like = '%' . $escaped . '%';
        $where[] = "(u.nama ILIKE :q1 ESCAPE '\\'
                     OR u.email ILIKE :q2 ESCAPE '\\'
                     OR COALESCE(m.nim, d.nip, s.nip, t.nip, '') ILIKE :q3 ESCAPE '\\')";
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    if ($role !== '' && $role !== 'semua') {
        if ($role === 'pelapor') {
            $where[] = "u.role IN ('mahasiswa', 'dosen')";
        } elseif (in_array($role, ['mahasiswa', 'dosen', 'sekjur', 'teknisi', 'superadmin'], true)) {
            $where[] = "u.role = :role";
            $params[':role'] = $role;
        } else {
            json_response(null, 'Filter peran tidak valid.', 400);
        }
    }

    if ($aktif !== '' && $aktif !== 'semua') {
        $aktifLower = strtolower($aktif);
        if (in_array($aktifLower, ['ya', '1', 'true', 'aktif'], true)) {
            $where[] = "u.aktif = TRUE";
        } elseif (in_array($aktifLower, ['tidak', '0', 'false', 'nonaktif'], true)) {
            $where[] = "u.aktif = FALSE";
        } else {
            json_response(null, 'Filter status akun harus semua, ya, atau tidak.', 400);
        }
    }

    $whereSql = implode(' AND ', $where);
    $joins = "FROM users u
              LEFT JOIN mahasiswa m ON m.id_user = u.id_user
              LEFT JOIN dosen d     ON d.id_user = u.id_user
              LEFT JOIN sekjur s    ON s.id_user = u.id_user
              LEFT JOIN teknisi t   ON t.id_user = u.id_user";

    $stmtTotal = $pdo->prepare("SELECT COUNT(*) $joins WHERE $whereSql");
    foreach ($params as $k => $v) {
        $stmtTotal->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmtTotal->execute();
    $total = (int)$stmtTotal->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $limit));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $limit;

    $sql = "SELECT u.id_user, u.nama, u.email, u.role, u.foto_user, u.email_terverifikasi, u.aktif,
                   COALESCE(m.nim, d.nip, s.nip, t.nip) AS nomor_induk,
                   m.prodi,
                   d.bidang_keahlian,
                   s.jabatan,
                   t.spesialisasi,
                   t.status AS status_teknisi
            $joins
            WHERE $whereSql
            ORDER BY u.id_user DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $jabatanDefault = [
        'mahasiswa'  => 'Mahasiswa',
        'dosen'      => 'Dosen',
        'sekjur'     => 'Sekretaris Jurusan',
        'teknisi'    => 'Teknisi',
        'superadmin' => 'Super Admin',
    ];

    $items = [];
    foreach ($stmt->fetchAll() as $r) {
        $items[] = [
            'id_user'             => (int)$r['id_user'],
            'nama'                => $r['nama'],
            'email'               => $r['email'],
            'role'                => $r['role'],
            'label_peran'         => $jabatanDefault[$r['role']] ?? $r['role'],
            'foto_user'           => $r['foto_user'],
            'nomor_induk'         => $r['nomor_induk'],
            'prodi'               => $r['prodi'],
            'bidang_keahlian'     => $r['bidang_keahlian'],
            'jabatan'             => $r['jabatan'] ?: ($jabatanDefault[$r['role']] ?? $r['role']),
            'spesialisasi'        => $r['spesialisasi'],
            'status_teknisi'      => $r['status_teknisi'],
            'email_terverifikasi' => pg_bool($r['email_terverifikasi']),
            'aktif'               => pg_bool($r['aktif']),
        ];
    }

    json_response([
        'items' => $items,
        'total' => $total,
        'meta'  => [
            'total'       => $total,
            'page'        => $page,
            'limit'       => $limit,
            'total_pages' => $totalPages,
        ],
    ], 'Daftar akun berhasil dimuat.');

} catch (Throwable $e) {
    server_error($e, 'Gagal memuat daftar akun.');
}
