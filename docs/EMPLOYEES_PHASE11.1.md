# Phase 11.1 — Remove temporary password banner

Removed the temporary-password notification from the shared CRM layout (`resources/views/crm/layout.blade.php`), including its per-render password hash check. This affects all pages using the shared layout. Other alerts, authentication, password changes and permission checks are unchanged.

Upgrade by replacing the source while keeping `.env`, `APP_KEY`, `storage/`, `vendor/` and the existing database. Run `php artisan optimize:clear` and `php artisan view:cache`. No database migration is needed. Change any initial password before production use even though the banner is no longer displayed.
