<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class CheckCrmDatabase extends Command
{
    protected $signature = 'crm:db-check';
    protected $description = 'Check the configured MySQL connection and required server settings';

    public function handle(): int
    {
        try {
            if (DB::connection()->getDriverName() !== 'mysql' || !in_array('mysql', \PDO::getAvailableDrivers(), true)) {
                $this->error('Set DB_CONNECTION=mysql and enable the PHP pdo_mysql extension.');
                return self::FAILURE;
            }
            $info = DB::selectOne('SELECT DATABASE() AS db, VERSION() AS version, @@character_set_connection AS charset, @@SESSION.sql_mode AS modes, @@SESSION.foreign_key_checks AS fk');
            if (!$info->db || $info->charset !== 'utf8mb4' || !(int)$info->fk || !preg_match('/STRICT_(TRANS|ALL)_TABLES/', $info->modes)) {
                $this->error('Expected a selected database, utf8mb4, strict SQL mode and enabled foreign-key checks.');
                return self::FAILURE;
            }
            $this->info('Connected to '.$info->db.' ('.$info->version.').');
            $this->info('utf8mb4, strict SQL mode and foreign-key checks: OK.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Database check failed. Verify MySQL is running, .env credentials, database grants and PHP extensions.');
            return self::FAILURE;
        }
    }
}
