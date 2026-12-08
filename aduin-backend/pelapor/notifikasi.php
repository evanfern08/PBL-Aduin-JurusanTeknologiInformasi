<?php
/**
 * GET /pelapor/notifikasi.php?id_pelapor=ID
 *
 * Notifikasi untuk pelapor, diturunkan dari tabel riwayat_status
 * (tanpa tabel baru). Hanya perubahan status yang dilakukan ORANG LAIN
 * (verifikator / teknisi) pada laporan milik pelapor ini yang dihitung;
 * aksi pelapor sendiri (mengirim laporan) tidak dijadikan notifikasi.
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('GET');

$idPelapor = (int)($_GET['id_pelapor'] ?? $_GET['id'] ?? 0);
ambil_user($pdo, $idPelapor, ['mahasiswa', 'dosen'], 'pelapor');

/**
 * Ubah satu baris riwayat_status menjadi judul + tipe notifikasi.
 * tipe: disetujui | diproses | revisi | review | pusat | selesai | ditolak | info
 */
function susun_notifikasi(array $r): array {
    $status = (string)$r['status_baru'];
    $ket    = trim((string)($r['keterangan'] ?? ''));

    switch ($status) {
        case 'Dalam Perbaikan':
            if (stripos($ket, 'Laporan disetujui') === 0) {
                return ['disetujui', 'Laporan disetujui'];
            }
            if (stripos($ket, 'Hasil perbaikan ditolak') === 0) {
                return ['revisi', 'Hasil perbaikan dikembalikan ke teknisi'];
            }
            return ['diproses', 'Laporan sedang diproses'];

        case 'Menunggu Review Hasil':
            return ['review', 'Perbaikan selesai dikerjakan'];

        case 'Diteruskan ke Pusat':
            return ['pusat', 'Laporan diteruskan ke UPA PP Pusat'];

        case 'Selesai':
            return ['selesai', 'Laporan sudah selesai'];

        case 'Ditolak':
            return ['ditolak', 'Laporan dikembalikan ke pelapor'];

        case 'Menunggu Verifikasi':
            return ['info', 'Laporan kembali ke antrean verifikasi'];

        default:
            return ['info', 'Status laporan diperbarui: ' . $status];
    }
}

try {
    $stmt = $pdo->prepare(
        'SELECT rs.id_riwayat, rs.id_pengaduan, rs.status_baru, rs.keterangan, rs."timestamp",
                p.judul_laporan, r.nama_ruangan
         FROM riwayat_status rs
         JOIN pengaduan p ON p.id_pengaduan = rs.id_pengaduan
         JOIN ruangan r   ON r.id_ruangan   = p.id_ruangan
         WHERE p.id_pelapor = :pelapor
           AND rs.changed_by <> :pelapor_pengubah
         ORDER BY rs."timestamp" DESC, rs.id_riwayat DESC
         LIMIT 50'
    );
    $stmt->execute([':pelapor' => $idPelapor, ':pelapor_pengubah' => $idPelapor]);

    $data = array_map(static function (array $row): array {
        [$tipe, $judul] = susun_notifikasi($row);
        return [
            'id'           => (int)$row['id_riwayat'],
            'id_pengaduan' => (int)$row['id_pengaduan'],
            'tipe'         => $tipe,
            'judul'        => $judul,
            'pesan'        => potong_teks((string)($row['keterangan'] ?? ''), 200),
            'laporan'      => $row['judul_laporan'],
            'lokasi'       => $row['nama_ruangan'],
            'waktu'        => $row['timestamp'],
        ];
    }, $stmt->fetchAll());

    json_response($data, 'Notifikasi pelapor berhasil dimuat.');

} catch (PDOException $e) {
    server_error($e, 'Gagal memuat notifikasi.');
}
