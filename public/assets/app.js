window.appUrl = window.appUrl || ((p) => ((document.querySelector('meta[name="app-base"]') || {}).content || '') + p);
document.addEventListener('submit', (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement) || !form.matches('[data-unavailable-form]')) return;
  event.preventDefault();
  if (!window.Swal) return;
  Swal.fire({
    title: 'ยังไม่เปิดใช้งาน',
    text: 'แบบฟอร์มนี้เป็นตัวอย่าง ไม่มีการส่งหรือตรวจสอบข้อมูลบัญชี.',
    icon: 'info',
    confirmButtonText: 'รับทราบ',
    buttonsStyling: false,
    customClass: { confirmButton: 'min-h-11 rounded-xl bg-up px-5 py-3 font-bold text-white' },
  });
});

const loginError = document.querySelector('[data-login-error]');
if (loginError && window.Swal) {
  Swal.fire({
    title: 'เข้าสู่ระบบไม่สำเร็จ',
    text: loginError.textContent.trim(),
    icon: 'error',
    confirmButtonText: 'ลองอีกครั้ง',
    buttonsStyling: false,
    customClass: { confirmButton: 'min-h-11 rounded-xl bg-up px-5 py-3 font-bold text-white' },
  });
}

if (document.body?.dataset.driverWelcome === 'true' && window.Swal) {
  delete document.body.dataset.driverWelcome;
  window.Swal.fire({
    titleText: 'ยินดีต้อนรับ',
    text: 'คุณสามารถตรวจสอบตารางงานขับรถ และรายละเอียดการเดินทางได้ที่นี่',
    iconHtml: '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h13a3 3 0 0 1 3 3v7H5a2 2 0 0 1-2-2V7Z"/><path d="M19 11h2l1 2v4h-3M3 11h16M7 17v2m10-2v2"/><circle cx="7" cy="17" r="1.5"/><circle cx="17" cy="17" r="1.5"/></svg>',
    backdrop: 'rgba(242, 239, 244, 0.98)',
    showCloseButton: true,
    showCancelButton: true,
    confirmButtonText: '<span class="driver-welcome-confirm-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="16" rx="2"/><path d="M16 3v4M8 3v4M3.5 10h17"/></svg></span><span class="driver-welcome-confirm-label">ดูงานขับรถของฉัน</span><span class="driver-welcome-confirm-caption">ตรวจสอบงานและเส้นทางเดินรถ</span>',
    cancelButtonText: 'เข้าสู่เว็บไซต์ตามปกติ',
    buttonsStyling: false,
    customClass: {
      popup: 'driver-welcome-popup',
      title: 'driver-welcome-title',
      icon: 'driver-welcome-icon',
      htmlContainer: 'driver-welcome-copy',
      actions: 'driver-welcome-actions',
      confirmButton: 'driver-welcome-confirm',
      cancelButton: 'driver-welcome-cancel'
    }
  }).then(result => {
    if (result.isConfirmed) window.location.assign(appUrl('/driver/schedule'));
  });
}

// Keep the destructive control inert until its confirmation dialog is available.
if (window.Swal) {
  document.querySelectorAll('[data-account-delete-button]').forEach(button => {
    button.addEventListener('click', () => button.form.requestSubmit());
    button.disabled = false;
  });
}

document.addEventListener('submit', async (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement) || !form.matches('[data-admin-confirm]')) return;
  if (form.dataset.adminConfirmed === 'true') {
    delete form.dataset.adminConfirmed;
    return;
  }
  event.preventDefault();
  if (form.dataset.adminPending === 'true') return;
  if (form.matches('[data-account-create]')) {
    const password = form.elements.namedItem('password');
    const confirmation = form.elements.namedItem('password_confirmation');
    if (!(password instanceof HTMLInputElement) || !(confirmation instanceof HTMLInputElement)) return;
    confirmation.setCustomValidity(password.value !== confirmation.value ? 'รหัสผ่านและการยืนยันไม่ตรงกัน' : '');
    password.setCustomValidity(Array.from(password.value).length < 6 ? 'รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร' : '');
    if (!form.reportValidity()) return;
  }
  form.dataset.adminPending = 'true';
  try {
    let confirmationText = 'ยืนยันการเปลี่ยนแปลงและบันทึกประวัติระบบ';
    let confirmationTitle = form.dataset.adminConfirm;
    let confirmationIcon = 'question';
    let confirmLabel = 'ยืนยัน';
    let confirmButtonClass = 'min-h-11 rounded-xl bg-up px-5 py-3 font-bold text-white';
    if (form.matches('[data-primary-role-editor]')) {
      const before = JSON.parse(form.dataset.originalRoles || '[]');
      const labels = JSON.parse(form.dataset.roleLabels || '{}');
      const previous = form.elements.namedItem('previous_role').value;
      const next = form.elements.namedItem('primary_role').value;
      const after = [...new Set([...before.filter(role => role !== previous), next])];
      const removed = before.filter(role => !after.includes(role));
      const names = roles => roles.map(role => labels[role] || role).join(', ');
      confirmationText = `สิทธิ์หลังบันทึก: ${names(after)}${removed.length ? ` · ถอดสิทธิ์: ${names(removed)}` : ' · คงสิทธิ์เดิมครบ'}`;
    }
    if (form.matches('[data-vehicle-action]')) confirmationText = 'ยืนยันรายการรถตู้ ระบบจะบันทึกประวัติการเปลี่ยนแปลง';
    if (form.matches('[data-account-delete]')) {
      if (!window.Swal) return;
      const accountName = form.dataset.accountDeleteName || 'บัญชีที่เลือก';
      confirmationTitle = 'ยืนยันลบบัญชี';
      confirmationText = `ต้องการลบบัญชี “${accountName}” หรือไม่? บัญชีจะเข้าสู่ระบบและรับงานใหม่ไม่ได้ แต่ประวัติเดิมจะยังคงอยู่`;
      confirmationIcon = 'warning';
      confirmLabel = 'ลบบัญชี';
      confirmButtonClass = 'min-h-11 rounded-xl bg-red-700 px-5 py-3 font-bold text-white hover:bg-red-800';
    }
    const accepted = window.Swal
      ? (await Swal.fire({
          titleText: confirmationTitle,
          text: form.matches('[data-account-create]')
            ? 'ยืนยันเพิ่มบัญชีพนักงานขับรถ ระบบจะบันทึกประวัติให้อัตโนมัติ'
            : confirmationText,
          icon: confirmationIcon, showCancelButton: true, focusCancel: form.matches('[data-account-delete]'),
          confirmButtonText: confirmLabel, cancelButtonText: 'ยกเลิก', buttonsStyling: false,
          customClass: {
            confirmButton: confirmButtonClass,
            cancelButton: 'ml-2 min-h-11 rounded-xl border border-slate-300 bg-white px-5 py-3 font-bold text-slate-700',
          },
        })).isConfirmed
      : window.confirm(form.matches('[data-vehicle-action]') ? 'ยืนยันการจัดการรถตู้?' : 'ยืนยันการดำเนินการจัดการบัญชีผู้ใช้?');
    if (accepted) { form.dataset.adminConfirmed = 'true'; form.requestSubmit(); }
  } finally {
    delete form.dataset.adminPending;
  }
});

