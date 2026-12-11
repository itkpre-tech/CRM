# Phase 4 — REMS Call Centre

Base: HR Phase 3 archive; Laravel 12.70.1, existing MySQL schema and burgundy/gold layout. Previous Admin, HR, Accounting and other departments retained. No new Composer packages.

## Legacy source trace

| REMS source | Observed intended behavior and dependencies | CRM implementation |
|---|---|---|
| `call_center/Inquiries.aspx.cs`, `SubmitInquiry.aspx.cs`, `AddInquiry.aspx.cs`, `EditInquiry.aspx.cs`, `ViewInquiry.aspx.cs` | CallMaster inquiry header, CallDtl contact numbers, property/location/source/type lookup tables, company phone, employee, department, optional messaging; matching earlier calls by phone; soft disable via Status=0 | Reuses crm_inquiries + contacts + leads + inquiry activity history. Additional seven intake fields and edit form; existing search by name/phone/reference; archive equivalent is closed status, not physical delete. Shared client fields maintained in Contacts. |
| `EmployeeInquiries.aspx.cs`, `FollowupCall.aspx.cs` | Employee queue scoped by GenUsers.HRPersonelId; CallFollowupDtl FollowupType=1; related-property search | Private assigned consultant queue and dedicated report, plus inherited linked property/unit and lead workflows. |
| `DeptInquiries.aspx.cs`, `MgrViewInquiry.aspx.cs`, `MGRFollowup.aspx.cs` | HR position grade 1/2 and department scope; manager FollowupType=3; original special hardcoded user ID | Explicit department-review permission and active employee department. No hardcoded identity exceptions. |
| `CRMInquiries.aspx.cs`, `CRMFollowup.aspx.cs`, `CRMFollowup15.aspx.cs` | `GenFollowupType.NoOfDays`, `GenRatings`, first followup type 2, second type 4; second report link after first | Independent day-offset queues; default 2 and 15 calendar days after received date, configurable; 1–5 ratings chosen for new system, original rating master rows unavailable. First review required before second. |
| `tools/TransferCalls.aspx.cs` | Search by inquiry/employee, multi-select destination employee; update CallMaster.EmployeeId and insert GenCallTransfered | Bulk selection of up to 100 open inquiries, eligible active assignee, transaction + row locks + audit entries; keeps inquiry and lead synchronized; preserves progress within department; resets dispatch stage across departments. |
| `call_center/dept_callreport.asp`, `dept_callreportDetail.asp` | Monthly `BillYYYY-MM.mdb` via Jet OLEDB, Bill table: Phone, UserName, Department, StartDate, StartTime, Direction, Duration/RealDuration, Dialnumber, Charge, Destination. Incoming/outgoing/zero duration/charge summaries and extension drilldown. | Normalized PBX CSV importer and MySQL summary/detail queries, date and extension filtering. No PBX records inferred from CRM inquiries. |
| `report-Call-Summary.aspx.cs`, `report-CallDetails.aspx.cs`, `report-CallsBySource.aspx.cs`, `report-FollowUpDetails.aspx.cs`, `report-FullDetails.aspx.cs`, `report-Custom-CallDetails.aspx.cs`, `report-CallSMSDetails.aspx.cs` | Report queries against legacy views with selectable fields, summaries and printing/email | Ten reports using current CRM tables, fixed server-side column allowlists, CSV export and browser print (visible page), no arbitrary SQL. |
| `App_Code/Utilities/SMSGateway.cs` | HTTP GET gateway using formatted mobile number/message URL; GenCallSMSs logs, legacy function does not reliably confirm delivery | Optional configured HTTPS URL with placeholders and exact success acknowledgement, no redirects or retry. SMTP email through existing Laravel mail settings. Explicit recipient confirmation; accepted means transport acceptance only. |

The legacy database lookup values, complete SQL Server views, monthly PBX data files and working SMS/SMTP endpoints were not provided. The implementation is based on observed source behavior, not exact legacy database equivalence. Source includes SQL assembled from input, hardcoded management exceptions, obsolete Access connection, and placeholder/incomplete external services; these patterns were not reproduced. Exact original custom report layouts, property matching/related property SMS, multiple contact-number taxonomy, automated initial notifications, non-Leasing/Sales assignment departments, and legacy report emailing are not included. Existing CRM's authorized Leasing and Sales assignments are deliberately retained. Generic Call Logs remain a separate existing screen. Inquiry metadata is text until the corresponding Master Setup taxonomies are verified.

## Upgrade (existing installation)

