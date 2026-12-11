# Phase 11 — Employees UI refresh

Base: Kings_Palace_CRM_MySQL_Tools_Phase10.zip. Scope: employee directory, employee details and the header on employee resource pages. Existing modules and all migrations are retained.

## User-visible changes
- Compact single-row desktop main navigation with a More menu for remaining departments; centered HR sub-navigation (six primary links plus an overflow for existing HR utilities). At smaller widths navigation wraps and the employee table scrolls horizontally.
- A single table grouped by real department values, including non-catalog departments and an Unassigned group. All non-archived employees are retrieved without pagination; no status filter or summary cards. Staff ID, employee photo or initial, name and joining date, department, designation, phone and email in one contact column, status. No row action column. Search, department filtering, sorting and reset are available. Export downloads directory columns for the same filters, omitting salary, identity and bank fields.
- Clicking a name opens the existing authorized employee details route `/r/employees/{id}`. All configured personnel fields are grouped and open by default; payroll/banking, documents and account access retain their existing permission gates. Existing edit, print, attendance, overtime, approvals and other HR actions remain available in the detail page, as permitted.
- Actual logo, employee data and private stored photos are used. Missing photos use initials. No mockup employee data is seeded.

## Changed files
- app/Http/Controllers/ResourceController.php
- resources/views/crm/layout.blade.php
- resources/views/crm/hr/employees/index.blade.php
- resources/views/crm/hr/employees/nav-trigger.blade.php (new)
- resources/views/crm/hr/employees/hr-nav.blade.php (new)
- resources/views/crm/resource/show.blade.php
- public/assets/css/employees-phase11.css (new)
- public/assets/js/employees-phase11.js (new)
- scripts/check-employees-views.php (new)
- scripts/check-regressions.php
- docs/EMPLOYEES_PHASE11.md (new)

## Upgrade
Back up the existing project and DB, preserve `.env`, `APP_KEY`, `storage/` and installed `vendor/`. Extract source over the existing installation. Run `composer install` only if dependencies are missing, `php artisan optimize:clear`, `php artisan view:cache`, `php scripts/check-employees-views.php`, `php artisan serve --host=127.0.0.1 --port=8000`. Open `/r/employees`. No database migration or seeding is needed. Do not regenerate APP_KEY.

## Verification and limits
Laravel 12.70.1 from the original archive and PHP 8.4.24 were used with a test-only mb_split compatibility shim, not distributed. Offline directory checks used simulated database queries and synthetic fixture records; 151 rows rendered, three department groups, profile links and all configured fields checked. Blade compilation passed 90 templates. 124 PHP files in app/routes/config/database/scripts linted successfully. Node syntax check passed. Chromium rendering and main/HR navigation interaction checked with fixture HTML and local CSS/JS (inlined because the environment blocks direct browser navigation). Desktop at 1648px and mobile at 390px checked; mobile table scrolls within its container. HR and Admin regression scripts completed; other suites were attempted within the available execution window. Live MySQL, actual employee photos and full authenticated browser operations are not tested here.

The approved visual concept is implemented using existing Laravel Blade and local CSS/JS, not Filament components. Phase 10 has no Filament or Livewire dependency and no dependency installation/upgrade is attempted for this scoped release. Existing brand artwork, language switch and additional authorized tools are preserved, so the result is not a pixel-identical copy of the generated mockup. Other department pages keep their previous layout.
