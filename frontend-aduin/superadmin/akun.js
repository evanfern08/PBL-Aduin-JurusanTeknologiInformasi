/**
 * superadmin/akun.js - Halaman Daftar Akun Super Admin (Fase 2A: baca saja).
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
    const btnRefresh = document.getElementById('btnRefreshAkun');
    const btnRetry = document.getElementById('btnRetryAkun');

    if (errBox) errBox.classList.add('hidden');
    if (btnRefresh) btnRefresh.disabled = true;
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
      if (btnRefresh) btnRefresh.disabled = false;
      if (btnRetry) btnRetry.disabled = false;
    }
  }

  function buatTombolDetail(onClick) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn-icon btn-icon-info';
    btn.title = 'Lihat Detail Akun';
    btn.setAttribute('aria-label', 'Lihat Detail Akun');
    btn.addEventListener('click', onClick);
    const i = document.createElement('i');
    i.className = 'fa-regular fa-eye';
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

    state.items.forEach((u, idx) => {
      const tr = document.createElement('tr');
      const isSelf = Number(u.id_user) === Number(sesi.id_user);

      const tdNo = el('td', 'text-center', offset + idx + 1);
      tdNo.style.color = 'var(--muted)';
      tdNo.style.fontWeight = '700';

      const tdUser = document.createElement('td');
      const namaEl = el('div', 'cell-name', u.nama + (isSelf ? ' (Anda)' : ''));
      const emailEl = el('div', 'cell-meta', u.email);
      tdUser.append(namaEl, emailEl);

      const tdId = el('td', null, u.nomor_induk || '–');

      const tdRole = document.createElement('td');
      const roleClass = u.role === 'superadmin'
        ? 'status-pill-purple'
        : u.role === 'sekjur'
          ? 'status-pill-warning'
          : u.role === 'teknisi'
            ? 'status-pill-success'
            : 'status-pill-info';
      tdRole.appendChild(el('span', 'status-pill ' + roleClass, ROLE_LABEL[u.role] || u.role));

      const tdStatus = document.createElement('td');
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
      const group = el('div', 'action-group');
      group.style.justifyContent = 'flex-end';
      group.appendChild(buatTombolDetail(() => bukaModalDetail(u)));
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

  function initEvents() {
    document.querySelectorAll('[data-close-modal]').forEach((btn) => {
      btn.addEventListener('click', () => tutupModal(btn.getAttribute('data-close-modal')));
    });

    document.querySelectorAll('.modal-overlay').forEach((overlay) => {
      overlay.addEventListener('click', (e) => {
        if (e.target === overlay) overlay.classList.add('hidden');
      });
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

    document.getElementById('btnRefreshAkun').addEventListener('click', muatDaftarAkun);
    document.getElementById('btnRetryAkun').addEventListener('click', muatDaftarAkun);
  }

  document.addEventListener('DOMContentLoaded', () => {
    initEvents();
    muatDaftarAkun();
  });
})();
