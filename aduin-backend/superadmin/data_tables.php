<?php
/**
 * GET /superadmin/data_tables.php
 * Daftar tabel yang diizinkan di Data Explorer beserta label, jumlah baris, dan kolom terlihat.
 */

define('ADUIN_DATA_EXPLORER', true);

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';
require_once __DIR__ . '/data_registry.php';

cors();
require_method('GET');

try {
    ambil_superadmin($pdo);

    $reg = data_explorer_registry();
    $countParts = [];
    foreach (array_keys($reg) as $key) {
        $countParts[] = '(SELECT COUNT(*) FROM "public".' . data_explorer_quote_ident($key) . ') AS '
            . data_explorer_quote_ident($key);
    }
    $counts = $pdo->query('SELECT ' . implode(', ', $countParts))->fetch() ?: [];

    $tables = [];
    foreach ($reg as $key => $def) {
        $def['key'] = $key;
        $tables[] = [
            'key'          => $key,
            'label'        => $def['label'],
            'deskripsi'    => $def['deskripsi'],
            'primary_key'  => $def['primary_key'],
            'pk_type'      => $def['pk_type'],
            'default_sort' => $def['default_sort'],
            'default_dir'  => $def['default_dir'],
            'permissions'  => $def['permissions'],
            'jumlah_baris' => (int)($counts[$key] ?? 0),
            'columns'      => data_explorer_columns_meta($def),
        ];
    }

    json_response(['tables' => $tables], 'Daftar tabel Data Explorer berhasil dimuat.');

} catch (Throwable $e) {
    data_explorer_db_error($e, 'Gagal memuat daftar tabel Data Explorer.');
}
