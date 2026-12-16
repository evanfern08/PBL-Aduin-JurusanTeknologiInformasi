<?php
/**
 * GET /superadmin/master_list.php
 * Daftar data master (ruangan | kategori) dengan pencarian, jumlah laporan pemakai, dan paginasi.
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('GET');

try {
    ambil_superadmin($pdo);

    $jenis = trim((string)($_GET['jenis'] ?? ''));
    if (!in_array($jenis, ['ruangan', 'kategori'], true)) {
        json_response(null, 'Parameter jenis harus ruangan atau kategori.', 400);
    }

    $q     = trim((string)($_GET['q'] ?? ''));
    $page  = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? 20);
    if ($limit <= 0) $limit = 20;
    if ($limit > 50) $limit = 50;

    $where  = ['1 = 1'];
    $params = [];

    if ($q !== '') {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $like = '%' . $escaped . '%';
        if ($jenis === 'ruangan') {
            $where[] = "(r.nama_ruangan ILIKE :q1 ESCAPE '\\' OR CAST(r.lantai AS TEXT) ILIKE :q2 ESCAPE '\\')";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        } else {
            $where[] = "(k.nama_kategori ILIKE :q1 ESCAPE '\\' OR COALESCE(k.deskripsi, '') ILIKE :q2 ESCAPE '\\')";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
    }

    $whereSql = implode(' AND ', $where);

    if ($jenis === 'ruangan') {
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM ruangan r WHERE $whereSql");
        foreach ($params as $k => $v) {
            $stmtTotal->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmtTotal->execute();
        $total = (int)$stmtTotal->fetchColumn();

        $totalPages = max(1, (int)ceil($total / $limit));
        if ($page > $totalPages) $page = $totalPages;
        $offset = ($page - 1) * $limit;

        $sql = "SELECT r.id_ruangan, r.nama_ruangan, r.lantai,
                       (SELECT COUNT(*) FROM pengaduan p WHERE p.id_ruangan = r.id_ruangan) AS jumlah_laporan
                FROM ruangan r
                WHERE $whereSql
                ORDER BY r.lantai ASC, r.nama_ruangan ASC, r.id_ruangan ASC
                LIMIT :limit OFFSET :offset";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = array_map(static function (array $row): array {
            return [
                'id'             => (int)$row['id_ruangan'],
                'id_ruangan'     => (int)$row['id_ruangan'],
                'nama_ruangan'   => $row['nama_ruangan'],
                'lantai'         => (int)$row['lantai'],
                'jumlah_laporan' => (int)$row['jumlah_laporan'],
            ];
        }, $stmt->fetchAll());
    } else {
        $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM kategori_fasilitas k WHERE $whereSql");
        foreach ($params as $k => $v) {
            $stmtTotal->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmtTotal->execute();
        $total = (int)$stmtTotal->fetchColumn();

        $totalPages = max(1, (int)ceil($total / $limit));
        if ($page > $totalPages) $page = $totalPages;
        $offset = ($page - 1) * $limit;

        $sql = "SELECT k.id_fasilitas, k.nama_kategori, k.deskripsi,
                       (SELECT COUNT(*) FROM pengaduan p WHERE p.id_fasilitas = k.id_fasilitas) AS jumlah_laporan
                FROM kategori_fasilitas k
                WHERE $whereSql
                ORDER BY k.id_fasilitas ASC
                LIMIT :limit OFFSET :offset";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = array_map(static function (array $row): array {
            return [
                'id'             => (int)$row['id_fasilitas'],
                'id_fasilitas'   => (int)$row['id_fasilitas'],
                'nama_kategori'  => $row['nama_kategori'],
                'deskripsi'      => $row['deskripsi'],
                'jumlah_laporan' => (int)$row['jumlah_laporan'],
            ];
        }, $stmt->fetchAll());
    }

    json_response([
        'jenis' => $jenis,
        'items' => $items,
        'total' => $total,
        'meta'  => [
            'total'       => $total,
            'page'        => $page,
            'limit'       => $limit,
            'total_pages' => $totalPages,
        ],
    ], 'Data master berhasil dimuat.');

} catch (Throwable $e) {
    server_error($e, 'Gagal memuat data master.');
}
