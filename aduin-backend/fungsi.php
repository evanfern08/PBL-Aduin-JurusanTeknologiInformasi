<?php
/**
 * Helper fungsi bersama ADUIN
 * Mata Kuliah: Pemrograman Web
 */

/* ======================================================================
   1. HTTP: CORS, respons JSON, input
   ====================================================================== */

// Tangani CORS (Cross-Origin Resource Sharing)
function cors(): void {
    if (!headers_sent()) {
        header("Access-Control-Allow-Origin: *");
        header("Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS");
        header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
        header("Access-Control-Max-Age: 86400");
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        if (!headers_sent()) {
            http_response_code(204);
        }
        exit;
    }
}

// Kirim respons dalam format JSON standar
function json_response($data = null, string $message = '', int $statusCode = 200): void {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
    }
    echo json_encode([
        'success' => ($statusCode >= 200 && $statusCode < 300),
        'message' => $message,
        'data'    => $data
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Respons untuk error server. Detail teknis hanya tampil jika debug aktif di config.php
function server_error(Throwable $e, string $pesan = 'Terjadi kesalahan pada server.'): void {
    global $ADUIN;
    error_log('[ADUIN] ' . $e->getMessage());
    json_response(null, $pesan . (!empty($ADUIN['debug']) ? ' (' . $e->getMessage() . ')' : ''), 500);
}

// Batasi metode HTTP yang diizinkan
function require_method(string ...$methods): string {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $methods, true)) {
        json_response(null, 'Metode tidak diizinkan. Gunakan ' . implode('/', $methods) . '.', 405);
    }
    return $method;
}

// Ambil data input baik dari JSON body maupun form-data/x-www-form-urlencoded
function get_input(): array {
    // Unggahan melebihi post_max_size membuat $_POST & $_FILES kosong: beri pesan yang jelas.
    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $max = ini_bytes(ini_get('post_max_size'));
    if ($len > 0 && $max > 0 && $len > $max) {
        json_response(null, 'Ukuran data yang dikirim terlalu besar (batas server ' . ini_get('post_max_size') . ').', 413);
    }

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    if (!empty($_POST)) {
        return $_POST;
    }

    // Tangani PUT / PATCH / DELETE dari php://input jika dikirim sebagai query-string
    if (in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PUT', 'PATCH', 'DELETE'], true)) {
        $raw = file_get_contents('php://input');
        if (!empty($raw)) {
            $json = json_decode($raw, true);
            if (is_array($json)) {
                return $json;
            }
            parse_str($raw, $parsed);
            return is_array($parsed) ? $parsed : [];
        }
    }

    return [];
}

// Potong teks aman UTF-8 (tidak bergantung pada ekstensi mbstring)
function potong_teks(string $teks, int $maks): string {
    if (preg_match_all('/./us', $teks, $m) === false) return substr($teks, 0, $maks);
    return count($m[0]) > $maks ? implode('', array_slice($m[0], 0, $maks - 3)) . '...' : $teks;
}

function ini_bytes(string $val): int {
    $val  = trim($val);
    if ($val === '') return 0;
    $unit = strtolower(substr($val, -1));
    $num  = (int)$val;
    switch ($unit) {
        case 'g': $num *= 1024;
        // no break
        case 'm': $num *= 1024;
        // no break
        case 'k': $num *= 1024;
    }
    return $num;
}

/* ======================================================================
   2. UPLOAD FOTO
   ====================================================================== */

// Pesan untuk kode error unggahan PHP
function pesan_error_upload(int $kode): string {
    switch ($kode) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Ukuran foto melebihi batas server (upload_max_filesize ' . ini_get('upload_max_filesize') . ').';
        case UPLOAD_ERR_PARTIAL:
            return 'Foto hanya terunggah sebagian. Coba lagi.';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
            return 'Server tidak dapat menyimpan foto sementara.';
        default:
            return 'Foto gagal diunggah.';
    }
}

// Cloudinary aktif bila ketiga kredensial terisi di config.php
function cloudinary_aktif(): bool {
    global $ADUIN;
    return !empty($ADUIN['cloudinary_cloud_name'])
        && !empty($ADUIN['cloudinary_api_key'])
        && !empty($ADUIN['cloudinary_api_secret']);
}