document.addEventListener('click', async (event) => {
  if (!(event.target instanceof Element)) return;
  const clearDraftButton = event.target.closest('[data-session-draft-clear] button[type="submit"]');
  if (clearDraftButton instanceof HTMLButtonElement) {
    const clearDraftForm = clearDraftButton.form;
    if (!clearDraftForm?.matches('[data-session-draft-clear]') || !window.Swal) return;
    event.preventDefault();
    clearDraftButton.disabled = true;
    try {
      const confirm = await window.Swal.fire({
        title: 'ล้างแบบร่างชั่วคราว?',
        text: 'ข้อมูลแบบร่างที่บันทึกไว้ในเซสชันนี้จะถูกล้าง',
        icon: 'warning', showCancelButton: true, focusCancel: true,
        confirmButtonText: 'ล้างแบบร่าง', cancelButtonText: 'ยกเลิก', confirmButtonColor: '#b91c1c'
      });
      if (!confirm.isConfirmed) return;
      const response = await fetch(clearDraftForm.action, { method: 'POST', body: new FormData(clearDraftForm), headers: { Accept: 'application/json' } });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok || payload.status !== 'cleared') throw new Error('ล้างแบบร่างไม่สำเร็จ กรุณาโหลดหน้าใหม่');
      await window.Swal.fire({ icon: 'success', title: 'ล้างแบบร่างแล้ว', confirmButtonText: 'รับทราบ' });
      window.location.assign(appUrl('/form-preview'));
    } catch (error) {
      await window.Swal.fire({ icon: 'error', title: 'ล้างแบบร่างไม่ได้', text: error.message });
    } finally {
      clearDraftButton.disabled = false;
    }
    return;
  }
  const requesterDraftDeleteButton = event.target.closest('[data-requester-draft-delete-button]');
  if (requesterDraftDeleteButton instanceof HTMLButtonElement) {
    const form=requesterDraftDeleteButton.form;
    if (!form?.matches('[data-requester-draft-delete]') || requesterDraftDeleteButton.disabled || !window.Swal) return;
    event.preventDefault();
    requesterDraftDeleteButton.disabled=true;
    let completed=false;
    try {
      const confirm=await window.Swal.fire({
        title:'ลบแบบร่างนี้?',
        text:'ระบบจะนำแบบร่างออกจากรายการปกติและเก็บประวัติการลบไว้',
        icon:'warning',showCancelButton:true,focusCancel:true,
        confirmButtonText:'ยืนยันลบแบบร่าง',cancelButtonText:'ยกเลิก',confirmButtonColor:'#b91c1c'
      });
      if(!confirm.isConfirmed)return;
      const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json'}});
      const payload=await response.json().catch(()=>({}));
      if(!response.ok||payload.status!=='deleted')throw new Error(payload.message||'ลบแบบร่างไม่สำเร็จ');
      completed=true;
      await window.Swal.fire({icon:'success',title:'ลบแบบร่างแล้ว',confirmButtonText:'รับทราบ'});
      window.location.reload();
    } catch(error) {
      await window.Swal.fire({icon:'error',title:'ลบแบบร่างไม่ได้',text:error.message});
    } finally {
      if(!completed)requesterDraftDeleteButton.disabled=false;
    }
    return;
  }
  if (!(event.target instanceof Element)) return;
  const button = event.target.closest('[data-booking-delete-button]');
  if (!(button instanceof HTMLButtonElement) || button.disabled || !window.Swal) return;
  const form = button.form;
  if (!form?.matches('[data-booking-delete]')) return;

  button.disabled = true;
  let completed = false;
  try {
    const result = await window.Swal.fire({
      title: 'ยืนยันการลบคำร้อง?',
      text: form.dataset.deleteScope === 'owner' ? 'ระบบจะนำคำร้องออกจากรายการของคุณและเก็บประวัติไว้ หากงานเดินรถเริ่มแล้วหรือคนขับรับทราบแล้ว จะซ่อนเฉพาะจากรายการของคุณ โดยงานเดินรถยังดำเนินต่อ' : 'ระบบจะนำคำร้องออกจากรายการและเก็บประวัติไว้ หากงานเดินรถเริ่มแล้วหรือคนขับรับทราบแล้ว ระบบจะไม่อนุญาตให้ลบ',
      icon: 'warning',
      showCancelButton: true,
      focusCancel: true,
      confirmButtonText: 'ยืนยันลบ',
      cancelButtonText: 'ยกเลิก',
      confirmButtonColor: '#b91c1c'
    });
    if (!result.isConfirmed) return;
    const response = await fetch(form.action, {
      method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok || !['deleted','archived'].includes(payload.status)) throw new Error(payload.message || 'ลบคำร้องไม่สำเร็จ');
    completed = true;
    await window.Swal.fire({icon:'success',title:payload.status === 'archived' ? 'นำคำร้องออกจากรายการของคุณแล้ว' : 'ลบคำร้องแล้ว',text:payload.message || '',confirmButtonText:'รับทราบ'});
    window.location.reload();
  } catch (error) {
    await window.Swal.fire({ icon: 'error', title: 'ลบคำร้องไม่ได้', text: error.message });
  } finally {
    if (!completed) button.disabled = false;
  }
});

document.querySelector('[data-print-driver-document]')?.addEventListener('click', () => window.print());

const calendarMonth = document.querySelector('[data-calendar-month]');
const calendarMonthForm = document.querySelector('#calendar-month-form');
if (calendarMonth instanceof HTMLInputElement && calendarMonthForm instanceof HTMLFormElement) {
  calendarMonth.addEventListener('click', () => {
    try { calendarMonth.showPicker?.(); } catch { calendarMonth.focus(); }
  });
  calendarMonth.addEventListener('change', () => {
    if (calendarMonth.value && calendarMonthForm.reportValidity()) { syncCalendarGetForm(calendarMonthForm); saveCalendarTransitionState(); calendarMonthForm.requestSubmit(); }
  });
}

const vehicleFilter = document.querySelector('[data-vehicle-filter]');
if (vehicleFilter instanceof HTMLFormElement) {
  const vehicleSelect = vehicleFilter.querySelector('[data-vehicle-filter-select]');
  if (vehicleSelect instanceof HTMLSelectElement) {
    vehicleSelect.addEventListener('change', () => {
      if (vehicleSelect.value && vehicleFilter.reportValidity()) { syncCalendarGetForm(vehicleFilter); saveCalendarTransitionState(); vehicleFilter.requestSubmit(); }
    });
  }
}

