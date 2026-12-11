# CRM Phase 5 — REMS Marketing

Base: `Kings_Palace_CRM_MySQL_Call_Centre_Phase4.zip`. Existing source and migrations retained. New migration `2026_12_07_120000_create_rems_marketing.php`. This release is offline-tested, not certified production-ready.

## Legacy source trace and implementation

| REMS feature | Inspected source and data dependencies | New CRM implementation |
| --- | --- | --- |
| My Contacts | `marketing/MyClients.aspx`, `SubmitC.aspx.cs`, `EditC.aspx.cs`, `ViewClient.aspx.cs`: `GenClientMaster.PMClient=2`, `ClientPhoneDtl`, `ClientAddressDtl`, `ClientContactPerson`; contact detail can add properties; legacy deletion checks owned properties. | Shared `contacts` with explicit Marketing classification, personal/company name, contact info, website, country/city, additional phone/address/contact-person records, property links. Archive only removes from Marketing. Existing records may be attached by ID with both underlying view/edit and Marketing create permission. |
| My Properties | `marketing/MyProperties.aspx`, `SubmitP.aspx.cs`, `EditP.aspx.cs`, `PropertyView.aspx.cs`, `Childs.aspx.cs`, `AddChild.aspx.cs`, `ImagesView.aspx.cs`: `GenPropertyMaster`, `GenPropertyPrice`, `GenImageDtl`, `GenFacingDtl`, `GenClassAttributesDtl`, `GenPropertyAttributesDtl`; owned by Marketing clients; property classification, availability, parent/child, prices, media. | Shared `properties` with explicit Marketing classification, owner, optional Admin project, parent/child, geographical and property details, availability/validity, price changes, attribute registers and private images. Same owner and no hierarchy cycles enforced. |
| Developer Contracts | `marketing/DeveloperContract.aspx`, `AddDeveloperContract.aspx.cs`, `EditDeveloperContract.aspx.cs`, `PrintContract.aspx.cs`: `Mrkt_Contracts` with `GenContractDtlId=10`, `Mrkt_ContractsPP`, `Mrkt_ContractsPPDtl`, `Mrkt_ContractsWitness`. Developer list uses `ClientType=3` and `PMClient=2`; property filtered by client. | Contract register, owner/property validation, contract and term dates, commission/contract type, observation, editable plans/lines, day offset, fixed/percentage installment and commission, encrypted passport numbers, witnesses, printable record, soft archive. |
| Partnership Contracts | `marketing/PartnerShipContract.aspx`, `AddPartnerShipContract.aspx.cs`, `EditPartnerShipContract.aspx.cs`: same contract table with `GenContractDtlId=11`, witnesses. | Separate partnership register using same relational contract structure; witnesses, printable detail, archive. No developer payment plans in this workflow. |
| Advertisement | `admin/contentmain.html` and `admin/reports-main.html` describe advertisement plan, schedules and media. No complete dedicated handler found in supplied source. | Existing campaign/activity database, advertisement type filter, property/contact references, media, subject, date, planned/completed/cancelled state, cost and outcome. |
| Manage Campaigns | Dedicated legacy implementation not located. | Existing `campaigns` table with schedule, channel, budget, actual spend, state, related activities. |
| Direct Marketing | `admin/contentmain.html` describes newsletter/SMS/fax/call details; `tools/SMS_Sending.aspx(.cs)` exists, but exact direct-marketing menu destination is unavailable. | Direct activity register, selected contact, optional property, campaign, medium, cost, outcome. Explicit single-recipient consent-gated email/SMS via existing transport settings, with one unique delivery attempt per activity. Other activity types are manual records. No bulk sending or automatic delivery. |
| Reports | `marketing/report-MarketingClients.aspx.cs` (`vwMarketingClients`), `report-MarketingContracts.aspx.cs` (`vwMarketingContracts`), `report-MarketingProperties.aspx.cs` (`getPropertyDetails`), `admin/reports-main.html` Marketing & CRM placeholder links. | Seven Marketing registers with date/search filters, selected columns, CSV and current-page print. Shared Call Centre report controller and Blade at `/marketing/call-reports`, with original permission checks, same queries and export route context. |

The original database views, all lookup values, database-driven nav target definitions and full SQL Server data are not supplied. The original menu target identity for shared reports cannot be independently proven from static files. Sharing the new Call Centre report implementation is an explicit requirement and design decision, not a claim that the original menu SQL was recovered. Marketing records are company-wide within this single-company CRM; they are not restricted to records personally created by a user. No legacy data import or automatic relabeling is performed.

## Setup / upgrade

1. Back up the MySQL database and storage directory. Stop the server.
2. Extract the ZIP and update the project, preserving `.env`, `APP_KEY`, `storage/` and existing database. Source includes Composer manifest/lock, not `vendor`. Do not overwrite the existing `.env`.
3. Run `composer install`, `php artisan optimize:clear`, `php artisan crm:db-check`, `php artisan migrate`, `php artisan migrate:status`, `php artisan view:cache`.
4. Run `php scripts/check-marketing-views.php` (offline regression; no live database mutation). Also run `php scripts/check-call-center-views.php` to repeat previous Admin/HR/Call Centre suites.
5. Start `php artisan serve --host=127.0.0.1 --port=8000`; log in and open Marketing. Never use `migrate:fresh` or reseed an existing production database.

Existing contacts/properties are initially unclassified for Marketing. Use Add an existing CRM record (internal ID) or create a new Marketing record. Attach a property owner first. No business data is seeded.

## Permissions and messaging

