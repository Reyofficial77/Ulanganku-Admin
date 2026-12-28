(function () {
  'use strict';

  var sidebar = document.getElementById('sidebar');
  var backdrop = document.getElementById('sidebar-backdrop');

  function pad(n) { return String(n).padStart(2, '0'); }
  function toIsoDate(date) {
    return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
  }
  function daysFromToday(days) {
    var d = new Date();
    d.setDate(d.getDate() + days);
    return toIsoDate(d);
  }

  function openModal(modal) {
    modal.hidden = false;
    var first = modal.querySelector('input:not([type="hidden"]):not([readonly]), button');
    if (first) first.focus();
  }
  function closeModal(modal) { modal.hidden = true; }
  function closeAllModals() {
    document.querySelectorAll('.modal-backdrop').forEach(closeModal);
  }

  // Tombol pembuka modal (tambah, ubah, cabut)
  document.querySelectorAll('[data-open]').forEach(function (trigger) {
    trigger.addEventListener('click', function () {
      var modal = document.getElementById(trigger.getAttribute('data-open'));
      if (!modal) return;
      var ds = trigger.dataset;

      if (modal.id === 'form-modal') {
        var editing = Boolean(ds.email);
        var emailField = document.getElementById('field-email');
        document.getElementById('form-title').textContent = editing ? 'Ubah akses PRO' : 'Tambah akses PRO';
        emailField.value = ds.email || '';
        emailField.readOnly = editing;
        document.getElementById('field-name').value = ds.name || '';
        document.getElementById('field-expires').value = ds.expires || daysFromToday(30);
      }

      if (modal.id === 'done-modal') {
        document.getElementById('done-email').textContent = ds.email || '';
        document.getElementById('done-order-id').value = ds.orderId || '';
        var credit = ds.kind === 'credit';
        document.getElementById('done-order-kind').value = credit ? 'credit' : 'pro';
        document.getElementById('done-order-source').value = ds.source || 'main';
        document.getElementById('done-description').textContent = credit ? 'Kredit AI akan ditambahkan untuk' : 'Akses PRO akan diaktifkan untuk';
        document.getElementById('done-days-field').style.display = credit || ds.school === '1' ? 'none' : '';
        document.querySelector('#done-modal [name="received_at"]').value = '';
        var planRow = document.getElementById('done-plan-row');
        var planEl = document.getElementById('done-plan');
        if (planRow && planEl) {
          if (ds.plan && ds.plan !== '–') {
            planEl.textContent = ds.plan;
            planRow.hidden = false;
          } else {
            planRow.hidden = true;
          }
        }
        var daysSelect = document.getElementById('done-days');
        if (daysSelect && ds.days) {
          daysSelect.value = ds.days;
        }
      }

      if (modal.id === 'cancel-modal') {
        document.getElementById('cancel-email').textContent = ds.email || '';
        document.getElementById('cancel-order-id').value = ds.orderId || '';
        document.getElementById('cancel-order-kind').value = ds.kind === 'credit' ? 'credit' : 'pro';
        document.getElementById('cancel-order-source').value = ds.source || 'main';
      }

      if (modal.id === 'delete-modal') {
        document.getElementById('delete-email').textContent = ds.email || '';
        document.getElementById('delete-email-input').value = ds.email || '';
      }

      openModal(modal);
    });
  });

  // Tombol tambah akses dari halaman lain kembali ke dashboard, lalu membuka form.
  if (new URLSearchParams(window.location.search).get('open') === 'create-access') {
    var createAccessTrigger = document.querySelector('[data-open="form-modal"]');
    if (createAccessTrigger) createAccessTrigger.click();
  }

  // Chip cepat untuk tanggal kadaluarsa
  document.querySelectorAll('[data-add-days]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      document.getElementById('field-expires').value = daysFromToday(Number(chip.dataset.addDays));
    });
  });
  document.querySelectorAll('[data-set-date]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      document.getElementById('field-expires').value = chip.dataset.setDate;
    });
  });

  // Tutup modal: tombol batal/X, klik latar, dan tombol Escape
  document.querySelectorAll('[data-close]').forEach(function (btn) {
    btn.addEventListener('click', function () { closeModal(btn.closest('.modal-backdrop')); });
  });
  document.querySelectorAll('.modal-backdrop').forEach(function (modal) {
    modal.addEventListener('mousedown', function (event) {
      if (event.target === modal) closeModal(modal);
    });
  });

  // Sidebar di layar kecil
  function setSidebar(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('sidebar-open', open);
    if (backdrop) backdrop.hidden = !open;
  }
  document.querySelectorAll('[data-toggle-sidebar]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      setSidebar(!sidebar.classList.contains('sidebar-open'));
    });
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      closeAllModals();
      setSidebar(false);
    }
  });

  // Notifikasi otomatis hilang
  var toast = document.querySelector('.toast');
  if (toast) setTimeout(function () { toast.remove(); }, 3500);
})();
