/**
 * superadmin/akun.js - Halaman Kelola Akun Super Admin (Fase 2A + 2B).
 */
(function () {
  'use strict';

  const A = window.ADUIN;
  if (!A) return;

  const sesi = A.getSession();
  if (!sesi || sesi.peran !== 'Super Admin') return;

  const API = A.API;

  const state = {
    items: [],
    q: '',
    role: '',
    aktif: 'semua',
    page: 1,
    limit: 20,
    total: 0,
    totalPages: 1,
    editingUser: null,
    konfirmAksi: null,
    konfirmTarget: null,
  };

  let searchTimer = null;

  const ROLE_LABEL = {
    mahasiswa: 'Mahasiswa (Pelapor)',
    dosen: 'Dosen (Pelapor)',
    sekjur: 'Verifikator',
    teknisi: 'Teknisi',
    superadmin: 'Super Admin',
  };

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
  }

  function buatGridInfo(container, rows) {
    container.replaceChildren();
    rows.forEach(([label, val, isSection]) => {
      if (isSection) {
        const title = el('p', 'sa-section-title', label);
        title.style.gridColumn = '1 / -1';
        container.appendChild(title);
        return;
      }
      container.appendChild(el('span', 'sa-info-label', label));
      container.appendChild(el('span', 'sa-info-colon', ':'));
      container.appendChild(el('span', 'sa-info-value', val || '–'));
    });
  }

  function bukaModal(id) {
    const m = document.getElementById(id);
    if (m) m.classList.remove('hidden');
  }

  function tutupModal(id) {
    const m = document.getElementById(id);
    if (m) m.classList.add('hidden');
  }

  function tanganiErrorAuth(err) {
    if (err && err.status === 401) {
      A.showToast(err.message || 'Sesi Super Admin berakhir. Silakan login ulang.', 'error');
      A.clearSession();
      setTimeout(() => {
        window.location.replace(A.ROOT + 'login.html');
      }, 700);
      return true;
    }
    return false;
  }

  function renderPesanTabel(pesan, isError) {
    const tbody = document.getElementById('tabelAkunBody');
    if (!tbody) return;
    const tr = document.createElement('tr');
    tr.className = 'sa-empty-row';
    const td = el('td', 'text-center', pesan);
    td.colSpan = 6;
    td.style.padding = '32px';
    td.style.color = isError ? 'var(--red)' : 'var(--muted)';
    tr.appendChild(td);
    tbody.replaceChildren(tr);
  }

  async function muatDaftarAkun() {
    if (!sesi.token) {
      A.clearSession();
      window.location.replace(A.ROOT + 'login.html');
      return;
    }

    const infoEl = document.getElementById('akunResultInfo');
    const errBox = document.getElementById('akunErrorBox');
    const btnRetry = document.getElementById('btnRetryAkun');

    if (errBox) errBox.classList.add('hidden');
    if (btnRetry) btnRetry.disabled = true;
    if (infoEl) infoEl.textContent = 'Memuat daftar akun...';
    renderPesanTabel('Memuat data akun...', false);

    try {
      const res = await API.get('superadmin/users_list.php', {
        q: state.q,
        role: state.role,
        aktif: state.aktif,
        page: state.page,
        limit: state.limit,
      });

      state.items = (res && Array.isArray(res.items)) ? res.items : [];
      const meta = (res && res.meta) || {};
      state.total = Number(res && res.total !== undefined ? res.total : (meta.total || 0));
      state.page = Number(meta.page || 1);
      state.totalPages = Number(meta.total_pages || 1);

      renderTabel();
      renderPagination();

      if (infoEl) {
        infoEl.textContent = 'Menampilkan ' + state.items.length + ' dari ' + state.total + ' akun.';
      }
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      const pesan = (err && err.message) || 'Gagal memuat daftar akun.';
      if (infoEl) infoEl.textContent = pesan;
      const errMsg = document.getElementById('akunErrorMsg');
      if (errMsg) errMsg.textContent = pesan;
      if (errBox) errBox.classList.remove('hidden');
      renderPesanTabel(pesan, true);
      A.showToast(pesan, 'error');
    } finally {
      if (btnRetry) btnRetry.disabled = false;
    }
  }

  function buatTombolIkon(ikonClass, title, extraClass, onClick, disabled) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn-icon ' + (extraClass || '');
    btn.title = title;
    btn.setAttribute('aria-label', title);
    if (disabled) {
      btn.disabled = true;
      btn.style.opacity = '0.45';
      btn.style.cursor = 'not-allowed';
    } else {
      btn.addEventListener('click', onClick);
    }
    const i = document.createElement('i');
    i.className = ikonClass;
    i.setAttribute('aria-hidden', 'true');
    btn.appendChild(i);
    return btn;
  }

  function renderTabel() {
    const tbody = document.getElementById('tabelAkunBody');
    if (!tbody) return;
    tbody.replaceChildren();

    if (!state.items.length) {
      renderPesanTabel('Tidak ada akun yang cocok dengan pencarian atau filter.', false);
      return;
    }

    const offset = (state.page - 1) * state.limit;
    const jumlahSuperAdminAktif = state.items.filter((x) => x.role === 'superadmin' && x.aktif).length;

    state.items.forEach((u, idx) => {
      const tr = document.createElement('tr');
      const isSelf = Number(u.id_user) === Number(sesi.id_user);
      const isLastAdmin = u.role === 'superadmin' && u.aktif && jumlahSuperAdminAktif <= 1 && state.totalPages === 1;
      const blokirNonaktif = isSelf || isLastAdmin;
      const alasanBlokir = isSelf
        ? 'Tidak dapat menonaktifkan/menghapus akun sendiri'
        : 'Tidak dapat menonaktifkan/menghapus Super Admin aktif terakhir';

      const tdNo = el('td', 'text-center', offset + idx + 1);
      tdNo.setAttribute('data-label', 'No');
      tdNo.style.color = 'var(--muted)';
      tdNo.style.fontWeight = '700';

      const tdUser = document.createElement('td');
      tdUser.setAttribute('data-label', 'Pengguna');
      const namaEl = el('div', 'cell-name', u.nama + (isSelf ? ' (Anda)' : ''));
      const emailEl = el('div', 'cell-meta', u.email);
      tdUser.append(namaEl, emailEl);

      const tdId = el('td', null, u.nomor_induk || '–');
      tdId.setAttribute('data-label', 'NIM / NIP');

      const tdRole = document.createElement('td');
      tdRole.setAttribute('data-label', 'Peran');
      const roleClass = u.role === 'superadmin'
        ? 'status-pill-purple'
        : u.role === 'sekjur'
          ? 'status-pill-warning'
          : u.role === 'teknisi'
            ? 'status-pill-success'
            : 'status-pill-info';
      tdRole.appendChild(el('span', 'status-pill ' + roleClass, ROLE_LABEL[u.role] || u.role));

      const tdStatus = document.createElement('td');
      tdStatus.setAttribute('data-label', 'Status');
      const statusWrap = document.createElement('div');
      statusWrap.style.display = 'flex';
      statusWrap.style.flexWrap = 'wrap';
      statusWrap.style.gap = '6px';
      statusWrap.appendChild(
        el(
          'span',
          'status-pill ' + (u.aktif ? 'status-pill-success' : 'status-pill-danger'),
          u.aktif ? 'Aktif' : 'Nonaktif'
        )
      );
      if ((u.role === 'mahasiswa' || u.role === 'dosen') && !u.email_terverifikasi) {
        statusWrap.appendChild(el('span', 'status-pill status-pill-warning', 'Belum Verif Email'));
      }
      tdStatus.appendChild(statusWrap);

      const tdAksi = document.createElement('td');
      tdAksi.className = 'text-right';
      tdAksi.setAttribute('data-label', 'Aksi');
      const group = el('div', 'action-group');
      group.style.justifyContent = 'flex-end';

      group.appendChild(
        buatTombolIkon('fa-regular fa-eye', 'Lihat Detail', 'btn-icon-info', () => bukaModalDetail(u))
      );
      group.appendChild(
        buatTombolIkon('fa-solid fa-pen', 'Ubah Akun', 'btn-icon-info', () => bukaModalEdit(u))
      );
      group.appendChild(
        buatTombolIkon('fa-solid fa-key', 'Reset Password', 'btn-icon-warning', () => bukaKonfirmasiReset(u))
      );
      group.appendChild(
        buatTombolIkon(
          u.aktif ? 'fa-solid fa-user-slash' : 'fa-solid fa-user-check',
          (u.aktif && blokirNonaktif) ? alasanBlokir : (u.aktif ? 'Nonaktifkan Akun' : 'Aktifkan Akun'),
          u.aktif ? 'btn-icon-warning' : 'btn-icon-success',
          () => toggleAktifAkun(u),
          u.aktif && blokirNonaktif
        )
      );
      group.appendChild(
        buatTombolIkon(
          'fa-regular fa-trash-can',
          blokirNonaktif ? alasanBlokir : 'Hapus Akun',
          'btn-icon-danger',
          () => bukaKonfirmasiHapus(u),
          blokirNonaktif
        )
      );

      tdAksi.appendChild(group);
      tr.append(tdNo, tdUser, tdId, tdRole, tdStatus, tdAksi);
      tbody.appendChild(tr);
    });
  }

  function renderPagination() {
    const info = document.getElementById('paginationInfo');
    const prev = document.getElementById('btnPrevPage');
    const next = document.getElementById('btnNextPage');
    if (info) info.textContent = 'Halaman ' + state.page + ' dari ' + state.totalPages + ' (' + state.total + ' akun)';
    if (prev) prev.disabled = state.page <= 1;
    if (next) next.disabled = state.page >= state.totalPages;
  }

  /* ==================== MODAL DETAIL ==================== */
  function bukaModalDetail(u) {
    const sub = document.getElementById('detailModalSubtitle');
    const body = document.getElementById('detailModalBody');
    if (sub) sub.textContent = 'ID Akun #' + u.id_user;

    const rows = [
      ['IDENTITAS AKUN', null, true],
      ['Nama Lengkap', u.nama],
      ['Email', u.email],
      ['Peran', ROLE_LABEL[u.role] || u.role],
      ['Nomor Induk', u.nomor_induk || '–'],
      ['DETAIL PERAN & STATUS', null, true],
      ['Status Akun', u.aktif ? 'Aktif' : 'Nonaktif'],
      ['Verifikasi Email', u.email_terverifikasi ? 'Terverifikasi' : 'Belum Terverifikasi'],
    ];
    if (u.role === 'mahasiswa') rows.push(['Program Studi', u.prodi || '–']);
    if (u.role === 'dosen') rows.push(['Bidang Keahlian', u.bidang_keahlian || '–']);
    if (u.role === 'sekjur') rows.push(['Jabatan', u.jabatan || '–']);
    if (u.role === 'teknisi') {
      rows.push(['Spesialisasi', u.spesialisasi || '–']);
      rows.push(['Status Teknisi', u.status_teknisi || '–']);
    }

    const grid = el('div', 'sa-info-grid');
    buatGridInfo(grid, rows);
    body.replaceChildren(grid);
    bukaModal('modalDetailAkun');
  }

  /* ==================== MODAL BUAT / UBAH ==================== */
  function setFieldTrioVisible(suffix, show) {
    ['label', 'colon', 'wrap'].forEach((prefix) => {
      const node = document.getElementById(prefix + suffix);
      if (node) node.classList.toggle('hidden', !show);
    });
  }

  function sesuaikanFieldPeran() {
    const role = document.getElementById('akunRole').value;
    const isEdit = Boolean(state.editingUser);

    setFieldTrioVisible('NomorInduk', role !== 'superadmin');
    const labelInduk = document.getElementById('labelNomorInduk');
    if (labelInduk) labelInduk.textContent = (role === 'mahasiswa' ? 'NIM *' : 'NIP *');

    setFieldTrioVisible('Prodi', role === 'mahasiswa');
    setFieldTrioVisible('Bidang', role === 'dosen');
    setFieldTrioVisible('Jabatan', role === 'sekjur');
    setFieldTrioVisible('Spesialisasi', role === 'teknisi');
    setFieldTrioVisible('StatusTeknisi', role === 'teknisi');

    const gantiPeran = isEdit && state.editingUser.role !== role;
    document.getElementById('roleChangeWarning').classList.toggle('hidden', !gantiPeran);

    const perluPasswordAdmin = (!isEdit && role === 'superadmin') || gantiPeran;
    document.getElementById('groupFormPasswordAdmin').classList.toggle('hidden', !perluPasswordAdmin);
  }

  function bukaModalTambah() {
    state.editingUser = null;
    document.getElementById('formAkun').reset();
    document.getElementById('akunIdInput').value = '';
    document.getElementById('formAkunError').classList.add('hidden');
    document.getElementById('formAkunTitle').textContent = 'Tambah Akun Baru';
    document.getElementById('formAkunSubtitle').textContent = 'Akun buatan admin otomatis aktif dan terverifikasi email';

    document.getElementById('groupPasswordBuat').classList.remove('hidden');
    document.getElementById('groupVerifEdit').classList.add('hidden');
    document.getElementById('akunAutoPassword').checked = true;
    document.getElementById('wrapManualPassword').classList.add('hidden');
    document.getElementById('akunRole').value = 'mahasiswa';
    document.getElementById('akunRole').disabled = false;

    sesuaikanFieldPeran();
    bukaModal('modalFormAkun');
  }

  function bukaModalEdit(u) {
    state.editingUser = u;
    document.getElementById('formAkun').reset();
    document.getElementById('akunIdInput').value = u.id_user;
    document.getElementById('formAkunError').classList.add('hidden');
    document.getElementById('formAkunTitle').textContent = 'Ubah Data Akun';
    document.getElementById('formAkunSubtitle').textContent = 'ID Akun #' + u.id_user;

    document.getElementById('akunNama').value = u.nama || '';
    document.getElementById('akunEmail').value = u.email || '';
    document.getElementById('akunRole').value = u.role || 'mahasiswa';
    document.getElementById('akunRole').disabled = Number(u.id_user) === Number(sesi.id_user);
    document.getElementById('akunNomorInduk').value = u.nomor_induk || '';
    document.getElementById('akunProdi').value = u.prodi || '';
    document.getElementById('akunBidang').value = u.bidang_keahlian || '';
    document.getElementById('akunJabatan').value = u.jabatan || '';
    document.getElementById('akunSpesialisasi').value = u.spesialisasi || 'Umum';
    document.getElementById('akunStatusTeknisi').value = u.status_teknisi || 'Aktif';
    document.getElementById('akunEmailTerverifikasi').checked = Boolean(u.email_terverifikasi);

    document.getElementById('groupPasswordBuat').classList.add('hidden');
    document.getElementById('groupVerifEdit').classList.remove('hidden');

    sesuaikanFieldPeran();
    bukaModal('modalFormAkun');
  }

  function tampilkanErrorFormAkun(pesan) {
    const errBox = document.getElementById('formAkunError');
    if (errBox) {
      errBox.textContent = pesan;
      errBox.classList.remove('hidden');
    }
    A.showToast(pesan, 'error');
  }

  async function submitFormAkun(e) {
    e.preventDefault();
    document.getElementById('formAkunError').classList.add('hidden');

    const idUser = Number(document.getElementById('akunIdInput').value || 0);
    const isEdit = idUser > 0;
    const role = document.getElementById('akunRole').value;
    const nama = document.getElementById('akunNama').value.trim();
    const email = document.getElementById('akunEmail').value.trim();
    const nomorInduk = document.getElementById('akunNomorInduk').value.trim();

    if (!nama || !email) {
      return tampilkanErrorFormAkun('Nama dan email wajib diisi.');
    }
    if (role !== 'superadmin' && !nomorInduk) {
      return tampilkanErrorFormAkun((role === 'mahasiswa' ? 'NIM' : 'NIP') + ' wajib diisi.');
    }

    const payload = {
      nama: nama,
      email: email,
      role: role,
      nomor_induk: nomorInduk,
      prodi: document.getElementById('akunProdi').value.trim(),
      bidang_keahlian: document.getElementById('akunBidang').value.trim(),
      jabatan: document.getElementById('akunJabatan').value.trim(),
      spesialisasi: document.getElementById('akunSpesialisasi').value,
      status_teknisi: document.getElementById('akunStatusTeknisi').value,
    };

    if (isEdit) {
      payload.id_user = idUser;
      payload.email_terverifikasi = document.getElementById('akunEmailTerverifikasi').checked;
    } else {
      const autoPw = document.getElementById('akunAutoPassword').checked;
      payload.auto_password = autoPw;
      if (!autoPw) {
        const pw = document.getElementById('akunPasswordManual').value;
        if (pw.length < 8) {
          return tampilkanErrorFormAkun('Password awal minimal 8 karakter.');
        }
        payload.password = pw;
      }
    }

    const pwAdminGroup = document.getElementById('groupFormPasswordAdmin');
    if (pwAdminGroup && !pwAdminGroup.classList.contains('hidden')) {
      const pwAdmin = document.getElementById('formPasswordAdmin').value;
      if (!pwAdmin) {
        return tampilkanErrorFormAkun('Password Super Admin wajib diisi untuk tindakan ini.');
      }
      payload.password_admin = pwAdmin;
    }

    const btn = document.getElementById('btnSimpanAkun');
    if (btn) btn.disabled = true;
    try {
      const hasil = isEdit
        ? await API.put('superadmin/user_save.php', payload)
        : await API.post('superadmin/user_save.php', payload);

      tutupModal('modalFormAkun');
      A.showToast(isEdit ? 'Data akun berhasil diperbarui.' : 'Akun baru berhasil dibuat.', 'success');

      if (!isEdit && hasil && hasil.password_sementara) {
        tampilkanModalPasswordSementara(hasil, 'Akun baru berhasil dibuat');
      }
      await muatDaftarAkun();
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      tampilkanErrorFormAkun((err && err.message) || 'Gagal menyimpan akun.');
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  /* ==================== TOGGLE AKTIF / NONAKTIF ==================== */
  async function toggleAktifAkun(u) {
    const targetAktif = !u.aktif;
    const aksiLabel = targetAktif ? 'mengaktifkan' : 'menonaktifkan';
    if (!confirm('Yakin ingin ' + aksiLabel + ' akun "' + u.nama + '" (' + u.email + ')?')) return;

    try {
      await API.post('superadmin/user_toggle.php', { id_user: u.id_user, aktif: targetAktif });
      A.showToast(targetAktif ? 'Akun berhasil diaktifkan.' : 'Akun berhasil dinonaktifkan.', 'success');
      await muatDaftarAkun();
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      A.showToast((err && err.message) || 'Gagal mengubah status akun.', 'error');
    }
  }

  /* ==================== KONFIRMASI RESET PASSWORD / HAPUS ==================== */
  function bukaKonfirmasiReset(u) {
    state.konfirmAksi = 'reset';
    state.konfirmTarget = u;

    document.getElementById('konfirmTitle').textContent = 'Reset Password Akun';
    document.getElementById('konfirmSubtitle').textContent = 'Tetapkan password baru untuk akun ini';
    buatGridInfo(document.getElementById('konfirmTargetInfo'), [
      ['Nama', u.nama],
      ['Email', u.email],
      ['Peran', ROLE_LABEL[u.role] || u.role],
    ]);

    const pesan = document.getElementById('konfirmPesanBox');
    pesan.className = 'sa-warning-box';
    pesan.textContent = 'Password lama tidak akan berlaku lagi setelah direset.';

    document.getElementById('groupResetPasswordMode').classList.remove('hidden');
    document.getElementById('resetAutoPassword').checked = true;
    document.getElementById('wrapResetManual').classList.add('hidden');
    document.getElementById('resetPasswordManual').value = '';

    document.getElementById('konfirmErrorBox').classList.add('hidden');
    document.getElementById('btnAlternatifNonaktif').classList.add('hidden');
    document.getElementById('btnKonfirmSubmit').className = 'btn btn-purple';
    document.getElementById('btnKonfirmSubmitLabel').textContent = 'Reset Password';
    document.getElementById('konfirmPasswordAdmin').value = '';
    bukaModal('modalKonfirmasiAdmin');
  }

  function bukaKonfirmasiHapus(u) {
    state.konfirmAksi = 'delete';
    state.konfirmTarget = u;

    document.getElementById('konfirmTitle').textContent = 'Hapus Akun Permanen';
    document.getElementById('konfirmSubtitle').textContent = 'Hanya berhasil jika akun tidak memiliki data terkait';
    buatGridInfo(document.getElementById('konfirmTargetInfo'), [
      ['Nama', u.nama],
      ['Email', u.email],
      ['Peran', ROLE_LABEL[u.role] || u.role],
    ]);

    const pesan = document.getElementById('konfirmPesanBox');
    pesan.className = 'sa-danger-box';
    pesan.textContent = 'Penghapusan bersifat permanen. Jika akun memiliki laporan, tugas, atau riwayat, sistem akan menolak dan menyarankan Nonaktifkan.';

    document.getElementById('groupResetPasswordMode').classList.add('hidden');
    document.getElementById('konfirmErrorBox').classList.add('hidden');
    document.getElementById('btnAlternatifNonaktif').classList.add('hidden');
    document.getElementById('btnKonfirmSubmit').className = 'btn btn-danger';
    document.getElementById('btnKonfirmSubmitLabel').textContent = 'Hapus Akun';
    document.getElementById('konfirmPasswordAdmin').value = '';
    bukaModal('modalKonfirmasiAdmin');
  }

  async function submitKonfirmasiAdmin(e) {
    e.preventDefault();
    const u = state.konfirmTarget;
    const pwAdmin = document.getElementById('konfirmPasswordAdmin').value;
    const errBox = document.getElementById('konfirmErrorBox');
    errBox.classList.add('hidden');

    if (!u || !pwAdmin) {
      errBox.textContent = 'Password Super Admin wajib diisi.';
      errBox.classList.remove('hidden');
      return;
    }

    const btn = document.getElementById('btnKonfirmSubmit');
    if (btn) btn.disabled = true;

    try {
      if (state.konfirmAksi === 'reset') {
        const autoPw = document.getElementById('resetAutoPassword').checked;
        const body = { id_user: u.id_user, password_admin: pwAdmin, auto_password: autoPw };
        if (!autoPw) {
          const pwBaru = document.getElementById('resetPasswordManual').value;
          if (pwBaru.length < 8) {
            errBox.textContent = 'Password baru minimal 8 karakter.';
            errBox.classList.remove('hidden');
            return;
          }
          body.password_baru = pwBaru;
        }
        const res = await API.post('superadmin/user_reset_password.php', body);
        tutupModal('modalKonfirmasiAdmin');
        A.showToast('Password akun berhasil direset.', 'success');
        if (res && res.password_sementara) {
          tampilkanModalPasswordSementara(res, 'Password berhasil direset');
        }
      } else if (state.konfirmAksi === 'delete') {
        await API.post('superadmin/user_delete.php', {
          id_user: u.id_user,
          password_admin: pwAdmin,
        });
        tutupModal('modalKonfirmasiAdmin');
        A.showToast('Akun "' + u.nama + '" berhasil dihapus.', 'info');
        await muatDaftarAkun();
      }
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      errBox.textContent = (err && err.message) || 'Tindakan gagal diproses.';
      errBox.classList.remove('hidden');
      if (state.konfirmAksi === 'delete' && err && err.status === 409 && u.aktif && Number(u.id_user) !== Number(sesi.id_user)) {
        document.getElementById('btnAlternatifNonaktif').classList.remove('hidden');
      }
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  /* ==================== MODAL PASSWORD SEMENTARA ==================== */
  function tampilkanModalPasswordSementara(data, subtitle) {
    document.getElementById('tempPwSubtitle').textContent = subtitle || 'Tidak akan ditampilkan lagi';
    buatGridInfo(document.getElementById('tempPwInfo'), [
      ['Nama', data.nama],
      ['Email', data.email],
      ['Peran', ROLE_LABEL[data.role] || data.role],
    ]);
    document.getElementById('tempPwValue').textContent = data.password_sementara || '-';
    bukaModal('modalPasswordSementara');
  }

  async function salinPasswordSementara() {
    const teks = document.getElementById('tempPwValue').textContent || '';
    if (!teks || teks === '-') return;
    try {
      if (navigator.clipboard && navigator.clipboard.writeText) {
        await navigator.clipboard.writeText(teks);
      } else {
        const tmp = document.createElement('textarea');
        tmp.value = teks;
        tmp.style.position = 'fixed';
        tmp.style.opacity = '0';
        document.body.appendChild(tmp);
        tmp.select();
        document.execCommand('copy');
        tmp.remove();
      }
      A.showToast('Password sementara disalin ke clipboard.', 'success');
    } catch (e) {
      A.showToast('Gagal menyalin otomatis. Salin secara manual.', 'info');
    }
  }

  /* ==================== INISIALISASI EVENT ==================== */
  function initEvents() {
    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
      btn.addEventListener('click', () => tutupModal(btn.getAttribute('data-close-modal')));
    });

    document.querySelectorAll('.modal-overlay').forEach((overlay) => {
      overlay.addEventListener('click', (e) => {
        if (e.target === overlay) overlay.classList.add('hidden');
      });
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay:not(.hidden)').forEach((m) => m.classList.add('hidden'));
      }
    });

    const searchInput = document.getElementById('akunSearchInput');
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
          state.q = searchInput.value.trim();
          state.page = 1;
          muatDaftarAkun();
        }, 250);
      });
    }

    document.querySelectorAll('#filterRolePills .filter-pill').forEach((pill) => {
      pill.addEventListener('click', () => {
        document.querySelectorAll('#filterRolePills .filter-pill').forEach((p) => p.classList.remove('active'));
        pill.classList.add('active');
        state.role = pill.getAttribute('data-role') || '';
        state.page = 1;
        muatDaftarAkun();
      });
    });

    document.querySelectorAll('#filterStatusPills .filter-pill').forEach((pill) => {
      pill.addEventListener('click', () => {
        document.querySelectorAll('#filterStatusPills .filter-pill').forEach((p) => p.classList.remove('active'));
        pill.classList.add('active');
        state.aktif = pill.getAttribute('data-aktif') || 'semua';
        state.page = 1;
        muatDaftarAkun();
      });
    });

    document.getElementById('btnPrevPage').addEventListener('click', () => {
      if (state.page > 1) {
        state.page -= 1;
        muatDaftarAkun();
      }
    });
    document.getElementById('btnNextPage').addEventListener('click', () => {
      if (state.page < state.totalPages) {
        state.page += 1;
        muatDaftarAkun();
      }
    });

    document.getElementById('btnRetryAkun').addEventListener('click', muatDaftarAkun);
    document.getElementById('btnTambahAkun').addEventListener('click', bukaModalTambah);
    document.getElementById('akunRole').addEventListener('change', sesuaikanFieldPeran);
    document.getElementById('akunAutoPassword').addEventListener('change', (e) => {
      document.getElementById('wrapManualPassword').classList.toggle('hidden', e.target.checked);
    });
    document.getElementById('resetAutoPassword').addEventListener('change', (e) => {
      document.getElementById('wrapResetManual').classList.toggle('hidden', e.target.checked);
    });
    document.getElementById('formAkun').addEventListener('submit', submitFormAkun);
    document.getElementById('formKonfirmasiAdmin').addEventListener('submit', submitKonfirmasiAdmin);

    document.getElementById('btnAlternatifNonaktif').addEventListener('click', async () => {
      const target = state.konfirmTarget;
      if (!target) return;
      tutupModal('modalKonfirmasiAdmin');
      await toggleAktifAkun(target);
    });

    document.getElementById('btnSalinPassword').addEventListener('click', salinPasswordSementara);
  }

  document.addEventListener('DOMContentLoaded', () => {
    initEvents();
    muatDaftarAkun();
  });
})();
