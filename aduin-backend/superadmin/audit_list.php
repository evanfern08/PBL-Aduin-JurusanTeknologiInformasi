<?php
/**
 * GET /superadmin/audit_list.php
 * Daftar audit log aktivitas Super Admin (hanya baca).
 * Parameter: q, aksi, objek, id_admin, tanggal_dari, tanggal_sampai (WIB), page, limit (maks 50).
 */

require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('GET');

function validasi_tanggal_wib(?string $nilai, DateTimeZone $tz): ?string {
    if ($nilai === null) return null;
    $v = trim($nilai);
    if ($v === '') return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        json_response(null, 'Format tanggal harus YYYY-MM-DD.', 400);
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $v, $tz);
    $err = DateTimeImmutable::getLastErrors();
    if (!$dt || ($err !== false && ($err['warning_count'] > 0 || $err['error_count'] > 0)) || $dt->format('Y-m-d') !== $v) {
        json_response(null, 'Tanggal filter tidak valid.', 400);
    }
    return $v;
}

try {
    ambil_superadmin($pdo);

    $tzJakarta = new DateTimeZone('Asia/Jakarta');

    $q             = trim((string)($_GET['q'] ?? ''));
    $aksi          = trim((string)($_GET['aksi'] ?? ''));
    $objek         = trim((string)($_GET['objek'] ?? ''));
    $idAdminInput  = $_GET['id_admin'] ?? '';
    $tanggalDari   = validasi_tanggal_wib(isset($_GET['tanggal_dari']) ? (string)$_GET['tanggal_dari'] : null, $tzJakarta);
    $tanggalSampai = validasi_tanggal_wib(isset($_GET['tanggal_sampai']) ? (string)$_GET['tanggal_sampai'] : null, $tzJakarta);

    if ($tanggalDari !== null && $tanggalSampai !== null && $tanggalDari > $tanggalSampai) {
        json_response(null, 'Tanggal dari tidak boleh melewati tanggal sampai.', 400);
    }

    $idAdmin = 0;
    if ($idAdminInput !== '' && $idAdminInput !== null && $idAdminInput !== 'semua') {
        $validId = filter_var($idAdminInput, FILTER_VALIDATE_INT);
        if ($validId === false || $validId <= 0) {
            json_response(null, 'Parameter id_admin tidak valid.', 400);
        }
        $idAdmin = (int)$validId;
    }

    $page  = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? 20);
    if ($limit <= 0) $limit = 20;
    if ($limit > 50) $limit = 50;

    $where  = ['1 = 1'];
    $params = [];

    if ($q !== '') {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
        $like = '%' . $escaped . '%';
        $where[] = "(al.ringkasan ILIKE :q1 ESCAPE '\\'
                     OR al.objek ILIKE :q2 ESCAPE '\\'
                     OR COALESCE(al.id_objek, '') ILIKE :q3 ESCAPE '\\')";
        $params[':q1'] = [$like, PDO::PARAM_STR];
        $params[':q2'] = [$like, PDO::PARAM_STR];
        $params[':q3'] = [$like, PDO::PARAM_STR];
    }

    if ($aksi !== '' && $aksi !== 'semua') {
        $where[] = 'al.aksi = :aksi';
        $params[':aksi'] = [$aksi, PDO::PARAM_STR];
    }

    if ($objek !== '' && $objek !== 'semua') {
        $where[] = 'al.objek = :objek';
        $params[':objek'] = [$objek, PDO::PARAM_STR];
    }

    if ($idAdmin > 0) {
        $where[] = 'al.id_admin = :id_admin';
        $params[':id_admin'] = [$idAdmin, PDO::PARAM_INT];
    }

    if ($tanggalDari !== null) {
        $where[] = "al.dibuat_at >= (CAST(:tanggal_dari AS timestamp) AT TIME ZONE 'Asia/Jakarta')";
        $params[':tanggal_dari'] = [$tanggalDari, PDO::PARAM_STR];
    }

    if ($tanggalSampai !== null) {
        $where[] = "al.dibuat_at < ((CAST(:tanggal_sampai AS date) + INTERVAL '1 day')::timestamp AT TIME ZONE 'Asia/Jakarta')";
        $params[':tanggal_sampai'] = [$tanggalSampai, PDO::PARAM_STR];
    }

    $whereSql = implode(' AND ', $where);
    $fromSql  = "FROM audit_log al JOIN users u ON u.id_user = al.id_admin";

    $stmtTotal = $pdo->prepare("SELECT COUNT(*) $fromSql WHERE $whereSql");
    foreach ($params as $k => [$val, $type]) {
        $stmtTotal->bindValue($k, $val, $type);
    }
    $stmtTotal->execute();
    $total = (int)$stmtTotal->fetchColumn();

    $totalPages = max(1, (int)ceil($total / $limit));
    if ($page > $totalPages) $page = $totalPages;
    $offset = ($page - 1) * $limit;

    $sql = "SELECT al.id_log, al.id_admin, u.nama AS nama_admin, u.email AS email_admin,
                   al.aksi, al.objek, al.id_objek, al.ringkasan, al.dibuat_at
            $fromSql
            WHERE $whereSql
            ORDER BY al.dibuat_at DESC, al.id_log DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => [$val, $type]) {
        $stmt->bindValue($k, $val, $type);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        $items[] = [
            'id_log'      => (int)$row['id_log'],
            'id_admin'    => (int)$row['id_admin'],
            'nama_admin'  => $row['nama_admin'],
            'email_admin' => $row['email_admin'],
            'aksi'        => $row['aksi'],
            'objek'       => $row['objek'],
            'id_objek'    => $row['id_objek'],
            'ringkasan'   => $row['ringkasan'],
            'dibuat_at'   => timestamp_iso8601_jakarta($row['dibuat_at']),
        ];
    }

    // Opsi nilai filter yang tersedia di tabel audit_log
    $opsiAksi  = $pdo->query("SELECT DISTINCT aksi FROM audit_log ORDER BY aksi ASC")->fetchAll(PDO::FETCH_COLUMN);
    $opsiObjek = $pdo->query("SELECT DISTINCT objek FROM audit_log ORDER BY objek ASC")->fetchAll(PDO::FETCH_COLUMN);
    $opsiAdmin = array_map(static function (array $r): array {
        return ['id_admin' => (int)$r['id_admin'], 'nama' => $r['nama']];
    }, $pdo->query("SELECT DISTINCT al.id_admin, u.nama FROM audit_log al JOIN users u ON u.id_user = al.id_admin ORDER BY u.nama ASC")->fetchAll());

    json_response([
        'items'       => $items,
        'total'       => $total,
        'opsi_filter' => [
            'aksi'  => array_values($opsiAksi ?: []),
            'objek' => array_values($opsiObjek ?: []),
            'admin' => $opsiAdmin,
        ],
        'meta' => [
            'total'       => $total,
            'page'        => $page,
            'limit'       => $limit,
            'total_pages' => $totalPages,
        ],
    ], 'Data audit log berhasil dimuat.');

} catch (Throwable $e) {
    server_error($e, 'Gagal memuat data audit log.');
}