// Tanda tangan: parameter diurutkan abjad, digabung "k=v&k=v", ditambah secret, lalu SHA-1
function cloudinary_tanda_tangan(array $params, string $secret): string {
    ksort($params);
    $pairs = [];
    foreach ($params as $k => $v) {
        $pairs[] = $k . '=' . $v;
    }
    return sha1(implode('&', $pairs) . $secret);
}

// Kirim POST multipart ke API Cloudinary
function cloudinary_kirim(string $endpoint, array $post): array {
    global $ADUIN;
    $ch = curl_init('https://api.cloudinary.com/v1_1/' . $ADUIN['cloudinary_cloud_name'] . '/' . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
        CURLOPT_TIMEOUT        => 60,
    ]);
    $res  = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = is_string($res) ? json_decode($res, true) : null;
    return ['code' => $code, 'json' => is_array($json) ? $json : [], 'error' => $err];
}

// Unggah satu file gambar, mengembalikan URL https dari Cloudinary
function cloudinary_upload(string $fileTmp, string $subfolder): string {
    global $ADUIN;
    $ditandatangani = [
        'folder'    => trim($ADUIN['cloudinary_folder'] ?: 'aduin', '/') . '/' . $subfolder,
        'timestamp' => time(),
    ];
    $hasil = cloudinary_kirim('image/upload', $ditandatangani + [
        'file'      => new CURLFile($fileTmp),
        'api_key'   => $ADUIN['cloudinary_api_key'],
        'signature' => cloudinary_tanda_tangan($ditandatangani, $ADUIN['cloudinary_api_secret']),
    ]);

    if ($hasil['code'] !== 200 || empty($hasil['json']['secure_url'])) {
        $alasan = $hasil['json']['error']['message'] ?? ($hasil['error'] ?: 'tidak ada respons');
        json_response(null, 'Gagal mengunggah foto ke Cloudinary: ' . $alasan, 502);
    }
    return $hasil['json']['secure_url'];
}

// Hapus gambar di Cloudinary berdasarkan URL-nya
function cloudinary_hapus(string $url): void {
    global $ADUIN;
    if (!cloudinary_aktif() || !preg_match('#/upload/(?:v\d+/)?(.+)\.[a-z0-9]+$#i', $url, $m)) return;
    $ditandatangani = ['public_id' => $m[1], 'timestamp' => time()];
    cloudinary_kirim('image/destroy', $ditandatangani + [
        'api_key'   => $ADUIN['cloudinary_api_key'],
        'signature' => cloudinary_tanda_tangan($ditandatangani, $ADUIN['cloudinary_api_secret']),
    ]);
}

// Upload satu file gambar. Mengembalikan path relatif (mis. uploads/bukti/xxx.jpg) atau null bila tidak ada file.
// Memanggil json_response (400) bila file ada tetapi tidak valid.
function upload_foto(array $file, string $subfolder = 'bukti'): ?string {
    global $ADUIN;

    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE || empty($file['tmp_name'])) {
        return null;
    }
    if ($err !== UPLOAD_ERR_OK) {
        json_response(null, pesan_error_upload((int)$err), 400);
    }
    if (($file['size'] ?? 0) > $ADUIN['max_foto_bytes']) {
        json_response(null, 'Ukuran foto maksimal ' . round($ADUIN['max_foto_bytes'] / 1048576) . ' MB.', 400);
    }

    // Validasi isi file benar-benar gambar (bukan sekadar ekstensi)
    $info = @getimagesize($file['tmp_name']);
    $mapExt = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if ($info === false || !isset($mapExt[$info[2]])) {
        json_response(null, 'File "' . ($file['name'] ?? '') . '" bukan gambar JPG/PNG/WEBP/GIF yang valid.', 400);
    }
    $extension = $mapExt[$info[2]];

    // Jika Cloudinary dikonfigurasi, simpan di sana dan kembalikan URL-nya
    if (cloudinary_aktif()) {
        return cloudinary_upload($file['tmp_name'], preg_replace('/[^a-z0-9_-]/i', '', $subfolder));
    }

    $subfolder     = preg_replace('/[^a-z0-9_-]/i', '', $subfolder);
    $baseUploadDir = __DIR__ . '/uploads/' . $subfolder . '/';
    if (!is_dir($baseUploadDir) && !mkdir($baseUploadDir, 0775, true) && !is_dir($baseUploadDir)) {
        json_response(null, 'Folder unggahan tidak dapat dibuat di server.', 500);
    }

    $newFileName = time() . '_' . bin2hex(random_bytes(6)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], $baseUploadDir . $newFileName)) {
        json_response(null, 'Foto gagal disimpan di server.', 500);
    }

    return 'uploads/' . $subfolder . '/' . $newFileName;
}

