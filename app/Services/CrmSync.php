<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
class CrmSync {
 public static function onChange(string $resource,array $data):void {
  if(in_array($resource,['leases','sales','offers'],true)&&isset($data['unit_id']))self::unitAvailability((int)$data['unit_id']);
  if($resource==='work_orders' && !empty($data['complaint_id']) && in_array($data['status']??'', ['in_progress','completed'],true)) {
   $completed=$data['status']==='completed' && !DB::table('work_orders')->where('complaint_id',$data['complaint_id'])->whereNull('deleted_at')->whereNotIn('status',['completed','cancelled'])->exists();
   DB::table('complaints')->where('id',$data['complaint_id'])->whereNull('deleted_at')->where(fn($q)=>$q->whereNull('status')->orWhere('status','!=','closed'))->update(['status'=>$completed?'resolved':'in_progress','resolved_at'=>$completed?now():null,'updated_at'=>now()]);
  }
 }
 public static function unitAvailability(int $id):void {
  $q=fn($table)=>DB::table($table)->whereNull('deleted_at')->where('unit_id',$id);
  $state='available';
  if($q('offers')->where('status','accepted')->exists())$state='reserved';
  if($q('leases')->whereIn('status',['active','renewal_due'])->exists())$state='leased';
  if($q('sales')->whereIn('status',['reserved','contracted'])->exists())$state='reserved';
  if($q('sales')->where('status','completed')->exists())$state='sold';
  DB::table('units')->where('id',$id)->whereNull('deleted_at')->update(['availability'=>$state,'updated_at'=>now()]);
 }
}
