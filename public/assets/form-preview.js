window.appUrl = window.appUrl || ((p) => ((document.querySelector('meta[name="app-base"]') || {}).content || '') + p);
'use strict';
// Shared A4 controls for preview, printing and authorized workflow actions.
const paper = document.getElementById('document');
const warning = document.getElementById('print-warning');
const sampleReadOnly = document.body.dataset.formState === 'sample-readonly';
const textMeasureProbe = document.createElement('span');
Object.assign(textMeasureProbe.style, {
  position: 'fixed',
  left: '-100000px',
  top: '0',
  display: 'inline-block',
  width: 'max-content',
  maxWidth: 'none',
  padding: '0',
  border: '0',
  margin: '0',
  whiteSpace: 'pre',
  visibility: 'hidden',
  pointerEvents: 'none'
});
textMeasureProbe.setAttribute('aria-hidden', 'true');
document.body.append(textMeasureProbe);
let fontMeasurementReady = !document.fonts;
const decisionRadios = [...paper.querySelectorAll('input[name="approval_outcome"]')].filter(input => !input.disabled);
const rejectionReason = paper.querySelector('[data-approval-reason]');
const a4TextFields = new Set(paper.querySelectorAll('.field input[type="text"], .field textarea'));
const lastAcceptedFieldState = new WeakMap();
const replacementOverflowLimit = new WeakMap();
const replacementOverflowResetTimer = new WeakMap();
const printWarningText = warning?.textContent ?? '';
let fieldLimitNoticeTimer = null;
const fieldLimitNoticeText = 'ช่องนี้เต็มแล้วที่ขนาดตัวอักษรต่ำสุด 10 pt กรุณาลบบางส่วนก่อนพิมพ์หรือวางข้อความเพิ่ม';
let rejectionReasonOverflow = false;

if (document.body.dataset.officerDriverEdit === 'true') {
  const driverField = paper.querySelector('[data-officer-driver-field]');
  const driverTrigger = driverField?.querySelector('[data-officer-driver-trigger]');
  const driverPopover = driverField?.querySelector('[data-officer-driver-popover]');
  const driverOptions = [...(driverPopover?.querySelectorAll('[data-officer-driver-option]') || [])];
  const driverIdInput = document.querySelector('#booking-forward input[name="driver_user_id"]');
  const driverNameInput = driverField?.querySelector('[data-officer-driver-name-input]');
  const driverName = driverField?.querySelector('[data-officer-driver-name]');
  const driverPrintValue = driverField?.querySelector('[data-officer-driver-print]');
  const driverSaveStatus = document.querySelector('[data-officer-driver-save-status]');

  if (driverField && driverTrigger && driverPopover && driverIdInput && driverNameInput && driverName && driverPrintValue) {
    let savedDriverId = driverIdInput.value;
    let savedDriverName = driverNameInput.value;

    function positionDriverPopover() {
      const fieldRect = driverField.getBoundingClientRect();
      const gap = 4;
      const margin = 8;
      const width = Math.min(280, Math.max(fieldRect.width, window.innerWidth - margin * 2));
      driverPopover.style.width = `${width}px`;
      const left = Math.max(margin, Math.min(fieldRect.left, window.innerWidth - width - margin));
      const height = driverPopover.getBoundingClientRect().height;
      let top = fieldRect.bottom + gap;
      if (top + height > window.innerHeight - margin && fieldRect.top - height - gap >= margin) {
        top = fieldRect.top - height - gap;
      } else {
        top = Math.min(top, window.innerHeight - height - margin);
      }
      driverPopover.style.left = `${left}px`;
      driverPopover.style.top = `${Math.max(margin, top)}px`;
    }

    function closeDriverPopover(restoreFocus = false) {
      driverPopover.hidden = true;
      driverTrigger.setAttribute('aria-expanded', 'false');
      if (restoreFocus) driverTrigger.focus();
    }

    function openDriverPopover() {
      if (driverTrigger.disabled || driverOptions.length === 0) return;
      driverPopover.hidden = false;
      driverTrigger.setAttribute('aria-expanded', 'true');
      positionDriverPopover();
      const selected = driverOptions.find(option => option.getAttribute('aria-selected') === 'true') || driverOptions[0];
      selected.focus();
    }

    driverTrigger.addEventListener('click', () => {
      if (driverPopover.hidden) openDriverPopover();
      else closeDriverPopover();
    });
    driverTrigger.addEventListener('keydown', event => {
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        openDriverPopover();
      }
    });

    driverOptions.forEach((option, index) => {
      option.addEventListener('click', () => {
        const nextId = option.dataset.driverUserId || '';
        const nextName = option.dataset.driverName || option.textContent.trim();
        if (!/^\d+$/.test(nextId) || Number(nextId) <= 0) return;
        if (nextId === savedDriverId) {
          closeDriverPopover(true);
          return;
        }
        driverIdInput.value = nextId;
        driverNameInput.value = nextName;
        driverName.textContent = nextName;
        driverPrintValue.textContent = nextName;
        driverOptions.forEach(candidate => candidate.setAttribute('aria-selected', String(candidate === option)));
        driverIdInput.dispatchEvent(new Event('change', { bubbles: true }));
        driverNameInput.dispatchEvent(new Event('input', { bubbles: true }));
        closeDriverPopover(true);
        driverTrigger.disabled = true;
        if (driverSaveStatus) driverSaveStatus.textContent = 'กำลังบันทึกพนักงานขับรถ';

        (async () => {
          try {
            const response = await fetch(appUrl('/officer/booking-requests/update'), {
              method: 'POST',
              body: new FormData(driverIdInput.form),
              credentials: 'same-origin',
              headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const result = await response.json();
            if (!response.ok || result.status !== 'updated') {
              throw new Error(result.message || 'บันทึกพนักงานขับรถไม่สำเร็จ กรุณาตรวจสอบช่วงเวลาและสิทธิ์การแก้ไข');
            }
            const versionInput = driverIdInput.form.elements.namedItem('booking_version');
            if (versionInput instanceof HTMLInputElement && result.version) versionInput.value = String(result.version);
            savedDriverId = nextId;
            savedDriverName = nextName;
            if (driverSaveStatus) driverSaveStatus.textContent = 'บันทึกพนักงานขับรถแล้ว';
          } catch (error) {
            driverIdInput.value = savedDriverId;
            driverNameInput.value = savedDriverName;
            driverName.textContent = savedDriverName;
            driverPrintValue.textContent = savedDriverName;
            driverOptions.forEach(candidate => candidate.setAttribute('aria-selected', String(candidate.dataset.driverUserId === savedDriverId)));
            driverIdInput.dispatchEvent(new Event('change', { bubbles: true }));
            driverNameInput.dispatchEvent(new Event('input', { bubbles: true }));
            const message = error instanceof Error ? error.message : 'บันทึกพนักงานขับรถไม่สำเร็จ';
            if (driverSaveStatus) driverSaveStatus.textContent = message;
            if (window.Swal) await window.Swal.fire({ icon: 'error', title: 'บันทึกพนักงานขับรถไม่สำเร็จ', text: message });
          } finally {
            driverTrigger.disabled = false;
          }
        })();
      });
      option.addEventListener('keydown', event => {
        let nextIndex = index;
        if (event.key === 'ArrowDown') nextIndex = (index + 1) % driverOptions.length;
        else if (event.key === 'ArrowUp') nextIndex = (index - 1 + driverOptions.length) % driverOptions.length;
        else if (event.key === 'Home') nextIndex = 0;
        else if (event.key === 'End') nextIndex = driverOptions.length - 1;
        else if (event.key === 'Escape') {
          event.preventDefault();
          closeDriverPopover(true);
          return;
        } else return;
        event.preventDefault();
        driverOptions[nextIndex].focus();
      });
    });

    document.addEventListener('pointerdown', event => {
      if (!driverField.contains(event.target)) closeDriverPopover();
    }, true);
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && !driverPopover.hidden) closeDriverPopover(true);
    });
    window.addEventListener('resize', () => {
      if (!driverPopover.hidden) positionDriverPopover();
    });
    window.addEventListener('scroll', () => {
      if (!driverPopover.hidden) positionDriverPopover();
    }, true);
  }
}

