<?php
/**
 * POST / PUT / PATCH /superadmin/user_save.php
 * Membuat akun baru (id_user kosong/0) atau mengubah akun yang ada (id_user > 0).
 * Membuat Super Admin atau mengubah peran mewajibkan password_admin (403 bila gagal).
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
$method = require_method('POST', 'PUT', 'PATCH');

function ambil_akun_tanpa_password(PDO $pdo, int $idUser): array {
    $stmt = $pdo->prepare(
        "SELECT u.id_user, u.nama, u.email, u.role, u.foto_user, u.email_terverifikasi, u.aktif,
                COALESCE(m.nim, d.nip, s.nip, t.nip) AS nomor_induk,
                m.prodi, d.bidang_keahlian, s.jabatan, t.spesialisasi, t.status AS status_teknisi
         FROM users u
         LEFT JOIN mahasiswa m ON m.id_user = u.id_user
         LEFT JOIN dosen d     ON d.id_user = u.id_user
         LEFT JOIN sekjur s    ON s.id_user = u.id_user
         LEFT JOIN teknisi t   ON t.id_user = u.id_user
         WHERE u.id_user = :id"
    );
    $stmt->execute([':id' => $idUser]);
    $r = $stmt->fetch();
    if (!$r) return [];
    $r['id_user']             = (int)$r['id_user'];
    $r['email_terverifikasi'] = pg_bool($r['email_terverifikasi']);
    $r['aktif']               = pg_bool($r['aktif']);
    return $r;
}

function simpan_profil_peran(PDO $pdo, int $idUser, string $role, string $nomorInduk, array $input): void {
    switch ($role) {
        case 'mahasiswa':
            $prodi = potong_teks(trim((string)($input['prodi'] ?? '')) ?: 'Teknologi Informasi', 100);
            $up = $pdo->prepare("UPDATE mahasiswa SET nim = :nim, prodi = :prodi WHERE id_user = :id");
            $up->execute([':nim' => $nomorInduk, ':prodi' => $prodi, ':id' => $idUser]);
            if ($up->rowCount() === 0) {
                $pdo->prepare("INSERT INTO mahasiswa (nim, prodi, id_user) VALUES (:nim, :prodi, :id)")
                    ->execute([':nim' => $nomorInduk, ':prodi' => $prodi, ':id' => $idUser]);
            }
            break;

        case 'dosen':
            $bidang = potong_teks(trim((string)($input['bidang_keahlian'] ?? '')) ?: 'Dosen JTI', 100);
            $up = $pdo->prepare("UPDATE dosen SET nip = :nip, bidang_keahlian = :bidang WHERE id_user = :id");
            $up->execute([':nip' => $nomorInduk, ':bidang' => $bidang, ':id' => $idUser]);
            if ($up->rowCount() === 0) {
                $pdo->prepare("INSERT INTO dosen (nip, bidang_keahlian, id_user) VALUES (:nip, :bidang, :id)")
                    ->execute([':nip' => $nomorInduk, ':bidang' => $bidang, ':id' => $idUser]);
            }
            break;

        case 'sekjur':
            $jabatan = potong_teks(trim((string)($input['jabatan'] ?? '')) ?: 'Sekretaris Jurusan', 100);
            $up = $pdo->prepare("UPDATE sekjur SET nip = :nip, jabatan = :jabatan WHERE id_user = :id");
            $up->execute([':nip' => $nomorInduk, ':jabatan' => $jabatan, ':id' => $idUser]);
            if ($up->rowCount() === 0) {
                $pdo->prepare("INSERT INTO sekjur (nip, jabatan, id_user) VALUES (:nip, :jabatan, :id)")
                    ->execute([':nip' => $nomorInduk, ':jabatan' => $jabatan, ':id' => $idUser]);
            }
            break;

        case 'teknisi':
            $spesialisasi  = potong_teks(trim((string)($input['spesialisasi'] ?? '')) ?: 'Umum', 100);
            $statusTeknisi = trim((string)($input['status_teknisi'] ?? 'Aktif'));
            if (!in_array($statusTeknisi, ['Aktif', 'Cuti', 'Nonaktif'], true)) {
                json_response(null, 'Status teknisi harus Aktif, Cuti, atau Nonaktif.', 400);
            }
            $up = $pdo->prepare("UPDATE teknisi SET nip = :nip, spesialisasi = :s, status = :st WHERE id_user = :id");
            $up->execute([':nip' => $nomorInduk, ':s' => $spesialisasi, ':st' => $statusTeknisi, ':id' => $idUser]);
            if ($up->rowCount() === 0) {
                $pdo->prepare("INSERT INTO teknisi (spesialisasi, id_user, nip, status) VALUES (:s, :id, :nip, :st)")
                    ->execute([':s' => $spesialisasi, ':id' => $idUser, ':nip' => $nomorInduk, ':st' => $statusTeknisi]);
            }
            break;

        case 'superadmin':
            break;
    }
}

function hapus_profil_peran_lama(PDO $pdo, int $idUser, string $roleLama): void {
    $tabelMap = [
        'mahasiswa' => 'mahasiswa',
        'dosen'     => 'dosen',
        'sekjur'    => 'sekjur',
        'teknisi'   => 'teknisi',
    ];
    if (isset($tabelMap[$roleLama])) {
        $tabel = $tabelMap[$roleLama];
        $pdo->prepare("DELETE FROM $tabel WHERE id_user = :id")->execute([':id' => $idUser]);
    }
}

function cek_duplikat_email_dan_nomor_induk(PDO $pdo, string $email, string $nomorInduk, int $kecualiId): void {
    $cekEmail = $pdo->prepare("SELECT 1 FROM users WHERE lower(email) = lower(:e) AND id_user <> :id LIMIT 1");
    $cekEmail->execute([':e' => $email, ':id' => $kecualiId]);
    if ($cekEmail->fetchColumn()) {
        json_response(null, 'Email ini sudah terdaftar pada akun lain.', 409);
    }

    if ($nomorInduk !== '') {
        $cekId = $pdo->prepare(
            "SELECT 1 FROM (
                SELECT nim AS nomor, id_user FROM mahasiswa
                UNION ALL
                SELECT nip AS nomor, id_user FROM dosen
                UNION ALL
                SELECT nip AS nomor, id_user FROM sekjur
                UNION ALL
                SELECT nip AS nomor, id_user FROM teknisi WHERE nip IS NOT NULL
             ) gabung
             WHERE gabung.nomor = :nomor AND gabung.id_user <> :id
             LIMIT 1"
        );
        $cekId->execute([':nomor' => $nomorInduk, ':id' => $kecualiId]);
        if ($cekId->fetchColumn()) {
            json_response(null, 'Nomor induk (NIM/NIP) sudah digunakan oleh akun lain.', 409);
        }
    }
}

try {
    $admin = ambil_superadmin($pdo);
    $input = get_input();

    $idTarget      = (int)($input['id_user'] ?? 0);
    $isUpdate      = ($idTarget > 0) || in_array($method, ['PUT', 'PATCH'], true);
    $nama          = trim((string)($input['nama'] ?? ''));
    $email         = trim((string)($input['email'] ?? ''));
    $role          = trim((string)($input['role'] ?? ''));
    $nomorInduk    = trim((string)($input['nomor_induk'] ?? $input['nim'] ?? $input['nip'] ?? ''));
    $passwordInput = (string)($input['password'] ?? '');
    $autoPassword  = !empty($input['auto_password']);
    $passwordAdmin = (string)($input['password_admin'] ?? '');

    if ($isUpdate && $idTarget <= 0) {
        json_response(null, 'ID akun wajib diisi untuk mengubah data.', 400);
    }
    if ($nama === '' || $email === '' || $role === '') {
        json_response(null, 'Nama, email, dan peran wajib diisi.', 400);
    }
    if (strlen($nama) > 100) {
        json_response(null, 'Nama maksimal 100 karakter.', 400);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        json_response(null, 'Format email tidak valid atau terlalu panjang.', 400);
    }
    if (!in_array($role, ['mahasiswa', 'dosen', 'sekjur', 'teknisi', 'superadmin'], true)) {
        json_response(null, 'Peran tidak dikenali.', 400);
    }
    if ($role !== 'superadmin' && $nomorInduk === '') {
        json_response(null, ($role === 'mahasiswa' ? 'NIM' : 'NIP') . ' wajib diisi.', 400);
    }
    if ($role === 'mahasiswa' && strlen($nomorInduk) > 20) {
        json_response(null, 'NIM maksimal 20 karakter.', 400);
    }
    if (in_array($role, ['dosen', 'sekjur', 'teknisi'], true) && strlen($nomorInduk) > 30) {
        json_response(null, 'NIP maksimal 30 karakter.', 400);
    }
    if ($role === 'teknisi') {
        $statusTeknisi = trim((string)($input['status_teknisi'] ?? 'Aktif'));
        if (!in_array($statusTeknisi, ['Aktif', 'Cuti', 'Nonaktif'], true)) {
            json_response(null, 'Status teknisi harus Aktif, Cuti, atau Nonaktif.', 400);
        }
    }

    if (!$isUpdate) {
        // ===== BUAT AKUN BARU =====
        if ($role === 'superadmin') {
            verifikasi_password_admin($pdo, (int)$admin['id_user'], $passwordAdmin);
        }

        $passwordSementara = null;
        if ($autoPassword || $passwordInput === '') {
            $passwordSementara = buat_password_sementara(12);
            $passwordDipakai   = $passwordSementara;
        } else {
            if (strlen($passwordInput) < 8) {
                json_response(null, 'Password awal minimal 8 karakter.', 400);
            }
            $passwordDipakai = $passwordInput;
        }

        cek_duplikat_email_dan_nomor_induk($pdo, $email, $nomorInduk, 0);

        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "INSERT INTO users (nama, email, password, role, email_terverifikasi, aktif)
             VALUES (:nama, :email, :password, :role, TRUE, TRUE)
             RETURNING id_user"
        );
        $stmt->execute([
            ':nama'     => $nama,
            ':email'    => $email,
            ':password' => password_hash($passwordDipakai, PASSWORD_DEFAULT),
            ':role'     => $role,
        ]);
        $idBaru = (int)$stmt->fetchColumn();

        simpan_profil_peran($pdo, $idBaru, $role, $nomorInduk, $input);
        $pdo->commit();

        catat_audit(
            $pdo,
            (int)$admin['id_user'],
            'buat_akun',
            'users',
            (string)$idBaru,
            "Membuat akun baru ($nama, $email, peran: $role)"
        );

        $dataBaru = ambil_akun_tanpa_password($pdo, $idBaru);
        if ($passwordSementara !== null) {
            $dataBaru['password_sementara'] = $passwordSementara;
        }
        json_response($dataBaru, 'Akun baru berhasil dibuat.', 201);
    }

    // ===== UBAH AKUN YANG ADA =====
    $stmtLama = $pdo->prepare("SELECT id_user, nama, email, role, email_terverifikasi, aktif FROM users WHERE id_user = :id");
    $stmtLama->execute([':id' => $idTarget]);
    $lama = $stmtLama->fetch();
    if (!$lama) {
        json_response(null, 'Akun tidak ditemukan.', 404);
    }

    $roleLama   = (string)$lama['role'];
    $gantiPeran = ($role !== $roleLama);

    if ($gantiPeran) {
        verifikasi_password_admin($pdo, (int)$admin['id_user'], $passwordAdmin);

        if ($idTarget === (int)$admin['id_user']) {
            json_response(null, 'Anda tidak dapat mengubah peran akun Anda sendiri.', 409);
        }
        if ($roleLama === 'superadmin') {
            $sisaSuper = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'superadmin' AND aktif = TRUE AND id_user <> :id");
            $sisaSuper->execute([':id' => $idTarget]);
            if ((int)$sisaSuper->fetchColumn() === 0) {
                json_response(null, 'Tidak dapat menurunkan peran Super Admin aktif terakhir.', 409);
            }
        }
        $kaitan = cek_keterkaitan_user($pdo, $idTarget);
        if ($kaitan['laporan'] > 0 || $kaitan['tugas'] > 0) {
            json_response(
                null,
                'Peran akun tidak dapat diubah karena akun ini sudah memiliki riwayat laporan atau tugas.',
                409
            );
        }
    }

    cek_duplikat_email_dan_nomor_induk($pdo, $email, $nomorInduk, $idTarget);

    $emailTerverifikasi = pg_bool($lama['email_terverifikasi']);
    if (array_key_exists('email_terverifikasi', $input)) {
        $emailTerverifikasi = pg_bool($input['email_terverifikasi']);
    }

    $pdo->beginTransaction();
    $upUser = $pdo->prepare(
        "UPDATE users
         SET nama = :nama, email = :email, role = :role, email_terverifikasi = :verif
         WHERE id_user = :id"
    );
    $upUser->bindValue(':nama', $nama, PDO::PARAM_STR);
    $upUser->bindValue(':email', $email, PDO::PARAM_STR);
    $upUser->bindValue(':role', $role, PDO::PARAM_STR);
    $upUser->bindValue(':verif', $emailTerverifikasi, PDO::PARAM_BOOL);
    $upUser->bindValue(':id', $idTarget, PDO::PARAM_INT);
    $upUser->execute();

    if ($gantiPeran) {
        hapus_profil_peran_lama($pdo, $idTarget, $roleLama);
    }
    simpan_profil_peran($pdo, $idTarget, $role, $nomorInduk, $input);
    $pdo->commit();

    $kolomBerubah = [];
    if ($lama['nama'] !== $nama) $kolomBerubah[] = 'nama';
    if (strtolower((string)$lama['email']) !== strtolower($email)) $kolomBerubah[] = 'email';
    if ($gantiPeran) $kolomBerubah[] = "role ($roleLama -> $role)";
    if ($nomorInduk !== '') $kolomBerubah[] = 'profil';
    $ringkasan = "Mengubah akun #$idTarget" . ($kolomBerubah ? ' (' . implode(', ', $kolomBerubah) . ')' : '');
    catat_audit($pdo, (int)$admin['id_user'], 'ubah_akun', 'users', (string)$idTarget, $ringkasan);

    json_response(ambil_akun_tanpa_password($pdo, $idTarget), 'Data akun berhasil diperbarui.');

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $code = (string)$e->getCode();
    if (in_array($code, ['23505', '23503'], true)) {
        json_response(null, terjemahkan_error_db($e, 'Gagal menyimpan data akun.'), 409);
    }
    if (in_array($code, ['23502', '23514', '22P02'], true)) {
        json_response(null, terjemahkan_error_db($e, 'Data tidak valid.'), 422);
    }
    server_error($e, 'Gagal menyimpan data akun.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    server_error($e, 'Gagal memproses data akun.');
}
