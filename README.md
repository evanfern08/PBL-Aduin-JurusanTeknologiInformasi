# ADUIN — Sistem Pelaporan Kerusakan Fasilitas Jurusan

Repositori ini berisi backend PHP native (`aduin-backend/`) dan frontend statis (`frontend-aduin/`) untuk sistem pelaporan kerusakan fasilitas Jurusan Teknologi Informasi, Politeknik Negeri Malang.

---

## Super Admin

Peran **Super Admin** (`role = 'superadmin'`) bertugas mengelola akun pengguna, data master, memantau audit log, serta memeriksa dan mengelola tabel database secara terkontrol. Super Admin **tidak** memproses laporan kerusakan.

### Ringkasan Fitur
- **Dashboard (`superadmin/dashboard.html`)**: ringkasan jumlah akun per peran, akun belum verifikasi email, akun nonaktif, jumlah laporan per status, dan 5 aktivitas `audit_log` terbaru.
- **Kelola Akun (`superadmin/akun.html`)**: daftar akun dengan pencarian (nama, email, NIM/NIP), filter peran & status aktif, paginasi, buat/ubah akun (beserta tabel profil per peran), aktif/nonaktifkan akun, reset password (acak otomatis sekali tampil atau diketik), dan hapus akun tanpa data terkait.
- **Data Master (`superadmin/master-data.html`)**: CRUD ruangan (`ruangan`) dan kategori/sarpras (`kategori_fasilitas`) dengan pencegahan duplikat serta penolakan hapus bila masih dipakai laporan.
- **Data Explorer (`superadmin/data-explorer.html`)**: penjelajah tabel berbasis registri whitelist di server (`data_registry.php`), pencarian, pengurutan, paginasi, detail baris penuh, ekspor CSV (maks. 1000 baris, perlindungan CSV injection), dan operasi tulis terkontrol sesuai izin tabel.
- **Audit Log (`superadmin/audit-log.html`)**: riwayat aktivitas tulis Super Admin (hanya baca) dengan pencarian, filter aksi/objek/admin, rentang tanggal WIB, dan modal detail.
- **Pengaturan (`pengaturan.html`)**: profil dan ubah password akun sendiri.

### Environment Variable yang Dibutuhkan (Backend Vercel)
Isi variabel berikut pada **Project Settings -> Environment Variables** di Vercel backend (jangan menyimpan nilainya di repositori):
- `ADUIN_ADMIN_SECRET` — kunci rahasia acak panjang untuk menandatangani dan memverifikasi token Super Admin.
- `ADUIN_SMTP_HOST`, `ADUIN_SMTP_PORT`, `ADUIN_SMTP_USER`, `ADUIN_SMTP_PASS`, `ADUIN_SMTP_FROM` — konfigurasi SMTP pengiriman OTP email.
- `ADUIN_OTP_SECRET` — kunci/konfigurasi pendukung layanan OTP email (bila digunakan pada environment deployment).

### Daftar File SQL (`aduin-backend/sql/`)
- `aduin-backend/sql/superadmin.sql` — migrasi idempoten untuk menambahkan nilai `superadmin` pada constraint `users_role_check`, menambahkan kolom `users.aktif`, membuat tabel `public.audit_log` beserta indeksnya, dan template seed akun Super Admin pertama.

### Urutan Setup & Deploy
1. **Jalankan SQL di Supabase:** Buka **Supabase SQL Editor**, jalankan `aduin-backend/sql/superadmin.sql` (setelah mengisi hash password Super Admin pertama).
2. **Isi Environment Variable:** Tambahkan `ADUIN_ADMIN_SECRET` (dan variabel `ADUIN_SMTP_*` / `ADUIN_OTP_SECRET` bila belum ada) di project backend Vercel.
3. **Push Backend & Frontend:** Commit dan push perubahan pada `aduin-backend/` dan `frontend-aduin/` ke branch utama.
4. **Redeploy:** Pastikan deployment backend dan frontend di Vercel berstatus **Ready**.

### Cara Membuat Super Admin Pertama
1. Generate hash password yang kuat di komputer lokal (jangan menulis password asli ke repositori):
   ```bash
   php -r "echo password_hash('GANTI_PASSWORD_KUAT', PASSWORD_DEFAULT), PHP_EOL;"
   ```
2. Salin isi `aduin-backend/sql/superadmin.sql`, ganti `v_nama`, `v_email` (gunakan email resmi pengelola), dan `v_password_hash` dengan output hash di atas.
3. Jalankan skrip tersebut di **Supabase SQL Editor**.

### Cara Kerja Token Super Admin
1. Saat akun `superadmin` berhasil login melalui `auth/login.php`, server membuat token bertanda tangan **HMAC-SHA256** (`buat_token_superadmin()` di `aduin-backend/fungsi.php`) berisi payload `{ id_user, peran: "superadmin", iat, exp }` dengan masa berlaku **2 jam** (`7200` detik) menggunakan `ADUIN_ADMIN_SECRET`.
2. Frontend menyimpan token pada sesi lokal (`localStorage`) dan mengirimkannya di header `Authorization: Bearer <token>` pada setiap panggilan ke endpoint `superadmin/*`.
3. Setiap endpoint `superadmin/*` memanggil `ambil_superadmin($pdo)` yang memverifikasi tanda tangan dengan `hash_equals()`, memeriksa masa berlaku token, lalu memastikan di tabel `users` bahwa akun masih berperan `superadmin` dan berstatus `aktif = true`.
4. Tindakan berbahaya (`user_delete.php`, `user_reset_password.php`, membuat `superadmin`, dan mengubah peran) mewajibkan konfirmasi ulang `password_admin` di server.
