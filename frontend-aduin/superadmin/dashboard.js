/**
 * superadmin/dashboard.js - Halaman Dashboard Super Admin (Fase 2A: baca saja).
 */
(function () {
  'use strict';

  const A = window.ADUIN;
  if (!A) return;

  const sesi = A.getSession();
  if (!sesi || sesi.peran !== 'Super Admin') return;

  const setText = (id, value) => {
    const el = document.getElementById(id);
    if (el) el.textContent = String(value);
  };

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = String(text);
    return node;
  }

  function renderAuditBarisPesan(pesan, isError) {
    const tbody = document.getElementById('auditRecentBody');
    if (!tbody) return;
    const tr = document.createElement('tr');
    const td = el('td', 'text-center', pesan);
    td.colSpan = 5;
    td.style.padding = '28px';
    td.style.color = isError ? 'var(--red)' : 'var(--muted)';
    tr.appendChild(td);
    tbody.replaceChildren(tr);
  }

  function renderAktivitas(list) {
    const tbody = document.getElementById('auditRecentBody');
    if (!tbody) return;
    tbody.replaceChildren();

    if (!Array.isArray(list) || !list.length) {
      renderAuditBarisPesan('Belum ada aktivitas tercatat di audit log.', false);
      return;
    }

    list.forEach((item) => {
      const tr = document.createElement('tr');

      const tdWaktu = el('td', 'cell-meta', A.tanggalJam(item.dibuat_at));
      const tdAdmin = el('td', 'cell-name', item.nama_admin || 'Admin');

      const tdAksi = document.createElement('td');
      tdAksi.appendChild(el('span', 'status-pill status-pill-info', item.aksi || '-'));

      const objekTeks = (item.objek || '-') + (item.id_objek ? ' #' + item.id_objek : '');
      const tdObjek = el('td', null, objekTeks);
      const tdRingkas = el('td', null, item.ringkasan || '-');

      tr.append(tdWaktu, tdAdmin, tdAksi, tdObjek, tdRingkas);
      tbody.appendChild(tr);
    });
  }

  function setLoadingState() {
    const stateBox = document.getElementById('dashboardStateBox');
    if (stateBox) stateBox.classList.add('hidden');
    ['metricTotal', 'metricPelapor', 'metricPetugas', 'metricBelumVerif', 'lapTotal', 'lapMenunggu', 'lapProses', 'lapSelesai'].forEach((id) => {
      setText(id, '…');
    });
    setText('noteAktifNonaktif', 'Memuat data...');
    setText('noteAdminNonaktif', 'Memuat data...');
    renderAuditBarisPesan('Memuat aktivitas terbaru...', false);
  }

  async function muatDashboard() {
    if (!sesi.token) {
      A.clearSession();
      window.location.replace(A.ROOT + 'login.html');
      return;
    }

    const btnRefresh = document.getElementById('btnRefreshDashboard');
    const btnRetry = document.getElementById('btnRetryDashboard');
    if (btnRefresh) btnRefresh.disabled = true;
    if (btnRetry) btnRetry.disabled = true;

    setLoadingState();

    try {
      const data = await A.API.get('superadmin/dashboard.php');
      const akun = (data && data.akun_per_peran) || {};
      const lap = (data && data.laporan_per_status) || {};

      setText('metricTotal', akun.total ?? 0);
      setText('noteAktifNonaktif', 'Aktif: ' + (akun.aktif ?? 0) + ' · Nonaktif: ' + (akun.nonaktif ?? 0));

      setText('metricPelapor', akun.pelapor ?? 0);
      setText('notePelaporDetail', 'Mahasiswa: ' + (akun.mahasiswa ?? 0) + ' · Dosen: ' + (akun.dosen ?? 0));

      const totalPetugas = Number(akun.verifikator ?? 0) + Number(akun.teknisi ?? 0);
      setText('metricPetugas', totalPetugas);
      setText(
        'notePetugasDetail',
        'Verifikator: ' + (akun.verifikator ?? 0) + ' · Teknisi: ' + (akun.teknisi ?? 0) + ' · Admin: ' + (akun.superadmin ?? 0)
      );

      setText('metricBelumVerif', akun.belum_terverifikasi ?? 0);
      setText('noteAdminNonaktif', 'Belum verifikasi email · Nonaktif: ' + (akun.nonaktif ?? 0));

      setText('lapTotal', lap.total ?? 0);
      setText('lapMenunggu', lap.menunggu_verifikasi ?? 0);

      const dalamProses = Number(lap.dalam_perbaikan ?? 0)
        + Number(lap.menunggu_review_hasil ?? 0)
        + Number(lap.diteruskan_ke_pusat ?? 0);
      setText('lapProses', dalamProses);
      setText(
        'noteLapProsesDetail',
        'Perbaikan: ' + (lap.dalam_perbaikan ?? 0)
          + ' · Review: ' + (lap.menunggu_review_hasil ?? 0)
          + ' · Pusat: ' + (lap.diteruskan_ke_pusat ?? 0)
      );

      setText('lapSelesai', lap.selesai ?? 0);
      setText('noteLapAkhirDetail', 'Selesai: ' + (lap.selesai ?? 0) + ' · Ditolak: ' + (lap.ditolak ?? 0));

      renderAktivitas(data && data.aktivitas_terbaru);
    } catch (err) {
      if (err && err.status === 401) {
        A.showToast(err.message || 'Sesi Super Admin berakhir. Silakan login ulang.', 'error');
        A.clearSession();
        setTimeout(() => {
          window.location.replace(A.ROOT + 'login.html');
        }, 700);
        return;
      }

      const pesan = (err && err.message) || 'Gagal memuat ringkasan dashboard.';
      const stateBox = document.getElementById('dashboardStateBox');
      const errMsg = document.getElementById('dashboardErrorMsg');
      if (errMsg) errMsg.textContent = pesan;
      if (stateBox) stateBox.classList.remove('hidden');

      ['metricTotal', 'metricPelapor', 'metricPetugas', 'metricBelumVerif', 'lapTotal', 'lapMenunggu', 'lapProses', 'lapSelesai'].forEach((id) => {
        setText(id, '–');
      });
      setText('noteAktifNonaktif', 'Gagal memuat');
      setText('noteAdminNonaktif', 'Gagal memuat');
      renderAuditBarisPesan('Gagal memuat aktivitas terbaru.', true);
      A.showToast(pesan, 'error');
    } finally {
      if (btnRefresh) btnRefresh.disabled = false;
      if (btnRetry) btnRetry.disabled = false;
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    const btnRefresh = document.getElementById('btnRefreshDashboard');
    const btnRetry = document.getElementById('btnRetryDashboard');
    if (btnRefresh) btnRefresh.addEventListener('click', muatDashboard);
    if (btnRetry) btnRetry.addEventListener('click', muatDashboard);
    muatDashboard();
  });
})();
