<?php
/**
 * POST / PUT / PATCH /superadmin/master_save.php
 * Tambah atau ubah data master (ruangan | kategori).
 * Whitelist kolom dikontrol penuh di server; nama tabel/kolom tidak diambil dari klien.
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
$method = require_method('POST', 'PUT', 'PATCH');

try {
    $admin = ambil_superadmin($pdo);
    $input = get_input();

    $jenis = trim((string)($input['jenis'] ?? ''));
    if (!in_array($jenis, ['ruangan', 'kategori'], true)) {
        json_response(null, 'Jenis data master harus ruangan atau kategori.', 400);
    }

    if ($jenis === 'ruangan') {
        $idRaw    = $input['id'] ?? $input['id_ruangan'] ?? 0;
        $id       = (int)$idRaw;
        $isUpdate = ($id > 0) || in_array($method, ['PUT', 'PATCH'], true);
        if ($isUpdate && $id <= 0) {
            json_response(null, 'ID ruangan wajib diisi untuk mengubah data.', 400);
        }

        $nama = trim((string)($input['nama_ruangan'] ?? $input['nama'] ?? ''));
        if ($nama === '') {
            json_response(null, 'Nama ruangan wajib diisi.', 400);
        }
        if (strlen($nama) > 150) {
            json_response(null, 'Nama ruangan maksimal 150 karakter.', 400);
        }

        $lantaiRaw = $input['lantai'] ?? null;
        if ($lantaiRaw === null || $lantaiRaw === '' || is_bool($lantaiRaw)) {
            json_response(null, 'Lantai ruangan wajib diisi.', 400);
        }
        $lantai = filter_var($lantaiRaw, FILTER_VALIDATE_INT);
        if ($lantai === false || $lantai < 0 || $lantai > 99) {
            json_response(null, 'Lantai ruangan harus berupa bilangan bulat antara 0 hingga 99.', 400);
        }

        if ($isUpdate) {
            $ada = $pdo->prepare("SELECT id_ruangan, nama_ruangan, lantai FROM ruangan WHERE id_ruangan = :id");
            $ada->execute([':id' => $id]);
            $lama = $ada->fetch();
            if (!$lama) {
                json_response(null, 'Ruangan tidak ditemukan.', 404);
            }
        }

        $dup = $pdo->prepare(
            "SELECT COUNT(*) FROM ruangan WHERE lower(trim(nama_ruangan)) = lower(:n) AND id_ruangan <> :id"
        );
        $dup->execute([':n' => $nama, ':id' => $isUpdate ? $id : 0]);
        if ((int)$dup->fetchColumn() > 0) {
            json_response(null, "Ruangan \"$nama\" sudah ada.", 409);
        }

        if (!$isUpdate) {
            $stmt = $pdo->prepare(
                "INSERT INTO ruangan (nama_ruangan, lantai) VALUES (:n, :l) RETURNING id_ruangan"
            );
            $stmt->execute([':n' => $nama, ':l' => $lantai]);
            $idBaru = (int)$stmt->fetchColumn();

            catat_audit(
                $pdo,
                (int)$admin['id_user'],
                'buat_master',
                'ruangan',
                (string)$idBaru,
                "Menambah ruangan \"$nama\" (Lantai $lantai)"
            );

            json_response([
                'id'           => $idBaru,
                'id_ruangan'   => $idBaru,
                'nama_ruangan' => $nama,
                'lantai'       => $lantai,
            ], 'Ruangan baru berhasil ditambahkan.', 201);
        }

        $pdo->prepare("UPDATE ruangan SET nama_ruangan = :n, lantai = :l WHERE id_ruangan = :id")
            ->execute([':n' => $nama, ':l' => $lantai, ':id' => $id]);

        catat_audit(
            $pdo,
            (int)$admin['id_user'],
            'ubah_master',
            'ruangan',
            (string)$id,
            "Mengubah ruangan \"$nama\" (Lantai $lantai)"
        );

        json_response([
            'id'           => $id,
            'id_ruangan'   => $id,
            'nama_ruangan' => $nama,
            'lantai'       => $lantai,
        ], 'Data ruangan berhasil diperbarui.');
    }

    // ===== KATEGORI / SARPRAS =====
    $idRaw    = $input['id'] ?? $input['id_fasilitas'] ?? 0;
    $id       = (int)$idRaw;
    $isUpdate = ($id > 0) || in_array($method, ['PUT', 'PATCH'], true);
    if ($isUpdate && $id <= 0) {
        json_response(null, 'ID kategori/sarpras wajib diisi untuk mengubah data.', 400);
    }

    $nama      = trim((string)($input['nama_kategori'] ?? $input['nama'] ?? ''));
    $deskripsi = trim((string)($input['deskripsi'] ?? ''));

    if ($nama === '') {
        json_response(null, 'Nama kategori/sarpras wajib diisi.', 400);
    }
    if (strlen($nama) > 100) {
        json_response(null, 'Nama kategori/sarpras maksimal 100 karakter.', 400);
    }
    if (strlen($deskripsi) > 500) {
        json_response(null, 'Deskripsi maksimal 500 karakter.', 400);
    }

    if ($isUpdate) {
        $ada = $pdo->prepare("SELECT id_fasilitas, nama_kategori FROM kategori_fasilitas WHERE id_fasilitas = :id");
        $ada->execute([':id' => $id]);
        if (!$ada->fetch()) {
            json_response(null, 'Kategori/sarpras tidak ditemukan.', 404);
        }
    }

    $dup = $pdo->prepare(
        "SELECT COUNT(*) FROM kategori_fasilitas WHERE lower(trim(nama_kategori)) = lower(:n) AND id_fasilitas <> :id"
    );
    $dup->execute([':n' => $nama, ':id' => $isUpdate ? $id : 0]);
    if ((int)$dup->fetchColumn() > 0) {
        json_response(null, "Kategori/sarpras \"$nama\" sudah ada.", 409);
    }

    $deskVal = $deskripsi !== '' ? $deskripsi : null;

    if (!$isUpdate) {
        $stmt = $pdo->prepare(
            "INSERT INTO kategori_fasilitas (nama_kategori, deskripsi) VALUES (:n, :d) RETURNING id_fasilitas"
        );
        $stmt->execute([':n' => $nama, ':d' => $deskVal]);
        $idBaru = (int)$stmt->fetchColumn();

        catat_audit(
            $pdo,
            (int)$admin['id_user'],
            'buat_master',
            'kategori_fasilitas',
            (string)$idBaru,
            "Menambah kategori/sarpras \"$nama\""
        );

        json_response([
            'id'            => $idBaru,
            'id_fasilitas'  => $idBaru,
            'nama_kategori' => $nama,
            'deskripsi'     => $deskVal,
        ], 'Kategori/sarpras baru berhasil ditambahkan.', 201);
    }

    $pdo->prepare("UPDATE kategori_fasilitas SET nama_kategori = :n, deskripsi = :d WHERE id_fasilitas = :id")
        ->execute([':n' => $nama, ':d' => $deskVal, ':id' => $id]);

    catat_audit(
        $pdo,
        (int)$admin['id_user'],
        'ubah_master',
        'kategori_fasilitas',
        (string)$id,
        "Mengubah kategori/sarpras \"$nama\""
    );

    json_response([
        'id'            => $id,
        'id_fasilitas'  => $id,
        'nama_kategori' => $nama,
        'deskripsi'     => $deskVal,
    ], 'Data kategori/sarpras berhasil diperbarui.');

} catch (PDOException $e) {
    if (in_array((string)$e->getCode(), ['23505', '23503', '23514', '22P02'], true)) {
        json_response(null, terjemahkan_error_db($e, 'Gagal menyimpan data master.'), 409);
    }
    server_error($e, 'Gagal menyimpan data master.');
} catch (Throwable $e) {
    server_error($e, 'Gagal memproses data master.');
}