1. Back up MySQL, `.env` (including APP_KEY), and storage. Stop Laravel. Extract source and replace application files, keeping the original `.env`, `storage` and existing database. `vendor` is not included; run Composer install (not update) or keep existing dependencies and regenerate autoload.
2. `composer install`
3. `php artisan optimize:clear`
4. `php artisan crm:db-check`
5. `php artisan migrate` — adds seven nullable columns and three tables, without replacing existing data.
6. `php artisan view:cache`
7. `php scripts/check-call-center-views.php` (offline fixture suite, does not connect to MySQL; includes Admin and HR tests).
8. `php artisan serve --host=127.0.0.1 --port=8000`

Do not use migrate:fresh, seed or regenerate APP_KEY on an existing installation. For fresh setup use existing docs/MYSQL_SETUP.md.

## Navigation and permissions

Owner/admin can access all seven features; ordinary users require explicit permissions. Existing inquiry_view/create/assign/followup and Leasing/Sales own-inquiry permissions are retained. New permissions are `call_center.department_review`, `call_center.reports`, `call_center.pbx_view`, `call_center.pbx_import`, `call_center.communicate`. Assign them in Admin Tools > Roles & Permissions and save existing role(s) if needed. New permissions are not automatically granted to existing custom roles. Department managers should receive department_review with a linked active employee in Leasing or Sales, not dispatcher-wide inquiry_view unless intended. Consultants can continue to access their assigned inquiry from Leasing/Selling. Read-only legacy viewers cannot submit new inquiries/follow-ups. Reports/export and telephone billing access are separately restricted.

## PBX import (Ext. Details)

Export actual records from your telephone billing application. Normalize its `Bill` fields to the included `public/samples/pbx-calls-template.csv`. Use a stable, unique external_id for every original call (prefix by source/site/month if necessary), not a new random ID on each export. Extension is the Phone column (keep leading zeros), employee_name = UserName, department = Department, called_at = local Dubai StartDate+StartTime in `YYYY-MM-DD HH:MM:SS`, phone = Dialnumber, duration_seconds = parsed duration in seconds, direction = inbound/outbound/missed (I/O; missed if zero-duration), charge = actual decimal charge in consistent currency. Do not upload dummy records to production. Max 5 MB / 5,000 lines per import. Duplicate IDs with identical content are skipped; conflicting IDs abort the transaction. Reports use zero-duration or missed direction for missed calls, consistent with legacy summary. Charge shown without assumed currency; all records should use the same currency. No direct live connection to your PBX is established.

## Messages

Email uses existing `MAIL_MAILER=smtp`, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS/NAME; configure TLS according to your SMTP server. The default log mailer is not accepted as a real send. SMS needs `CALL_CENTER_SMS_URL` (trusted provider HTTPS GET template with `{number}` and `{message}`) and `CALL_CENTER_SMS_SUCCESS` (exact trimmed success response from the provider). Do not paste credentials into chat or source. This is an adapter for the original GET-style provider, not a promise that your vendor still supports that interface. Provider success body must be confirmed by IT. Local UAE mobile numbers are normalized; no arbitrary recipients. Transport timeouts or ambiguous responses are recorded as unknown; check with provider before retrying. No automated marketing or bulk communication; manual, explicitly confirmed send only. Do not use actual customer numbers during testing without authorization.

## New files and changed files

New: `app/Http/Controllers/CallCenterController.php`, `app/Support/CallCenter.php`, `app/Support/PbxCsv.php`, `config/call_center.php`, `database/migrations/2026_12_07_110000_create_rems_call_center.php`, `resources/views/crm/call-center/{index,nav,reviews,edit}.blade.php`, `public/samples/pbx-calls-template.csv`, `scripts/check-call-center-views.php`, this document and test results.
Modified: `app/Http/Controllers/InquiryController.php`, `app/Support/AccessCatalog.php`, `app/Models/User.php`, `routes/web.php`, `resources/views/crm/layout.blade.php`, `resources/views/crm/inquiries/{index,create,show}.blade.php`, `.env.example`.

## Verification and limitations

Actual Laravel 12.70.1 compiler with PHP 8.4.24 (container lacks mbstring, so a temporary mb_split compatibility shim was used for tests only; it is not included in application). All 68 application Blade views compile and lint. Existing Admin/HR regression checks pass. Six new queues, existing inquiries index, create/detail/edit/review/message fixtures and ten reports render with simulated DB queries. PBX parser, invalid rows, repeat hash, CSV injection defense, review dates, private consultant scope and routes checked. MySQL migration SQL compiled via pretend(), not executed. No MySQL server/PDO_MYSQL, browser, live SMTP, SMS or PBX access here. Live CRUD, authorization on real records, upload, report export, transfer and provider delivery must be verified locally before production. No guarantee of zero runtime errors. No live source records or secrets included.