// Upload banyak foto dari field bertipe array (name="foto_bukti[]"). Mengembalikan daftar path.
function upload_banyak_foto(string $field, string $subfolder, int $maksimal): array {
    if (!isset($_FILES[$field])) return [];
    $f = $_FILES[$field];

    // Satu file tunggal (bukan array)
    if (!is_array($f['name'])) {
        $p = upload_foto($f, $subfolder);
        return $p ? [$p] : [];
    }

    $jumlah = count($f['name']);
    $hasil  = [];
    for ($i = 0; $i < $jumlah; $i++) {
        $one = [
            'name'     => $f['name'][$i],
            'type'     => $f['type'][$i],
            'tmp_name' => $f['tmp_name'][$i],
            'error'    => $f['error'][$i],
            'size'     => $f['size'][$i],
        ];
        if ($one['error'] === UPLOAD_ERR_NO_FILE) continue;
        if (count($hasil) >= $maksimal) {
            hapus_file_upload($hasil);
            json_response(null, "Maksimal $maksimal foto per laporan.", 400);
        }
        $p = upload_foto($one, $subfolder);
        if ($p) $hasil[] = $p;
    }
    return $hasil;
}

// Hapus file hasil upload (dipakai untuk rollback bila penyimpanan database gagal)
function hapus_file_upload($paths): void {
    foreach ((array)$paths as $p) {
        if (preg_match('#^https?://res\.cloudinary\.com/#', (string)$p)) { cloudinary_hapus($p); continue; }
        if (!$p || strpos($p, 'uploads/') !== 0 || strpos($p, '..') !== false) continue;
        $full = __DIR__ . '/' . $p;
        if (is_file($full)) @unlink($full);
    }
}

// "a.jpg,b.jpg" -> ['a.jpg','b.jpg']
function daftar_foto(?string $csv): array {
    if ($csv === null || trim($csv) === '') return [];
    return array_values(array_filter(array_map('trim', explode(',', $csv))));
}

/* ======================================================================
   3. PENGGUNA & PERAN
   ====================================================================== */

// Ambil pengguna berdasarkan id, opsional dibatasi peran. Menghentikan request bila tidak sesuai.
function ambil_user(PDO $pdo, int $idUser, array $rolesDiizinkan = [], string $namaPeran = 'pengguna'): array {
    if ($idUser <= 0) {
        json_response(null, "ID $namaPeran wajib diisi.", 400);
    }
    $stmt = $pdo->prepare("SELECT id_user, nama, email, role, foto_user FROM users WHERE id_user = :id");
    $stmt->execute([':id' => $idUser]);
    $user = $stmt->fetch();
    if (!$user) {
        json_response(null, ucfirst($namaPeran) . ' tidak ditemukan.', 404);
    }
    if ($rolesDiizinkan && !in_array($user['role'], $rolesDiizinkan, true)) {
        json_response(null, 'Akses ditolak: akun ini tidak memiliki hak sebagai ' . $namaPeran . '.', 403);
    }
    return $user;
}

// Data identitas lengkap pengguna (NIM/NIP, prodi, jabatan, spesialisasi) untuk profil & login
function profil_lengkap(PDO $pdo, int $idUser): ?array {
    $sql = "SELECT u.id_user, u.nama, u.email, u.role, u.foto_user,
                   m.nim, m.prodi,
                   d.nip AS nip_dosen, d.bidang_keahlian,
                   s.nip AS nip_sekjur, s.jabatan,
                   t.id_teknisi, t.nip AS nip_teknisi, t.spesialisasi, t.status AS status_teknisi
            FROM users u
            LEFT JOIN mahasiswa m ON m.id_user = u.id_user
            LEFT JOIN dosen d     ON d.id_user = u.id_user
            LEFT JOIN sekjur s    ON s.id_user = u.id_user
            LEFT JOIN teknisi t   ON t.id_user = u.id_user
            WHERE u.id_user = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $idUser]);
    $r = $stmt->fetch();
    if (!$r) return null;

    $identitas = $r['nim'] ?? $r['nip_dosen'] ?? $r['nip_sekjur'] ?? $r['nip_teknisi'] ?? null;
    $jabatanDefault = [
        'mahasiswa' => 'Mahasiswa', 'dosen' => 'Dosen',
        'sekjur' => 'Sekretaris Jurusan', 'teknisi' => 'Teknisi',
        'superadmin' => 'Super Admin',
    ];

    return [
        'id_user'      => (int)$r['id_user'],
        'nama'         => $r['nama'],
        'email'        => $r['email'],
        'role'         => $r['role'],
        'foto_user'    => $r['foto_user'],
        'identitas'    => $identitas,
        'jabatan'      => $r['jabatan'] ?: ($jabatanDefault[$r['role']] ?? $r['role']),
        'prodi'        => $r['prodi'],
        'bidang_keahlian' => $r['bidang_keahlian'],
        'spesialisasi' => $r['spesialisasi'],
        'id_teknisi'   => $r['id_teknisi'] !== null ? (int)$r['id_teknisi'] : null,
        'status_teknisi' => $r['status_teknisi'],
    ];
}

