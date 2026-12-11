<?php
namespace App\Http\Controllers;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceImportController extends Controller {
 private function access(Request $request,bool $write=false):void {abort_unless($request->user()->canResource('attendance','view') && $request->user()->canPermission('hr.attendance_import') && (!$write || $request->user()->canResource('attendance','create')),403);}
 public function form(Request $request){$this->access($request);return view('crm.hr.attendance-import');}
 public function template(Request $request){$this->access($request);
  return response("employee_code,date,check_in,check_out,status\nEMP001,2026-10-25,08:59,17:12,present\n",200,['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="kings-palace-attendance-template.csv"']);
 }
 private function d(string $value):?string{
  $value=trim($value);foreach(['!Y-m-d','!d/m/Y','!m/d/Y','!d-m-Y','!Y/m/d'] as $format){$obj=DateTimeImmutable::createFromFormat($format,$value);if($obj && $obj->format(substr($format,1))===$value)return $obj->format('Y-m-d');}return null;
 }
 private function time(string $value):?string {
  $value=trim($value);if($value==='')return null;
  foreach(['!H:i:s','!H:i','!h:i A','!g:i A'] as $format){$t=DateTimeImmutable::createFromFormat($format,$value);if($t&&$t->format(substr($format,1))===$value)return $t->format('H:i:s');}
  return null;
 }
 public function import(Request $request){
  $this->access($request,true);
  $data=$request->validate(['file'=>['required','file','max:2048','mimes:csv,txt'],'overwrite'=>['nullable','boolean']]);
  $file=fopen($request->file('file')->getRealPath(),'r');
  if(!$file)throw ValidationException::withMessages(['file'=>'Could not open the CSV file.']);
  $header=fgetcsv($file,0,',','"','\\');
  if(!$header){fclose($file);throw ValidationException::withMessages(['file'=>'CSV must have a header row.']);}
  $header=array_map(fn($v)=>strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '',(string)$v))),$header);
  $aliases=['employee_code'=>['employee_code','employee code','emp_code','user id','user_id','enroll number','employee id'],
   'date'=>['date','work_date','work date'],'check_in'=>['check_in','check in','in','clock in'],
   'check_out'=>['check_out','check out','out','clock out'],'status'=>['status']];
  $keys=[];foreach($aliases as $canonical=>$names){foreach($names as $n){$idx=array_search($n,$header,true);if($idx!==false){$keys[$canonical]=$idx;break;}}}
  if(!isset($keys['employee_code'],$keys['date']) || (!isset($keys['check_in']) && !isset($keys['check_out']))){fclose($file);throw ValidationException::withMessages(['file'=>'CSV needs employee_code, date and check_in/check_out headers.']);}
  $rowNumber=1;$invalid=[];$pending=[];$codes=[];
  while(($row=fgetcsv($file,0,',','"','\\'))!==false){
   if(count($row)===1 && trim((string)$row[0])==='')continue;
   $rowNumber++;if($rowNumber>5001){fclose($file);throw ValidationException::withMessages(['file'=>'Maximum 5000 data rows per import.']);}
   $val=fn($k)=>isset($keys[$k])?trim((string)($row[$keys[$k]]??'')):'';
   $code=$val('employee_code');$date=$this->d($val('date'));
   $in=$this->time($val('check_in'));$out=$this->time($val('check_out'));
   $inValid=$val('check_in')==='' || $in!==null;$outValid=$val('check_out')==='' || $out!==null;
   if(!$code||!$date||!$inValid||!$outValid||(!$in&&!$out)){if(count($invalid)<12)$invalid[]=$rowNumber;continue;}
   $status=strtolower($val('status'));if(!in_array($status,['present','late','remote','holiday','absent','half_day'],true))$status=null;
   $id=$code.'|'.$date;$codes[$code]=true;
   if(!isset($pending[$id]))$pending[$id]=['code'=>$code,'date'=>$date,'in'=>$in,'out'=>$out,'status'=>$status];
   else{
    if($in && (!$pending[$id]['in'] || $in<$pending[$id]['in']))$pending[$id]['in']=$in;
    if($out && (!$pending[$id]['out'] || $out>$pending[$id]['out']))$pending[$id]['out']=$out;
    $pending[$id]['status'] ??= $status;
   }
  }
  fclose($file);
  $employeeMap=DB::table('employees')->whereNull('deleted_at')->whereIn('employee_code',array_keys($codes))->pluck('id','employee_code')->all();
  $created=0;$updated=0;$skipped=0;$unknown=[];
  DB::transaction(function()use($request,$pending,$employeeMap,$data,$invalid,&$created,&$updated,&$skipped,&$unknown){
   foreach($pending as $item){
    $id=$employeeMap[$item['code']]??null;
    if(!$id){if(count($unknown)<10)$unknown[]=$item['code'];$skipped++;continue;}
    $existing=DB::table('attendance')->whereNull('deleted_at')->where('employee_id',$id)->where('work_date',$item['date'])->orderBy('id')->first();
    if($existing && !$request->user()->canResource('attendance','edit')){$skipped++;continue;}
    if($existing && (!$request->boolean('overwrite') && $existing->source!=='biometric_csv')){$skipped++;continue;}
    $punches=array_filter(['check_in'=>$item['in'], 'check_out'=>$item['out']], fn($time)=>$time!==null);
    $values=['employee_id'=>$id,'work_date'=>$item['date'],
       'status'=>$item['status']??$existing?->status??'present','source'=>'biometric_csv','imported_at'=>now(),'updated_at'=>now()]+$punches;
    if($existing){DB::table('attendance')->where('id',$existing->id)->update($values);$updated++;}
    else{DB::table('attendance')->insert($values+['created_by'=>$request->user()->id,'created_at'=>now()]);$created++;}
   }
   DB::table('audit_logs')->insert(['user_id'=>$request->user()->id,'resource'=>'attendance','record_id'=>null,'action'=>'imported','details'=>json_encode(['created'=>$created,'updated'=>$updated,'skipped'=>$skipped,'invalid'=>count($invalid??[])]),'ip'=>$request->ip(),'created_at'=>now()]);
  });
  return back()->with('import_result',['created'=>$created,'updated'=>$updated,'skipped'=>$skipped,'invalid'=>$invalid,'unknown'=>array_values(array_unique($unknown))]);
 }
}
