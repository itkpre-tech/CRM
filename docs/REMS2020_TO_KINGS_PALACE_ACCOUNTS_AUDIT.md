# REMS 2020 → Kings Palace CRM: Accounts Department Audit

Audit basis: the two uploaded RAR archives, inspected after extraction. This document distinguishes what is present in the source files from what is already implemented in the target CRM. It is an implementation crosswalk, not a claim that every legacy workflow has been ported.

## 1. Project comparison

| Area | REMS 2020 | Kings Palace CRM |
|---|---|---|
| Runtime | Legacy ASP.NET Web Forms (`.aspx` / `.aspx.cs`) plus classic ASP (`.asp`) and C# code-behind | Laravel 12 / PHP 8.2+, Blade views, route/controller architecture |
| Size in supplied archive | 2,381 extracted files | 9,810 extracted files including dependencies and Python support files |
| Persistence | Legacy `Dbs` data access, SQL Server-style queries/views, `GenCompId` company scoping | Laravel migrations and configurable SQLite/MySQL; generic CRM resources and dedicated accounting tables |
| Identity / authorization | `GenUsers`, session-based identity, `KPPage`, user type, department, position grade and `AccGrade` checks are visible in the Accounts code | Authenticated Laravel users, `crm.access` middleware, resource permissions, fine-grained roles and per-user permission overrides |
| UI organization | Large collection of separate departmental Web Forms and classic ASP pages | Unified bilingual (English/Arabic) CRM shell and department navigation |
| Existing accounting capability | Deal/commission workflow, cheque/PDC screens, payroll and accounting reports | Chart of accounts, invoices, receipts, expenses, journal entries, instalments, petty cash, leasing commissions, PDC register, trial balance, receivables ageing and monthly reports |

The projects are not framework-compatible. Copying `.aspx`, `.cs`, `.asp`, old DLLs or Web Forms configuration into Laravel would not port their behavior and could expose legacy database credentials or unsafe SQL patterns. The appropriate migration unit is each business workflow: data model, validation, authorization, audit trail, UI, reporting and tests.

## 2. REMS 2020 Accounts inventory found in the archive

### A. Property / sales deal workflow
- Deal list and navigation: `accounts/deal-main.aspx` and `accounts/1deal-main.aspx`
- Deal creation and editing: `accounts/deal-add.aspx`, `accounts/deal-addt.aspx`, `accounts/deal-edit.aspx`
- HOD review: `accounts/deal-approval-hod.aspx`
- Accounts review: `accounts/deal-approval-accounts.aspx`
- Deal print / approval print: `accounts/deal-print.aspx`, `accounts/deal-print-hod.aspx`
- Commission payment processing: `accounts/deal-commission-payment.aspx`
- Commission setup / assignment: `accounts/commission-assignment.aspx`, `accounts/report-setup-comm-list.aspx`
- Deal receivables and deal reports: `accounts/report-deal-receivables.aspx`, `accounts/report-deal-details.aspx`, `accounts/report-deal-employees.aspx`, `accounts/report-deal-property-details.aspx`, `accounts/report-deal-property-summary.aspx`
- Department/property/sales summaries: `accounts/report-dept-deal-property-summary.aspx`, `accounts/report-dept-deal-property-summary-others.aspx`, `accounts/report-department-properties.aspx`, `accounts/report-property-sales.aspx`, `accounts/report-sales-summary.aspx`, `accounts/report-sales-summary-details.aspx`
- Client / employee and commission reports: `accounts/report-client-details.aspx`, `accounts/report-client-employees.aspx`, `accounts/report-property-employees.aspx`, `accounts/report-commissionslip.aspx`, `accounts/report-commission-payment-staff.aspx`, `accounts/report-commission-payment-others.aspx`, `accounts/report-comp-earning.aspx`

