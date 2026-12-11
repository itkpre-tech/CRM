(function () {
  'use strict';
  var dept = document.getElementById('field-department');
  var title = document.getElementById('field-job-title');
  var dataEl = document.getElementById('hr-job-catalog');
  var extra = document.getElementById('hr-custom-job-box');
  var custom = document.getElementById('field-custom-job');
  if (!dept || !title || !dataEl || !custom || !extra) return;
  var catalog;
  try { catalog = JSON.parse(dataEl.textContent); } catch (e) { return; }
  var saved = title.dataset.selected || '';
  var ar = document.documentElement.lang === 'ar';
  function option(value, text) {
    var el = document.createElement('option');
    el.value = value; el.textContent = text; title.appendChild(el);
  }
  function toggleCustom() {
    var on = title.value === '__custom__';
    extra.hidden = !on;
    custom.disabled = !on;
    custom.required = on;
    if (!on) custom.value = '';
  }
  function refresh(wanted) {
    var titles = catalog.all || catalog[dept.value] || [];
    title.replaceChildren();
    option('', ar ? 'اختر المسمى الوظيفي' : 'Select job title');
    titles.forEach(function (value) { option(value, value); });
    option('__custom__', ar ? 'أخرى — أدخل مسمى مخصص' : 'Other — custom job title');
    if (wanted && titles.indexOf(wanted) !== -1) title.value = wanted;
    else if (wanted) { title.value = '__custom__'; custom.value = wanted; }
    else title.value = '';
    toggleCustom();
    if (wanted && titles.indexOf(wanted) === -1) custom.value = wanted;
  }
  dept.addEventListener('change', function () {
    if (!catalog.all) refresh('');
  });
  title.addEventListener('change', toggleCustom);
  title.form?.addEventListener('reset', function () {
    setTimeout(function () { refresh(saved); }, 0);
  });
  refresh(saved);
  if (title.value === '__custom__' && saved) custom.value = saved;
})();
