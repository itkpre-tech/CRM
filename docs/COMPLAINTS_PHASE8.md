# CRM Phase 8 — Complaints

## Legacy source trace
The exact inspected source is `Rems2020.rar`; the implementation base is the Phase 7 Installments source ZIP.

| Legacy feature | Source | Data and intended operation | CRM implementation |
|---|---|---|---|
| Add Project | `property_management/AddProject.aspx` | Page actually binds `ComplaintInvoice.aspx.cs` and contains invoice controls; not a reliable independent project workflow | Project creation shortcut, shared with New Project |
| New Project | `NewProject.aspx`, `CreateProject.aspx.cs` | INSERT into `MaintenanceProject`; project number, quotation, name, site, location, estimated dates, client, details, submitted by. Legacy INSERT has @ProjectNo without a matching parameter in handler; inconsistent form bindings and redirect | Validated creation against existing `medco_projects`, unique code and date ordering |
| Create Project / Projects | `CreateProject.aspx`, `Searchproject.aspx`, `searchproject.aspx.cs` | `MaintenanceProjectView` listing and filters; links to `property_management/1AddProjectDetails.aspx`; original deletion is physical | Creation shortcut plus project register, search/filter, edit, detail, print/export; use cancelled status to retain history. Existing Medco task and overhead functions are reused. Exact database-driven menu mapping unavailable |
| Project costing | `property_management/AddProjectDetails.aspx.cs`, `ViewprintProjectSummary.asp` | `MedcoLaborDailyAttendance`, `ProjectMaintenanceParts`; hours and parts with BasicPay / 30 / 9 labour costing; legacy HR adjustment type 6 | Same existing Medco project and costing tables, details and links to existing overhead workspace. Existing overhead permissions and HR side effects are retained, not independently redesigned |
| Complaints | `property_management/AddComplaints.aspx.cs`, `Complaints.aspx.cs`, `EditComplaints.aspx.cs`, `CloseComplaints.aspx.cs` | `PM_Property_Complaint`, `PM_Complaint_Asign`, `PM_TenancyContract`, property/unit/tenant, AMC, priority, category, closure, staff assignment, job/LPO/bill, cost and payer | Existing `complaints` table extended, common area or unit, validated active lease/contact, multi-employee assignment, start/close/reopen, follow-up history, linked work orders, audited archive |
| Pictures and CRM report | `ComplaintPicturesBefore.aspx.cs`, `ComplaintPicturesAfter.aspx.cs`, `CRMComplaintReport.aspx.cs` (under `property_management`) | Legacy uploads table and CRMReport/CRMReportDate | Private before/after uploads; timestamped CRM feedback entries; download access restricted to authorized complaint viewers |
| Complaint Invoice | `property_management/ComplaintInvoice.aspx.cs`, `ComplaintsInvoicing.aspx.cs` | `PMInvoiceDtls`, `PM_Property_Complaint` invoice fields, administration charges, discount and Received flag | Immutable issued maintenance invoice and lines, exact fils arithmetic, fixed/percent adjustments, controlled void, individually recorded received/not received status and audit reason; print and CSV. No Accounting posting |
| Expenses | `property_management/AddExpense.aspx.cs`, `Expenses.aspx.cs`, `ExpensesDetails.aspx.cs` | `PM_Expenses`: parent/child property, name, type, date, amount, description, saved by | Existing `expenses` register, maintenance category, optional complaint association, pending edits/cancellation; Accounting maintains approval/payment status |

## Upgrade (existing Windows/XAMPP installation)
Back up MySQL and the entire current project, including `.env`, `APP_KEY` and `storage/app/private`. Extract the ZIP in a new directory and transfer the source changes (or replace the old directory after restoring those settings and storage). This is a source-only ZIP: Composer dependencies are installed locally from the existing lock file. Do not run `migrate:fresh`, `db:seed` or `key:generate` on existing data.

```powershell
composer install
php artisan optimize:clear
php artisan crm:db-check
php artisan migrate
php artisan migrate:status
php artisan view:cache
php scripts/check-complaints-views.php
php artisan serve --host=127.0.0.1 --port=8000
```

