# Phase 6 — Assets / REMS migration

Base: Kings_Palace_CRM_MySQL_Marketing_Phase5.zip. The existing Laravel layout, permissions, MySQL connection, and other department source are retained.

## Legacy source analysis and implementation mapping

| REMS source | Intended behavior / database | New CRM |
|---|---|---|
| `assets/asset-management.aspx` and `.aspx.cs` | All Assets, Asset Master, Asset Brands, Asset Details; `GenAssetMaster`, `GenAssetBrands`, `GenAssetDtl`, `GenAssets`; duplicate checks, asset picture and invoice links | Existing `assets` extended, master/brand/detail hierarchy, search/filter, private image upload/view, active flags and safe archive |
| `assets/asset-issuance.aspx.cs` | `AssetIssuance`, `getEmployees`; asset, department, active employee, branch, date, remarks; active status and duplicate active issuance check | `asset_issuances`, locked parent row, current custodian synchronized to existing `assets.assigned_employee_id`, return action, audit. History is retained instead of deleted |
| `assets/asset-disposal.aspx.cs` | `AssetDisposal`, `AssetDisposalTypes`, `GenAssets`; status, date, type, value, remarks; warn when asset is issued | `asset_disposals`, prevent disposal until asset is returned; cancel restores prior asset status, preserve history. Original checks included historical issuance records and original delete used a disposal record ID in an asset update; those behaviors are not copied |
| `assets/asset-reg-insurance.aspx.cs` | `GenAssetRegistration`, `GenAssetInsurance`, `GenAssetInsuranceCompany`; group selection, dates, insurer, insured amount and remarks, one active record per type | `asset_coverages` with separate registration/insurance types; `asset_insurers`; expiry filters, active/inactive, renewal after explicit deactivation |
| `assets/AssetInv.aspx.cs`, `AssetInvDtl.aspx.cs` | `AssetInvoice`, `AssetInvDtl`, `AssetInvCostType`; invoice number, issuer, date, amount, under user, line costs and remarks | `asset_invoices`, `asset_invoice_lines`, integer quantity and decimal money calculation, active/inactive records, separate invoice header and line values |
| `assets/report-assets.aspx.cs`, `report-AssetRegister.aspx.cs`, `report-asset-details.aspx.cs` | `rptAssets`, `vwAssetRegister`; group, employee/department, active status, selected columns; asset register and detail report | Asset register, asset-detail lookup, lifecycle reports, fixed column allowlist, date/status/group/employee filters, CSV and current-page print |
| `assets/invoicereport.aspx.cs`, `invoicereport2.aspx.cs` | `getAssetInvoices`, selected columns | Invoice register and cost details report |

Legacy SQL Server views, production reference tables and database-driven report menu targets are not supplied. The actual shared report destination cannot be certified. The new Assets report center calls the same existing `CallCenterController::index(..., 'reports')` used by Call Centre and Marketing; it also links to Marketing reports when permitted. Call Centre and Marketing link back to Assets reports. Existing Call Centre permission checks, including PBX permission, are unchanged. Asset reports themselves use the existing `assets.view` / `assets.export` permissions (maintenance requires its own permissions too).

## Navigation and data

Assets is now a top-level department (previously merged into Admin Tools). It contains Management, Issuance, Disposal, Registration and Insurance, Reports and retained Asset Maintenance. Existing generic asset index/create/edit/show URLs redirect to the workspace, while legacy direct writes are rejected to prevent bypassing lifecycle safeguards. Existing asset maintenance routes remain unchanged. KPRE-ALIAS can rename the Assets section and the five page labels.

Migration: `database/migrations/2026_12_07_130000_create_rems_assets.php`. Nine new tables: `asset_groups`, `asset_brands`, `asset_details`, `asset_issuances`, `asset_disposals`, `asset_insurers`, `asset_coverages`, `asset_invoices`, `asset_invoice_lines`. The existing `assets` table receives detail ID, branch, description, depreciation/lifetime days, flags and private photo path. Existing assignments become legacy issuance rows with an unknown issue date (NULL), department and branch from current HR records; these values are not certified historical snapshots. Existing records are not reclassified or deleted. A new asset needs basic details; older unclassified assets can remain unclassified.

Permissions: existing assets.view, create, edit, delete, export. Create/edit require view. Return, cancel disposal and deactivate coverage require edit; archiving an asset requires edit and delete and is limited to assets without history. Catalog/insurer/invoice/line records are disabled via their Active checkbox rather than deleted. Existing asset-only roles do not gain Call Centre report rights. Employee references expose only the fields needed for asset custody, not HR salary or identity documents.

## Deliberate replacements and limitations

