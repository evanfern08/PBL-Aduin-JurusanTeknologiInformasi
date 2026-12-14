<?php
// Izin akses domain cross-origin (CORS)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Content-Type: application/json; charset=UTF-8");

// Tangani request 'preflight' OPTIONS dari browser
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}


require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('POST');

$input = get_input();

$idPengaduan   = (int)($_GET['id'] ?? $input['id_pengaduan'] ?? $input['id'] ?? 0);
$idVerifikator = (int)($input['id_verifikator'] ?? $input['id_sekjur'] ?? 0);
$aksi          = trim((string)($input['aksi'] ?? ''));
$alasan        = trim((string)($input['alasan'] ?? $input['alasan_penolakan'] ?? $input['keterangan'] ?? ''));
$idTeknisi     = (int)($input['id_teknisi'] ?? 0);

if ($idPengaduan <= 0) json_response(null, 'ID pengaduan tidak valid.', 400);

try {
    $verifikator = ambil_user($pdo, $idVerifikator, ['sekjur'], 'verifikator');
    $p = ambil_pengaduan($pdo, $idPengaduan);
    if (!$p) json_response(null, 'Pengaduan tidak ditemukan.', 404);

    $statusUi = $p['status_ui'];

    // Terjemahkan parameter "status" versi lama menjadi aksi
    if ($aksi === '' && !empty($input['status'])) {
        switch (trim((string)$input['status'])) {
            case 'Diproses':
            case 'Disetujui':           $aksi = 'setujui_teknisi'; break;
            case 'Diteruskan ke Pusat': $aksi = 'teruskan_pusat'; break;
            case 'Ditolak':             $aksi = 'tolak'; break;
            case 'Selesai':             $aksi = ($statusUi === 'Diteruskan ke Pusat') ? 'selesai_pusat' : 'terima_hasil'; break;
        }
    }

    $syarat = [
        'setujui_teknisi' => ['Menunggu Verifikasi'],
        'teruskan_pusat'  => ['Menunggu Verifikasi', 'Menunggu Review Hasil'],
        'tolak'           => ['Menunggu Verifikasi'],
        'batal_tolak'     => ['Ditolak'],
        'terima_hasil'    => ['Menunggu Review Hasil'],
        'tolak_hasil'     => ['Menunggu Review Hasil'],
        'selesai_pusat'   => ['Diteruskan ke Pusat'],
    ];
    if (!isset($syarat[$aksi])) {
        json_response(null, 'Aksi verifikasi tidak dikenali.', 400);
    }
    if (!in_array($statusUi, $syarat[$aksi], true)) {
        json_response(null, "Aksi tidak dapat dilakukan: status laporan saat ini \"$statusUi\", seharusnya \"" . implode('" atau "', $syarat[$aksi]) . "\".", 409);
    }
    if (in_array($aksi, ['tolak', 'batal_tolak', 'tolak_hasil'], true) && $alasan === '') {
        json_response(null, 'Alasan wajib diisi.', 400);
    }

    $pdo->beginTransaction();

    switch ($aksi) {

        case 'setujui_teknisi':
            if ($idTeknisi <= 0) {
                $pdo->rollBack();
                json_response(null, 'Pilih teknisi yang akan ditugaskan.', 400);
            }
            $cekT = $pdo->prepare("SELECT u.nama, t.status FROM users u JOIN teknisi t ON t.id_user = u.id_user
                                   WHERE u.id_user = :id AND u.role = 'teknisi'");
            $cekT->execute([':id' => $idTeknisi]);
            $t = $cekT->fetch();
            if (!$t) {
                $pdo->rollBack();
                json_response(null, 'Teknisi tidak ditemukan.', 404);
            }
            if ($t['status'] !== 'Aktif') {
                $pdo->rollBack();
                json_response(null, "Teknisi {$t['nama']} sedang berstatus {$t['status']} dan tidak dapat ditugaskan.", 409);
            }

            $pdo->prepare("UPDATE pengaduan SET status = 'Diproses', id_verifikator = :v, alasan_penolakan = NULL
                           WHERE id_pengaduan = :id")
                ->execute([':v' => $idVerifikator, ':id' => $idPengaduan]);

            // Satu penugasan per pengaduan (UNIQUE id_pengaduan): buat baru atau timpa penugasan lama.
            $pdo->prepare("INSERT INTO penanganan_tugas (id_pengaduan, id_teknisi, waktu_mulai, waktu_selesai, foto_hasil, foto_sebelum, catatan_teknisi, revisi_ke, catatan_revisi)
                           VALUES (:id, :t, NULL, NULL, NULL, NULL, NULL, 0, NULL)
                           ON CONFLICT (id_pengaduan) DO UPDATE
                           SET id_teknisi = EXCLUDED.id_teknisi, waktu_mulai = NULL, waktu_selesai = NULL,
                               foto_hasil = NULL, foto_sebelum = NULL, catatan_teknisi = NULL,
                               revisi_ke = 0, catatan_revisi = NULL")
                ->execute([':id' => $idPengaduan, ':t' => $idTeknisi]);

            catat_riwayat($pdo, $idPengaduan, $idVerifikator, 'Dalam Perbaikan',
                'Laporan disetujui dan ditugaskan ke teknisi ' . $t['nama'] . ($alasan !== '' ? '. ' . $alasan : '.'));
            $pesan = 'Laporan disetujui dan ditugaskan ke ' . $t['nama'] . '.';
            break;

        case 'teruskan_pusat':
            // Guard atomik dalam satu transaksi: hanya dari "Menunggu Verifikasi"
            // atau "Menunggu Review Hasil" (status turunan: 'Diproses' + tugas selesai,
            // lihat sql_status_ui_case() di fungsi.php), supaya klik ganda / dua
            // verifikator sekaligus tidak memproses dua kali.
            $stmtPusat = $pdo->prepare("UPDATE pengaduan p
                                       SET status = 'Diteruskan ke Pusat', id_verifikator = :v, alasan_penolakan = NULL
                                       WHERE p.id_pengaduan = :id
                                         AND (p.status = 'Menunggu Verifikasi'
                                              OR (p.status = 'Diproses' AND EXISTS (
                                                      SELECT 1 FROM penanganan_tugas pt
                                                      WHERE pt.id_pengaduan = p.id_pengaduan
                                                        AND pt.waktu_selesai IS NOT NULL))
                                              OR lower(replace(p.status, ' ', '_')) IN ('menunggu_validasi', 'menunggu_review_hasil'))");
            $stmtPusat->execute([':v' => $idVerifikator, ':id' => $idPengaduan]);
            if ($stmtPusat->rowCount() === 0) {
                $pdo->rollBack();
                json_response(null, 'Status laporan sudah berubah. Muat ulang halaman lalu coba lagi.', 409);
            }
            // Notifikasi pelapor diturunkan dari baris riwayat_status ini
            // (lihat pelapor/notifikasi.php), jadi tidak ada langkah notifikasi terpisah.
            if ($statusUi === 'Menunggu Review Hasil') {
                catat_riwayat($pdo, $idPengaduan, $idVerifikator, 'Diteruskan ke Pusat',
                    'Laporan #' . $idPengaduan . ' diteruskan ke UPA PP Pusat dari tahap review hasil.'
                    . ($alasan !== '' ? ' ' . $alasan : '')
                    . ' Tugas #' . $idPengaduan . ' dialihkan ke Pusat.');
            } else {
                catat_riwayat($pdo, $idPengaduan, $idVerifikator, 'Diteruskan ke Pusat',
                    'Laporan diteruskan ke UPA PP Pusat' . ($alasan !== '' ? '. ' . $alasan : '.'));
            }
            $pesan = 'Laporan diteruskan ke UPA PP Pusat.';
            break;

        case 'tolak':
            $pdo->prepare("UPDATE pengaduan SET status = 'Ditolak', id_verifikator = :v, alasan_penolakan = :a
                           WHERE id_pengaduan = :id")
                ->execute([':v' => $idVerifikator, ':a' => $alasan, ':id' => $idPengaduan]);
            catat_riwayat($pdo, $idPengaduan, $idVerifikator, 'Ditolak', 'Laporan ditolak: ' . $alasan);
            $pesan = 'Laporan ditolak.';
            break;

        case 'batal_tolak':
            $pdo->prepare("UPDATE pengaduan SET status = 'Menunggu Verifikasi', id_verifikator = NULL, alasan_penolakan = NULL
                           WHERE id_pengaduan = :id")
                ->execute([':id' => $idPengaduan]);
            catat_riwayat($pdo, $idPengaduan, $idVerifikator, 'Menunggu Verifikasi', 'Penolakan dibatalkan: ' . $alasan);
            $pesan = 'Penolakan dibatalkan. Laporan kembali ke antrean verifikasi.';
            break;

        case 'terima_hasil':
            $pdo->prepare("UPDATE pengaduan SET status = 'Selesai', id_verifikator = :v WHERE id_pengaduan = :id")
                ->execute([':v' => $idVerifikator, ':id' => $idPengaduan]);
            catat_riwayat($pdo, $idPengaduan, $idVerifikator, 'Selesai',
                'Hasil perbaikan diterima.' . ($alasan !== '' ? ' ' . $alasan : ''));
            $pesan = 'Hasil perbaikan diterima. Laporan selesai.';
            break;

        case 'tolak_hasil':
            $pdo->prepare("UPDATE penanganan_tugas
                           SET waktu_selesai = NULL, revisi_ke = revisi_ke + 1, catatan_revisi = :a
                           WHERE id_pengaduan = :id")
                ->execute([':a' => $alasan, ':id' => $idPengaduan]);
            catat_riwayat($pdo, $idPengaduan, $idVerifikator, 'Dalam Perbaikan', 'Hasil perbaikan ditolak: ' . $alasan);
            $pesan = 'Hasil ditolak. Laporan dikembalikan ke teknisi untuk dikerjakan ulang.';
            break;

        case 'selesai_pusat':
            $pdo->prepare("UPDATE pengaduan SET status = 'Selesai', id_verifikator = :v WHERE id_pengaduan = :id")
                ->execute([':v' => $idVerifikator, ':id' => $idPengaduan]);
            catat_riwayat($pdo, $idPengaduan, $idVerifikator, 'Selesai',
                'Penanganan di UPA PP Pusat selesai.' . ($alasan !== '' ? ' ' . $alasan : ''));
            $pesan = 'Laporan ditandai selesai.';
            break;
    }

    $pdo->commit();

    json_response(ambil_pengaduan($pdo, $idPengaduan), $pesan);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    server_error($e, 'Gagal memperbarui status verifikasi.');
}