if (sampleReadOnly) {
  // Keep the sample immutable as a form state, even if browser-side markup is re-rendered.
  paper.querySelectorAll('input:not([type="radio"]):not([type="checkbox"]), textarea').forEach(input => { input.readOnly = true; });
  paper.querySelectorAll('input[type="radio"], input[type="checkbox"], select, button').forEach(input => { input.disabled = true; });
  ['beforeinput', 'paste', 'cut', 'drop'].forEach(type => paper.addEventListener(type, event => event.preventDefault(), true));
}

function measurableFieldWidth(input) {
  const printValue = input?.nextElementSibling?.classList.contains('print-value') ? input.nextElementSibling : null;
  return input?.clientWidth || printValue?.clientWidth || 0;
}

function measureTextField(input, value, sizePt) {
  if (!input) return {width: Number.POSITIVE_INFINITY, available: 0, lines: Number.POSITIVE_INFINITY};
  const lines = String(value ?? '').split(/\r?\n/);
  const style = getComputedStyle(input);
  const renderedWidth = measurableFieldWidth(input);
  if (renderedWidth <= 0) return {width: 0, available: Number.POSITIVE_INFINITY, lines: lines.length};
  const available = Math.max(0, renderedWidth - parseFloat(style.paddingLeft || '0') - parseFloat(style.paddingRight || '0') - 1);
  Object.assign(textMeasureProbe.style, {
    fontFamily: style.fontFamily,
    fontSize: sizePt + 'pt',
    fontWeight: style.fontWeight,
    fontStyle: style.fontStyle,
    fontVariant: style.fontVariant,
    fontStretch: style.fontStretch,
    letterSpacing: style.letterSpacing,
    wordSpacing: style.wordSpacing,
    textTransform: style.textTransform,
    direction: style.direction,
    fontKerning: style.fontKerning,
    fontFeatureSettings: style.fontFeatureSettings,
    fontVariationSettings: style.fontVariationSettings
  });
  const width = lines.reduce((widest, line) => {
    textMeasureProbe.textContent = line || ' ';
    return Math.max(widest, textMeasureProbe.getBoundingClientRect().width);
  }, 0);
  return {width, available, lines: lines.length};
}

function fieldOverflowAtSize(input, value, sizePt) {
  const measured = measureTextField(input, value, sizePt);
  const lineOverflow = Math.max(0, measured.lines - 1) * Math.max(1, measured.available);
  return Math.max(0, measured.width - measured.available) + lineOverflow;
}

function textFitsAtSize(input, value, sizePt) {
  const measured = measureTextField(input, value, sizePt);
  return measured.lines === 1 && measured.width <= measured.available + 0.25;
}

function findBestFontSize(measureAtSize) {
  let minimumResult = null;
  for (let quarterPoints = 60; quarterPoints >= 40; quarterPoints -= 1) {
    const sizePt = quarterPoints / 4;
    const result = measureAtSize(sizePt);
    if (!result) return null;
    if (result.fits) return {sizePt, fits: true, result};
    minimumResult = {sizePt, fits: false, result};
  }
  return minimumResult;
}
function fieldTextLength(value) {
  const text = String(value ?? '');
  if (typeof Intl.Segmenter === 'function') {
    return Array.from(new Intl.Segmenter('th', {granularity: 'grapheme'}).segment(text)).length;
  }
  return Array.from(text).length;
}

// Affiliation text uses one editable source value and the two existing print fields.
// The hidden continuation value is retained and included when measuring the pair.
const wrappingFieldIds = new Set(['requester_affiliation', 'requester_affiliation_continued', 'rejection_reason', 'rejection_reason_continued']);
let affiliationSplitCache = null;

function normalizeAffiliationText(value) {
  return String(value ?? '').replace(/[\r\n\u2028\u2029\t]+/g, ' ');
}

function affiliationSourceText(firstValue, continuedValue = '') {
  const first = normalizeAffiliationText(firstValue);
  const continued = normalizeAffiliationText(continuedValue);
  return [first, continued].filter(Boolean).join(' ');
}

function splitAffiliationText(input, continuedInput, value, sizePt) {
  const text = normalizeAffiliationText(value);
  if (!input || measurableFieldWidth(input) <= 0 || (continuedInput && measurableFieldWidth(continuedInput) <= 0)) return null;
  const findFittingPrefix = (parts, targetInput) => {
    let low = 0;
    let high = parts.length;
    while (low < high) {
      const mid = Math.ceil((low + high) / 2);
      if (textFitsAtSize(targetInput, parts.slice(0, mid).join(''), sizePt)) low = mid;
      else high = mid - 1;
    }
    return low;
  };
  const makeSplit = (parts, splitIndex) => {
    const candidate = {
      source: text,
      first: parts.slice(0, splitIndex).join(''),
      rest: parts.slice(splitIndex).join('').trimStart(),
      sizePt
    };
    const restTarget = continuedInput || input;
    candidate.overflow = fieldOverflowAtSize(input, candidate.first, sizePt)
      + fieldOverflowAtSize(restTarget, candidate.rest, sizePt);
    return candidate;
  };

  let wordCandidate = null;
  if (typeof Intl.Segmenter === 'function') {
    const wordParts = Array.from(new Intl.Segmenter('th', {granularity: 'word'}).segment(text), part => part.segment);
    const wordSplitIndex = findFittingPrefix(wordParts, input);
    if (wordSplitIndex > 0 || text.length === 0) {
      wordCandidate = makeSplit(wordParts, wordSplitIndex);
      if (wordCandidate.overflow <= 0.25) {
        affiliationSplitCache = wordCandidate;
        return wordCandidate;
      }
    }
  }

  const graphemeParts = typeof Intl.Segmenter === 'function'
    ? Array.from(new Intl.Segmenter('th', {granularity: 'grapheme'}).segment(text), part => part.segment)
    : Array.from(text);
  const graphemeCandidate = makeSplit(graphemeParts, findFittingPrefix(graphemeParts, input));
  const split = wordCandidate && wordCandidate.overflow < graphemeCandidate.overflow
    ? wordCandidate
    : graphemeCandidate;
  affiliationSplitCache = split;
  return split;
}
function affiliationLayoutAtSize(input, continuedInput, source, sizePt) {
  const split = splitAffiliationText(input, continuedInput, source, sizePt);
  if (!split) return null;
  return {...split, fits: split.overflow <= 0.25};
}
function fitAffiliationLayout(input, continuedInput, source) {
  const fit = findBestFontSize(sizePt => affiliationLayoutAtSize(input, continuedInput, source, sizePt));
  return fit ? {...fit.result, sizePt: fit.sizePt, fits: fit.fits} : null;
}
function clearReplacementOverflowLimit(input) {
  const timer = replacementOverflowResetTimer.get(input);
  if (timer) window.clearTimeout(timer);
  replacementOverflowResetTimer.delete(input);
  replacementOverflowLimit.delete(input);
}

function refreshReplacementOverflowLimit(input) {
  if (!replacementOverflowLimit.has(input)) return;
  const timer = replacementOverflowResetTimer.get(input);
  if (timer) window.clearTimeout(timer);
  replacementOverflowResetTimer.set(input, window.setTimeout(() => {
    replacementOverflowResetTimer.delete(input);
    replacementOverflowLimit.delete(input);
  }, 2500));
}

