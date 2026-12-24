window.appUrl = window.appUrl || ((p) => ((document.querySelector('meta[name="app-base"]') || {}).content || '') + p);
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
      if (notice) notice.textContent = 'มีการแก้ไขคำร้องฉบับนี้ กรุณาโหลดข้อมูลใหม่ก่อนบันทึก';
    }
  } catch { if (notice) notice.textContent = 'ยังตรวจสถานะล่าสุดไม่ได้ กรุณาตรวจการเชื่อมต่อหรือเข้าสู่ระบบอีกครั้ง'; }
  finally { setTimeout(pollDocument, 12000); }
}
if (panel && !document.querySelector('[data-dms-handoff-form]')) setTimeout(pollDocument, 12000);

panel?.querySelector('[data-sign-document]')?.addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.currentTarget;
  const button = form.querySelector('button');
  button.disabled = true;
  try {
    const response = await fetch(form.action, {method:'POST', body:new FormData(form), redirect:'error'});
    if (response.ok && (await response.json()).status === 'saved') { location.reload(); return; }
    if (notice) notice.textContent = response.status === 422 ? 'กรุณาพิมพ์ชื่อให้ตรงกับเอกสาร' : 'ยังยืนยันการลงนามไม่ได้ กรุณาโหลดเอกสารล่าสุด';
  } catch { if (notice) notice.textContent = 'กรุณาตรวจสถานะเอกสารก่อนลองอีกครั้ง'; }
  finally { button.disabled = false; }
});

const draftButton=document.querySelector('[data-save-draft]');
const calendarBack=document.querySelector('[data-calendar-back]');
let draftQueue=Promise.resolve(true), draftTimer=null;
const persistDraft=()=>{
  if(!draftButton)return Promise.resolve(false);
  const form=draftButton.form,status=form.querySelector('[data-draft-feedback]');
  draftQueue=draftQueue.then(async()=>{
    draftButton.disabled=true;
    try{
      const response=await fetch(appUrl('/bookings/draft'),{method:'POST',body:new FormData(form),credentials:'same-origin',redirect:'error'});
      if(!response.ok)throw new Error();
      const result=await response.json();
      if(!Number.isInteger(result.version))throw new Error();
      form.elements.draft_version.value=String(result.version);
      if(status)status.textContent='บันทึกแบบร่างแล้ว';
      return true;
    }catch{
      if(status)status.textContent='บันทึกแบบร่างไม่ได้ กรุณาลองอีกครั้ง';
      return false;
    }finally{draftButton.disabled=false;}
  });
  return draftQueue;
};
draftButton?.addEventListener('click',()=>{clearTimeout(draftTimer);void persistDraft();});
if(calendarBack && draftButton){
  const form=draftButton.form;
  const schedule=event=>{
    if(!(event.target instanceof HTMLInputElement || event.target instanceof HTMLTextAreaElement || event.target instanceof HTMLSelectElement) || event.target.type==='hidden')return;
    clearTimeout(draftTimer);draftTimer=setTimeout(()=>{void persistDraft();},1200);
  };
  form.addEventListener('input',schedule);form.addEventListener('change',schedule);
  calendarBack.addEventListener('click',async event=>{
    event.preventDefault();clearTimeout(draftTimer);
    const saved=await persistDraft();
    if(saved)window.location.assign(calendarBack.href);
    else if(window.Swal)await window.Swal.fire({icon:'error',title:'ยังกลับไปแก้ข้อมูลไม่ได้',text:'บันทึกแบบร่างไม่สำเร็จ กรุณาลองอีกครั้ง'});
  });
}

document.getElementById('download-document')?.addEventListener('click', async event => {
  const button = event.currentTarget;
  button.disabled = true;
  try {
    await document.fonts.ready;
    if (syncPrintValues()) {
      const isReasonOverflow = typeof rejectionReasonOverflow !== 'undefined' && rejectionReasonOverflow;
      const message = isReasonOverflow
        ? 'เหตุผลไม่สามารถจัดรถให้ได้เกินพื้นที่สองบรรทัดแม้ลดถึง 10 pt โปรดแก้ข้อความก่อนดาวน์โหลด PDF'
        : 'ข้อความสังกัดยาวเกินพื้นที่สองบรรทัด โปรดแก้ข้อความก่อนดาวน์โหลด PDF ระบบคงขนาด 15 pt และไม่ตัดข้อความทิ้ง';
      const title = isReasonOverflow ? 'เหตุผลยาวเกินพื้นที่' : 'ข้อความสังกัดยาวเกินพื้นที่';
      if (window.Swal?.fire) await window.Swal.fire({icon: 'warning', title, text: message});
      else window.alert(message);
      document.getElementById(isReasonOverflow ? 'rejection_reason' : 'requester_affiliation')?.focus();
      return;
    }
    const paper = document.getElementById('document').cloneNode(true);
    paper.classList.add('pdf-copy');
    await html2pdf().set({filename:'up-car-booking.pdf',margin:0,
      jsPDF:{unit:'mm',format:'a4'},html2canvas:{scale:1.5,windowWidth:1100}
    }).from(paper).save();
  } catch { window.alert('ดาวน์โหลด PDF ไม่สำเร็จ กรุณาลองอีกครั้ง'); }
  finally { button.disabled = false; }
});
