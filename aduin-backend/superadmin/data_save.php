<?php
/**
 * POST / PUT / PATCH /superadmin/data_save.php
 * Tambah atau ubah baris pada tabel Data Explorer yang mengizinkan operasi tulis di registri.
 */

define('ADUIN_DATA_EXPLORER', true);

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';
require_once __DIR__ . '/data_registry.php';

cors();
$method = require_method('POST', 'PUT', 'PATCH');

function validasi_nilai_kolom(string $colKey, array $colInfo, $rawVal): array {
    $label    = $colInfo['label'] ?? $colKey;
    $type     = $colInfo['type'] ?? 'text';
    $required = !empty($colInfo['required']);
    $nullable = !empty($colInfo['nullable']);

    if ($rawVal === null || (is_string($rawVal) && trim($rawVal) === '')) {
        if ($required) {
            json_response(null, "Kolom $label wajib diisi.", 422);
        }
        return [$nullable ? null : '', PDO::PARAM_NULL];
    }

    switch ($type) {
        case 'int':
            if (is_bool($rawVal)) {
                json_response(null, "Kolom $label harus berupa bilangan bulat.", 422);
            }
            $intVal = filter_var($rawVal, FILTER_VALIDATE_INT);
            if ($intVal === false) {
                json_response(null, "Kolom $label harus berupa bilangan bulat.", 422);
            }
            if (isset($colInfo['min']) && $intVal < (int)$colInfo['min']) {
                json_response(null, "Kolom $label minimal {$colInfo['min']}.", 422);
            }
            if (isset($colInfo['max']) && $intVal > (int)$colInfo['max']) {
                json_response(null, "Kolom $label maksimal {$colInfo['max']}.", 422);
            }
            return [(int)$intVal, PDO::PARAM_INT];

        case 'bool':
            return [pg_bool($rawVal), PDO::PARAM_BOOL];

        case 'timestamp':
            $str = trim((string)$rawVal);
            try {
                new DateTimeImmutable($str);
            } catch (Throwable $e) {
                json_response(null, "Format tanggal/waktu pada $label tidak valid.", 422);
            }
            return [$str, PDO::PARAM_STR];

        default: // text
            $str = trim((string)$rawVal);
            if (isset($colInfo['max_length']) && strlen($str) > (int)$colInfo['max_length']) {
                json_response(null, "Kolom $label maksimal {$colInfo['max_length']} karakter.", 422);
            }
            if (isset($colInfo['enum']) && !in_array($str, $colInfo['enum'], true)) {
                json_response(null, "Nilai kolom $label harus salah satu dari: " . implode(', ', $colInfo['enum']) . '.', 422);
            }
            return [$str, PDO::PARAM_STR];
    }
}

