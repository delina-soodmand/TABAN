/**
 * TABAN Admin Panel — minimal vanilla JS helpers
 * No heavy framework required; works alongside Bootstrap RTL bundle.
 */
document.addEventListener('DOMContentLoaded', () => {
  // Mobile sidebar drawer toggle
  const toggleBtn = document.querySelector('[data-sidebar-toggle]');
  const backdrop = document.querySelector('[data-sidebar-backdrop]');

  const closeSidebar = () => document.body.classList.remove('sidebar-open');
  const toggleSidebar = () => document.body.classList.toggle('sidebar-open');

  if (toggleBtn) toggleBtn.addEventListener('click', toggleSidebar);
  if (backdrop) backdrop.addEventListener('click', closeSidebar);
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeSidebar();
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

  // Simple confirmation hook for destructive forms/links
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    el.addEventListener('click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'آیا از انجام این عملیات مطمئن هستید؟';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });
});