### B. Services and maintenance-related approvals / charges
- Service work queue and setup: `accounts/services-main.aspx`, `accounts/service-add.aspx`, `accounts/service-edit.aspx`
- Approval workflow: `accounts/service-approval.aspx`
- Staff / HOD printouts: `accounts/services-print-staff.aspx`, `accounts/services-print-hod.aspx`
- Processing endpoint: `accounts/process.aspx`
- Complaint / maintenance invoice reporting also appears in `accounts/report-invoice-maintenance-complaints.aspx` and related property-management invoice pages.

### C. Cheques and PDC
- PDC register: `accounts/PDC.aspx`
- Cheque entry and details: `accounts/cheqEntery.asp`, `accounts/cheqsDetail.asp`
- Copy / print / save flows: `accounts/cheqCopy.asp`, `accounts/ChequePrinting.asp`, `accounts/print_cheq.asp`, `accounts/ChqSaved.asp`, `accounts/newcheqs.asp`
- PDC reporting: `accounts/report-for-pdc.aspx`

### D. Payroll, salary and employee financial records
- Salary settings: `accounts/SalarySettings.asp`
- Payroll deduction entry: `accounts/payroll-deduct-add.aspx`
- Basic pay details and maintenance: `accounts/personnelbasicpaydetail.asp`, `accounts/personnelbasicpaydetailmaintenance.asp`
- Payroll / payslip / loan reporting: `accounts/report-payroll-summary.aspx`, `accounts/report-payslip.aspx`, `accounts/report-loans.aspx`

### E. Business periods and other reports / utilities
- Business period report: `accounts/report-business-period.aspx`
- Other services and utilities: `accounts/report-other-services.aspx`, `accounts/utilities.asp`
- SMS settings and messaging: `accounts/settings-sms.aspx`, `accounts/send-mail-sms.asp`
- The source also contains `admin/settings-accounts.aspx`, which is an administrative account-settings page, not the same thing as the Accounts department workflow.

The inventory above is based on file presence and the code-behind inspected in the archive. A page's presence does not by itself prove that its feature was enabled in production, that all referenced stored procedures/views are present, or that the page's security checks are complete.

## 3. Existing Kings Palace CRM Accounts capability

### Core financial resources already defined
- Chart of Accounts (`accounts`)
- Customer invoices (`invoices`)
- Receipts and payments (`payments`)
- General expenses (`expenses`)
- General ledger entries (`journal_entries`)
- Instalment schedules (`installments`)
- Payroll register (`payroll`)

### Dedicated accounting workflows already implemented
- Accounting Control Center at `/accounting/workspace`
- Trial balance at `/accounting/trial-balance`
- Receivables ageing at `/accounting/receivables`
- Monthly accounting reports at `/accounting/finance-reports`
- Petty cash funds, transactions, receipts, approvals / rejections and ledger posting at `/accounting/petty-cash`
- Leasing commission deal submission, review, invoice generation and employee payout at `/leasing/deals`
- PDC cheque register, status transitions, history and CSV export at `/accounting/pdc`

### Existing controls / safeguards found in CRM
- Authenticated route group with `auth` and `crm.access` middleware
- Resource-level view/create/edit/delete/export permission keys
- Dedicated accounting permission keys for PDC, petty cash, reports and commission approval / payout
- Role presets, user role assignment and permission overrides
- Transactional accounting operations, duplicate-cheque checks, PDC event history, petty cash approval controls and audit log writes in dedicated workflows
- CRM's PDC controller explicitly states that clearing a PDC cheque does not itself post an invoice receipt. This separation is important and should remain.
- The Accountant starter role is expanded by the included migration to include the dedicated PDC, petty cash and leasing commission permissions. No user is automatically assigned that role; existing custom roles are not changed.

## 4. Work performed in this Accounts-first CRM package

