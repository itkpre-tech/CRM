# Phase 11.3 — Navigation and employee HR workflows

Base: Phase 11.2. No database schema changes or new Composer dependencies.

## Changes
- Shared navigation uses dark burgundy #51122e, secondary burgundy #651e3d and gold #dfb65f for both selection states. Main and secondary navigation links stay in a single horizontal row; smaller displays scroll horizontally without wrapping or overflow menus. The logo/account utility line remains separate where space is limited.
- HR navigation now contains Employees, Attendance and Reports only, subject to existing permissions. Removed the three-dot HR dropdown. Short Visit, Overtime and Approvals open from Employee Details, with the selected employee ID. Workflow pages include a return-to-profile link and Reset retains the selected employee. Authorized users can still use the existing workflow filters to change employee.
- Attendance upload and bulk attendance remain on Attendance; document/expiry overview, leave and payroll links remain available from Reports with their existing permissions. Overtime and Short Visit reporting registers remain in Reports. Payroll-only users can open the report navigation landing page but gain no additional data permissions.
- Removed accidentally duplicated Tools and Selling quick-search entries from the department bar; these remain in global quick search.
- Existing Employees table and global removal of the temporary-password banner retained.

## Upgrade
Back up the project and MySQL database. Extract the source into the existing project, preserving .env, APP_KEY, vendor, storage and the database. Run `php artisan optimize:clear`, `php artisan view:cache`, then restart Laravel and hard-refresh the browser. No migrations, seeders or key regeneration required.

## Verification
- 90 Blade templates compiled and linted using Laravel 12.70.1.
- Employees suite: 151 fixture records, department grouping, profile access, all three employee-scoped links, three HR navigation links, no dropdown, viewer creation restriction.
- HR suite: all three workflow employee query scopes and back/reset links, four approval types, attendance and reports.
- All ten departmental offline suites passed independently: Admin, HR, Call Centre, Marketing, Assets, Installments, Complaints, Selling, Tools, Employees.
- Chromium fixture checks at 1920, 1648, 1366, 1024 and 390px: 14 direct main destinations, no wrapping, centered HR links, active colors, scrolling long Tools navigation, department switching and employee-specific links. Desktop widths tested down to 1366 fit all main destinations; 1024 and 390 scroll horizontally. No JavaScript errors observed in these fixture checks. Tests use simulated records and inlined local CSS/JS, not a live authenticated application.
- PHP syntax checks for modified controller and test files.
- Test environment lacks PDO MySQL and native mbstring; offline testing used the existing test-only mb_split compatibility helper outside the shipped source. Live database and external service operations were not tested.

## Files changed
- app/Http/Controllers/HrReportsController.php
- resources/views/crm/layout.blade.php
- resources/views/crm/hr/employees/hr-nav.blade.php
- resources/views/crm/resource/show.blade.php
- resources/views/crm/hr/attendance-monthly.blade.php
- resources/views/crm/hr/rems-workflow.blade.php
- resources/views/crm/hr/reports/index.blade.php
- public/assets/css/employees-phase11.css
- public/assets/css/navigation-phase11.css (new)
- public/assets/js/employees-phase11.js
- scripts/check-employees-views.php
- scripts/check-hr-views.php