function fitTextField(input) {
  if (!input) return false;
  if (wrappingFieldIds.has(input.id)) {
    input.style.fontSize = '15pt';
    if (input.nextElementSibling?.classList.contains('print-value')) input.nextElementSibling.style.fontSize = '15pt';
    return false;
  }
  // All A4 fields use the same measured 15–10 pt shrink range.
  const fit = findBestFontSize(sizePt => ({fits: textFitsAtSize(input, input.value, sizePt)}));
  const sizePt = fit?.sizePt ?? 10;
  input.style.fontSize = sizePt + 'pt';
  const printValue = input.nextElementSibling;
  if (printValue?.classList.contains('print-value')) {
    printValue.textContent = input.value;
    printValue.style.fontSize = sizePt + 'pt';
  }
  return !fit?.fits;
}
function rememberAcceptedFieldState(input) {
  lastAcceptedFieldState.set(input, {
    value: input.value,
    start: input.selectionStart ?? input.value.length,
    end: input.selectionEnd ?? input.value.length,
    direction: input.selectionDirection ?? 'none'
  });
}

function restoreAcceptedFieldState(input) {
  const previous = lastAcceptedFieldState.get(input);
  if (!previous) return;
  input.value = previous.value;
  const start = Math.min(previous.start, input.value.length);
  const end = Math.min(previous.end, input.value.length);
  input.setSelectionRange(start, end, previous.direction);
  fitTextField(input);
}

function showFieldLimitNotice() {
  if (!warning) return;
  warning.textContent = fieldLimitNoticeText;
  warning.hidden = false;
  window.clearTimeout(fieldLimitNoticeTimer);
  fieldLimitNoticeTimer = window.setTimeout(() => {
    warning.textContent = printWarningText;
    syncPrintValues();
  }, 2600);
}

function proposedFieldValue(input, insertedText) {
  const start = input.selectionStart ?? input.value.length;
  const end = input.selectionEnd ?? start;
  const insertion = normalizeFieldInsertion(insertedText);
  return input.value.slice(0, start) + insertion + input.value.slice(end);
}

function normalizeFieldInsertion(value) {
  return String(value).replace(/[\r\n\u2028\u2029\t]+/g, ' ');
}

function blockAffiliationInputIfWouldOverflow(event, input, insertedText) {
  const firstInput = document.getElementById('requester_affiliation');
  const continuedInput = document.getElementById('requester_affiliation_continued');
  if (!firstInput || input !== firstInput) return false;
  const currentSource = affiliationSourceText(firstInput.value, continuedInput?.value);
  const candidateValue = proposedFieldValue(input, insertedText);
  const candidateSource = affiliationSourceText(candidateValue, continuedInput?.value);
  const currentLayout = affiliationLayoutAtSize(firstInput, continuedInput, currentSource, 10);
  const candidateLayout = affiliationLayoutAtSize(firstInput, continuedInput, candidateSource, 10);
  if (!candidateLayout || candidateLayout.fits) return false;
  if (currentLayout && !currentLayout.fits && candidateLayout.overflow <= currentLayout.overflow + 0.25) return false;
  if (event.cancelable) event.preventDefault();
  syncPrintValues();
  return true;
}

function rejectionReasonLayoutAtSize(input, continuedInput, source, sizePt) {
  const previousSplit = affiliationSplitCache;
  try {
    return affiliationLayoutAtSize(input, continuedInput, source, sizePt);
  } finally {
    affiliationSplitCache = previousSplit;
  }
}
function fitRejectionReasonLayout(input, continuedInput, source) {
  const fit = findBestFontSize(sizePt => rejectionReasonLayoutAtSize(input, continuedInput, source, sizePt));
  return fit ? {...fit.result, sizePt: fit.sizePt, fits: fit.fits} : null;
}
function serializeRejectionReasonPayload(payload) {
  const firstInput = document.getElementById('rejection_reason');
  const continuedInput = document.getElementById('rejection_reason_continued');
  if (!firstInput || !continuedInput) return false;
  const source = affiliationSourceText(firstInput.value, continuedInput.value);
  const layout = fitRejectionReasonLayout(firstInput, continuedInput, source);
  if (!layout || !layout.fits) return false;
  payload.set('rejection_reason', layout.first);
  payload.set('rejection_reason_continued', layout.rest);
  return true;
}
function blockRejectionReasonInputIfWouldOverflow(event, input, insertedText) {
  const firstInput = document.getElementById('rejection_reason');
  const continuedInput = document.getElementById('rejection_reason_continued');
  if (!firstInput || input !== firstInput) return false;
  const currentSource = affiliationSourceText(firstInput.value, continuedInput?.value);
  const candidateValue = proposedFieldValue(input, insertedText);
  const candidateSource = affiliationSourceText(candidateValue, continuedInput?.value);
  const currentLayout = rejectionReasonLayoutAtSize(firstInput, continuedInput, currentSource, 10);
  const candidateLayout = rejectionReasonLayoutAtSize(firstInput, continuedInput, candidateSource, 10);
  if (!candidateLayout || candidateLayout.fits) return false;
  if (currentLayout && !currentLayout.fits && candidateLayout.overflow <= currentLayout.overflow + 0.25) return false;
  if (event.cancelable) event.preventDefault();
  syncPrintValues();
  showFieldLimitNotice();
  return true;
}
function blockIfFieldWouldOverflow(event, input, insertedText) {
  if (input.id === 'rejection_reason') return blockRejectionReasonInputIfWouldOverflow(event, input, insertedText);
  if (input.id === 'requester_affiliation') return blockAffiliationInputIfWouldOverflow(event, input, insertedText);
  if (wrappingFieldIds.has(input.id)) return false;
  const selectionStart = input.selectionStart ?? input.value.length;
  const selectionEnd = input.selectionEnd ?? selectionStart;
  const currentOverflow = fieldOverflowAtSize(input, input.value, 10);
  if (selectionEnd > selectionStart) {
    clearReplacementOverflowLimit(input);
    replacementOverflowLimit.set(input, currentOverflow);
  }

  const candidate = proposedFieldValue(input, insertedText);
  if (textFitsAtSize(input, candidate, 10)) return false;

  const candidateOverflow = fieldOverflowAtSize(input, candidate, 10);
  const replacementIsShorter = fieldTextLength(candidate) < fieldTextLength(input.value);
  const allowedOverflow = replacementOverflowLimit.get(input) ?? currentOverflow;
  // Keep the original overrun budget while a selected value is replaced in
  // successive keystrokes. This lets a shorter replacement remain overfull
  // without allowing the edit to make the original overrun worse.
  if (replacementIsShorter || candidateOverflow <= allowedOverflow + 0.25) return false;

  if (event.cancelable) event.preventDefault();
  fitTextField(input);
  syncPrintValues();
  showFieldLimitNotice();
  return true;
}
function handleFieldBeforeInput(event) {
  const input = event.target;
  if (!a4TextFields.has(input) || input.readOnly || input.disabled) return;
  if (event.inputType === 'insertLineBreak' || event.inputType === 'insertParagraph') {
    if (event.cancelable) event.preventDefault();
    return;
  }
  if (!event.inputType?.startsWith('insert')) return;
  if (event.isComposing || event.inputType === 'insertCompositionText') {
    const selectionStart = input.selectionStart ?? input.value.length;
    const selectionEnd = input.selectionEnd ?? selectionStart;
    if (selectionEnd > selectionStart) {
      clearReplacementOverflowLimit(input);
      replacementOverflowLimit.set(input, fieldOverflowAtSize(input, input.value, 10));
    }
    return;
  }
  const insertedText = event.data ?? event.dataTransfer?.getData('text/plain');
  if (typeof insertedText === 'string') blockIfFieldWouldOverflow(event, input, insertedText);
}