const bookingFormLink = document.querySelector('[data-booking-form-link]');
if (bookingFormLink instanceof HTMLFormElement && !document.getElementById('calendar-map')) {
  const expenseFields = [...bookingFormLink.querySelectorAll('[data-expense-details]')];
  const optionalToggle = bookingFormLink.querySelector('[data-additional-toggle]');
  const optionalFields = bookingFormLink.querySelector('[data-additional-fields]');
  const refreshDetails = () => {
    const expense = bookingFormLink.querySelector('[name="expense_source"]:checked')?.value || '';
    for (const label of expenseFields) {
      const active = label.dataset.expenseDetails.split(' ').includes(expense);
      label.classList.toggle('text-slate-500', !active);
      label.hidden = !active;
      const detailInput = label.querySelector('input');
      if (detailInput instanceof HTMLInputElement) {
        detailInput.disabled = !active;
        detailInput.required = active && label.dataset.expenseDetails === 'project_budget';
      }
    }
    if (optionalFields instanceof HTMLFieldSetElement && optionalToggle instanceof HTMLInputElement) {
      optionalFields.disabled = !optionalToggle.checked;
      optionalFields.classList.toggle('opacity-60', !optionalToggle.checked);
      optionalFields.classList.toggle('bg-slate-50', !optionalToggle.checked);
    }
  };
  bookingFormLink.addEventListener('change', refreshDetails);
  refreshDetails();
}const calendarDriver = document.querySelector('[data-calendar-driver]');
const calendarTransitionStorageKey = `calendar-form-transition:${window.location.pathname}`;
function calendarTransitionControls() {
  if (!(bookingFormLink instanceof HTMLFormElement)) return [];
  return [...bookingFormLink.elements, ...document.querySelectorAll('#calendar-origin-search, #calendar-destination-search')];
}
function saveCalendarTransitionState({preserveDates = true} = {}) {
  const ordinals = new Map();
  const fields = [];
  calendarTransitionControls().forEach((control) => {
    if (!(control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement || control instanceof HTMLSelectElement)) return;
    const type = control instanceof HTMLInputElement ? control.type : control instanceof HTMLSelectElement ? 'select' : 'textarea';
    if (!control.id && !control.name) return;
    if (['button', 'submit', 'reset', 'file', 'password'].includes(type)) return;
    if (['_token', 'vehicle_id', 'driver_user_id', 'start', 'end'].includes(control.name)) return;
    if (!preserveDates && ['start_date', 'end_date', 'start_date_display', 'end_date_display'].includes(control.name)) return;
    if (!preserveDates && control instanceof HTMLInputElement && control.hasAttribute('data-date-picker')) return;
    let key = `id:${control.id}`;
    if (!control.id) {
      const ordinal = ordinals.get(control.name) || 0;
      ordinals.set(control.name, ordinal + 1);
      key = `name:${control.name}:${ordinal}`;
    }
    fields.push({key, name: control.name, type, value: control.value, checked: control instanceof HTMLInputElement ? control.checked : undefined});
  });
  try { sessionStorage.setItem(calendarTransitionStorageKey, JSON.stringify({savedAt: Date.now(), fields})); } catch {}
}
function restoreCalendarTransitionState() {
  let saved;
  try {
    const raw = sessionStorage.getItem(calendarTransitionStorageKey);
    if (!raw) return false;
    sessionStorage.removeItem(calendarTransitionStorageKey);
    saved = JSON.parse(raw);
  } catch { return false; }
  if (!saved || Date.now() - Number(saved.savedAt) > 5 * 60 * 1000 || !Array.isArray(saved.fields)) return false;
  const ordinals = new Map();
  const changed = [];
  calendarTransitionControls().forEach((control) => {
    if (!(control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement || control instanceof HTMLSelectElement)) return;
    let key = `id:${control.id}`;
    if (!control.id) {
      const ordinal = ordinals.get(control.name) || 0;
      ordinals.set(control.name, ordinal + 1);
      key = `name:${control.name}:${ordinal}`;
    }
    const field = saved.fields.find((item) => item && item.key === key && item.name === control.name);
    if (!field) return;
    if (control instanceof HTMLInputElement && ['checkbox', 'radio'].includes(control.type)) control.checked = field.checked === true;
    else if (!(control instanceof HTMLInputElement) || !['button', 'submit', 'reset', 'file', 'password'].includes(control.type)) control.value = String(field.value ?? '');
    if (control instanceof HTMLInputElement && ['checkbox', 'radio'].includes(control.type)) changed.push(control);
    else if (control instanceof HTMLInputElement && (control.hasAttribute('data-date-display') || control.hasAttribute('data-time-display'))) changed.push(control);
  });
  bookingFormLink.dataset.calendarTransitionRestored = 'true';
  queueMicrotask(() => changed.forEach((control) => {
    control.dispatchEvent(new Event('input', {bubbles: true}));
    control.dispatchEvent(new Event('change', {bubbles: true}));
  }));
  return true;
}
function clearCalendarTransitionState() {
  try { sessionStorage.removeItem(calendarTransitionStorageKey); } catch {}
}
function resetCalendarRequestForm() {
  if (!(bookingFormLink instanceof HTMLFormElement)) return;
  const preservedNames = new Set(['_token', 'vehicle_id', 'driver_user_id', 'start', 'end']);
  const changed = [];
  for (const control of bookingFormLink.elements) {
    if (!(control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement || control instanceof HTMLSelectElement) || preservedNames.has(control.name) || control.readOnly) continue;
    if (control instanceof HTMLInputElement && ['radio', 'checkbox'].includes(control.type)) {
      control.checked = false;
      changed.push(control);
    } else if (control instanceof HTMLSelectElement) {
      continue;
    } else {
      if (control.name === 'start_time' || control.name === 'start_time_display') control.value = '08:00';
      else if (control.name === 'end_time' || control.name === 'end_time_display') control.value = '17:00';
      else control.value = '';
      control.setCustomValidity('');
      if (control instanceof HTMLInputElement && (control.hasAttribute('data-date-display') || control.hasAttribute('data-time-display'))) changed.push(control);
    }
  }
  const originName = bookingFormLink.dataset.calendarDefaultOriginName || '';
  const originLat = bookingFormLink.dataset.calendarDefaultOriginLat || '';
  const originLng = bookingFormLink.dataset.calendarDefaultOriginLng || '';
  const originSearch = document.getElementById('calendar-origin-search');
  const destinationSearch = document.getElementById('calendar-destination-search');
  if (originSearch instanceof HTMLInputElement) originSearch.value = originName;
  if (destinationSearch instanceof HTMLInputElement) destinationSearch.value = '';
  const originFields = {origin: originName, origin_source: 'preset', origin_lat: originLat, origin_lng: originLng};
  for (const [name, value] of Object.entries(originFields)) {
    const field = bookingFormLink.elements.namedItem(name);
    if (field instanceof HTMLInputElement) field.value = value;
  }
  for (const field of bookingFormLink.querySelectorAll('[name="destination"], [name="destination_source"], [name="destination_lat"], [name="destination_lng"]')) if (field instanceof HTMLInputElement) field.value = '';
  const a4Destination = bookingFormLink.querySelector('[data-a4-destination]');
  if (a4Destination instanceof HTMLInputElement) delete a4Destination.dataset.userEdited;
  for (const picker of bookingFormLink.querySelectorAll('[data-date-picker]')) {
    if (picker instanceof HTMLInputElement) { picker.value = ''; const dateValue = picker.parentElement?.querySelector('[data-date-value]'); if (dateValue instanceof HTMLInputElement && ['pickup_date', 'dropoff_date'].includes(dateValue.name)) picker.removeAttribute('min'); else picker.min = bookingFormLink.dataset.calendarToday || ''; }
  }
  for (const label of bookingFormLink.querySelectorAll('[data-expense-details]')) {
    label.hidden = true;
    const input = label.querySelector('input');
    if (input instanceof HTMLInputElement) { input.value = ''; input.disabled = true; input.required = false; }
  }
  const optionalToggle = bookingFormLink.querySelector('[data-additional-toggle]');
  if (optionalToggle instanceof HTMLInputElement) optionalToggle.checked = false;
  const optionalFields = bookingFormLink.querySelector('[data-additional-fields]');
  if (optionalFields instanceof HTMLFieldSetElement) {
    optionalFields.disabled = true;
    optionalFields.classList.add('opacity-60', 'bg-slate-50');
  }
  for (const node of bookingFormLink.querySelectorAll('[data-booking-selection-error], [data-booking-advance-warning]')) {
    node.hidden = true;
    node.classList.add('hidden');
    if (node.matches('[data-booking-selection-error]')) node.textContent = '';
  }
  const disabledReason = bookingFormLink.querySelector('[data-booking-disabled-reason]');
  if (disabledReason) disabledReason.textContent = '';
  document.querySelectorAll('#calendar-origin-results, #calendar-destination-results').forEach((node) => { node.replaceChildren(); node.hidden = true; });
  const mapNode = document.getElementById('calendar-map');
  if (mapNode) mapNode.classList.remove('border-red-500', 'ring-2', 'ring-red-200');
  clearCalendarTransitionState();
  delete bookingFormLink.dataset.calendarTransitionRestored;
  bookingFormLink.dataset.calendarResume = 'false';
  for (const control of changed) {
    control.dispatchEvent(new Event('input', {bubbles: true}));
    control.dispatchEvent(new Event('change', {bubbles: true}));
  }
  bookingFormLink.dispatchEvent(new Event('calendar:reset'));
}
window.clearCalendarTransitionState = clearCalendarTransitionState;
window.resetCalendarRequestForm = resetCalendarRequestForm;
const calendarResetButton = bookingFormLink?.querySelector('[data-calendar-reset]');
calendarResetButton?.addEventListener('click', resetCalendarRequestForm);
window.addEventListener('pageshow', (event) => {
  if (!(bookingFormLink instanceof HTMLFormElement)) return;
  if (bookingFormLink.dataset.calendarResume === 'true' || bookingFormLink.dataset.calendarTransitionRestored === 'true') return;
  const returnedForEdit = new URLSearchParams(window.location.search).get('restore_form') === '1';
  if (event.persisted && returnedForEdit) return;
  resetCalendarRequestForm();
});
function setCalendarGetField(form, name, value) {
  let input = [...form.elements].find((item) => (item instanceof HTMLInputElement || item instanceof HTMLSelectElement) && item.name === name);
  if (!input) {
    input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    form.append(input);
  }
  input.value = value;
}
function syncCalendarGetForm(form) {
  if (!(form instanceof HTMLFormElement) || !(bookingFormLink instanceof HTMLFormElement)) return;
  for (const name of ['start_date', 'end_date', 'start_time', 'end_time']) {
    const source = bookingFormLink.elements.namedItem(name);
    if (source instanceof HTMLInputElement) setCalendarGetField(form, name, source.value);
  }
  if (vehicleFilter instanceof HTMLFormElement) {
    const selectedVehicle = vehicleFilter.querySelector('[data-vehicle-filter-select]');
    if (selectedVehicle instanceof HTMLSelectElement) setCalendarGetField(form, 'vehicle_id', selectedVehicle.value);
  }
  if (calendarDriver instanceof HTMLSelectElement && calendarDriver.value) setCalendarGetField(form, 'driver_user_id', calendarDriver.value);
}
restoreCalendarTransitionState();
if (calendarDriver instanceof HTMLSelectElement) {
  calendarDriver.addEventListener('change', () => {
    document.querySelectorAll('[data-preserve-driver]').forEach((input) => {
      if (input instanceof HTMLInputElement) input.value = calendarDriver.value;
    });
    const currentUrl = new URL(window.location.href);
    if (calendarDriver.value) currentUrl.searchParams.set('driver_user_id', calendarDriver.value);
    else currentUrl.searchParams.delete('driver_user_id');
    window.history.replaceState(null, '', currentUrl);
    document.querySelectorAll('a[data-calendar-day], a[aria-label="เดือนก่อนหน้า"], a[aria-label="เดือนถัดไป"]').forEach((link) => {
      if (!(link instanceof HTMLAnchorElement)) return;
      const targetUrl = new URL(link.href, window.location.href);
      if (calendarDriver.value) targetUrl.searchParams.set('driver_user_id', calendarDriver.value);
      else targetUrl.searchParams.delete('driver_user_id');
      link.href = targetUrl.pathname + targetUrl.search + targetUrl.hash;
    });
  });
}

