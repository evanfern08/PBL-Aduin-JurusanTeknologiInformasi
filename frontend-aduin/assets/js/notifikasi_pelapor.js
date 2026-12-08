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
        const dibaca = bacaDibaca();
        items.forEach(function (i) { dibaca.add(i.id); });
        simpanDibaca(dibaca);
        perbaruiBadge();
        renderHalaman();
        A.showToast('Semua notifikasi ditandai sudah dibaca.', 'success');
      });
    }

    list.addEventListener('click', function (e) {
      if (e.target.closest('#btnRetryNotif')) { muat(); return; }
      const a = e.target.closest('a.notif-item');
      if (a) { // tandai dibaca sebelum pindah ke detail laporan
        const dibaca = bacaDibaca();
        dibaca.add(Number(a.dataset.notifId));
        simpanDibaca(dibaca);
        perbaruiBadge();
      }
    });
  }

  /* ------------------------- ambil data ------------------------- */
  async function muat() {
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
      perbaruiBadge();
      renderHalaman();
    } catch (err) {
      console.error('[Notifikasi pelapor] Gagal memuat:', err);
      const list = document.getElementById('notif-list');
      if (list && !sudahMuat) {
        list.innerHTML = '<div class="glass-card text-muted">Gagal memuat notifikasi. ' +
          '<button type="button" class="btn btn-ghost" id="btnRetryNotif">Coba lagi</button></div>';
      }
    }
  }

  function init() {
    pasangBadgeSidebar();
    initHalaman();
    muat();
    setInterval(muat, INTERVAL_MS);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) muat(); });
    window.addEventListener('storage', function (e) { // sinkron antar tab
      if (e.key === KEY_DIBACA) { perbaruiBadge(); renderHalaman(); }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
})();