function handleFieldPaste(event) {
  const input = event.target;
  if (!a4TextFields.has(input) || input.readOnly || input.disabled || !event.clipboardData) return;
  const insertedText = event.clipboardData.getData('text/plain');
  if (typeof insertedText !== 'string') return;
  event.preventDefault();
  const blocked = blockIfFieldWouldOverflow(event, input, insertedText);
  if (blocked) return;
  const start = input.selectionStart ?? input.value.length;
  const end = input.selectionEnd ?? start;
  input.setRangeText(normalizeFieldInsertion(insertedText), start, end, 'end');
  input.dispatchEvent(new InputEvent('input', {bubbles: true, inputType: 'insertFromPaste', data: insertedText}));
}

function handleFieldInput(event) {
  const input = event.target;
  if (!a4TextFields.has(input)) return;
  if (input.id === 'requester_affiliation') {
    const continuedInput = document.getElementById('requester_affiliation_continued');
    if (event.isComposing) {
      refreshReplacementOverflowLimit(input);
      syncPrintValues();
      return;
    }
    const previous = lastAcceptedFieldState.get(input);
    const previousValue = previous?.value ?? '';
    const previousSource = affiliationSourceText(previousValue, continuedInput?.value);
    const currentSource = affiliationSourceText(input.value, continuedInput?.value);
    const previousLayout = affiliationLayoutAtSize(input, continuedInput, previousSource, 10);
    const currentLayout = affiliationLayoutAtSize(input, continuedInput, currentSource, 10);
    const isDeletion = event.inputType?.startsWith('delete') === true;
    const isShorterReplacement = fieldTextLength(input.value) < fieldTextLength(previousValue);
    const isProgrammaticValue = event.isTrusted === false;
    if (currentLayout && !currentLayout.fits && !isDeletion && !isShorterReplacement && !isProgrammaticValue
      && (!previousLayout || previousLayout.fits || currentLayout.overflow > previousLayout.overflow + 0.25)) {
      restoreAcceptedFieldState(input);
      syncPrintValues();
      return;
    }
    rememberAcceptedFieldState(input);
    refreshReplacementOverflowLimit(input);
    syncPrintValues();
    return;
  }

  if (input.id === 'rejection_reason') {
    const continuedInput = document.getElementById('rejection_reason_continued');
    if (event.isComposing) {
      refreshReplacementOverflowLimit(input);
      syncPrintValues();
      return;
    }
    const previous = lastAcceptedFieldState.get(input);
    const previousValue = previous?.value ?? '';
    const previousSource = affiliationSourceText(previousValue, continuedInput?.value);
    const currentSource = affiliationSourceText(input.value, continuedInput?.value);
    const previousLayout = rejectionReasonLayoutAtSize(input, continuedInput, previousSource, 10);
    const currentLayout = rejectionReasonLayoutAtSize(input, continuedInput, currentSource, 10);
    const isDeletion = event.inputType?.startsWith('delete') === true;
    const isShorterReplacement = fieldTextLength(input.value) < fieldTextLength(previousValue);
    const isProgrammaticValue = event.isTrusted === false;
    if (currentLayout && !currentLayout.fits && !isDeletion && !isShorterReplacement && !isProgrammaticValue
      && (!previousLayout || previousLayout.fits || currentLayout.overflow > previousLayout.overflow + 0.25)) {
      restoreAcceptedFieldState(input);
      syncPrintValues();
      showFieldLimitNotice();
      return;
    }
    rememberAcceptedFieldState(input);
    refreshReplacementOverflowLimit(input);
    syncPrintValues();
    return;
  }
  const overflowsAtMinimum = fitTextField(input);
  if (event.isComposing) {
    refreshReplacementOverflowLimit(input);
    return;
  }
  const previous = lastAcceptedFieldState.get(input);
  const previousValue = previous?.value ?? '';
  const previousOverflow = fieldOverflowAtSize(input, previousValue, 10);
  const currentOverflow = fieldOverflowAtSize(input, input.value, 10);
  const isDeletion = event.inputType?.startsWith('delete') === true;
  const isShorterReplacement = fieldTextLength(input.value) < fieldTextLength(previousValue);
  if (isDeletion || event.isTrusted === false) clearReplacementOverflowLimit(input);
  // Scripted values include automatic map/location fills. Keep the full source
  // text, then expose the existing overflow warning so the user can correct it.
  const isProgrammaticValue = event.isTrusted === false;
  const allowedOverflow = replacementOverflowLimit.get(input) ?? previousOverflow;
  const doesNotWorsenOverflow = currentOverflow <= allowedOverflow + 0.25;
  if (overflowsAtMinimum && !isDeletion && !isShorterReplacement && !isProgrammaticValue && !doesNotWorsenOverflow) {
    restoreAcceptedFieldState(input);
    showFieldLimitNotice();
    syncPrintValues();
    return;
  }
  rememberAcceptedFieldState(input);
  refreshReplacementOverflowLimit(input);
  syncPrintValues();
}
a4TextFields.forEach(input => {
  rememberAcceptedFieldState(input);
  input.addEventListener('beforeinput', handleFieldBeforeInput);
  input.addEventListener('paste', handleFieldPaste);
  input.addEventListener('input', handleFieldInput);
  input.addEventListener('blur', () => clearReplacementOverflowLimit(input));
  input.addEventListener('pointerdown', () => clearReplacementOverflowLimit(input));
  input.addEventListener('keydown', event => {
    if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End', 'Tab', 'Escape'].includes(event.key)) {
      clearReplacementOverflowLimit(input);
    }
  });
  input.addEventListener('compositionend', () => requestAnimationFrame(() => handleFieldInput({target: input, isComposing: false})));
});

