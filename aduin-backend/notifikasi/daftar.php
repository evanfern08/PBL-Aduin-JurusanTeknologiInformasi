<?php
require_once __DIR__ . '/../fungsi.php';
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../auth_token.php';
require_once __DIR__ . '/../notifikasi_helper.php';

cors();
require_method('GET');

try {
    $user = aduin_user_dari_access_token($pdo);
    $filter = $_GET['filter'] ?? 'semua';
    if (!in_array($filter, ['semua', 'belum_dibaca'], true)) {
        json_response(null, 'Filter notifikasi tidak valid.', 400);
    }

    $limitInput = filter_var($_GET['limit'] ?? 20, FILTER_VALIDATE_INT);
    if ($limitInput === false || $limitInput < 1) {
        json_response(null, 'Limit harus berupa angka positif.', 400);
    }
    $limit = min($limitInput, 50);
    $pageInput = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
    if ($pageInput === false || $pageInput < 1) {
        json_response(null, 'Halaman harus berupa angka positif.', 400);
    }

    $stmtUnread = $pdo->prepare(
        'SELECT COUNT(*) FROM notifikasi WHERE id_pelapor = :penerima AND dibaca_pada IS NULL'
    );
    $stmtUnread->execute([':penerima' => $user['id_user']]);
    $unreadCount = (int)$stmtUnread->fetchColumn();

    $where = ' WHERE id_pelapor = :penerima';
    if ($filter === 'belum_dibaca') {
        $where .= ' AND dibaca_pada IS NULL';
    }
    $stmtTotal = $pdo->prepare('SELECT COUNT(*) FROM notifikasi' . $where);
    $stmtTotal->execute([':penerima' => $user['id_user']]);
    $total = (int)$stmtTotal->fetchColumn();
    $totalPages = (int)ceil($total / $limit);
    $page = min($pageInput, max(1, $totalPages));

    $stmtItems = $pdo->prepare(
        'SELECT id_notifikasi, id_pengaduan, tipe, judul, pesan, dibaca_pada, dibuat_pada
         FROM notifikasi' . $where . '
         ORDER BY dibuat_pada DESC, id_notifikasi DESC
         LIMIT :limit OFFSET :offset'
    );
    $stmtItems->bindValue(':penerima', $user['id_user'], PDO::PARAM_INT);
    $stmtItems->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmtItems->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
    $stmtItems->execute();

    $items = array_map(static function (array $row): array {
        return [
            'id_notifikasi' => (int)$row['id_notifikasi'],
            'id_pengaduan' => (int)$row['id_pengaduan'],
            'tipe' => $row['tipe'],
            'judul' => $row['judul'],
            'pesan' => $row['pesan'],
            'dibaca_pada' => notif_waktu_iso8601($row['dibaca_pada']),
            'dibuat_pada' => notif_waktu_iso8601($row['dibuat_pada']),
        ];
    }, $stmtItems->fetchAll());

    json_response([
        'items' => $items,
        'unread_count' => $unreadCount,
        'total' => $total,
        'page' => $page,
        'limit' => $limit,
        'total_pages' => $totalPages,
    ], 'Notifikasi berhasil dimuat.');
} catch (Throwable $e) {
    server_error($e, 'Gagal memuat notifikasi.');
}
