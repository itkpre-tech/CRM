# Installments — Phase 7

## Scope
Based on `Rems2020.rar` (the supplied REMS source, `property_management/` and `App_Code/Utilities/Utils.cs`) and the complete Phase 6 Assets CRM ZIP. The four new pages sit under the top-level **Installments** menu. The existing `instalments` module identifier and role permissions are retained so existing access assignments keep working. Existing Admin, HR, Call Centre, Marketing, Assets and Accounting records are not re-created. The generic Installment Schedule remains available for creating and viewing schedules; generic installment edits redirect to the new workspace and direct legacy PUTs are rejected to protect financial history.

## Source trace and mapping
| Legacy source | Observed flow | CRM implementation |
|---|---|---|
| `property_management/UpdateInstalments.aspx(.cs)` | Property, child unit, tenancy contract, pending and cleared list; status, date, penalty, notes; clear and bounce. Clear branch writes directly to contract installment while old receipt insertion is commented out. | Property/landlord/unit/contract/date/status filters; details, partial/full payment, batch full clearance, bounce replacement; existing payments and ledger with audit. |
| `property_management/UpdateInstalmentsByDate.aspx(.cs)` | Date-range selection; another clearance branch inserts received rows; duplicate mechanisms are inconsistent. | One shared collection workflow with due-date filtering and selected batch posting. |
| `property_management/RepalceInstalments.aspx(.cs)` (original spelling) | Select outstanding rows, compute replacement count and split, payment description, date, bank, mode, paid-as; mark old rows replaced, insert new ones. The source truncates using integer amounts and writes rows independently. | Atomic replacements from a single contract, integer-fils splitting with exact total and preview, same date or monthly interval, metadata and history. |
| `property_management/Settlement.aspx(.cs)` | Landlord/property selection, received-date range, `vwPMReceivedInstalments` excluding previously settled rows, `GenClientBank` accounts, selected installments and allocations. | Property owner from CRM contact relationship, eligible fully received lease installments, masked/encrypted bank records, allocations, history, exact totals and unique settlement-item constraint. |
| `property_management/EditReceivedInstalments.aspx(.cs)` | Received list and notes/status editing; deletion/update of receipt and penalty/date branches are commented out. | Read receipt history, edit installment remarks, reverse standalone posted receipts or reverse and replace them, preserving the original receipt and posting compensating journal entries. |
| `property_management/InstalmentDetails.aspx(.cs)`, `InstallmentSchedule.aspx(.cs)`, `report-Instalments.aspx(.cs)`, `report-ReceivedInstalments.aspx(.cs)` | Installment details, status and amount calculations and reports. | Existing schedule retained; new searchable and printable registers and history. Exact legacy report views not reproduced. |

Source dependencies: `PM_TenancyContractInst`, `PM_TenancyContract`, `PM_InstalmentRecieved`, `GenPaymentMode`, `GenPaymentPaidAs`, `GenInstalmentStatus`, `GenPropertyMaster`, `GenClientMaster`, `PM_ManagementContract`, `vwPMReceivedInstalments`, `GenClientBank`, `PM_LLSettlements`, `PM_LLSettlementsInstDtl`, `PM_LLSettlementsDtl`. `Utils.cs` defines cleared=2, bounced=3, replaced=4; legacy pending queries use 1. No complete source SQL Server schema, lookup data or view definitions are supplied.

## Data model and safety
- Existing `installments`, `payments`, `journal_entries`, `accounts`, `leases`, `sales`, `units`, `properties`, `contacts` and `audit_logs` are reused. No duplicate receipt ledger.
- New migration `2026_12_07_140000_create_rems_installments.php` adds collection state, penalty, mode, description, paid-as, bank description, collection date and source installment ID to `installments`.
- Six tables: `installment_events`, `installment_landlord_banks`, `installment_settlements`, `installment_settlement_items`, `installment_settlement_allocations`, `installment_receipt_corrections`.
- Existing `status` remains unpaid/partial/paid/cancelled. Bounced/replaced records are cancelled in the operational balance but remain visible with a separate collection state. Existing overdue queries exclude them.
- Paid amounts are derived from active receipts. Replacements cannot include partial/paid/cancelled records. All selected records must belong to the same contract. Replacements preserve principal plus already recorded penalties; only new explicitly entered penalties increase the amount due. Monetary splits use integer fils. Original rows are retained. The default replacement date behavior matches REMS (same date); monthly is optional.
- Receipt creation uses the existing Accounting posting service and business-period checks. No money movement happens simply by marking a cheque bounced or making a settlement allocation. Additional penalties increase the installment schedule, not an automatically created accrual/invoice; reconcile the correct receivable postings with Accounting.
- Settlements include fully received lease installments only, not sale installments; amount uses actual receipt balance, including any collected penalty already included in the schedule. Period uses last active receipt date. Requires selected property, active owner, period, bank account(s), and allocations exactly matching selected total. Each installment can belong to at most one settlement. No bank API, bank transfer, fees, owner commission or general-ledger payout is automatically initiated.
- Reversals require existing matching `AUTO-REC-{id}` posted journal and an open original business period (if periods are configured). Original journal is kept; original receipt is soft-deleted so active totals exclude it. Reversal-only reopens balance; replacement posts a new receipt. Settled and invoice-linked receipts are blocked from correction here; Accounting needs a dedicated reversal/settlement reconciliation process for those cases. No automatic settlement cancellation.
- Bank account details encrypted using `APP_KEY`, never displayed in full or stored in the activity audit; account number excluded from validation flash data. Only masked account endings displayed. Verify actual transfer instructions separately.
- New mutations use transactions with row locks and retry on deadlocks. Live concurrent testing is still required.

