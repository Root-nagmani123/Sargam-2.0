/* Guest TA Claim: session edit modal, live claim totals, action modals */
(function () {
  'use strict';
  const fmtMoney = n => '₹' + Math.round(+n || 0).toLocaleString('en-IN');
  const fmtDate = iso => iso ? iso.split('-').reverse().join('-') : '';
  const escapeHtml = value => String(value == null ? '' : value).replace(/[&<>"']/g, char => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
  }[char]));

  const confirmModalEl = document.getElementById('gtcSessionConfirmModal');
  let pendingConfirmationForm = null;
  let pendingConfirmationSubmitter = null;

  function renderSessionStatus(row, confirmed) {
    const status = row.querySelector('[data-field="status"]');
    const taken = status && status.value === 'taken';
    const chip = row.querySelector('[data-show="status"]');
    row.dataset.sessionConfirmed = confirmed ? '1' : '0';
    row.classList.toggle('is-cancelled', confirmed && !taken);
    if (chip) {
      chip.textContent = confirmed ? (taken ? 'Taken' : 'Cancelled') : 'Awaiting confirmation';
      chip.className = 'gtc-chip ' + (confirmed ? (taken ? 't-green' : 't-grey') : 't-amber');
    }
  }

  function markSessionsUnconfirmed(form) {
    const confirmed = form && form.querySelector('[name="sessions_confirmed"]');
    if (!confirmed) return;
    confirmed.value = '0';
    form.querySelectorAll('tr[data-session-confirmed]').forEach(row => renderSessionStatus(row, false));
  }

  function openSessionConfirmation(form, submitter) {
    if (!confirmModalEl || !form) return;
    pendingConfirmationForm = form;
    pendingConfirmationSubmitter = submitter || null;
    const context = confirmModalEl.querySelector('[data-gtc-confirm-context]');
    const message = confirmModalEl.querySelector('[data-gtc-confirm-message]');
    if (form.dataset.sessionConfirmation === 'prepare') {
      const name = form.dataset.facultyName || 'this guest speaker';
      const count = form.dataset.sessionCount || 'the listed';
      context.textContent = 'Confirm sessions for ' + name + '.';
      message.textContent = 'You are confirming ' + count + ' scheduled sessions. They will be marked taken unless you marked them cancelled.';
    } else {
      context.textContent = 'Confirm the attendance details before continuing.';
      message.textContent = 'This confirmation is required before saving or sending the claim.';
    }
    if (window.bootstrap) {
      bootstrap.Modal.getOrCreateInstance(confirmModalEl).show();
    } else if (window.confirm(message.textContent)) {
      confirmModalEl.querySelector('[data-gtc-confirm-sessions]').click();
    }
  }

  function confirmSessions(form) {
    const confirmation = form.querySelector('[name="sessions_confirmed"]');
    if (!confirmation) return;
    form.querySelectorAll('[data-field="status"]').forEach(status => {
      if (!status.value) status.value = 'taken';
      const row = status.closest('tr[data-session-confirmed]');
      if (row) renderSessionStatus(row, true);
    });
    confirmation.value = '1';

    if (window.bootstrap && confirmModalEl) {
      bootstrap.Modal.getOrCreateInstance(confirmModalEl).hide();
    }

    if (form.dataset.sessionConfirmation === 'prepare') {
      form.requestSubmit();
    } else if (form.requestSubmit) {
      form.requestSubmit(pendingConfirmationSubmitter || undefined);
    }
  }

  if (confirmModalEl) {
    document.addEventListener('click', e => {
      const confirmButton = e.target.closest('[data-gtc-confirm-sessions]');
      if (confirmButton && pendingConfirmationForm) {
        confirmSessions(pendingConfirmationForm);
      }
    });
    document.addEventListener('click', e => {
      const openButton = e.target.closest('[data-gtc-open-session-confirmation]');
      if (!openButton) return;
      const form = openButton.closest('form');
      const confirmation = form && form.querySelector('[name="sessions_confirmed"]');
      if (confirmation && confirmation.value === '1') {
        form.requestSubmit();
      } else {
        openSessionConfirmation(form, null);
      }
    });
  }

  /* ---- Session edit modal (timetable results + claim form) ---- */
  const modalEl = document.getElementById('gtcSessionModal');
  if (modalEl && window.bootstrap) {
    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    const f = name => modalEl.querySelector('[name="m_' + name + '"]');
    let row = null;

    document.addEventListener('click', e => {
      const btn = e.target.closest('[data-gtc-edit-session]');
      if (!btn) return;
      row = btn.closest('tr');
      ['topic', 'session_date', 'start_time', 'end_time', 'venue', 'status'].forEach(k => {
        const value = row.querySelector('[data-field="' + k + '"]').value;
        f(k).value = k === 'status' && !value ? 'taken' : value;
      });
      modalEl.querySelector('.gtc-modal-error').classList.add('d-none');
      modal.show();
    });

    modalEl.querySelector('[data-gtc-save-session]').addEventListener('click', () => {
      if (!row) return;
      const err = modalEl.querySelector('.gtc-modal-error');
      if (!f('topic').value.trim() || !f('session_date').value || !f('start_time').value || !f('end_time').value) {
        err.textContent = 'Fill the topic, date and times.'; err.classList.remove('d-none'); return;
      }
      if (f('end_time').value <= f('start_time').value) {
        err.textContent = 'End time must be after the start time.'; err.classList.remove('d-none'); return;
      }
      ['topic', 'session_date', 'start_time', 'end_time', 'venue', 'status'].forEach(k => {
        row.querySelector('[data-field="' + k + '"]').value = f(k).value.trim();
      });
      row.querySelector('[data-show="date"]').textContent = fmtDate(f('session_date').value);
      row.querySelector('[data-show="time"]').textContent = f('start_time').value + '–' + f('end_time').value;
      row.querySelector('[data-show="topic"]').textContent = f('topic').value.trim();
      row.querySelector('[data-show="venue"]').textContent = f('venue').value.trim();
      markSessionsUnconfirmed(row.closest('form'));
      renderSessionStatus(row, row.dataset.sessionConfirmed === '1');
      modal.hide();
      recalc();
    });
  }

  /* ---- Live totals on the claim form ---- */
  const form = document.getElementById('gtcClaimForm');
  const travelFareFields = ['fare_paid', 'fare_admissible'];
  const manualName = form && form.querySelector('#manual_faculty_name');
  const manualDesignation = form && form.querySelector('#manual_faculty_designation');
  const manualCourse = form && form.querySelector('#manual_course_id');
  const updateManualSpeakerSummary = () => {
    const namePreview = form && form.querySelector('[data-manual-preview="speaker-name"]');
    const designationPreview = form && form.querySelector('[data-manual-preview="designation"]');
    const coursePreview = form && form.querySelector('[data-manual-preview="course-name"]');
    if (namePreview && manualName) namePreview.textContent = manualName.value.trim();
    if (designationPreview && manualDesignation) designationPreview.textContent = manualDesignation.value.trim();
    if (coursePreview && manualCourse) {
      const selected = manualCourse.options[manualCourse.selectedIndex];
      coursePreview.textContent = manualCourse.value && selected ? selected.textContent.trim() : 'Select a course';
    }
  };
  [manualName, manualDesignation].forEach(field => {
    if (field) field.addEventListener('input', updateManualSpeakerSummary);
  });
  if (manualCourse) manualCourse.addEventListener('change', updateManualSpeakerSummary);
  updateManualSpeakerSummary();

  function autoCalculateJourneyFares(row) {
    const distance = parseFloat((row.querySelector('[name$="[distance_km]"]') || {}).value);
    const price = parseFloat((row.querySelector('[name$="[price_per_km]"]') || {}).value);
    const fare = Number.isFinite(distance) && Number.isFinite(price)
      ? (distance * price).toFixed(2)
      : '';
    travelFareFields.forEach(field => {
      const input = row.querySelector('[name$="[' + field + ']"]');
      if (input && input.dataset.userEdited !== '1') input.value = fare;
    });
  }

  function recalc() {
    if (!form) return;
    const v = n => parseFloat((form.querySelector('[name="' + n + '"]') || {}).value) || 0;
    const taken = [...form.querySelectorAll('[data-field="status"]')].filter(i => i.value === 'taken').length;
    const travelRows = [...form.querySelectorAll('[data-travel-row]')];
    const hasTravelData = travelRows.some(row => [...row.querySelectorAll('input,select')].some(input => input.value !== ''));
    const legacy = form.querySelector('.gtc-calc');
    const sum = (field, fallback) => hasTravelData
      ? travelRows.reduce((total, row) => total + (parseFloat((row.querySelector('[name$="[' + field + ']"]') || {}).value) || 0), 0)
      : (parseFloat(legacy ? legacy.dataset[fallback] : 0) || 0);
    const fare = sum('fare_admissible', 'legacyFare');
    const accommodation = sum('accommodation', 'legacyAccommodation');
    const rate = v('honorarium_rate'), hon = taken * rate;
    const days = v('da_journey_days') + v('da_stay_days');
    const percentage = v('da_percentage') || 100;
    const da = days * v('da_rate') * percentage / 100;
    const total = hon + fare + accommodation + da;
    const set = (k, t) => { const el = form.querySelector('[data-calc="' + k + '"]'); if (el) el.textContent = t; };
    set('hon-label', 'Honorarium (' + taken + ' × ' + fmtMoney(rate) + ')');
    set('hon', fmtMoney(hon)); set('fare', fmtMoney(fare)); set('accommodation', fmtMoney(accommodation));
    set('da-label', 'DA (' + days + ' × ' + fmtMoney(v('da_rate')) + ' × ' + percentage + '%)');
    set('da', fmtMoney(da)); set('total', fmtMoney(total));
  }
  if (form) {
    form.addEventListener('input', e => {
      const travelRow = e.target.closest('[data-travel-row]');
      if (travelRow) {
        if (travelFareFields.some(field => e.target.matches('[name$="[' + field + ']"]'))) {
          e.target.dataset.userEdited = '1';
        } else if (e.target.matches('[name$="[distance_km]"], [name$="[price_per_km]"]')) {
          autoCalculateJourneyFares(travelRow);
        }
      }
      recalc();
    });
    form.addEventListener('change', recalc);
    const manualPhone = form.dataset.manualPhoneLookupUrl
      ? form.querySelector('#manual_faculty_phone')
      : null;
    const phoneError = form.querySelector('[data-manual-phone-error]');
    const speakerModalEl = document.getElementById('gtcExistingSpeakerModal');
    let phoneLookupState = 'idle';
    let lookedUpPhone = '';
    let existingSpeaker = null;
    let submitWaitingForPhone = false;
    let phoneSubmitter = null;
    let phoneLookupTimer = null;
    let phoneLookupSequence = 0;
    const setPhoneError = message => {
      if (!phoneError) return;
      phoneError.textContent = message || '';
      phoneError.classList.toggle('d-none', !message);
    };
    const submitAfterPhoneCheck = () => {
      if (!submitWaitingForPhone) return;
      submitWaitingForPhone = false;
      if (form.requestSubmit) form.requestSubmit(phoneSubmitter || undefined);
      else form.submit();
    };
    const fillExistingSpeaker = speaker => {
      const fields = {
        manual_faculty_name: speaker.name,
        manual_faculty_designation: speaker.designation,
        manual_faculty_organisation: speaker.organisation,
        manual_faculty_city: speaker.city,
        manual_faculty_email: speaker.email,
        faculty_official_address: speaker.official_address,
        basic_pay: speaker.basic_pay,
        faculty_category_other: speaker.category_other,
        bank_name: speaker.bank_name,
        account_no: speaker.account_no,
        ifsc_code: speaker.ifsc_code,
        pan_no: speaker.pan_no
      };
      Object.keys(fields).forEach(name => {
        const field = form.querySelector('[name="' + name + '"]');
        if (field && fields[name] != null) field.value = fields[name];
      });
      updateManualSpeakerSummary();
      if (speaker.category) {
        const category = form.querySelector('[name="faculty_category"]');
        if (category) {
          category.value = speaker.category;
          category.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }
      const rate = form.querySelector('[name="honorarium_rate"]');
      if (rate && speaker.honorarium_rate != null) rate.value = speaker.honorarium_rate;
      recalc();
    };
    const chooseExistingSpeaker = useExisting => {
      if (lookedUpPhone !== manualPhone.value.trim()) {
        phoneLookupState = 'idle';
        checkManualPhone();
        return;
      }
      const mode = form.querySelector('[name="manual_speaker_mode"]');
      if (useExisting && existingSpeaker) {
        fillExistingSpeaker(existingSpeaker);
        mode.value = 'existing';
      } else {
        mode.value = 'new_entry';
      }
      phoneLookupState = 'done';
      if (window.bootstrap && speakerModalEl) bootstrap.Modal.getOrCreateInstance(speakerModalEl).hide();
      submitAfterPhoneCheck();
    };
    const showExistingSpeakerChoice = () => {
      if (window.bootstrap && speakerModalEl) {
        bootstrap.Modal.getOrCreateInstance(speakerModalEl).show();
        return;
      }
      chooseExistingSpeaker(window.confirm('A guest speaker with this phone number already exists. Fetch the saved details?'));
    };
    async function checkManualPhone() {
      if (!manualPhone) return;
      const phone = manualPhone.value.trim();
      if (!/^[6-9][0-9]{9}$/.test(phone)) {
        phoneLookupState = 'invalid';
        setPhoneError('Enter a valid 10-digit phone number.');
        return;
      }
      if (phoneLookupState === 'checking') return;
      phoneLookupState = 'checking';
      lookedUpPhone = phone;
      const sequence = ++phoneLookupSequence;
      setPhoneError('');
      try {
        const token = form.querySelector('[name="_token"]');
        const response = await fetch(form.dataset.manualPhoneLookupUrl, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token ? token.value : ''
          },
          body: JSON.stringify({ phone })
        });
        if (!response.ok) throw new Error('Could not check the phone number. Try again.');
        const result = await response.json();
        if (sequence !== phoneLookupSequence) return;
        if (manualPhone.value.trim() !== phone) {
          phoneLookupState = 'idle';
          return;
        }
        if (result.found) {
          existingSpeaker = result.speaker;
          phoneLookupState = 'choice';
          showExistingSpeakerChoice();
        } else {
          existingSpeaker = null;
          phoneLookupState = 'done';
          form.querySelector('[name="manual_speaker_mode"]').value = 'phone';
          submitAfterPhoneCheck();
        }
      } catch (error) {
        if (sequence !== phoneLookupSequence) return;
        phoneLookupState = 'error';
        setPhoneError(error.message || 'Could not check the phone number. Try again.');
      }
    }
    if (manualPhone) {
      manualPhone.addEventListener('input', () => {
        phoneLookupSequence++;
        phoneLookupState = 'idle';
        existingSpeaker = null;
        if (window.bootstrap && speakerModalEl) bootstrap.Modal.getOrCreateInstance(speakerModalEl).hide();
        form.querySelector('[name="manual_speaker_mode"]').value = 'phone';
        setPhoneError('');
        window.clearTimeout(phoneLookupTimer);
        if (/^[6-9][0-9]{9}$/.test(manualPhone.value.trim())) {
          phoneLookupTimer = window.setTimeout(checkManualPhone, 300);
        }
      });
      form.addEventListener('submit', e => {
        if (phoneLookupState === 'done') return;
        e.preventDefault();
        phoneSubmitter = e.submitter;
        submitWaitingForPhone = true;
        if (phoneLookupState === 'choice') {
          showExistingSpeakerChoice();
        } else if (phoneLookupState !== 'checking') {
          checkManualPhone();
        }
      }, true);
      if (speakerModalEl) {
        speakerModalEl.querySelector('[data-manual-use-existing]').addEventListener('click', () => chooseExistingSpeaker(true));
        speakerModalEl.querySelector('[data-manual-add-new]').addEventListener('click', () => chooseExistingSpeaker(false));
      }
    }
    const travelRows = document.getElementById('gtcTravelRows');
    const travelTemplate = document.getElementById('gtcTravelRowTemplate');
    const manualRows = document.getElementById('gtcManualSessions');
    const manualTemplate = document.getElementById('gtcManualSessionTemplate');
    let nextTravelIndex = Number(travelRows ? travelRows.dataset.nextIndex || 0 : 0);
    const addReturnJourney = outbound => {
      if (!travelRows || !outbound) return;
      const outboundIndex = outbound.dataset.tripIndex;
      if (travelRows.querySelector('[data-return-of="' + outboundIndex + '"]')) return;
      const returnJourney = outbound.cloneNode(true);
      const returnIndex = nextTravelIndex++;
      if (travelRows) travelRows.dataset.nextIndex = String(nextTravelIndex);
      returnJourney.dataset.tripIndex = String(returnIndex);
      returnJourney.dataset.returnOf = outboundIndex;
      returnJourney.classList.add('gtc-return-journey');
      returnJourney.querySelector('h4').textContent = 'Return journey';
      const returnToggle = returnJourney.querySelector('[data-add-return-journey]');
      if (returnToggle) {
        returnToggle.checked = false;
        returnToggle.closest('label').classList.add('d-none');
      }

      const values = {};
      outbound.querySelectorAll('[name^="travelling_allowances["]').forEach(input => {
        const match = input.name.match(/\]\[([^\]]+)\]$/);
        if (match) values[match[1]] = input.value;
      });
      returnJourney.querySelectorAll('[name^="travelling_allowances["]').forEach(input => {
        input.name = input.name.replace(/travelling_allowances\[\d+\]/, 'travelling_allowances[' + returnIndex + ']');
        if (input.id) input.id = input.id.replace(/-\d+$/, '-' + returnIndex);
      });
      returnJourney.querySelectorAll('label[for]').forEach(label => {
        label.htmlFor = label.htmlFor.replace(/-\d+$/, '-' + returnIndex);
      });

      const reverse = {
        departure_at: values.arrival_at,
        arrival_at: values.departure_at,
        departure_from: values.arrival_to,
        arrival_to: values.departure_from
      };
      returnJourney.querySelectorAll('[name^="travelling_allowances["]').forEach(input => {
        const match = input.name.match(/\]\[([^\]]+)\]$/);
        if (!match) return;
        const field = match[1];
        input.value = Object.prototype.hasOwnProperty.call(reverse, field) ? (reverse[field] || '') : (values[field] || '');
        if (travelFareFields.indexOf(field) !== -1) {
          const original = outbound.querySelector('[name$="[' + field + ']"]');
          if (original && original.dataset.userEdited === '1') input.dataset.userEdited = '1';
          else delete input.dataset.userEdited;
        }
      });
      outbound.after(returnJourney);
      autoCalculateJourneyFares(returnJourney);
      recalc();
    };
    const removeReturnJourney = outbound => {
      if (!travelRows || !outbound) return;
      const returnJourney = travelRows.querySelector('[data-return-of="' + outbound.dataset.tripIndex + '"]');
      if (returnJourney) returnJourney.remove();
      recalc();
    };
    if (travelRows) {
      travelRows.querySelectorAll('[data-travel-row]').forEach(row => {
        const distance = parseFloat((row.querySelector('[name$="[distance_km]"]') || {}).value);
        const price = parseFloat((row.querySelector('[name$="[price_per_km]"]') || {}).value);
        const calculated = Number.isFinite(distance) && Number.isFinite(price) ? (distance * price).toFixed(2) : null;
        travelFareFields.forEach(field => {
          const input = row.querySelector('[name$="[' + field + ']"]');
          if (input && input.value !== '' && (calculated === null || Math.abs(parseFloat(input.value) - parseFloat(calculated)) > 0.009)) {
            input.dataset.userEdited = '1';
          }
        });
        autoCalculateJourneyFares(row);
      });
    }
    const addTravelRow = () => {
      if (!travelRows || !travelTemplate) return;
      const index = nextTravelIndex++;
      travelRows.dataset.nextIndex = String(nextTravelIndex);
      const html = travelTemplate.innerHTML.replace(/__INDEX__/g, String(index));
      const holder = document.createElement('template');
      holder.innerHTML = html.trim();
      travelRows.appendChild(holder.content.firstElementChild);
      recalc();
    };
    document.addEventListener('click', e => {
      if (e.target.closest('[data-add-manual-session]') && manualRows && manualTemplate) {
        const index = Number(manualRows.dataset.nextIndex || 0);
        manualRows.dataset.nextIndex = String(index + 1);
        const holder = document.createElement('template');
        holder.innerHTML = manualTemplate.innerHTML.replace(/__INDEX__/g, String(index)).trim();
        manualRows.appendChild(holder.content.firstElementChild);
        recalc();
        return;
      }
      const removeSession = e.target.closest('[data-remove-manual-session]');
      if (removeSession && manualRows) {
        removeSession.closest('[data-manual-session]').remove();
        if (!manualRows.children.length && manualTemplate) {
          const index = Number(manualRows.dataset.nextIndex || 0);
          manualRows.dataset.nextIndex = String(index + 1);
          const holder = document.createElement('template');
          holder.innerHTML = manualTemplate.innerHTML.replace(/__INDEX__/g, String(index)).trim();
          manualRows.appendChild(holder.content.firstElementChild);
        }
        recalc();
        return;
      }
      if (e.target.closest('[data-gtc-add-travel-row]')) {
        addTravelRow();
        return;
      }
      const remove = e.target.closest('[data-gtc-remove-travel-row]');
      if (remove) {
        const row = remove.closest('[data-travel-row]');
        if (row.dataset.returnOf) {
          const outbound = travelRows.querySelector('[data-trip-index="' + row.dataset.returnOf + '"]');
          const toggle = outbound && outbound.querySelector('[data-add-return-journey]');
          if (toggle) toggle.checked = false;
        } else {
          removeReturnJourney(row);
        }
        row.remove();
        if (travelRows && !travelRows.children.length) addTravelRow();
        recalc();
      }
    });
    document.addEventListener('change', e => {
      const returnToggle = e.target.closest('[data-add-return-journey]');
      if (returnToggle) {
        const outbound = returnToggle.closest('[data-travel-row]');
        if (returnToggle.checked) addReturnJourney(outbound);
        else removeReturnJourney(outbound);
      }
    });
    const cat = form.querySelector('[name="faculty_category"]');
    const otherCategory = form.querySelector('[data-category-other]');
    const otherCategoryWrap = form.querySelector('[data-category-other-wrap]');
    let previousCategory = cat ? cat.value : '';
    const updateCategory = clearOtherRate => {
      if (!cat) return;
      const isOther = cat.value === 'Other';
      if (otherCategoryWrap) otherCategoryWrap.classList.toggle('d-none', !isOther);
      if (otherCategory) otherCategory.required = isOther;
      const rate = cat.selectedOptions[0].dataset.rate;
      const rateInput = form.querySelector('[name="honorarium_rate"]');
      if (isOther && clearOtherRate && previousCategory !== 'Other') rateInput.value = '';
      else if (!isOther && rate) rateInput.value = rate;
      previousCategory = cat.value;
      recalc();
    };
    if (cat) {
      updateCategory(false);
      cat.addEventListener('change', () => updateCategory(true));
    }
    form.addEventListener('submit', e => {
      const confirmed = form.querySelector('[name="sessions_confirmed"]');
      if (confirmed && confirmed.value !== '1') {
        e.preventDefault();
        openSessionConfirmation(form, e.submitter);
        return;
      }
      form.querySelectorAll('button[type="submit"]').forEach(b => setTimeout(() => b.disabled = true, 0));
    });
    recalc();
  }

  /* ---- Approve / return / pay modals: point the form at the clicked claim ---- */
  document.addEventListener('click', e => {
    const btn = e.target.closest('[data-gtc-action]');
    if (!btn) return;
    const m = document.getElementById(btn.dataset.gtcAction);
    if (!m) return;
    const form = m.querySelector('form');
    form.action = btn.dataset.url;
    form.reset();
    m.querySelectorAll('[data-fill]').forEach(el => { el.textContent = btn.dataset[el.dataset.fill] || ''; });
    const amount = m.querySelector('[name="amount"]');
    if (amount) amount.placeholder = btn.dataset.total || '';
    bootstrap.Modal.getOrCreateInstance(m).show();
  });

  /* ---- Clickable table rows ---- */
  document.addEventListener('click', e => {
    const tr = e.target.closest('tr[data-href]');
    if (!tr || e.target.closest('a,button,form,input,select')) return;
    window.location = tr.dataset.href;
  });

  /* ---- Print buttons ---- */
  document.addEventListener('click', e => { if (e.target.closest('[data-gtc-print]')) window.print(); });
})();