1. Kept the existing Kings Palace CRM application and its existing departments / routes / resources intact.
2. Expanded the Accounting Control Center so it exposes the General Ledger Entries and Instalment Schedule links when the signed-in user has the corresponding resource permission.
3. Corrected the Accounts workspace navigation so invoices, receipts and expenses are shown according to their own resource permissions rather than requiring the separate financial-reports permission.
4. Added a forward migration that augments only the built-in `Accountant` role with PDC, petty cash and leasing commission workflow permissions. It does not reassign users, overwrite other roles, or delete any existing permission.
5. Replaced the archived local `.env` with a clean `.env.example` template and excluded local databases, database backups, real `.env`, logs, caches and uploaded storage data from the source ZIP. The uploaded archive contained named user accounts and a local test password; those should not be redistributed in a source-code package.

## 5. Remaining REMS Accounts workflows to port

These are identified gaps, not silently claimed as completed:

| Legacy workflow | CRM starting point | Porting work still needed |
|---|---|---|
| HOD + Accounts deal approval stages | Leasing Deals | Confirm whether separate HOD and Accounts approval stages are required; add stage-specific permissions, review history and printable approval sheet if business rules require them |
| Commission structures / target tiers | Leasing Deals commission rate and employee share | Add reusable commission plans, effective dates, tier/target rules, assignment history and recalculation controls after the legacy rules are confirmed |
| Commission payment allocation to staff and “others” | Leasing Deals payout | Confirm all recipient categories, split rules, partial payouts, reversals and report formats; add recipient-level allocation ledger |
| Service add/edit/approval workflow | Work Orders, Expenses, Invoices | Confirm whether this means maintenance jobs, third-party services, brokerage services or all three; define service billing and approval lifecycle |
| Cheque printing / cheque book / issue register | PDC register | PDC is not the same as company-issued cheque management. Add a separate issued-cheque / bank-payment register if the business still uses this workflow |
| Salary settings, deductions and loan deductions | HR Employees / Payroll | Add controlled salary components, recurring deductions, loan schedules, settlement and payslip rules after HR/payroll policy confirmation |
| Business-period open/close | CRM reporting period filters | Add period master, open/closed state, period locking, posting-date validation and authorized reopen audit |
| Legacy report suite | Finance Reports, Trial Balance, Ageing | Rebuild each required report against normalized CRM tables with date/company/department/employee filters and CSV/PDF output |

## 6. Important migration / accounting cautions

- The supplied REMS archive contains code-behind queries that concatenate values into SQL strings. Those must be rewritten with Laravel validation and parameterized query builder operations; do not transplant the old SQL literally.
- REMS uses company identifiers and old user grades. The exact production mapping of `AccGrade`, user type, department and position grade needs the legacy database schema / role matrix. It cannot be safely inferred from the code snippets alone.
- Do not import old financial balances or transactions until account codes, opening balances, tax treatment, posting rules and duplicate keys have been reconciled.
- CRM's journal posting logic and dedicated workflow controllers should remain the single source of truth for financial posting. A report, cheque status change or approval screen must not create duplicate postings.
- The package intentionally excludes live database contents and `.env` secrets. Preserve your current production `.env` and database separately before deployment.
- Run migrations only after taking a database backup and testing on a copy first. Do not run `migrate:fresh` against an existing CRM.

## 7. Package verification performed

- PHP syntax checks passed for the modified `DatabaseSeeder.php` and the new Accountant-permissions migration.
- Laravel route registration passed; the accounting route group is registered (16 accounting routes listed by the route command).
- The updated Accounting Control Center Blade template compiled successfully and the compiled PHP passed `php -l`.
- Full database migration / authenticated end-to-end tests were not run in this packaging environment because the PHP runtime lacks the `pdo_sqlite` and `DOM` extensions. Run the migrations and acceptance checks in the intended PHP environment against a fresh test database / backup copy before production.

## 8. Suggested acceptance checks before production