// Cek password: mendukung hash bcrypt maupun teks biasa (data lama)
function cek_password(string $input, string $tersimpan): bool {
    return hash_equals($tersimpan, $input) || password_verify($input, $tersimpan);
}

// Normalisasi nilai boolean dari PostgreSQL/PDO
function pg_bool($val): bool {
    if (is_bool($val)) return $val;
    if (is_int($val)) return $val !== 0;
    return in_array(strtolower(trim((string)$val)), ['1', 't', 'true', 'yes', 'on'], true);
}

function superadmin_base64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function superadmin_base64url_decode(string $data): ?string {
    if ($data === '' || preg_match('/^[A-Za-z0-9_-]+$/', $data) !== 1) {
        return null;
    }
    $pad = (4 - (strlen($data) % 4)) % 4;
    $decoded = base64_decode(strtr($data, '-_', '+/') . str_repeat('=', $pad), true);
    return $decoded === false ? null : $decoded;
}

function superadmin_secret(): string {
    $secret = getenv('ADUIN_ADMIN_SECRET');
    if ($secret === false || $secret === '') {
        $secret = $_ENV['ADUIN_ADMIN_SECRET'] ?? $_SERVER['ADUIN_ADMIN_SECRET'] ?? '';
    }
    $secret = (string)$secret;
    if (trim($secret) === '') {
        json_response(null, 'Konfigurasi keamanan Super Admin (ADUIN_ADMIN_SECRET) belum diatur di server.', 500);
    }
    return $secret;
}

// Buat token HMAC-SHA256 berumur 2 jam khusus untuk sesi Super Admin
function buat_token_superadmin(int $idUser, int $ttlDetik = 7200): string {
    $now = time();
    $payload = json_encode([
        'id_user' => $idUser,
        'peran'   => 'superadmin',
        'iat'     => $now,
        'exp'     => $now + $ttlDetik,
    ], JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        json_response(null, 'Gagal membuat token Super Admin.', 500);
    }
    $payloadB64 = superadmin_base64url_encode($payload);
    $sigRaw     = hash_hmac('sha256', $payloadB64, superadmin_secret(), true);
    return $payloadB64 . '.' . superadmin_base64url_encode($sigRaw);
}

function ambil_bearer_token(): ?string {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($auth === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp((string)$k, 'Authorization') === 0) {
                $auth = (string)$v;
                break;
            }
        }
    }
    if (!preg_match('/^\s*Bearer\s+(\S+)\s*$/i', (string)$auth, $m)) {
        return null;
    }
    return $m[1];
}

/**
 * Guard endpoint Super Admin: memverifikasi Bearer token HMAC-SHA256, masa berlaku,
 * lalu memastikan di DB bahwa pengguna masih berstatus aktif dan berperan superadmin.
 */
