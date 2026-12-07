(function () {
  'use strict';

  const A = window.ADUIN;
  const API = A.API;
  const IKON_TIPE = {
    laporan_baru: 'fa-file-circle-plus',
    selesai: 'fa-circle-check',
    dikembalikan: 'fa-arrow-rotate-left',
  };
  let initialized = false;

  function elemen(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  }

  function badgeTeks(count) {
    return String(count);
  }

  function tampilkanBadge(badge, count) {
    badge.textContent = badgeTeks(count);
    badge.classList.toggle('hidden', count < 1);
    badge.setAttribute('aria-label', count + ' notifikasi belum dibaca');
  }

  function waktuRelatif(value) {
    const waktu = value ? new Date(value) : null;
    if (!waktu || Number.isNaN(waktu.getTime())) return '-';
    const detik = Math.floor((Date.now() - waktu.getTime()) / 1000);
    if (detik < 60) return 'Baru saja';
    if (detik < 3600) return Math.floor(detik / 60) + ' menit lalu';
    if (detik < 86400) return Math.floor(detik / 3600) + ' jam lalu';
    if (detik < 604800) return Math.floor(detik / 86400) + ' hari lalu';
    return A.tanggalPendek(value);
  }

  function itemValid(item) {
    if (!item || typeof item !== 'object') {
      throw new Error('Data notifikasi dari server tidak valid.');
    }
    const id = Number(item && item.id_notifikasi);
    const idPengaduan = Number(item && item.id_pengaduan);
    if (!Number.isSafeInteger(id) || id < 1 ||
        !Number.isSafeInteger(idPengaduan) || idPengaduan < 1 ||
        typeof item.judul !== 'string' || typeof item.pesan !== 'string' ||
        typeof item.dibuat_pada !== 'string' ||
        (item.dibaca_pada !== null && typeof item.dibaca_pada !== 'string')) {
      throw new Error('Data notifikasi dari server tidak valid.');
    }
    return Object.assign({}, item, { id_notifikasi: id, id_pengaduan: idPengaduan });
  }

  function buatItem(item, onClick) {
    const button = elemen('button', 'notification-item' + (item.dibaca_pada ? '' : ' is-unread'));
    button.type = 'button';
    button.title = A.tanggalJam(item.dibuat_pada);

    const icon = elemen('span', 'notification-item-icon');
    const iconGlyph = elemen('i');
    iconGlyph.className = 'fa-solid ' + (IKON_TIPE[item.tipe] || 'fa-bell');
    iconGlyph.setAttribute('aria-hidden', 'true');
    icon.appendChild(iconGlyph);

    const content = elemen('span', 'notification-item-content');
    const heading = elemen('span', 'notification-item-heading');
    heading.appendChild(elemen('span', 'notification-item-title', item.judul));
    heading.appendChild(elemen('time', 'notification-item-time', waktuRelatif(item.dibuat_pada)));
    content.appendChild(heading);
    content.appendChild(elemen('span', 'notification-item-message', item.pesan));

    const dot = elemen('span', 'notification-unread-dot');
    dot.setAttribute('aria-label', 'Belum dibaca');
    dot.classList.toggle('hidden', Boolean(item.dibaca_pada));

    button.append(icon, content, dot);
    button.addEventListener('click', () => onClick(item));
    return button;
  }

  function targetLaporan(idPengaduan) {
    const session = A.getSession();
    const halaman = session && session.peran === 'Verifikator'
      ? 'verifikator/riwayat.html'
      : session && session.peran === 'Teknisi'
        ? 'teknisi/daftar-tugas.html'
        : 'pelapor/daftar_laporan.html';
    return A.ROOT + halaman + '?laporan=' + encodeURIComponent(idPengaduan);
  }

  function renderItems(state) {
    state.list.replaceChildren();
    if (state.error) {
      const wrapper = elemen('div', 'notification-state notification-error');
      wrapper.appendChild(elemen('p', '', state.error));
      const retry = elemen('button', 'btn btn-ghost', 'Coba lagi');
      retry.type = 'button';
      retry.addEventListener('click', () => muatNotifikasi(state));
      wrapper.appendChild(retry);
      state.list.appendChild(wrapper);
      return;
    }
    if (state.loading && !state.items.length) {
      state.list.appendChild(elemen('p', 'notification-state', 'Memuat notifikasi...'));
      return;
    }
    if (!state.items.length) {
      state.list.appendChild(elemen('p', 'notification-state', 'Belum ada notifikasi.'));
      return;
    }
    state.items.forEach((item) => state.list.appendChild(buatItem(item, (selected) => bukaLaporan(state, selected))));
  }

  function renderPagination(state) {
    if (!state.pagination) return;
    state.pagination.replaceChildren();
    if (state.totalPages <= 1) return;

    const previous = elemen('button', 'notification-page-button', 'Sebelumnya');
    previous.type = 'button';
    previous.disabled = state.page <= 1;
    previous.addEventListener('click', () => {
      if (state.page > 1) {
        state.page--;
        muatNotifikasi(state);
      }
    });

    const label = elemen('span', 'notification-page-label', 'Halaman ' + state.page + ' dari ' + state.totalPages);
    const next = elemen('button', 'notification-page-button', 'Berikutnya');
    next.type = 'button';
    next.disabled = state.page >= state.totalPages;
    next.addEventListener('click', () => {
      if (state.page < state.totalPages) {
        state.page++;
        muatNotifikasi(state);
      }
    });
    state.pagination.append(previous, label, next);
  }

  async function muatNotifikasi(state, silent) {
    if (state.loading) return;
    state.loading = true;
    state.error = '';
    if (!silent) renderItems(state);

    try {
      const response = await API.get('notifikasi/daftar.php', {
        filter: state.filter,
        limit: state.limit,
        page: state.page,
      });
      if (!response || !Array.isArray(response.items) ||
          !Number.isSafeInteger(Number(response.unread_count)) ||
          !Number.isSafeInteger(Number(response.total)) ||
          !Number.isSafeInteger(Number(response.total_pages))) {
        throw new Error('Respons notifikasi tidak valid.');
      }
      state.items = response.items.map(itemValid);
      state.unreadCount = Number(response.unread_count);
      state.totalPages = Math.max(1, Number(response.total_pages));
      state.page = Number(response.page) || 1;
      state.badge.forEach((badge) => tampilkanBadge(badge, state.unreadCount));
      renderItems(state);
      renderPagination(state);
    } catch (error) {
      console.error('[Notifikasi] Gagal memuat daftar:', error);
      state.error = error.status === 401
        ? 'Sesi notifikasi tidak valid. Keluar lalu masuk kembali.'
        : 'Gagal memuat notifikasi. Periksa koneksi, lalu coba lagi.';
      if (!silent || !state.items.length) renderItems(state);
    } finally {
      state.loading = false;
    }
  }

  async function bukaLaporan(state, item) {
    try {
      const response = await API.post('notifikasi/baca.php', { id_notifikasi: item.id_notifikasi });
      const dibacaPada = response && response.dibaca_pada ? response.dibaca_pada : new Date().toISOString();
      state.items = state.items.map((entry) => entry.id_notifikasi === item.id_notifikasi
        ? Object.assign({}, entry, { dibaca_pada: dibacaPada })
        : entry);
      state.unreadCount = Math.max(0, state.unreadCount - (item.dibaca_pada ? 0 : 1));
      state.badge.forEach((badge) => tampilkanBadge(badge, state.unreadCount));
      renderItems(state);
      window.location.href = targetLaporan(item.id_pengaduan);
    } catch (error) {
      A.showToast(error.message || 'Notifikasi gagal ditandai dibaca.', 'error');
    }
  }

  async function tandaiSemua(state) {
    try {
      await API.post('notifikasi/baca_semua.php', {});
      const sekarang = new Date().toISOString();
      state.items = state.items.map((item) => Object.assign({}, item, { dibaca_pada: item.dibaca_pada || sekarang }));
      state.unreadCount = 0;
      state.badge.forEach((badge) => tampilkanBadge(badge, 0));
      renderItems(state);
      if (state.filter === 'belum_dibaca') {
        state.items = [];
        state.totalPages = 1;
        renderItems(state);
        renderPagination(state);
      }
    } catch (error) {
      A.showToast(error.message || 'Notifikasi gagal ditandai dibaca.', 'error');
    }
  }

  function buatTabs(container, state) {
    const tabs = elemen('div', 'notification-tabs');
    [['semua', 'Semua'], ['belum_dibaca', 'Belum dibaca']].forEach(([filter, label]) => {
      const button = elemen('button', 'notification-tab', label);
      button.type = 'button';
      button.dataset.filter = filter;
      button.setAttribute('aria-pressed', String(state.filter === filter));
      button.addEventListener('click', () => {
        if (state.filter === filter) return;
        state.filter = filter;
        state.page = 1;
        tabs.querySelectorAll('.notification-tab').forEach((tab) => {
          tab.setAttribute('aria-pressed', String(tab.dataset.filter === filter));
        });
        muatNotifikasi(state);
      });
      tabs.appendChild(button);
    });
    container.appendChild(tabs);
  }

  function buatState(list, badge, filter, limit, pagination) {
    return {
      list: list,
      badge: badge,
      filter: filter || 'semua',
      limit: limit,
      page: 1,
      totalPages: 1,
      items: [],
      unreadCount: 0,
      error: '',
      loading: false,
      pagination: pagination || null,
    };
  }

  function initBell() {
    const header = document.querySelector('.content-header');
    if (!header || header.querySelector('.notification-wrapper')) return null;

    let actions = header.querySelector('.header-actions, .page-actions');
    if (!actions) {
      actions = elemen('div', 'header-actions');
      header.appendChild(actions);
    }
    const wrapper = elemen('div', 'notification-wrapper');
    const trigger = elemen('button', 'notification-trigger');
    trigger.type = 'button';
    trigger.setAttribute('aria-label', 'Buka notifikasi');
    trigger.setAttribute('aria-expanded', 'false');
    const bell = elemen('i');
    bell.className = 'fa-regular fa-bell';
    bell.setAttribute('aria-hidden', 'true');
    const badge = elemen('span', 'notification-badge hidden', '0');
    trigger.append(bell, badge);
    const panel = elemen('section', 'notification-dropdown hidden');
    panel.setAttribute('aria-label', 'Notifikasi');

    const panelHeader = elemen('div', 'notification-panel-header');
    panelHeader.appendChild(elemen('strong', '', 'Notifikasi'));
    const markAll = elemen('button', 'notification-mark-all', 'Tandai semua dibaca');
    markAll.type = 'button';
    panelHeader.appendChild(markAll);
    const tabsContainer = elemen('div');
    const list = elemen('div', 'notification-list');
    const footer = elemen('a', 'notification-view-all', 'Lihat semua notifikasi');
    footer.href = A.ROOT + 'notifikasi.html';
    panel.append(panelHeader, tabsContainer, list, footer);
    wrapper.append(trigger, panel);
    actions.prepend(wrapper);

    const state = buatState(list, [badge], 'semua', 8);
    buatTabs(tabsContainer, state);
    markAll.addEventListener('click', () => tandaiSemua(state));
    trigger.addEventListener('click', () => {
      const open = panel.classList.contains('hidden');
      panel.classList.toggle('hidden', !open);
      trigger.setAttribute('aria-expanded', String(open));
      if (open) muatNotifikasi(state);
    });
    document.addEventListener('click', (event) => {
      if (!wrapper.contains(event.target)) {
        panel.classList.add('hidden');
        trigger.setAttribute('aria-expanded', 'false');
      }
    });

    if (!document.querySelector('[data-notifikasi-page]')) muatNotifikasi(state, true);
    let interval = null;
    const mulaiPolling = () => {
      if (interval !== null) return;
      interval = window.setInterval(() => muatNotifikasi(state, true), 30000);
    };
    const hentikanPolling = () => {
      if (interval === null) return;
      window.clearInterval(interval);
      interval = null;
    };
    if (!document.hidden) mulaiPolling();
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        hentikanPolling();
      } else {
        muatNotifikasi(state, true);
        mulaiPolling();
      }
    });
    window.addEventListener('pagehide', hentikanPolling, { once: true });
    return state;
  }

  function initPage() {
    const root = document.querySelector('[data-notifikasi-page]');
    if (!root) return;
    const back = document.querySelector('[data-notifikasi-back]');
    const session = A.getSession();
    if (back && session && A.HOME[session.peran]) {
      back.href = A.ROOT + A.HOME[session.peran];
    }
    const tabsContainer = root.querySelector('[data-notifikasi-tabs]');
    const list = root.querySelector('[data-notifikasi-list]');
    const markAll = root.querySelector('[data-notifikasi-mark-all]');
    const badge = document.querySelector('.notification-badge');
    const pagination = root.querySelector('[data-notifikasi-pagination]');
    if (!tabsContainer || !list || !markAll) return;

    const state = buatState(list, badge ? [badge] : [], 'semua', 20, pagination);
    buatTabs(tabsContainer, state);
    markAll.addEventListener('click', () => tandaiSemua(state));
    muatNotifikasi(state);
  }

  function renderReminderItems(items, total) {
    const badge = document.getElementById('inbox-badge-count');
    const list = document.getElementById('inbox-list');
    if (!badge || !list) return;
    badge.textContent = String(total);
    badge.classList.toggle('hidden', total === 0);
    list.innerHTML = items.length ? items.map((item) => {
      const id = Number(item.id_pengaduan);
      const days = Number(item.hari_mengendap);
      if (!Number.isSafeInteger(id) || id <= 0 || !Number.isInteger(days) || days <= 3) {
        throw new Error('Data laporan mengendap tidak valid.');
      }
      return '<a class="inbox-item" href="riwayat.html?laporan=' + id + '">' +
        '<div class="inbox-item-title">' + A.escapeHtml(item.judul) + '</div>' +
        '<div class="inbox-item-loc">' + A.escapeHtml(item.lokasi) + '</div>' +
        '<span class="badge-mengendap">Mengendap &gt; 3 Hari (' + days + ' hari)</span></a>';
    }).join('') : '<div class="inbox-state">Tidak ada laporan yang mengendap.</div>';
  }

  async function muatReminder() {
    const list = document.getElementById('inbox-list');
    if (!list) return;
    list.innerHTML = Array.from({ length: 3 }, () =>
      '<div class="inbox-item inbox-skeleton" aria-hidden="true"><div class="report-skeleton-line medium"></div>' +
      '<div class="report-skeleton-line short"></div><span class="inbox-skeleton-badge"></span></div>'
    ).join('');

    try {
      const session = A.getSession();
      if (!session || !session.id_user) throw new Error('Sesi verifikator tidak ditemukan.');
      const response = await API.get('api/laporan/mengendap.php', { id_verifikator: session.id_user });
      if (!response || !Array.isArray(response.data) || !response.meta ||
          !Number.isInteger(Number(response.meta.total)) || Number(response.meta.total) !== response.data.length) {
        throw new Error('Respons laporan mengendap tidak valid.');
      }
      renderReminderItems(response.data, Number(response.meta.total));
    } catch (error) {
      console.error('[Perlu follow-up ke Pusat] Gagal memuat data:', error);
      list.innerHTML = '<div class="inbox-state"><span>Gagal memuat laporan mengendap.</span>' +
        '<button type="button" class="btn btn-ghost" id="btnRetryMengendap">Coba lagi</button></div>';
      document.getElementById('btnRetryMengendap').addEventListener('click', muatReminder);
    }
  }

  function initReminder() {
    const button = document.getElementById('btn-reminder');
    const dropdown = document.getElementById('inbox-dropdown');
    const list = document.getElementById('inbox-list');
    if (!button || !dropdown || !list) return;

    button.addEventListener('click', (event) => {
      event.stopPropagation();
      dropdown.classList.toggle('hidden');
      if (!dropdown.classList.contains('hidden')) muatReminder();
    });
    document.addEventListener('click', (event) => {
      if (!dropdown.contains(event.target) && event.target !== button) dropdown.classList.add('hidden');
    });
    list.addEventListener('click', (event) => {
      if (event.target.closest('a.inbox-item')) dropdown.classList.add('hidden');
    });
    muatReminder();
  }

  function init() {
    if (initialized) return;
    initialized = true;
    initBell();
    initPage();
    initReminder();
  }

  window.ADUINNotifikasi = { init: init };
})();
