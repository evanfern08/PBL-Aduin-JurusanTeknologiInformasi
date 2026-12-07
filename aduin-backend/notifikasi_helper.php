<?php

function notif_dengan_savepoint(PDO $pdo, callable $aksi, string $konteks): void {
    $savepointDibuat = false;
    try {
        if ($pdo->inTransaction()) {
            $pdo->exec('SAVEPOINT aduin_notifikasi');
            $savepointDibuat = true;
        }

        $aksi();

        if ($savepointDibuat) {
            $pdo->exec('RELEASE SAVEPOINT aduin_notifikasi');
        }
    } catch (Throwable $e) {
        if ($savepointDibuat && $pdo->inTransaction()) {
            try {
                $pdo->exec('ROLLBACK TO SAVEPOINT aduin_notifikasi');
                $pdo->exec('RELEASE SAVEPOINT aduin_notifikasi');
            } catch (Throwable $rollbackError) {
                error_log('[ADUIN] Gagal memulihkan transaksi notifikasi: ' . $rollbackError->getMessage());
            }
        }
        error_log('[ADUIN] ' . $konteks . ': ' . $e->getMessage());
    }
}

function notif_buat(
    PDO $pdo,
    int $idUserPenerima,
    string $judul,
    string $pesan,
    int $idPengaduan,
    string $tipe
): void {
    if (!$pdo->inTransaction()) {
        error_log('[ADUIN] Notifikasi dilewati karena tidak berada dalam transaksi.');
        return;
    }

    notif_dengan_savepoint($pdo, static function () use (
        $pdo,
        $idUserPenerima,
        $judul,
        $pesan,
        $idPengaduan,
        $tipe
    ): void {
        if ($tipe === 'laporan_baru') {
            $stmt = $pdo->prepare(
                "INSERT INTO notifikasi (id_pelapor, id_pengaduan, tipe, judul, pesan)
                 VALUES (:penerima, :pengaduan, :tipe, :judul, :pesan)
                 ON CONFLICT (id_pelapor, id_pengaduan) WHERE tipe = 'laporan_baru' DO NOTHING"
            );
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO notifikasi (id_pelapor, id_pengaduan, tipe, judul, pesan)
                 VALUES (:penerima, :pengaduan, :tipe, :judul, :pesan)'
            );
        }
        $stmt->execute([
            ':penerima' => $idUserPenerima,
            ':pengaduan' => $idPengaduan,
            ':tipe' => $tipe,
            ':judul' => $judul,
            ':pesan' => $pesan,
        ]);
    }, 'Gagal membuat notifikasi');
}

function notif_laporan_baru(PDO $pdo, int $idPengaduan, string $judulLaporan, string $namaPelapor): void {
    notif_dengan_savepoint($pdo, static function () use ($pdo, $idPengaduan, $judulLaporan, $namaPelapor): void {
        $stmt = $pdo->prepare("SELECT id_user FROM users WHERE role = 'sekjur'");
        $stmt->execute();
        $verifikator = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $pesan = 'Laporan baru #' . $idPengaduan . ' ' . $judulLaporan .
            ' dari ' . $namaPelapor . ' menunggu verifikasi.';
        foreach ($verifikator as $idUser) {
            notif_buat($pdo, (int)$idUser, 'Laporan baru', $pesan, $idPengaduan, 'laporan_baru');
        }
    }, 'Gagal mengirim notifikasi laporan baru');
}

function notif_waktu_iso8601($nilai): ?string {
    if ($nilai === null || $nilai === '') {
        return null;
    }
    $zonaJakarta = new DateTimeZone('Asia/Jakarta');
    $waktu = new DateTimeImmutable((string)$nilai, $zonaJakarta);
    return $waktu->setTimezone($zonaJakarta)->format('Y-m-d\TH:i:sP');
}