function syncApprovalReason() {
  if (sampleReadOnly || !rejectionReason) return;
  const outcome = decisionRadios.find(input => input.checked)?.value || '';
  const rejected = outcome === 'rejected';
  rejectionReason.disabled = !rejected || rejectionReason.readOnly;
  rejectionReason.required = rejected;
  rejectionReason.setAttribute('aria-required', String(rejected));
  if (!rejected) rejectionReason.setCustomValidity('');
  if (outcome === 'approved') {
    const continuedInput = document.getElementById('rejection_reason_continued');
    const changed = rejectionReason.value !== '' || (continuedInput && continuedInput.value !== '');
    rejectionReason.value = '';
    if (continuedInput) continuedInput.value = '';
    if (changed) syncPrintValues();
  }
}function syncPrintValues() {
  let hasOverflow = false;
  let affiliationOverflow = false;
  rejectionReasonOverflow = false;
  const printMode = window.matchMedia?.('print').matches === true;
  if (!fontMeasurementReady && !printMode) {
    paper.querySelectorAll('.field input, .field textarea').forEach((input) => {
      const printValue = input.nextElementSibling;
      printValue.textContent = input.value;
      printValue.style.fontSize = input.style.fontSize || '15pt';
    });
    warning.hidden = true;
    return false;
  }
  paper.querySelectorAll('.field input, .field textarea').forEach((input) => {
    const textOverflowsWidth = printMode ? input.classList.contains('overflowing') : fitTextField(input);
    const printValue = input.nextElementSibling;
    printValue.textContent = input.value;
    printValue.style.fontSize = input.style.fontSize || '15pt';
    const overflowing = wrappingFieldIds.has(input.id) ? false : printMode
      ? input.classList.contains('overflowing')
      // Every editable A4 field is a single visual line (the destination textarea
      // explicitly uses wrap="off"). scrollHeight includes the font line box and
      // padding even when the glyphs fit, so it is not evidence of text overflow.
      : textOverflowsWidth || input.scrollWidth > input.clientWidth + 2;
    input.classList.toggle('overflowing', overflowing);
    hasOverflow ||= overflowing;
  });
  const affiliationFirst = document.getElementById('requester_affiliation');
  const affiliationRest = document.getElementById('requester_affiliation_continued');
  if (affiliationFirst?.nextElementSibling && affiliationRest?.nextElementSibling) {
    const source = affiliationSourceText(affiliationFirst.value, affiliationRest.value);
    const layout = fitAffiliationLayout(affiliationFirst, affiliationRest, source);
    if (layout) {
      const sharedSize = layout.sizePt + 'pt';
      affiliationFirst.style.fontSize = sharedSize;
      affiliationRest.style.fontSize = sharedSize;
      affiliationFirst.nextElementSibling.textContent = layout.first;
      affiliationRest.nextElementSibling.textContent = layout.rest;
      affiliationFirst.nextElementSibling.style.fontSize = sharedSize;
      affiliationRest.nextElementSibling.style.fontSize = sharedSize;
      // Keep any legacy over-limit value out of neighboring A4 content and block print below.
      affiliationFirst.classList.remove('overflowing');
      affiliationRest.classList.remove('overflowing');
      affiliationOverflow = !layout.fits;
    } else {
      const cached = affiliationSplitCache?.source === source ? affiliationSplitCache : null;
      affiliationFirst.nextElementSibling.textContent = cached?.first ?? affiliationFirst.value;
      affiliationRest.nextElementSibling.textContent = [cached?.rest, affiliationRest.value].filter(Boolean).join(' ');
      const fallbackSize = (cached?.sizePt ?? 15) + 'pt';
      affiliationFirst.style.fontSize = fallbackSize;
      affiliationRest.style.fontSize = fallbackSize;
      affiliationFirst.nextElementSibling.style.fontSize = fallbackSize;
      affiliationRest.nextElementSibling.style.fontSize = fallbackSize;
    }
  }
  const rejectionFirst = document.getElementById('rejection_reason');
  const rejectionRest = document.getElementById('rejection_reason_continued');
  if (rejectionFirst?.nextElementSibling && rejectionRest?.nextElementSibling) {
    const source = affiliationSourceText(rejectionFirst.value, rejectionRest.value);
    const layout = fitRejectionReasonLayout(rejectionFirst, rejectionRest, source);
    if (layout) {
      const sharedSize = layout.sizePt + 'pt';
      rejectionFirst.style.fontSize = sharedSize;
      rejectionRest.style.fontSize = sharedSize;
      rejectionFirst.nextElementSibling.textContent = layout.first;
      rejectionRest.nextElementSibling.textContent = layout.rest;
      rejectionFirst.nextElementSibling.style.fontSize = sharedSize;
      rejectionRest.nextElementSibling.style.fontSize = sharedSize;
      rejectionFirst.classList.remove('overflowing');
      rejectionRest.classList.remove('overflowing');
      rejectionReasonOverflow = !layout.fits;
    } else {
      rejectionFirst.nextElementSibling.textContent = rejectionFirst.value;
      rejectionRest.nextElementSibling.textContent = rejectionRest.value;
      rejectionFirst.style.fontSize = '15pt';
      rejectionRest.style.fontSize = '15pt';
      rejectionFirst.nextElementSibling.style.fontSize = '15pt';
      rejectionRest.nextElementSibling.style.fontSize = '15pt';
    }
  }
  const destinationInput = paper.querySelector('[data-document-destination]');
  if (destinationInput && destinationInput.value.trim()) {
    const paperStyle = getComputedStyle(paper);
    const pageBottom = paper.getBoundingClientRect().top + parseFloat(paperStyle.minHeight || '1122.5') - parseFloat(paperStyle.paddingBottom || '0');
    hasOverflow ||= destinationInput.getBoundingClientRect().bottom > pageBottom + 1;
  }
  const warningMessages = [];
  if (hasOverflow) warningMessages.push(printWarningText);
  warning.textContent = warningMessages.join(' ');
  warning.hidden = warningMessages.length === 0;
  return affiliationOverflow || rejectionReasonOverflow;
}
paper.addEventListener('input', event => {
  if (!a4TextFields.has(event.target)) syncPrintValues();
});
decisionRadios.forEach(input => input.addEventListener('change', syncApprovalReason));
rejectionReason?.addEventListener('input', () => {
  if (rejectionReason.value.trim()) rejectionReason.setCustomValidity('');
  else if (rejectionReason.required) rejectionReason.setCustomValidity('กรุณากรอกเหตุผลเมื่อเลือกไม่อนุญาต');
});
window.addEventListener('beforeprint', syncPrintValues);
document.getElementById('print-document').addEventListener('click', async () => {
  syncApprovalReason();
  if (rejectionReason?.required && !rejectionReason.value.trim()) {
    rejectionReason.setCustomValidity('กรุณากรอกเหตุผลเมื่อเลือกไม่อนุญาต');
    rejectionReason.reportValidity();
    return;
  }
  if (document.fonts?.ready) await document.fonts.ready;
  await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  fontMeasurementReady = true;
  if (syncPrintValues()) {
    const isReasonOverflow = rejectionReasonOverflow;
    const message = isReasonOverflow
      ? 'เหตุผลไม่สามารถจัดรถให้ได้เกินพื้นที่สองบรรทัดแม้ลดถึง 10 pt จึงยังพิมพ์หรือส่งออก PDF ไม่ได้ กรุณาลดข้อความให้พอดี'
      : 'ข้อความสังกัดเกินพื้นที่สองบรรทัดแม้ลดถึง 10 pt จึงยังพิมพ์หรือส่งออก PDF ไม่ได้ กรุณาลดข้อความให้พอดี';
    const title = isReasonOverflow ? 'เหตุผลยาวเกินพื้นที่' : 'ข้อความสังกัดยาวเกินพื้นที่';
    if (window.Swal?.fire) await window.Swal.fire({icon: 'warning', title, text: message});
    else window.alert(message);
    (isReasonOverflow ? rejectionReason : document.getElementById('requester_affiliation'))?.focus();
    return;
  }
  window.print();
});
syncApprovalReason();
if (document.fonts?.ready) {
  document.fonts.ready.then(() => {
    fontMeasurementReady = true;
    requestAnimationFrame(() => requestAnimationFrame(syncPrintValues));
  });
} else {
  fontMeasurementReady = true;
  requestAnimationFrame(() => requestAnimationFrame(syncPrintValues));
}

