<?php
/**
 * GET /superadmin/data_detail.php
 * Mengambil satu baris penuh berdasarkan primary key dari tabel whitelist.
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

    $idRaw = trim((string)($_GET['id'] ?? ''));
    if ($idRaw === '') {
        json_response(null, 'Parameter ID baris wajib diisi.', 400);
    }

    if ($def['pk_type'] === 'int') {
        $idInt = filter_var($idRaw, FILTER_VALIDATE_INT);
        if ($idInt === false || $idInt <= 0) {
            json_response(null, 'ID baris harus berupa bilangan bulat positif.', 400);
        }
        $pkParam = (int)$idInt;
        $pkPdoType = PDO::PARAM_INT;
    } else {
        $pkParam = $idRaw;
        $pkPdoType = PDO::PARAM_STR;
    }

    $pkCol = data_explorer_quote_ident($def['primary_key']);
    $sql = data_explorer_select_sql($def) . " WHERE $pkCol = :id LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':id', $pkParam, $pkPdoType);
    $stmt->execute();
    $row = $stmt->fetch();

    if (!$row) {
        json_response(null, 'Baris data tidak ditemukan.', 404);
    }

    json_response([
        'tabel' => [
            'key'         => $def['key'],
            'label'       => $def['label'],
            'primary_key' => $def['primary_key'],
            'pk_type'     => $def['pk_type'],
        ],
        'columns' => data_explorer_columns_meta($def),
        'row'     => data_explorer_format_row($def, $row, false),
    ], 'Detail baris berhasil dimuat.');

} catch (Throwable $e) {
    data_explorer_db_error($e, 'Gagal memuat detail baris.');
}