document.addEventListener('click', (event) => {
  const navigationLink = event.target instanceof Element ? event.target.closest('a[data-calendar-day], a.ux-month-nav') : null;
  if (!(navigationLink instanceof HTMLAnchorElement)) return;
  const dayLink = navigationLink.hasAttribute('data-calendar-day') ? navigationLink : null;
  const today = dayLink?.dataset.calendarToday || '';
  if (dayLink?.dataset.calendarDay && today && dayLink.dataset.calendarDay < today) {
    event.preventDefault();
    const error = document.querySelector('[data-booking-selection-error]');
    if (error instanceof HTMLElement) {
      error.textContent = 'ไม่สามารถเลือกวันที่ผ่านมาแล้วเพื่อจองรถตู้ได้';
      error.hidden = false;
      error.scrollIntoView({block: 'nearest'});
    }
    return;
  }
  const targetUrl = new URL(navigationLink.href, window.location.href);
  for (const name of ['start_date', 'end_date', 'start_time', 'end_time']) {
    const source = bookingFormLink instanceof HTMLFormElement ? bookingFormLink.elements.namedItem(name) : null;
    if (source instanceof HTMLInputElement && source.value) targetUrl.searchParams.set(name, source.value);
  }
  if (dayLink?.dataset.calendarDay) {
    targetUrl.searchParams.set('start_date', dayLink.dataset.calendarDay);
    targetUrl.searchParams.set('end_date', dayLink.dataset.calendarDay);
  }
  const selectedVehicle = vehicleFilter instanceof HTMLFormElement ? vehicleFilter.querySelector('[data-vehicle-filter-select]') : null;
  if (selectedVehicle instanceof HTMLSelectElement && selectedVehicle.value) targetUrl.searchParams.set('vehicle_id', selectedVehicle.value);
  if (calendarDriver instanceof HTMLSelectElement && calendarDriver.value) targetUrl.searchParams.set('driver_user_id', calendarDriver.value);
  navigationLink.href = targetUrl.pathname + targetUrl.search + targetUrl.hash;
  saveCalendarTransitionState({preserveDates: !dayLink});
});
function parseDmyDate(value) {
  const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(value);
  if (!match) return '';
  const [, dayText, monthText, yearText] = match;
  const day = Number(dayText), month = Number(monthText), inputYear = Number(yearText);
  const year = inputYear >= 2400 ? inputYear - 543 : inputYear;
  if (year < 1000 || month < 1 || month > 12 || day < 1 || day > 31) return '';
  const check = new Date(Date.UTC(year, month, 0)).getUTCDate();
  if (day > check) return '';
  return `${String(year).padStart(4, '0')}-${monthText}-${dayText}`;
}

function refreshBookingDateRangeError(form) {
  if (!(form instanceof HTMLFormElement)) return;
  const startDisplay = form.elements.namedItem('start_date_display');
  const endDisplay = form.elements.namedItem('end_date_display');
  const startValue = form.elements.namedItem('start_date');
  const endValue = form.elements.namedItem('end_date');
  const error = form.querySelector('[data-booking-selection-error]');
  if (!(startDisplay instanceof HTMLInputElement) || !(endDisplay instanceof HTMLInputElement)
    || !(startValue instanceof HTMLInputElement) || !(endValue instanceof HTMLInputElement)
    || !(error instanceof HTMLElement)) return;
  const rangeInvalid = Boolean(startValue.value && endValue.value) && endValue.value < startValue.value;
  if (rangeInvalid) {
    error.dataset.errorKind = 'date-range';
    error.textContent = 'วันสิ้นสุดเดิมอยู่ก่อนวันเริ่ม กรุณาเลือกวันสิ้นสุดใหม่';
    error.hidden = false;
    endDisplay.setCustomValidity(error.textContent);
    return;
  }
  endDisplay.setCustomValidity(endDisplay.value === '' || parseDmyDate(endDisplay.value.trim()) ? '' : 'กรุณากรอกวันที่รูปแบบ dd/mm/yyyy เช่น 19/11/2026');
  if (error.dataset.errorKind === 'date-range') {
    error.textContent = '';
    error.hidden = true;
    delete error.dataset.errorKind;
  }
}

function showPickerWithoutPageScroll(dialog, position) {
  const scrollX = window.scrollX;
  const scrollY = window.scrollY;
  if (!dialog.open) dialog.show();
  if (window.scrollX !== scrollX || window.scrollY !== scrollY) window.scrollTo(scrollX, scrollY);
  position();
}

