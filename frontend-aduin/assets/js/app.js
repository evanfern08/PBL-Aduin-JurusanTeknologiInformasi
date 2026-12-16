// sudah ada php mailernya
/**
 * app.js - ADUIN: fungsi global semua halaman
 * (sidebar responsif, login, registrasi, profil di sidebar, halaman Pengaturan).
 * Membutuhkan config.js dan api.js dimuat lebih dulu.
 */
(function () {
  'use strict';

  const A = window.ADUIN;
  const API = A.API;
  const countUpFrames = new WeakMap();

  A.animateCountUp = function (element, value, suffix) {
    if (!element) return;
    const target = Number(value);
    if (!Number.isFinite(target)) throw new TypeError('Nilai count-up harus berupa angka.');

    const frame = countUpFrames.get(element);
    if (frame) cancelAnimationFrame(frame);

    const akhir = Math.round(target);
    const akhiran = suffix || '';
    const mulai = performance.now();
    const durasi = 900;
    const animasikan = (waktu) => {
      const progress = Math.min((waktu - mulai) / durasi, 1);
      const easing = 1 - Math.pow(1 - progress, 3);
      element.textContent = String(Math.round(akhir * easing)) + akhiran;
      if (progress < 1) {
        countUpFrames.set(element, requestAnimationFrame(animasikan));
      } else {
        countUpFrames.delete(element);
        element.textContent = String(akhir) + akhiran;
      }
    };

    countUpFrames.set(element, requestAnimationFrame(animasikan));
  };

  A.formatJudul = function (judul) {
    const raw = String(judul == null ? '' : judul);
    const pemisah = raw.indexOf(': ');
    if (pemisah === -1) return A.escapeHtml(raw);
    return '<span class="judul-kategori">' + A.escapeHtml(raw.slice(0, pemisah + 1)) +
      '</span> <span class="judul-isi">' + A.escapeHtml(raw.slice(pemisah + 2)) + '</span>';
  };

  /* ==========================================================================
     1. SIDEBAR RESPONSIF (HAMBURGER)
     ========================================================================== */
  function initResponsiveSidebar() {
    const sidebar = document.querySelector('.sidebar-blue');
    const mainContent = document.querySelector('.main-content');
    if (!sidebar || !mainContent) return;

    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'sidebar-toggle';
    toggle.setAttribute('aria-label', 'Buka menu navigasi');
    toggle.setAttribute('aria-controls', 'primary-sidebar');
    toggle.setAttribute('aria-expanded', 'false');
    toggle.innerHTML = '<span></span><span></span><span></span>';
    sidebar.id = 'primary-sidebar';

    const backdrop = document.createElement('button');
    backdrop.type = 'button';
    backdrop.className = 'sidebar-backdrop';
    backdrop.setAttribute('aria-label', 'Tutup menu navigasi');
    backdrop.tabIndex = -1;

    document.body.append(backdrop);
    const header = mainContent.querySelector('.content-header, .page-header');
    if (header) header.prepend(toggle);
    else document.body.append(toggle);
    if (!mainContent.querySelector('.content-header')) mainContent.classList.add('has-sidebar-toggle');

    const closeMenu = () => {
      sidebar.classList.remove('is-open');
      document.body.classList.remove('sidebar-open');
      toggle.setAttribute('aria-expanded', 'false');
      toggle.setAttribute('aria-label', 'Buka menu navigasi');
    };
    const openMenu = () => {
      sidebar.classList.add('is-open');
      document.body.classList.add('sidebar-open');
      toggle.setAttribute('aria-expanded', 'true');
      toggle.setAttribute('aria-label', 'Tutup menu navigasi');
    };

    toggle.addEventListener('click', () => (sidebar.classList.contains('is-open') ? closeMenu() : openMenu()));
    backdrop.addEventListener('click', closeMenu);
    sidebar.addEventListener('click', (e) => { if (e.target.closest('a')) closeMenu(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeMenu(); });
    window.matchMedia('(min-width: 993px)').addEventListener('change', closeMenu);
  }

  /* ==========================================================================
     2. TOGGLE PASSWORD
     ========================================================================== */
  function initPasswordToggles() {
    document.querySelectorAll('.toggle-password-btn').forEach((btn) => {
      if (btn.dataset.bound === 'true') return;
      btn.dataset.bound = 'true';
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const input = document.getElementById(btn.getAttribute('data-target'));
        if (!input) return;
        const eye = btn.querySelector('.eye-icon');
        const eyeOff = btn.querySelector('.eye-off-icon');
        const tampil = input.type === 'password';
        input.type = tampil ? 'text' : 'password';
        if (eye) eye.classList.toggle('hidden', tampil);
        if (eyeOff) eyeOff.classList.toggle('hidden', !tampil);
      });
    });
  }

  /* ==========================================================================
     3. PROFIL DI SIDEBAR + TOMBOL KELUAR (semua halaman setelah login)
     ========================================================================== */
  function setAvatar(el, session) {
    if (!el) return;
    if (session.foto_user) {
      el.innerHTML = '<img src="' + A.escapeHtml(A.fileUrl(session.foto_user)) + '" alt="' + A.escapeHtml(session.nama) + '" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;">';
    } else {
      el.textContent = A.inisial(session.nama);
    }
  }

  function terapkanProfilSidebar() {
    const s = A.getSession();
    if (!s) return;
    document.querySelectorAll('.sidebar-user-name, [data-profile-name]').forEach((el) => { el.textContent = s.nama; });
    document.querySelectorAll('.sidebar-user-role').forEach((el) => { el.textContent = s.jabatan || s.peran; });
    document.querySelectorAll('[data-profile-first-name]').forEach((el) => { el.textContent = String(s.nama).trim().split(/\s+/)[0]; });
    document.querySelectorAll('.user-avatar-sm, [data-profile-initials]').forEach((el) => setAvatar(el, s));
  }

  function initLogout() {
    document.querySelectorAll('.btn-logout').forEach((btn) => {
      btn.addEventListener('click', () => A.clearSession());
    });
  }

  /* ==========================================================================
     4. LOGIN & REGISTRASI
     ========================================================================== */
  function tampilkanAlert(pesan) {
    const box = document.getElementById('alertBox');
    if (box) { box.textContent = pesan; box.classList.remove('hidden'); }
    else A.showToast(pesan, 'error');
  }

  function setLoading(form, loading, teks) {
    const btn = form.querySelector('button[type="submit"]');
    if (!btn) return;
    const span = btn.querySelector('span') || btn;
    if (loading) { btn.dataset.label = span.textContent; span.textContent = teks || 'Memproses...'; btn.disabled = true; }
    else { span.textContent = btn.dataset.label || span.textContent; btn.disabled = false; }
  }

  function initAuthForms() {
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
      // Sudah login? langsung ke dashboard.
      const sesi = A.getSession();
      if (sesi && A.HOME[sesi.peran]) { window.location.replace(A.ROOT + A.HOME[sesi.peran]); return; }

      loginForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = document.getElementById('loginId').value.trim();
        const password = document.getElementById('loginPassword').value;
        if (!id || !password) { tampilkanAlert('Semua kolom wajib diisi.'); return; }

        setLoading(loginForm, true, 'Masuk...');
        try {
          const profil = await API.post('auth/login.php', { id: id, password: password });
          const s = A.saveSession(profil);
          A.showToast('Login berhasil sebagai ' + s.peran + '!', 'success');
          setTimeout(() => { window.location.href = A.ROOT + A.HOME[s.peran]; }, 500);
        } catch (err) {
          if (err.status === 403 && err.data && err.data.perlu_verifikasi) {
            sessionStorage.setItem('aduin_pending_email', err.data.email);
            API.post('auth/otp.php', { aksi: 'kirim', email: err.data.email }).catch(function () {});
            window.location.href = 'register.html#otp';
            return;
          }
          tampilkanAlert(err.message);
          setLoading(loginForm, false);
        }
      });
    }

    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
      const otpForm = document.getElementById('otpForm');
      const PENDING_KEY = 'aduin_pending_email';
      let timerJeda = null;

      function mulaiJeda(detik) {
        const btn = document.getElementById('otpKirimUlang');
        clearInterval(timerJeda);
        let sisa = detik;
        btn.disabled = true; btn.textContent = 'Kirim ulang (' + sisa + 's)';
        timerJeda = setInterval(() => {
          sisa--;
          if (sisa <= 0) { clearInterval(timerJeda); btn.disabled = false; btn.textContent = 'Kirim ulang'; }
          else btn.textContent = 'Kirim ulang (' + sisa + 's)';
        }, 1000);
      }

      function tampilkanOtp(email) {
        sessionStorage.setItem(PENDING_KEY, email);
        document.getElementById('otpEmailLabel').textContent = email;
        registerForm.classList.add('hidden');
        otpForm.classList.remove('hidden');
        document.getElementById('alertBox').classList.add('hidden');
        document.getElementById('otpKode').focus();
        mulaiJeda(60);
      }

      registerForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const data = {
          nama: document.getElementById('regNama').value.trim(),
          role: document.getElementById('regRole').value,
          id: document.getElementById('regId').value.trim(),
          email: document.getElementById('regEmail').value.trim(),
          password: document.getElementById('regPassword').value,
        };
        if (!data.nama || !data.id || !data.email || !data.password) { tampilkanAlert('Semua kolom wajib diisi.'); return; }
        if (data.password.length < 8) { tampilkanAlert('Password minimal 8 karakter.'); return; }

        setLoading(registerForm, true, 'Mendaftar...');
        try {
          await API.post('auth/register.php', data);              // register.php TIDAK diubah
          try { await API.post('auth/otp.php', { aksi: 'kirim', email: data.email }); }
          catch (e2) { A.showToast('Email gagal dikirim, tekan "Kirim ulang".', 'error'); }
          setLoading(registerForm, false);
          tampilkanOtp(data.email);
        } catch (err) {
          tampilkanAlert(err.message);
          setLoading(registerForm, false);
        }
      });

      otpForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const kode = document.getElementById('otpKode').value.replace(/\D/g, '');
        if (kode.length !== 6) { tampilkanAlert('Masukkan 6 digit kode OTP.'); return; }
        setLoading(otpForm, true, 'Memeriksa...');
        try {
          await API.post('auth/otp.php', { aksi: 'verifikasi', email: sessionStorage.getItem(PENDING_KEY), kode: kode });
          sessionStorage.removeItem(PENDING_KEY);
          A.showToast('Email terverifikasi! Silakan login.', 'success');
          setTimeout(() => { window.location.href = 'login.html'; }, 1000);
        } catch (err) {
          tampilkanAlert(err.message);
          setLoading(otpForm, false);
        }
      });

      document.getElementById('otpKirimUlang').addEventListener('click', async () => {
        try {
          await API.post('auth/otp.php', { aksi: 'kirim', email: sessionStorage.getItem(PENDING_KEY) });
          A.showToast('Kode baru telah dikirim.', 'success');
          mulaiJeda(60);
        } catch (err) { tampilkanAlert(err.message); }
      });

      if (location.hash === '#otp' && sessionStorage.getItem(PENDING_KEY)) {
        tampilkanOtp(sessionStorage.getItem(PENDING_KEY));
      }
    }
  }

  /* ==========================================================================
     5. HALAMAN PENGATURAN
     ========================================================================== */
  const MENU = {
    Pelapor: [
      ['Dashboard', 'pelapor/index.html', 'fa-solid fa-border-all'],
      ['Buat Laporan', 'pelapor/laporan.html', 'fa-solid fa-plus'],
      ['Daftar Laporan', 'pelapor/daftar_laporan.html', 'fa-solid fa-clipboard-list'],
      ['Notifikasi', 'pelapor/notifikasi.html', 'fa-solid fa-bell'],
      ['Pengaturan', 'pengaturan.html', 'fa-solid fa-gear'],
    ],
    Verifikator: [
      ['Dashboard', 'verifikator/index.html', 'fa-solid fa-border-all'],
      ['Daftar Laporan', 'verifikator/riwayat.html', 'fa-solid fa-clipboard-list'],
      ['Diteruskan ke Pusat', 'verifikator/laporan_pusat.html', 'fa-solid fa-paper-plane'],
      ['Statistik', 'verifikator/statistik.html', 'fa-solid fa-chart-simple'],
      ['Kelola Teknisi', 'verifikator/kelola_teknisi.html', 'fa-solid fa-users'],
      ['Kelola Sarpras', 'verifikator/kelola_sarpras.html', 'fa-solid fa-warehouse'],
      ['Pengaturan', 'pengaturan.html', 'fa-solid fa-gear'],
    ],
    Teknisi: [
      ['Dashboard', 'teknisi/index.html', 'fa-solid fa-border-all'],
      ['Daftar Tugas', 'teknisi/daftar-tugas.html', 'fa-solid fa-list-check'],
      ['Daftar Laporan', 'teknisi/riwayat.html', 'fa-solid fa-clipboard-list'],
      ['Pengaturan', 'pengaturan.html', 'fa-solid fa-gear'],
    ],
    'Super Admin': [
      ['Dashboard', 'superadmin/dashboard.html', 'fa-solid fa-border-all'],
      ['Kelola Akun', 'superadmin/akun.html', 'fa-solid fa-users-gear'],
      ['Data Master', 'superadmin/master-data.html', 'fa-solid fa-database'],
      ['Data Explorer', 'superadmin/data-explorer.html', 'fa-solid fa-table'],
      ['Audit Log', 'superadmin/audit-log.html', 'fa-solid fa-clock-rotate-left'],
      ['Pengaturan', 'pengaturan.html', 'fa-solid fa-gear'],
    ],
  };

  async function initPengaturanPage() {
    const nav = document.getElementById('sidebarNav');
    if (!nav) return;

    let s = A.getSession();
    const peran = s.peran;

    nav.innerHTML = MENU[peran].map(([judul, link, ikon]) =>
      '<a href="' + link + '" class="nav-link ' + (judul === 'Pengaturan' ? 'active' : '') + '"><i class="' + ikon + '"></i><span>' + judul + '</span></a>'
    ).join('');
    const brand = document.querySelector('.sidebar-brand');
    if (brand) brand.href = A.HOME[peran];

    const roleClass = {
      Pelapor: 'role-pelapor',
      Verifikator: 'role-verifikator',
      Teknisi: 'role-teknisi',
      'Super Admin': 'role-superadmin',
    }[peran] || 'role-pelapor';
    const setText = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v || '–'; };
    const avatarEls = ['sidebarAvatar', 'profileAvatar'].map((id) => document.getElementById(id)).filter(Boolean);
    avatarEls.forEach((el) => el.classList.add(roleClass));

    function render(p) {
      setText('sidebarName', p.nama);
      setText('sidebarRole', p.jabatan);
      setText('profileName', p.nama);
      const awalan = p.role === 'mahasiswa' ? 'NIM ' : p.role === 'teknisi' ? 'ID ' : 'NIP ';
      setText('profileId', p.identitas ? awalan + p.identitas : '–');
      setText('profileRoleBadge', p.jabatan);
      setText('profileEmail', p.email);
      setText('breadcrumbRole', peran);
      avatarEls.forEach((el) => setAvatar(el, p));
    }
    render(s);

    // Segarkan data profil dari server
    try {
      const p = await API.get('auth/profil.php', { id_user: s.id_user });
      s = A.saveSession(p);
      render(s);
    } catch (err) {
      A.showToast(err.message, 'error');
    }

    const avatarInput = document.getElementById('avatarUploadInput');
    if (avatarInput) {
      avatarInput.addEventListener('change', async (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file) return;
        if (!file.type.startsWith('image/')) { A.showToast('File harus berupa gambar (PNG/JPG).', 'error'); return; }
        if (file.size > 10 * 1024 * 1024) { A.showToast('Ukuran gambar maksimal 10MB.', 'error'); return; }
        try {
          const kecil = await A.kompresGambar(file, 800, 0.85);
          const fd = new FormData();
          fd.append('id_user', s.id_user);
          fd.append('foto', kecil, kecil.name);
          const hasil = await API.post('auth/foto_profil.php', fd);
          s = A.saveSession(Object.assign({}, s, { foto_user: hasil.foto_user }));
          render(s);
          A.showToast('Foto profil berhasil diperbarui!', 'success');
        } catch (err) {
          A.showToast(err.message, 'error');
        } finally {
          avatarInput.value = '';
        }
      });
    }

    const btnLogout = document.getElementById('btnLogout');
    if (btnLogout) btnLogout.addEventListener('click', () => A.clearSession());

    const form = document.getElementById('formUbahPassword');
    if (form) {
      const alertBox = document.getElementById('passwordAlert');
      const tampil = (pesan, ok) => {
        if (!alertBox) { A.showToast(pesan, ok ? 'success' : 'error'); return; }
        alertBox.textContent = pesan;
        alertBox.style.display = 'block';
        alertBox.style.background = ok ? '#ecfdf5' : '#fef2f2';
        alertBox.style.borderColor = ok ? '#bbf7d0' : '#fecaca';
        alertBox.style.color = ok ? '#065f46' : '#991b1b';
        setTimeout(() => { alertBox.style.display = 'none'; }, 4500);
      };
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const lama = document.getElementById('oldPassword').value;
        const baru = document.getElementById('newPassword').value;
        const konfirmasi = document.getElementById('confirmPassword').value;
        if (!lama || !baru || !konfirmasi) return tampil('Semua kolom kata sandi wajib diisi.', false);
        if (baru.length < 8) return tampil('Kata sandi baru minimal 8 karakter.', false);
        if (baru !== konfirmasi) return tampil('Konfirmasi kata sandi baru tidak cocok.', false);
        try {
          await API.post('auth/ubah_password.php', { id_user: s.id_user, password_lama: lama, password_baru: baru });
          tampil('Kata sandi berhasil diperbarui dengan aman!', true);
          A.showToast('Kata sandi berhasil diubah.', 'success');
          form.reset();
        } catch (err) {
          tampil(err.message, false);
        }
      });
    }
  }

  /* ==========================================================================
     6. LIGHTBOX GALERI FOTO BERSAMA
     ========================================================================== */
  const lightboxState = {
    fotos: [],
    index: 0,
    el: null,
    prevOverflow: '',
    triggerEl: null,
    touchStartX: null
  };
  window._lightboxGalleries = window._lightboxGalleries || {};

  function normalizeLightboxItems(daftarFoto) {
    if (!Array.isArray(daftarFoto)) return [];
    return daftarFoto
      .map((item) => {
        if (typeof item === 'string') {
          const url = item.trim();
          return url ? { url: A.fileUrl(url), caption: 'Foto' } : null;
        }
        if (item && typeof item === 'object' && item.url) {
          return {
            url: A.fileUrl(String(item.url).trim()),
            caption: item.caption ? String(item.caption) : 'Foto'
          };
        }
        return null;
      })
      .filter(Boolean);
  }

  function ensureLightboxEl() {
    let box = document.getElementById('foto-lightbox');
    if (!box) {
      box = document.createElement('div');
      box.id = 'foto-lightbox';
      box.className = 'gallery-lightbox hidden';
      box.setAttribute('role', 'dialog');
      box.setAttribute('aria-modal', 'true');
      box.setAttribute('aria-label', 'Galeri foto');
      document.body.appendChild(box);
    }
    return box;
  }

  function renderLightbox() {
    const box = lightboxState.el;
    if (!box) return;
    const fotos = lightboxState.fotos;
    const total = fotos.length;
    if (!total) return;
    const i = lightboxState.index;
    const current = fotos[i];
    const esc = A.escapeHtml;

    let dots = '';
    if (total > 1) {
      for (let d = 0; d < total; d++) {
        dots += '<button type="button" class="gallery-lightbox-dot' + (d === i ? ' active' : '') +
          '" data-dot-index="' + d + '" aria-label="Foto ' + (d + 1) + '"></button>';
      }
    }

    box.innerHTML =
      '<button type="button" class="gallery-lightbox-close" id="lightbox-close" aria-label="Tutup galeri">&times;</button>' +
      '<div class="gallery-lightbox-stage" id="lightbox-stage">' +
        (total > 1 ? '<button type="button" class="gallery-nav-btn gallery-nav-prev" id="lightbox-prev" aria-label="Foto sebelumnya">&#10094;</button>' : '') +
        '<div class="gallery-lightbox-status" id="lightbox-status">Memuat foto...</div>' +
        '<img class="gallery-lightbox-img hidden" id="lightbox-img" src="' + esc(current.url) + '" alt="' + esc(current.caption) + '">' +
        (total > 1 ? '<button type="button" class="gallery-nav-btn gallery-nav-next" id="lightbox-next" aria-label="Foto berikutnya">&#10095;</button>' : '') +
      '</div>' +
      '<p class="gallery-lightbox-caption" id="lightbox-caption"></p>' +
      (total > 1 ? '<div class="gallery-lightbox-dots">' + dots + '</div>' : '');

    const captionEl = box.querySelector('#lightbox-caption');
    if (captionEl) {
      captionEl.textContent = current.caption + ' (' + (i + 1) + '/' + total + ')';
    }

    const imgEl = box.querySelector('#lightbox-img');
    const statusEl = box.querySelector('#lightbox-status');
    if (imgEl && statusEl) {
      imgEl.onload = () => {
        statusEl.classList.add('hidden');
        imgEl.classList.remove('hidden');
      };
      imgEl.onerror = () => {
        statusEl.textContent = 'Foto tidak dapat dimuat';
        statusEl.classList.remove('hidden');
        imgEl.classList.add('hidden');
      };
    }

    const closeBtn = box.querySelector('#lightbox-close');
    if (closeBtn) {
      closeBtn.onclick = tutupLightbox;
      closeBtn.focus();
    }
    const prevBtn = box.querySelector('#lightbox-prev');
    const nextBtn = box.querySelector('#lightbox-next');
    if (prevBtn) prevBtn.onclick = () => lightboxNav(-1);
    if (nextBtn) nextBtn.onclick = () => lightboxNav(1);

    box.querySelectorAll('.gallery-lightbox-dot').forEach((dot) => {
      dot.onclick = () => {
        lightboxState.index = parseInt(dot.dataset.dotIndex, 10) || 0;
        renderLightbox();
      };
    });

    const stage = box.querySelector('#lightbox-stage');
    if (stage) {
      stage.ontouchstart = (e) => {
        if (e.touches && e.touches.length === 1) {
          lightboxState.touchStartX = e.touches[0].clientX;
        }
      };
      stage.ontouchend = (e) => {
        if (lightboxState.touchStartX === null || !e.changedTouches || !e.changedTouches.length) return;
        const dx = e.changedTouches[0].clientX - lightboxState.touchStartX;
        lightboxState.touchStartX = null;
        if (Math.abs(dx) > 40 && total > 1) {
          lightboxNav(dx < 0 ? 1 : -1);
        }
      };
    }

    box.onclick = (e) => {
      if (e.target === box) tutupLightbox();
    };
  }

  function lightboxNav(delta) {
    const total = lightboxState.fotos.length;
    if (total <= 1) return;
    lightboxState.index = (lightboxState.index + delta + total) % total;
    renderLightbox();
  }

  function lightboxKeyHandler(e) {
    if (e.key === 'Escape') {
      e.preventDefault();
      e.stopPropagation();
      tutupLightbox();
    } else if (e.key === 'ArrowLeft') {
      e.preventDefault();
      lightboxNav(-1);
    } else if (e.key === 'ArrowRight') {
      e.preventDefault();
      lightboxNav(1);
    }
  }

  function tutupLightbox() {
    const box = document.getElementById('foto-lightbox');
    if (box) box.classList.add('hidden');
    document.body.style.overflow = lightboxState.prevOverflow || '';
    document.removeEventListener('keydown', lightboxKeyHandler, true);
    if (lightboxState.triggerEl && typeof lightboxState.triggerEl.focus === 'function') {
      lightboxState.triggerEl.focus();
    }
    lightboxState.triggerEl = null;
  }

  function bukaLightbox(daftarFoto, indexAwal) {
    const fotos = normalizeLightboxItems(daftarFoto);
    if (!fotos.length) return;
    const box = ensureLightboxEl();
    lightboxState.fotos = fotos;
    lightboxState.index = Math.max(0, Math.min(parseInt(indexAwal, 10) || 0, fotos.length - 1));
    lightboxState.el = box;
    lightboxState.triggerEl = document.activeElement;
    lightboxState.prevOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    box.classList.remove('hidden');
    renderLightbox();
    document.removeEventListener('keydown', lightboxKeyHandler, true);
    document.addEventListener('keydown', lightboxKeyHandler, true);
  }

  A.registerLightboxGroup = function (groupId, daftarFoto) {
    if (!groupId) return;
    window._lightboxGalleries[groupId] = normalizeLightboxItems(daftarFoto);
  };

  document.addEventListener('click', (e) => {
    const trigger = e.target.closest('[data-lightbox-group]');
    if (!trigger) return;
    const groupId = trigger.getAttribute('data-lightbox-group');
    const items = window._lightboxGalleries[groupId];
    if (!items || !items.length) return;
    e.preventDefault();
    e.stopPropagation();
    const idx = parseInt(trigger.getAttribute('data-index') || trigger.getAttribute('data-lightbox-index') || '0', 10) || 0;
    bukaLightbox(items, idx);
  });

  A.bukaLightbox = bukaLightbox;
  A.tutupLightbox = tutupLightbox;
  window.bukaLightbox = bukaLightbox;
  window.tutupLightbox = tutupLightbox;

  /* ==========================================================================
     7. AUTO INIT
     ========================================================================== */
  document.addEventListener('DOMContentLoaded', () => {
    initResponsiveSidebar();
    initPasswordToggles();
    initAuthForms();
    if (A.getSession()) {
      terapkanProfilSidebar();
      initLogout();
    }
    initPengaturanPage();
  });

  A.terapkanProfilSidebar = terapkanProfilSidebar;
})();
