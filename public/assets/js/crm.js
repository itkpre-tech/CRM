/* Kings Palace CRM | v3 top navigation. No API calls or third-party dependencies. */
(() => {
  'use strict';
  const nav = document.getElementById('departmentNav');
  const triggers = nav ? Array.from(nav.querySelectorAll('[data-nav-trigger]')) : [];
  const panels = nav ? Array.from(nav.querySelectorAll('[data-nav-panel]')) : [];
  const panelRow = document.getElementById('departmentPanels');
  const initialTrigger = triggers.find(button => button.getAttribute('aria-expanded') === 'true');
  const showNav = (button) => {
    const key = button.getAttribute('data-nav-trigger');
    const panel = panels.find(item => item.getAttribute('data-nav-panel') === key);
    if (!panel) return;
    triggers.forEach(item => {
      item.setAttribute('aria-expanded', String(item === button));
      item.classList.toggle('is-current', item === button);
    });
    nav?.querySelector('.department-nav-link.is-current')?.classList.remove('is-current');
    panels.forEach(item => { item.hidden = item !== panel; });
    if (panelRow) panelRow.hidden = false;
    nav?.classList.add('has-open-panel');
  };
  triggers.forEach(button => button.addEventListener('click', () => showNav(button)));
  // Keep the selected department's second row visible, even while using quick search.
  if (initialTrigger) showNav(initialTrigger);

  const accountMenu = document.getElementById('accountMenu');
  const alertMenu = document.getElementById('alertMenu');
  document.addEventListener('pointerdown', event => {
    if (accountMenu && !accountMenu.contains(event.target)) accountMenu.open = false;
    if (alertMenu && !alertMenu.contains(event.target)) alertMenu.open = false;
  });

  // Navigation-only command palette. This never searches or exposes restricted records.
  const dialog = document.getElementById('quickSearchDialog');
  const openButton = document.getElementById('openQuickSearch');
  const closeButton = document.getElementById('closeQuickSearch');
  const input = document.getElementById('quickSearchInput');
  const entries = dialog ? Array.from(dialog.querySelectorAll('[data-quick-entry]')) : [];
  const empty = document.getElementById('quickSearchEmpty');
  let restoreFocus = null;
  const filter = () => {
    const term = (input?.value || '').trim().toLocaleLowerCase();
    let visible = 0;
    entries.forEach(entry => {
      const haystack = `${entry.textContent || ''} ${entry.dataset.quickTerm || ''}`.toLocaleLowerCase();
      const match = haystack.includes(term);
      entry.hidden = !match;
      if (match) visible++;
    });
    if (empty) empty.hidden = visible > 0 || term.length >= 2;
  };
  const openSearch = () => {
    if (!dialog) return;
    if (accountMenu) accountMenu.open = false;
    restoreFocus = document.activeElement;
    dialog.hidden = false;
    document.body.classList.add('search-open');
    if (input) { input.value = ''; filter(); input.focus(); }
  };
  const closeSearch = () => {
    if (!dialog || dialog.hidden) return;
    dialog.hidden = true;
    document.body.classList.remove('search-open');
    if (restoreFocus?.focus) restoreFocus.focus();
  };
  openButton?.addEventListener('click', openSearch);
  closeButton?.addEventListener('click', closeSearch);
  dialog?.addEventListener('click', e => { if (e.target === dialog) closeSearch(); });
  input?.addEventListener('input', filter);
  input?.addEventListener('keydown', e => {
    if (e.key !== 'ArrowDown') return;
    const next = entries.find(entry => !entry.hidden);
    if (next) { e.preventDefault(); next.focus(); }
  });
  entries.forEach((entry, index) => entry.addEventListener('keydown', e => {
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
    const available = entries.filter(item => !item.hidden);
    const pos = available.indexOf(entry);
    const next = available[(pos + (e.key === 'ArrowDown' ? 1 : -1) + available.length) % available.length];
    if (next) { e.preventDefault(); next.focus(); }
  }));
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closeSearch(); if (accountMenu) accountMenu.open = false; if (alertMenu) alertMenu.open = false; }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); dialog?.hidden ? openSearch() : closeSearch(); }
    if (e.key === 'Tab' && dialog && !dialog.hidden) {
      const focusable = [closeButton, input, ...entries.filter(el => !el.hidden), ...Array.from(dialog.querySelectorAll('#quickRecordItems a'))].filter(Boolean);
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });
  document.querySelectorAll('[data-confirm]').forEach(el => el.addEventListener('click', e => {
    if (!window.confirm(el.dataset.confirm)) e.preventDefault();
  }));
})();

/* V4 permission-scoped record lookup for the navigation command palette. */
(() => {
  'use strict';
  const dialog = document.getElementById('quickSearchDialog');
  const input = document.getElementById('quickSearchInput');
  const section = document.getElementById('quickRecordResults');
  const list = document.getElementById('quickRecordItems');
  const status = document.getElementById('quickRecordStatus');
  if (!dialog || !input || !section || !list || !status) return;
  const endpoint = dialog.dataset.lookupUrl;
  if (!endpoint) return;
  let debounce = null;
  let current = null;
  const reset = () => {
    if (debounce) clearTimeout(debounce);
    if (current) current.abort();
    list.replaceChildren();
    section.hidden = true;
    status.textContent = '';
  };
  input.addEventListener('input', () => {
    reset();
    const query = input.value.trim();
    if (query.length < 2) return;
    section.hidden = false;
    status.textContent = document.documentElement.lang === 'ar' ? 'جارٍ البحث ضمن السجلات المسموح بها…' : 'Searching permitted records…';
    debounce = setTimeout(async () => {
      const aborter = new AbortController(); current = aborter;
      try {
        const url = new URL(endpoint, window.location.origin);
        url.searchParams.set('q',query);
        const response = await fetch(url.toString(), {credentials:'same-origin',cache:'no-store',signal:aborter.signal,headers:{'Accept':'application/json'}});
        if (!response.ok) throw new Error('Search unavailable');
        const data = await response.json();
        if (input.value.trim() !== query || dialog.hidden) return;
        list.replaceChildren();
        const results = Array.isArray(data.results) ? data.results.slice(0,21) : [];
        results.forEach(item => {
          if (typeof item.url !== 'string' || !item.url.startsWith(window.location.origin+'/')) return;
          const link = document.createElement('a'); link.href = item.url;
          const strong = document.createElement('strong'); strong.textContent = String(item.title ?? '');
          const small = document.createElement('small'); small.textContent = String(item.group ?? '');
          link.append(strong,small); list.append(link);
        });
        status.textContent = list.childElementCount ? '' : (document.documentElement.lang === 'ar' ? 'لا توجد سجلات مطابقة' : 'No matching records');
      } catch (error) {
        if (error.name !== 'AbortError' && input.value.trim() === query) status.textContent = document.documentElement.lang === 'ar' ? 'تعذّر البحث حاليًا' : 'Record search is unavailable';
      }
    }, 280);
  });
  document.getElementById('closeQuickSearch')?.addEventListener('click',reset);
  dialog.addEventListener('click',e=>{if(e.target===dialog)reset();});
  document.addEventListener('keydown',e => {if(e.key==='Escape') reset();});
})();
