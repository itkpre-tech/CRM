# REMS Admin implementation — Phase 2

## Installation (existing MySQL CRM)
Back up the database and storage/app/private. Stop the app, preserve the existing `.env` (especially APP_KEY) and storage data, then overlay the updated source. Do not overwrite your database, run migrate:fresh, or seed again. PHP 8.2+ and Composer are required, with Laravel-required extensions including pdo_mysql and mbstring. In the project directory:

```sh
composer install
php artisan optimize:clear
php artisan crm:db-check
php artisan migrate
php artisan migrate:status
php artisan serve --host=127.0.0.1 --port=8000
```

Sign in as an existing owner/admin and open Admin Tools. For a new installation follow `CRM_MySQL_Setup.md` in docs. The new migration adds eight tables; it does not replace existing tables or seed any business data. Existing roles and permissions remain unchanged. Existing department reports stay separate from the new Admin Reports. The public RSS endpoint is disabled unless explicitly configured and enabled.

## Source trace and scope

| Feature | Original source and flow | Implemented and differences |
|---|---|---|
| KPRE-ALIAS | `UserControls/MainMenu.ascx.cs` calls `spGetMenus` and `spGetMenuDetails` to obtain database-configured navigation. `admin/modulecategoryMngt.asp`, `module_edit.asp`, `modulecategory_edit.asp`, `modulesubcategory_edit.asp` read/write `GenModuleLables` aliases and descriptions. The exact KPRE-ALIAS menu target is not in the supplied files. | Alternative labels for existing visible top-level departments, generic subnavigation resources (excluding custom HR links), and the new Admin links; add/edit/delete/deactivate; description tooltip; stable routes and permissions. Does not implement arbitrary executable page management or legacy IDs. |
| Master Setup | `admin/index.aspx.cs` reads `getAdminSettings`; `MasterTables.html`, `GenDefinitionForm*.asp` list master definitions. `settings-company.aspx`, `settings-email.aspx`, `settings-sms.aspx`, `settings-hr.aspx`, `settings-accounts.aspx`, `SecuritySetting.aspx`, `reports-management.aspx` are separate functions. | Definition register with 29 categories and existing user/security/audit/operations/document/report/client shortcuts. Existing dropdowns are not yet dynamically driven by these records. Company/email/SMS/HR/accounts settings, hierarchy management and individual report grants are not ported in this release. |
| Developers | `admin/GenDeveloper-Main.aspx.cs` reads/writes `GenDeveloper`, name/country/description/website/status. | Validated CRUD, unique developer name, restrict deletion if linked to project. Country is text, not a legacy lookup ID. |
| Projects | `admin/GenProjects-Main.aspx.cs` uses `getGenProjects`, `GenProjects`, `GenProjectImages`, geographic lookups. | CRUD, developer FK, availability and date, location fields, flags, remarks, private image uploads/download/delete. Geographic fields are text; no cascading legacy lookup or default-image ordering. Not linked to existing CRM property records yet. |
| Policies & Procedures | `admin/Policies.html` links MIS and HR materials. | Private upload/download/delete library. Old documents are not preloaded; upload approved current policies. |
| User Manual | `admin/UserManual.html` and `admin/UserManual/UserManual.html` link legacy Flash tutorials. | Admin quick guide and private document library; Flash not reproduced, full department manuals not rewritten. |
| System Errors | `tools/SystemExceptions.aspx(.cs)` filters `SystemExceptions` by date, error, user, page, IP. | Automatic capture of reportable Laravel exceptions; date/user/page/IP/type filters, database error flag, resolve/reopen. Redacted generic error messages and route patterns rather than raw stack traces, SQL or secret-bearing messages. Native Laravel logs remain the fallback, notably if DB is offline. No historical SQL Server error import. |
| RSS Settings | `tools/RssSettings.aspx.cs` reads/updates singleton `RssSettings` including author, channel details, email fields, templates, `FetchingSQL`, Active. `App_Code/RssGenerator/BaseCode.cs` builds XML from query results and legacy tokens. | MySQL singleton upsert, explicit enabled switch, validated templates, safe public RSS 2.0 output. Fixed allowlisted query replaces editable SQL. Eight supported tokens corresponding to CRM property columns; unavailable legacy fields (bedrooms/bathrooms etc.) not fabricated. Feed capped to 200 recent eligible published items. Item URL template must be set to a real external listing page. |
| RSS Properties | `tools/RssProperties.aspx.cs` inserts/deletes `RssProperties(PID,AddingDate,AddedBy)`, including bulk operations, with filters. | Selection, filters, single/bulk publish and unpublish, actor/time audit, duplicate protection. CRM only allows available non-archived property records. Legacy PM/parent/dept flags have no exact counterpart; filters by property type, submitter, date, reference/title. Published records that become unavailable are excluded from feed. |
| Reports | `admin/reports-main.html` lists general and custom reports using `href="#"`; `admin/index.aspx.cs` also builds links from SQL Server view `getAdminSettings`. | 15 actual CRM registers with date range, pagination and formula-safe CSV export, links to existing HR/Accounts/department reports. Payroll filters use YYYY-MM. Legacy custom report builder, call charges, partnership agreement, internal communications and exact financial/report formulas are not implemented. |

The SQL Server menu tables, views and stored procedures are not provided in executable database form, so exact original menu behavior and financial reconciliation cannot be certified. This package is an incremental source implementation, not a verified full REMS parity release.

## Acceptance checklist on XAMPP/MySQL
- [ ] Run all migrations; confirm new tables in phpMyAdmin; verify existing counts unchanged.
- [ ] Owner/admin sees ten links in Admin Tools, staff cannot access new endpoints directly (403); unauthenticated requests redirect to login.
- [ ] Alias a navigation item, reload, verify display changes, deactivate/delete and verify default is restored.
- [ ] Add/edit developer and project, test duplicate validation, linked developer deletion protection, upload/download/delete image.
- [ ] Add/edit/delete master definition; upload/download/delete an approved policy/manual; reject invalid files.
- [ ] In a disposable local test environment trigger a reportable exception; verify System Errors captures it without secret data; filter, resolve, reopen. Do not deliberately trigger faults in production.
- [ ] Set valid RSS channel fields and public item URL template; confirm disabled feed returns 404. Enable, publish available test property, parse feed XML, verify only selected public fields appear; unpublish and verify item disappears. Reject unavailable properties and unknown tokens. Disable feed again if not intended for public use.
- [ ] Run every report, filter date range, compare rows to database, export CSV; test formula-like values and empty results.
- [ ] Run existing department smoke tests and test backup/restore before deployment.

## Changed files
- `app/Http/Controllers/RemsAdminController.php` (new)
- `app/Support/RemsAdmin.php` (new)
- `app/Services/RemsErrorRecorder.php` (new)
- `database/migrations/2026_12_07_000001_create_rems_admin.php` (new)
- `resources/views/crm/rems-admin/index.blade.php` (new)
- `resources/views/crm/rems-admin/files.blade.php` (new)
- `resources/views/crm/layout.blade.php` (updated navigation)
- `routes/web.php` (new routes)
- `bootstrap/app.php` (exception capture)
- `docs/REMS_ADMIN_PHASE2.md` (this document)

## Verification performed
PHP syntax checks passed for 83 source/config/migration/route PHP files. The 15 report column definitions were statically checked against the CRM resource and migration definitions. Blade interpolation expressions were checked separately (not a full Laravel Blade compile). No Composer/vendor, MySQL server, pdo_mysql, mbstring or DOM extensions are present in the execution environment; live migration, Blade compilation, HTTP, permission, upload and feed integration tests remain pending. No existing data or credentials included.