Open `/complaints/complaints`. New migration: `2026_12_07_150000_create_rems_complaints.php`. The old database is not replaced. The migration adds five tables and extends `complaints`, `medco_projects`, `expenses`. Existing complaint tickets may lack an explicit parent property; their unit's property is used for editing/filtering. Existing assignments remain displayed using the previous assigned employee field until changed through the new form.

## Authorization
Owners/admins have all links. Custom roles: `complaints.view/create/edit/delete/export` for complaint intake; `medco_projects.view/create/edit/export` for project actions; `accounting.medco_overhead_view/manage/export` for costing; `complaints.invoice_view`, `complaints.invoice_manage`, `complaints.invoice_receive` for invoice view, issue/void, and status recording; `expenses.view/create/edit/delete/export` plus `complaints.view` for expenses. Grant only what a role needs. Invoice status is not a payment or journal entry. A role with Complaints access can see the minimal property, tenant, lease and employee reference data required for intake; it does not receive full HR profile access.

## Changed files
- `app/Http/Controllers/ComplaintsController.php`, `app/Support/Complaints.php`
- `database/migrations/2026_12_07_150000_create_rems_complaints.php`
- `resources/views/crm/complaints/{index,projects,tickets,invoices,expenses}.blade.php`
- `routes/web.php`, `resources/views/crm/layout.blade.php`, `app/Models/User.php`, `app/Support/AccessCatalog.php`, `app/Support/RemsAdmin.php`
- `app/Http/Controllers/ResourceController.php`, `app/Services/CrmSync.php` (generic ticket write protection, related work-order safeguards, linked maintenance expense protection, project archive guard)
- `scripts/check-complaints-views.php`, this guide

## Verification and limitations
Offline tests use actual Laravel Blade and MySQL grammar with simulated query execution; no live MySQL server or PDO MySQL driver is available in the build environment. PHP mbstring was absent there, so a temporary test-only compatibility shim for `mb_split` was used; it is not in the ZIP. No live database changes or file uploads were performed. PHP syntax and template rendering are not end-to-end transaction tests.

The legacy source does not provide the complete SQL Server lookup catalog, menu configuration, reports/views or official invoicing/ledger mappings. Add Project and Create Project are intentionally consolidated onto the same maintenance project register instead of copying broken or duplicate legacy screens. Create Project, New Project and Add Project offer the same form. No separate project billing system, automatic tenant SMS, bulk invoice status update, exact legacy print template, VAT determination, or Accounting posting/reversal is claimed. Invoice receipt status is individual, informational and audited; actual settlement must be independently reconciled by Accounting. Project costing reuses inherited Medco functionality rather than claiming a full new costing or HR parity implementation. Complaint type options are suggested from Master Setup and can be entered manually. Existing old complaint records, invoice data not present in CRM, and REMS SQL Server history are not automatically migrated.

## Local acceptance checklist
- Back up then apply migration on a test copy first. Verify all seven routes as administrator; test limited viewer and dedicated invoice roles.
- Create project, verify it appears in Medco and vice versa; enter labour/materials via existing overhead workspace and verify summaries. Confirm HR adjustment effects with HR before production use.
- Create common-area and unit complaint; try wrong property/unit and lease/tenant, verify validation. Assign multiple employees, follow up, create work order, close, reopen, archive an unlinked ticket. Check work order and dashboard status synchronization.
- Upload JPEG/PNG/WebP in each stage, check unauthorized download returns 403; ensure storage backup contains files.
- Close complaint, create invoice with fractional quantity and fixed/percent charges, verify exact amounts and printed output. Try duplicate invoice and concurrent submissions. Record received status only after verified external payment; reset with reason, void and reissue as needed. Check that no Accounting entry was silently made.
- Create linked expense, verify it is visible in Accounting, try mismatched unit/complaint, then approve/pay in Accounting; verify Complaints can no longer change the paid record. Verify concurrent cancellation/update tests.
- Run six earlier regression scripts and this release's tests. Verify any live integrations independently before using real financial records.