New explicit resource actions: `marketing.contacts_{view,create,edit,delete,export}`, `marketing.properties_{view,create,edit,delete,export}`, `marketing.contracts_{view,create,edit,delete,export}`, `marketing.reports_view`, `marketing.send`. Campaigns and advertisements/direct activities keep existing `campaigns.*` and `marketing_activities.*` permissions. Owner/admin get all; assigned roles need appropriate grants. Legacy Marketing module roles get corresponding read/write permissions according to their existing role; `marketing.send` is always explicit except owner/admin. A Marketing report grant does not imply Call Centre data access. Shared reports require `call_center.inquiries_view` and `call_center.reports`; PBX reports require `call_center.pbx_view` as well.

Record the channel consent evidence on the contact. Plan an email/SMS activity, use the contact and content fields, confirm applicable consent and opt-out instructions, then explicitly send once. Email uses configured SMTP; SMS uses `CALL_CENTER_SMS_URL` and `CALL_CENTER_SMS_SUCCESS` already present in Phase 4. No credentials added. Delivery attempt status `accepted` means transport accepted, not delivered. `pending`/`unknown` requires checking the provider; no automatic retry. No scheduling, bulk mail, unsubscribe service or provider webhook implemented. Existing contact edit in the generic CRM resets consent when the corresponding recipient changes. Passport numbers are encrypted using Laravel APP_KEY and excluded from flashed old input, reports and print. Preserve that key and protect backups. Passport numbers can be replaced on the witness record; no cleartext retrieval or passport-specific print format is provided.

## Database changes

New tables: `marketing_contracts`, `marketing_contract_plans`, `marketing_contract_installments`, `marketing_contract_witnesses`, `marketing_property_prices`, `marketing_property_images`, `marketing_contact_details`, `marketing_property_attributes`, `marketing_delivery_attempts`.

Extended tables: `contacts`, `properties`, `marketing_activities`. Existing `campaigns`, `leads`, `crm_inquiries`, Call Centre reports and prior migrations retained. Campaign/activity costs are recorded independently and not posted automatically into Accounting. Contract installments are schedule terms only, not invoices or commission payments. Existing generic contact/property and campaign archive paths are guarded where Marketing dependencies exist.

## Remaining gaps and assumptions

- Legacy property taxonomy and exact contact role values are unavailable. Replacement classifications and free-text attribute labels are used. Admin Projects are selectable but original developer/project cascading property class hierarchy and exact SQL lookup values are not restored.
- Original multi-field client contact person structures and property facility definitions are represented as editable typed detail rows rather than the original form layout. Legacy client portal account creation, legacy image default/verification rules, native currency conversions and historical price migration are not included.
- Property price history tracks new changes made in Marketing; it is not a migration of historical REMS data. Existing `units` and Marketing child properties are distinct concepts. No automatic conversion between them.
- Exact contract legal print layout, commission lookup definitions, aggregate installment/commission reconciliation, bespoke legacy saved reports, automatic advertising publication, campaign-to-inquiry attribution and automatic newsletter/fax providers are not verified/implemented. Shared Call Centre reports use actual existing inquiry sources, not invented campaign attribution. Existing campaign activities linked to leads retain that link.
- Manual contact consent recording is an operational workflow, not a legal compliance certification. Actual SMS/email provider credentials and local compliance approval are required before use.
- No live MySQL server, PDO MySQL driver, SMTP/SMS or external service access in the testing environment. SQL compilation and rendering do not prove CRUD transactions, actual file upload or delivery. Test the following on a non-production database copy before deploying.

## Local acceptance checklist

- Apply migration and verify all nine new tables. Open all eight Marketing links with owner/admin and an assigned restricted role.
- Add a Marketing contact or attach existing; add multiple detail records, edit/archive them. Create a property and child; ensure wrong owner/cycle is rejected. Change price and verify history; upload/read/remove an image. Archive attempts with active dependencies must fail.
- Create developer contract, add plans, installment lines (fixed/percent) and witness; edit one installment and confirm other contracts unaffected. Verify print and archive. Create partnership contract and verify witness flow.
- Create campaign; create advertisement and direct activity; verify campaign details, search/date filters and CSV. Verify reports for both contract types. Open shared Call Centre report with same filters through both nav entries and compare results; restricted Marketing-only role must not gain Call Centre access.
- In a test account, configure SMTP/SMS; verify missing consent/transport does not send, one explicit authorized send records a single attempt, repeat submission fails, unknown response is not auto-retried. Do not test with real customers without permission.

## Changed / added source files

New: `app/Support/Marketing.php`, `app/Http/Controllers/MarketingController.php`, `database/migrations/2026_12_07_120000_create_rems_marketing.php`, six views under `resources/views/crm/marketing/`, `scripts/check-marketing-views.php`, `scripts/marketing-test-bootstrap.php`, this document.
Modified: `routes/web.php`, `app/Models/User.php`, `app/Support/AccessCatalog.php`, `app/Support/RemsAdmin.php`, `app/Http/Controllers/ResourceController.php`, `resources/views/crm/layout.blade.php`, `resources/views/crm/call-center/index.blade.php`, `bootstrap/app.php`.

## Offline test results

- Actual Laravel 12.70.1 compiler: 74 Blade templates compiled and PHP-linted.
- 100 application/bootstrap/config/database/routes/script PHP files linted successfully.
- Eight Marketing page list-controller renderings, seven create/edit and populated detail templates, seven Marketing report renderings, ten shared Call Centre report renderings with matching first report SQL, input validation, decimal normalization, permission isolation, nine route matches and MySQL DDL compilation passed.
- Prior Admin, HR and Call Centre regression suites completed successfully during the combined run before the Marketing-only test. No real database writes were attempted. The local testing runtime PHP 8.4 used the original archived Composer dependencies and a small test-only mb_split shim because the host lacked ext-mbstring; the shim is not included in the source. Normal local PHP installation requires mbstring and PDO MySQL.
