# Phase 9.1 — Independent regression checks

## Cause
The Phase 9 Call Centre script included `check-hr-views.php`, which included `check-admin-views.php`. The saved interrupted run had compiled all 86 Blade views and reached Admin manual rendering, but had not started Call Centre-specific checks. No application exception was logged in that run. The previous execution was interrupted by the tool execution limit, not a demonstrated Call Centre failure.

## Changes
- Shared `scripts/regression-bootstrap.php` initializes Laravel, a fixture user, an array session/cache, a fake PDO and a temporary compiled-view directory. Real connection configuration is replaced in the test process; reconnects on the dummy connection are forbidden. No schema or business logic changed.
- `scripts/lint-blade-views.php` contains shared actual Blade compilation and PHP syntax linting.
- `scripts/check-blade-views.php` runs the project-wide view check.
- All eight department scripts now load only the shared bootstrap; the old Marketing bootstrap forwards to it for compatibility. Each department can be run independently and by default compiles the Blade views.
- `scripts/check-regressions.php` compiles Blade once and launches department tests individually, prints their durations and exit codes, continues after failed suites, and exits nonzero if any fail. Use `--skip-blade-lint` only after the project-wide compilation succeeds (the runner handles this).
- Fixture-only key and review intervals are set explicitly so local APP_KEY and customized follow-up offsets do not affect fixture assertions. The production values are unchanged.

## Local usage (PowerShell, after installing Composer dependencies)

```powershell
php artisan optimize:clear
php scripts/check-regressions.php call-center
php scripts/check-regressions.php
```

The complete runner may take longer than a single isolated suite. Alternatively run `php scripts/check-call-center-views.php` independently. Use an ordinary terminal without a short external command timeout. Check exit status with `$LASTEXITCODE`.

No migrations, seeders, APP_KEY regeneration or database replacement are required. Keep your current `.env`, `storage/`, and MySQL records. The test-only environment compatibility shim used during verification is NOT included; local PHP should have the required Laravel extensions, including mbstring.

## Verification
- Actual Laravel 12.70.1 compiler, PHP 8.4.24, dummy PDO with MySQL grammar; no live SQL execution.
- Blade 86/86, Admin, HR, Call Centre passed with exit zero in the combined runner before the external execution window interrupted that command at Marketing.
- Marketing, Assets, Installments, Complaints and Selling rerun individually, each exit zero. All 8 department suites plus Blade thus passed in completed runs, not a single uninterrupted combined run.
- Call Centre standalone passed; seven feature entry points, ten reports, fixture forms, PBX parser, permission checks, route matching and DDL generation.
- The code in app/, resources/, config/, routes/ and database/ is byte-for-byte unchanged from Phase 9. This is a testing infrastructure update, not a claim that every application operation is correct.
- Live MySQL migrations and CRUD, receipt posting/settlement reconciliation, concurrent transactions, real uploads, attendance devices/ODBC, SMTP/SMS and PBX source synchronization still require a dedicated staging database and configured providers. Do not use destructive tests on production data.