- Company branch is stored as a text value because an authoritative company-branch master was not found in the new CRM. For issuance, employee department and branch are suggested and checked against existing HR fields. Legacy master-data IDs are not guessed. Asset group/brand/detail references are real foreign keys.
- Disposal types can be maintained under Admin Tools > Master Setup > Asset Disposal Types. If none are active, a replacement list (sale, scrap, donation, write_off, other) is provided. Names up to 100 characters are supported. Original SQL Server lookup values were not available.
- New custody and disposal records start active; explicit return/cancel/deactivate operations preserve their history. Disposal value, depreciation flags/period, purchase cost and invoice records are operational metadata, not automatically posted to Accounting. No statutory depreciation schedule or invoice reconciliation is inferred. Invoice issuer and cost type are recorded as text; quantity is whole units and currency is AED. Invoice header amounts do not automatically reconcile with line totals. New insurance records may remain active after expiry until explicitly deactivated; expired records are labelled and filterable.
- Pictures are saved to `storage/app/private/asset-photos`, available through authenticated asset routes; the inherited backup command includes private storage. No public symlink is required. Existing images from original REMS are not migrated.
- No SQL Server asset business data or master values were imported. Existing CRM MySQL data is retained and extended. Original custom print layouts and financial report calculations are not certified identical. Print covers the displayed page; CSV covers the filtered result set.
- The migration is deliberately forward-only to protect history. Restore a verified pre-migration database/storage backup to roll back. MySQL DDL is not generally transactional; if a migration fails halfway, do not rerun blindly: inspect migration status/schema and restore the backup before retrying. No guarantee of zero runtime errors without live integration testing.

## Upgrade (Windows / XAMPP)

1. Stop Laravel. Back up the existing MySQL database and all of storage, including private documents. Preserve `.env` and its existing APP_KEY. Extract the ZIP into a fresh folder and copy the preserved `.env` and storage data into it (or update the existing source without overwriting them). Do not copy any test caches. Do not use `migrate:fresh`, `db:seed`, or `key:generate` on the existing system.
2. Run `composer install`, `php artisan optimize:clear`, `php artisan crm:db-check`.
3. Run `php artisan migrate`, then `php artisan migrate:status`.
4. Run `php artisan view:cache`, then `php scripts/check-assets-views.php` (offline, does not write to the real database).
5. Start `php artisan serve --host=127.0.0.1 --port=8000`, log in and select Assets.

## Live acceptance checklist (use a staging database with test employees/assets)

- Create an asset group, brand and details. Create asset with unique reference, serial, purchase date, AED price and branch; edit description; upload and view JPEG/PNG/WebP picture; deny access to a role without assets.view. Verify duplicate code rejected and invalid image rejected.
- Verify pre-existing asset assignment still appears in issuance history, date is unknown, and employee is shown in the register. Issue a new asset to an active HR employee, confirm `assigned_employee_id` updates, and attempt a second issue (must fail). Edit remarks without changing employee, return, then issue to another employee. Check chronology and audit rows.
- Attempt disposal while issued (must fail); return; dispose; verify disposed status, cannot issue, then cancel disposal and verify previous status restored. Reject date before purchase or return.
- Create insurer, registration and insurance; reject reversed dates and second active coverage; deactivate and renew; verify expired status filter. Select group and confirm asset selection changes.
- Add invoice header and line, verify quantity × unit price, inactive flags, and separate header amount. Check CSV injection protection on text beginning with `=`. Verify asset/employee/date filters and current page print. Confirm Marketing and Call Centre shared reports match for same filters, and denied for asset-only roles.
- Verify generic old asset write URLs cannot bypass custody. Verify maintenance remains available. Verify previous Admin, HR, Call Centre, Marketing routes and functionality. Test concurrent issue requests against MySQL (only one should succeed).

## Verification performed in this environment

- Actual Laravel 12.70.1 Blade compiler: 75/75 application views compiled and PHP-linted.
- 11 management/lifecycle subpages and 9 asset report views: controller-generated empty states and populated fixture renders, plus edit and historical-state branches.
- All 10 shared Call Centre reports: same query and bindings compared to Call Centre entry point.
- Validations, integer-cent arithmetic, permissions, legacy direct-write protection, route matching and MySQL migration SQL compilation (including existing custody backfill) passed.
- Existing Admin and Marketing regression scripts completed. The longer HR and Call Centre reruns were interrupted by the environment before completion; partial HR rendering checks passed. Earlier Phase 5 results are not a new certification of those departments.
- PHP CLI lacks MySQL PDO and mbstring here; offline tests used the installed Laravel vendor from the previous build and a test-only mb_split fallback. Neither vendor nor fallback is shipped. Live MySQL DDL execution, transactions/concurrency, actual image upload and browser print remain unverified.

## Changed files

- `app/Support/Assets.php` (new)
- `app/Http/Controllers/AssetsController.php` (new)
- `database/migrations/2026_12_07_130000_create_rems_assets.php` (new)
- `resources/views/crm/assets/index.blade.php` (new)
- `scripts/check-assets-views.php` (new)
- `app/Http/Controllers/ResourceController.php` (legacy asset route safeguards)
- `app/Support/RemsAdmin.php` (aliases and disposal master)
- `routes/web.php` (asset workspace)
- `resources/views/crm/layout.blade.php` (new department)
- `resources/views/crm/call-center/index.blade.php` (shared report entry)
- `resources/views/crm/marketing/index.blade.php` (report link)
- `docs/ASSETS_PHASE6.md` (this guide)
