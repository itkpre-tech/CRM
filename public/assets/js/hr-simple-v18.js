/* Kings Palace CRM V18 — optional progressive disclosure; all information remains available without JS. */
(function () {
  'use strict';
  var departments = Array.prototype.slice.call(document.querySelectorAll('details.kp18-department'));
  var profiles = Array.prototype.slice.call(document.querySelectorAll('details.kp18-profile-group'));
  document.querySelectorAll('[data-hr18-expand]').forEach(function (button) {
    button.addEventListener('click', function () {
      var open = button.getAttribute('data-hr18-expand') === 'open';
      departments.forEach(function (item) { item.open = open; });
    });
  });
  document.querySelectorAll('.kp18-dept-chips a, .kp18-profile-jumps a').forEach(function (link) {
    link.addEventListener('click', function () {
      var hash = link.getAttribute('href');
      if (!hash || hash[0] !== '#') return;
      var details = document.getElementById(hash.slice(1));
      if (details && details.tagName === 'DETAILS') details.open = true;
    });
  });
  var profileToggle = document.querySelector('[data-hr18-profile-expand]');
  if (profileToggle) {
    profileToggle.addEventListener('click', function () {
      var allOpen = profiles.every(function (item) { return item.open; });
      profiles.forEach(function (item) { item.open = !allOpen; });
      var labels = profileToggle.dataset;
      if (labels.openLabel && labels.closeLabel) profileToggle.textContent = allOpen ? labels.openLabel : labels.closeLabel;
    });
  }
  // Print all sections even if some accordions are collapsed. Restore their prior state afterward.
  var printState = null;
  window.addEventListener('beforeprint', function () {
    printState = departments.concat(profiles).map(function (item) { return [item, item.open]; });
    printState.forEach(function (entry) { entry[0].open = true; });
  });
  window.addEventListener('afterprint', function () {
    if (!printState) return;
    printState.forEach(function (entry) { entry[0].open = entry[1]; });
    printState = null;
  });
})();
