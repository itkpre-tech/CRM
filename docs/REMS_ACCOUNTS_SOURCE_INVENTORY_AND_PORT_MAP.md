# REMS 2020 Accounts source inventory and CRM port map

This inventory was generated from the uploaded `Rems2020/accounts` source folder. It records active-looking ASPX/ASP page names (excluding files explicitly marked `.exclude` and obvious archived/backup variants). The CRM implementation is a Laravel-native replacement; the original ASP.NET pages are not executable inside Laravel.

## Source-derived workflow areas

| REMS source pages outside `accounts/` | CRM destination |
|---|---|
| `property_management/AddProjectDetails.aspx`, `AddProjectDetails.aspx.cs`, `ViewSummaryDetails.aspx` | **Medco Overhead** — project labour attendance, source formula, duplicate guard, maintenance parts, attendance adjustment audit and project/date-range summary. This is a separate source workflow, not a generic expense register. |

| REMS source pages | CRM destination |
|---|---|
| `deal-main.aspx`, `1deal-main.aspx`, `deal-add.aspx`, `deal-addt.aspx`, `deal-edit.aspx`, `deal-print.aspx`, `deal-print-hod.aspx`, `deal-approval-hod.aspx`, `deal-approval-accounts.aspx` | Leasing deal register, create/edit/show, printable deal record, separate HOD and Accounts review stages |
| `commission-assignment.aspx`, `deal-commission-payment.aspx`, `report-commission-payment-staff.aspx`, `report-commission-payment-others.aspx`, `report-commissionslip.aspx`, `report-setup-comm-list.aspx`, `report-comp-earning.aspx` | Commission plans/target tiers, recipient allocation, approval, partial/full payment history, staff/other recipient reports and commission slips |
| `PDC.aspx`, `report-for-pdc.aspx` | Incoming PDC register and PDC report |
| `cheqEntery.asp`, `cheqsDetail.asp`, `newcheqs.asp`, `ChequePrinting.asp`, `cheqCopy.asp`, `print_cheq.asp`, `ChqSaved.asp` | Separate issued cheque register, cheque book/range register, print record and cheque lifecycle |
| `SalarySettings.asp`, `personnelbasicpaydetail.asp`, `personnelbasicpaydetailmaintenance.asp`, `payroll-deduct-add.aspx`, `report-payroll-summary.aspx`, `report-payslip.aspx`, `report-loans.aspx`, `personnel-pictures.asp` | Salary components/basic pay, recurring deductions/additions, employee loan balances/repayments, payroll summary and payslip reporting |
| `services-main.aspx`, `service-add.aspx`, `service-edit.aspx`, `service-approval.aspx`, `services-print-hod.aspx`, `services-print-staff.aspx`, `report-other-services.aspx` | Other-services register, employee/client/payer details, sharing allocations, approval and service reports |
| `report-business-period.aspx`, `report-deal-details.aspx`, `report-deal-employees.aspx`, `report-deal-property-details.aspx`, `report-deal-property-summary.aspx`, `report-deal-receivables.aspx`, `report-department-properties.aspx`, `report-dept-deal-property-summary.aspx`, `report-dept-deal-property-summary-others.aspx`, `report-client-details.aspx`, `report-client-employees.aspx`, `report-property-employees.aspx`, `report-property-sales.aspx`, `report-sales-summary.aspx`, `report-sales-summary-details.aspx`, `report-invoice-maintenance-complaints.aspx` | Unified Accounts Reports catalogue with date filters, text search and CSV export over CRM datasets |
| `settings-sms.aspx`, `send-mail-sms.asp`, `utilities.asp`, `process.aspx`, `client-details-view.aspx` | Supporting legacy utilities/client lookup; provider-specific SMS/email integration remains dependent on valid provider credentials and configuration |

## CRM-native workspaces in this release

