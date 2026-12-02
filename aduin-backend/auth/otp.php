<?php
/**
 * auth/otp.php  -  SATU-SATUNYA file baru untuk fitur OTP email.
 *
 * POST JSON:
 *   { "aksi": "kirim",      "email": "..." }              -> kirim / kirim ulang kode
 *   { "aksi": "verifikasi", "email": "...", "kode": "123456" }
 */
require_once __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../fungsi.php';

cors();
require_method('POST');

const OTP_BERLAKU_MENIT    = 10;
const OTP_MAKS_PERCOBAAN   = 5;
const OTP_JEDA_KIRIM_DETIK = 60;

/* ---------- helper ---------- */

function otp_siapkan_tabel(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS email_otp (
        id_otp      SERIAL PRIMARY KEY,
        id_user     INTEGER NOT NULL REFERENCES users(id_user) ON DELETE CASCADE,
        kode_hash   TEXT        NOT NULL,
        kedaluwarsa TIMESTAMPTZ NOT NULL,
        percobaan   INTEGER     NOT NULL DEFAULT 0,
        dibuat      TIMESTAMPTZ NOT NULL DEFAULT NOW()
    )");
}

function otp_kirim_email(string $tujuan, string $nama, string $kode): void {
    global $ADUIN;
    require_once __DIR__ . '/../phpmailer/Exception.php';
    require_once __DIR__ . '/../phpmailer/PHPMailer.php';
    require_once __DIR__ . '/../phpmailer/SMTP.php';

    if (empty($ADUIN['smtp_host']) || empty($ADUIN['smtp_user']) || empty($ADUIN['smtp_pass'])) {
        throw new RuntimeException('SMTP belum dikonfigurasi (smtp_host/smtp_user/smtp_pass).');
    }
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = $ADUIN['smtp_host'];
    $mail->Port       = (int)$ADUIN['smtp_port'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $ADUIN['smtp_user'];
    $mail->Password   = $ADUIN['smtp_pass'];
    $mail->SMTPSecure = ((int)$ADUIN['smtp_port'] === 465)
        ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 10;
    $mail->setFrom($ADUIN['smtp_from'] ?: $ADUIN['smtp_user'], 'ADUIN JTI');
    $mail->addAddress($tujuan, $nama);
    $mail->isHTML(true);
    $mail->Subject = "Kode verifikasi ADUIN: $kode";
    $namaAman = htmlspecialchars($nama, ENT_QUOTES, 'UTF-8');
    $menit = OTP_BERLAKU_MENIT;
    $mail->Body = "<div style='font-family:Arial,sans-serif;max-width:420px;margin:auto'>
        <h2 style='color:#0b2a5b'>Verifikasi Email ADUIN</h2>
        <p>Halo <b>$namaAman</b>, gunakan kode berikut untuk menyelesaikan pendaftaran:</p>
        <p style='font-size:32px;letter-spacing:8px;font-weight:bold;background:#f1f5f9;padding:14px;text-align:center;border-radius:12px'>$kode</p>
        <p>Kode berlaku $menit menit. Jangan bagikan kode ini kepada siapa pun.</p></div>";
    $mail->AltBody = "Kode verifikasi ADUIN Anda: $kode (berlaku $menit menit).";
    $mail->send();
}

/* ---------- alur utama ---------- */

$input = get_input();
$aksi  = (string)($input['aksi'] ?? '');
$email = trim((string)($input['email'] ?? ''));

if ($email === '' || !in_array($aksi, ['kirim', 'verifikasi'], true)) {
    json_response(null, 'Parameter aksi dan email wajib diisi.', 400);
}

try {
    otp_siapkan_tabel($pdo);

    $st = $pdo->prepare("SELECT id_user, nama, email_terverifikasi FROM users WHERE lower(email) = lower(:e)");
    $st->execute([':e' => $email]);
    $user = $st->fetch();

    /* ===== KIRIM / KIRIM ULANG ===== */
    if ($aksi === 'kirim') {
        // Respons sama bila email tidak ada / sudah terverifikasi (mencegah enumerasi akun)
        if (!$user || $user['email_terverifikasi']) {
            json_response(null, 'Jika email terdaftar dan belum terverifikasi, kode telah dikirim.');
        }
        $idUser = (int)$user['id_user'];

        $j = $pdo->prepare("SELECT EXTRACT(EPOCH FROM (NOW() - dibuat)) FROM email_otp
                            WHERE id_user = :u ORDER BY dibuat DESC LIMIT 1");
        $j->execute([':u' => $idUser]);
        $umur = $j->fetchColumn();
        $sisa = ($umur === false || $umur === null) ? 0 : max(0, OTP_JEDA_KIRIM_DETIK - (int)$umur);
        if ($sisa > 0) {
            json_response(['sisa_detik' => $sisa], "Tunggu $sisa detik sebelum meminta kode baru.", 429);
        }

        $kode = (string)random_int(100000, 999999);
        $pdo->prepare("DELETE FROM email_otp WHERE id_user = :u")->execute([':u' => $idUser]);
        $pdo->prepare("INSERT INTO email_otp (id_user, kode_hash, kedaluwarsa)
                       VALUES (:u, :h, NOW() + (:m || ' minutes')::interval)")
            ->execute([':u' => $idUser, ':h' => password_hash($kode, PASSWORD_DEFAULT), ':m' => (string)OTP_BERLAKU_MENIT]);

        otp_kirim_email($email, $user['nama'], $kode);
        json_response(['sisa_detik' => OTP_JEDA_KIRIM_DETIK], 'Kode verifikasi telah dikirim ke email Anda.');
    }

    /* ===== VERIFIKASI ===== */
    $kode = preg_replace('/\D/', '', (string)($input['kode'] ?? ''));
    if (strlen($kode) !== 6) {
        json_response(null, 'Kode OTP harus 6 digit.', 400);
    }
    if (!$user) {
        json_response(null, 'Akun tidak ditemukan.', 404);
    }
    if ($user['email_terverifikasi']) {
        json_response(['sudah_terverifikasi' => true], 'Email sudah terverifikasi. Silakan login.');
    }
    $idUser = (int)$user['id_user'];

    $o = $pdo->prepare("SELECT id_otp, kode_hash, percobaan, (kedaluwarsa < NOW()) AS habis
                        FROM email_otp WHERE id_user = :u ORDER BY dibuat DESC LIMIT 1");
    $o->execute([':u' => $idUser]);
    $row = $o->fetch();

    if (!$row)         json_response(null, 'Kode OTP tidak ditemukan. Silakan minta kode baru.', 400);
    if ($row['habis']) json_response(null, 'Kode OTP sudah kedaluwarsa. Silakan minta kode baru.', 400);
    if ((int)$row['percobaan'] >= OTP_MAKS_PERCOBAAN) {
        json_response(null, 'Terlalu banyak percobaan salah. Silakan minta kode baru.', 400);
    }
    if (!password_verify($kode, $row['kode_hash'])) {
        $pdo->prepare("UPDATE email_otp SET percobaan = percobaan + 1 WHERE id_otp = :i")->execute([':i' => $row['id_otp']]);
        json_response(null, 'Kode OTP salah.', 400);
    }

    $pdo->prepare("UPDATE users SET email_terverifikasi = TRUE WHERE id_user = :u")->execute([':u' => $idUser]);
    $pdo->prepare("DELETE FROM email_otp WHERE id_user = :u")->execute([':u' => $idUser]);
    json_response(['terverifikasi' => true], 'Email berhasil diverifikasi. Silakan login.');

} catch (Throwable $e) {
    server_error($e, 'Gagal memproses OTP.');
}
