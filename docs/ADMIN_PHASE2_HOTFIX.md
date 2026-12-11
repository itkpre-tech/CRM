# Admin Phase 2.1 — Blade compilation hotfix

## Root cause

The shared `resources/views/crm/rems-admin/index.blade.php` contained three `@if(!$optional)required@endif` expressions. Laravel 12.70.1 did not consistently recognize the closing directive adjacent to the HTML attribute text. The compiled PHP had an unclosed conditional and failed at the enclosing `endforeach`. This prevented all ten Admin screens from loading, even where the faulty branch would not execute.

The patch replaces the three expressions with Laravel's built-in `@required(!$optional)` directive and sets Verified and Financed to No by default when creating a project. Existing records and old submitted values are preserved.

A full Blade scan also exposed four compilation failures outside Admin. Adjacent directives were separated in the affected Accounts templates, a missing closing array bracket was corrected in the Accounts workspace, and an adjacent directive was separated in the shared resource form. No changes to Accounts business calculations or permissions were made.

## Changed files

- `resources/views/crm/rems-admin/index.blade.php`
- `resources/views/crm/finance/legacy-module.blade.php`
- `resources/views/crm/finance/legacy-workspace.blade.php`
- `resources/views/crm/finance/rems-deals/approvals.blade.php`
- `resources/views/crm/finance/rems-deals/show.blade.php`
- `resources/views/crm/resource/form.blade.php`
- `scripts/check-admin-views.php` (new offline regression test)
- `docs/ADMIN_PHASE2_HOTFIX.md` (this file)

## Upgrade existing installation

1. Back up the existing application and MySQL database. Stop `php artisan serve`.
2. Extract this ZIP to a separate directory. Copy the changed files above into the corresponding locations in your installed CRM, or overlay the application source carefully. Preserve your existing `.env`, `APP_KEY`, `storage` and installed `vendor` directory. No new dependencies or migrations are included.
3. In the existing project directory, run:

```powershell
php artisan optimize:clear
php artisan view:cache
php scripts/check-admin-views.php
php artisan serve --host=127.0.0.1 --port=8000
```

The offline regression script uses installed Laravel dependencies, standard Laravel PHP extensions, a fake PDO and simulated queries; it does not touch your MySQL data. If the view cache command fails, do not ignore the error. Never run `migrate:fresh` or `db:seed` for this hotfix.

## Verification performed

- Reproduced the original Blade parse failure using the exact Laravel 12.70.1 dependencies recovered from the original CRM archive.
- 63/63 application Blade files compiled with Laravel's compiler and passed PHP lint.
- 84 PHP source files passed PHP lint, including the regression script.
- All ten Admin controller index actions rendered with the actual CRM layout using simulated MySQL queries. Add/edit/list and applicable populated fixtures, file libraries, error records and RSS settings were exercised.
- All 15 reports rendered with empty and populated test fixtures; date-filter query generation was exercised.
- All 12 named Admin routes (including the public RSS endpoint) were registered.

## Limitations

Tests ran using PHP 8.4.24 and Laravel 12.70.1. The test environment lacks native mbstring, DOM and PDO MySQL; a temporary test-only `mb_split` compatibility helper was used for the offline render checks and is not included in the release. The standard Laravel `view:cache` CLI command could not run here due to the missing DOM extension, so the offline regression script compiled and linted every application Blade view directly using the Laravel compiler instead.

There was no live MySQL server or browser test. The offline tests do not prove database persistence, file upload/download, public RSS generation with real records, CSV streaming, or exact legacy REMS parity. The original Phase 2 limitations regarding advanced Master Setup and the unverified KPRE-ALIAS menu destination still apply.

No migrations, schema changes, seeded data, production credentials, vendor files, or generated caches are added by this hotfix. Your MySQL records remain unchanged by installing the source files.