- Accounts Department hub and permission-filtered navigation.
- REMS Deal Register for sales, rental, renewal and other submissions; client/buyer/tenant, payer, property, closed-by employee, department, contract amount, commission basis, proof reference, sharing, multiple commission receipts and separate HOD/Accounts approval stages.
- Deal HOD and Accounts approval queues with separate permissions and audit records.
- Commission plans, effective dates, rate/fixed amount fields, target-tier JSON and employee/other/agency allocations.
- Commission approvals and partial/full payment register with payment method, date, reference and audit trail; commission plans can calculate the configured fixed amount or selected target-tier rate.
- Incoming PDC and separate outgoing issued cheque register.\n- Medco Overhead source workflow, including staff hours, labour cost calculation, parts, duplicate prevention and date-range summary.
- Cheque book records with bank/account label, book reference, number range and next cheque control; issuing from a selected book validates and advances the next cheque number.
- Salary components, payroll additions/deductions, employee loan register and repayment ledger.
- Other service records, JSON sharing allocations and Accounts review.
- Employee loan repayment ledger that reduces the outstanding balance and closes the loan when settled.
- Business periods with overlap prevention and close controls; journal posting date guard when periods have been configured.
- REMS Accounts Reports catalogue for deals, deal receipts, commissions, receivables, department properties, PDC, issued cheques, cheque books, payroll, payslips, loans/repayments, services, sales, clients and business periods.

## Source database evidence\n\nSee `REMS_2020_SOURCE_DATABASE_AND_WORKFLOW_AUDIT.md` for the exact legacy table/view names found in SQL statements, the Medco formula and the definitions missing from the archive.\n\n## Important source limitations

The uploaded REMS folder contains application source and report page code, but no usable production SQL Server `.bak`, authoritative schema export, complete stored procedure definitions, production company/role matrix, or expected report output samples. Some legacy report pages invoke stored procedures (including `spGetDealSummary` and `spGetDealSummaryOthers`) and depend on company-scoped SQL Server views. Therefore, CRM screens and reports are implemented over the current CRM tables; exact historical calculations, company mapping, report totals and pixel-level output cannot be certified without those missing artifacts.

## Visual reference extracted from the source

The legacy Accounts screens use Tahoma at approximately 11px, fixed-width form/table layouts, blue and grey header treatments, thin grid borders, compact controls and printable report pages. The CRM Accounts workspace uses the CRM's responsive layout and carries over the compact blue/grey accounting visual language. It is a design-system adaptation, not a claim of pixel-identical rendering: no production screenshots or browser captures of the retired REMS system were supplied.

## Full active-looking page inventory

- `1deal-main.aspx`
- `ChequePrinting.asp`
- `ChqSaved.asp`
- `DealsPropertySummary.asp`
- `PDC.aspx`
- `SalarySettings.asp`
- `SubmitC.aspx`
- `cheqCopy.asp`
- `cheqEntery.asp`
- `cheqsDetail.asp`
- `client-details-view.aspx`
- `commission-assignment.aspx`
- `deal-add.aspx`
- `deal-addt.aspx`
- `deal-approval-accounts.aspx`
- `deal-approval-hod.aspx`
- `deal-commission-payment.aspx`
- `deal-edit.aspx`
- `deal-main.aspx`
- `deal-main_O 90 01-04-2017.aspx`
- `deal-print-hod.aspx`
- `deal-print.aspx`
- `newcheqs.asp`
- `payroll-deduct-add.aspx`
- `personnel-pictures.asp`
- `personnelbasicpaydetail.asp`
- `personnelbasicpaydetailmaintenance.asp`
- `print_cheq.asp`
- `process.aspx`
- `report-business-period.aspx`
- `report-client-details.aspx`
- `report-client-employees.aspx`
- `report-commission-payment-others.aspx`
- `report-commission-payment-staff.aspx`
- `report-commissionslip.aspx`
- `report-comp-earning.aspx`
- `report-deal-details.aspx`
- `report-deal-employees.aspx`
- `report-deal-property-details.aspx`
- `report-deal-property-summary.aspx`
- `report-deal-receivables.aspx`
- `report-department-properties.aspx`
- `report-dept-deal-property-summary-others.aspx`
- `report-dept-deal-property-summary.aspx`
- `report-dept-deal-property-summary31-08-2015.aspx`
- `report-for-pdc.aspx`
- `report-invoice-maintenance-complaints.aspx`
- `report-loans.aspx`
- `report-other-services.aspx`
- `report-payroll-summary.aspx`
- `report-payslip.aspx`
- `report-property-employees.aspx`
- `report-property-sales.aspx`
- `report-sales-summary-details.aspx`
- `report-sales-summary.aspx`
- `report-setup-comm-list.aspx`
- `send-mail-sms.asp`
- `service-add.aspx`
- `service-approval.aspx`
- `service-edit.aspx`
- `services-main.aspx`
- `services-print-hod.aspx`
- `services-print-staff.aspx`
- `settings-sms.aspx`
- `utilities.asp`
