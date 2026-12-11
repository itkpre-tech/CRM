# REMS 2020 Accounts source audit — database and workflow evidence

Audit basis: the uploaded `Rems2020(1).rar` source tree, not a production database.

## 1. Source locations inspected

- `accounts/` contains 139 files: 53 `.aspx` pages, 61 `.cs` code-behind files, 14 `.asp` pages, 4 HTML pages, 2 Crystal Reports (`.rpt`) and 1 RTF.
- Medco project overhead is outside `accounts/`: `property_management/AddProjectDetails.aspx`, `AddProjectDetails.aspx.cs`, `ViewSummaryDetails.aspx`, and related Medco project views.
- The archive has no `.sql` schema export, `.bak`, `.mdf`, `.ldf`, or source definitions for all SQL Server views/procedures. Connection strings in REMS configuration point to an external SQL Server and are deliberately not reproduced here.

## 2. Database objects directly named by the Accounts source

The following names are taken from SQL statements in the source. Names beginning with `get`, `vw`, `MEDCO`, `MaintenanceProjectView`, or `rpt` are query/view contracts, not proven base tables.

| REMS source object | Evidence / purpose |
|---|---|
| `DealMaster` | Deal master insert/update and approval remarks |
| `DealPayments` | Contract amount, actual received amount, payment mode, bank/cheque details and receipt date |
| `DealSharing` | Staff / other recipient sharing entries |
| `DealSharingDetails` | HOD-approved sharing detail, role, payment, target flag and approval audit |
| `DealSharingPayments` | Commission payment transactions, pay mode, cheque details, salary visibility and transaction audit |
| `DealBuyers` | Buyers attached to a deal |
| `DealDocumentSubmitted` | Deal document submission records |
| `DealCommissionStructureDetail` | Commission type, percentage/value, effective date, status and applied-when |
| `DealCommissionMaster` | Commission structure assignment to receiver and business period |
| `OtherServices` | Service master, client, payer, amount, status and approval |
| `OtherServicesSharing` | Service sharing recipients and types |
| `HR_PayrollDeductAdd` | Payroll addition/deduction transaction, employee, amount, remarks, dates and pay-name |
| `HR_PayName` | Payroll component / pay-name lookup |
| `MaintenanceOverhead1` | Employee pay-setting / maintenance-overhead rows with `BasicPayDetailID`, `PersonnelID`, `PayNameID`, `Amount`, `EffectivityDate`, `Status` |
| `AccountsPDC` | Incoming PDC register and its lookup values (property, bank, name, cheque type, status) |
| `AccCheques` | Issued cheque rows (`payment_date`, `bankname`, `chq_no`, `pay_to`, `amount`, `description`, `ForCompany`, `EntryDate`) |
| `Banks` | Bank lookup for `AccCheques` |
| `MedcoLaborDailyAttendance` | Medco project labour rows (`AttendanceID`, `ProjectID`, `EnteredBy`, `AttendanceDate`, `StaffID`, `Designation`, `HrsWork`, `LaborCost`) |
| `ProjectMaintenanceParts` | Project parts rows (`PartsID`, `ProjectID`, `GenUserID`, `DateInserted`, `Item`, `description`, `quantity`, `unitprice`, `totalprice`) |
| `HR_AttendanceAdjustment` | Attendance adjustment audit written by the Medco labour workflow |
| `HR_AttendanceSummary` | Attendance summary updated by Medco labour workflow |
| `GenPropertyMaster` | Property status update when deal is submitted |
| `GenClientMaster`, `ClientPhoneDtl`, `ClientAddressDtl`, `ClientContactPerson` | Optional client creation workflow in `SubmitC.aspx` |

## 3. REMS query/view contracts referenced

The code queries these legacy views or stored-procedure-backed data contracts. Their definitions are not included in the archive, so their exact SQL semantics cannot be reconstructed from this source bundle alone:

- `getDeals`, `getDealPayments`, `getDealsConsultants`, `getDealsOtherRealEstate`
- `getDealDocumentSubmitted`, `getDealsSharingStaffHOD`, `getDealsSharingOthersHOD`
- `getCommissionDetails`, `getCommissionMasterSetup`, `getBusinessPeriod`, `getPayrollPeriod`, `getPayrollAddDeduct`
- `getOtherServicesMain`, `getOtherServicesSharing`, `getOtherServicesClients`
- `getEmployees`, `getEmployeesForCorrespondence`, `getHRActiveEmployee`, `getHREmployee`
- `getCompanyDetails`, `getCompanyContactDetails`, `getUserLoginDetails`
- `MEDCOBasicPayView`, `MEDCOBasicOHPayView`, `MEDCOBasicOHPayView2`, `MaintenanceProjectView`
- `vwPrptyByEmp`, `rptSalesSummary`, `getDealSummary` / `getDealSummaryOthers` procedure calls

## 4. Medco Overhead — source logic recovered

Source pages:
- `property_management/AddProjectDetails.aspx`
- `property_management/AddProjectDetails.aspx.cs`
- `property_management/ViewSummaryDetails.aspx`

Recovered workflow:
1. Load the project using `MaintenanceProjectView` and project ID (`CID`).
2. Load staff/pay data from `MEDCOBasicPayView`.
3. Select one or more employees and enter attendance date and hours.
4. The page JavaScript calculates labour cost as `(BasicPay / 30 / 9) * HrsWork`.
5. The code rejects duplicate employee attendance for the same `ProjectID`, `AttendanceDate`, and `StaffID`.
6. It inserts the labour row into `MedcoLaborDailyAttendance`.
7. It updates `HR_AttendanceSummary.AttendanceAdjustmentTypeID` to `6` and inserts a row into `HR_AttendanceAdjustment` with adjustment type `6` and adjusted-for ID `1`.
8. Project parts are inserted into `ProjectMaintenanceParts`; the page calculates `quantity * unit price`.
9. `ViewSummaryDetails.aspx` groups by staff and attendance date for a project/date range, sums labour cost and hours, and displays monthly and per-day pay values using the `MEDCOBasicOHPayView` pay contract.

The CRM port added in this build keeps the REMS table names `MedcoLaborDailyAttendance`, `ProjectMaintenanceParts`, `HR_AttendanceAdjustment`, and `HR_AttendanceSummary`, keeps the 30-day / 9-hour formula, duplicate rule, labour and parts registers, and date-range summary. It uses the CRM `medco_projects` register as the available project source in place of the missing `MaintenanceProjectView` definition, and the CRM employee `basic_salary` as the available counterpart of REMS `BasicPay`. The absent SQL Server view definitions prevent certifying whether production project metadata or pay views applied additional filters/components.

## 5. What cannot be asserted from the archive

- Exact DDL, indexes, defaults, triggers, computed columns and foreign keys for the legacy SQL Server database.
- Definitions of the SQL Server views and stored procedures named above.
- Exact production company scoping and permission matrix behind `GenModulesCategory`, `GenModulesDetail`, and `GenUserFormRights`.
- Historical balances and transactions (no data import is possible or attempted).
- Exact report totals without the source SQL objects and expected report samples.

No production database or live financial data is required for source-code reverse engineering. These are missing *definitions* in the supplied code archive, not a request for production records.