document.querySelectorAll('[data-date-display]').forEach((display) => {
  if (!(display instanceof HTMLInputElement)) return;
  const group=display.parentElement,value=group?.querySelector('[data-date-value]'),picker=group?.querySelector('[data-date-picker]');
  if(!(value instanceof HTMLInputElement)||!(picker instanceof HTMLInputElement))return;
  const parts=(iso)=>{const x=/^(\d{4})-(\d{2})-(\d{2})$/.exec(iso||'');return x?{y:+x[1],m:+x[2]-1,d:+x[3]}:null;};
  const isoOf=(y,m,d)=>`${y}-${String(m+1).padStart(2,'0')}-${String(d).padStart(2,'0')}`;
  const today=bookingFormLink?.dataset.calendarToday||new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Bangkok'}).format(new Date()),todayP=parts(today);
  const dialog=document.createElement('dialog');dialog.className='custom-date-picker';dialog.setAttribute('aria-label','เลือกวันที่');
  dialog.innerHTML='<div class="custom-date-picker__panel"><header class="custom-date-picker__header"><button type="button" data-date-prev aria-label="เดือนก่อนหน้า">‹</button><div class="custom-date-picker__selectors"><select data-date-month aria-label="เลือกเดือน"></select><select data-date-year aria-label="เลือกปี พ.ศ."></select></div><button type="button" data-date-next aria-label="เดือนถัดไป">›</button></header><div class="custom-date-picker__weekdays" aria-hidden="true"></div><div class="custom-date-picker__days" data-date-days role="grid" aria-label="ปฏิทิน"></div><footer class="custom-date-picker__actions"><button type="button" data-date-clear>ล้างค่า</button><button type="button" data-date-today>วันนี้</button><button type="button" data-date-confirm>ตกลง</button></footer></div>';
  const monthSelect=dialog.querySelector('[data-date-month]'),yearSelect=dialog.querySelector('[data-date-year]'),daysEl=dialog.querySelector('[data-date-days]');
  Array.from({length:12},(_,m)=>new Intl.DateTimeFormat('th-TH',{month:'long',timeZone:'UTC'}).format(new Date(Date.UTC(2020,m,1)))).forEach((name,m)=>{const o=document.createElement('option');o.value=String(m);o.textContent=name;monthSelect.append(o);});
  ['อา.','จ.','อ.','พ.','พฤ.','ศ.','ส.'].forEach((n)=>{const s=document.createElement('span');s.textContent=n;dialog.querySelector('.custom-date-picker__weekdays').append(s);});
  let y=todayP.y,m=todayP.m,draft=value.value||'';
  const isOptionalDate=value.name==='pickup_date'||value.name==='dropoff_date';
  const minimum=()=>isOptionalDate?'':display.name==='start_date_display'?today:(bookingFormLink?.elements.namedItem('start_date')?.value||today);
  const render=()=>{monthSelect.value=String(m);const years=isOptionalDate?new Set(Array.from({length:21},(_,i)=>y-10+i).filter(year=>year>=1000&&year<=9999)):new Set(Array.from({length:11},(_,i)=>todayP.y+i));if(!isOptionalDate)years.add(y);const chosen=parts(draft);if(chosen)years.add(chosen.y);dialog.querySelector('[data-date-today]').disabled=today<minimum();
    yearSelect.replaceChildren(...[...years].sort((a,b)=>a-b).map((year)=>{const o=document.createElement('option');o.value=String(year);o.textContent=String(year+543);return o;}));yearSelect.value=String(y);
    const first=new Date(Date.UTC(y,m,1)).getUTCDay(),count=new Date(Date.UTC(y,m+1,0)).getUTCDate(),prev=new Date(Date.UTC(y,m,0)).getUTCDate(),buttons=[];
    for(let i=0;i<42;i++){let yy=y,mm=m,dd=i-first+1,out=false;if(dd<1){dd=prev+dd;mm--;out=true;if(mm<0){mm=11;yy--;}}else if(dd>count){dd-=count;mm++;out=true;if(mm>11){mm=0;yy++;}}
      const date=isoOf(yy,mm,dd),b=document.createElement('button');b.type='button';b.className='custom-date-picker__day';b.textContent=String(dd);b.dataset.dateIso=date;b.setAttribute('role','gridcell');
      if(out)b.classList.add('is-outside-month');if(draft===date){b.classList.add('is-selected');b.setAttribute('aria-selected','true');}if(date===today)b.classList.add('is-today');if(date<minimum()){b.disabled=true;b.classList.add('is-disabled');}buttons.push(b);}daysEl.replaceChildren(...buttons);};
  const position=()=>{if(!dialog.open)return;const margin=8,gap=6,anchor=display.getBoundingClientRect(),popup=dialog.getBoundingClientRect(),viewportWidth=document.documentElement.clientWidth||window.innerWidth,viewportHeight=document.documentElement.clientHeight||window.innerHeight,below=viewportHeight-anchor.bottom-gap,openAbove=below<popup.height,maxLeft=Math.max(margin,viewportWidth-popup.width-margin),left=Math.min(Math.max(margin,anchor.left),maxLeft),maxTop=Math.max(margin,viewportHeight-popup.height-margin),top=openAbove?Math.min(Math.max(margin,anchor.top-gap-popup.height),maxTop):Math.min(Math.max(margin,anchor.bottom+gap),maxTop);dialog.style.position='fixed';dialog.style.inset='auto';dialog.style.left=`${left}px`;dialog.style.top=`${top}px`;dialog.style.right='auto';dialog.style.bottom='auto';dialog.style.zIndex='2147483000';dialog.classList.toggle('is-above',openAbove);dialog.classList.remove('is-constrained');dialog.classList.toggle('is-right-aligned',anchor.left+popup.width>viewportWidth-margin);};
  const sync=()=>{const iso=parseDmyDate(display.value.trim());if(!isOptionalDate&&iso&&iso<today){display.setCustomValidity('ไม่สามารถเลือกวันที่ผ่านมาแล้วเพื่อจองรถตู้ได้');value.value='';picker.value='';if(display.name==='start_date_display'){const ev=bookingFormLink?.elements.namedItem('end_date'),ed=bookingFormLink?.elements.namedItem('end_date_display'),ep=bookingFormLink?.querySelector('[name="end_date"] + [data-date-picker]');if(ev instanceof HTMLInputElement)ev.value='';if(ed instanceof HTMLInputElement)ed.value='';if(ep instanceof HTMLInputElement)ep.value='';}bookingFormLink?.dispatchEvent(new Event('booking-selection-change'));return;}
    value.value=iso;picker.value=iso;if(iso){const p=parts(iso);display.value=`${String(p.d).padStart(2,'0')}/${String(p.m+1).padStart(2,'0')}/${p.y+543}`;}if(value.name==='start_date'&&bookingFormLink instanceof HTMLFormElement){const ep=bookingFormLink.querySelector('[name="end_date"] + [data-date-picker]');if(ep instanceof HTMLInputElement)ep.min=iso||today;refreshBookingDateRangeError(bookingFormLink);}
    display.setCustomValidity(display.value===''||iso?'':'กรุณากรอกวันที่รูปแบบ dd/mm/yyyy เช่น 19/11/2026');refreshBookingDateRangeError(bookingFormLink);bookingFormLink?.dispatchEvent(new Event('booking-selection-change'));};
  if(isOptionalDate)picker.removeAttribute('min');else picker.min=display.name==='start_date_display'?today:minimum();
  const open=()=>{const s=parts(value.value);draft=value.value;y=s?.y||todayP.y;m=s?.m??todayP.m;render();showPickerWithoutPageScroll(dialog,position);};
  const trigger=document.createElement('button');trigger.type='button';trigger.className='custom-date-picker__trigger';trigger.setAttribute('aria-label','เลือกวันที่');trigger.innerHTML='<svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18"/></svg>';
  group.classList.add('custom-date-picker__field');display.classList.add('custom-date-picker__input');display.after(trigger);document.body.append(dialog);display.addEventListener('input',sync);display.addEventListener('change',sync);display.addEventListener('click',open);trigger.addEventListener('click',open);
  display.addEventListener('keydown',(e)=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();open();}});
  dialog.addEventListener('change',(e)=>{if(e.target===monthSelect||e.target===yearSelect){m=Number(monthSelect.value);y=Number(yearSelect.value);render();}});
  dialog.addEventListener('click',(e)=>{const b=e.target instanceof Element?e.target.closest('button'):null;if(!b)return;
    if(b.matches('[data-date-prev]')){m--;if(m<0){m=11;y--;}render();}else if(b.matches('[data-date-next]')){m++;if(m>11){m=0;y++;}render();}
    else if(b.matches('[data-date-clear]')){draft='';render();}else if(b.matches('[data-date-today]')){draft=today;y=todayP.y;m=todayP.m;render();}
    else if(b.matches('[data-date-confirm]')){const p=parts(draft);display.value=p?`${String(p.d).padStart(2,'0')}/${String(p.m+1).padStart(2,'0')}/${p.y+543}`:'';sync();dialog.close();display.focus();}
    else if(b.hasAttribute('data-date-iso')&&!b.disabled){draft=b.dataset.dateIso;render();}});
  document.addEventListener('pointerdown',(e)=>{if(dialog.open&&!dialog.contains(e.target)&&e.target!==display)dialog.close();});
  window.addEventListener('resize',()=>position());window.addEventListener('scroll',()=>position(),true);sync();
});
document.querySelectorAll('[data-time-display]').forEach((display) => {
  if (!(display instanceof HTMLInputElement)) return;
  const value = display.parentElement?.querySelector('[data-time-value]');
  if (!(value instanceof HTMLInputElement)) return;
  const sync = () => {
    const time = display.value.trim();
    const valid = /^(?:[01]\d|2[0-3]):[0-5]\d$/.test(time);
    value.value = valid ? time : '';
    display.setCustomValidity(time === '' || valid ? '' : 'Please enter 24-hour time, such as 08:00');
    bookingFormLink?.dispatchEvent(new Event('booking-selection-change'));
  };
  display.addEventListener('input', sync);
  display.addEventListener('change', sync);
  const dialog = document.createElement('dialog');
  dialog.className = 'custom-time-picker';
  dialog.setAttribute('aria-label', 'เลือกเวลา');
  dialog.innerHTML = '<div class="custom-time-picker__panel"><section><h2>ชั่วโมง</h2><div class="custom-time-picker__options" data-time-hours role="listbox" aria-label="ชั่วโมง 00 ถึง 23"></div></section><section><h2>นาที</h2><div class="custom-time-picker__options" data-time-minutes role="listbox" aria-label="นาที 00 ถึง 59"></div></section><div class="custom-time-picker__actions"><button type="button" data-time-cancel>ยกเลิก</button><button type="button" data-time-confirm>ตกลง</button></div></div>';
  const hours = dialog.querySelector('[data-time-hours]');
  const minutes = dialog.querySelector('[data-time-minutes]');
  const option = (n, part) => {
    const button = document.createElement('button');
    button.type = 'button'; button.className = 'custom-time-picker__option';
    button.textContent = String(n).padStart(2, '0'); button.dataset.timePart = part;
    button.dataset.timeNumber = String(n); button.setAttribute('role', 'option'); return button;
  };
  for (let n = 0; n < 24; n += 1) hours.append(option(n, 'hour'));
  for (let n = 0; n < 60; n += 1) minutes.append(option(n, 'minute'));
  let h = 8, m = 0;
  const mark = () => dialog.querySelectorAll('[data-time-part]').forEach((button) => {
    const selected = Number(button.dataset.timeNumber) === (button.dataset.timePart === 'hour' ? h : m);
    button.setAttribute('aria-selected', String(selected)); button.classList.toggle('is-selected', selected);
    if (selected) button.scrollIntoView({ block: 'nearest' });
  });
  const positionPicker = () => {
    if (!dialog.open) return;
    const margin = 8;
    const gap = 6;
    const anchor = display.getBoundingClientRect();
    const popup = dialog.getBoundingClientRect();
    const viewportWidth = document.documentElement.clientWidth || window.innerWidth;
    const viewportHeight = document.documentElement.clientHeight || window.innerHeight;
    const below = viewportHeight - anchor.bottom - gap;
    const openAbove = below < popup.height;
    const left = Math.min(Math.max(margin, anchor.left), Math.max(margin, viewportWidth - popup.width - margin));
    const maxTop = Math.max(margin, viewportHeight - popup.height - margin);
    const top = openAbove
      ? Math.min(Math.max(margin, anchor.top - gap - popup.height), maxTop)
      : Math.min(Math.max(margin, anchor.bottom + gap), maxTop);

    dialog.style.position = 'fixed';
    dialog.style.inset = 'auto';
    dialog.style.left = `${left}px`;
    dialog.style.top = `${top}px`;
    dialog.style.right = 'auto';
    dialog.style.bottom = 'auto';
    dialog.style.zIndex = '2147483000';
    dialog.classList.toggle('is-above', openAbove);
    dialog.classList.remove('is-constrained');
    dialog.classList.toggle('is-right-aligned', anchor.left + popup.width > viewportWidth - margin);
  };
  const openPicker = () => {
    const time = /^(?:[01]\d|2[0-3]):[0-5]\d$/.test(display.value) ? display.value : '08:00';
    [h, m] = time.split(':').map(Number); mark();
    showPickerWithoutPageScroll(dialog, positionPicker);
  };
  const trigger = document.createElement('button');
  trigger.type = 'button'; trigger.className = 'custom-time-picker__trigger'; trigger.setAttribute('aria-label', 'Open time picker');
  trigger.innerHTML = '<svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
  display.parentElement.classList.add('custom-time-picker__field'); display.after(trigger); document.body.append(dialog); display.addEventListener('click', openPicker); trigger.addEventListener('click', openPicker);
  display.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openPicker(); } });
  dialog.addEventListener('click', (event) => {
    const target = event.target; if (!(target instanceof HTMLButtonElement)) return;
    if (target.matches('[data-time-cancel]')) { dialog.close(); display.focus(); return; }
    if (target.matches('[data-time-confirm]')) {
      display.value = String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
      sync(); display.dispatchEvent(new Event('input', { bubbles: true })); dialog.close(); display.focus(); return;
    }
    if (target.hasAttribute('data-time-part')) {
      if (target.dataset.timePart === 'hour') h = Number(target.dataset.timeNumber); else m = Number(target.dataset.timeNumber);
      mark();
    }
  });
  document.addEventListener('pointerdown', (event) => {
    if (!dialog.open || dialog.contains(event.target) || display.contains(event.target) || trigger.contains(event.target)) return;
    dialog.close();
  });
  window.addEventListener('resize', () => positionPicker());
  window.addEventListener('scroll', () => positionPicker(), true);
  dialog.addEventListener('close', () => { dialog.classList.remove('is-above', 'is-constrained', 'is-right-aligned'); });
  sync();
});