const submitForm = document.getElementById('booking-submit-form');
const submitButton = document.getElementById('submit-booking-request');
if (submitForm && submitButton) {
  // Blank fields are valid for intake; server validates all supplied values.
  const validationSummary = submitForm.querySelector('[data-booking-validation-summary]');
  const requiredFields = [
    { key: 'requester_name', label: 'ชื่อผู้ขอใช้รถ', message: 'กรอกชื่อผู้ขอใช้รถ' },
    { key: 'requester_phone', label: 'เบอร์โทรศัพท์ผู้ขอ', message: 'กรอกเบอร์โทรศัพท์ที่เจ้าหน้าที่ติดต่อได้' },
    { key: 'purpose', label: 'วัตถุประสงค์', message: 'ระบุเหตุผลหรือวัตถุประสงค์การเดินทาง' },
    { key: 'destination', label: 'สถานที่เดินทาง', message: 'ระบุสถานที่หรือปลายทาง' },
    { key: 'passenger_count', label: 'จำนวนผู้เดินทาง', message: 'ระบุจำนวนผู้เดินทางอย่างน้อย 1 คน' },
    { key: 'travel_type', label: 'ประเภทการเดินทาง', message: 'เลือกภายในจังหวัดหรือต่างจังหวัด' },
    { key: 'expense_source', label: 'แหล่งค่าใช้จ่าย', message: 'เลือกแหล่งค่าใช้จ่าย' }
  ];
  let validationAttempted = false;
  const submissionAvailable = submitForm.dataset.submissionEnabled === 'true' && !submitButton.disabled;
  const readyMessage = submitForm.querySelector('[data-booking-ready]');
  const dateFieldLabels = {
    departure_date: 'วันที่ออกเดินทาง', departure_time: 'เวลาออกเดินทาง',
    return_date: 'วันที่กลับ', return_time: 'เวลากลับ'
  };
  const thaiMonths = new Map([
    ['มกราคม', 1], ['กุมภาพันธ์', 2], ['มีนาคม', 3], ['เมษายน', 4], ['พฤษภาคม', 5], ['มิถุนายน', 6],
    ['กรกฎาคม', 7], ['สิงหาคม', 8], ['กันยายน', 9], ['ตุลาคม', 10], ['พฤศจิกายน', 11], ['ธันวาคม', 12]
  ]);
  function parseA4Date(value) {
    const input = String(value || '').trim();
    let year, month, day;
    let match = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(input);
    if (match) [, year, month, day] = match;
    if (!match) {
      match = /^(\d{1,2})\s+([^\s]+)\s+(\d{4})$/u.exec(input);
      if (match) {
        day = match[1]; month = thaiMonths.get(match[2]); year = match[3];
        if (!month) return null;
      }
    }
    if (!match) {
      match = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(input);
      if (match) [, day, month, year] = match;
    }
    if (!match) return null;
    year = Number(year); month = Number(month); day = Number(day);
    if (year > 2400) year -= 543;
    const parsed = new Date(Date.UTC(year, month - 1, day));
    if (parsed.getUTCFullYear() !== year || parsed.getUTCMonth() !== month - 1 || parsed.getUTCDate() !== day) return null;
    return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
  }
  function bangkokNowKey() {
    const parts = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Bangkok', year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
    }).formatToParts(new Date());
    const value = Object.fromEntries(parts.filter(part => part.type !== 'literal').map(part => [part.type, part.value]));
    return `${value.year}-${value.month}-${value.day}T${value.hour}:${value.minute}`;
  }
  function fieldElements(name) {
    if (name === 'travel_type') return [...submitForm.querySelectorAll('[name="travel_type"]')];
    if (name === 'expense_source') return [...submitForm.querySelectorAll('[name="expense_source"]')];
    const field = submitForm.elements.namedItem(name);
    return field instanceof HTMLElement ? [field] : [];
  }
  function setFieldInvalid(name, invalid) {
    const elements = fieldElements(name);
    elements.forEach((element) => {
      element.classList.toggle('booking-field-invalid', invalid);
      if (invalid) element.setAttribute('aria-invalid', 'true');
      else element.removeAttribute('aria-invalid');
    });
    const group = name === 'travel_type' ? submitForm.querySelector('.travel-options')
      : name === 'expense_source' ? submitForm.querySelector('fieldset.expenses') : null;
    group?.classList.toggle('booking-group-invalid', invalid);
    if (group) {
      if (invalid) group.setAttribute('aria-invalid', 'true');
      else group.removeAttribute('aria-invalid');
    }
  }
  function validateRequiredFields() {
    const missing = [];
    for (const field of requiredFields) {
      const controls = fieldElements(field.key);
      const value = field.key === 'travel_type' || field.key === 'expense_source'
        ? controls.some(control => control instanceof HTMLInputElement && control.checked)
        : controls.some(control => 'value' in control && String(control.value).trim() !== '');
      setFieldInvalid(field.key, !value);
      if (!value) missing.push(field);
    }
    const windowFields = ['departure_date', 'departure_time', 'return_date', 'return_time'];
    const missingWindowFields = windowFields.filter(name => {
      const field = submitForm.elements.namedItem(name);
      return !(field instanceof HTMLInputElement) || field.value.trim() === '';
    });
    missingWindowFields.forEach(name => setFieldInvalid(name, true));
    windowFields.filter(name => !missingWindowFields.includes(name)).forEach(name => setFieldInvalid(name, false));
    const vehicle = submitForm.elements.namedItem('vehicle_id');
    const hasVehicle = vehicle instanceof HTMLInputElement && /^\d+$/.test(vehicle.value) && Number(vehicle.value) > 0;
    let scheduleMissing = !hasVehicle || missingWindowFields.length > 0;
    const dateIssueMessages = {};
    if (missingWindowFields.length === 0) {
      const startDate = submitForm.elements.namedItem('departure_date');
      const startTime = submitForm.elements.namedItem('departure_time');
      const endDate = submitForm.elements.namedItem('return_date');
      const endTime = submitForm.elements.namedItem('return_time');
      const startDay = startDate instanceof HTMLInputElement ? parseA4Date(startDate.value) : null;
      const endDay = endDate instanceof HTMLInputElement ? parseA4Date(endDate.value) : null;
      const validTime = value => /^(?:[01]\d|2[0-3]):[0-5]\d$/.test(value || '');
      const addDateIssue = (name, message) => {
        if (!missingWindowFields.includes(name)) missingWindowFields.push(name);
        dateIssueMessages[name] = message;
        setFieldInvalid(name, true);
        scheduleMissing = true;
      };
      if (!startDay) addDateIssue('departure_date', 'รูปแบบวันที่ไม่ถูกต้อง');
      if (!(startTime instanceof HTMLInputElement) || !validTime(startTime.value)) addDateIssue('departure_time', 'กรุณากรอกเวลาแบบ ชั่วโมง:นาที');
      if (!endDay) addDateIssue('return_date', 'รูปแบบวันที่ไม่ถูกต้อง');
      if (!(endTime instanceof HTMLInputElement) || !validTime(endTime.value)) addDateIssue('return_time', 'กรุณากรอกเวลาแบบ ชั่วโมง:นาที');
      if (startDay && endDay && startTime instanceof HTMLInputElement && endTime instanceof HTMLInputElement
        && validTime(startTime.value) && validTime(endTime.value)) {
        const startKey = `${startDay}T${startTime.value}`;
        const endKey = `${endDay}T${endTime.value}`;
        if (startKey <= bangkokNowKey()) {
          addDateIssue('departure_date', 'วันและเวลาออกเดินทางต้องอยู่ในอนาคต');
          setFieldInvalid('departure_time', true);
        }
        if (endKey <= startKey) {
          addDateIssue('return_date', 'วันและเวลากลับต้องอยู่หลังเวลาออกเดินทาง');
          setFieldInvalid('return_time', true);
        }
      }
    }
    if (validationSummary instanceof HTMLElement) {
      validationSummary.replaceChildren();
      if (missing.length || scheduleMissing) {
        const title = document.createElement('strong');
        title.textContent = 'ข้อมูลที่ยังไม่ครบ';
        validationSummary.append(title);
        const list = document.createElement('ul');
        for (const item of missing) {
          const row = document.createElement('li');
          const link = document.createElement('a');
          link.href = '#';
          link.dataset.bookingFocus = item.key;
          link.textContent = item.label + ': ' + item.message;
          row.append(link);
          list.append(row);
        }
        if (scheduleMissing) {
          if (!hasVehicle) {
            const row = document.createElement('li');
            const link = document.createElement('a');
            link.href = appUrl('/bookings/calendar');
            link.textContent = 'เลือกรถและวันเวลาเดินทางจากหน้าปฏิทิน';
            row.append(link);
            list.append(row);
          }
          const windowLabels = {
            departure_date: 'วันที่ออกเดินทาง', departure_time: 'เวลาออกเดินทาง',
            return_date: 'วันที่กลับ', return_time: 'เวลากลับ'
          };
          for (const name of missingWindowFields) {
            const row = document.createElement('li');
            const link = document.createElement('a');
            link.href = '#';
            link.dataset.bookingFocus = name;
            link.textContent = windowLabels[name] + (dateIssueMessages[name] ? ': ' + dateIssueMessages[name] : ': กรุณากรอกข้อมูล');
            row.append(link);
            list.append(row);
          }
        }
        validationSummary.append(list);
        const note = document.createElement('p');
        note.textContent = 'กรอกช่องที่แสดงสีแดงให้ครบและแก้วันเวลาให้ถูกต้องก่อนส่งคำร้อง';
        validationSummary.append(note);
        validationSummary.hidden = false;
      } else {
        validationSummary.hidden = true;
      }
    }
    return missing.length === 0 && !scheduleMissing;
  }
  validationSummary?.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('[data-booking-focus]') : null;
    if (!(link instanceof HTMLAnchorElement)) return;
    event.preventDefault();
    if (link.dataset.bookingFocus === 'vehicle_id') {
      window.location.assign(appUrl('/bookings/calendar'));
      return;
    }
    fieldElements(link.dataset.bookingFocus || '')[0]?.focus();
  });
  function showServerFieldErrors(result) {
    const errors = result && typeof result.field_errors === 'object' && result.field_errors !== null
      ? Object.entries(result.field_errors) : [];
    if (!errors.length || !(validationSummary instanceof HTMLElement)) return false;
    validationSummary.replaceChildren();
    const title = document.createElement('strong');
    title.textContent = 'ตรวจพบข้อมูลที่ต้องแก้';
    validationSummary.append(title);
    const list = document.createElement('ul');
    for (const [name, message] of errors) {
      setFieldInvalid(name, true);
      const row = document.createElement('li');
      const link = document.createElement('a');
      link.href = '#';
      link.dataset.bookingFocus = name;
      const field = fieldElements(name)[0];
      const label = field?.getAttribute('aria-label') || dateFieldLabels[name] || name;
      link.textContent = `${label}: ${String(message)}`;
      row.append(link);
      list.append(row);
    }
    validationSummary.append(list);
    validationSummary.hidden = false;
    validationSummary.focus();
    return true;
  }
  submitForm.addEventListener('input', () => {
    if (validationAttempted && submissionAvailable && submitForm.dataset.submissionEnabled === 'true') {
      const complete = validateRequiredFields();
      submitButton.disabled = !complete;
      if (readyMessage) readyMessage.hidden = !complete;
    }
  });
  submitForm.addEventListener('change', () => {
    if (validationAttempted && submissionAvailable && submitForm.dataset.submissionEnabled === 'true') {
      const complete = validateRequiredFields();
      submitButton.disabled = !complete;
      if (readyMessage) readyMessage.hidden = !complete;
    }
  });
  submitForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (submitButton.disabled || submitForm.dataset.submissionEnabled !== 'true') return;
    validationAttempted = true;
    const complete = validateRequiredFields();
    if (!complete) {
      submitButton.disabled = submissionAvailable;
      if (readyMessage) readyMessage.hidden = true;
      validationSummary?.focus();
      return;
    }
    if (readyMessage) readyMessage.hidden = false;
    if (!submitForm.reportValidity()) return;
    if (typeof window.Swal === 'undefined') {
      window.alert('ไม่สามารถเปิดหน้าต่างยืนยันได้ กรุณาโหลดหน้าใหม่');
      return;
    }
    const confirmation = await window.Swal.fire({
      icon: 'question',
      title: 'ยืนยันส่งคำร้อง?',
      text: complete ? 'ส่งข้อมูลตามที่กรอกให้เจ้าหน้าที่ตรวจสอบ' : 'มีช่องบังคับที่ยังไม่ครบ คุณยังส่งคำร้องได้ แต่คำร้องจะถูกระบุว่าข้อมูลไม่ครบและยังไม่กันช่วงเวลารถ',
      showCancelButton: true,
      confirmButtonText: 'ส่งคำร้อง',
      cancelButtonText: 'กลับไปตรวจข้อมูล',
      confirmButtonColor: '#4c1d95'
    });
    if (!confirmation.isConfirmed || submitButton.disabled || submitForm.dataset.submissionEnabled !== 'true') return;
    submitButton.disabled = true;
    if (readyMessage) readyMessage.hidden = true;
    submitButton.setAttribute('aria-busy', 'true');
    try {
      const body = new FormData(submitForm);
      try {
        if (submitForm.dataset.submissionEmailEnabled === 'true' && typeof html2pdf === 'function' && typeof syncPrintValues === 'function') {
          await document.fonts.ready;
          syncPrintValues();
          const paper = document.getElementById('document')?.cloneNode(true);
          if (paper) {
            paper.classList.add('pdf-copy');
            const pdf = await html2pdf().set({margin:0,jsPDF:{unit:'mm',format:'a4'},html2canvas:{scale:1.5,windowWidth:1100}}).from(paper).outputPdf('blob');
            if (pdf instanceof Blob && pdf.size > 4 && pdf.size <= 8388608) body.append('notification_pdf',pdf,'booking-request.pdf');
          }
        }
      } catch (_) { /* PDF notification is best-effort; it must not block a saved booking. */ }
      const response = await fetch(submitForm.action, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      });
      const result = await response.json();
      if (!response.ok) {
        if (result.error === 'SUBMISSION_GATE_CLOSED') {
          submitForm.dataset.submissionEnabled = 'false';
          submitButton.disabled = true;
        } else {
          submitButton.disabled = false;
          if (readyMessage) readyMessage.hidden = true;
          showServerFieldErrors(result);
        }
        await window.Swal.fire({ icon: 'error', title: 'ยังส่งคำร้องไม่ได้', text: result.message || 'กรุณาตรวจข้อมูลและลองใหม่' });
        return;
      }
      if (result.status !== 'submitted' || typeof result.request_number !== 'string' || !result.request_number) {
        throw new Error('Booking confirmation missing');
      }
      submitForm.dataset.submissionEnabled = 'false';
      const acknowledgement = await window.Swal.fire({
        icon: 'success',
        title: 'ส่งคำร้องแล้ว',
        text: 'เลขคำร้อง ' + result.request_number + ' · ส่งคำร้องแล้ว' + (result.information_complete === false ? ' · ข้อมูลยังไม่ครบ' : '') + (result.schedule_reserved === false ? ' · ยังไม่ยืนยันการจอง' : ''),
        confirmButtonText: 'OK',
        allowOutsideClick: false,
        allowEscapeKey: false,
        confirmButtonColor: '#4c1d95'
      });
      if (acknowledgement.isConfirmed) window.location.assign(appUrl('/my/booking-requests'));
    } catch (_) {
      if (submitForm.dataset.submissionEnabled === 'false') return;
      submitButton.disabled = false;
      await window.Swal.fire({ icon: 'error', title: 'ระบบขัดข้องชั่วคราว', text: 'ยังไม่ได้รับการยืนยันว่าคำร้องถูกส่งแล้ว กรุณาตรวจรายการคำร้องก่อนส่งซ้ำ' });
    } finally {
      submitButton.removeAttribute('aria-busy');
    }
  });
}