function ambil_superadmin(PDO $pdo): array {
    $token = ambil_bearer_token();
    if ($token === null) {
        json_response(null, 'Token autentikasi Super Admin wajib disertakan.', 401);
    }

    $parts = explode('.', $token);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
        json_response(null, 'Format token tidak valid.', 401);
    }
    [$payloadB64, $sigB64] = $parts;

    $sigRaw = superadmin_base64url_decode($sigB64);
    $expectedRaw = hash_hmac('sha256', $payloadB64, superadmin_secret(), true);
    if ($sigRaw === null || !hash_equals($expectedRaw, $sigRaw)) {
        json_response(null, 'Tanda tangan token tidak valid.', 401);
    }

    $payloadJson = superadmin_base64url_decode($payloadB64);
    $claims = $payloadJson !== null ? json_decode($payloadJson, true) : null;
    if (!is_array($claims)) {
        json_response(null, 'Isi token tidak valid.', 401);
    }

    $idUser = (int)($claims['id_user'] ?? 0);
    $peran  = (string)($claims['peran'] ?? '');
    $exp    = (int)($claims['exp'] ?? 0);

    if ($idUser <= 0 || $peran !== 'superadmin') {
        json_response(null, 'Akses ditolak: token bukan milik Super Admin.', 403);
    }
    if ($exp < time()) {
        json_response(null, 'Sesi Super Admin telah kedaluwarsa. Silakan login ulang.', 401);
    }

    $stmt = $pdo->prepare("SELECT id_user, nama, email, role, foto_user, aktif FROM users WHERE id_user = :id");
    $stmt->execute([':id' => $idUser]);
    $user = $stmt->fetch();
    if (!$user) {
        json_response(null, 'Akun Super Admin tidak ditemukan.', 401);
    }
    if ($user['role'] !== 'superadmin') {
        json_response(null, 'Akses ditolak: akun ini tidak memiliki hak sebagai Super Admin.', 403);
    }
    if (!pg_bool($user['aktif'])) {
        json_response(null, 'Akun Super Admin sedang dinonaktifkan.', 403);
    }

    return $user;
}

/**
 * Verifikasi ulang password Super Admin saat melakukan tindakan berbahaya.
 * Gagal -> 403 JSON.
 */
function verifikasi_password_admin(PDO $pdo, int $idAdmin, string $passwordAdmin): void {
    if ($passwordAdmin === '') {
        json_response(null, 'Konfirmasi password Super Admin wajib diisi untuk tindakan ini.', 403);
    }
    $stmt = $pdo->prepare("SELECT password FROM users WHERE id_user = :id AND role = 'superadmin' AND aktif = TRUE");
    $stmt->execute([':id' => $idAdmin]);
    $hash = $stmt->fetchColumn();
    if ($hash === false || !cek_password($passwordAdmin, (string)$hash)) {
        json_response(null, 'Password Super Admin tidak sesuai.', 403);
    }
}

/**
 * Catat aktivitas tulis Super Admin ke tabel audit_log tanpa menggagalkan aksi utama.
 */
function catat_audit(PDO $pdo, int $idAdmin, string $aksi, string $objek, ?string $idObjek, string $ringkasan): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO audit_log (id_admin, aksi, objek, id_objek, ringkasan, dibuat_at)
             VALUES (:admin, :aksi, :objek, :id_objek, :ringkasan, NOW())"
        );
        $stmt->execute([
            ':admin'     => $idAdmin,
            ':aksi'      => potong_teks($aksi, 100),
            ':objek'     => potong_teks($objek, 100),
            ':id_objek'  => $idObjek !== null ? potong_teks($idObjek, 100) : null,
            ':ringkasan' => potong_teks($ringkasan, 500),
        ]);
    } catch (Throwable $e) {
        error_log('[ADUIN audit_log] ' . $e->getMessage());
    }
}

/**
 * Terjemahkan kode error PostgreSQL (SQLSTATE) menjadi pesan yang manusiawi.
 */
function terjemahkan_error_db(PDOException $e, string $pesanDefault): string {
    $code = (string)$e->getCode();
    switch ($code) {
        case '23505':
            return 'Data duplikat: email atau nomor induk sudah terdaftar.';
        case '23503':
            return 'Data tidak dapat dihapus atau diubah karena masih dipakai oleh data lain.';
        case '23514':
            return 'Nilai data tidak sesuai dengan aturan validasi database.';
        case '22P02':
            return 'Format parameter atau ID tidak valid.';
        default:
            return $pesanDefault;
    }
}

/**
 * Hitung data terkait milik suatu user (laporan, tugas, riwayat, audit) untuk validasi hapus/ubah peran.
 */
