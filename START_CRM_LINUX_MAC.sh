#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
[[ -f .env ]] || { echo 'Configure .env using docs/MYSQL_SETUP.md first.'; exit 1; }
php artisan crm:db-check
php artisan migrate:status
php artisan serve --host=127.0.0.1 --port=8000
