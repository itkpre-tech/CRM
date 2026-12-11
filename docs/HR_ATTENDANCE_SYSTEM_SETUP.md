# HR — Attendance source setup

CRM stores normalized daily attendance in MySQL `attendance`, linked to `employees.id` by employee code. Three source methods are available under HR → Upload / Sync Attendance.

## A. Existing ZKTeco-compatible device connector
Keep the actual settings already used by the existing CRM in `.env`. The inherited default is 10.0.0.8:4370; this is not verification of the live device. Set your actual server-side `BIOMETRIC_IP`, `BIOMETRIC_PORT`, `BIOMETRIC_DEVICE_PASSWORD`, `BIOMETRIC_SYNC_DAYS`, `BIOMETRIC_PYTHON` and `BIOMETRIC_FORCE_UDP` as needed. Run the bundled `SETUP_FINGERPRINT_V22_WINDOWS.bat` and `TEST_FINGERPRINT_V22_WINDOWS.bat` if your device configuration requires them. The connector reads only attendance events, not fingerprint templates; it does not delete data or disable the device. Click Update in the import screen. Exact employee codes must match.

## B. Legacy Attendance Management System (MS Access)
Original REMS `hr/attendance-upload.asp` references `att2000.mdb` and the query mapping `USERINFO.BADGENUMBER` → staff code, `CHECKINOUT.CHECKTIME` → punch timestamp, join on `USERINFO.USERID = CHECKINOUT.USERID`. The old connection/read code and `New Att` DTS procedure invocation are commented out. There is no complete current AMS endpoint or live credential in the supplied application configuration.

The new bridge uses a server-configured named ODBC DSN and only SELECT statements. It does not expose the source path/credentials to browser requests and does not alter source rows. The CRM's database remains MySQL. Setup on the CRM Windows server:

1. Confirm the real attendance software still has an Access database with these two tables/columns. Use a safely managed read-only snapshot if the running program locks its database. Do not copy or expose attendance data to a public location.
2. Install a compatible Microsoft Access ODBC driver matching PHP architecture (32/64-bit). In Windows ODBC Data Source Administrator of the matching bitness, create a **System DSN** for the database. Configure read-only permissions at the source/OS level. The account running PHP must have access to it. The DSN name can contain letters, digits, spaces, dots, hyphens and underscores only. The connector issues only SELECT; enforce read-only separately in Windows permissions/DSN.
3. In the php.ini used by your CRM PHP, enable PDO_ODBC if supported by your PHP distribution (on Windows, the extension is usually `pdo_odbc`). Verify from the same terminal used to run Laravel with `php --ini` and `php -r "print_r(PDO::getAvailableDrivers());"`. Both mysql and odbc should be listed. Restart the PHP process.
4. Configure `.env`, using your actual DSN and credential values (leave user/password blank only if the source requires none):

```dotenv
ATTENDANCE_AMS_ODBC_DSN="CRM Attendance Readonly"
ATTENDANCE_AMS_USER=
ATTENDANCE_AMS_PASSWORD=
```

The DSN shown above is an example name you create; it is not an existing DSN supplied by REMS. Run `php artisan optimize:clear` and restart.
5. Go to HR → Upload / Sync Attendance. Select a maximum 31-day date range ending today or earlier, then click **Pull attendance from system**. First test a single day. Review created/updated/skipped and unmatched codes. Compare the results with the actual attendance system.

The bridge expects ODBC ISO local timestamps (`YYYY-MM-DD HH:MM:SS`, optional fractional seconds), matching Dubai local clock data. It preserves leading zeros in codes. The first and last distinct punches on the same calendar day are used; intervals under 10 minutes are treated as a partial record. This mirrors the existing CRM device heuristic and does not establish punch direction or cross-midnight shifts. Historical overnight attendance requires a direction-aware adapter or manual review. Source rows with invalid format fail safely, without partial MySQL commit. For existing records, the pull only updates its own `attendance_system` source with edit permission; all other sources are skipped. Do not use both direct device and AMS pull as competing authorities for the same employee-day. Approved adjustments are stored separately and never overwritten by synchronization. If an attendance employee code differs from badge number, reconcile mapping before pulling.

If your real Attendance Management System is a separate API or another database, its source code/official interface and read-only access configuration are required. This ODBC bridge is not a generic REST API and has not been connected to your live system. The CRM does not run this pull automatically on a schedule.

## C. CSV upload
Download the CSV template from the import screen and use actual staff codes. Existing import accepts supported header aliases and validates dates/times. Repeated same-source imports update the existing record; other-source replacement requires the explicit overwrite option and edit permission. The CRM has separate bulk/manual attendance controls. Avoid replacing raw device data unless correcting records deliberately.

Live connection tests could not run in the delivery environment (no PDO MySQL/ODBC or actual devices). All methods require verification on your server.
