-- ============================================================================
-- ADUIN - Migrasi Database Fitur Super Admin (Fase 0)
-- Target  : PostgreSQL / Supabase
-- Jalankan: Manual di Supabase SQL Editor SEBELUM deploy kode Fase 1+.
-- Sifat   : Idempoten (aman dijalankan ulang tanpa merusak data lama).
--
-- Catatan skema nyata yang ditemukan di kode & schema.sql:
--   - Tabel users memakai kolom: id_user, nama, email, password (bukan
--     password_hash), role (varchar(20) + CHECK constraint users_role_check),
--     foto_user, email_terverifikasi (boolean, bukan email_verified_at).
--   - Tabel OTP bernama email_otp (dibuat oleh auth/otp.php), bukan otp_email.
--   - Tidak ada tabel notifikasi atau foto_laporan terpisah.
-- ============================================================================

BEGIN;

-- ----------------------------------------------------------------------------
-- 1. Tambahkan peran 'superadmin' pada CHECK constraint kolom users.role
--    Menghapus semua CHECK constraint pada kolom role di tabel public.users
--    (baik bernama users_role_check maupun nama otomatis) lalu membuat ulang.
-- ----------------------------------------------------------------------------
DO $$
DECLARE
    r RECORD;
BEGIN
    FOR r IN
        SELECT c.conname
        FROM pg_constraint c
        JOIN pg_class t ON t.oid = c.conrelid
        JOIN pg_namespace n ON n.oid = t.relnamespace
        WHERE n.nspname = 'public'
          AND t.relname = 'users'
          AND c.contype = 'c'
          AND pg_get_constraintdef(c.oid) ~* '\brole\b'
    LOOP
        EXECUTE format('ALTER TABLE public.users DROP CONSTRAINT %I', r.conname);
    END LOOP;

    ALTER TABLE public.users
        ADD CONSTRAINT users_role_check
        CHECK (role IN ('mahasiswa', 'dosen', 'sekjur', 'teknisi', 'superadmin'));
END $$;

-- ----------------------------------------------------------------------------
-- 2. Kolom status aktif akun pada public.users
--    Semua akun lama otomatis aktif (DEFAULT true).
-- ----------------------------------------------------------------------------
ALTER TABLE public.users
    ADD COLUMN IF NOT EXISTS aktif boolean NOT NULL DEFAULT true;

-- Pastikan kolom email_terverifikasi tersedia bila database berasal dari dump awal
ALTER TABLE public.users
    ADD COLUMN IF NOT EXISTS email_terverifikasi boolean NOT NULL DEFAULT false;

-- ----------------------------------------------------------------------------
-- 3. Tabel audit_log untuk mencatat aksi tulis Super Admin (P1)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.audit_log (
    id_log    bigserial PRIMARY KEY,
    id_admin  integer NOT NULL REFERENCES public.users(id_user) ON DELETE RESTRICT,
    aksi      text NOT NULL,
    objek     text NOT NULL,
    id_objek  text NULL,
    ringkasan text NOT NULL,
    dibuat_at timestamptz NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_audit_log_dibuat_at
    ON public.audit_log (dibuat_at DESC);

CREATE INDEX IF NOT EXISTS idx_audit_log_id_admin
    ON public.audit_log (id_admin);

-- ----------------------------------------------------------------------------
-- 4. Seed akun Super Admin pertama
--    PENTING:
--    1) Jangan menyimpan password asli di repository.
--    2) Buat hash bcrypt di komputer lokal dengan PHP:
--         php -r "echo password_hash('PASSWORD_KUAT_ANDA', PASSWORD_DEFAULT), PHP_EOL;"
--    3) Ganti nilai v_email, v_nama, dan v_password_hash di bawah sebelum run.
--    4) Blok ini akan melewati INSERT bila v_password_hash belum berupa hash
--       valid ($2y$/$2a$/$2b$/$argon2), agar tidak pernah tercipta akun dengan
--       password placeholder teks biasa.
-- ----------------------------------------------------------------------------
DO $$
DECLARE
    v_nama          text := 'Super Admin ADUIN';
    v_email         text := 'superadmin@polinema.ac.id';
    v_password_hash text := '8824cba8aaba00851f1f307c9213e861a0c9004c3e27897118a2e3433d938007';
BEGIN
    IF v_password_hash !~ '^\$(2[aby]|argon2id|argon2i)\$' THEN
        RAISE NOTICE 'Seed Super Admin dilewati: ganti v_password_hash dengan output password_hash() PHP yang valid.';
        RETURN;
    END IF;

    INSERT INTO public.users (nama, email, password, role, email_terverifikasi, aktif)
    VALUES (v_nama, v_email, v_password_hash, 'superadmin', TRUE, TRUE)
    ON CONFLICT (email) DO NOTHING;
END $$;

COMMIT;
