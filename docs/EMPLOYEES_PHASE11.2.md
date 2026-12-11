# Phase 11.2 — Employees navigation and shared warning update

Based on Phase 11 with the shared temporary-password banner removal from Phase 11.1.

- The temporary-password notice and its per-render password hash check are removed from the shared layout. Authentication, password changes, roles and permissions are unchanged. Change any initial password before production use.
- Dashboard and all 13 configured departments render directly in the main navigation for an owner. Other users see only authorized departments, as before. The main More dropdown is removed; the additional HR tools disclosure and account menu remain available.
- The Employees main navigation uses the existing normal CRM department background `#51122e`. The secondary bar uses a 50% white tint, `#a88997`. Both active navigation levels use the same gold `#dfb65f` and dark text `#32101a`.
- The centered department navigation wraps as needed at narrower viewport widths. On typical desktop widths the brand/account row precedes the full-width department row; the centered sub-navigation follows it. No department is hidden for space reasons.
- Existing employee table, filters, profile links and all other page themes are retained. The stylesheet version is bumped to prevent stale CSS.

Changed files (relative to Phase 11): `resources/views/crm/layout.blade.php`, `public/assets/css/employees-phase11.css`, `scripts/check-employees-views.php`, and the Phase 11.1/11.2 documentation.

Verification: actual Laravel Blade compilation/lint passed for 90 views. Employees offline suite passed, including all 151 fixture records, grouped display, filters, profile fields, permission restriction, all 13 direct department controls, and absence of password banner. Chromium rendered the local fixture with actual inline styles/scripts (external resources blocked); all department controls visible, exact computed colors match, department switching and HR overflow work, no JS errors, no document-width overflow at 1920, 1648, 1366, 1024 or 390 pixels. Live MySQL and full departmental regression suites were not rerun. Test-only mb_split compatibility shim and installed vendor dependencies are excluded from the archive.

Upgrade: replace source, retain `.env`, `APP_KEY`, `storage/`, `vendor/` and MySQL database. Run `php artisan optimize:clear`, `php artisan view:cache`, then `php scripts/check-employees-views.php` if desired. Restart the server and hard-refresh the browser. No migration or dependency change.
