<?php
namespace App\Http\Controllers;

use App\Support\AttendancePunchNormalizer;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/** Read-only ZKTeco-compatible attendance sync (no biometric templates or delete commands). */
final class BiometricSyncController extends Controller
{
    public function sync(Request $request)
    {
        abort_unless(
            $request->user()->canResource('employees', 'view') &&
            $request->user()->canResource('attendance', 'create') &&
            $request->user()->canPermission('hr.attendance_import'),
            403
        );
        $ip = (string) config('biometric.ip');
        $port = (int) config('biometric.port');
        $python = (string) config('biometric.python');
        $days = (int) config('biometric.days');
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $port < 1 || $port > 65535 || $days < 1 || $days > 180) {
            return back()->with('device_sync_error', 'Fingerprint machine configuration is invalid.');
        }
        $script = base_path('scripts/biometric_readonly_sync.py');
        if (!is_file($script)) return back()->with('device_sync_error', 'Fingerprint connector script is missing.');
        try {
            $env = [
                'KP_DEVICE_IP'=>$ip,
                'KP_DEVICE_PORT'=>(string)$port,
                'KP_DEVICE_PASSWORD'=>(string)config('biometric.password'),
                'KP_SYNC_DAYS'=>(string)$days,
                'KP_DEVICE_UDP'=>config('biometric.force_udp')?'1':'0',
            ];
            // Always prefer the interpreter prepared by SETUP_FINGERPRINT_V22_WINDOWS.bat.
            // The old V21 installer could install pyzk under 'py -3' while Laravel
            // invoked another interpreter named 'python'. This eliminates that mismatch.
            $commands = [];
            if (PHP_OS_FAMILY === 'Windows') {
                $localPython = storage_path('app/biometric-env/Scripts/python.exe');
                if (is_file($localPython)) $commands[] = [$localPython, $script];
            } else {
                $localPython = storage_path('app/biometric-env/bin/python');
                if (is_file($localPython)) $commands[] = [$localPython, $script];
            }
            if (PHP_OS_FAMILY === 'Windows') $commands[] = ['py', '-3', $script];
            if ($python !== '') $commands[] = [$python, $script];
            $output = null;
            $missingLibrary = false;
            foreach ($commands as $command) {
                try {
                    $process = new Process($command, base_path(), $env);
                    $process->setTimeout(48);
                    $process->run();
                    if (strlen($process->getOutput()) > 2_500_000) throw new \RuntimeException('Device data too large.');
                    $reply = json_decode(trim($process->getOutput()), true);
                    if (!is_array($reply)) continue;
                    if (($reply['error_code'] ?? '') === 'PYZK_NOT_INSTALLED') {
                        $missingLibrary = true;
                        continue; // Different Python installation might already have pyzk.
                    }
                    $output = $reply;
                    break;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::notice('Fingerprint Python invocation failed', ['type'=>get_class($e)]);
                }
            }
            if (!is_array($output)) {
                return back()->with('device_sync_error', $missingLibrary ? 'PYZK_NOT_INSTALLED' : 'PYTHON_NOT_FOUND');
            }
            if (($output['ok'] ?? false) !== true) {
                return back()->with('device_sync_error', $output['error_code'] ?? 'DEVICE_READ_FAILED');
            }
            if (!is_array($output['days'] ?? null)) throw new \RuntimeException('Device returned unexpected data.');
            $items = $output['days'];
            if (count($items) > 9000) throw new \RuntimeException('Too many days returned.');
            $codes = [];
            foreach ($items as $item) {
                if (!is_array($item)) throw new \RuntimeException('Invalid entry.');
                $code = trim((string)($item['user_id'] ?? ''));
                $day = (string)($item['date'] ?? '');
                $checkIn = $item['check_in'] ?? null;
                $checkOut = $item['check_out'] ?? null;
                if ($code === '' || strlen($code)>80 || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day) ||
                    ($checkIn === null && $checkOut === null) ||
                    ($checkIn !== null && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',(string)$checkIn)) ||
                    ($checkOut !== null && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',(string)$checkOut))) {
                    throw new \RuntimeException('Invalid device record.');
                }
                $codes[$code] = true;
            }
            $map = DB::table('employees')->whereNull('deleted_at')
                ->whereIn('employee_code', array_keys($codes))->pluck('id','employee_code')->all();
            usort($items, fn ($a, $b) => ((int) ($map[trim((string) $a['user_id'])] ?? 0) <=> (int) ($map[trim((string) $b['user_id'])] ?? 0))
                ?: strcmp($a['date'], $b['date']));
            $created = $updated = $skipped = 0;
            $unknown = [];
            DB::transaction(function () use ($items, $map, $request, &$created, &$updated, &$skipped, &$unknown) {
                foreach ($items as $item) {
                    $code = trim((string)$item['user_id']);
                    $employeeId = $map[$code] ?? null;
                    if (!$employeeId) { $unknown[$code]=true; $skipped++; continue; }
                    if (!DB::table('employees')->where('id', $employeeId)->whereNull('deleted_at')->lockForUpdate()->first(['id'])) {
                        $skipped++;
                        continue;
                    }
                    $date = $item['date'];
                    $existing = DB::table('attendance')->whereNull('deleted_at')
                        ->where('employee_id',$employeeId)->where('work_date',$date)->orderBy('id')->lockForUpdate()->get();
                    if ($existing->count() > 1) {
                        $skipped++;
                        continue;
                    }
                    $timestamps = ['imported_at'=>now(), 'updated_at'=>now()];
                    if ($existing->isNotEmpty()) {
                        if (!$request->user()->canResource('attendance','edit')) { $skipped++; continue; }
                        $row = $existing->first();
                        $changes = AttendancePunchNormalizer::changes($item, $row, 'biometric_device');
                        if (!$changes) { $skipped++; continue; }
                        DB::table('attendance')->where('id',$row->id)->update($changes + $timestamps);
                        $updated++;
                    } else {
                        DB::table('attendance')->insert($timestamps + [
                            'check_in'=>$item['check_in'] ?? null, 'check_out'=>$item['check_out'] ?? null,
                            'status'=>'present', 'source'=>'biometric_device',
                            'employee_id'=>$employeeId, 'work_date'=>$date,
                            'created_by'=>$request->user()->id, 'created_at'=>now(),
                        ]); $created++;
                    }
                }
                DB::table('audit_logs')->insert([
                    'user_id'=>$request->user()->id,'resource'=>'attendance','record_id'=>null,
                    'action'=>'device_sync',
                    'details'=>json_encode(['created'=>$created,'updated'=>$updated,'skipped'=>$skipped,'unmatched_count'=>count($unknown),'period_days'=>config('biometric.days')]),
                    'ip'=>$request->ip(),'created_at'=>now(),
                ]);
            });
            return back()->with('device_sync_result',[
                'created'=>$created, 'updated'=>$updated, 'skipped'=>$skipped,
                'unknown_count'=>count($unknown), 'unknown'=>array_slice(array_keys($unknown),0,10),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Biometric sync failure',['message'=>$e->getMessage()]);
            return back()->with('device_sync_error',
                'Fingerprint sync was not completed. Confirm the server can reach the device, check the connector installation and storage/logs/laravel.log.');
        }
    }
}
