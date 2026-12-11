<?php
namespace App\Http\Controllers;

use App\Support\AttendancePunchNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PDO;

/** Optional read-only bridge to the legacy Access-based attendance system. */
final class AttendanceSystemSyncController extends Controller
{
    public function sync(Request $request)
    {
        $u=$request->user();
        abort_unless($u->canResource('employees','view') && $u->canResource('attendance','view') && $u->canResource('attendance','create') && $u->canPermission('hr.attendance_import'),403);
        $data=$request->validate(['date_from'=>['required','date_format:Y-m-d','after_or_equal:2000-01-01','before_or_equal:today'],'date_to'=>['required','date_format:Y-m-d','after_or_equal:date_from','before_or_equal:today']]);
        $from=CarbonImmutable::parse($data['date_from']); $to=CarbonImmutable::parse($data['date_to']);
        if($from->diffInDays($to)>30)throw ValidationException::withMessages(['date_to'=>'Use a maximum of 31 days per sync.']);
        $dsn=(string)config('biometric.ams_odbc_dsn');
        if($dsn==='' || !preg_match('/^[A-Za-z0-9 _.-]{1,128}$/D',$dsn) || !in_array('odbc',PDO::getAvailableDrivers(),true))return back()->with('ams_sync_error','Configure a read-only Windows ODBC DSN and enable PHP PDO_ODBC first.');
        try {
            $pdo=new PDO('odbc:'.$dsn,(string)config('biometric.ams_user'),(string)config('biometric.ams_password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            // Source table/column names come from REMS hr/attendance-upload.asp. The two
            // timestamp literals are generated from validated dates, never raw request text.
            $start=$from->format('Y-m-d').' 00:00:00';$end=$to->addDay()->format('Y-m-d').' 00:00:00';
            $fields = 'SELECT USERINFO.BADGENUMBER AS StaffCode, CHECKINOUT.CHECKTIME AS PunchTime';
            $range = " FROM USERINFO INNER JOIN CHECKINOUT ON USERINFO.USERID=CHECKINOUT.USERID WHERE CHECKINOUT.CHECKTIME >= {ts '$start'} AND CHECKINOUT.CHECKTIME < {ts '$end'}";
            try {
                $stmt = $pdo->query($fields.', CHECKINOUT.CHECKTYPE AS PunchDirection'.$range);
            } catch (\PDOException) {
                $stmt = $pdo->query($fields.$range);
            }
            $groups=[];$count=0;
            while($row=$stmt->fetch(PDO::FETCH_NUM)){
                if(++$count>200000)throw new \RuntimeException('Source exceeds 200000 punches.');
                $code=trim((string)$row[0]);$timestamp=trim((string)$row[1]);
                AttendancePunchNormalizer::collect($groups,$code,$timestamp,$data['date_from'],$data['date_to'],(string)($row[2]??''));
            }
            $stmt->closeCursor();unset($stmt,$pdo);
            $items=AttendancePunchNormalizer::days($groups);
            if(count($items)>12000)throw new \RuntimeException('Source exceeds 12000 employee-days.');
            $map=DB::table('employees')->whereNull('deleted_at')->pluck('id','employee_code')->all();
            usort($items,fn($a,$b)=>((int)($map[$a['code']]??0)<=>(int)($map[$b['code']]??0)) ?: strcmp($a['date'],$b['date']));
            $created=$updated=$skipped=0;$unknown=[];
            DB::transaction(function()use($items,$map,$request,&$created,&$updated,&$skipped,&$unknown){
                foreach($items as $item){
                    $id=$map[$item['code']]??null;
                    if(!$id){$unknown[$item['code']]=true;$skipped++;continue;}
                    if(!DB::table('employees')->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first()){$skipped++;continue;}
                    $existing=DB::table('attendance')->where('employee_id',$id)->where('work_date',$item['date'])->whereNull('deleted_at')->lockForUpdate()->get();
                    if($existing->count()>1){$skipped++;continue;}
                    $timestamps = ['imported_at'=>now(), 'updated_at'=>now()];
                    if($existing->isNotEmpty()){
                        if(!$request->user()->canResource('attendance','edit')){$skipped++;continue;}
                        $old = $existing->first();
                        $changes = AttendancePunchNormalizer::changes($item, $old, 'attendance_system');
                        if (!$changes) {$skipped++;continue;}
                        DB::table('attendance')->where('id',$old->id)->update($changes + $timestamps);
                        $updated++;
                    }else{
                        DB::table('attendance')->insert($timestamps + [
                            'employee_id'=>$id, 'work_date'=>$item['date'], 'check_in'=>$item['check_in'], 'check_out'=>$item['check_out'],
                            'status'=>'present', 'source'=>'attendance_system', 'created_by'=>$request->user()->id, 'created_at'=>now(),
                        ]);
                        $created++;
                    }
                }
                DB::table('audit_logs')->insert(['user_id'=>$request->user()->id,'resource'=>'attendance','record_id'=>null,'action'=>'ams_sync','details'=>json_encode(['created'=>$created,'updated'=>$updated,'skipped'=>$skipped,'unknown_count'=>count($unknown)]),'ip'=>$request->ip(),'created_at'=>now()]);
            });
            return back()->with('ams_sync_result',['created'=>$created,'updated'=>$updated,'skipped'=>$skipped,'unknown'=>array_slice(array_keys($unknown),0,10),'unknown_count'=>count($unknown)]);
        } catch (\Throwable $e) {
            Log::warning('Attendance system pull failed',['type'=>get_class($e)]);
            return back()->with('ams_sync_error','Attendance system sync failed. Check the read-only DSN, driver, source schema, date range and server logs. No partial import was committed.');
        }
    }
}
