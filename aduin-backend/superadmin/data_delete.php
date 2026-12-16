<?php
/**
 * POST / DELETE /superadmin/data_delete.php
 * Menghapus satu baris pada tabel Data Explorer yang mengizinkan delete di registri.
 * Mewajibkan konfirmasi_id sama dengan primary key baris yang dihapus.
 */

define('ADUIN_DATA_EXPLORER', true);

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';
require_once __DIR__ . '/data_registry.php';

cors();
require_method('POST', 'DELETE');

try {
    $admin = ambil_superadmin($pdo);
    $input = get_input();

    $tabelKey = trim((string)($input['tabel'] ?? $_GET['tabel'] ?? ''));
    $def      = data_explorer_ambil_tabel($tabelKey);

    if (empty($def['permissions']['delete'])) {
        json_response(null, "Penghapusan tidak diizinkan pada tabel {$def['label']}.", 403);
    }

    $idRaw        = trim((string)($input['id'] ?? $_GET['id'] ?? ''));
    $konfirmasiId = trim((string)($input['konfirmasi_id'] ?? ''));

    if ($idRaw === '') {
        json_response(null, 'ID baris wajib diisi.', 422);
    }
    if ($konfirmasiId === '' || $konfirmasiId !== $idRaw) {
        json_response(null, 'Konfirmasi ID tidak cocok. Ketik ID baris yang sama untuk menghapus.', 422);
    }

    if ($def['pk_type'] === 'int') {
        $idInt = filter_var($idRaw, FILTER_VALIDATE_INT);
        if ($idInt === false || $idInt <= 0) {
            json_response(null, 'ID baris harus berupa bilangan bulat positif.', 422);
        }
        $pkVal = (int)$idInt;
        $pkPdoType = PDO::PARAM_INT;
    } else {
        $pkVal = $idRaw;
        $pkPdoType = PDO::PARAM_STR;
    }

    $tableSql = '"public".' . data_explorer_quote_ident($def['key']);
    $pkSql    = data_explorer_quote_ident($def['primary_key']);

    $stmtOld = $pdo->prepare(data_explorer_select_sql($def) . " WHERE $pkSql = :pk LIMIT 1");
    $stmtOld->bindValue(':pk', $pkVal, $pkPdoType);
    $stmtOld->execute();
    $oldRow = $stmtOld->fetch();
    if (!$oldRow) {
        json_response(null, 'Baris data tidak ditemukan.', 404);
    }

    // Cek keterkaitan pengaduan untuk ruangan dan kategori_fasilitas
    if ($def['key'] === 'ruangan') {
        $pakai = $pdo->prepare("SELECT COUNT(*) FROM pengaduan WHERE id_ruangan = :id");
        $pakai->bindValue(':id', $pkVal, PDO::PARAM_INT);
        $pakai->execute();
        $jumlah = (int)$pakai->fetchColumn();
        if ($jumlah > 0) {
            json_response(['jumlah_laporan' => $jumlah], "Dipakai oleh $jumlah laporan, tidak bisa dihapus.", 409);
        }
    } elseif ($def['key'] === 'kategori_fasilitas') {
        $pakai = $pdo->prepare("SELECT COUNT(*) FROM pengaduan WHERE id_fasilitas = :id");
        $pakai->bindValue(':id', $pkVal, PDO::PARAM_INT);
        $pakai->execute();
        $jumlah = (int)$pakai->fetchColumn();
        if ($jumlah > 0) {
            json_response(['jumlah_laporan' => $jumlah], "Dipakai oleh $jumlah laporan, tidak bisa dihapus.", 409);
        }
    }

    $pdo->beginTransaction();
    $del = $pdo->prepare("DELETE FROM $tableSql WHERE $pkSql = :pk");
    $del->bindValue(':pk', $pkVal, $pkPdoType);
    $del->execute();

    if ($del->rowCount() === 0) {
        $pdo->rollBack();
        json_response(null, 'Baris data tidak ditemukan.', 404);
    }
    $pdo->commit();

    $labelNama = $oldRow['nama_ruangan'] ?? $oldRow['nama_kategori'] ?? ('#' . $pkVal);
    catat_audit(
        $pdo,
        (int)$admin['id_user'],
        'hapus_data',
        $def['key'],
        (string)$pkVal,
        "Menghapus baris dari {$def['key']} #$pkVal ($labelNama)"
    );

    json_response(['tabel' => $def['key'], 'id' => $pkVal], 'Baris data berhasil dihapus.');

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $code = (string)$e->getCode();
    if ($code === '23503') {
        json_response(null, 'Data masih dipakai oleh laporan atau tabel lain, tidak bisa dihapus.', 409);
    }
    if ($code === '22P02') {
        json_response(null, 'Format ID tidak valid.', 422);
    }
    data_explorer_db_error($e, 'Gagal menghapus baris data.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    data_explorer_db_error($e, 'Gagal menghapus baris data.');
}
