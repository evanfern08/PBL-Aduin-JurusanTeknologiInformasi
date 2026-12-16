<?php
/**
 * Registri & helper bersama untuk Data Explorer (Fase 5A + 5B).
 * Satu-satunya sumber kebenaran untuk tabel, kolom, izin tulis, dan validasi.
 *
 * CATATAN KEAMANAN:
 * - Tabel `email_otp` (berisi `kode_hash`) TIDAK terdaftar sama sekali.
 * - Kolom `users.password` TIDAK terdaftar di `users.columns` sehingga tidak pernah dikirim/diubah.
 */

if (!defined('ADUIN_DATA_EXPLORER')) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Endpoint tidak ditemukan.', 'data' => null]);
    exit;
}

function data_explorer_registry(): array {
    return [
        'users' => [
            'label'        => 'Pengguna (users)',
            'deskripsi'    => 'Akun pengguna semua peran (kolom password disembunyikan).',
            'primary_key'  => 'id_user',
            'pk_type'      => 'int',
            'default_sort' => 'id_user',
            'default_dir'  => 'desc',
            'permissions'  => ['insert' => false, 'update' => false, 'delete' => false],
            'columns'      => [
                'id_user'             => ['label' => 'ID User', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'nama'                => ['label' => 'Nama', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'email'               => ['label' => 'Email', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'role'                => ['label' => 'Peran', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'foto_user'           => ['label' => 'Foto Profil', 'type' => 'text', 'searchable' => false, 'sortable' => false],
                'email_terverifikasi' => ['label' => 'Email Terverifikasi', 'type' => 'bool', 'searchable' => false, 'sortable' => true],
                'aktif'               => ['label' => 'Aktif', 'type' => 'bool', 'searchable' => false, 'sortable' => true],
            ],
        ],
        'mahasiswa' => [
            'label'        => 'Mahasiswa',
            'deskripsi'    => 'Data profil pelapor mahasiswa (NIM dan program studi).',
            'primary_key'  => 'nim',
            'pk_type'      => 'text',
            'default_sort' => 'nim',
            'default_dir'  => 'asc',
            'permissions'  => ['insert' => false, 'update' => true, 'delete' => false],
            'columns'      => [
                'nim'     => ['label' => 'NIM', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'prodi'   => ['label' => 'Program Studi', 'type' => 'text', 'searchable' => true, 'sortable' => true, 'editable' => true, 'required' => true, 'max_length' => 100],
                'id_user' => ['label' => 'ID User', 'type' => 'int', 'searchable' => false, 'sortable' => true],
            ],
        ],
        'dosen' => [
            'label'        => 'Dosen',
            'deskripsi'    => 'Data profil pelapor dosen (NIP dan bidang keahlian).',
            'primary_key'  => 'nip',
            'pk_type'      => 'text',
            'default_sort' => 'nip',
            'default_dir'  => 'asc',
            'permissions'  => ['insert' => false, 'update' => true, 'delete' => false],
            'columns'      => [
                'nip'             => ['label' => 'NIP', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'bidang_keahlian' => ['label' => 'Bidang Keahlian', 'type' => 'text', 'searchable' => true, 'sortable' => true, 'editable' => true, 'required' => false, 'nullable' => true, 'max_length' => 100],
                'id_user'         => ['label' => 'ID User', 'type' => 'int', 'searchable' => false, 'sortable' => true],
            ],
        ],
        'sekjur' => [
            'label'        => 'Verifikator (sekjur)',
            'deskripsi'    => 'Data profil verifikator (Sekjur / Kajur).',
            'primary_key'  => 'id_sekjur',
            'pk_type'      => 'int',
            'default_sort' => 'id_sekjur',
            'default_dir'  => 'asc',
            'permissions'  => ['insert' => false, 'update' => true, 'delete' => false],
            'columns'      => [
                'id_sekjur' => ['label' => 'ID Sekjur', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'nip'       => ['label' => 'NIP', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'jabatan'   => ['label' => 'Jabatan', 'type' => 'text', 'searchable' => true, 'sortable' => true, 'editable' => true, 'required' => false, 'nullable' => true, 'max_length' => 100],
                'id_user'   => ['label' => 'ID User', 'type' => 'int', 'searchable' => false, 'sortable' => true],
            ],
        ],
        'teknisi' => [
            'label'        => 'Teknisi',
            'deskripsi'    => 'Data profil petugas teknisi beserta spesialisasi dan status.',
            'primary_key'  => 'id_teknisi',
            'pk_type'      => 'int',
            'default_sort' => 'id_teknisi',
            'default_dir'  => 'asc',
            'permissions'  => ['insert' => false, 'update' => true, 'delete' => false],
            'columns'      => [
                'id_teknisi'   => ['label' => 'ID Teknisi', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'nip'          => ['label' => 'NIP', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'spesialisasi' => ['label' => 'Spesialisasi', 'type' => 'text', 'searchable' => true, 'sortable' => true, 'editable' => true, 'required' => false, 'nullable' => true, 'max_length' => 100],
                'status'       => ['label' => 'Status', 'type' => 'text', 'searchable' => true, 'sortable' => true, 'editable' => true, 'required' => true, 'enum' => ['Aktif', 'Cuti', 'Nonaktif']],
                'id_user'      => ['label' => 'ID User', 'type' => 'int', 'searchable' => false, 'sortable' => true],
            ],
        ],
        'ruangan' => [
            'label'        => 'Ruangan',
            'deskripsi'    => 'Master lokasi ruangan dan lantai.',
            'primary_key'  => 'id_ruangan',
            'pk_type'      => 'int',
            'default_sort' => 'id_ruangan',
            'default_dir'  => 'asc',
            'permissions'  => ['insert' => true, 'update' => true, 'delete' => true],
            'columns'      => [
                'id_ruangan'   => ['label' => 'ID Ruangan', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'nama_ruangan' => ['label' => 'Nama Ruangan', 'type' => 'text', 'searchable' => true, 'sortable' => true, 'editable' => true, 'required' => true, 'max_length' => 150, 'unique_ci' => true],
                'lantai'       => ['label' => 'Lantai', 'type' => 'int', 'searchable' => false, 'sortable' => true, 'editable' => true, 'required' => true, 'min' => 0, 'max' => 99],
            ],
        ],
        'kategori_fasilitas' => [
            'label'        => 'Kategori / Sarpras',
            'deskripsi'    => 'Master kategori sarana dan prasarana.',
            'primary_key'  => 'id_fasilitas',
            'pk_type'      => 'int',
            'default_sort' => 'id_fasilitas',
            'default_dir'  => 'asc',
            'permissions'  => ['insert' => true, 'update' => true, 'delete' => true],
            'columns'      => [
                'id_fasilitas'  => ['label' => 'ID Fasilitas', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'nama_kategori' => ['label' => 'Nama Kategori', 'type' => 'text', 'searchable' => true, 'sortable' => true, 'editable' => true, 'required' => true, 'max_length' => 100, 'unique_ci' => true],
                'deskripsi'     => ['label' => 'Deskripsi', 'type' => 'text', 'searchable' => true, 'sortable' => true, 'editable' => true, 'required' => false, 'nullable' => true, 'max_length' => 500, 'multiline' => true],
            ],
        ],
        'pengaduan' => [
            'label'        => 'Pengaduan',
            'deskripsi'    => 'Laporan kerusakan fasilitas yang diajukan pelapor.',
            'primary_key'  => 'id_pengaduan',
            'pk_type'      => 'int',
            'default_sort' => 'id_pengaduan',
            'default_dir'  => 'desc',
            'permissions'  => ['insert' => false, 'update' => false, 'delete' => false],
            'columns'      => [
                'id_pengaduan'     => ['label' => 'ID Pengaduan', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'id_pelapor'       => ['label' => 'ID Pelapor', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'id_ruangan'       => ['label' => 'ID Ruangan', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'id_fasilitas'     => ['label' => 'ID Fasilitas', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'judul_laporan'    => ['label' => 'Judul Laporan', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'deskripsi'        => ['label' => 'Deskripsi', 'type' => 'text', 'searchable' => true, 'sortable' => false],
                'foto_bukti'       => ['label' => 'Foto Bukti', 'type' => 'text', 'searchable' => false, 'sortable' => false],
                'status'           => ['label' => 'Status', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'alasan_penolakan' => ['label' => 'Alasan Penolakan', 'type' => 'text', 'searchable' => true, 'sortable' => false],
                'tanggal_lapor'    => ['label' => 'Tanggal Lapor', 'type' => 'timestamp', 'searchable' => false, 'sortable' => true],
                'id_verifikator'   => ['label' => 'ID Verifikator', 'type' => 'int', 'searchable' => false, 'sortable' => true],
            ],
        ],
        'penanganan_tugas' => [
            'label'        => 'Penanganan Tugas',
            'deskripsi'    => 'Penugasan dan hasil pengerjaan teknisi.',
            'primary_key'  => 'id_penanganan',
            'pk_type'      => 'int',
            'default_sort' => 'id_penanganan',
            'default_dir'  => 'desc',
            'permissions'  => ['insert' => false, 'update' => false, 'delete' => false],
            'columns'      => [
                'id_penanganan'   => ['label' => 'ID Penanganan', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'id_pengaduan'    => ['label' => 'ID Pengaduan', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'id_teknisi'      => ['label' => 'ID Teknisi (User)', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'waktu_mulai'     => ['label' => 'Waktu Mulai', 'type' => 'timestamp', 'searchable' => false, 'sortable' => true],
                'waktu_selesai'   => ['label' => 'Waktu Selesai', 'type' => 'timestamp', 'searchable' => false, 'sortable' => true],
                'foto_sebelum'    => ['label' => 'Foto Sebelum', 'type' => 'text', 'searchable' => false, 'sortable' => false],
                'foto_hasil'      => ['label' => 'Foto Hasil', 'type' => 'text', 'searchable' => false, 'sortable' => false],
                'catatan_teknisi' => ['label' => 'Catatan Teknisi', 'type' => 'text', 'searchable' => true, 'sortable' => false],
                'revisi_ke'       => ['label' => 'Revisi Ke', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'catatan_revisi'  => ['label' => 'Catatan Revisi', 'type' => 'text', 'searchable' => true, 'sortable' => false],
            ],
        ],
        'riwayat_status' => [
            'label'        => 'Riwayat Status',
            'deskripsi'    => 'Jejak perubahan status setiap pengaduan.',
            'primary_key'  => 'id_riwayat',
            'pk_type'      => 'int',
            'default_sort' => 'id_riwayat',
            'default_dir'  => 'desc',
            'permissions'  => ['insert' => false, 'update' => false, 'delete' => false],
            'columns'      => [
                'id_riwayat'   => ['label' => 'ID Riwayat', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'id_pengaduan' => ['label' => 'ID Pengaduan', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'changed_by'   => ['label' => 'Diubah Oleh (ID)', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'status_baru'  => ['label' => 'Status Baru', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'keterangan'   => ['label' => 'Keterangan', 'type' => 'text', 'searchable' => true, 'sortable' => false],
                'timestamp'    => ['label' => 'Waktu', 'type' => 'timestamp', 'searchable' => false, 'sortable' => true],
            ],
        ],
        'audit_log' => [
            'label'        => 'Audit Log',
            'deskripsi'    => 'Log aktivitas tulis Super Admin.',
            'primary_key'  => 'id_log',
            'pk_type'      => 'int',
            'default_sort' => 'id_log',
            'default_dir'  => 'desc',
            'permissions'  => ['insert' => false, 'update' => false, 'delete' => false],
            'columns'      => [
                'id_log'    => ['label' => 'ID Log', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'id_admin'  => ['label' => 'ID Admin', 'type' => 'int', 'searchable' => false, 'sortable' => true],
                'aksi'      => ['label' => 'Aksi', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'objek'     => ['label' => 'Objek', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'id_objek'  => ['label' => 'ID Objek', 'type' => 'text', 'searchable' => true, 'sortable' => true],
                'ringkasan' => ['label' => 'Ringkasan', 'type' => 'text', 'searchable' => true, 'sortable' => false],
                'dibuat_at' => ['label' => 'Dibuat Pada', 'type' => 'timestamp', 'searchable' => false, 'sortable' => true],
            ],
        ],
    ];
}

function data_explorer_quote_ident(string $ident): string {
    return '"' . str_replace('"', '""', $ident) . '"';
}

function data_explorer_ambil_tabel(string $key): array {
    $reg = data_explorer_registry();
    if ($key === '' || !array_key_exists($key, $reg)) {
        json_response(null, 'Tabel tidak ditemukan atau tidak diizinkan.', 404);
    }
    $def = $reg[$key];
    $def['key'] = $key;
    return $def;
}

function data_explorer_columns_meta(array $def): array {
    $out = [];
    foreach ($def['columns'] as $colKey => $colInfo) {
        $meta = [
            'key'        => $colKey,
            'label'      => $colInfo['label'],
            'type'       => $colInfo['type'],
            'searchable' => !empty($colInfo['searchable']),
            'sortable'   => !empty($colInfo['sortable']),
            'editable'   => !empty($colInfo['editable']),
            'required'   => !empty($colInfo['required']),
        ];
        if (isset($colInfo['max_length'])) $meta['max_length'] = (int)$colInfo['max_length'];
        if (isset($colInfo['min']))        $meta['min']        = (int)$colInfo['min'];
        if (isset($colInfo['max']))        $meta['max']        = (int)$colInfo['max'];
        if (isset($colInfo['enum']))       $meta['enum']       = $colInfo['enum'];
        if (!empty($colInfo['multiline'])) $meta['multiline']  = true;
        $out[] = $meta;
    }
    return $out;
}

function data_explorer_select_sql(array $def): string {
    $cols = [];
    foreach (array_keys($def['columns']) as $colKey) {
        $cols[] = data_explorer_quote_ident($colKey);
    }
    return 'SELECT ' . implode(', ', $cols) . ' FROM "public".' . data_explorer_quote_ident($def['key']);
}

function data_explorer_build_query_parts(array $def, string $q, string $urut, string $arah): array {
    $sortCol = $urut !== '' ? $urut : $def['default_sort'];
    if (!array_key_exists($sortCol, $def['columns']) || empty($def['columns'][$sortCol]['sortable'])) {
        json_response(null, 'Kolom pengurutan tidak ditemukan atau tidak didukung.', 404);
    }

    $dirInput = strtolower(trim($arah));
    if ($dirInput === '') {
        $dirSql = strtoupper($def['default_dir']) === 'ASC' ? 'ASC' : 'DESC';
    } elseif (in_array($dirInput, ['asc', 'desc'], true)) {
        $dirSql = strtoupper($dirInput);
    } else {
        json_response(null, 'Arah pengurutan harus asc atau desc.', 400);
    }

    $whereSql = '1 = 1';
    $params   = [];

    if ($q !== '') {
        $searchableCols = [];
        foreach ($def['columns'] as $colKey => $colInfo) {
            if (!empty($colInfo['searchable'])) {
                $searchableCols[] = $colKey;
            }
        }
        if ($searchableCols) {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $like    = '%' . $escaped . '%';
            $orParts = [];
            foreach ($searchableCols as $idx => $colKey) {
                $p = ':q' . $idx;
                $orParts[] = 'COALESCE(CAST(' . data_explorer_quote_ident($colKey) . ' AS TEXT), \'\') ILIKE ' . $p . ' ESCAPE \'\\\'';
                $params[$p] = $like;
            }
            $whereSql = '(' . implode(' OR ', $orParts) . ')';
        }
    }

    $orderSql = data_explorer_quote_ident($sortCol) . ' ' . $dirSql
        . ', ' . data_explorer_quote_ident($def['primary_key']) . ' ' . $dirSql;

    return [
        'where_sql' => $whereSql,
        'params'    => $params,
        'order_sql' => $orderSql,
        'sort_col'  => $sortCol,
        'sort_dir'  => strtolower($dirSql),
    ];
}

function data_explorer_format_row(array $def, array $row, bool $truncateLongText): array {
    $out = [];
    foreach ($def['columns'] as $colKey => $colInfo) {
        $val = $row[$colKey] ?? null;
        if ($val === null) {
            $out[$colKey] = null;
            continue;
        }
        switch ($colInfo['type']) {
            case 'int':
                $out[$colKey] = (int)$val;
                break;
            case 'bool':
                $out[$colKey] = pg_bool($val);
                break;
            case 'timestamp':
                $out[$colKey] = timestamp_iso8601_jakarta($val);
                break;
            default:
                $str = (string)$val;
                $out[$colKey] = $truncateLongText ? potong_teks($str, 200) : $str;
                break;
        }
    }
    return $out;
}

function data_explorer_db_error(Throwable $e, string $pesanManusiawi): void {
    error_log('[ADUIN data_explorer] ' . $e->getMessage());
    json_response(null, $pesanManusiawi, 500);
}
