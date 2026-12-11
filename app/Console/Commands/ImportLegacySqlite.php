<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

class ImportLegacySqlite extends Command
{
    protected $signature = 'crm:import-sqlite {path : Upgraded SQLite working copy} {--apply : Write to a dedicated new MySQL database}';
    protected $description = 'Validate or transfer upgraded CRM SQLite records into a freshly migrated MySQL database';

    public function handle(): int
    {
        $mysql = DB::connection();
        $locked = false;
        try {
            if ($mysql->getDriverName() !== 'mysql') throw new RuntimeException('Target must be MySQL.');
            $path = realpath($this->argument('path'));
            if (!$path || !is_file($path) || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
                throw new RuntimeException('Provide an existing SQLite copy and enable pdo_sqlite for this one-time import.');
            }
            $source = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $source->exec('PRAGMA query_only=ON');
            $source->beginTransaction();
            if ($source->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok'] || $source->query('PRAGMA foreign_key_check')->fetch()) {
                throw new RuntimeException('Source integrity or foreign-key check failed.');
            }
            $ledger = $source->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
            $targetLedger = $mysql->table('migrations')->orderBy('migration')->pluck('migration')->all();
            if ($ledger !== $targetLedger) throw new RuntimeException('Migration ledgers differ. Upgrade the SQLite copy and MySQL target to the same release first.');
            $expected = array_map(fn($file)=>basename($file,'.php'),glob(database_path('migrations/*.php')));
            sort($expected);
            if ($ledger !== $expected) throw new RuntimeException('Both databases must have all supplied migrations applied.');
            $tables = $source->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
            $targetTables = $mysql->select('SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\'');
            $targetNames = array_map(fn($row)=>strtolower($row->name),$targetTables); sort($targetNames,SORT_STRING);
            $sourceNames = array_map('strtolower',$tables); sort($sourceNames,SORT_STRING);
            if ($sourceNames !== $targetNames) throw new RuntimeException('Source and target table sets differ.');
            foreach ($targetTables as $table) if (strcasecmp($table->engine,'InnoDB')!==0) throw new RuntimeException('All target tables must use InnoDB.');
            $skip = ['migrations','sessions','password_reset_tokens'];
            $tables = array_values(array_diff($tables,$skip));
            $quote = static function(string $id): string {
                if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$id)) throw new RuntimeException('Unexpected database identifier.');
                return '"'.$id.'"';
            };
            $counts = [];
            foreach ($tables as $table) {
                $quoted = $quote($table);
                $sourceCols = $source->query('PRAGMA table_info('.$quoted.')')->fetchAll(PDO::FETCH_ASSOC);
                $cols = array_column($sourceCols,'name'); sort($cols,SORT_STRING);
                $targetCols = $mysql->getSchemaBuilder()->getColumnListing($table); sort($targetCols,SORT_STRING);
                if ($cols !== $targetCols) throw new RuntimeException('Column sets differ for '.$table.'. Do not import until reconciled.');
                $counts[$table] = (int)$source->query('SELECT COUNT(*) FROM '.$quoted)->fetchColumn();
            }
            $this->table(['Table','Source rows'],array_map(fn($t)=>[$t,$counts[$t]],$tables));
            // Only the two tables populated by the migrations may contain any target records.
            $guard = function() use ($mysql,$tables): void {
                foreach (array_merge($tables,['sessions','password_reset_tokens']) as $table) {
                    if (!in_array($table,['accounts','crm_access_roles'],true) && $mysql->table($table)->exists()) throw new RuntimeException('Target is not empty: '.$table.'. Use a new database; do not seed first.');
                }
            };
            $guard();
            if (!$this->option('apply')) {
                $this->info('Preflight passed. No target records written. Use --apply only on a disposable, freshly migrated target.');
                return self::SUCCESS;
            }
            $lock = 'crm-import:'.substr(hash('sha256',$mysql->getDatabaseName()),0,40);
            $locked = (int)$mysql->selectOne('SELECT GET_LOCK(?,0) AS acquired',[$lock])->acquired===1;
            if (!$locked) throw new RuntimeException('Another CRM import is running.');
            $mysql->statement('SET SESSION FOREIGN_KEY_CHECKS=0');
            try {
                $mysql->transaction(function() use ($mysql,$source,$quote,$tables,$counts,$guard): void {
                    $guard();
                    foreach (['accounts','crm_access_roles'] as $table) $mysql->table($table)->delete();
                    foreach ($tables as $table) {
                        $statement = $source->query('SELECT * FROM '.$quote($table));
                        $batch=[];
                        while ($row=$statement->fetch(PDO::FETCH_ASSOC)) {
                            $batch[]=$row;
                            if (count($batch)===100) { $mysql->table($table)->insert($batch); $batch=[]; }
                        }
                        if ($batch) $mysql->table($table)->insert($batch);
                        if ((int)$mysql->table($table)->count()!==$counts[$table]) throw new RuntimeException('Row-count mismatch: '.$table);
                    }
                    // MySQL does not revalidate existing rows when foreign_key_checks is re-enabled.
                    // Validate each declared target constraint, including composite keys, before commit.
                    $keys=$mysql->select('SELECT TABLE_NAME AS child, CONSTRAINT_NAME AS name, COLUMN_NAME AS col, REFERENCED_TABLE_NAME AS parent, REFERENCED_COLUMN_NAME AS ref FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION');
                    foreach (collect($keys)->groupBy(fn($k)=>$k->child.'.'.$k->name) as $group) {
                        $first=$group->first();
                        $query=$mysql->table($first->child.' as c')->leftJoin($first->parent.' as p',function($join) use ($group){foreach($group as $key)$join->on('c.'.$key->col,'=','p.'.$key->ref);});
                        foreach($group as $key)$query->whereNotNull('c.'.$key->col);
                        if($query->whereNull('p.'.$first->ref)->exists())throw new RuntimeException('Foreign-key violation: '.$first->child.'.'.$first->name);
                    }
                });
            } finally { $mysql->statement('SET SESSION FOREIGN_KEY_CHECKS=1'); }
            $this->info('Import committed. Row counts and declared foreign keys verified. Sessions and reset tokens were not imported.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            // Query exceptions may contain private row values; do not print them.
            $this->error(get_class($e) === RuntimeException::class ? $e->getMessage() : 'Import failed. Check database compatibility in a private test environment; no row values printed.');
            return self::FAILURE;
        } finally {
            if ($locked) $mysql->selectOne('SELECT RELEASE_LOCK(?) AS released',[$lock]);
        }
    }
}
