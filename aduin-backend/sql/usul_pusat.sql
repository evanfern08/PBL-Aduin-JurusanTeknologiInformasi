-- Usulan eskalasi ke Pusat dari teknisi (fitur ADUIN).
-- Jalankan SATU KALI di Supabase SQL Editor SEBELUM deploy backend.
-- Idempoten: aman dijalankan berulang. Tidak mengubah/menghapus data lama;
-- baris lama mendapat default usul_pusat = false.
--
-- Kolom ditambahkan ke penanganan_tugas karena di tabel itulah catatan
-- teknisi disimpan (catatan_teknisi, foto_hasil, revisi_ke, catatan_revisi).
-- Status laporan TIDAK berubah: usulan tetap "Menunggu Review Hasil",
-- dan penerusan ke Pusat tetap memakai status lama "Diteruskan ke Pusat".

ALTER TABLE penanganan_tugas
    ADD COLUMN IF NOT EXISTS usul_pusat boolean NOT NULL DEFAULT false,
    ADD COLUMN IF NOT EXISTS alasan_usul_pusat text NULL,
    ADD COLUMN IF NOT EXISTS usul_pusat_at timestamptz NULL;
