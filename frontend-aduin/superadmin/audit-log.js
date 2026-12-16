/**
 * superadmin/audit-log.js - Halaman Audit Log Super Admin (Fase 4: hanya baca).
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
    aksi: '',
    objek: '',
    idAdmin: '',
    tanggalDari: '',
    tanggalSampai: '',
    page: 1,
    limit: 20,
    total: 0,
    totalPages: 1,
    opsiSudahDiisi: false,
  };

  let searchTimer = null;

  const AKSI_LABEL = {
    buat_akun: 'Tambah Akun',
    ubah_akun: 'Ubah Akun',
    hapus_akun: 'Hapus Akun',
    aktifkan_akun: 'Aktifkan Akun',
    nonaktifkan_akun: 'Nonaktifkan Akun',
    reset_password: 'Reset Password',
    buat_master: 'Tambah Master',
    ubah_master: 'Ubah Master',
    hapus_master: 'Hapus Master',
    buat_data: 'Tambah Data',
    ubah_data: 'Ubah Data',
    hapus_data: 'Hapus Data',
  };

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
  }

  function badgeClassAksi(aksi) {
    const a = String(aksi || '').toLowerCase();
    if (/^(buat|tambah)/.test(a)) return 'status-pill-success';
    if (/^(ubah|edit)/.test(a)) return 'status-pill-info';
    if (/^hapus/.test(a)) return 'status-pill-danger';
    return 'status-pill-neutral';
  }

  function formatLabelAksi(aksi) {
    if (!aksi) return '–';
    if (AKSI_LABEL[aksi]) return AKSI_LABEL[aksi];
    return String(aksi).replace(/_/g, ' ');
  }

  function formatWaktuWIB(isoStr) {
    if (!isoStr) return '–';
    const d = A.parseTanggal ? A.parseTanggal(isoStr) : new Date(isoStr);
    if (!d || isNaN(d.getTime())) return String(isoStr);
    const tgl = d.toLocaleDateString('id-ID', {
      timeZone: 'Asia/Jakarta',
      day: '2-digit',
      month: 'short',
      year: 'numeric',
    });
    const jam = d.toLocaleTimeString('id-ID', {
      timeZone: 'Asia/Jakarta',
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
    }).replace('.', ':');
    return tgl + ' · ' + jam + ' WIB';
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
    const tbody = document.getElementById('tabelAuditBody');
    if (!tbody) return;
    const tr = document.createElement('tr');
    tr.className = 'sa-empty-row';
    const td = el('td', 'text-center', pesan);
    td.colSpan = 5;
    td.style.padding = '32px';
    td.style.color = isError ? 'var(--red)' : 'var(--muted)';
    tr.appendChild(td);
    tbody.replaceChildren(tr);
  }

  function isiOpsiFilter(opsi) {
    if (!opsi) return;

    const pillsWrap = document.getElementById('filterAksiPills');
    if (pillsWrap) {
      const daftarAksi = Array.isArray(opsi.aksi) ? opsi.aksi : [];
      pillsWrap.replaceChildren();

      const btnSemua = el('button', 'filter-pill' + (state.aksi === '' ? ' active' : ''), 'Semua');
      btnSemua.type = 'button';
      btnSemua.setAttribute('data-aksi', '');
      pillsWrap.appendChild(btnSemua);

      daftarAksi.forEach((a) => {
        const btn = el('button', 'filter-pill' + (state.aksi === a ? ' active' : ''), formatLabelAksi(a));
        btn.type = 'button';
        btn.setAttribute('data-aksi', a);
        pillsWrap.appendChild(btn);
      });
    }

    const selObjek = document.getElementById('filterObjek');
    if (selObjek) {
      const prev = state.objek;
      const first = el('option', null, 'Semua objek');
      first.value = '';
      selObjek.replaceChildren(first);
      (Array.isArray(opsi.objek) ? opsi.objek : []).forEach((o) => {
        const opt = el('option', null, o);
        opt.value = o;
        selObjek.appendChild(opt);
      });
      selObjek.value = prev;
    }

    const selAdmin = document.getElementById('filterAdmin');
    if (selAdmin) {
      const prev = state.idAdmin;
      const first = el('option', null, 'Semua admin');
      first.value = '';
      selAdmin.replaceChildren(first);
      (Array.isArray(opsi.admin) ? opsi.admin : []).forEach((adm) => {
        const opt = el('option', null, adm.nama + ' (#' + adm.id_admin + ')');
        opt.value = String(adm.id_admin);
        selAdmin.appendChild(opt);
      });
      selAdmin.value = prev;
    }

    state.opsiSudahDiisi = true;
  }

  function bukaModalDetail(item) {
    const sub = document.getElementById('detailAuditSubtitle');
    const body = document.getElementById('detailAuditBody');
    if (sub) sub.textContent = 'Log #' + item.id_log;

    const objekTeks = (item.objek || '–') + (item.id_objek ? ' #' + item.id_objek : '');
    const rows = [
      ['WAKTU & PELAKU', null, true],
      ['Waktu (WIB)', formatWaktuWIB(item.dibuat_at)],
      ['Timestamp ISO', item.dibuat_at || '–'],
      ['Admin', (item.nama_admin || 'Admin') + (item.id_admin ? ' (ID #' + item.id_admin + ')' : '')],
      ['Email Admin', item.email_admin || '–'],
      ['TINDAKAN', null, true],
      ['Aksi', formatLabelAksi(item.aksi) + ' (' + (item.aksi || '-') + ')'],
      ['Objek', objekTeks],
      ['Ringkasan', item.ringkasan || '–'],
    ];

    const grid = el('div', 'sa-info-grid');
    buatGridInfo(grid, rows);
    body.replaceChildren(grid);
    bukaModal('modalDetailAudit');
  }

  function renderTabel() {
    const tbody = document.getElementById('tabelAuditBody');
    if (!tbody) return;
    tbody.replaceChildren();

    if (!state.items.length) {
      const adaFilter = state.q || state.aksi || state.objek || state.idAdmin || state.tanggalDari || state.tanggalSampai;
      renderPesanTabel(
        adaFilter
          ? 'Tidak ada catatan audit yang cocok dengan filter.'
          : 'Belum ada aktivitas yang tercatat di audit log.',
        false
      );
      return;
    }

    state.items.forEach((item) => {
      const tr = document.createElement('tr');
      tr.className = 'sa-clickable-row';
      tr.tabIndex = 0;
      tr.setAttribute('aria-label', 'Buka detail log #' + item.id_log);
      tr.addEventListener('click', () => bukaModalDetail(item));
      tr.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          bukaModalDetail(item);
        }
      });

      const tdWaktu = el('td', 'cell-meta', formatWaktuWIB(item.dibuat_at));
      tdWaktu.setAttribute('data-label', 'Waktu');

      const tdAdmin = el('td', 'cell-name', item.nama_admin || 'Admin');
      tdAdmin.setAttribute('data-label', 'Admin');

      const tdAksi = document.createElement('td');
      tdAksi.setAttribute('data-label', 'Aksi');
      tdAksi.appendChild(
        el('span', 'status-pill ' + badgeClassAksi(item.aksi), formatLabelAksi(item.aksi))
      );

      const objekTeks = (item.objek || '–') + (item.id_objek ? ' #' + item.id_objek : '');
      const tdObjek = el('td', null, objekTeks);
      tdObjek.setAttribute('data-label', 'Objek');

      const tdRingkas = el('td', 'sa-cell-summary', item.ringkasan || '–');
      tdRingkas.setAttribute('data-label', 'Ringkasan');

      tr.append(tdWaktu, tdAdmin, tdAksi, tdObjek, tdRingkas);
      tbody.appendChild(tr);
    });
  }

  function renderPagination() {
    const info = document.getElementById('auditPaginationInfo');
    const prev = document.getElementById('btnPrevAudit');
    const next = document.getElementById('btnNextAudit');
    if (info) info.textContent = 'Halaman ' + state.page + ' dari ' + state.totalPages + ' (' + state.total + ' entri)';
    if (prev) prev.disabled = state.page <= 1;
    if (next) next.disabled = state.page >= state.totalPages;
  }

  async function muatAuditLog() {
    if (!sesi.token) {
      A.clearSession();
      window.location.replace(A.ROOT + 'login.html');
      return;
    }

    if (state.tanggalDari && state.tanggalSampai && state.tanggalDari > state.tanggalSampai) {
      A.showToast('Tanggal dari tidak boleh melewati tanggal sampai.', 'error');
      return;
    }

    const infoEl = document.getElementById('auditResultInfo');
    const errBox = document.getElementById('auditErrorBox');
    const btnRefresh = document.getElementById('btnRefreshAudit');
    const btnRetry = document.getElementById('btnRetryAudit');

    if (errBox) errBox.classList.add('hidden');
    if (btnRefresh) btnRefresh.disabled = true;
    if (btnRetry) btnRetry.disabled = true;
    if (infoEl) infoEl.textContent = 'Memuat audit log...';
    renderPesanTabel('Memuat audit log...', false);

    try {
      const res = await API.get('superadmin/audit_list.php', {
        q: state.q,
        aksi: state.aksi,
        objek: state.objek,
        id_admin: state.idAdmin,
        tanggal_dari: state.tanggalDari,
        tanggal_sampai: state.tanggalSampai,
        page: state.page,
        limit: state.limit,
      });

      state.items = (res && Array.isArray(res.items)) ? res.items : [];
      const meta = (res && res.meta) || {};
      state.total = Number(res && res.total !== undefined ? res.total : (meta.total || 0));
      state.page = Number(meta.page || 1);
      state.totalPages = Number(meta.total_pages || 1);

      if (res && res.opsi_filter) {
        isiOpsiFilter(res.opsi_filter);
      }

      renderTabel();
      renderPagination();

      if (infoEl) {
        infoEl.textContent = 'Menampilkan ' + state.items.length + ' dari ' + state.total + ' catatan audit.';
      }
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      const pesan = (err && err.message) || 'Gagal memuat audit log.';
      if (infoEl) infoEl.textContent = pesan;
      const errMsg = document.getElementById('auditErrorMsg');
      if (errMsg) errMsg.textContent = pesan;
      if (errBox) errBox.classList.remove('hidden');
      renderPesanTabel(pesan, true);
      A.showToast(pesan, 'error');
    } finally {
      if (btnRefresh) btnRefresh.disabled = false;
      if (btnRetry) btnRetry.disabled = false;
    }
  }

  function resetFilter() {
    state.q = '';
    state.aksi = '';
    state.objek = '';
    state.idAdmin = '';
    state.tanggalDari = '';
    state.tanggalSampai = '';
    state.page = 1;

    document.getElementById('auditSearchInput').value = '';
    document.getElementById('filterObjek').value = '';
    document.getElementById('filterAdmin').value = '';
    document.getElementById('filterTanggalDari').value = '';
    document.getElementById('filterTanggalSampai').value = '';
    document.querySelectorAll('#filterAksiPills .filter-pill').forEach((p) => {
      p.classList.toggle('active', (p.getAttribute('data-aksi') || '') === '');
    });

    muatAuditLog();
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

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay:not(.hidden)').forEach((m) => m.classList.add('hidden'));
      }
    });

    const searchInput = document.getElementById('auditSearchInput');
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
          state.q = searchInput.value.trim();
          state.page = 1;
          muatAuditLog();
        }, 250);
      });
    }

    const pillsWrap = document.getElementById('filterAksiPills');
    if (pillsWrap) {
      pillsWrap.addEventListener('click', (e) => {
        const pill = e.target.closest('.filter-pill');
        if (!pill) return;
        pillsWrap.querySelectorAll('.filter-pill').forEach((p) => p.classList.remove('active'));
        pill.classList.add('active');
        state.aksi = pill.getAttribute('data-aksi') || '';
        state.page = 1;
        muatAuditLog();
      });
    }

    document.getElementById('filterObjek').addEventListener('change', (e) => {
      state.objek = e.target.value;
      state.page = 1;
      muatAuditLog();
    });

    document.getElementById('filterAdmin').addEventListener('change', (e) => {
      state.idAdmin = e.target.value;
      state.page = 1;
      muatAuditLog();
    });

    document.getElementById('filterTanggalDari').addEventListener('change', (e) => {
      state.tanggalDari = e.target.value;
      state.page = 1;
      muatAuditLog();
    });

    document.getElementById('filterTanggalSampai').addEventListener('change', (e) => {
      state.tanggalSampai = e.target.value;
      state.page = 1;
      muatAuditLog();
    });

    document.getElementById('btnPrevAudit').addEventListener('click', () => {
      if (state.page > 1) {
        state.page -= 1;
        muatAuditLog();
      }
    });
    document.getElementById('btnNextAudit').addEventListener('click', () => {
      if (state.page < state.totalPages) {
        state.page += 1;
        muatAuditLog();
      }
    });

    document.getElementById('btnResetAuditFilter').addEventListener('click', resetFilter);
    document.getElementById('btnRefreshAudit').addEventListener('click', muatAuditLog);
    document.getElementById('btnRetryAudit').addEventListener('click', muatAuditLog);
  }

  document.addEventListener('DOMContentLoaded', () => {
    initEvents();
    muatAuditLog();
  });
})();
