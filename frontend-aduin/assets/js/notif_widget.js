/**
 * notif_widget.js - Modul bersama ikon lonceng header & kartu "Notifikasi Terbaru"
 * untuk dashboard Pelapor dan Verifikator.
 *
 * - Pelapor: memakai ulang state, endpoint (pelapor/notifikasi.php), dan fungsi
 *   dari window.ADUIN.NotifPelapor (notifikasi_pelapor.js).
 * - Verifikator: memakai ulang endpoint daftar laporan (api/laporan/daftar.php)
 *   dengan status "Menunggu Verifikasi", lalu dipotong 5 item terbaru di frontend.
 *
 * Seluruh teks dari API dirender lewat textContent (tanpa innerHTML mentah).
 */
(function () {
  'use strict';

  const A = window.ADUIN;
  if (!A) return;
  const sesi = A.getSession();
  if (!sesi) return;

  const API = A.API;
  const POLL_MS = 45000;
  const MAKS_ITEM = 5;
  const MAKS_TERSIMPAN = 300;

  const VERIF_TAMPILAN = {
    baru: { ikon: 'fa-file-circle-plus', warna: 'info' },
    info: { ikon: 'fa-bell', warna: 'neutral' },
  };

  /* ------------------------- waktu relatif + tooltip WIB ------------------------- */
  function waktuRelatif(waktuStr) {
    const d = A.parseTanggal(waktuStr);
    if (!d) return '-';
    const detik = Math.floor((Date.now() - d.getTime()) / 1000);
    if (detik < 60) return 'Baru saja';
    if (detik < 3600) return Math.floor(detik / 60) + ' menit lalu';
    if (detik < 86400) return Math.floor(detik / 3600) + ' jam lalu';
    const hari = Math.floor(detik / 86400);
    if (hari < 7) return hari + ' hari lalu';
    return A.tanggalPendek(waktuStr);
  }

  /* ------------------------- sumber data per peran ------------------------- */
  function buatAdapterVerifikator() {
    const KEY_DIBACA = 'aduin_notif_verif_dibaca_' + sesi.id_user;
    let items = [];
    let loading = false;
    let loaded = false;
    let error = '';
    let timer = null;
    const listeners = new Set();

    function bacaDibaca() {
      try {
        return new Set(JSON.parse(localStorage.getItem(KEY_DIBACA) || '[]').map(Number));
      } catch (e) {
        return new Set();
      }
    }

    function simpanDibaca(set) {
      try {
        const terbaru = Array.from(set).sort(function (a, b) { return b - a; }).slice(0, MAKS_TERSIMPAN);
        localStorage.setItem(KEY_DIBACA, JSON.stringify(terbaru));
      } catch (e) { /* abaikan */ }
    }

    function getState() {
      const dibaca = bacaDibaca();
      const unread = items.filter(function (i) { return !dibaca.has(i.id); }).length;
      return { items: items.slice(), unread: unread, loading: loading, loaded: loaded, error: error };
    }

    function notify() {
      const st = getState();
      listeners.forEach(function (fn) {
        try { fn(st); } catch (e) { /* abaikan */ }
      });
    }

    async function refresh() {
      loading = true;
      error = '';
      notify();
      try {
        // Endpoint api/laporan/daftar.php mendukung per_page: 10, 25, atau 50;
        // pemotongan 5 item terbaru dilakukan di frontend.
        const res = await API.get('api/laporan/daftar.php', {
          id_verifikator: sesi.id_user,
          status: 'Menunggu Verifikasi',
          tanggal_semua: 1,
          per_page: 10,
          page: 1,
        });
        const list = res && Array.isArray(res.data) ? res.data : [];
        items = list
          .map(function (r) {
            const id = Number(r.id_pengaduan);
            const pelapor = r.nama_pelapor ? ' oleh ' + r.nama_pelapor : '';
            const judulLap = r.judul_laporan || ('Laporan #' + id);
            return {
              id: id,
              id_pengaduan: id,
              tipe: 'baru',
              judul: 'Laporan baru masuk',
              pesan: judulLap + pelapor,
              laporan: judulLap,
              lokasi: r.nama_ruangan || '-',
              waktu: r.tanggal_lapor,
            };
          })
          .filter(function (i) { return Number.isSafeInteger(i.id) && i.id > 0; });
        loaded = true;
        loading = false;
        error = '';
        notify();
      } catch (err) {
        console.error('[Notifikasi verifikator] Gagal memuat:', err);
        loading = false;
        error = err && err.message ? err.message : 'Gagal memuat notifikasi.';
        notify();
      }
    }

    function startPolling() {
      if (timer || document.hidden) return;
      timer = setInterval(refresh, POLL_MS);
    }

    function stopPolling() {
      if (!timer) return;
      clearInterval(timer);
      timer = null;
    }

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        stopPolling();
      } else {
        refresh();
        startPolling();
      }
    });

    window.addEventListener('storage', function (e) {
      if (e.key === KEY_DIBACA) notify();
    });

    refresh();
    startPolling();

    return {
      getState: getState,
      getTampilan: function (tipe) { return VERIF_TAMPILAN[tipe] || VERIF_TAMPILAN.info; },
      isRead: function (id) { return bacaDibaca().has(Number(id)); },
      markRead: function (id) {
        const num = Number(id);
        if (!Number.isSafeInteger(num)) return;
        const set = bacaDibaca();
        if (!set.has(num)) {
          set.add(num);
          simpanDibaca(set);
        }
        notify();
      },
      markAllRead: function () {
        const set = bacaDibaca();
        items.forEach(function (i) { set.add(i.id); });
        simpanDibaca(set);
        notify();
        A.showToast('Semua notifikasi ditandai sudah dibaca.', 'success');
      },
      refresh: refresh,
      subscribe: function (fn) {
        if (typeof fn !== 'function') return function () {};
        listeners.add(fn);
        fn(getState());
        return function () { listeners.delete(fn); };
      },
      allUrl: 'riwayat.html?status=menunggu_verifikasi',
      itemHref: function (item) { return 'riwayat.html?laporan=' + encodeURIComponent(item.id_pengaduan); },
    };
  }

  function pilihAdapter() {
    if (sesi.peran === 'Pelapor' && A.NotifPelapor) {
      return Object.assign({}, A.NotifPelapor, {
        allUrl: 'notifikasi.html',
        itemHref: function (item) { return 'daftar_laporan.html?laporan=' + encodeURIComponent(item.id_pengaduan); },
      });
    }
    if (sesi.peran === 'Verifikator') {
      return buatAdapterVerifikator();
    }
    return null;
  }

  /* ------------------------- pembuat elemen DOM aman ------------------------- */
  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
  }

  function buatSkeleton(jumlah) {
    const frag = document.createDocumentFragment();
    for (let i = 0; i < jumlah; i++) {
      const row = el('div', 'notif-widget-item notif-widget-skeleton');
      row.setAttribute('aria-hidden', 'true');
      const ic = el('span', 'notif-icon tone-neutral');
      const body = el('span', 'notif-body');
      body.append(
        el('span', 'report-skeleton-line medium'),
        el('span', 'report-skeleton-line short')
      );
      row.append(ic, body);
      frag.append(row);
    }
    return frag;
  }

  function buatStateKosong(teks) {
    return el('div', 'notif-widget-empty', teks);
  }

  function buatStateError(pesan, onRetry) {
    const wrap = el('div', 'notif-widget-error');
    const msg = el('p', 'notif-widget-error-text', pesan || 'Gagal memuat notifikasi.');
    const btn = el('button', 'btn btn-ghost notif-widget-retry', 'Coba lagi');
    btn.type = 'button';
    btn.addEventListener('click', onRetry);
    wrap.append(msg, btn);
    return wrap;
  }

  function buatElemenItem(item, adapter, compact, onItemClick) {
    const unread = !adapter.isRead(item.id);
    const t = adapter.getTampilan(item.tipe);

    const link = el('a', 'notif-item notif-widget-item' + (unread ? ' unread' : '') + (compact ? ' is-compact' : ''));
    link.href = adapter.itemHref(item);
    link.dataset.notifId = String(item.id);

    const iconWrap = el('span', 'notif-icon tone-' + t.warna);
    iconWrap.setAttribute('aria-hidden', 'true');
    const icon = el('i', 'fa-solid ' + t.ikon);
    iconWrap.append(icon);

    const body = el('span', 'notif-body');

    const titleRow = el('span', 'notif-title');
    titleRow.append(el('span', 'notif-title-text', item.judul || 'Notifikasi'));
    if (unread) {
      const dot = el('span', 'notif-dot');
      dot.setAttribute('role', 'img');
      dot.setAttribute('aria-label', 'Belum dibaca');
      titleRow.append(dot);
    }
    body.append(titleRow);

    const ringkas = item.pesan || item.laporan;
    if (ringkas) {
      body.append(el('span', 'notif-text', ringkas));
    }

    const meta = el('span', 'notif-meta');
    const waktuEl = el('span', 'notif-time', waktuRelatif(item.waktu));
    waktuEl.title = A.tanggalJam(item.waktu);

    meta.append(
      document.createTextNode('#' + item.id_pengaduan + ' · ' + (item.lokasi || '-') + ' · '),
      waktuEl
    );
    body.append(meta);

    link.append(iconWrap, body);
    link.addEventListener('click', function () {
      adapter.markRead(item.id);
      if (typeof onItemClick === 'function') onItemClick(item);
    });
    return link;
  }

  function renderDaftar(container, state, adapter, compact, onItemClick) {
    container.replaceChildren();
    if (state.loading && !state.loaded) {
      container.append(buatSkeleton(3));
      return;
    }
    if (state.error && !state.loaded) {
      container.append(buatStateError('Gagal memuat notifikasi. Periksa koneksi lalu coba lagi.', adapter.refresh));
      return;
    }
    const terbaru = state.items.slice(0, MAKS_ITEM);
    if (!terbaru.length) {
      container.append(buatStateKosong('Belum ada notifikasi.'));
      return;
    }
    const frag = document.createDocumentFragment();
    terbaru.forEach(function (item) {
      frag.append(buatElemenItem(item, adapter, compact, onItemClick));
    });
    container.append(frag);
  }

  /* ------------------------- init UI ------------------------- */
  function init() {
    const adapter = pilihAdapter();
    if (!adapter) return;

    const bellWrap = document.getElementById('notifBellWrap');
    const widgetCard = document.getElementById('dashboardNotifWidget');
    if (!bellWrap && !widgetCard) return;

    let bellBtn = null;
    let bellBadge = null;
    let dropdown = null;
    let dropdownList = null;
    let dropdownMarkAll = null;

    if (bellWrap) {
      bellWrap.replaceChildren();

      bellBtn = el('button', 'notif-bell-btn');
      bellBtn.type = 'button';
      bellBtn.id = 'btnNotifBell';
      bellBtn.setAttribute('aria-label', 'Buka notifikasi');
      bellBtn.setAttribute('aria-controls', 'notifDropdownPanel');
      bellBtn.setAttribute('aria-expanded', 'false');

      const svgNS = 'http://www.w3.org/2000/svg';
      const bellSvg = document.createElementNS(svgNS, 'svg');
      bellSvg.setAttribute('width', '18');
      bellSvg.setAttribute('height', '18');
      bellSvg.setAttribute('viewBox', '0 0 24 24');
      bellSvg.setAttribute('fill', 'none');
      bellSvg.setAttribute('stroke', 'currentColor');
      bellSvg.setAttribute('stroke-width', '2');
      bellSvg.setAttribute('stroke-linecap', 'round');
      bellSvg.setAttribute('stroke-linejoin', 'round');
      bellSvg.setAttribute('aria-hidden', 'true');
      const p1 = document.createElementNS(svgNS, 'path');
      p1.setAttribute('d', 'M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9');
      const p2 = document.createElementNS(svgNS, 'path');
      p2.setAttribute('d', 'M13.73 21a2 2 0 0 1-3.46 0');
      bellSvg.append(p1, p2);
      bellBtn.append(bellSvg);

      bellBadge = el('span', 'notif-bell-badge hidden');
      bellBadge.id = 'notifBellBadge';
      bellBadge.setAttribute('aria-live', 'polite');
      bellBtn.append(bellBadge);

      dropdown = el('div', 'notif-dropdown hidden');
      dropdown.id = 'notifDropdownPanel';
      dropdown.setAttribute('role', 'region');
      dropdown.setAttribute('aria-label', 'Notifikasi terbaru');

      const head = el('div', 'notif-dropdown-header');
      head.append(el('span', 'notif-dropdown-title', 'Notifikasi Terbaru'));

      dropdownList = el('div', 'notif-dropdown-list');

      const foot = el('div', 'notif-dropdown-footer');
      dropdownMarkAll = el('button', 'notif-dropdown-action', 'Tandai semua dibaca');
      dropdownMarkAll.type = 'button';
      dropdownMarkAll.disabled = true;
      dropdownMarkAll.addEventListener('click', function () {
        adapter.markAllRead();
      });

      const linkAll = el('a', 'notif-dropdown-link', 'Lihat semua notifikasi');
      linkAll.href = adapter.allUrl;

      foot.append(dropdownMarkAll, linkAll);
      dropdown.append(head, dropdownList, foot);
      bellWrap.append(bellBtn, dropdown);

      const setOpen = function (open) {
        dropdown.classList.toggle('hidden', !open);
        bellBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        bellBtn.classList.toggle('is-open', open);
        if (open) adapter.refresh();
      };

      bellBtn.addEventListener('click', function (e) {
        e.stopPropagation();
        setOpen(dropdown.classList.contains('hidden'));
      });

      dropdown.addEventListener('click', function (e) {
        e.stopPropagation();
      });

      document.addEventListener('click', function (e) {
        if (!bellWrap.contains(e.target)) setOpen(false);
      });

      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !dropdown.classList.contains('hidden')) {
          setOpen(false);
          bellBtn.focus();
        }
      });
    }

    let cardBadge = null;
    let cardList = null;

    if (widgetCard) {
      widgetCard.replaceChildren();

      const header = el('div', 'card-header notif-widget-header');
      const titleGroup = el('div', 'notif-widget-title-group');

      const titleRow = el('div', 'notif-widget-title-row');
      const h2 = el('h2', 'card-title', 'Notifikasi Terbaru');
      h2.id = 'dashboard-notif-title';
      cardBadge = el('span', 'notif-widget-unread hidden');
      titleRow.append(h2, cardBadge);

      const subtitle = el(
        'p',
        'card-subtitle',
        sesi.peran === 'Verifikator'
          ? 'Laporan terbaru yang menunggu verifikasi.'
          : 'Kabar terbaru terkait laporan kerusakanmu.'
      );
      titleGroup.append(titleRow, subtitle);

      const seeAll = el('a', 'btn btn-ghost notif-widget-all', 'Lihat semua');
      seeAll.href = adapter.allUrl;

      header.append(titleGroup, seeAll);

      cardList = el('div', 'notif-list notif-widget-list');
      cardList.setAttribute('aria-live', 'polite');

      widgetCard.append(header, cardList);
    }

    adapter.subscribe(function (state) {
      if (bellBadge) {
        bellBadge.textContent = state.unread > 9 ? '9+' : String(state.unread);
        bellBadge.classList.toggle('hidden', state.unread === 0);
      }
      if (dropdownMarkAll) {
        dropdownMarkAll.disabled = state.unread === 0;
      }
      if (dropdownList) {
        renderDaftar(dropdownList, state, adapter, true, function () {
          if (dropdown) {
            dropdown.classList.add('hidden');
            if (bellBtn) {
              bellBtn.setAttribute('aria-expanded', 'false');
              bellBtn.classList.remove('is-open');
            }
          }
        });
      }
      if (cardBadge) {
        cardBadge.textContent = state.unread + ' belum dibaca';
        cardBadge.classList.toggle('hidden', state.unread === 0);
      }
      if (cardList) {
        renderDaftar(cardList, state, adapter, false);
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
})();
