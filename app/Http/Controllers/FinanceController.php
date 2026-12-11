<?php
namespace App\Http\Controllers;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class FinanceController extends Controller {
 private function authorizeFinance(Request $request):void {abort_unless($request->user()->canPermission('accounting.financial_reports'),403);}
 public function trialBalance(Request $request){
  $this->authorizeFinance($request);
  $accounts=DB::table('accounts')->whereNull('deleted_at')->orderBy('code')->get();$rows=[];$totalDebit=0;$totalCredit=0;
  foreach($accounts as $account){
   $debits=(float)DB::table('journal_entries')->whereNull('deleted_at')->where('status','posted')->where('debit_account_id',$account->id)->sum('amount');
   $credits=(float)DB::table('journal_entries')->whereNull('deleted_at')->where('status','posted')->where('credit_account_id',$account->id)->sum('amount');
   $normalDebit=in_array($account->type,['asset','expense'],true);
   $balance=$debits-$credits+($normalDebit?1:-1)*(float)$account->opening_balance;
   $debit=max(0,$balance);$credit=max(0,-$balance);
   $totalDebit+=$debit;$totalCredit+=$credit;
   $rows[]=['account'=>$account,'debit'=>$debit,'credit'=>$credit,'movements_debit'=>$debits,'movements_credit'=>$credits];
  }
  return view('crm.finance.trial',compact('rows','totalDebit','totalCredit'));
 }
 public function ageing(Request $request){
  $this->authorizeFinance($request);$buckets=['current'=>0,'days_1_30'=>0,'days_31_60'=>0,'days_61_90'=>0,'days_90_plus'=>0];
  $rows=DB::table('invoices')->leftJoin('contacts','contacts.id','=','invoices.contact_id')->select('invoices.*','contacts.name as client_name')->whereNull('invoices.deleted_at')->where('invoices.status','!=','cancelled')->whereRaw('invoices.total_amount > invoices.paid_amount')->orderBy('invoices.due_date')->limit(500)->get();
  foreach($rows as $row){$days=now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($row->due_date)->startOfDay(),false);$age=max(0,(int)(-$days));$key=$age===0?'current':($age<=30?'days_1_30':($age<=60?'days_31_60':($age<=90?'days_61_90':'days_90_plus')));$buckets[$key]+=(float)($row->total_amount-$row->paid_amount);}
  return view('crm.finance.ageing',compact('rows','buckets'));
 }
}