if (bookingFormLink instanceof HTMLFormElement) {
  const submitButton = bookingFormLink.querySelector('[data-booking-submit]');
  const disabledReason = bookingFormLink.querySelector('[data-booking-disabled-reason]');
  const canSubmit = bookingFormLink.dataset.bookingCanSubmit === 'true';
  const advanceWarning = bookingFormLink.querySelector('[data-booking-advance-warning]');
  const isUnderFiveWeekdays = (iso, today) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso) || !/^\d{4}-\d{2}-\d{2}$/.test(today)) return false;
    const [y, m, d] = today.split('-').map(Number);
    const cursor = new Date(Date.UTC(y, m - 1, d));
    let weekdays = 0;
    while (weekdays < 5) {
      cursor.setUTCDate(cursor.getUTCDate() + 1);
      const weekday = cursor.getUTCDay();
      if (weekday >= 1 && weekday <= 5) weekdays += 1;
    }
    const earliest = `${cursor.getUTCFullYear()}-${String(cursor.getUTCMonth() + 1).padStart(2, '0')}-${String(cursor.getUTCDate()).padStart(2, '0')}`;
    return iso < earliest;
  };
  const dateTimeInstant = (date, time) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date || '') || !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(time || '')) return null;
    const dateCheck = new Date(date + 'T00:00:00Z');
    if (!Number.isFinite(dateCheck.getTime()) || dateCheck.toISOString().slice(0, 10) !== date) return null;
    const instant = Date.parse(date + 'T' + time + ':00+07:00');
    return Number.isFinite(instant) ? instant : null;
  };
  const windowValidationError = (startDate, startTime, endDate, endTime) => {
    const start = dateTimeInstant(startDate?.value, startTime?.value);
    const end = dateTimeInstant(endDate?.value, endTime?.value);
    if (start !== null && start < Date.now()) return '\u0e27\u0e31\u0e19\u0e41\u0e25\u0e30\u0e40\u0e27\u0e25\u0e32\u0e40\u0e23\u0e34\u0e48\u0e21\u0e15\u0e49\u0e19\u0e15\u0e49\u0e2d\u0e07\u0e44\u0e21\u0e48\u0e2d\u0e22\u0e39\u0e48\u0e43\u0e19\u0e2d\u0e14\u0e35\u0e15';
    if (start !== null && end !== null && end <= start) return '\u0e27\u0e31\u0e19\u0e41\u0e25\u0e30\u0e40\u0e27\u0e25\u0e32\u0e2a\u0e34\u0e49\u0e19\u0e2a\u0e38\u0e14\u0e15\u0e49\u0e2d\u0e07\u0e21\u0e32\u0e01\u0e01\u0e27\u0e48\u0e32\u0e27\u0e31\u0e19\u0e41\u0e25\u0e30\u0e40\u0e27\u0e25\u0e32\u0e40\u0e23\u0e34\u0e48\u0e21\u0e15\u0e49\u0e19';
    return '';
  };
  const overlapError = 'รถคันนี้มีคำร้องในช่วงเวลาที่เลือก กรุณาเลือกช่วงเวลาอื่น';
  const availabilityUnavailableError = 'ตรวจสอบช่วงเวลาการจองไม่ได้ กรุณาลองใหม่อีกครั้ง';
  let availabilityState = 'idle';
  let availabilityKey = '';
  let verifiedAvailabilityKey = '';
  let availabilityRequestId = 0;
  let availabilityTimer = 0;
  let availabilityAbort = null;
  const currentSelectionKey = () => {
    const vehicle = bookingFormLink.elements.namedItem('vehicle_id');
    const driver = bookingFormLink.elements.namedItem('driver_user_id');
    const startDate = bookingFormLink.elements.namedItem('start_date');
    const startTime = bookingFormLink.elements.namedItem('start_time');
    const endDate = bookingFormLink.elements.namedItem('end_date');
    const endTime = bookingFormLink.elements.namedItem('end_time');
    const today = bookingFormLink.dataset.calendarToday || '';
    if (!(vehicle instanceof HTMLInputElement) || !/^\d+$/.test(vehicle.value)
      || !(driver instanceof HTMLSelectElement) || !/^\d+$/.test(driver.value)
      || !(startDate instanceof HTMLInputElement) || !(startTime instanceof HTMLInputElement)
      || !(endDate instanceof HTMLInputElement) || !(endTime instanceof HTMLInputElement)
      || !/^\d{4}-\d{2}-\d{2}$/.test(startDate.value) || !/^\d{4}-\d{2}-\d{2}$/.test(endDate.value)
      || startDate.value < today || endDate.value < today
      || !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(startTime.value) || !/^(?:[01]\d|2[0-3]):[0-5]\d$/.test(endTime.value)
      || `${startDate.value}T${startTime.value}` >= `${endDate.value}T${endTime.value}`
      || windowValidationError(startDate, startTime, endDate, endTime)) return '';
    return [vehicle.value, driver.value, `${startDate.value}T${startTime.value}`, `${endDate.value}T${endTime.value}`].join('|');
  };
  const refreshSubmitState = () => {
    if (!(submitButton instanceof HTMLButtonElement)) return;
    const vehicle = bookingFormLink.elements.namedItem('vehicle_id');
    const driver = bookingFormLink.elements.namedItem('driver_user_id');
    const startDate = bookingFormLink.elements.namedItem('start_date');
    const startTime = bookingFormLink.elements.namedItem('start_time');
    const endDate = bookingFormLink.elements.namedItem('end_date');
    const endTime = bookingFormLink.elements.namedItem('end_time');
    const today = bookingFormLink.dataset.calendarToday || '';
    const dateOk = (value) => /^\d{4}-\d{2}-\d{2}$/.test(value || '') && value >= today;
    const timeOk = (value) => /^(?:[01]\d|2[0-3]):[0-5]\d$/.test(value || '');
    const dateOrdered = startDate instanceof HTMLInputElement && endDate instanceof HTMLInputElement && endDate.value >= startDate.value;
    const ordered = startDate instanceof HTMLInputElement && startTime instanceof HTMLInputElement
      && endDate instanceof HTMLInputElement && endTime instanceof HTMLInputElement
      && `${startDate.value}T${startTime.value}` < `${endDate.value}T${endTime.value}`;
    const windowError = windowValidationError(startDate, startTime, endDate, endTime);
    const selectionKey = currentSelectionKey();
    if (selectionKey !== availabilityKey) {
      availabilityKey = selectionKey;
      verifiedAvailabilityKey = '';
      availabilityRequestId += 1;
      if (availabilityTimer) window.clearTimeout(availabilityTimer);
      if (availabilityAbort) availabilityAbort.abort();
      availabilityAbort = null;
      if (!selectionKey) availabilityState = 'idle';
      else {
        availabilityState = 'pending';
        const requestId = availabilityRequestId;
        availabilityTimer = window.setTimeout(async () => {
          const [vehicleId, driverUserId, start, end] = selectionKey.split('|');
          const query = new URLSearchParams({ vehicle_id: vehicleId, driver_user_id: driverUserId, start, end });
          const controller = new AbortController();
          availabilityAbort = controller;
          try {
            const response = await fetch(`${appUrl('')}/bookings/calendar/availability?${query.toString()}`, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal });
            if (!response.ok) throw new Error('availability unavailable');
            const result = await response.json();
            if (requestId !== availabilityRequestId || currentSelectionKey() !== selectionKey) return;
            availabilityState = result?.available === true ? 'available' : 'conflict';
            verifiedAvailabilityKey = selectionKey;
            refreshSubmitState();
          } catch {
            if (requestId !== availabilityRequestId || currentSelectionKey() !== selectionKey) return;
            availabilityState = 'error';
            verifiedAvailabilityKey = selectionKey;
            refreshSubmitState();
          }
        }, 180);
      }
    }
    const availabilityError = verifiedAvailabilityKey === selectionKey && availabilityState === 'conflict'
      ? overlapError : verifiedAvailabilityKey === selectionKey && availabilityState === 'error' ? availabilityUnavailableError : '';
    const errorBox = bookingFormLink.querySelector('[data-booking-selection-error]');
    if (errorBox instanceof HTMLElement) {
      errorBox.textContent = windowError || availabilityError;
      errorBox.hidden = !windowError && !availabilityError;
    }
    const availabilityOk = selectionKey !== '' && availabilityState === 'available' && verifiedAvailabilityKey === selectionKey;
    submitButton.disabled = !canSubmit || Boolean(windowError) || !(vehicle instanceof HTMLInputElement) || !/^\d+$/.test(vehicle.value)
      || !(driver instanceof HTMLSelectElement) || !/^\d+$/.test(driver.value)
      || !(startDate instanceof HTMLInputElement) || !(endDate instanceof HTMLInputElement)
      || !(startTime instanceof HTMLInputElement) || !(endTime instanceof HTMLInputElement)
      || !dateOk(startDate.value) || !dateOk(endDate.value) || !dateOrdered || !timeOk(startTime.value) || !timeOk(endTime.value) || !ordered || !availabilityOk;
    if (advanceWarning instanceof HTMLElement && startDate instanceof HTMLInputElement) advanceWarning.hidden = !isUnderFiveWeekdays(startDate.value, today);
    if (disabledReason instanceof HTMLElement) disabledReason.textContent = !canSubmit ? 'บทบาทนี้ไม่มีสิทธิ์เข้าดูหน้าแผนที่' : !(vehicle instanceof HTMLInputElement) ? 'ยังไม่มีรถตู้ที่เลือกได้' : !dateOk(startDate?.value) || !dateOk(endDate?.value) ? 'กรุณาเลือกวันที่ไม่ย้อนหลังจากวันนี้' : !timeOk(startTime?.value) || !timeOk(endTime?.value) ? 'กรุณาเลือกเวลาเริ่มและเวลาสิ้นสุด' : !ordered ? 'วันเวลาสิ้นสุดต้องอยู่หลังวันเวลาเริ่ม' : '';
  };
  bookingFormLink.addEventListener('booking-selection-change', refreshSubmitState);
  bookingFormLink.elements.namedItem('driver_user_id')?.addEventListener('change', refreshSubmitState);
  bookingFormLink.querySelectorAll('[data-date-display],[data-time-display]').forEach((input) => input.addEventListener('input', refreshSubmitState));
  refreshSubmitState();
  bookingFormLink.addEventListener('submit', (event) => {
    bookingFormLink.querySelectorAll('[data-date-display]').forEach((display) => {
      if (display instanceof HTMLInputElement) display.dispatchEvent(new Event('input', { bubbles: true }));
    });
    const startDate = bookingFormLink.elements.namedItem('start_date');
    const startTime = bookingFormLink.elements.namedItem('start_time');
    const endDate = bookingFormLink.elements.namedItem('end_date');
    const endTime = bookingFormLink.elements.namedItem('end_time');
    const vehicleId = bookingFormLink.elements.namedItem('vehicle_id');
    const driverId = bookingFormLink.elements.namedItem('driver_user_id');
    const start = bookingFormLink.querySelector('[data-booking-start]');
    const end = bookingFormLink.querySelector('[data-booking-end]');
    const error = bookingFormLink.querySelector('[data-booking-selection-error]');
    if (!(startDate instanceof HTMLInputElement) || !(startTime instanceof HTMLInputElement)
      || !(endDate instanceof HTMLInputElement) || !(endTime instanceof HTMLInputElement)
      || !(vehicleId instanceof HTMLInputElement) || !(start instanceof HTMLInputElement)
      || !(driverId instanceof HTMLSelectElement)
      || !(end instanceof HTMLInputElement) || !(error instanceof HTMLElement)) return;
    error.hidden = true;
    error.textContent = '';
    if (!bookingFormLink.reportValidity()) { event.preventDefault(); return; }
    const startValue = `${startDate.value}T${startTime.value}`;
    const endValue = `${endDate.value}T${endTime.value}`;
    const today = bookingFormLink.dataset.calendarToday || '';
    const localDateTimePattern = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/;
    if (!vehicleId.value || !/^\d+$/.test(vehicleId.value)) error.textContent = 'กรุณาเลือกรถตู้ที่พร้อมใช้งาน';
    else if (!/^\d+$/.test(driverId.value)) error.textContent = 'กรุณาเลือกพนักงานขับรถ';
    else if (windowValidationError(startDate, startTime, endDate, endTime)) error.textContent = windowValidationError(startDate, startTime, endDate, endTime);
else if (!today || startDate.value < today || endDate.value < today) error.textContent ='ไม่สามารถเลือกวันที่ผ่านมาแล้วเพื่อจองรถตู้ได้';
    else if (endDate.value < startDate.value) error.textContent = 'วันสิ้นสุดต้องไม่น้อยกว่าวันเริ่ม';
    else if (!localDateTimePattern.test(startValue) || !localDateTimePattern.test(endValue) || endValue <= startValue) error.textContent = 'วันและเวลาสิ้นสุดต้องอยู่หลังวันและเวลาเริ่มต้น';
    if (error.textContent) {
      error.hidden = false;
      event.preventDefault();
      return;
    }
    const selectionKey = currentSelectionKey();
    if (!selectionKey || availabilityState !== 'available' || verifiedAvailabilityKey !== selectionKey) {
      event.preventDefault();
      if (selectionKey && verifiedAvailabilityKey === selectionKey && (availabilityState === 'conflict' || availabilityState === 'error')) {
        error.textContent = availabilityState === 'conflict' ? overlapError : availabilityUnavailableError;
        error.hidden = false;
      }
      refreshSubmitState();
      return;
    }
    start.value = startValue;
    end.value = endValue;
  });
}

