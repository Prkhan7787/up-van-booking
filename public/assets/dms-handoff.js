'use strict';
/*
 * "เสนอเข้า DMS" — runs on /officer/booking-requests/dms?id=…
 * The page shows the saved document (read-only). We turn it into a PDF with the same html2pdf used by
 * "ดาวน์โหลด PDF", upload it so the server can freeze it for DMS to pull from /pdf/, then go to UP DMS.
 */
(() => {
  const form = document.querySelector('[data-dms-handoff-form]');
  const status = document.querySelector('[data-dms-handoff-status]');
  const retry = document.querySelector('[data-dms-handoff-retry]');

  const say = (text, isError = false) => {
    status.textContent = text;
    status.classList.toggle('is-error', isError);
  };

  async function buildPdf() {
    if (typeof html2pdf !== 'function') throw new Error('html2pdf not loaded');
    await document.fonts.ready;
    if (typeof syncPrintValues === 'function') syncPrintValues();
    const source = document.getElementById('document');
    if (!source) throw new Error('A4 document unavailable');
    const paper = source.cloneNode(true);
    paper.classList.add('pdf-copy');
    // The sheet is exactly one A4 tall; the canvas rounds 1122.5px up to 1123px and jsPDF then adds a blank
    // second page. When the content fits on one sheet, make the copy a hair shorter than A4.
    const probe = document.createElement('div');
    probe.style.height = '297mm';
    document.body.appendChild(probe);
    const a4 = probe.getBoundingClientRect().height;
    probe.remove();
    if (source.scrollHeight <= a4 + 2) {
      paper.style.minHeight = '0';
      paper.style.height = `${Math.floor(a4) - 2}px`;
      paper.style.overflow = 'hidden';
    }
    return html2pdf().set({
      margin: 0,
      image: { type: 'jpeg', quality: 0.9 },
      jsPDF: { unit: 'mm', format: 'a4', compress: true },
      html2canvas: { scale: 2, windowWidth: 1100, useCORS: false },
      pagebreak: { mode: ['css', 'legacy'] },
    }).from(paper).outputPdf('blob');
  }

  window.buildOfficerHandoffPdf = buildPdf;
  if (!form || !status) return;

  const checkOnly = form.dataset.checkOnly === 'true';
  const previewLink = document.querySelector('[data-dms-preview-link]');
  const sendAfterCheck = document.querySelector('[data-dms-send-after-check]');

  async function run() {
    retry.hidden = true;
    try {
      say('กำลังสร้างไฟล์ PDF จากข้อมูลที่บันทึกแล้ว…');
      // html2canvas can trip over styles the auto-fit script is still adjusting right after load; retry briefly.
      let blob = null;
      for (let attempt = 1; blob === null; attempt++) {
        try { blob = await buildPdf(); }
        catch (error) { if (attempt >= 4) throw error; await new Promise(resolve => setTimeout(resolve, 900 * attempt)); }
      }
      if (checkOnly) {
        previewLink.href = URL.createObjectURL(blob);
        previewLink.hidden = false;
        if (sendAfterCheck) sendAfterCheck.hidden = false;
        say(`สร้างตัวอย่างแล้ว ขนาด ${(blob.size / 1024).toFixed(0)} KB · ยังไม่ได้ส่งเข้า DMS`);
        return;
      }
      say('กำลังบันทึกไฟล์สำหรับ UP DMS…');
      const body = new FormData(form);
      body.append('pdf', blob, 'request.pdf');
      const response = await fetch(form.action, { method: 'POST', body, redirect: 'error', credentials: 'same-origin' });
      const result = await response.json().catch(() => ({}));
      if (!response.ok || !result.handoff_url) {
        const reasons = {
          VERSION_CONFLICT: 'คำร้องถูกแก้ไขระหว่างเตรียมไฟล์ กรุณาโหลดหน้าใหม่',
          NOT_SENDABLE: result.message || 'คำร้องนี้ยังเสนอเข้า DMS ไม่ได้',
          PDF_TOO_LARGE: 'ไฟล์ PDF ใหญ่เกินกำหนด',
          FORBIDDEN: 'บัญชีนี้ไม่มีสิทธิ์เสนอเข้า DMS',
          APPROVE_FAILED: result.message || 'บันทึกผลอนุมัติไม่สำเร็จ ยังไม่ได้ส่งเข้า DMS',
          STORAGE_FAILED: 'บันทึกไฟล์ไปที่ระบบ form ไม่สำเร็จ ยังไม่ได้ส่งเข้า DMS กรุณาแจ้งผู้ดูแลระบบ',
        };
        throw new Error(reasons[result.error] || `บันทึกไฟล์ไม่สำเร็จ (HTTP ${response.status})`);
      }
      say(`บันทึกแล้ว (เลขอ้างอิง ${result.ref}) กำลังไปหน้ารับเรื่องของ UP DMS…`);
      window.location.assign(result.handoff_url);
    } catch (error) {
      console.error('DMS hand-off failed', error);
      say(error instanceof Error && /[ก-๙]/.test(error.message) ? error.message : 'เตรียมไฟล์ไม่สำเร็จ กรุณาลองอีกครั้ง', true);
      retry.hidden = false;
    }
  }

  async function confirmAndRun() {
    if (!checkOnly) {
      const confirmation = await window.Swal.fire({
        icon: 'question', title: 'ยืนยันส่งเอกสารต่อไปยัง UP DMS?',
        text: 'คำร้องนี้อนุมัติและจัดงานให้พนักงานขับรถแล้ว การลองส่งซ้ำจะไม่สร้างผลอนุมัติหรือมอบหมายงานเพิ่ม',
        showCancelButton: true, confirmButtonText: 'ส่งต่อ', cancelButtonText: 'ยกเลิก', confirmButtonColor: '#4c1d95'
      });
      if (!confirmation.isConfirmed) { say('ยกเลิกแล้ว ยังไม่ได้ส่งเอกสารต่อ'); return; }
    }
    await run();
  }
  retry?.addEventListener('click', confirmAndRun);
  // Let fonts and the auto-fit script settle before capturing the page.
  window.addEventListener('load', () => setTimeout(confirmAndRun, 1200));
})();
