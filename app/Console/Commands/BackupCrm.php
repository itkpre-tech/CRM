<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;

class BackupCrm extends Command
{
    protected $signature = 'crm:backup {--keep=7 : Number of successful backup folders to retain}';
    protected $description = 'Dump the MySQL CRM database and copy CRM file storage to a private backup folder';

    public function handle(): int
    {
        $keep = filter_var($this->option('keep'), FILTER_VALIDATE_INT);
        if ($keep === false || $keep < 1 || $keep > 90) {
            $this->error('Use --keep between 1 and 90.'); return self::FAILURE;
        }
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            $this->error('MySQL connection required.'); return self::FAILURE;
        }
        // Require offline CRM operations to avoid database/file snapshot inconsistency.
        if (!app()->isDownForMaintenance()) {
            $this->error('Run php artisan down, stop other writers, then back up.'); return self::FAILURE;
        }
        $root = storage_path('app/crm-backups');
        File::ensureDirectoryExists($root,0700,true);
        $folder = $root.DIRECTORY_SEPARATOR.'kp-mysql-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($folder,0700,true);
        $options = $folder.DIRECTORY_SEPARATOR.'client.cnf';
        $dump = $folder.DIRECTORY_SEPARATOR.'crm.sql';
        try {
            $db = $connection->getDatabaseName();
            if (!preg_match('/^[A-Za-z0-9_]+$/D',$db)) throw new \RuntimeException('Unsupported database name.');
            $quote = static fn($s) => '"'.strtr((string)$s,["\\"=>"\\\\",'"'=>'\\"',"\n"=>'\\n',"\r"=>'\\r',"\t"=>'\\t']).'"';
            $settings = ['user'=>$connection->getConfig('username'),'password'=>$connection->getConfig('password'),'host'=>$connection->getConfig('host'),'port'=>$connection->getConfig('port')];
            if ($connection->getConfig('unix_socket')) $settings['socket']=$connection->getConfig('unix_socket');
            $handle=fopen($options,'xb');
            if (!$handle) throw new \RuntimeException('Could not create client configuration.');
            try {
                if (DIRECTORY_SEPARATOR==='/' && !chmod($options,0600)) throw new \RuntimeException('Could not protect client configuration.');
                $content="[client]\n"; foreach($settings as $key=>$value)$content.=$key.'='.$quote($value)."\n";
                if (fwrite($handle,$content)!==strlen($content)) throw new \RuntimeException('Client configuration write failed.');
            } finally { fclose($handle); }
            $process = new Process([(string)config('crm_backup.dump_binary'),'--defaults-extra-file='.$options,'--single-transaction','--quick','--skip-lock-tables','--no-tablespaces','--default-character-set=utf8mb4','--result-file='.$dump,$db]);
            $process->setTimeout(1800); $process->disableOutput(); $process->mustRun();
            if (!is_file($dump) || filesize($dump)===0) throw new \RuntimeException('Empty database dump.');
            if (!unlink($options)) throw new \RuntimeException('Could not remove client configuration.');
            foreach (['private','public'] as $disk) {
                $source=storage_path('app/'.$disk);
                if (is_dir($source) && !File::copyDirectory($source,$folder.DIRECTORY_SEPARATOR.$disk)) throw new \RuntimeException('File storage copy failed.');
            }
            File::put($folder.DIRECTORY_SEPARATOR.'BACKUP_INFO.txt',"MySQL CRM backup\nCreated: ".now()->toIso8601String()."\nDatabase: crm.sql\nRestore files to storage/app/private and storage/app/public.\nKeep encrypted; restore-test before relying on backup.\n");
            $backups=collect(File::directories($root))->filter(fn($dir)=>!is_link($dir)&&preg_match('/^kp-mysql-\d{8}-\d{6}-[a-f0-9]{8}$/D',basename($dir)))->sortDesc()->values();
            foreach($backups->slice($keep) as $old) File::deleteDirectory($old);
            $this->info('Backup created: '.$folder); $this->warn('Protect and encrypt this folder. Retain a separate secure copy of APP_KEY.'); return self::SUCCESS;
        } catch(Throwable $e) {
            File::deleteDirectory($folder); $this->error('Backup failed. Verify dump client, permissions and free disk space.'); return self::FAILURE;
        } finally { if (is_file($options)) @unlink($options); }
    }
}