## Permissions
Existing `installments.view/edit/create` and `payments.view/create` gates apply. New explicit role permissions: `installments.settlement_manage`, `installments.receipt_correct`. Administrators/owners have access; custom roles must be granted the appropriate permissions. Receipt posting requires installment edit + payment creation. Receipt correction requires installment view, payment view/create and explicit correction permission. Existing Accounting generic installment receipt posting is hardened to reject closed/replaced/settled schedules and inconsistent balances.

## Upgrade (Windows / XAMPP)
1. Back up MySQL and the application files. Keep `.env`, `APP_KEY`, storage (uploads), and current database. Stop `php artisan serve`.
2. Extract source to existing installation (do not overwrite `.env` or storage). ZIP excludes vendor, database dumps, original data, logs, caches, and credentials. Run `composer install` using the existing lockfile, or retain matching installed vendor.
3. `php artisan optimize:clear`
4. `php artisan crm:db-check`
5. `php artisan migrate` then `php artisan migrate:status`
6. `php artisan view:cache`
7. `php scripts/check-installments-views.php` (offline test; no DB writes; requires installed PHP dependencies and extensions)
8. `php artisan serve --host=127.0.0.1 --port=8000`
9. Open `/installments/update`, `/installments/replace`, `/installments/settlements`, `/installments/received` as owner/admin. Set new permissions as needed.
Do not run `migrate:fresh`, `db:seed`, `key:generate`, or ordinary rollback. New migration deliberately refuses destructive down migration. For rollback restore a verified pre-upgrade database backup with the matching previous source.

## Acceptance tests on a disposable MySQL database / copied environment
Use a verified test database, not real accounts or real transfers. Start with a property, owner, unit and lease with several schedules; chart of accounts must include active receipt account and 1200 receivables; ensure posting dates are in open periods if enabled.
1. Upgrade a copy of the Phase 6 DB; compare pre-existing table counts and check new columns. Verify all four menu items render and permissions hide/reject inaccessible pages.
2. Receive 100.01 on a 300.03 installment; status partial, paid=100.01, 1 receipt + journal, remaining 200.02. Receive balance; status paid. Attempt overpayment and duplicate submit; expect rejected/no additional entries. Select date-filtered unpaid/partial installments, batch receive; all commit or all roll back if one is invalid.
3. Bounce a due unpaid cheque with a 15.25 penalty and new due date. Original cancelled/bounced, one linked outstanding replacement; retry must fail. Check that overdue balance includes the replacement only. Bounce with partial receipt must fail.
4. Replace two unpaid installments from same contract totalling 100.01 into 3 rows: 33.33, 33.33, 33.35. Check originals retained and cancelled/replaced; mixed contracts and paid selections rejected. Retry the same original IDs must fail. Try two concurrent replacements.
5. Add verified test bank account for owner; ensure DB ciphertext, masked screen, no bank number in logs. Select fully received tenancy installments in specified period; split allocation across two accounts. Mismatched allocations, wrong owner and duplicate selection must fail; history includes exact item and allocation amounts. Attempt concurrent settlement of the same receipt, expect at most one committed. No bank transfer is sent.
6. On an unsettled direct installment receipt, correct remarks, reverse payment, check reversal journal amounts and sides, original archived, balance reopened and original audit retained. Test reverse+replace with revised date/amount, and ensure exactly one active corrected receipt. Test closed business period, already reversed receipt, invoice-linked receipt and settled receipt: reject, with no partial posting.
7. Confirm dashboards, Accounting active receipt reports and overdue totals agree with the test data. Verify bank and receipt permissions from viewer, accountant and owner roles. Test existing Admin, HR, Call Centre, Marketing and Assets flows.

## Verification performed during packaging
- PHP CLI 8.4.24 syntax lint: 110 PHP application/configuration/migration/route/script files.
- Actual Laravel 12.70.1 compiler: 78 Blade views compiled and linted.
- Four Installments views rendered with empty and populated fixtures, including receipt correction, blocked settled correction, batch UI and settlement detail. SQL query construction was tested with a pretend MySQL PDO. Ten new route matches; viewer mutation denials; exact monetary split and validation; generic edit protection; MySQL DDL compilation and unique settlement item constraint.
- All five inherited offline regression suites (Admin, HR, Call Centre, Marketing, Assets) passed during development; no real SQL writes. A temporary mb_split test shim was needed in the restricted environment; it is not shipped or used in the application.
- No installed MySQL server or PHP PDO MySQL driver here. Actual migration execution, payment posting, reversal, concurrency, encryption storage and settlement acceptance are NOT verified against a live database. Original SQL Server views/master data are missing. The CRM currently does not have the full legacy Property Management contracts, so eligibility uses the CRM lease/unit/property/owner chain, not the legacy management contract filter. Original print templates and custom SQL reports are not reproduced. Financial parity and production readiness require the above acceptance tests.

## Changed files
- `app/Http/Controllers/InstallmentsController.php` (new)
- `app/Support/Installments.php` (new)
- `database/migrations/2026_12_07_140000_create_rems_installments.php` (new)
- `resources/views/crm/installments/index.blade.php`, `payment-meta.blade.php`, `receipt-account.blade.php` (new)
- `scripts/check-installments-views.php` (new)
- `routes/web.php`, `resources/views/crm/layout.blade.php`, `resources/crm-definitions.json`
- `app/Support/AccessCatalog.php`, `app/Support/RemsAdmin.php`, `bootstrap/app.php`
- `app/Http/Controllers/ResourceController.php`, `app/Services/CrmLedger.php`
- this document