- Assign Accountant, read-only, leasing-agent and HR roles to test users and verify both allowed and denied actions.
- Test invoice creation, partial receipt, balance calculation, expense approval / posting, journal balance and trial balance.
- Test petty cash funding, expenses, return, insufficient balance rejection, approval separation and receipt download.
- Test every PDC status transition, duplicate prevention, export and event history; confirm status changes do not create receipts.
- Test leasing commission submission, duplicate lease prevention, approval, invoice generation, collection and payout.
- Confirm all reports reconcile to source transactions and honor date filters and permissions.
- Confirm backups, restore procedure, SSL, production `.env`, strong owner password and company tax configuration.

## 9. Accounts migration build V24 — additional Laravel-native workflows

The current package adds the following screens, migrations and permission keys on top of the existing CRM accounting capabilities:

- Business periods: create periods, list them, export CSV and close an open period. `CrmLedger::post()` now checks the period calendar when at least one period has been configured: postings must fall inside an open period. If no period has been configured, existing CRM posting behavior remains unchanged.
- Commission structures: create sales/leasing/other commission plans with effective dates, fixed or percentage settings, application timing and JSON target tiers.
- Commission allocations: create employee / other-recipient allocations linked optionally to a CRM leasing deal and commission plan; pending allocations can be approved/rejected with a review record.
- Deal approval stages: separate HOD and Accounts review records. Accounts review is blocked until HOD approval. Final CRM commission invoice/journal approval is blocked until both stages are approved. HOD and Accounts stage permissions are separate.
- Issued cheques: separate from incoming PDC; issue register, unique bank + cheque number, status lifecycle (issued/presented/cleared/bounced/void), CSV export and printable accounting issue record.
- Salary settings: recurring salary components (earnings, allowances and deductions) with effective dates.
- Payroll adjustments: additions/deductions with approval/rejection and period dates.
- Employee loans: principal, current balance, scheduled monthly deduction and first deduction date.
- Other services: service transaction intake, employee/client/payer details, share allocations stored as structured JSON, approval/rejection and CSV export.
- All added screens are permission-gated and write audit records. The built-in Accountant role receives the Accounts-side permissions through a forward-only migration; HOD stage access must be assigned to the appropriate HOD role by an administrator.

### Remaining source-dependent items — not represented as completed

The uploaded REMS archive exposes the page names and some SQL/query logic, but the source bundle does not include a complete, authoritative SQL Server schema / stored-procedure set or a production role matrix. Consequently the following cannot be safely asserted as exact one-to-one ports yet:

- Exact target-tier calculation order, caps, overrides, clawbacks, sharing percentages and commission eligibility dates. The new plan supports stored target tiers and manual allocation, but does not guess the legacy formula.
- Legacy deal print templates and exact approval document layouts; current CRM deal print output remains its own format.
- Cheque stock layout, MICR positioning, bank-specific print templates and cheque-book opening/closing balance controls. The new print screen is an accounting record, not a negotiable cheque print file.
- Payroll batch calculation, statutory / company-specific salary rules, payslip layout, employee loan amortization and automatic deductions into the existing Payroll resource. The new salary components / adjustments / loans are controlled registers; they are not yet a replacement payroll engine.
- SMS gateway credentials, provider integration and message delivery logs. The REMS settings and send-mail/SMS pages are identified, but no provider configuration or credentials are supplied.
- Exact legacy report output formats and SQL view semantics for every report. Existing CRM trial balance, receivables ageing and finance reports remain; new registers export their own CSV data. The remaining specialized legacy reports require the old views / stored procedures and expected report samples for exact reconciliation.
- Legacy company scoping and role grade mapping (`GenCompId`, `AccGrade`, department, position grade) need the production schema and permission matrix before historical data import.

Do not treat the new register records as imported REMS transactions. No historical financial data is imported by these migrations. Test on a database backup first; migrations are additive and should be run with `php artisan migrate`, never `migrate:fresh` against a live CRM.

## 10. V25 replacement build — additional source-derived Accounts coverage

The earlier V24 section above is retained as the audit history. V25 adds these CRM-native workflows:

