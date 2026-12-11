<?php
namespace App\Http\Controllers;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Services\OperationsSnapshot;
class DashboardController extends Controller {
 public function index(Request $request){
  $u=$request->user();$allow=fn($resource)=>$u->canResource($resource,'view');
  $count=fn($table)=>$allow($table)?DB::table($table)->whereNull('deleted_at')->count():null;
  $sum=fn($table,$column)=>$allow($table)?(float)DB::table($table)->whereNull('deleted_at')->sum($column):null;
  $stats=['properties'=>$count('properties'),'units'=>$count('units'),'contacts'=>$count('contacts'),'leads'=>$count('leads'),'leases'=>$count('leases'),'sales'=>$count('sales'),'complaints'=>$count('complaints'),'employees'=>$count('employees')];
  $financial=['invoiced'=>$sum('invoices','total_amount'),'received'=>$sum('payments','amount'),'outstanding'=>($allow('invoices')?DB::table('invoices')->whereNull('deleted_at')->where('status','!=','cancelled')->selectRaw('COALESCE(SUM(total_amount-paid_amount),0) AS total')->value('total'):null),'expenses'=>$sum('expenses','amount')];
  $overdue=$allow('installments')?DB::table('installments')->whereNull('deleted_at')->where('due_date','<',now()->toDateString())->whereNotIn('status',['paid','cancelled'])->whereColumn('amount','>','paid_amount')->count():null;
  $recentLeads=$allow('leads')?DB::table('leads')->whereNull('deleted_at')->latest()->limit(5)->get():collect();
  $recentComplaints=$allow('complaints')?DB::table('complaints')->whereNull('deleted_at')->latest()->limit(5)->get():collect();
  $dueInstallments=$allow('installments')?DB::table('installments')->whereNull('deleted_at')->whereNotIn('status',['paid','cancelled'])->orderBy('due_date')->limit(6)->get():collect();
  $chart=[];
  if($allow('payments'))for($i=5;$i>=0;$i--){$month=now()->subMonths($i);$chart[]=['label'=>$month->format('M'),'value'=>(float)DB::table('payments')->whereNull('deleted_at')->whereYear('paid_on',$month->year)->whereMonth('paid_on',$month->month)->sum('amount')];}
  $max=max([1,...array_column($chart,'value')]);
  $operations = OperationsSnapshot::get($request);
  return view('crm.dashboard',array_merge(compact('stats','financial','overdue','recentLeads','recentComplaints','dueInstallments','chart','max'),$operations));
 }
 public function reports(Request $request){
  $u=$request->user();$sections=[];
  foreach(config('crm.sections') as $section){if(!$u->canModule($section['key']))continue;
   $rows=[];foreach($section['resources'] as $resource){if(!config('crm.resources.'.$resource.'.special') && $u->canResource($resource,'view'))$rows[]=['resource'=>$resource,'count'=>DB::table($resource)->whereNull('deleted_at')->count()];}
   $sections[]=['section'=>$section,'rows'=>$rows];}
  $distributionConfig=[
   ['resource'=>'units','field'=>'availability','en'=>'Portfolio availability','ar'=>'حالة الوحدات'],
   ['resource'=>'leases','field'=>'status','en'=>'Lease lifecycle','ar'=>'حالة عقود الإيجار'],
   ['resource'=>'leads','field'=>'stage','en'=>'Lead pipeline','ar'=>'مراحل العملاء المحتملين'],
   ['resource'=>'complaints','field'=>'priority','en'=>'Complaint priorities','ar'=>'أولويات الشكاوى'],
   ['resource'=>'work_orders','field'=>'status','en'=>'Maintenance workload','ar'=>'حالة أعمال الصيانة'],
   ['resource'=>'sales','field'=>'status','en'=>'Sales progression','ar'=>'مراحل البيع'],
  ];
  $distributions=[];
  foreach($distributionConfig as $entry){
   $spec=config('crm.resources.'.$entry['resource']);
   if(!$u->canResource($entry['resource'],'view'))continue;
   $rows=DB::table($entry['resource'])->whereNull('deleted_at')->select($entry['field'].' as label')->selectRaw('COUNT(*) as total')->groupBy($entry['field'])->orderByDesc('total')->limit(12)->get();
   $sum=$rows->sum('total');
   $distributions[]=array_merge($entry,['rows'=>$rows,'sum'=>$sum]);
  }
  return view('crm.reports',compact('sections','distributions'));
 }
}
