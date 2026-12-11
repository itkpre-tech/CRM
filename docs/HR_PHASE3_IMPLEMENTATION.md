# Kings Palace CRM — REMS HR Phase 3

Base: Admin Phase 2.1 Fixed. MySQL remains the primary application database. All previous Admin and other department modules are retained. The HR navigation now exposes Short Visit, Employees, Attendance, Overtime, Approvals and Reports, plus existing employee documents, bulk attendance, import, leave and payroll links. New views retain the CRM theme, not the legacy ASP styling.

## Source trace and implemented behavior

| Legacy REMS source | Source behavior | CRM implementation |
|---|---|---|
| `hr/application-project.aspx.cs` | `tblSVApplication` short visit applications with PersonnelID, type, start/end, reason, file date, status | Daily adjustment requests with employee, date, type, AM/PM/both, remarks, optional corrected time; approval/reopen and audit. A multi-day legacy application can be represented by individual daily requests. |
| `hr/attendance-adjustment-request.asp` and `hr/attendance-adjustment.asp` | Reads `HR_AttendanceAdjustmentType` and `HR_AttendanceAdjustedFor`; writes `HR_AttendanceAdjustment`; whole day expands to AM and PM; history also reads `HR_AdvandAttApproval` | Non-destructive request + CM decision history. Approved period overlays on reports; raw punches and recorded work hours retained. No destructive deletion of previous adjustments. |
| `hr/employees.asp`, `hr/Deptwise.aspx`, `hr/add-employee.asp`, `hr/personnel_details.asp` | Department-specific employee directory and employee profile | Existing department-grouped employee list and profile retained; new personnel fields, linked login with password confirmation, employee code, photos and private files (upload through profile after creating employee). Employee names open individual monthly attendance; profile button remains available. |
| `hr/attendance-management.asp`, `hr/attendance-upload.asp`, `hr/attendance-update.aspx.cs`, `hr/attendance-viewprint*.asp` | Attendance management, import, rebuild/report and print. `attendance-upload.asp` references MS Access `USERINFO.BADGENUMBER` joined to `CHECKINOUT.CHECKTIME` by USERID; old read and DTS invocation are commented out; active code deletes summary and redirects to update. | Existing fingerprint and CSV import retained, optional read-only Access ODBC pull with matching code, range validation and source priority. No summary deletion or source writes. Department monthly / daily reports, print/PDF and monthly CSV export. |
| `hr/report-employee-attendance-bycolors.aspx.cs` | Counts active `HR_AttendanceAdjustmentType` by AM/PM with configured `ColorDisplay` and groups employees by department | Existing CRM color register and daily report with CM adjustment marker. Approved time corrections influence exception flags but not original punches/hours. Approved visits suppress flags for the approved AM/PM period, not automatic conversion of missing/absent to present. |
| `hr/overtimemain.aspx.cs`, `hr/overtime.aspx.cs`, `hr/overtimereport.aspx.cs` | `HR_OvertimeAdjustment` CRUD with employee/date/from/to/location/work/remarks | Overtime register, create/edit/archive, overnight duration, overlap validation, department/employee/month filtering, filtered total duration and printable register. No automatic pay rate calculation. |
| `hr/application-approvals.aspx.cs`, `hr/application-loans.aspx.cs`, `hr/application-loans-paymentplan.aspx.cs`, `hr/application-leave.aspx.cs` | Four categories: loans, leave, payment plan, short visit; original statuses and approvals tied to legacy records. | Four-category approval screen, pending/approve/reject/reopen, audit, dedicated CM permission. Leave uses existing leave_requests. Loan/payment-plan requests do not create loans, change balances or post journal entries; authorized Accounting staff must separately verify/post. Existing active loan required for a payment-plan application. |