- **REMS Deal Register:** sales, rental, renewal and other deal types; transaction date; property; buyer/tenant/client; payer; employee who closed the deal; department/division; contract amount; fixed or percentage commission; payment proof reference; sharing allocations; deal remarks.
- **Deal receipts:** multiple commission/deal receipt entries per deal, including payer, amount type, payment mode (cash/cheque/bank transfer/draft), payment date, actual received amount, proof reference and remarks.
- **REMS deal approvals:** separate HOD and Accounts stages, with HOD required before Accounts review, stage uniqueness, reviewer/remarks history and audit records.
- **Commission payments:** separate payment ledger supports partial and full payouts; overpayment is rejected and paid/remaining amounts are shown. Each payout posts a balanced journal to 5200 (employee) or 5210 (other/agency) against the selected bank/general cash account.
- **Target plans:** fixed amount or percentage calculation; where target tiers are configured, the highest eligible `target_amount` threshold is used to select its `rate_percent`. This is a configurable CRM rule, not proof of equivalence to the missing REMS stored procedure.
- **Cheque books:** bank/account labels, book reference, first/last cheque number and next cheque number; issuing a cheque against a book validates the next number and advances it.
- **Loan repayments:** loan disbursement posts to 1250 Employee Loans Receivable against the selected bank/general cash account. Each repayment is stored as a dated payment record, posts the reverse receivable entry, reduces the balance transactionally and settles the loan at zero.
- **Reports:** added report datasets for REMS deal register/receipts, commission payment history/plans, cheque books and loan repayments, in addition to the previous report catalogue.

### Remaining constraints for a genuine one-to-one production replacement

The source folder is not the production REMS database. Exact deal type codes, company scoping, commission sharing formulas, tier calculation order, cancellation/clawback rules, tax/VAT treatment, payroll posting rules, bank cheque stock/MICR layout, SMS/email provider configuration and report stored-procedure outputs are not fully specified by the files supplied. V25 implements CRM-native records and controlled workflows, but it does not import legacy balances or silently assume those undocumented rules. The generic REMS Deal Register approval and receipt entries do not auto-post an invoice/journal because the required legacy receivable, revenue, tax and posting rules are not present; use the CRM's existing Leasing Deal invoicing workflow for its supported leasing path until the remaining deal-type accounting rules are formally mapped.


## V26 — source re-audit and Medco Overhead (2026-11-23)

- Both newly uploaded archives were extracted and inspected. The REMS `accounts/` directory contains 139 files (53 ASPX, 61 C# code-behind, 14 ASP, 4 HTML, 2 RPT, 1 RTF).
- Medco Overhead was found outside `accounts/` in `property_management/AddProjectDetails.aspx(.cs)` and `ViewSummaryDetails.aspx`. The CRM Accounts workspace now exposes the Medco Overhead workflow.
- Recovered the source formula `BasicPay / 30 / 9 * HrsWork`, duplicate guard by project/date/staff, Medco labour insert, attendance adjustment type 6 side effects, parts quantity × unit-price calculation, and date-range grouped summary.
- Added source-named Medco tables and routes. The project lookup uses the CRM `medco_projects` register because the SQL Server `MaintenanceProjectView` definition is absent; BasicPay uses the CRM employee `basic_salary` field because the `MEDCOBasicPayView` definition is absent.
- Added missing workflow migrations required by the already-present REMS deal, cheque book, commission payment and loan repayment controllers.
- Static verification: PHP lint across app/routes/migrations; Blade compile across 61 templates; route registration for all 6 Medco endpoints. Runtime migration and authenticated end-to-end verification are not claimed because this runtime has no PDO database driver and the REMS archive has no schema/data export.
- This build does not claim exact physical SQL Server table parity for the remaining Accounts modules that still use CRM-side `account_*` tables. See `REMS_2020_SOURCE_DATABASE_AND_WORKFLOW_AUDIT.md` for the exact source objects and the missing SQL definitions.