const calendarTimePopup = document.querySelector('[data-calendar-time-popup]');
if (calendarTimePopup instanceof HTMLElement) {
  const popupDate = calendarTimePopup.querySelector('[data-calendar-time-popup-date]');
  const popupItems = calendarTimePopup.querySelector('[data-calendar-time-popup-items]');
  const popupColors = new Set(['bg-yellow-500', 'bg-green-600', 'bg-red-600', 'bg-slate-500']);
  let activeCalendarDay = null;
  let hidePopupTimer = 0;
  let hoverShowTimer = 0;
  let longPressTimer = 0;
  let pointerStart = null;
  let longPressHandled = false;
  let suppressCalendarClick = false;
  let suppressClickTimer = 0;
  if (calendarTimePopup.parentElement !== document.body) document.body.append(calendarTimePopup);
  const hidePopup = () => {
    calendarTimePopup.hidden = true;
    activeCalendarDay = null;
  };
  const schedulePopupHide = () => {
    window.clearTimeout(hidePopupTimer);
    hidePopupTimer = window.setTimeout(() => {
      if (!calendarTimePopup.matches(':hover')) hidePopup();
    }, 160);
  };
  const positionPopup = (day) => {
    const bounds = day.getBoundingClientRect();
    const margin = 8;
    calendarTimePopup.style.left = `${margin}px`;
    calendarTimePopup.style.top = `${margin}px`;
    const popupBounds = calendarTimePopup.getBoundingClientRect();
    const left = Math.max(margin, Math.min(bounds.left, window.innerWidth - popupBounds.width - margin));
    let top = bounds.bottom + margin;
    if (top + popupBounds.height > window.innerHeight - margin) top = bounds.top - popupBounds.height - margin;
    top = Math.max(margin, Math.min(top, window.innerHeight - popupBounds.height - margin));
    calendarTimePopup.style.left = `${left}px`;
    calendarTimePopup.style.top = `${top}px`;
  };
  const showPopup = (day) => {
    if (!(popupDate instanceof HTMLElement) || !(popupItems instanceof HTMLElement)) return false;
    let events;
    try { events = JSON.parse(day.dataset.calendarRequests || '[]'); } catch { return false; }
    if (!Array.isArray(events) || events.length === 0) return false;
    const dayDate = day.dataset.calendarDay || '';
    const date = new Date(`${dayDate}T12:00:00+07:00`);
    if (!Number.isFinite(date.getTime())) return false;
    popupDate.textContent = new Intl.DateTimeFormat('th-TH-u-ca-buddhist', {
      day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Asia/Bangkok'
    }).format(date);
    popupItems.replaceChildren();
    for (const event of events) {
      if (!event || !popupColors.has(event.color) || !/^\d{2}:\d{2}$/.test(event.start || '') || !/^\d{2}:\d{2}$/.test(event.end || '')) continue;
      const row = document.createElement('div');
      row.className = 'flex items-start gap-2 rounded-lg px-2 py-1.5 text-sm';
      const dot = document.createElement('span');
      dot.className = `mt-1 size-2 shrink-0 rounded-full ${event.color}`;
      dot.setAttribute('aria-hidden', 'true');
      const details = document.createElement('span');
      details.className = 'min-w-0 flex-1';
      const name = document.createElement('span');
      name.className = 'block break-words font-semibold text-slate-900';
      const fullName = [event.prefix, event.first_name, event.last_name].filter(Boolean).join(' ');
      name.textContent = fullName || event.name || 'ไม่ระบุชื่อผู้ขอ';
      const meta = document.createElement('span');
      meta.className = 'block text-xs text-slate-600';
      meta.textContent = `${event.start}–${event.end} น. · ${event.status || ''}`;
      details.append(name, meta);
      row.append(dot, details);
      popupItems.append(row);
    }
    if (!popupItems.childElementCount) return false;
    activeCalendarDay = day;
    calendarTimePopup.hidden = false;
    positionPopup(day);
    return true;
  };
  document.querySelectorAll('[data-calendar-day]').forEach((day) => {
    day.addEventListener('pointerenter', (event) => {
      if (event.pointerType !== 'mouse') return;
      window.clearTimeout(hoverShowTimer);
      hoverShowTimer = window.setTimeout(() => {
        if (showPopup(day)) window.clearTimeout(hidePopupTimer);
      }, 400);
    });
    day.addEventListener('pointerleave', (event) => {
      if (event.pointerType !== 'mouse') return;
      window.clearTimeout(hoverShowTimer);
      schedulePopupHide();
    });
    day.addEventListener('focus', () => showPopup(day));
    day.addEventListener('blur', schedulePopupHide);
    day.addEventListener('pointerdown', (event) => {
      if (event.pointerType !== 'touch') return;
      window.clearTimeout(longPressTimer);
      longPressHandled = false;
      pointerStart = { x: event.clientX, y: event.clientY };
      longPressTimer = window.setTimeout(() => {
        longPressHandled = showPopup(day);
        if (longPressHandled) {
          suppressCalendarClick = true;
          window.clearTimeout(suppressClickTimer);
          suppressClickTimer = window.setTimeout(() => { suppressCalendarClick = false; }, 1200);
        }
      }, 500);
    });
    day.addEventListener('pointermove', (event) => {
      if (!pointerStart || event.pointerType !== 'touch') return;
      if (Math.hypot(event.clientX - pointerStart.x, event.clientY - pointerStart.y) > 12) window.clearTimeout(longPressTimer);
    });
    const endTouchPress = () => {
      window.clearTimeout(longPressTimer);
      pointerStart = null;
    };
    day.addEventListener('pointerup', endTouchPress);
    day.addEventListener('pointercancel', endTouchPress);
    day.addEventListener('contextmenu', (event) => { if (longPressHandled) event.preventDefault(); });
  });
  calendarTimePopup.addEventListener('pointerenter', () => window.clearTimeout(hidePopupTimer));
  calendarTimePopup.addEventListener('pointerleave', schedulePopupHide);
  document.addEventListener('click', (event) => {
    if (suppressCalendarClick && activeCalendarDay && event.target instanceof Node && activeCalendarDay.contains(event.target)) {
      event.preventDefault();
      event.stopImmediatePropagation();
      suppressCalendarClick = false;
      window.clearTimeout(suppressClickTimer);
      return;
    }
    if (activeCalendarDay && event.target instanceof Node && !activeCalendarDay.contains(event.target) && !calendarTimePopup.contains(event.target)) hidePopup();
  }, true);
  document.addEventListener('keydown', (event) => { if (event.key === 'Escape') hidePopup(); });
  window.addEventListener('resize', () => { if (activeCalendarDay) positionPopup(activeCalendarDay); });
  window.addEventListener('scroll', () => { if (activeCalendarDay) positionPopup(activeCalendarDay); }, true);
}