function cek_keterkaitan_user(PDO $pdo, int $idUser): array {
    $stmt = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM pengaduan WHERE id_pelapor = :u1 OR id_verifikator = :u2) AS laporan,
            (SELECT COUNT(*) FROM pengaduan WHERE (id_pelapor = :u3 OR id_verifikator = :u4) AND status NOT IN ('Selesai', 'Ditolak')) AS laporan_aktif,
            (SELECT COUNT(*) FROM penanganan_tugas WHERE id_teknisi = :u5) AS tugas,
            (SELECT COUNT(*) FROM penanganan_tugas pt JOIN pengaduan p ON p.id_pengaduan = pt.id_pengaduan
             WHERE pt.id_teknisi = :u6 AND p.status = 'Diproses' AND pt.waktu_selesai IS NULL) AS tugas_aktif,
            (SELECT COUNT(*) FROM riwayat_status WHERE changed_by = :u7) AS riwayat,
            (SELECT COUNT(*) FROM audit_log WHERE id_admin = :u8) AS audit"
    );
    $stmt->execute([
        ':u1' => $idUser, ':u2' => $idUser, ':u3' => $idUser, ':u4' => $idUser,
        ':u5' => $idUser, ':u6' => $idUser, ':u7' => $idUser, ':u8' => $idUser,
    ]);
    $row = $stmt->fetch() ?: [];
    return [
        'laporan'       => (int)($row['laporan'] ?? 0),
        'laporan_aktif' => (int)($row['laporan_aktif'] ?? 0),
        'tugas'         => (int)($row['tugas'] ?? 0),
        'tugas_aktif'   => (int)($row['tugas_aktif'] ?? 0),
        'riwayat'       => (int)($row['riwayat'] ?? 0),
        'audit'         => (int)($row['audit'] ?? 0),
    ];
}

/**
 * Buat password sementara acak yang mudah dibaca (tanpa karakter ambigu 0/O/1/l/I).
 */
function buat_password_sementara(int $panjang = 12): string {
    $hurufBesar = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $hurufKecil = 'abcdefghijkmnpqrstuvwxyz';
    $angka      = '23456789';
    $semua      = $hurufBesar . $hurufKecil . $angka;

    $chars = [
        $hurufBesar[random_int(0, strlen($hurufBesar) - 1)],
        $hurufKecil[random_int(0, strlen($hurufKecil) - 1)],
        $angka[random_int(0, strlen($angka) - 1)],
    ];
    for ($i = count($chars); $i < $panjang; $i++) {
        $chars[] = $semua[random_int(0, strlen($semua) - 1)];
    }
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}

/* ======================================================================
   4. PENGADUAN: query bersama & format hasil
   ====================================================================== */

/*
 * Pemetaan status database -> status tampilan (UI):
 *   pengaduan.status = 'Diproses' + tugas belum selesai -> 'Dalam Perbaikan'
 *   pengaduan.status = 'Diproses' + tugas selesai       -> 'Menunggu Review Hasil'
 *   Status lama "Perlu Perbaikan Ulang"/"Menunggu Validasi" dinormalisasi ke
 *   label yang sama agar cocok dengan kategori tab dan ringkasan.
 *
 * Status tugas teknisi (penanganan_tugas):
 *   waktu_selesai terisi -> 'Selesai'
 *   waktu_mulai terisi   -> 'Sedang Dikerjakan'
 *   selain itu           -> 'Tugas Baru'
 */
function sql_status_ui_case(): string {
    return "CASE
                WHEN p.status = 'Diproses' AND pt.waktu_selesai IS NOT NULL THEN 'Menunggu Review Hasil'
                WHEN p.status = 'Diproses' THEN 'Dalam Perbaikan'
                WHEN lower(replace(p.status, ' ', '_')) IN ('menunggu_validasi', 'menunggu_review_hasil') THEN 'Menunggu Review Hasil'
                WHEN lower(replace(p.status, ' ', '_')) IN ('perlu_perbaikan_ulang', 'dalam_perbaikan') THEN 'Dalam Perbaikan'
                ELSE p.status
            END";
}

