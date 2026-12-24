// App shell behaviour: mobile drawer, desktop collapse (remembered in a cookie), today's date.
(() => {
  const sidebar = document.querySelector('[data-ux-sidebar]');
  const backdrop = document.querySelector('.ux-backdrop');
  const toggleButton = document.querySelector('[data-ux-sidebar-toggle]');
  const desktop = window.matchMedia('(min-width: 1024px)');

  const today = document.querySelector('[data-ux-today]');
  if (today) {
    try {
      today.textContent = new Intl.DateTimeFormat('th-TH', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }).format(new Date());
    } catch { /* leave empty */ }
  }

  if (!sidebar) return;

  let lastFocus = null;
  const setOpen = (open) => {
    if (desktop.matches) open = false;
    sidebar.classList.toggle('is-open', open);
    document.body.classList.toggle('ux-lock', open);
    if (!desktop.matches) toggleButton?.setAttribute('aria-expanded', String(open));
    if (backdrop) {
      if (open) {
        backdrop.hidden = false;
        requestAnimationFrame(() => backdrop.classList.add('is-visible'));
      } else {
        backdrop.classList.remove('is-visible');
        setTimeout(() => { if (!sidebar.classList.contains('is-open')) backdrop.hidden = true; }, 260);
      }
    }
    if (open) {
      lastFocus = document.activeElement;
      (sidebar.querySelector('.ux-nav-link.is-active') || sidebar.querySelector('.ux-nav-link'))?.focus({ preventScroll: true });
    } else if (lastFocus instanceof HTMLElement) {
      lastFocus.focus({ preventScroll: true });
      lastFocus = null;
    }
  };

  document.querySelectorAll('[data-ux-sidebar-close]').forEach((el) => el.addEventListener('click', () => setOpen(false)));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && sidebar.classList.contains('is-open')) setOpen(false);
  });
  desktop.addEventListener('change', () => { setOpen(false); syncToggle(); });

  // Simple focus trap while the mobile drawer is open.
  sidebar.addEventListener('keydown', (event) => {
    if (event.key !== 'Tab' || !sidebar.classList.contains('is-open')) return;
    const focusable = [...sidebar.querySelectorAll('a[href], button:not([disabled]), summary')].filter((el) => el.offsetParent !== null);
    if (focusable.length === 0) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
  });

  // Swipe left to close the drawer on touch screens.
  let touchStartX = null;
  sidebar.addEventListener('touchstart', (event) => { touchStartX = event.touches[0]?.clientX ?? null; }, { passive: true });
  sidebar.addEventListener('touchend', (event) => {
    if (touchStartX === null) return;
    const dx = (event.changedTouches[0]?.clientX ?? touchStartX) - touchStartX;
    touchStartX = null;
    if (dx < -60) setOpen(false);
  }, { passive: true });

  // One header button: collapses the sidebar on desktop, opens the drawer on mobile.
  const syncToggle = () => {
    const collapsed = sidebar.hasAttribute('data-collapsed');
    if (!toggleButton) return;
    if (desktop.matches) {
      toggleButton.setAttribute('aria-expanded', String(!collapsed));
      toggleButton.setAttribute('aria-label', collapsed ? 'ขยายเมนู' : 'ย่อเมนู');
      toggleButton.title = collapsed ? 'ขยายเมนู' : 'ย่อเมนู';
    } else {
      toggleButton.setAttribute('aria-expanded', String(sidebar.classList.contains('is-open')));
      toggleButton.setAttribute('aria-label', 'เปิดเมนู');
      toggleButton.title = 'เปิดเมนู';
    }
  };
  toggleButton?.addEventListener('click', () => {
    if (!desktop.matches) { setOpen(true); return; }
    const collapsed = !sidebar.hasAttribute('data-collapsed');
    sidebar.toggleAttribute('data-collapsed', collapsed);
    sidebar.querySelector('.ux-account')?.removeAttribute('open');
    const base = document.querySelector('meta[name="app-base"]')?.getAttribute('content') || '/';
    document.cookie = `up_sidebar=${collapsed ? 'collapsed' : 'expanded'}; path=${base || '/'}; max-age=31536000; SameSite=Lax`;
    syncToggle();
  });
  syncToggle();

  // Close the account panel when clicking elsewhere.
  document.addEventListener('click', (event) => {
    const account = sidebar.querySelector('.ux-account[open]');
    if (account && !account.contains(event.target)) account.removeAttribute('open');
  });
})();
