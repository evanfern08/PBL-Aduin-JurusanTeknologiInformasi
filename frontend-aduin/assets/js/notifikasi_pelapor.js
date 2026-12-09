/**
 * notifikasi_pelapor.js - Notifikasi status laporan untuk role Pelapor.
 *
 * - Di semua halaman pelapor: memasang badge jumlah notifikasi belum dibaca
 *   pada menu "Notifikasi" di sidebar (diperbarui tiap 60 detik).
 * - Di pelapor/notifikasi.html: menampilkan daftar notifikasi + filter.
 *
 * Status "sudah dibaca" disimpan di localStorage per pengguna (tanpa tabel baru).
 * Membutuhkan config.js, api.js, app.js dimuat lebih dulu.
 */
(function () {
  'use strict';

  const A = window.ADUIN;
  if (!A) return;
  const sesi = A.getSession();
  if (!sesi || sesi.peran !== 'Pelapor') return;

  const API = A.API;
  const esc = A.escapeHtml;
  const KEY_DIBACA = 'aduin_notif_dibaca_' + sesi.id_user;
  const MAKS_TERSIMPAN = 300;
  const INTERVAL_MS = 60000;

  /* tipe dari backend -> ikon, warna, dan grup filter */
  const TAMPILAN = {
    disetujui: { ikon: 'fa-circle-check', warna: 'success', grup: 'disetujui' },
    diproses: { ikon: 'fa-screwdriver-wrench', warna: 'info', grup: 'diproses' },
    revisi: { ikon: 'fa-rotate-left', warna: 'warning', grup: 'diproses' },
    review: { ikon: 'fa-clipboard-check', warna: 'warning', grup: 'diproses' },
    pusat: { ikon: 'fa-paper-plane', warna: 'purple', grup: 'diproses' },
    selesai: { ikon: 'fa-check-double', warna: 'success', grup: 'selesai' },
    ditolak: { ikon: 'fa-circle-exclamation', warna: 'danger', grup: 'dikembalikan' },
    info: { ikon: 'fa-bell', warna: 'neutral', grup: 'lainnya' },
  };

  let items = [];
  let filterAktif = 'semua';
  let sudahMuat = false;
  let sedangMemuat = false;
  let pesanError = '';
  let timerPolling = null;
  const pendengar = new Set();

  function beritahu() {
    const state = ambilState();
    pendengar.forEach(function (fn) {
      try { fn(state); } catch (e) { /* abaikan error listener */ }
    });
  }

  /* ------------------------- status dibaca ------------------------- */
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
    } catch (e) { /* penyimpanan penuh/dinonaktifkan: abaikan */ }
  }

  function jumlahBelumDibaca() {
    const dibaca = bacaDibaca();
    return items.filter(function (i) { return !dibaca.has(i.id); }).length;
  }

  /* ------------------------- badge sidebar ------------------------- */
  function pasangBadgeSidebar() {
    document.querySelectorAll('a.nav-link[href$="notifikasi.html"]').forEach(function (a) {
      if (a.querySelector('[data-notif-badge]')) return;
      const badge = document.createElement('span');
      badge.className = 'nav-badge hidden';
      badge.setAttribute('data-notif-badge', '');
      badge.setAttribute('aria-label', 'notifikasi belum dibaca');
      a.append(badge);
    });
  }

  function perbaruiBadge() {
    const n = jumlahBelumDibaca();
    document.querySelectorAll('[data-notif-badge]').forEach(function (el) {
      el.textContent = n > 99 ? '99+' : String(n);
      el.classList.toggle('hidden', n === 0);
    });
  }

  function tandaiDibaca(id) {
    const numId = Number(id);
    if (!Number.isSafeInteger(numId)) return;
    const dibaca = bacaDibaca();
    if (!dibaca.has(numId)) {
      dibaca.add(numId);
      simpanDibaca(dibaca);
    }
    perbaruiBadge();
    renderHalaman();
    beritahu();
  }

  function tandaiSemuaDibaca(tampilkanToast) {
    const dibaca = bacaDibaca();
    items.forEach(function (i) { dibaca.add(i.id); });
    simpanDibaca(dibaca);
    perbaruiBadge();
    renderHalaman();
    beritahu();
    if (tampilkanToast !== false) {
      A.showToast('Semua notifikasi ditandai sudah dibaca.', 'success');
    }
  }

  function ambilState() {
    return {
      items: items.slice(),
      unread: jumlahBelumDibaca(),
      loading: sedangMemuat,
      loaded: sudahMuat,
      error: pesanError,
    };
  }

  /* ------------------------- halaman notifikasi ------------------------- */
  function cocokFilter(item, dibaca) {
    if (filterAktif === 'semua') return true;
    if (filterAktif === 'belum') return !dibaca.has(item.id);
    return (TAMPILAN[item.tipe] || TAMPILAN.info).grup === filterAktif;
  }

  function kartu(item, dibaca) {
    const t = TAMPILAN[item.tipe] || TAMPILAN.info;
    const baru = !dibaca.has(item.id);
    return '<a class="notif-item' + (baru ? ' unread' : '') + '" data-notif-id="' + item.id +
      '" href="daftar_laporan.html?laporan=' + item.id_pengaduan + '">' +
      '<span class="notif-icon tone-' + t.warna + '" aria-hidden="true"><i class="fa-solid ' + t.ikon + '"></i></span>' +
      '<span class="notif-body">' +
      '<span class="notif-title">' + esc(item.judul) +
      (baru ? '<span class="notif-dot" role="img" aria-label="Belum dibaca"></span>' : '') + '</span>' +
      (item.pesan ? '<span class="notif-text">' + esc(item.pesan) + '</span>' : '') +
      '<span class="notif-meta">#' + item.id_pengaduan + ' · ' + esc(item.laporan) + ' · ' +
      esc(item.lokasi) + ' · ' + esc(A.tanggalJam(item.waktu)) + '</span>' +
      '</span></a>';
  }

  function renderHalaman() {
    const list = document.getElementById('notif-list');
    if (!list) return;

    const dibaca = bacaDibaca();
    const belum = jumlahBelumDibaca();
    const tampil = items.filter(function (i) { return cocokFilter(i, dibaca); });

    const ringkas = document.getElementById('notif-summary');
    if (ringkas) {
      ringkas.textContent = belum ? belum + ' notifikasi belum dibaca.' : 'Semua notifikasi sudah dibaca.';
    }
    const tombol = document.getElementById('btnTandaiSemua');
    if (tombol) tombol.disabled = belum === 0;

    if (tampil.length) {
      list.innerHTML = tampil.map(function (i) { return kartu(i, dibaca); }).join('');
    } else {
      list.innerHTML = '<div class="glass-card text-muted">' +
        (items.length
          ? 'Tidak ada notifikasi untuk filter ini.'
          : 'Belum ada notifikasi. Kabar terbaru tentang laporanmu akan muncul di sini.') + '</div>';
    }
  }

  function initHalaman() {
    const list = document.getElementById('notif-list');
    if (!list) return;
    list.innerHTML = '<div class="glass-card text-muted">Memuat notifikasi...</div>';

    document.querySelectorAll('[data-notif-filter]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.querySelectorAll('[data-notif-filter]').forEach(function (b) {
          b.classList.remove('active');
          b.setAttribute('aria-pressed', 'false');
        });
        btn.classList.add('active');
        btn.setAttribute('aria-pressed', 'true');
        filterAktif = btn.dataset.notifFilter;
        renderHalaman();
      });
    });

    const semua = document.getElementById('btnTandaiSemua');
    if (semua) {
      semua.addEventListener('click', function () {
        tandaiSemuaDibaca(true);
      });
    }

    list.addEventListener('click', function (e) {
      if (e.target.closest('#btnRetryNotif')) { muat(); return; }
      const a = e.target.closest('a.notif-item');
      if (a) { // tandai dibaca sebelum pindah ke detail laporan
        tandaiDibaca(a.dataset.notifId);
      }
    });
  }

  /* ------------------------- ambil data ------------------------- */
  async function muat() {
    sedangMemuat = true;
    pesanError = '';
    beritahu();
    try {
      const data = await API.get('pelapor/notifikasi.php', { id_pelapor: sesi.id_user });
      items = (Array.isArray(data) ? data : [])
        .map(function (d) {
          return {
            id: Number(d.id),
            id_pengaduan: Number(d.id_pengaduan),
            tipe: String(d.tipe || 'info'),
            judul: d.judul,
            pesan: d.pesan,
            laporan: d.laporan,
            lokasi: d.lokasi,
            waktu: d.waktu,
          };
        })
        .filter(function (i) { return Number.isSafeInteger(i.id) && Number.isSafeInteger(i.id_pengaduan) && i.id_pengaduan > 0; });
      sudahMuat = true;
      sedangMemuat = false;
      pesanError = '';
      perbaruiBadge();
      renderHalaman();
      beritahu();
    } catch (err) {
      console.error('[Notifikasi pelapor] Gagal memuat:', err);
      sedangMemuat = false;
      pesanError = err && err.message ? err.message : 'Gagal memuat notifikasi.';
      const list = document.getElementById('notif-list');
      if (list && !sudahMuat) {
        list.innerHTML = '<div class="glass-card text-muted">Gagal memuat notifikasi. ' +
          '<button type="button" class="btn btn-ghost" id="btnRetryNotif">Coba lagi</button></div>';
      }
      beritahu();
    }
  }

  function mulaiPolling() {
    if (timerPolling || document.hidden) return;
    timerPolling = setInterval(muat, INTERVAL_MS);
  }

  function hentikanPolling() {
    if (!timerPolling) return;
    clearInterval(timerPolling);
    timerPolling = null;
  }

  function init() {
    pasangBadgeSidebar();
    initHalaman();
    muat();
    mulaiPolling();
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        hentikanPolling();
      } else {
        muat();
        mulaiPolling();
      }
    });
    window.addEventListener('storage', function (e) { // sinkron antar tab
      if (e.key === KEY_DIBACA) { perbaruiBadge(); renderHalaman(); beritahu(); }
    });
  }

  A.NotifPelapor = {
    getState: ambilState,
    getTampilan: function (tipe) { return TAMPILAN[tipe] || TAMPILAN.info; },
    isRead: function (id) { return bacaDibaca().has(Number(id)); },
    markRead: tandaiDibaca,
    markAllRead: tandaiSemuaDibaca,
    refresh: muat,
    subscribe: function (fn) {
      if (typeof fn !== 'function') return function () {};
      pendengar.add(fn);
      fn(ambilState());
      return function () { pendengar.delete(fn); };
    },
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
})();
