# Phase 11.4 — Navigation-only correction

Base: Phase 11.3. No database migrations, dependency changes or HR workflow changes.

- Shared main navigation has 14 authorized destinations (Dashboard and 13 departments), directly in one horizontal row. No department caret, extra label, overflow menu or duplicated navigation. Narrow viewports scroll; they do not wrap department links. Desktop utility controls are compacted to give the department row space.
- HR sub-navigation contains exactly Employees, Attendance and Reports, subject to existing permissions. The three links are inline in the shared layout, so an old HR partial cannot render extra links. Existing individual employee workflows are unchanged.
- Main burgundy #51122E, secondary burgundy #651E3D; inactive link text and icons are white. Both bars share the gold #DFB65F active background and dark foreground. Sub-navigation is centered when it fits, otherwise scrollable.
- Removed the old HR navigation stylesheet from the layout, separated Employee content CSS from navigation CSS, and assigned new stylesheet filenames/cache versions. Department switching shows one panel and one highlighted department; selecting it again does not hide the row. Quick search no longer hides the selected department's navigation.
- The reported screenshot does not match the three-link HR template already in the Phase 11.3 archive. Local cache or deployment mismatch is possible, not verified. Replace the source and clear Laravel caches before browser testing.

## Upgrade
Preserve .env, APP_KEY, storage, vendor and MySQL. Extract over the existing project, run `php artisan optimize:clear`, then `php artisan view:cache`. Restart the development server and hard-refresh (Ctrl+F5). No migrate, seed or key regeneration required.

## Verification
- 90 Blade views compiled and linted with installed Laravel 12.70.1.
- Employees suite passed with 151 simulated records; HR suite passed including exact three-link navigation on actual attendance and report route fixtures, plus retained employee-specific actions.
- Chromium rendered fixture at 2048, 1920, 1648, 1366, 1024 and 390 px. All 14 destinations fit at tested desktop widths down to 1366 px using the fixture fonts. Smaller widths scroll. Verified white inactive icon/text colors, matching gold selected backgrounds, no wrapping, three HR links, Tools scrolling and department switching. External assets were blocked in browser tests; live font widths and data may differ.
- JavaScript and modified PHP scripts syntax checked. Offline tests use a test-only mb_split shim outside the delivered source; no live database or device connection. Other departmental suites not rerun for this focused change.

## Modified files
- resources/views/crm/layout.blade.php
- resources/views/crm/hr/employees/nav-trigger.blade.php
- public/assets/css/navigation-phase114.css (new)
- public/assets/css/employees-phase114.css (new)
- public/assets/js/crm.js
- scripts/check-employees-views.php
- scripts/check-hr-views.php
- docs/NAVIGATION_PHASE11.4.md
