/**
 * superadmin/dashboard.js - Halaman Dashboard Super Admin (Fase 1).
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

  async function muatDashboard() {
    const statusEl = document.getElementById('dashboardStatusMsg');

    if (!sesi.token) {
      A.clearSession();
      window.location.replace(A.ROOT + 'login.html');
      return;
    }

    try {
      const data = await A.API.get('superadmin/dashboard.php');
      const akun = (data && data.akun_per_peran) || {};

      setText('metricTotal', akun.total ?? 0);
      setText('metricPelapor', akun.pelapor ?? 0);
      setText('metricVerifikator', akun.verifikator ?? 0);
      setText('metricTeknisi', akun.teknisi ?? 0);
      setText('metricSuperadmin', akun.superadmin ?? 0);
      setText('metricBelumVerif', akun.belum_terverifikasi ?? 0);
      setText('metricNonaktif', akun.nonaktif ?? 0);

      setText(
        'notePelaporDetail',
        'Mahasiswa: ' + (akun.mahasiswa ?? 0) + ' · Dosen: ' + (akun.dosen ?? 0)
      );
      setText(
        'noteNonaktif',
        'Aktif: ' + Math.max(0, Number(akun.total ?? 0) - Number(akun.nonaktif ?? 0)) + ' akun'
      );

      if (statusEl) statusEl.hidden = true;
    } catch (err) {
      if (err && err.status === 401) {
        A.showToast(err.message || 'Sesi Super Admin berakhir. Silakan login ulang.', 'error');
        A.clearSession();
        setTimeout(() => {
          window.location.replace(A.ROOT + 'login.html');
        }, 700);
        return;
      }
      if (statusEl) {
        statusEl.textContent = (err && err.message) || 'Gagal memuat ringkasan sistem.';
        statusEl.hidden = false;
      }
      A.showToast((err && err.message) || 'Gagal memuat dashboard Super Admin.', 'error');
    }
  }

  document.addEventListener('DOMContentLoaded', muatDashboard);
})();
