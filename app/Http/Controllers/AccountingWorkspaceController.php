<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class AccountingWorkspaceController extends Controller {
 public function index(Request $request) {
  $user=$request->user();
  $finance=$user->canPermission('accounting.financial_reports');
  $petty=$user->canPermission('accounting.petty_view');
  $deals=$user->canPermission('accounting.deals_view');
  $pdc=$user->canPermission('accounting.pdc_view');
  $payroll=$user->canResource('payroll','view');
  abort_unless($finance||$petty||$deals||$pdc||$payroll,403);
  $metrics=[];
  if($finance){
   $metrics['outstanding_invoices']=(float)DB::table('invoices')->whereNull('deleted_at')->whereNotIn('status',['paid','cancelled'])->selectRaw('COALESCE(SUM(total_amount - COALESCE(paid_amount,0)),0) AS due')->value('due');
   $metrics['open_invoices']=DB::table('invoices')->whereNull('deleted_at')->whereNotIn('status',['paid','cancelled'])->count();
  }
  if($petty){
   $metrics['petty_pending']=DB::table('petty_cash_transactions')->where('status','pending')->count();
   $metrics['petty_expenses']=(float)DB::table('petty_cash_transactions')->where('kind','expense')->where('status','approved')->sum('amount');
  }
  if($deals){
   $metrics['pending_deals']=DB::table('leasing_deals')->where('status','submitted')->count();
   $metrics['approved_commission']=(float)DB::table('leasing_deals')->where('status','approved')->sum('commission_amount');
  }
  if($pdc){
   $metrics['pdc_due']=DB::table('pdc_cheques')->whereIn('status',['received','deposited'])->whereBetween('cheque_date',[now()->toDateString(),now()->addDays(7)->toDateString()])->count();
   $metrics['pdc_pending']=(float)DB::table('pdc_cheques')->whereIn('status',['received','deposited','bounced'])->sum('amount');
  }
  return view('crm.finance.workspace',compact('finance','petty','deals','pdc','payroll','metrics'));
 }
}
