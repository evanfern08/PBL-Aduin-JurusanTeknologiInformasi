<?php
/**
 * Koneksi Database PostgreSQL (PDO)
 * Mata Kuliah: Pemrograman Web
 * Pengaturan ada di config.php
 */

$ADUIN = require __DIR__ . '/config.php';
require_once __DIR__ . '/fungsi.php';

try {
    $pdo = new PDO(
        "pgsql:host={$ADUIN['db_host']};port={$ADUIN['db_port']};dbname={$ADUIN['db_name']}",
        $ADUIN['db_user'],
        $ADUIN['db_pass'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    $pdo->exec("SET TIME ZONE '" . $ADUIN['timezone'] . "'");
} catch (PDOException $e) {
    error_log('[ADUIN] Koneksi database gagal: ' . $e->getMessage());
    json_response(null, 'Koneksi database gagal. Pastikan konfigurasi database dan ekstensi PDO PostgreSQL tersedia.', 500);
}