document.addEventListener('input', (event) => {
  if (event.target instanceof HTMLInputElement && event.target.form?.matches('[data-account-create]')) {
    for (const name of ['password', 'password_confirmation']) {
      const input = event.target.form.elements.namedItem(name);
      if (input instanceof HTMLInputElement) input.setCustomValidity('');
    }
  }
});

document.addEventListener('change', (event) => {
  const target = event.target;
  if (target instanceof HTMLSelectElement && target.matches('[data-officer-status-filter], [data-request-status-filter]')) target.form?.requestSubmit();
  if (!(target instanceof HTMLSelectElement) || !target.matches('[data-login-type]')) return;
  const form = target.form;
  if (!(form instanceof HTMLFormElement) || !form.matches('[data-account-create]')) return;
  const identityType = form.querySelector('[data-login-type]')?.value || 'email';
  const phoneMode = identityType === 'phone';
  form.querySelectorAll('[data-login-email-only]').forEach(group => { group.hidden = phoneMode; });
  form.querySelectorAll('[data-email-login-field]').forEach(field => {
    field.disabled = phoneMode;
    field.required = !phoneMode;
  });
  form.querySelectorAll('[data-login-phone-only]').forEach(group => { group.hidden = !phoneMode; });
  form.querySelectorAll('[data-phone-login-field]').forEach(field => {
    field.disabled = !phoneMode;
    field.required = phoneMode;
  });
});

document.querySelectorAll('form[data-account-create]').forEach(form => {
  const type = form.querySelector('[data-login-type]');
  if (type instanceof HTMLSelectElement) type.dispatchEvent(new Event('change', { bubbles: true }));
});

const adminNotice = document.querySelector('[data-admin-notice="success"]');
if (adminNotice && window.Swal) {
  Swal.fire({ titleText: adminNotice.dataset.adminNoticeText || 'บันทึกสำเร็จ', icon: 'success', confirmButtonText: 'รับทราบ', buttonsStyling: false,
    customClass: { confirmButton: 'min-h-11 rounded-xl bg-up px-5 py-3 font-bold text-white' } });
}

const vehicleError = document.querySelector('[data-vehicle-save-error]');
if (vehicleError && window.Swal) {
  Swal.fire({ title: 'บันทึกไม่สำเร็จ', text: vehicleError.textContent.trim(), icon: 'error', confirmButtonText: 'รับทราบ', buttonsStyling: false,
    customClass: { confirmButton: 'min-h-11 rounded-xl bg-up px-5 py-3 font-bold text-white' } });
}

document.addEventListener('click', (event) => {
  if (!(event.target instanceof Element)) return;
  const trigger = event.target.closest('[data-home-guide]');
  if (!(trigger instanceof HTMLButtonElement) || !window.Swal) return;
  window.Swal.fire({
    titleText: trigger.dataset.guideTitle || 'วิธีการใช้งาน',
    text: trigger.dataset.guideDescription || '',
    icon: 'info',
    confirmButtonText: 'เข้าใจแล้ว',
    buttonsStyling: false,
    customClass: {
      popup: 'home-guide-popup',
      title: 'home-guide-popup-title',
      htmlContainer: 'home-guide-popup-copy',
      confirmButton: 'min-h-11 rounded-xl bg-up px-5 py-3 font-bold text-white'
    }
  });
});
