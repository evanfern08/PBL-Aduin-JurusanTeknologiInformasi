/**
 * superadmin/data-explorer.js - Halaman Data Explorer Super Admin (Fase 5A: hanya baca).
 */
(function () {
  'use strict';

  const A = window.ADUIN;
  if (!A) return;

  const sesi = A.getSession();
  if (!sesi || sesi.peran !== 'Super Admin') return;

  const API = A.API;

  const state = {
    tables: [],
    activeTable: null,
    columns: [],
    rows: [],
    q: '',
    urut: '',
    arah: 'desc',
    page: 1,
    limit: 20,
    total: 0,
    totalPages: 1,
    deletingId: null,
  };

  let searchTimer = null;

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
      container.appendChild(el('span', 'sa-info-value', val));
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

  function formatNilaiSel(col, val, detailMode) {
    if (val === null || val === undefined || val === '') return '–';
    if (col.type === 'bool') return val ? 'Ya' : 'Tidak';
    if (col.type === 'timestamp') {
      return detailMode ? (formatWaktuWIB(val) + ' (' + val + ')') : formatWaktuWIB(val);
    }
    return String(val);
  }

  function renderPesanTabel(pesan, isError) {
    const tbody = document.getElementById('tabelExplorerBody');
    if (!tbody) return;
    const colCount = Math.max(1, state.columns.length || 4);
    const tr = document.createElement('tr');
    tr.className = 'sa-empty-row';
    const td = el('td', 'text-center', pesan);
    td.colSpan = colCount;
    td.style.padding = '32px';
    td.style.color = isError ? 'var(--red)' : 'var(--muted)';
    tr.appendChild(td);
    tbody.replaceChildren(tr);
  }

  function renderTablePills() {
    const wrap = document.getElementById('tablePills');
    if (!wrap) return;
    wrap.replaceChildren();

    if (!state.tables.length) {
      wrap.appendChild(el('span', 'text-muted', 'Tidak ada tabel tersedia.'));
      return;
    }

    state.tables.forEach((t) => {
      const btn = el('button', 'filter-pill' + (state.activeTable && state.activeTable.key === t.key ? ' active' : ''));
      btn.type = 'button';
      btn.setAttribute('data-tabel', t.key);
      btn.appendChild(document.createTextNode(t.label));
      btn.appendChild(el('span', 'sa-table-count-badge', String(t.jumlah_baris)));
      wrap.appendChild(btn);
    });
  }

  function siapkanKontrolTabel(tbl) {
    document.getElementById('explorerTitle').textContent = tbl.label + ' (' + tbl.key + ')';
    document.getElementById('explorerSubtitle').textContent =
      (tbl.deskripsi || '') + ' Primary key: ' + tbl.primary_key + '. Klik baris untuk melihat nilai penuh.';

    const searchableNames = (tbl.columns || []).filter((c) => c.searchable).map((c) => c.label);
    const searchInput = document.getElementById('explorerSearchInput');
    searchInput.disabled = searchableNames.length === 0;
    searchInput.placeholder = searchableNames.length
      ? 'Cari pada: ' + searchableNames.join(', ') + '...'
      : 'Tabel ini tidak memiliki kolom teks untuk pencarian';

    const sortSel = document.getElementById('explorerSortCol');
    sortSel.replaceChildren();
    (tbl.columns || []).filter((c) => c.sortable).forEach((c) => {
      const opt = el('option', null, c.label);
      opt.value = c.key;
      sortSel.appendChild(opt);
    });
    sortSel.disabled = sortSel.options.length === 0;
    sortSel.value = state.urut || tbl.default_sort;

    const dirSel = document.getElementById('explorerSortDir');
    dirSel.disabled = sortSel.disabled;
    dirSel.value = state.arah || tbl.default_dir || 'desc';

    document.getElementById('btnRefreshExplorer').disabled = false;
    document.getElementById('btnExportCsv').disabled = false;

    const perms = tbl.permissions || {};
    const btnTambah = document.getElementById('btnTambahRow');
    if (btnTambah) {
      btnTambah.classList.toggle('hidden', !perms.insert);
    }
  }

  function hasRowActions() {
    const perms = (state.activeTable && state.activeTable.permissions) || {};
    return Boolean(perms.update || perms.delete);
  }

  function renderHeadTabel() {
    const thead = document.getElementById('tabelExplorerHead');
    if (!thead) return;
    const tr = document.createElement('tr');
    state.columns.forEach((col) => {
      tr.appendChild(el('th', null, col.label));
    });
    if (hasRowActions()) {
      const thAksi = el('th', 'text-right', 'Aksi');
      thAksi.style.width = '110px';
      tr.appendChild(thAksi);
    }
    thead.replaceChildren(tr);
  }

  function renderRows() {
    const tbody = document.getElementById('tabelExplorerBody');
    if (!tbody) return;
    tbody.replaceChildren();

    if (!state.rows.length) {
      renderPesanTabel(
        state.q
          ? 'Tidak ada baris yang cocok dengan pencarian.'
          : 'Tabel ini belum memiliki data.',
        false
      );
      return;
    }

    const pk = state.activeTable ? state.activeTable.primary_key : '';

    state.rows.forEach((row) => {
      const tr = document.createElement('tr');
      tr.className = 'sa-clickable-row';
      tr.tabIndex = 0;
      const pkVal = pk ? row[pk] : '';
      tr.setAttribute('aria-label', 'Buka detail baris ' + pkVal);
      tr.addEventListener('click', () => bukaDetailBaris(pkVal));
      tr.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          bukaDetailBaris(pkVal);
        }
      });

      state.columns.forEach((col) => {
        const val = row[col.key];
        const td = document.createElement('td');
        td.setAttribute('data-label', col.label);

        if (col.type === 'bool' && val !== null && val !== undefined) {
          td.appendChild(
            el('span', 'status-pill ' + (val ? 'status-pill-success' : 'status-pill-danger'), val ? 'Ya' : 'Tidak')
          );
        } else {
          const text = formatNilaiSel(col, val, false);
          if (col.key === pk) {
            td.className = 'sa-cell-mono cell-name';
          } else if (col.type === 'timestamp') {
            td.className = 'cell-meta';
          } else if (col.type === 'text') {
            td.className = 'sa-cell-summary';
          }
          td.textContent = text;
        }
        tr.appendChild(td);
      });

      if (hasRowActions()) {
        const perms = (state.activeTable && state.activeTable.permissions) || {};
        const tdAksi = document.createElement('td');
        tdAksi.className = 'text-right';
        tdAksi.setAttribute('data-label', 'Aksi');
        const group = el('div', 'action-group');
        group.style.justifyContent = 'flex-end';

        if (perms.update) {
          const btnEdit = document.createElement('button');
          btnEdit.type = 'button';
          btnEdit.className = 'btn-icon btn-icon-info';
          btnEdit.title = 'Ubah Baris';
          btnEdit.setAttribute('aria-label', 'Ubah Baris');
          const iconEdit = el('i', 'fa-solid fa-pen');
          iconEdit.setAttribute('aria-hidden', 'true');
          btnEdit.appendChild(iconEdit);
          btnEdit.addEventListener('click', (e) => {
            e.stopPropagation();
            bukaModalEdit(pkVal);
          });
          group.appendChild(btnEdit);
        }

        if (perms.delete) {
          const btnDel = document.createElement('button');
          btnDel.type = 'button';
          btnDel.className = 'btn-icon btn-icon-danger';
          btnDel.title = 'Hapus Baris';
          btnDel.setAttribute('aria-label', 'Hapus Baris');
          const iconDel = el('i', 'fa-regular fa-trash-can');
          iconDel.setAttribute('aria-hidden', 'true');
          btnDel.appendChild(iconDel);
          btnDel.addEventListener('click', (e) => {
            e.stopPropagation();
            bukaModalHapus(row, pkVal);
          });
          group.appendChild(btnDel);
        }

        tdAksi.appendChild(group);
        tr.appendChild(tdAksi);
      }

      tbody.appendChild(tr);
    });
  }

  function renderPagination() {
    const info = document.getElementById('explorerPaginationInfo');
    const prev = document.getElementById('btnPrevExplorer');
    const next = document.getElementById('btnNextExplorer');
    if (info) info.textContent = 'Halaman ' + state.page + ' dari ' + state.totalPages + ' (' + state.total + ' baris)';
    if (prev) prev.disabled = state.page <= 1;
    if (next) next.disabled = state.page >= state.totalPages;
  }

  async function muatTabelDaftar() {
    const infoEl = document.getElementById('explorerResultInfo');
    const errBox = document.getElementById('explorerErrorBox');
    if (errBox) errBox.classList.add('hidden');
    if (infoEl) infoEl.textContent = 'Memuat daftar tabel...';

    try {
      const res = await API.get('superadmin/data_tables.php');
      state.tables = (res && Array.isArray(res.tables)) ? res.tables : [];
      if (!state.tables.length) {
        renderTablePills();
        if (infoEl) infoEl.textContent = 'Tidak ada tabel di registri.';
        renderPesanTabel('Tidak ada tabel yang tersedia.', false);
        return;
      }

      const target = state.activeTable
        ? state.tables.find((t) => t.key === state.activeTable.key)
        : state.tables[0];
      pilihTabel(target || state.tables[0], false);
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      const pesan = (err && err.message) || 'Gagal memuat daftar tabel.';
      if (infoEl) infoEl.textContent = pesan;
      document.getElementById('explorerErrorMsg').textContent = pesan;
      if (errBox) errBox.classList.remove('hidden');
      renderPesanTabel(pesan, true);
      A.showToast(pesan, 'error');
    }
  }

  function pilihTabel(tbl, resetSearch) {
    state.activeTable = tbl;
    state.columns = tbl.columns || [];
    state.urut = tbl.default_sort;
    state.arah = tbl.default_dir || 'desc';
    state.page = 1;
    if (resetSearch !== false) {
      state.q = '';
      document.getElementById('explorerSearchInput').value = '';
    }

    renderTablePills();
    siapkanKontrolTabel(tbl);
    renderHeadTabel();
    muatDataBaris();
  }

  async function muatDataBaris() {
    if (!state.activeTable) return;
    if (!sesi.token) {
      A.clearSession();
      window.location.replace(A.ROOT + 'login.html');
      return;
    }

    const infoEl = document.getElementById('explorerResultInfo');
    const errBox = document.getElementById('explorerErrorBox');
    const btnRefresh = document.getElementById('btnRefreshExplorer');
    const btnRetry = document.getElementById('btnRetryExplorer');

    if (errBox) errBox.classList.add('hidden');
    if (btnRefresh) btnRefresh.disabled = true;
    if (btnRetry) btnRetry.disabled = true;
    if (infoEl) infoEl.textContent = 'Memuat data tabel ' + state.activeTable.key + '...';
    renderPesanTabel('Memuat data...', false);

    try {
      const res = await API.get('superadmin/data_list.php', {
        tabel: state.activeTable.key,
        q: state.q,
        urut: state.urut,
        arah: state.arah,
        page: state.page,
        limit: state.limit,
      });

      state.columns = (res && Array.isArray(res.columns)) ? res.columns : state.columns;
      state.rows = (res && Array.isArray(res.rows)) ? res.rows : [];
      const meta = (res && res.meta) || {};
      state.total = Number(res && res.total !== undefined ? res.total : (meta.total || 0));
      state.page = Number(meta.page || 1);
      state.totalPages = Number(meta.total_pages || 1);

      renderHeadTabel();
      renderRows();
      renderPagination();

      if (infoEl) {
        infoEl.textContent = 'Tabel ' + state.activeTable.key + ': menampilkan '
          + state.rows.length + ' dari ' + state.total + ' baris.';
      }
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      const pesan = (err && err.message) || 'Gagal memuat isi tabel.';
      if (infoEl) infoEl.textContent = pesan;
      document.getElementById('explorerErrorMsg').textContent = pesan;
      if (errBox) errBox.classList.remove('hidden');
      renderPesanTabel(pesan, true);
      A.showToast(pesan, 'error');
    } finally {
      if (btnRefresh) btnRefresh.disabled = false;
      if (btnRetry) btnRetry.disabled = false;
    }
  }

  async function bukaDetailBaris(idVal) {
    if (!state.activeTable || idVal === undefined || idVal === null || idVal === '') return;

    const sub = document.getElementById('detailRowSubtitle');
    const body = document.getElementById('detailRowBody');
    document.getElementById('detailRowTitle').textContent = 'Detail ' + state.activeTable.label;
    if (sub) sub.textContent = state.activeTable.primary_key + ' = ' + idVal;
    body.replaceChildren(el('p', 'text-muted', 'Memuat detail lengkap...'));
    bukaModal('modalDetailRow');

    try {
      const res = await API.get('superadmin/data_detail.php', {
        tabel: state.activeTable.key,
        id: idVal,
      });
      const cols = (res && Array.isArray(res.columns)) ? res.columns : state.columns;
      const row = (res && res.row) || {};
      const rows = [['NILAI KOLOM LENGKAP', null, true]];
      cols.forEach((col) => {
        rows.push([col.label, formatNilaiSel(col, row[col.key], true)]);
      });
      const grid = el('div', 'sa-info-grid');
      buatGridInfo(grid, rows);
      body.replaceChildren(grid);
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      const errNode = el('div', 'sa-danger-box', (err && err.message) || 'Gagal memuat detail baris.');
      body.replaceChildren(errNode);
    }
  }

  async function eksporCsv() {
    if (!state.activeTable || !sesi.token) return;
    const btn = document.getElementById('btnExportCsv');
    if (btn) btn.disabled = true;

    try {
      const params = new URLSearchParams({
        tabel: state.activeTable.key,
        q: state.q || '',
        urut: state.urut || '',
        arah: state.arah || 'desc',
      });
      const url = API.base + '/superadmin/data_export.php?' + params.toString();
      const res = await fetch(url, {
        method: 'GET',
        headers: { Authorization: 'Bearer ' + sesi.token },
        credentials: 'same-origin',
      });

      if (!res.ok) {
        let msg = 'Gagal mengekspor CSV (HTTP ' + res.status + ').';
        try {
          const json = await res.json();
          if (json && json.message) msg = json.message;
        } catch (e) { /* bukan JSON */ }
        if (res.status === 401) {
          tanganiErrorAuth({ status: 401, message: msg });
          return;
        }
        throw new Error(msg);
      }

      const blob = await res.blob();
      let filename = 'aduin_' + state.activeTable.key + '.csv';
      const disp = res.headers.get('Content-Disposition') || '';
      const m = /filename="?([^"]+)"?/i.exec(disp);
      if (m && m[1]) filename = m[1];

      const link = document.createElement('a');
      const objUrl = URL.createObjectURL(blob);
      link.href = objUrl;
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(objUrl), 1000);

      A.showToast('Ekspor CSV berhasil diunduh (maks. 1000 baris).', 'success');
    } catch (err) {
      A.showToast((err && err.message) || 'Gagal mengekspor CSV.', 'error');
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  /* ==================== MODAL TAMBAH / UBAH (DINAMIS DARI REGISTRI) ==================== */
  function buatFieldForm(col, currentVal) {
    const labelEl = el('label', 'sa-info-label', col.label + (col.required ? ' *' : ''));
    const inputId = 'expField_' + col.key;
    labelEl.setAttribute('for', inputId);

    const colonEl = el('span', 'sa-info-colon', ':');
    const valWrap = el('div', 'sa-info-value');

    let input;
    if (Array.isArray(col.enum) && col.enum.length) {
      input = document.createElement('select');
      input.className = 'glass-input';
      col.enum.forEach((optVal) => {
        const opt = el('option', null, optVal);
        opt.value = optVal;
        input.appendChild(opt);
      });
      input.value = currentVal !== null && currentVal !== undefined && currentVal !== '' ? String(currentVal) : col.enum[0];
    } else if (col.multiline) {
      input = document.createElement('textarea');
      input.className = 'glass-input';
      input.rows = 3;
      if (col.max_length) input.maxLength = col.max_length;
      input.value = currentVal !== null && currentVal !== undefined ? String(currentVal) : '';
    } else {
      input = document.createElement('input');
      input.className = 'glass-input';
      input.type = col.type === 'int' ? 'number' : 'text';
      if (col.type === 'int') {
        input.step = '1';
        if (col.min !== undefined) input.min = String(col.min);
        if (col.max !== undefined) input.max = String(col.max);
      } else if (col.max_length) {
        input.maxLength = col.max_length;
      }
      input.value = currentVal !== null && currentVal !== undefined ? String(currentVal) : '';
    }

    input.id = inputId;
    input.setAttribute('data-col-key', col.key);
    if (col.required) input.required = true;
    valWrap.appendChild(input);

    return [labelEl, colonEl, valWrap];
  }

  function renderFormExplorer(rowData, pkVal) {
    const isEdit = pkVal !== null && pkVal !== undefined && pkVal !== '';
    const editableCols = state.columns.filter((c) => c.editable);

    document.getElementById('explorerEditId').value = isEdit ? String(pkVal) : '';
    document.getElementById('formExplorerError').classList.add('hidden');
    document.getElementById('formExplorerTitle').textContent = (isEdit ? 'Ubah ' : 'Tambah ') + state.activeTable.label;
    document.getElementById('formExplorerSubtitle').textContent = isEdit
      ? (state.activeTable.primary_key + ' = ' + pkVal)
      : ('Tabel: ' + state.activeTable.key);

    const container = document.getElementById('formExplorerFields');
    container.replaceChildren();
    editableCols.forEach((col) => {
      const nodes = buatFieldForm(col, isEdit && rowData ? rowData[col.key] : null);
      nodes.forEach((n) => container.appendChild(n));
    });
    bukaModal('modalFormExplorer');
  }

  function bukaModalTambah() {
    if (!state.activeTable || !state.activeTable.permissions || !state.activeTable.permissions.insert) return;
    renderFormExplorer(null, null);
  }

  async function bukaModalEdit(pkVal) {
    if (!state.activeTable || !state.activeTable.permissions || !state.activeTable.permissions.update) return;
    try {
      const res = await API.get('superadmin/data_detail.php', {
        tabel: state.activeTable.key,
        id: pkVal,
      });
      renderFormExplorer((res && res.row) || {}, pkVal);
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      A.showToast((err && err.message) || 'Gagal memuat data untuk diubah.', 'error');
    }
  }

  async function submitFormExplorer(e) {
    e.preventDefault();
    if (!state.activeTable) return;

    const errBox = document.getElementById('formExplorerError');
    errBox.classList.add('hidden');

    const idVal = document.getElementById('explorerEditId').value;
    const isEdit = idVal !== '';
    const editableCols = state.columns.filter((c) => c.editable);
    const dataPayload = {};

    for (const col of editableCols) {
      const input = document.getElementById('expField_' + col.key);
      if (!input) continue;
      const raw = input.value.trim();

      if (col.required && raw === '') {
        errBox.textContent = 'Kolom ' + col.label + ' wajib diisi.';
        errBox.classList.remove('hidden');
        return;
      }
      if (col.type === 'int' && raw !== '') {
        if (!/^-?\d+$/.test(raw)) {
          errBox.textContent = 'Kolom ' + col.label + ' harus berupa bilangan bulat.';
          errBox.classList.remove('hidden');
          return;
        }
        const num = Number(raw);
        if (col.min !== undefined && num < col.min) {
          errBox.textContent = 'Kolom ' + col.label + ' minimal ' + col.min + '.';
          errBox.classList.remove('hidden');
          return;
        }
        if (col.max !== undefined && num > col.max) {
          errBox.textContent = 'Kolom ' + col.label + ' maksimal ' + col.max + '.';
          errBox.classList.remove('hidden');
          return;
        }
        dataPayload[col.key] = num;
      } else {
        if (col.max_length && raw.length > col.max_length) {
          errBox.textContent = 'Kolom ' + col.label + ' maksimal ' + col.max_length + ' karakter.';
          errBox.classList.remove('hidden');
          return;
        }
        dataPayload[col.key] = raw;
      }
    }

    const body = { tabel: state.activeTable.key, data: dataPayload };
    if (isEdit) body.id = idVal;

    const btn = document.getElementById('btnSimpanExplorer');
    if (btn) btn.disabled = true;
    try {
      if (isEdit) {
        await API.put('superadmin/data_save.php', body);
      } else {
        await API.post('superadmin/data_save.php', body);
      }
      tutupModal('modalFormExplorer');
      A.showToast(isEdit ? 'Baris data berhasil diperbarui.' : 'Baris data baru berhasil ditambahkan.', 'success');
      await muatDataBaris();
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      errBox.textContent = (err && err.message) || 'Gagal menyimpan data.';
      errBox.classList.remove('hidden');
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  /* ==================== MODAL HAPUS (KONFIRMASI KETIK ID) ==================== */
  function bukaModalHapus(row, pkVal) {
    if (!state.activeTable || !state.activeTable.permissions || !state.activeTable.permissions.delete) return;
    state.deletingId = pkVal;

    document.getElementById('hapusExplorerError').classList.add('hidden');
    document.getElementById('inputKonfirmasiId').value = '';
    document.getElementById('labelKonfirmasiId').textContent =
      'Ketik "' + pkVal + '" untuk konfirmasi penghapusan *';

    const labelNama = row.nama_ruangan || row.nama_kategori || ('#' + pkVal);
    buatGridInfo(document.getElementById('hapusExplorerInfo'), [
      ['Tabel', state.activeTable.label],
      [state.activeTable.primary_key, String(pkVal)],
      ['Data', String(labelNama)],
    ]);
    bukaModal('modalHapusExplorer');
  }

  async function submitHapusExplorer(e) {
    e.preventDefault();
    if (!state.activeTable || state.deletingId === null) return;

    const errBox = document.getElementById('hapusExplorerError');
    errBox.classList.add('hidden');

    const konfirm = document.getElementById('inputKonfirmasiId').value.trim();
    if (konfirm !== String(state.deletingId)) {
      errBox.textContent = 'Ketik ID "' + state.deletingId + '" dengan tepat untuk konfirmasi.';
      errBox.classList.remove('hidden');
      return;
    }

    const btn = document.getElementById('btnKonfirmHapusExplorer');
    if (btn) btn.disabled = true;
    try {
      await API.post('superadmin/data_delete.php', {
        tabel: state.activeTable.key,
        id: state.deletingId,
        konfirmasi_id: konfirm,
      });
      tutupModal('modalHapusExplorer');
      A.showToast('Baris data berhasil dihapus.', 'info');
      await muatDataBaris();
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      errBox.textContent = (err && err.message) || 'Gagal menghapus baris data.';
      errBox.classList.remove('hidden');
    } finally {
      if (btn) btn.disabled = false;
    }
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

    document.getElementById('tablePills').addEventListener('click', (e) => {
      const pill = e.target.closest('.filter-pill');
      if (!pill) return;
      const key = pill.getAttribute('data-tabel');
      const tbl = state.tables.find((t) => t.key === key);
      if (!tbl || (state.activeTable && state.activeTable.key === tbl.key)) return;
      pilihTabel(tbl, true);
    });

    document.getElementById('explorerSearchInput').addEventListener('input', (e) => {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => {
        state.q = e.target.value.trim();
        state.page = 1;
        muatDataBaris();
      }, 250);
    });

    document.getElementById('explorerSortCol').addEventListener('change', (e) => {
      state.urut = e.target.value;
      state.page = 1;
      muatDataBaris();
    });

    document.getElementById('explorerSortDir').addEventListener('change', (e) => {
      state.arah = e.target.value;
      state.page = 1;
      muatDataBaris();
    });

    document.getElementById('btnPrevExplorer').addEventListener('click', () => {
      if (state.page > 1) {
        state.page -= 1;
        muatDataBaris();
      }
    });

    document.getElementById('btnNextExplorer').addEventListener('click', () => {
      if (state.page < state.totalPages) {
        state.page += 1;
        muatDataBaris();
      }
    });

    document.getElementById('btnRefreshExplorer').addEventListener('click', muatDataBaris);
    document.getElementById('btnRetryExplorer').addEventListener('click', () => {
      if (!state.tables.length) muatTabelDaftar();
      else muatDataBaris();
    });
    document.getElementById('btnExportCsv').addEventListener('click', eksporCsv);
    document.getElementById('btnTambahRow').addEventListener('click', bukaModalTambah);
    document.getElementById('formExplorer').addEventListener('submit', submitFormExplorer);
    document.getElementById('formHapusExplorer').addEventListener('submit', submitHapusExplorer);
  }

  document.addEventListener('DOMContentLoaded', () => {
    initEvents();
    muatTabelDaftar();
  });
})();