try {
    $admin = ambil_superadmin($pdo);
    $input = get_input();

    $tabelKey = trim((string)($input['tabel'] ?? ''));
    $def      = data_explorer_ambil_tabel($tabelKey);

    $idRaw    = $input['id'] ?? null;
    $hasId    = ($idRaw !== null && trim((string)$idRaw) !== '');
    $isUpdate = $hasId || in_array($method, ['PUT', 'PATCH'], true);

    if ($isUpdate && !$hasId) {
        json_response(null, 'ID baris wajib diisi untuk mengubah data.', 422);
    }

    $izin = $isUpdate ? !empty($def['permissions']['update']) : !empty($def['permissions']['insert']);
    if (!$izin) {
        json_response(null, "Operasi tulis tidak diizinkan pada tabel {$def['label']}.", 403);
    }

    $dataInput = $input['data'] ?? null;
    if (!is_array($dataInput) || empty($dataInput)) {
        json_response(null, 'Data kolom yang dikirim tidak boleh kosong.', 422);
    }

    // Tolak kolom di luar daftar tulis registri
    foreach (array_keys($dataInput) as $colKey) {
        if (!is_string($colKey) || !array_key_exists($colKey, $def['columns']) || empty($def['columns'][$colKey]['editable'])) {
            json_response(null, "Kolom \"$colKey\" tidak diizinkan untuk ditulis.", 422);
        }
    }

    $pkCol = $def['primary_key'];
    $pkVal = null;
    $pkPdoType = PDO::PARAM_STR;
    if ($isUpdate) {
        if ($def['pk_type'] === 'int') {
            $idInt = filter_var($idRaw, FILTER_VALIDATE_INT);
            if ($idInt === false || $idInt <= 0) {
                json_response(null, 'ID baris harus berupa bilangan bulat positif.', 422);
            }
            $pkVal = (int)$idInt;
            $pkPdoType = PDO::PARAM_INT;
        } else {
            $pkVal = trim((string)$idRaw);
            $pkPdoType = PDO::PARAM_STR;
        }
    }

    $valuesToSave = [];
    foreach ($def['columns'] as $colKey => $colInfo) {
        if (empty($colInfo['editable'])) continue;
        if (!$isUpdate || array_key_exists($colKey, $dataInput)) {
            $raw = $dataInput[$colKey] ?? null;
            $valuesToSave[$colKey] = validasi_nilai_kolom($colKey, $colInfo, $raw);
        }
    }

    if (empty($valuesToSave)) {
        json_response(null, 'Tidak ada kolom valid yang dikirim.', 422);
    }

    $tableSql = '"public".' . data_explorer_quote_ident($def['key']);
    $pkSql    = data_explorer_quote_ident($pkCol);

    // Cek duplikat case-insensitive untuk kolom dengan unique_ci
    foreach ($valuesToSave as $colKey => [$val, $pdoType]) {
        $colInfo = $def['columns'][$colKey];
        if (!empty($colInfo['unique_ci']) && is_string($val) && $val !== '') {
            $colSql = data_explorer_quote_ident($colKey);
            if ($isUpdate) {
                $dup = $pdo->prepare("SELECT COUNT(*) FROM $tableSql WHERE lower(trim($colSql)) = lower(:v) AND $pkSql <> :pk");
                $dup->bindValue(':v', $val, PDO::PARAM_STR);
                $dup->bindValue(':pk', $pkVal, $pkPdoType);
            } else {
                $dup = $pdo->prepare("SELECT COUNT(*) FROM $tableSql WHERE lower(trim($colSql)) = lower(:v)");
                $dup->bindValue(':v', $val, PDO::PARAM_STR);
            }
            $dup->execute();
            if ((int)$dup->fetchColumn() > 0) {
                json_response(null, "{$colInfo['label']} \"$val\" sudah ada.", 409);
            }
        }
    }

    $pdo->beginTransaction();

    if (!$isUpdate) {
        $colsSql = [];
        $phSql   = [];
        foreach (array_keys($valuesToSave) as $i => $colKey) {
            $colsSql[] = data_explorer_quote_ident($colKey);
            $phSql[]   = ':v' . $i;
        }
        $sqlIns = "INSERT INTO $tableSql (" . implode(', ', $colsSql) . ") VALUES (" . implode(', ', $phSql) . ") RETURNING $pkSql";
        $stmtIns = $pdo->prepare($sqlIns);
        foreach (array_values($valuesToSave) as $i => [$val, $pdoType]) {
            $stmtIns->bindValue(':v' . $i, $val, $val === null ? PDO::PARAM_NULL : $pdoType);
        }
        $stmtIns->execute();
        $newId = $stmtIns->fetchColumn();
        $pkVal = $def['pk_type'] === 'int' ? (int)$newId : (string)$newId;
        $pkPdoType = $def['pk_type'] === 'int' ? PDO::PARAM_INT : PDO::PARAM_STR;

        $perubahan = [];
        foreach ($valuesToSave as $colKey => [$val, $_]) {
            $perubahan[] = "$colKey=" . ($val === null ? 'NULL' : (is_bool($val) ? ($val ? 'true' : 'false') : (string)$val));
        }
        $ringkasan = "Menambah baris di {$def['key']} (" . implode(', ', $perubahan) . ')';
    } else {
        $stmtOld = $pdo->prepare(data_explorer_select_sql($def) . " WHERE $pkSql = :pk LIMIT 1");
        $stmtOld->bindValue(':pk', $pkVal, $pkPdoType);
        $stmtOld->execute();
        $oldRow = $stmtOld->fetch();
        if (!$oldRow) {
            $pdo->rollBack();
            json_response(null, 'Baris data tidak ditemukan.', 404);
        }

        $setParts = [];
        foreach (array_keys($valuesToSave) as $i => $colKey) {
            $setParts[] = data_explorer_quote_ident($colKey) . ' = :v' . $i;
        }
        $sqlUpd = "UPDATE $tableSql SET " . implode(', ', $setParts) . " WHERE $pkSql = :pk";
        $stmtUpd = $pdo->prepare($sqlUpd);
        foreach (array_values($valuesToSave) as $i => [$val, $pdoType]) {
            $stmtUpd->bindValue(':v' . $i, $val, $val === null ? PDO::PARAM_NULL : $pdoType);
        }
        $stmtUpd->bindValue(':pk', $pkVal, $pkPdoType);
        $stmtUpd->execute();

        if ($stmtUpd->rowCount() === 0) {
            $pdo->rollBack();
            json_response(null, 'Baris data tidak ditemukan atau tidak berubah.', 404);
        }

        $perubahan = [];
        foreach ($valuesToSave as $colKey => [$valBaru, $_]) {
            $valLama = $oldRow[$colKey] ?? null;
            $lamaStr = $valLama === null ? 'NULL' : (string)$valLama;
            $baruStr = $valBaru === null ? 'NULL' : (is_bool($valBaru) ? ($valBaru ? 'true' : 'false') : (string)$valBaru);
            if ($lamaStr !== $baruStr) {
                $perubahan[] = "$colKey: \"$lamaStr\" -> \"$baruStr\"";
            }
        }
        $ringkasan = "Mengubah {$def['key']} #$pkVal"
            . ($perubahan ? ' (' . implode('; ', $perubahan) . ')' : ' (tanpa perubahan nilai)');
    }

    $stmtFetch = $pdo->prepare(data_explorer_select_sql($def) . " WHERE $pkSql = :pk LIMIT 1");
    $stmtFetch->bindValue(':pk', $pkVal, $pkPdoType);
    $stmtFetch->execute();
    $savedRow = data_explorer_format_row($def, $stmtFetch->fetch() ?: [], false);

    $pdo->commit();

    catat_audit(
        $pdo,
        (int)$admin['id_user'],
        $isUpdate ? 'ubah_data' : 'buat_data',
        $def['key'],
        (string)$pkVal,
        $ringkasan
    );

    json_response(
        ['tabel' => $def['key'], 'row' => $savedRow],
        $isUpdate ? 'Baris data berhasil diperbarui.' : 'Baris data baru berhasil ditambahkan.',
        $isUpdate ? 200 : 201
    );

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $code = (string)$e->getCode();
    if ($code === '23505') {
        json_response(null, 'Data duplikat: nilai tersebut sudah terdaftar.', 409);
    }
    if ($code === '23503') {
        json_response(null, 'Gagal menyimpan karena melanggar relasi data lain.', 409);
    }
    if ($code === '23502') {
        json_response(null, 'Ada kolom wajib yang belum diisi.', 422);
    }
    if ($code === '22P02') {
        json_response(null, 'Format nilai tidak sesuai dengan tipe kolom.', 422);
    }
    data_explorer_db_error($e, 'Gagal menyimpan baris data.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    data_explorer_db_error($e, 'Gagal memproses penyimpanan data.');
}
