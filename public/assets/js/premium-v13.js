/* Kings Palace CRM V13: accessible, presentation-only enhancements. */
(() => {
  'use strict';
  const key = 'kp.crm.tableDensity.v13';
  const root = document.documentElement;
  const button = document.getElementById('kpDensityControl');
  const setCompact = (enabled) => {
    root.classList.toggle('kp-compact', enabled);
    if (button) button.setAttribute('aria-pressed', String(enabled));
  };
  try { setCompact(window.localStorage.getItem(key) === 'compact'); } catch (_) { setCompact(false); }
  button?.addEventListener('click', () => {
    const compact = !root.classList.contains('kp-compact');
    setCompact(compact);
    try { window.localStorage.setItem(key, compact ? 'compact' : 'normal'); } catch (_) { /* optional preference */ }
  });

  // Keyboard-accessible horizontal section tabs. Existing V12 mouse handling remains untouched.
  const tabs = Array.from(document.querySelectorAll('#departmentNav [data-nav-trigger]'));
  tabs.forEach((tab, i) => tab.addEventListener('keydown', (event) => {
    const rtl = document.documentElement.dir === 'rtl';
    const next = (event.key === 'ArrowRight' ? (rtl ? -1 : 1) : event.key === 'ArrowLeft' ? (rtl ? 1 : -1) : 0);
    if (next) {
      event.preventDefault();
      const target = tabs[(i + next + tabs.length) % tabs.length];
      target.focus();
      target.scrollIntoView({ block:'nearest', inline:'nearest' });
    } else if (event.key === 'Home' || event.key === 'End') {
      event.preventDefault();
      const target = event.key === 'Home' ? tabs[0] : tabs[tabs.length - 1];
      target?.focus();
    } else if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      tab.click();
    }
  }));

  // Normalize icon wrappers and provide helpful accessible names for unlabeled filter controls.
  document.querySelectorAll('.global-shell .form-field input, .global-shell .form-field select, .global-shell .form-field textarea').forEach(control => {
    if (control.hasAttribute('aria-label') || (control.labels && control.labels.length)) return;
    const label = control.closest('.form-field')?.querySelector('label');
    if (label) control.setAttribute('aria-label', (label.textContent || '').trim().replace(/\s*\*$/, ''));
  });
})();
