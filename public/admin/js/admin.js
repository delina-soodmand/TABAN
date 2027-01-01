/**
 * TABAN Admin Panel — minimal vanilla JS helpers
 * No heavy framework required; works alongside Bootstrap RTL bundle.
 * Accessibility: mobile sidebar drawer with focus trap, Escape, inert main,
 * keyboard-scrollable tables, auto-growing textareas, change tracking and
 * double-submit protection.
 */
document.addEventListener('DOMContentLoaded', () => {
  // Mobile sidebar drawer toggle
  const sidebar = document.querySelector('#admin-sidebar');
  const toggle = document.querySelector('[data-sidebar-toggle]');
  const backdrop = document.querySelector('[data-sidebar-backdrop]');
  const close = document.querySelector('[data-sidebar-close]');
  const main = document.querySelector('.admin-main');
  const mobile = matchMedia('(max-width: 991.98px)');

  if (sidebar && toggle && backdrop) {
    const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';
    const setOpen = (open, restoreFocus = true) => {
      document.body.classList.toggle('sidebar-open', open);
      toggle.setAttribute('aria-expanded', String(open));
      sidebar.inert = mobile.matches && !open;
      if (main) main.inert = open;
      if (open) close?.focus();
      else if (restoreFocus && mobile.matches) toggle.focus();
    };

    toggle.addEventListener('click', () => setOpen(!isOpen()));
    if (close) close.addEventListener('click', () => setOpen(false));
    backdrop.addEventListener('click', () => setOpen(false));
    mobile.addEventListener('change', () => setOpen(false, false));
    setOpen(false, false);

    document.addEventListener('keydown', event => {
      if (!isOpen()) return;
      if (event.key === 'Escape') setOpen(false);
      if (event.key === 'Tab') {
        const focusable = [...sidebar.querySelectorAll('a[href], button:not([disabled])')]
          .filter(item => item.getClientRects().length);
        const first = focusable[0];
        const last = focusable.at(-1);
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last?.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first?.focus();
        }
      }
    });
  } else if (toggle) {
    // Graceful fallback when the sidebar markup is incomplete (e.g. no close button).
    const setOpen = open => {
      document.body.classList.toggle('sidebar-open', open);
      toggle.setAttribute('aria-expanded', String(open));
      if (main) main.inert = open;
    };
    toggle.addEventListener('click', () => setOpen(!document.body.classList.contains('sidebar-open')));
    backdrop?.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape') setOpen(false);
    });
  }

  document.querySelectorAll('.table-responsive').forEach(wrapper => {
    const sync = () => {
      if (wrapper.scrollWidth > wrapper.clientWidth) wrapper.tabIndex = 0;
      else wrapper.removeAttribute('tabindex');
    };
    sync();
    if ('ResizeObserver' in window) new ResizeObserver(sync).observe(wrapper);
  });

  document.querySelectorAll('.admin-shell form, .admin-shell input:not([type="hidden"]), .admin-shell textarea').forEach(field => {
    if (!field.hasAttribute('autocomplete')) field.setAttribute('autocomplete', 'off');
  });

  if (!(window.CSS && CSS.supports('field-sizing', 'content'))) {
    const fields = [...document.querySelectorAll('.admin-content textarea.form-control')];
    const fit = field => {
      if (!field.getClientRects().length) return;
      field.style.height = 'auto';
      const style = getComputedStyle(field);
      const borders = parseFloat(style.borderTopWidth) + parseFloat(style.borderBottomWidth);
      field.style.height = `${field.scrollHeight + borders}px`;
    };
    fields.forEach(field => {
      fit(field);
      field.addEventListener('input', () => fit(field));
      field.closest('details')?.addEventListener('toggle', () => fit(field));
    });
    window.addEventListener('resize', () => fields.forEach(fit), { passive: true });
  }

  const editable = [...document.querySelectorAll('form[data-track-changes]')];
  if (editable.length) {
    const snapshot = form => JSON.stringify([...new FormData(form)]);
    const initial = new Map(editable.map(form => [form, snapshot(form)]));
    window.addEventListener('beforeunload', event => {
      if (editable.some(form => !form.hasAttribute('aria-busy') && initial.get(form) !== snapshot(form))) {
        event.preventDefault();
        event.returnValue = '';
      }
    });
  }

  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || !form || form.method.toLowerCase() !== 'post') return;
    if (form.hasAttribute('aria-busy')) {
      event.preventDefault();
      return;
    }
    const message = form.dataset.confirm || event.submitter?.dataset.confirm;
    if (message && !window.confirm(message)) {
      event.preventDefault();
      return;
    }
    form.setAttribute('aria-busy', 'true');
  });
  window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[aria-busy="true"]').forEach(form => form.removeAttribute('aria-busy'));
  });

  // Confirmation hook for links and other non-POST triggers:
  // <a data-confirm>, <button data-confirm>, GET-form buttons/forms.
  // POST forms are handled once in the submit listener above (after native validation).
  document.addEventListener('click', event => {
    const target = event.target instanceof Element ? event.target : null;
    const trigger = target ? target.closest('[data-confirm]') : null;
    if (!trigger) return;

    const tag = trigger.tagName;
    const isForm = tag === 'FORM';
    const isSubmitButton = (tag === 'BUTTON' && (!trigger.getAttribute('type') || trigger.getAttribute('type').toLowerCase() === 'submit')) ||
      (tag === 'INPUT' && (trigger.getAttribute('type') || '').toLowerCase() === 'submit');
    const form = trigger.closest('form');
    if (form && form.method.toLowerCase() === 'post' && (isForm || isSubmitButton)) return;

    const message = trigger.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
      event.preventDefault();
      event.stopPropagation();
    }
  });

  // Client-side quick filter for tables (optional: add data-table-filter="#tableId")
  document.querySelectorAll('[data-table-filter]').forEach((input) => {
    const selector = input.getAttribute('data-table-filter');
    const table = document.querySelector(selector);
    if (!table) return;

    input.addEventListener('input', () => {
      const q = input.value.trim().toLowerCase();
      table.querySelectorAll('tbody tr').forEach((row) => {
        if (row.hasAttribute('data-empty-row')) return;
        const text = row.innerText.toLowerCase();
        row.style.display = text.includes(q) ? '' : 'none';
      });
    });
  });
});
