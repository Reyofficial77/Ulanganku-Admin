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
    var first = modal.querySelector('input:not([type="hidden"]):not([readonly]), select, textarea, button');
    if (first) first.focus();
  }
  function closeModal(modal) { modal.hidden = true; }
  function closeAllModals() {
    document.querySelectorAll('.modal-backdrop').forEach(closeModal);
  }

  function toggleSchoolFields(selectEl, containerEl) {
    if (!selectEl || !containerEl) return;
    containerEl.hidden = selectEl.value !== 'school';
  }

  function selectSchoolPresetBySeats(selectEl, seats, days) {
    if (!selectEl) return;
    var cycle = String(days) === '365' ? 'yearly' : 'monthly';
    var numSeats = Number(seats) || 15;
    var prefix = numSeats >= 70 ? 'school_pro_max_' : numSeats >= 35 ? 'school_pro_medium_' : 'school_pro_starter_';
    var candidate = prefix + cycle;
    if (selectEl.querySelector('option[value="' + candidate + '"]')) {
      selectEl.value = candidate;
    }
  }

  function renderSchoolMembers(planId, members) {
    var listEl = document.getElementById('school-members-list');
    var csrfInput = document.querySelector('#school-member-add-form input[name="csrf"]');
    var csrf = csrfInput ? csrfInput.value : '';
    if (!listEl) return;

    while (listEl.firstChild) {
      listEl.removeChild(listEl.firstChild);
    }

    if (!Array.isArray(members) || members.length === 0) {
      var empty = document.createElement('p');
      empty.className = 'empty-members';
      empty.textContent = 'Belum ada anggota email yang ditambahkan.';
      listEl.appendChild(empty);
      return;
    }

    members.forEach(function (member) {
      var item = document.createElement('div');
      item.className = 'member-item';

      var info = document.createElement('div');
      info.className = 'member-info';

      var emailEl = document.createElement('strong');
      emailEl.textContent = member.email || '';
      info.appendChild(emailEl);

      var meta = document.createElement('small');
      var parts = [];
      if (member.name) parts.push(member.name);
      parts.push(member.registered ? 'Sudah login' : 'Belum login');
      if (member.addedDate) parts.push('Ditambahkan ' + member.addedDate);
      meta.textContent = parts.join(' · ');
      info.appendChild(meta);

      var form = document.createElement('form');
      form.method = 'post';
      form.action = '/dashboard';

      var fields = [
        ['csrf', csrf],
        ['action', 'school_member_remove'],
        ['plan_id', planId],
        ['member_id', member.id || ''],
      ];
      fields.forEach(function (pair) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = pair[0];
        input.value = pair[1];
        form.appendChild(input);
      });

      var btn = document.createElement('button');
      btn.type = 'submit';
      btn.className = 'btn btn-outline btn-sm';
      btn.textContent = 'Cabut';
      form.appendChild(btn);

      item.appendChild(info);
      item.appendChild(form);
      listEl.appendChild(item);
    });
  }

  // Tombol pembuka modal
  document.querySelectorAll('[data-open]').forEach(function (trigger) {
    trigger.addEventListener('click', function () {
      var modal = document.getElementById(trigger.getAttribute('data-open'));
      if (!modal) return;
      var ds = trigger.dataset;

      if (modal.id === 'form-modal') {
        var editing = Boolean(ds.email);
        var emailField = document.getElementById('field-email');
        var tierSelect = document.getElementById('field-tier');
        var schoolFields = document.getElementById('form-school-fields');
        var schoolPlanSelect = document.getElementById('field-school-plan');
        document.getElementById('form-title').textContent = editing ? 'Ubah akses PRO' : 'Tambah akses PRO';
        emailField.value = ds.email || '';
        emailField.readOnly = editing;
        document.getElementById('field-name').value = ds.name || '';
        document.getElementById('field-expires').value = ds.expires || daysFromToday(30);
        if (tierSelect) {
          tierSelect.value = ds.planTier === 'school' ? 'school' : 'individual';
          toggleSchoolFields(tierSelect, schoolFields);
        }
        document.getElementById('field-seats').value = ds.maxSeats || '15';
        document.getElementById('field-school-name').value = ds.schoolName || '';
        selectSchoolPresetBySeats(schoolPlanSelect, ds.maxSeats || '15', '30');
      }

      if (modal.id === 'done-modal') {
        document.getElementById('done-email').textContent = ds.email || '';
        document.getElementById('done-order-id').value = ds.orderId || '';

        var buyerRow = document.getElementById('done-buyer-row');
        var buyerEl = document.getElementById('done-buyer');
        if (buyerRow && buyerEl) {
          var buyerText = [ds.buyer, ds.phone].filter(Boolean).join(' · ');
          if (buyerText) {
            buyerEl.textContent = buyerText;
            buyerRow.hidden = false;
          } else {
            buyerRow.hidden = true;
          }
        }

        var planRow = document.getElementById('done-plan-row');
        var planEl = document.getElementById('done-plan');
        if (planRow && planEl) {
          if (ds.plan && ds.plan !== '–') {
            planEl.textContent = ds.schoolName ? ds.plan + ' · ' + ds.schoolName : ds.plan;
            planRow.hidden = false;
          } else {
            planRow.hidden = true;
          }
        }

        var daysSelect = document.getElementById('done-days');
        if (daysSelect && ds.days) {
          daysSelect.value = ds.days;
        }

        var doneTier = document.getElementById('done-tier');
        var doneSchoolFields = document.getElementById('done-school-fields');
        var doneSchoolPlan = document.getElementById('done-school-plan');
        if (doneTier) {
          doneTier.value = ds.planTier === 'school' ? 'school' : 'individual';
          toggleSchoolFields(doneTier, doneSchoolFields);
        }
        document.getElementById('done-seats').value = ds.maxSeats || '15';
        document.getElementById('done-school-name').value = ds.schoolName || '';
        if (doneSchoolPlan) {
          if (ds.planCode && doneSchoolPlan.querySelector('option[value="' + ds.planCode + '"]')) {
            doneSchoolPlan.value = ds.planCode;
          } else {
            selectSchoolPresetBySeats(doneSchoolPlan, ds.maxSeats || '15', ds.days || '30');
          }
        }
      }

      if (modal.id === 'school-edit-modal') {
        document.getElementById('school-edit-id').value = ds.planId || '';
        document.getElementById('school-edit-owner').textContent = ds.ownerEmail || '';
        document.getElementById('school-edit-name').value = ds.schoolName || '';
        document.getElementById('school-edit-seats').value = ds.maxSeats || '15';
        document.getElementById('school-edit-expires').value = ds.expires || daysFromToday(30);
        document.getElementById('school-edit-inherit').checked = ds.inheritBranding === '1';
        var editPlanSelect = document.getElementById('school-edit-plan');
        if (editPlanSelect && ds.planCode && editPlanSelect.querySelector('option[value="' + ds.planCode + '"]')) {
          editPlanSelect.value = ds.planCode;
        }
      }

      if (modal.id === 'school-members-modal') {
        var planId = ds.planId || '';
        document.getElementById('school-members-plan-id').value = planId;
        document.getElementById('school-members-school').textContent = ds.schoolTitle || '';
        document.getElementById('school-members-owner').textContent = ds.ownerEmail || '';
        document.getElementById('school-members-quota').textContent = (ds.usedSeats || '0') + ' / ' + (ds.maxSeats || '15') + ' email';
        var inputEl = document.getElementById('school-members-input');
        if (inputEl) inputEl.value = '';
        var parsed = [];
        try {
          parsed = JSON.parse(ds.members || '[]');
        } catch (err) {
          parsed = [];
        }
        renderSchoolMembers(planId, parsed);
      }

      if (modal.id === 'school-delete-modal') {
        document.getElementById('school-delete-id').value = ds.planId || '';
        document.getElementById('school-delete-name').textContent = ds.schoolTitle || '';
        document.getElementById('school-delete-owner').textContent = ds.ownerEmail || '';
        document.getElementById('school-delete-count').textContent = ds.usedSeats || '0';
      }

      if (modal.id === 'cancel-modal') {
        document.getElementById('cancel-email').textContent = ds.email || '';
        document.getElementById('cancel-order-id').value = ds.orderId || '';
      }

      if (modal.id === 'delete-modal') {
        document.getElementById('delete-email').textContent = ds.email || '';
        document.getElementById('delete-email-input').value = ds.email || '';
        var warnEl = document.getElementById('delete-school-warn');
        if (warnEl) warnEl.hidden = ds.hasSchool !== '1';
      }

      openModal(modal);
    });
  });

  // Sinkronisasi tipe paket & preset Paket Sekolah
  var fieldTier = document.getElementById('field-tier');
  var formSchoolFields = document.getElementById('form-school-fields');
  if (fieldTier) {
    fieldTier.addEventListener('change', function () {
      toggleSchoolFields(fieldTier, formSchoolFields);
    });
  }
  var fieldSchoolPlan = document.getElementById('field-school-plan');
  if (fieldSchoolPlan) {
    fieldSchoolPlan.addEventListener('change', function () {
      var opt = fieldSchoolPlan.options[fieldSchoolPlan.selectedIndex];
      if (opt && opt.dataset.seats) {
        document.getElementById('field-seats').value = opt.dataset.seats;
      }
    });
  }

  var doneTier = document.getElementById('done-tier');
  var doneSchoolFields = document.getElementById('done-school-fields');
  if (doneTier) {
    doneTier.addEventListener('change', function () {
      toggleSchoolFields(doneTier, doneSchoolFields);
    });
  }
  var doneSchoolPlan = document.getElementById('done-school-plan');
  if (doneSchoolPlan) {
    doneSchoolPlan.addEventListener('change', function () {
      var opt = doneSchoolPlan.options[doneSchoolPlan.selectedIndex];
      if (opt && opt.dataset.seats) {
        document.getElementById('done-seats').value = opt.dataset.seats;
      }
      var daysSelect = document.getElementById('done-days');
      if (opt && opt.dataset.days && daysSelect && daysSelect.value !== 'lifetime') {
        daysSelect.value = opt.dataset.days;
      }
    });
  }

  var schoolEditPlan = document.getElementById('school-edit-plan');
  if (schoolEditPlan) {
    schoolEditPlan.addEventListener('change', function () {
      var opt = schoolEditPlan.options[schoolEditPlan.selectedIndex];
      if (opt && opt.dataset.seats) {
        document.getElementById('school-edit-seats').value = opt.dataset.seats;
      }
    });
  }

  // Chip cepat untuk tanggal kadaluarsa
  document.querySelectorAll('[data-add-days]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var target = document.getElementById(chip.dataset.target || 'field-expires');
      if (target) target.value = daysFromToday(Number(chip.dataset.addDays));
    });
  });
  document.querySelectorAll('[data-set-date]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var target = document.getElementById(chip.dataset.target || 'field-expires');
      if (target) target.value = chip.dataset.setDate;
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
