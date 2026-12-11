/* Kings Palace HR V15 -- minimal, accessible multi-employee selection. */
(() => {
  const form = document.getElementById('hr-bulk-form');
  if (!form) return;
  const search = document.getElementById('hr-bulk-search');
  const rows = Array.from(form.querySelectorAll('.hr-bulk-person'));
  const status = document.getElementById('hr-bulk-status');
  const timeWrap = document.getElementById('hr-bulk-time-wrap');
  const fieldHint = document.getElementById('hr-field-work-hint');
  const count = document.getElementById('hr-selected-count');
  const update = () => {
    const selected = rows.filter(row => row.querySelector('input').checked).length;
    if (count) count.textContent = `${selected}`;
  };
  const filter = () => {
    const q = (search?.value || '').toLocaleLowerCase().trim();
    for (const row of rows) row.hidden = q && !(row.dataset.search || '').toLocaleLowerCase().includes(q);
  };
  const switchType = () => {
    const fullDay = ['field_work','absent','holiday'].includes(status.value);
    if (timeWrap) timeWrap.hidden = fullDay;
    if (fieldHint) fieldHint.hidden = status.value !== 'field_work';
    if (timeWrap) for (const input of timeWrap.querySelectorAll('input')) input.disabled = fullDay;
  };
  search?.addEventListener('input', filter);
  form.addEventListener('change', (event) => {
    if (event.target.matches('[name="employee_ids[]"]')) update();
  });
  form.querySelectorAll('[data-hr-select]').forEach(button => {
    button.addEventListener('click', () => {
      const check = button.dataset.hrSelect === 'all';
      for (const row of rows) if (!row.hidden || !check) row.querySelector('input').checked = check;
      update();
    });
  });
  status?.addEventListener('change', switchType);
  form.addEventListener('submit', event => {
    const selected = rows.filter(row => row.querySelector('input').checked).length;
    if (!selected) { event.preventDefault(); alert(document.documentElement.lang === 'ar' ? 'حدد موظفًا واحدًا على الأقل' : 'Select at least one employee'); return; }
    const btn = document.getElementById('hr-bulk-submit');
    if (btn) btn.disabled = true;
  });
  switchType(); update(); filter();
})();
