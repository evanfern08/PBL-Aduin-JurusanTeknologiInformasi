<?php
/**
 * GET /superadmin/data_export.php
 * Ekspor tampilan saat ini (filter & urutan sama) ke CSV UTF-8 dengan BOM (maks 1000 baris).
 * Melindungi terhadap CSV injection (sel diawali =, +, -, @ diberi awalan ').
 */

define('ADUIN_DATA_EXPLORER', true);

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';
require_once __DIR__ . '/data_registry.php';

if (!headers_sent()) {
    header('Access-Control-Expose-Headers: Content-Disposition, Content-Length');
}

cors();
require_method('GET');

function csv_aman($val): string {
    if ($val === null) return '';
    if (is_bool($val)) return $val ? 'Ya' : 'Tidak';
    $str = (string)$val;
    if ($str !== '' && preg_match('/^[\t\r ]*[=+\-@]/', $str)) {
        return "'" . $str;
    }
    return $str;
}

try {
    ambil_superadmin($pdo);

    $tabelKey = trim((string)($_GET['tabel'] ?? ''));
    $def = data_explorer_ambil_tabel($tabelKey);

    $q    = trim((string)($_GET['q'] ?? ''));
    $urut = trim((string)($_GET['urut'] ?? ''));
    $arah = trim((string)($_GET['arah'] ?? ''));

    $parts = data_explorer_build_query_parts($def, $q, $urut, $arah);

    $sql = data_explorer_select_sql($def)
        . " WHERE {$parts['where_sql']}"
        . " ORDER BY {$parts['order_sql']}"
        . " LIMIT 1000";

    $stmt = $pdo->prepare($sql);
    foreach ($parts['params'] as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $namaFile = 'aduin_' . $def['key'] . '_' . date('Ymd_His') . '.csv';
    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $namaFile . '"');
        header('Cache-Control: no-store');
        http_response_code(200);
    }

    $out = fopen('php://output', 'wb');
    // UTF-8 BOM agar Excel membaca karakter UTF-8 dengan benar
    fwrite($out, "\xEF\xBB\xBF");

    $headers = [];
    $colKeys = array_keys($def['columns']);
    foreach ($def['columns'] as $colInfo) {
        $headers[] = csv_aman($colInfo['label']);
    }
    fputcsv($out, $headers);

    foreach ($rows as $rawRow) {
        $formatted = data_explorer_format_row($def, $rawRow, false);
        $line = [];
        foreach ($colKeys as $colKey) {
            $line[] = csv_aman($formatted[$colKey] ?? null);
        }
        fputcsv($out, $line);
    }

    fclose($out);
    exit;

} catch (Throwable $e) {
    data_explorer_db_error($e, 'Gagal mengekspor data CSV.');
}
