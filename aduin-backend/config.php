<?php
/**
 * Konfigurasi ADUIN (backend).
 *
 * Semua nilai bisa diganti lewat environment variable tanpa mengubah file ini,
 * contoh (Windows CMD):  set ADUIN_DB_PASS=rahasia
 * Jika tidak diatur, nilai default di bawah yang dipakai.
 */

// ini gimana

return [
    'db_host'  => getenv('ADUIN_DB_HOST') ?: 'aws-0-ap-northeast-2.pooler.supabase.com',
    'db_port'  => getenv('ADUIN_DB_PORT') ?: '6543',
    'db_name'  => getenv('ADUIN_DB_NAME') ?: 'postgres',
    'db_user'  => getenv('ADUIN_DB_USER') ?: 'postgres.fcobyapsxdkffpsqylgp',
    'db_pass'  => getenv('ADUIN_DB_PASS') !== false ? getenv('ADUIN_DB_PASS') : '@Rachmah1237',

    // Cloudinary (jika salah satu kosong, foto disimpan lokal di folder uploads/)
    'cloudinary_cloud_name' => 'v3xqfjax',
    'cloudinary_api_key'    => '341839249477862',
    'cloudinary_api_secret' => '7WCAh6BNIGUjofFEfdbCvGCjVNE',
    'cloudinary_folder'     => 'aduin',

    // true = pesan error teknis (SQL) ikut dikirim ke browser. Matikan saat demo/produksi.
    // 'debug'    => getenv('ADUIN_DEBUG') === '1',
        'debug'    => true,

    // Zona waktu sesi database, supaya NOW() konsisten (WIB).
    'timezone' => 'Asia/Jakarta',

    // Batas unggahan foto.
    'max_foto_bytes'   => 10 * 1024 * 1024,
    'max_foto_pengaduan' => 5,
    //
    // SMTP untuk kirim OTP email. Isi lewat Environment Variables (jangan tulis password di sini).
    'smtp_host' => getenv('ADUIN_SMTP_HOST') ?: 'smtp-relay.brevo.com',
    'smtp_port' => getenv('ADUIN_SMTP_PORT') ?: '587',
<<<<<<< HEAD
    'smtp_user' => getenv('ADUIN_SMTP_USER') ?: '',
    'smtp_pass' => getenv('ADUIN_SMTP_PASS') ?: '',
    'smtp_from' => getenv('ADUIN_SMTP_FROM') ?: '',
=======
    'smtp_user' => getenv('ADUIN_SMTP_USER') ?: 'c677b1001@smtp-brevo.com',
    'smtp_pass' => getenv('ADUIN_SMTP_PASS') ?: 'xsmtpsib-943381b3fc155aff5e461e75489666ad0dc3a244ba4f4a64ce1cc218afdae28d-9ZBGTlETTGpWUsSB',
    'smtp_from' => getenv('ADUIN_SMTP_FROM') ?: 'aduinpbl@gmail.com',
>>>>>>> d45c8b1d05c1be852f16361dcb7f2007bda0703b
];