function sql_pengaduan_select(): string {
    return "SELECT p.id_pengaduan, p.id_pelapor, p.id_ruangan, p.id_fasilitas,
                   p.id_fasilitas AS id_kategori,
                   p.judul_laporan, p.judul_laporan AS judul_keluhan,
                   p.deskripsi, p.foto_bukti, p.status, p.alasan_penolakan,
                   p.tanggal_lapor, p.id_verifikator,
                   " . sql_status_ui_case() . " AS status_ui,
                   r.nama_ruangan, r.lantai,
                   k.nama_kategori,
                   u.nama AS nama_pelapor, u.email AS email_pelapor, u.role AS role_pelapor,
                   COALESCE(m.nim, d.nip) AS identitas_pelapor,
                   uv.nama AS nama_verifikator,
                   pt.id_teknisi, ut.nama AS nama_teknisi,
                   pt.waktu_mulai, pt.waktu_selesai, pt.catatan_teknisi,
                   pt.foto_hasil, pt.foto_sebelum, pt.revisi_ke, pt.catatan_revisi,
                   CASE
                       WHEN pt.id_penanganan IS NULL THEN NULL
                       WHEN pt.waktu_selesai IS NOT NULL THEN 'Selesai'
                       WHEN pt.waktu_mulai IS NOT NULL THEN 'Sedang Dikerjakan'
                       ELSE 'Tugas Baru'
                   END AS status_tugas,
                   timeline.tanggal_verifikasi,
                   timeline.tanggal_status_terakhir,
                   CASE
                       WHEN lower(replace(p.status, ' ', '_')) IN ('menunggu_verifikasi', 'menunggu_validasi') THEN NULL
                       ELSE COALESCE(
                           verifikasi.\"timestamp\",
                           timeline.tanggal_verifikasi
                       )
                   END AS diverifikasi_at,
                   CASE
                       WHEN lower(replace(p.status, ' ', '_')) IN ('menunggu_verifikasi', 'menunggu_validasi') THEN NULL
                       ELSE COALESCE(verifikasi.nama, uv.nama)
                   END AS diverifikasi_oleh,
                   verifikasi.status_baru AS status_verifikasi,
                   CASE WHEN p.status = 'Ditolak' THEN COALESCE(verifikasi.\"timestamp\", timeline.ditolak_at) END AS ditolak_at,
                   CASE WHEN p.status = 'Ditolak' THEN COALESCE(verifikasi.nama, uv.nama) END AS ditolak_oleh,
                   timeline.dalam_perbaikan_at,
                   timeline.diteruskan_ke_pusat_at,
                   timeline.menunggu_review_at,
                   timeline.selesai_at
            FROM pengaduan p
            JOIN ruangan r            ON p.id_ruangan   = r.id_ruangan
            JOIN kategori_fasilitas k ON p.id_fasilitas = k.id_fasilitas
            JOIN users u              ON p.id_pelapor   = u.id_user
            LEFT JOIN mahasiswa m     ON m.id_user      = u.id_user
            LEFT JOIN dosen d         ON d.id_user      = u.id_user
            LEFT JOIN users uv        ON p.id_verifikator = uv.id_user
            LEFT JOIN LATERAL (
                SELECT MIN(CASE WHEN rs.status_baru <> 'Menunggu Verifikasi' THEN rs.\"timestamp\" END) AS tanggal_verifikasi,
                       MAX(rs.\"timestamp\") AS tanggal_status_terakhir,
                       MIN(CASE WHEN rs.status_baru = 'Ditolak' THEN rs.\"timestamp\" END) AS ditolak_at,
                       MIN(CASE WHEN rs.status_baru = 'Dalam Perbaikan' THEN rs.\"timestamp\" END) AS dalam_perbaikan_at,
                       MIN(CASE WHEN rs.status_baru = 'Diteruskan ke Pusat' THEN rs.\"timestamp\" END) AS diteruskan_ke_pusat_at,
                       MAX(CASE WHEN rs.status_baru = 'Menunggu Review Hasil' THEN rs.\"timestamp\" END) AS menunggu_review_at,
                       MAX(CASE WHEN rs.status_baru = 'Selesai' THEN rs.\"timestamp\" END) AS selesai_at
                FROM riwayat_status rs
                WHERE rs.id_pengaduan = p.id_pengaduan
            ) timeline ON TRUE
            LEFT JOIN LATERAL (
                SELECT rs.\"timestamp\", rs.status_baru, changed_by.nama
                FROM riwayat_status rs
                JOIN users changed_by ON changed_by.id_user = rs.changed_by
                WHERE rs.id_pengaduan = p.id_pengaduan
                  AND changed_by.role = 'sekjur'
                  AND rs.status_baru IN ('Dalam Perbaikan', 'Diteruskan ke Pusat', 'Ditolak', 'Diproses')
                  AND NOT EXISTS (
                      SELECT 1
                      FROM riwayat_status reset
                      WHERE reset.id_pengaduan = rs.id_pengaduan
                        AND reset.status_baru = 'Menunggu Verifikasi'
                        AND (reset.\"timestamp\" > rs.\"timestamp\"
                             OR (reset.\"timestamp\" = rs.\"timestamp\" AND reset.id_riwayat > rs.id_riwayat))
                  )
                ORDER BY rs.\"timestamp\" ASC, rs.id_riwayat ASC
                LIMIT 1
            ) verifikasi ON TRUE
            LEFT JOIN penanganan_tugas pt ON pt.id_pengaduan = p.id_pengaduan
            LEFT JOIN users ut        ON pt.id_teknisi  = ut.id_user";
}

function timestamp_iso8601_jakarta($value): ?string {
    if ($value === null || $value === '') {
        return null;
    }

    $zonaJakarta = new DateTimeZone('Asia/Jakarta');
    $nilai = (string)$value;
    if (preg_match('/[+-]\d{2}$/', $nilai)) {
        $nilai .= ':00';
    }
    $timestamp = new DateTimeImmutable($nilai, $zonaJakarta);
    return $timestamp->setTimezone($zonaJakarta)->format('Y-m-d\TH:i:sP');
}

function format_riwayat_status(array $row): array {
    if (array_key_exists('timestamp', $row)) {
        $row['timestamp'] = timestamp_iso8601_jakarta($row['timestamp']);
    }
    return $row;
}

// Tambahkan field turunan (daftar foto, integer) ke satu baris pengaduan
function format_pengaduan(array $row): array {
    foreach ([
        'tanggal_lapor',
        'waktu_mulai',
        'waktu_selesai',
        'tanggal_verifikasi',
        'tanggal_status_terakhir',
        'diverifikasi_at',
        'ditolak_at',
        'dalam_perbaikan_at',
        'diteruskan_ke_pusat_at',
        'menunggu_review_at',
        'selesai_at',
    ] as $field) {
        if (array_key_exists($field, $row)) {
            $row[$field] = timestamp_iso8601_jakarta($row[$field]);
        }
    }

    $row['id_pengaduan']  = (int)$row['id_pengaduan'];
    $row['id_pelapor']    = (int)$row['id_pelapor'];
    $row['id_ruangan']    = (int)$row['id_ruangan'];
    $row['id_fasilitas']  = (int)$row['id_fasilitas'];
    $row['id_kategori']   = (int)$row['id_kategori'];
    $row['lantai']        = (int)$row['lantai'];
    $row['id_verifikator'] = $row['id_verifikator'] !== null ? (int)$row['id_verifikator'] : null;
    $row['id_teknisi']    = $row['id_teknisi'] !== null ? (int)$row['id_teknisi'] : null;
    $row['revisi_ke']     = (int)($row['revisi_ke'] ?? 0);
    $row['foto_list']     = daftar_foto($row['foto_bukti'] ?? null);
    return $row;
}

function ambil_pengaduan(PDO $pdo, int $idPengaduan): ?array {
    $stmt = $pdo->prepare(sql_pengaduan_select() . " WHERE p.id_pengaduan = :id");
    $stmt->execute([':id' => $idPengaduan]);
    $row = $stmt->fetch();
    return $row ? format_pengaduan($row) : null;
}

// Catat perubahan status ke riwayat_status
function catat_riwayat(PDO $pdo, int $idPengaduan, int $oleh, string $statusBaru, string $keterangan): void {
    $stmt = $pdo->prepare("INSERT INTO riwayat_status (id_pengaduan, changed_by, status_baru, keterangan, \"timestamp\")
                           VALUES (:id, :oleh, :status, :ket, NOW())");
    $stmt->execute([':id' => $idPengaduan, ':oleh' => $oleh, ':status' => $statusBaru, ':ket' => $keterangan]);
}

// Daftar riwayat perubahan status satu pengaduan
function ambil_riwayat(PDO $pdo, int $idPengaduan): array {
    $stmt = $pdo->prepare("SELECT rs.id_riwayat, rs.id_pengaduan, rs.changed_by, rs.status_baru, rs.keterangan,
                                  rs.\"timestamp\", u.nama AS nama_pengubah, u.role AS role_pengubah
                           FROM riwayat_status rs
                           JOIN users u ON rs.changed_by = u.id_user
                           WHERE rs.id_pengaduan = :id
                           ORDER BY rs.\"timestamp\" ASC, rs.id_riwayat ASC");
    $stmt->execute([':id' => $idPengaduan]);
    return array_map('format_riwayat_status', $stmt->fetchAll());
}