### Design assumptions and limits
- Original SQL Server table definitions, reference catalog values and stored views are not complete in the archive. Short visit type catalog (short visit, business visit, time correction), AM/PM/both mapping and single CM decision are explicit replacement policy, not verified legacy IDs or HOD/CM multi-stage approval equivalence. Review the company's actual rules before production use.
- Existing shift rules (08:35–18:00 or 08:35–20:00) are retained. No missing-punch day is presumed absent; no new payroll deductions, overtime payments or leave entitlements are calculated.
- The color report is the CRM monthly register, not an exact reproduction of every legacy AM/PM count/color definition. Old historical records are not migrated from SQL Server by this release.
- Existing generic employee name remains the display field; split names/branch/etc. are optional to preserve existing records. No sensitive sample data is bundled.
- Financial request approvals are a single CM workflow, not the full original multi-level financial approval and posting engine. Existing Accounting loan/repayment controls are retained. There is no automatic disbursement or cross-module handoff.
- Existing biometric device import uses the bundled pyzk script and current environment settings. The original Access connector requires a real, compatible database/DSN; no claim of a live connection or verification against a different Attendance Management System. No automatic polling schedule is installed.

## Upgrade an existing Phase 2.1 installation
1. Back up MySQL (phpMyAdmin export or your existing backup process), `.env`, APP_KEY and storage. Stop Laravel.
2. Extract the full source into a clean directory or carefully replace project files. Preserve `.env`, `storage` and installed vendor dependencies. No vendor folder or real database records are shipped.
3. From PowerShell, run `composer install`, `php artisan optimize:clear`, `php artisan crm:db-check`, `php artisan migrate`, `php artisan migrate:status`, `php artisan view:cache`, `php scripts/check-hr-views.php`, then `php artisan serve --host=127.0.0.1 --port=8000`.
4. Do not run `migrate:fresh`, `db:wipe` or seed an existing installation. The new migration creates `hr_short_visits`, `hr_overtime`, `hr_financial_applications` and adds nullable personnel fields to `employees`.
5. Log in as the administrator and verify HR navigation. For a delegated role, grant appropriate employees/attendance resource permissions, `hr.attendance_import` for pulls/uploads, `hr.cm_approval` for decisions and `hr.financial_applications` for loan/payment plan applications. Leave review additionally needs leave view/edit. Existing owner/admin bypass follows existing CRM behavior. Do not give general staff approval permissions.

## Connect Attendance Management System
See `docs/HR_ATTENDANCE_SYSTEM_SETUP.md` for the source mapping and configuration. Preserve your existing `.env` values for direct device sync.

## Validation and test evidence
- Actual Laravel 12.70.1 compiler used from the original CRM archive: 64 application Blade templates compile and pass PHP lint.
- 85 PHP files under app/config/database migrations/routes/scripts passed syntax lint in the supplied environment (PHP 8.4).
- Prior Admin regression: 10 pages and 15 report views passed with simulated database reads.
- HR: controller/empty/populated fixtures for short visit and overtime and all four approval types; editing/reopen views; monthly color/daily detail fixtures, import and report center; source punch normalization; seven mutation route matches; migration compiled into MySQL DDL without executing it. `artisan route:list --path=hr` lists 25 routes.
- Tests use a dummy PDO connection and synthetic data, never your real database. The test container lacked native mbstring, so an offline test-only shim for mb_split was used; the shim is not shipped. Normal PHP installations must have Laravel's standard required extensions.
- NOT tested: actual MySQL migration/transactions, browser interactions, live device or ODBC reads, role setup on your real DB, file uploads or print output. Do not represent this as a zero-defect or production-certified release.

### Local verification checklist
- Create/edit test employee; click employee name and view monthly colors; profile still opens; department filter works.
- Submit a Short Visit AM request. Before approval, no CM marker. Approve as authorized user; check marker and raw punch preservation. Reopen/edit and approve again. Verify non-authorized role cannot decide.
- Create overtime 18:00–20:30 (150 min), edit, test overlapping entry rejection, overnight record and archive. Print filtered register.
- Submit leave; review and reopen; confirm generic leave form does not change approval status. Submit loan and a payment plan for an existing loan; review without posting accounting entries.
- Import a small CSV with known code, then repeat. Check records, duplicates and manual source priority. Connect the real attendance system, pull a one-day range, compare against the source. Review unmatched codes. Check day/month/employee reports and print in browser.
