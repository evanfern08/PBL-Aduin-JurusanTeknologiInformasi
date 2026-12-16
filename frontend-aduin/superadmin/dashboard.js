/**
 * superadmin/dashboard.js - Halaman Dashboard Super Admin (Fase 2).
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

  function renderAktivitas(list) {
    const box = document.getElementById('auditRecentList');
    if (!box) return;
    box.replaceChildren();

    if (!Array.isArray(list) || !list.length) {
      const p = document.createElement('p');
      p.className = 'text-muted';
      p.style.margin = '0';
      p.style.fontSize = '13px';
      p.textContent = 'Belum ada aktivitas tercatat di audit log.';
      box.appendChild(p);
      return;
    }

    list.forEach((item) => {
      const card = document.createElement('div');
      card.className = 'sa-audit-item';

      const top = document.createElement('div');
      top.className = 'sa-audit-top';

      const badge = document.createElement('span');
      badge.className = 'status-pill status-pill-info';
      badge.textContent = (item.aksi || '-') + (item.id_objek ? ' #' + item.id_objek : '');

      const meta = document.createElement('span');
      meta.className = 'sa-audit-meta';
      meta.textContent = (item.nama_admin || 'Admin') + ' · ' + A.tanggalJam(item.dibuat_at);

      const desc = document.createElement('p');
      desc.className = 'sa-audit-desc';
      desc.textContent = item.ringkasan || '-';

      top.append(badge, meta);
      card.append(top, desc);
      box.appendChild(card);
    });
  }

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
