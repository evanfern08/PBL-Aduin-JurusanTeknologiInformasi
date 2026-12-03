<?php
require_once __DIR__ . '/koneksi.php';
require_once __DIR__ . '/fungsi.php';

cors();
require_method('GET');

try {
    $pelapor = autentikasi_token($pdo, ['mahasiswa', 'dosen']);
    $tab = $_GET['tab'] ?? 'semua';
    if (!in_array($tab, ['semua', 'belum'], true)) {
        json_response(null, 'Tab notifikasi tidak valid.', 400);
    }

    $limitInput = filter_var($_GET['limit'] ?? 5, FILTER_VALIDATE_INT);
    $pageInput = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
    $limit = $limitInput && $limitInput > 0 ? min($limitInput, 50) : 5;
    $page = $pageInput && $pageInput > 0 ? $pageInput : 1;
    $offset = ($page - 1) * $limit;

    $count = $pdo->prepare('SELECT COUNT(*) FROM notifikasi WHERE id_pelapor = :id AND dibaca_pada IS NULL');
    $count->execute([':id' => (int)$pelapor['id_user']]);

    $where = 'WHERE id_pelapor = :id_pelapor';
    if ($tab === 'belum') {
        $where .= ' AND dibaca_pada IS NULL';
    }
    $query = $pdo->prepare(
        'SELECT id_notifikasi, tipe, judul, pesan, id_pengaduan, dibaca_pada, dibuat_pada
         FROM notifikasi ' . $where . '
         ORDER BY dibuat_pada DESC, id_notifikasi DESC
         LIMIT :limit OFFSET :offset'
    );
    $query->bindValue(':id_pelapor', (int)$pelapor['id_user'], PDO::PARAM_INT);
    $query->bindValue(':limit', $limit, PDO::PARAM_INT);
    $query->bindValue(':offset', $offset, PDO::PARAM_INT);
    $query->execute();

    $zonaJakarta = new DateTimeZone('Asia/Jakarta');
    $sekarang = new DateTimeImmutable('now', $zonaJakarta);
    $items = array_map(static function (array $row) use ($zonaJakarta, $sekarang): array {
        $dibuat = new DateTimeImmutable((string)$row['dibuat_pada'], $zonaJakarta);
        $detik = max(0, $sekarang->getTimestamp() - $dibuat->getTimestamp());
        if ($detik < 60) {
            $relatif = 'Baru saja';
        } elseif ($detik < 3600) {
            $relatif = (int)floor($detik / 60) . ' menit lalu';
        } elseif ($detik < 86400) {
            $relatif = (int)floor($detik / 3600) . ' jam lalu';
        } elseif ($dibuat->format('Y-m-d') === $sekarang->modify('-1 day')->format('Y-m-d')) {
            $relatif = 'Kemarin';
        } elseif ($detik < 604800) {
            $relatif = (int)floor($detik / 86400) . ' hari lalu';
        } else {
            $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            $relatif = $dibuat->format('d') . ' ' . $bulan[(int)$dibuat->format('n')] . ' ' . $dibuat->format('Y');
        }

        return [
            'id' => (int)$row['id_notifikasi'],
            'tipe' => $row['tipe'],
            'judul' => $row['judul'],
            'pesan' => $row['pesan'],
            'id_pengaduan' => (int)$row['id_pengaduan'],
            'dibaca' => $row['dibaca_pada'] !== null,
            'waktu_relatif' => $relatif,
            'dibuat_pada' => $dibuat->setTimezone($zonaJakarta)->format('Y-m-d\TH:i:sP'),
        ];
    }, $query->fetchAll());

    json_response([
        'jumlah_belum_dibaca' => (int)$count->fetchColumn(),
        'items' => $items,
    ], 'Notifikasi berhasil dimuat.');
} catch (PDOException $e) {
    error_log('[ADUIN] Gagal memuat notifikasi: ' . $e->getMessage());
    json_response(null, 'Gagal memuat notifikasi.', 500);
} catch (Throwable $e) {
    error_log('[ADUIN] Gagal memformat notifikasi: ' . $e->getMessage());
    json_response(null, 'Gagal memuat notifikasi.', 500);
}
