<?php
/**
 * GET /superadmin/data_list.php
 * Daftar baris dari tabel whitelist dengan pencarian, pengurutan, dan paginasi (maks 50).
 * Teks panjang dipotong 200 karakter untuk tampilan daftar.
 */

define('ADUIN_DATA_EXPLORER', true);

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';
require_once __DIR__ . '/data_registry.php';

cors();
require_method('GET');

try {
    ambil_superadmin($pdo);

    $tabelKey = trim((string)($_GET['tabel'] ?? ''));
    $def = data_explorer_ambil_tabel($tabelKey);

    $q     = trim((string)($_GET['q'] ?? ''));
    $urut  = trim((string)($_GET['urut'] ?? ''));
    $arah  = trim((string)($_GET['arah'] ?? ''));
    $page  = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? 20);
    if ($limit <= 0) $limit = 20;
    if ($limit > 50) $limit = 50;

    $parts = data_explorer_build_query_parts($def, $q, $urut, $arah);
    $fromSql = 'FROM "public".' . data_explorer_quote_ident($def['key']);

    $stmtTotal = $pdo->prepare("SELECT COUNT(*) $fromSql WHERE {$parts['where_sql']}");
    foreach ($parts['params'] as $k => $v) {
        $stmtTotal->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmtTotal->execute();
    $total = (int)$stmtTotal->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $limit));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $limit;

    $sql = data_explorer_select_sql($def)
        . " WHERE {$parts['where_sql']}"
        . " ORDER BY {$parts['order_sql']}"
        . " LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($parts['params'] as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[] = data_explorer_format_row($def, $row, true);
    }

    json_response([
        'tabel' => [
            'key'         => $def['key'],
            'label'       => $def['label'],
            'deskripsi'   => $def['deskripsi'],
            'primary_key' => $def['primary_key'],
            'pk_type'     => $def['pk_type'],
            'permissions' => $def['permissions'],
        ],
        'columns' => data_explorer_columns_meta($def),
        'rows'    => $rows,
        'total'   => $total,
        'meta'    => [
            'total'       => $total,
            'page'        => $page,
            'limit'       => $limit,
            'total_pages' => $totalPages,
            'urut'        => $parts['sort_col'],
            'arah'        => $parts['sort_dir'],
        ],
    ], 'Data tabel berhasil dimuat.');

} catch (Throwable $e) {
    data_explorer_db_error($e, 'Gagal memuat isi tabel.');
}