let activeWorkflowAction = false;
for (const workflowForm of document.querySelectorAll('[data-workflow-action]')) {
  workflowForm.addEventListener('submit', (event) => event.preventDefault());
  const buttons = [...workflowForm.querySelectorAll('[data-workflow-button]')];
  const isForward = workflowForm.id === 'booking-forward';
  const decisionButton = isForward ? buttons[0] : null;
  const forwardEnabled = decisionButton?.dataset.forwardEnabled === 'true';
  const dmsEnabled = decisionButton?.dataset.dmsEnabled === 'true';
  const forwardNotice = isForward ? workflowForm.querySelector('[data-forward-error]') : null;
  function refreshDecisionButton() {
    if (!decisionButton) return;
    const outcome = workflowForm.querySelector('[name="approval_outcome"]:checked')?.value || '';
    decisionButton.textContent = outcome === 'approved'
      ? decisionButton.dataset.approvedLabel
      : outcome === 'rejected'
        ? decisionButton.dataset.rejectedLabel
        : 'เลือกผลการพิจารณา';
    decisionButton.disabled = !forwardEnabled || !['approved', 'rejected'].includes(outcome) || (outcome === 'approved' && !dmsEnabled);
    if (forwardNotice && outcome === 'approved' && !dmsEnabled) forwardNotice.textContent = forwardNotice.textContent || 'การส่งต่อ UP DMS ยังไม่พร้อม';
    else if (forwardNotice) forwardNotice.textContent = '';

  }
  if (decisionButton) {
    workflowForm.addEventListener('change', (event) => {
      if (event.target?.name === 'approval_outcome') refreshDecisionButton();
    });
    refreshDecisionButton();
  }
  const errorIcon = isForward ? {} : { icon: 'error' };
  const requiredFields = new Set((workflowForm.dataset.requiredFields || '').split(' '));
  const editableRequired = [...workflowForm.elements].filter(field =>
    requiredFields.has(field.name) && !field.disabled && !field.readOnly);
  let attempted = false;
  function markEmptyFields() {
    const values = new FormData(workflowForm);
    let firstEmpty;
    for (const field of editableRequired) {
      if ((values.get(field.name) || '').trim()) {
        field.removeAttribute('aria-invalid');
      } else {
        field.setAttribute('aria-invalid', 'true');
        firstEmpty ||= field;
      }
    }
    return firstEmpty;
  }
  workflowForm.addEventListener('input', () => {
    if (attempted) markEmptyFields();
  });
  for (const button of buttons) {
    button.addEventListener('click', async () => {
      if (activeWorkflowAction || button.disabled || typeof window.Swal === 'undefined') return;
      activeWorkflowAction = true;
      let saved = false;
      let postStarted = false;
      try {
        if (isForward && !button.hasAttribute("formaction")) {
          attempted = true;
          const firstEmpty = markEmptyFields();
          if (firstEmpty) {
            const notice = workflowForm.querySelector('[data-forward-error]');
            if (notice) notice.textContent = 'กรุณากรอกข้อมูลในช่องที่มีขอบสีแดงก่อนส่งต่อ';
            firstEmpty.focus();
            return;
          }
        }
        const payload = new FormData(workflowForm);
        if (workflowForm.hasAttribute('data-officer-result')) {
          const outcome = payload.get('approval_outcome');
          if (!['approved', 'rejected'].includes(outcome)) {
            await window.Swal.fire({ icon: 'warning', title: 'กรุณาเลือกผลในส่วนที่ 3' });
            return;
          }
          if (outcome === 'rejected' && !`${payload.get('rejection_reason') || ''}${payload.get('rejection_reason_continued') || ''}`.trim()) {
            await window.Swal.fire({ icon: 'warning', title: 'กรุณาระบุเหตุผลที่ไม่สามารถจัดรถให้ได้' });
            workflowForm.querySelector('[data-approval-reason]')?.focus();
            return;
          }
          if (outcome === 'rejected') {
            if (document.fonts?.ready) await document.fonts.ready;
            await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            fontMeasurementReady = true;
            syncPrintValues();
            if (!serializeRejectionReasonPayload(payload)) {
              await window.Swal.fire({ icon: 'warning', title: 'เหตุผลยาวเกินพื้นที่', text: 'กรุณาลดข้อความให้พอดีกับสองบรรทัด แม้ลดถึง 10 pt แล้ว' });
              workflowForm.querySelector('[data-approval-reason]')?.focus();
              return;
            }
          }
        }
        const publishing = button.hasAttribute('data-publish-decision') || workflowForm.hasAttribute('data-officer-result');
        const outcome = payload.get('approval_outcome');
        if (publishing && !['approved', 'rejected'].includes(outcome)) {
          await window.Swal.fire({ icon: 'warning', title: 'กรุณาเลือกผลพิจารณาในส่วนที่ 3' });
          return;
        }
        const label = button.textContent.trim();
        const confirmation = await window.Swal.fire({
          icon: 'question', title: 'ยืนยัน' + label + '?',
          text: publishing ? (outcome === 'approved' ? 'ผลพิจารณา: อนุมัติ' : 'ผลพิจารณา: ไม่อนุมัติ') : undefined,
          showCancelButton: true, confirmButtonText: 'ยืนยัน', cancelButtonText: 'ยกเลิก', confirmButtonColor: '#4c1d95'
        });
        if (!confirmation.isConfirmed) return;
        buttons.forEach((control) => { control.disabled = true; });
        let action = button.hasAttribute('formaction') ? button.formAction : workflowForm.action;
        if (workflowForm.hasAttribute('data-officer-result') && outcome === 'approved') {
          if (typeof window.buildOfficerHandoffPdf !== 'function') throw new Error('PDF generator unavailable');
          const pdf = await window.buildOfficerHandoffPdf();
          payload.append('pdf', pdf, 'booking-request.pdf');
          action = appUrl('/officer/booking-requests/dms');
        }
        postStarted = true;
        const response = await fetch(action, { method: 'POST', body: payload, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const result = await response.json().catch(() => ({}));
        if (workflowForm.hasAttribute('data-officer-result') && outcome === 'approved' && response.ok && result.handoff_url) {
          saved = true;
          await window.Swal.fire({ icon: 'success', title: 'อนุมัติและมอบหมายงานแล้ว', text: 'กำลังเปิด UP DMS เพื่อดำเนินการต่อ ทั้งนี้ยังไม่มีการยืนยันว่า DMS รับเอกสารแล้ว', confirmButtonText: 'เปิด UP DMS', allowOutsideClick: false, allowEscapeKey: false });
          window.location.assign(result.handoff_url);
          return;
        }
        if (!response.ok || result.status !== 'saved') {
          const failure = await window.Swal.fire({ ...errorIcon, title: result.approval_saved ? 'อนุมัติแล้ว แต่ส่งต่อ DMS ยังไม่สำเร็จ' : 'ยังทำรายการไม่ได้', text: result.message || (result.approval_saved ? 'ส่งเอกสารต่อได้โดยระบบจะไม่อนุมัติหรือมอบหมายซ้ำ' : 'กรุณาโหลดข้อมูลคำร้องใหม่ก่อนลองอีกครั้ง'), showCancelButton: Boolean(result.retry_url), confirmButtonText: result.retry_url ? 'ลองส่ง DMS อีกครั้ง' : 'ตกลง', cancelButtonText: 'ภายหลัง' });
          if (failure.isConfirmed && result.retry_url) {
            saved = true;
            window.location.assign(result.retry_url);
          }
          return;
        }
        saved = true;
        await window.Swal.fire({
          icon: 'success', title: button.dataset.draftSuccess || workflowForm.dataset.success, confirmButtonText: 'ตกลง',
          allowOutsideClick: false, allowEscapeKey: false
        });
        if (!button.dataset.draftSuccess && workflowForm.dataset.next) window.location.assign(workflowForm.dataset.next);
        else window.location.reload();
      } catch {
        await window.Swal.fire({ ...errorIcon, title: postStarted ? 'ยังไม่ได้รับการยืนยัน' : (isForward ? 'สร้าง PDF ไม่สำเร็จ' : 'ยังไม่ได้รับการยืนยัน'), text: postStarted ? 'กรุณาตรวจสถานะคำร้องก่อนลองใหม่' : (isForward ? 'ยังไม่ได้ส่งข้อมูลไปบันทึก ผลอนุมัติและการจัดงานยังไม่เกิดขึ้น' : 'กรุณาตรวจสอบและลองใหม่') });
      } finally {
        if (!saved) {
          activeWorkflowAction = false;
          if (isForward) refreshDecisionButton();
          else buttons.forEach((control) => { control.disabled = false; });
        }
      }
    });
  }
}
