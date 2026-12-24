(() => {
  'use strict';

  const form = document.querySelector('[data-login-form]');
  const submit = form?.querySelector('button[type="submit"]');
  const status = document.querySelector('[data-login-request-status]');
  if (!form || !submit || !status) return;

  const defaultLabel = submit.textContent;
  let timer;

  function reset() {
    window.clearTimeout(timer);
    form.removeAttribute('aria-busy');
    submit.disabled = false;
    submit.textContent = defaultLabel;
    status.hidden = true;
    status.textContent = '';
  }

  form.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    if (form.getAttribute('aria-busy') === 'true') {
      event.preventDefault();
      return;
    }

    form.setAttribute('aria-busy', 'true');
    submit.disabled = true;
    submit.textContent = 'กำลังเข้าสู่ระบบ…';
    status.hidden = true;
    timer = window.setTimeout(() => {
      window.stop();
      reset();
      status.hidden = false;
      status.textContent = 'ระบบตอบสนองช้ากว่าปกติ กรุณาลองเข้าสู่ระบบอีกครั้ง';
    }, 20000);
  });

  window.addEventListener('pagehide', () => window.clearTimeout(timer));
  window.addEventListener('pageshow', reset);
})();
(() => {
  const toggle = document.querySelector('[data-show-password]');
  const password = document.getElementById('password');
  if (!toggle || !password) return;
  function reveal(show) {
    password.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(show));
  }
  toggle.addEventListener('click', () => reveal(password.type === 'password'));
  window.addEventListener('pageshow', () => reveal(false));
})();
