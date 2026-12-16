/**
 * superadmin/master-data.js - Halaman Kelola Data Master (Ruangan & Kategori/Sarpras).
 */
(function () {
  'use strict';

  const A = window.ADUIN;
  if (!A) return;

  const sesi = A.getSession();
  if (!sesi || sesi.peran !== 'Super Admin') return;

  const API = A.API;

  const state = {
    jenis: 'ruangan',
    q: '',
    page: 1,
    limit: 20,
    total: 0,
    totalPages: 1,
    items: [],
    deletingItem: null,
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
    rows.forEach(([label, val]) => {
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

  function perbaruiHeaderTab() {
    const isRuangan = state.jenis === 'ruangan';
    document.getElementById('tabRuangan').classList.toggle('active', isRuangan);
    document.getElementById('tabRuangan').setAttribute('aria-selected', isRuangan ? 'true' : 'false');
    document.getElementById('tabKategori').classList.toggle('active', !isRuangan);
    document.getElementById('tabKategori').setAttribute('aria-selected', !isRuangan ? 'true' : 'false');

    document.getElementById('masterCardTitle').textContent = isRuangan
      ? 'Daftar Ruangan'
      : 'Daftar Kategori / Sarpras';
    document.getElementById('masterCardSubtitle').textContent = isRuangan
      ? 'Kelola data ruangan dan lantai untuk pilihan lokasi pengaduan.'
      : 'Kelola kategori sarana dan prasarana untuk pengaduan kerusakan.';
    document.getElementById('masterSearchInput').placeholder = isRuangan
      ? 'Cari nama ruangan atau lantai...'
      : 'Cari nama kategori atau deskripsi...';
    document.getElementById('btnTambahLabel').textContent = isRuangan
      ? 'Tambah Ruangan'
      : 'Tambah Kategori';
  }

  function renderHeadTabel() {
    const thead = document.getElementById('tabelMasterHead');
    if (!thead) return;
    const tr = document.createElement('tr');

    const thNo = el('th', 'text-center', 'No');
    thNo.style.width = '54px';

    if (state.jenis === 'ruangan') {
      tr.append(
        thNo,
        el('th', null, 'Nama Ruangan'),
        el('th', null, 'Lantai'),
        el('th', null, 'Dipakai Laporan'),
        (() => { const th = el('th', 'text-right', 'Aksi'); th.style.width = '112px'; return th; })()
      );
    } else {
      tr.append(
        thNo,
        el('th', null, 'Nama Kategori / Sarpras'),
        el('th', null, 'Deskripsi'),
        el('th', null, 'Dipakai Laporan'),
        (() => { const th = el('th', 'text-right', 'Aksi'); th.style.width = '112px'; return th; })()
      );
    }
    thead.replaceChildren(tr);
  }

  function renderPesanTabel(pesan, isError) {
    const tbody = document.getElementById('tabelMasterBody');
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
    const tbody = document.getElementById('tabelMasterBody');
    if (!tbody) return;
    tbody.replaceChildren();

    if (!state.items.length) {
      renderPesanTabel(
        state.q
          ? 'Tidak ada data yang cocok dengan pencarian.'
          : (state.jenis === 'ruangan' ? 'Belum ada data ruangan.' : 'Belum ada data kategori/sarpras.'),
        false
      );
      return;
    }

    const offset = (state.page - 1) * state.limit;

    state.items.forEach((item, idx) => {
      const tr = document.createElement('tr');
      const jumlahLaporan = Number(item.jumlah_laporan || 0);
      const dipakai = jumlahLaporan > 0;

      const tdNo = el('td', 'text-center', offset + idx + 1);
      tdNo.setAttribute('data-label', 'No');
      tdNo.style.color = 'var(--muted)';
      tdNo.style.fontWeight = '700';

      let tdCol2;
      let tdCol3;
      if (state.jenis === 'ruangan') {
        tdCol2 = el('td', 'cell-name', item.nama_ruangan);
        tdCol2.setAttribute('data-label', 'Nama Ruangan');
        tdCol3 = el('td', null, 'Lantai ' + item.lantai);
        tdCol3.setAttribute('data-label', 'Lantai');
      } else {
        tdCol2 = el('td', 'cell-name', item.nama_kategori);
        tdCol2.setAttribute('data-label', 'Nama Kategori');
        tdCol3 = el('td', 'cell-meta', item.deskripsi || '–');
        tdCol3.setAttribute('data-label', 'Deskripsi');
      }

      const tdPakai = document.createElement('td');
      tdPakai.setAttribute('data-label', 'Dipakai Laporan');
      tdPakai.appendChild(
        el(
          'span',
          'status-pill ' + (dipakai ? 'status-pill-warning' : 'status-pill-neutral'),
          dipakai ? jumlahLaporan + ' laporan' : '0 laporan'
        )
      );

      const tdAksi = document.createElement('td');
      tdAksi.className = 'text-right';
      tdAksi.setAttribute('data-label', 'Aksi');
      const group = el('div', 'action-group');
      group.style.justifyContent = 'flex-end';

      group.appendChild(
        buatTombolIkon('fa-solid fa-pen', 'Ubah Data', 'btn-icon-info', () => bukaModalEdit(item))
      );
      group.appendChild(
        buatTombolIkon(
          'fa-regular fa-trash-can',
          dipakai ? 'Dipakai oleh ' + jumlahLaporan + ' laporan, tidak bisa dihapus' : 'Hapus Data',
          'btn-icon-danger',
          () => bukaModalHapus(item),
          dipakai
        )
      );

      tdAksi.appendChild(group);
      tr.append(tdNo, tdCol2, tdCol3, tdPakai, tdAksi);
      tbody.appendChild(tr);
    });
  }

  function renderPagination() {
    const info = document.getElementById('masterPaginationInfo');
    const prev = document.getElementById('btnPrevMaster');
    const next = document.getElementById('btnNextMaster');
    if (info) info.textContent = 'Halaman ' + state.page + ' dari ' + state.totalPages + ' (' + state.total + ' data)';
    if (prev) prev.disabled = state.page <= 1;
    if (next) next.disabled = state.page >= state.totalPages;
  }

  async function muatData() {
    if (!sesi.token) {
      A.clearSession();
      window.location.replace(A.ROOT + 'login.html');
      return;
    }

    perbaruiHeaderTab();
    renderHeadTabel();

    const infoEl = document.getElementById('masterResultInfo');
    const errBox = document.getElementById('masterErrorBox');
    const btnRetry = document.getElementById('btnRetryMaster');

    if (errBox) errBox.classList.add('hidden');
    if (btnRetry) btnRetry.disabled = true;
    if (infoEl) infoEl.textContent = 'Memuat data...';
    renderPesanTabel('Memuat data...', false);

    try {
      const res = await API.get('superadmin/master_list.php', {
        jenis: state.jenis,
        q: state.q,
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
        const label = state.jenis === 'ruangan' ? 'ruangan' : 'kategori/sarpras';
        infoEl.textContent = 'Menampilkan ' + state.items.length + ' dari ' + state.total + ' ' + label + '.';
      }
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      const pesan = (err && err.message) || 'Gagal memuat data master.';
      if (infoEl) infoEl.textContent = pesan;
      const errMsg = document.getElementById('masterErrorMsg');
      if (errMsg) errMsg.textContent = pesan;
      if (errBox) errBox.classList.remove('hidden');
      renderPesanTabel(pesan, true);
      A.showToast(pesan, 'error');
    } finally {
      if (btnRetry) btnRetry.disabled = false;
    }
  }

  /* ==================== MODAL TAMBAH / UBAH ==================== */
  function siapkanFormModal(item) {
    const isRuangan = state.jenis === 'ruangan';
    const isEdit = Boolean(item);

    document.getElementById('formMaster').reset();
    document.getElementById('masterEditId').value = isEdit ? String(item.id) : '';
    document.getElementById('formMasterError').classList.add('hidden');

    document.getElementById('fieldsRuangan').classList.toggle('hidden', !isRuangan);
    document.getElementById('fieldsKategori').classList.toggle('hidden', isRuangan);

    document.getElementById('formMasterTitle').textContent = (isEdit ? 'Ubah ' : 'Tambah ')
      + (isRuangan ? 'Ruangan' : 'Kategori / Sarpras');
    document.getElementById('formMasterSubtitle').textContent = isEdit
      ? 'Perubahan nama tidak memengaruhi relasi laporan lama'
      : 'Isi data dengan lengkap dan hindari duplikasi';

    if (isRuangan) {
      document.getElementById('inputNamaRuangan').value = isEdit ? (item.nama_ruangan || '') : '';
      document.getElementById('inputLantai').value = isEdit ? String(item.lantai ?? '') : '';
    } else {
      document.getElementById('inputNamaKategori').value = isEdit ? (item.nama_kategori || '') : '';
      document.getElementById('inputDeskripsiKategori').value = isEdit ? (item.deskripsi || '') : '';
    }

    bukaModal('modalFormMaster');
  }

  function bukaModalTambah() {
    siapkanFormModal(null);
  }

  function bukaModalEdit(item) {
    siapkanFormModal(item);
  }

  function tampilkanErrorForm(pesan) {
    const box = document.getElementById('formMasterError');
    if (box) {
      box.textContent = pesan;
      box.classList.remove('hidden');
    }
    A.showToast(pesan, 'error');
  }

  async function submitFormMaster(e) {
    e.preventDefault();
    const errBox = document.getElementById('formMasterError');
    if (errBox) errBox.classList.add('hidden');

    const id = Number(document.getElementById('masterEditId').value || 0);
    const isEdit = id > 0;
    const isRuangan = state.jenis === 'ruangan';
    let payload;

    if (isRuangan) {
      const nama = document.getElementById('inputNamaRuangan').value.trim();
      const lantaiStr = document.getElementById('inputLantai').value.trim();
      if (!nama) return tampilkanErrorForm('Nama ruangan wajib diisi.');
      if (nama.length > 150) return tampilkanErrorForm('Nama ruangan maksimal 150 karakter.');
      if (lantaiStr === '' || !/^-?\d+$/.test(lantaiStr)) {
        return tampilkanErrorForm('Lantai ruangan wajib diisi dengan bilangan bulat.');
      }
      const lantai = Number(lantaiStr);
      if (lantai < 0 || lantai > 99) {
        return tampilkanErrorForm('Lantai ruangan harus antara 0 hingga 99.');
      }
      payload = { jenis: 'ruangan', nama_ruangan: nama, lantai: lantai };
      if (isEdit) payload.id = id;
    } else {
      const nama = document.getElementById('inputNamaKategori').value.trim();
      const deskripsi = document.getElementById('inputDeskripsiKategori').value.trim();
      if (!nama) return tampilkanErrorForm('Nama kategori/sarpras wajib diisi.');
      if (nama.length > 100) return tampilkanErrorForm('Nama kategori/sarpras maksimal 100 karakter.');
      if (deskripsi.length > 500) return tampilkanErrorForm('Deskripsi maksimal 500 karakter.');
      payload = { jenis: 'kategori', nama_kategori: nama, deskripsi: deskripsi };
      if (isEdit) payload.id = id;
    }

    const btn = document.getElementById('btnSimpanMaster');
    if (btn) btn.disabled = true;
    try {
      if (isEdit) {
        await API.put('superadmin/master_save.php', payload);
      } else {
        await API.post('superadmin/master_save.php', payload);
      }
      tutupModal('modalFormMaster');
      A.showToast(
        isEdit ? 'Data master berhasil diperbarui.' : 'Data master baru berhasil ditambahkan.',
        'success'
      );
      await muatData();
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      tampilkanErrorForm((err && err.message) || 'Gagal menyimpan data master.');
    } finally {
      if (btn) btn.disabled = false;
    }
  }

  /* ==================== MODAL HAPUS ==================== */
  function bukaModalHapus(item) {
    state.deletingItem = item;
    const isRuangan = state.jenis === 'ruangan';
    const nama = isRuangan ? item.nama_ruangan : item.nama_kategori;

    document.getElementById('hapusMasterTitle').textContent = isRuangan
      ? 'Hapus Ruangan'
      : 'Hapus Kategori / Sarpras';
    document.getElementById('hapusMasterPrompt').textContent =
      'Apakah Anda yakin ingin menghapus ' + (isRuangan ? 'ruangan' : 'kategori/sarpras') + ' "' + nama + '"?';

    const rows = isRuangan
      ? [['Nama Ruangan', item.nama_ruangan], ['Lantai', 'Lantai ' + item.lantai], ['Dipakai Laporan', (item.jumlah_laporan || 0) + ' laporan']]
      : [['Nama Kategori', item.nama_kategori], ['Deskripsi', item.deskripsi || '–'], ['Dipakai Laporan', (item.jumlah_laporan || 0) + ' laporan']];
    buatGridInfo(document.getElementById('hapusMasterInfo'), rows);
    bukaModal('modalHapusMaster');
  }

  async function konfirmasiHapus() {
    const item = state.deletingItem;
    if (!item) return;

    const btn = document.getElementById('btnKonfirmasiHapusMaster');
    if (btn) btn.disabled = true;
    try {
      await API.post('superadmin/master_delete.php', {
        jenis: state.jenis,
        id: item.id,
      });
      tutupModal('modalHapusMaster');
      A.showToast('Data master berhasil dihapus.', 'info');
      await muatData();
    } catch (err) {
      if (tanganiErrorAuth(err)) return;
      A.showToast((err && err.message) || 'Gagal menghapus data master.', 'error');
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

    document.querySelectorAll('.sa-tab').forEach((tab) => {
      tab.addEventListener('click', () => {
        const jenis = tab.getAttribute('data-jenis');
        if (!jenis || jenis === state.jenis) return;
        state.jenis = jenis;
        state.q = '';
        state.page = 1;
        const search = document.getElementById('masterSearchInput');
        if (search) search.value = '';
        muatData();
      });
    });

    const searchInput = document.getElementById('masterSearchInput');
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
          state.q = searchInput.value.trim();
          state.page = 1;
          muatData();
        }, 250);
      });
    }

    document.getElementById('btnPrevMaster').addEventListener('click', () => {
      if (state.page > 1) {
        state.page -= 1;
        muatData();
      }
    });
    document.getElementById('btnNextMaster').addEventListener('click', () => {
      if (state.page < state.totalPages) {
        state.page += 1;
        muatData();
      }
    });

    document.getElementById('btnTambahMaster').addEventListener('click', bukaModalTambah);
    document.getElementById('btnRetryMaster').addEventListener('click', muatData);
    document.getElementById('formMaster').addEventListener('submit', submitFormMaster);
    document.getElementById('btnKonfirmasiHapusMaster').addEventListener('click', konfirmasiHapus);
  }

  document.addEventListener('DOMContentLoaded', () => {
    initEvents();
    muatData();
  });
})();
