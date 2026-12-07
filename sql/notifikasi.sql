-- Tidak membuat tabel baru. Jalankan manual di Supabase setelah memastikan
-- tabel notifikasi yang Anda berikan sudah tersedia di search_path aktif.
DO $migration$
DECLARE
    target_table regclass := to_regclass('notifikasi');
    check_constraint record;
    tipe_check_sudah_lengkap boolean := false;
BEGIN
    IF target_table IS NULL THEN
        RAISE EXCEPTION 'Tabel public.notifikasi tidak ditemukan.';
    END IF;

    SELECT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conrelid = target_table
          AND contype = 'c'
          AND pg_get_constraintdef(oid) ILIKE '%laporan_baru%'
          AND pg_get_constraintdef(oid) ILIKE '%dikembalikan%'
          AND pg_get_constraintdef(oid) ILIKE '%selesai%'
    ) INTO tipe_check_sudah_lengkap;

    IF NOT tipe_check_sudah_lengkap THEN
        FOR check_constraint IN
            SELECT conname
            FROM pg_constraint
            WHERE conrelid = target_table
              AND contype = 'c'
              AND pg_get_constraintdef(oid) ILIKE '%tipe%'
              AND pg_get_constraintdef(oid) ILIKE '%selesai%'
              AND pg_get_constraintdef(oid) ILIKE '%dikembalikan%'
        LOOP
            EXECUTE format('ALTER TABLE %s DROP CONSTRAINT %I', target_table, check_constraint.conname);
        END LOOP;

        EXECUTE format(
            'ALTER TABLE %s ADD CONSTRAINT notifikasi_tipe_check CHECK (tipe IN (%L, %L, %L))',
            target_table,
            'selesai',
            'dikembalikan',
            'laporan_baru'
        );
    END IF;
END
$migration$;

-- Menjamin satu notifikasi laporan baru per penerima dan laporan, termasuk
-- ketika proses pembuatan laporan dipanggil ulang.
CREATE UNIQUE INDEX IF NOT EXISTS uq_notifikasi_laporan_baru_once
    ON notifikasi (id_pelapor, id_pengaduan)
    WHERE tipe = 'laporan_baru';

CREATE INDEX IF NOT EXISTS idx_notifikasi_penerima_dibuat
    ON notifikasi (id_pelapor, dibuat_pada DESC);
