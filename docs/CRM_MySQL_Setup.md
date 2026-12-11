# Phase 1 — MySQL / phpMyAdmin setup

**Base:** newer outer `Kings_Palace_CRM_Standalone` (Laravel 12). The nested copy in the supplied archive is older and has not been merged. No live database was accessed. This package contains source code, not employee/financial records, passwords, original `.env`, compiled caches or historical database backups. It requires Composer dependencies.

## 1. Windows / XAMPP: new CRM installation

1. Extract the ZIP to a private folder such as `C:\crm\Kings_Palace_CRM_Standalone` (do not expose the project root via Apache).
2. Start Apache and MySQL in XAMPP Control Panel; open `http://localhost/phpmyadmin/`. XAMPP may supply MariaDB instead of Oracle MySQL. This package uses Laravel's MySQL driver and InnoDB; validate the actual server before operational use. Use PHP 8.2+ (verify the lockfile requirements), Composer 2 and PHP extensions `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `dom`, `xml`, `curl` and other requirements reported by Composer. Enable `pdo_sqlite` only for optional legacy transfer.
3. In phpMyAdmin → SQL, execute `database/mysql/create_database.sql`. Under User accounts, create `crm_app` with host `127.0.0.1` (or the actual local host identity used by your server), a unique strong password and database-specific privileges on `kings_palace_crm`. For setup grant SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES; for backups grant required dump privileges to a separate backup user or use the documented CRM dump account. No global privileges and no root application login. If the account cannot authenticate, inspect the host grant rather than granting access from `%`.
4. In PowerShell in the project root:

```powershell
$env:Path = "C:\xampp\php;$env:Path"
php -v
php -m
composer install --no-interaction
Copy-Item .env.example .env
notepad .env
```

Set these values (replace the password with the actual password created in phpMyAdmin; use dotenv quoting for special characters):

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=kings_palace_crm
DB_USERNAME=crm_app
DB_PASSWORD="YOUR_ACTUAL_DATABASE_PASSWORD"
APP_DEBUG=false
```

If using a clean database, set `CRM_OWNER_EMAIL` and optionally a strong `CRM_OWNER_PASSWORD`. Do not put credentials into a repository. For an existing installation preserve the original `APP_KEY` securely instead of generating a new one. The packaged `.env.example` does not contain secrets.

5. Fresh installation only (for old CRM records, follow §2 instead of seeding now):

```powershell
php artisan key:generate
php artisan config:clear
php artisan crm:db-check
php artisan migrate --force
php artisan migrate:status
php artisan db:seed --force
php artisan serve --host=127.0.0.1 --port=8000
```

Open `http://127.0.0.1:8000/login`. Save the one-time generated owner password if you left it blank; change it after login. Refresh phpMyAdmin to see the tables. Never use the demo seeder for production. Do not use `migrate:fresh` on existing data. `START_CRM_WINDOWS.bat` starts the configured instance after setup; it deliberately does not seed or mutate schema automatically.

phpMyAdmin is a management interface, not the connection endpoint: Laravel → PDO MySQL → MySQL/MariaDB on port 3306. phpMyAdmin connects to the same server independently. Apache is only needed for phpMyAdmin when using `artisan serve`.

## 2. Optional transfer of existing SQLite CRM data (do not use on a live target)

The original outer CRM database passed SQLite integrity and declared-FK checks, but only had 9 of 16 migrations applied. Keep the original archive unchanged. Existing data is **not** included in this new package. Use a fresh isolated MySQL database, no website traffic or other writers, and a copy of the old database. This is a rehearsal-first process; import was not live-tested in the assistant environment.

1. Stop the old CRM and other writers. Back up its complete database (including SQLite WAL if present; use a consistent SQLite backup), original `APP_KEY`, and `storage/app/private` and `storage/app/public`. Extract the **outer** `database/database.sqlite` from the original CRM archive. Copy it to the new project's `database/legacy-import.sqlite` only if it is a self-contained consistent snapshot. Do not use the nested copy or `.bak` by mistake. Keep the original DB outside the web root.
2. Configure the new `.env` with MySQL credentials and securely reuse the original application key. Enable both `pdo_mysql` and `pdo_sqlite` for the transfer. Confirm `CRM_LEGACY_SQLITE` points at the working copy (by default `database/legacy-import.sqlite`). Clear config. **Do not seed the MySQL target before importing.**

```powershell
php artisan config:clear
php artisan crm:db-check
php artisan migrate --database=sqlite --force
php artisan migrate:status --database=sqlite
```

Check that all 16 migration names are applied to the copy. If any migration fails, stop, restore the copy, and investigate; don't edit migration history manually.

```powershell
php artisan migrate --force
php artisan migrate:status
php artisan crm:import-sqlite database/legacy-import.sqlite
php artisan crm:import-sqlite database/legacy-import.sqlite --apply
```

The first import invocation checks the migration ledgers, table/column sets, source integrity, target engines and emptiness rules without changing rows. The `--apply` invocation replaces migration-created Accounts/role bootstrap data with the source's upgraded rows, preserves explicit IDs, copies business tables transactionally and checks counts and declared target foreign keys before commit. Sessions and reset tokens are deliberately excluded. Run only on a newly migrated, unseeded, dedicated target; the command refuses other populated business tables, but it does not distinguish edited bootstrap Accounts/roles from pristine ones. No application/worker writes are allowed during transfer. MySQL strict constraints may reject SQLite values that SQLite accepted; do not relax them to force migration. A failed preflight or import requires review. Counts alone do not prove financial equivalence.

3. Copy the original private/public file storage back to the corresponding new folders (not old backups, cached sessions or logs). Verify user logins, permissions, employee/attendance totals, Accounts balances, any attachments and financial reports on the test database before switching traffic. Do not seed existing user data unless an authorized owner recovery is required. Clear old sessions, retain both backups, and only then cut over. Disable `pdo_sqlite` afterward if not otherwise needed. Move the legacy copy out of the deployment.

## 3. Backup and restore rehearsal

Use the dump client matching your server (`mysqldump` or `mariadb-dump`, configure `CRM_MYSQL_DUMP_BINARY` to its full path if needed). The CRM backup command uses its configured DB credentials and requires appropriate permissions; alternatively use phpMyAdmin Export / a managed backup with a separately authorized account. Stop all external writers and drain active requests before taking a database-and-files snapshot.

```powershell
php artisan down
php artisan crm:backup --keep=7
php artisan up
```

Backups are written to `storage/app/crm-backups`, never the web root. On Windows use NTFS ACLs to restrict this folder to authorized operators. The temporary client option file contains credentials, is deleted by the command, and must be protected by the directory ACL. On interruption, check for stale temporary files. Backups are not encrypted automatically: encrypt and copy them to protected off-site storage. Save APP_KEY separately. Restore `crm.sql` only to an isolated empty database using the matching import client/phpMyAdmin; restore files into `storage/app/private` and `storage/app/public`, test login, reports and document downloads. Do not treat a successful dump as a tested restore.

## 4. Verification gates

- Check `crm:db-check`, migration status and phpMyAdmin table structure on your actual server.
- Confirm roles, login and every existing workflow route, plus finance totals, decimal amounts, PDC lifecycle and concurrent posting.
- Compare data and file counts for legacy transfer; verify primary IDs, linked records and attachment availability.
- MySQL integration and backup/restore were not executable in the analysis container: PHP PDO MySQL/SQLite and a MySQL server/client were unavailable. PHP syntax and Laravel route/command registration were checked. Production release requires actual server integration tests.
