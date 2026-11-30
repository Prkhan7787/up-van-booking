'use strict';
const panel = document.querySelector('[data-document-version]');
const notice = panel?.querySelector('[data-document-update]');
let editing = false;
document.addEventListener('input', () => { editing = true; });
async function pollDocument() {
  try {
    if (document.hidden) return;
    const response = await fetch(location.href, {cache:'no-store', redirect:'error'});
    if (!response.ok) throw new Error();
    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    const latest = doc.querySelector('[data-document-version]');
    if (!latest) throw new Error();
    if (latest.dataset.documentVersion !== panel.dataset.documentVersion) {
      if (!editing) { location.reload(); return; }
      notice.textContent = 'มีการแก้ไขคำร้องฉบับนี้ กรุณาโหลดข้อมูลใหม่ก่อนบันทึก';
    }
  } catch { notice.textContent = 'ยังตรวจสถานะล่าสุดไม่ได้ กรุณาตรวจการเชื่อมต่อหรือเข้าสู่ระบบอีกครั้ง'; }
  finally { setTimeout(pollDocument, 12000); }
}
if (panel) setTimeout(pollDocument, 12000);

panel?.querySelector('[data-sign-document]')?.addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.currentTarget;
  const button = form.querySelector('button');
  button.disabled = true;
  try {
    const response = await fetch(form.action, {method:'POST', body:new FormData(form), redirect:'error'});
    if (response.ok && (await response.json()).status === 'saved') { location.reload(); return; }
    notice.textContent = response.status === 422 ? 'กรุณาพิมพ์ชื่อให้ตรงกับเอกสาร' : 'ยังยืนยันการลงนามไม่ได้ กรุณาโหลดเอกสารล่าสุด';
  } catch { notice.textContent = 'กรุณาตรวจสถานะเอกสารก่อนลองอีกครั้ง'; }
  finally { button.disabled = false; }
});

document.querySelector('[data-save-draft]')?.addEventListener('click', async event => {
  const button = event.currentTarget, form = button.form;
  const status = form.querySelector('[data-draft-feedback]');
  button.disabled = true;
  try {
    const response = await fetch('/bookings/draft', {method:'POST',body:new FormData(form),redirect:'error'});
    if (!response.ok) throw new Error();
    form.elements.draft_version.value = (await response.json()).version;
    status.textContent = 'บันทึกแบบร่างแล้ว เปิดอีกครั้งได้จากเมนูเอกสารว่างในเซสชันนี้';
  } catch { status.textContent = 'บันทึกไม่ได้ กรุณาตรวจแบบร่างล่าสุด'; }
  finally { button.disabled = false; }
});

document.getElementById('download-document')?.addEventListener('click', async event => {
  const button = event.currentTarget;
  button.disabled = true;
  try {
    await document.fonts.ready;
    syncPrintValues();
    const paper = document.getElementById('document').cloneNode(true);
    paper.classList.add('pdf-copy');
    await html2pdf().set({filename:'up-van-booking.pdf',margin:0,
      jsPDF:{unit:'mm',format:'a4'},html2canvas:{scale:1.5,windowWidth:1100}
    }).from(paper).save();
  } catch { window.alert('ดาวน์โหลด PDF ไม่สำเร็จ กรุณาลองอีกครั้ง'); }
  finally { button.disabled = false; }
});
