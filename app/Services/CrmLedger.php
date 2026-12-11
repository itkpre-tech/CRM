<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use App\Support\Installments as I;
use Illuminate\Validation\ValidationException;
class CrmLedger {
 public static function post(string $ref,string $date,string $description,int $debit,int $credit,float $amount,?int $userId):void {
  if($debit===$credit || $amount<=0)throw ValidationException::withMessages(['amount'=>'Journal requires different debit and credit accounts and a positive amount.']);
  if(DB::getSchemaBuilder()->hasTable('account_business_periods') && DB::table('account_business_periods')->exists()){
   $period=DB::table('account_business_periods')->whereDate('starts_on','<=',$date)->whereDate('ends_on','>=',$date)->orderByDesc('id')->first();
   if(!$period || $period->status!=='open')throw ValidationException::withMessages(['entry_date'=>'Posting date is outside an open business period or the period is closed.']);
  }
  DB::table('journal_entries')->insert(['entry_no'=>$ref,'entry_date'=>$date,'description'=>$description,'debit_account_id'=>$debit,'credit_account_id'=>$credit,'amount'=>$amount,'status'=>'posted','created_by'=>$userId,'created_at'=>now(),'updated_at'=>now()]);
 }
 public static function code(string $code):int {
  $id=DB::table('accounts')->whereNull('deleted_at')->where('code',$code)->value('id');
  if(!$id)throw ValidationException::withMessages(['account_id'=>'Required chart of accounts code '.$code.' is missing.']);
  return (int)$id;
 }
 public static function refreshTarget(string $type,int $id):void {
  $table=$type==='invoice'?'invoices':'installments';$fk=$type.'_id';
  $record=DB::table($table)->whereNull('deleted_at')->where('id',$id)->lockForUpdate()->first();if(!$record)return;
  if($type==='installment'){
    // Installment balances are derived from active receipts, never from lifecycle status alone.
    if($record->status==='cancelled'||$record->collection_state!=='scheduled')return;
    $sum=I::cents((string)DB::table('payments')->whereNull('deleted_at')->where($fk,$id)->sum('amount'));
    $due=I::cents((string)$record->amount);
    if($sum>$due)I::fail('amount','Receipt total exceeds installment amount; reconcile the schedule.');
    DB::table($table)->where('id',$id)->update(['paid_amount'=>I::decimal($sum),'status'=>$sum===$due?'paid':($sum>0?'partial':'unpaid'),'updated_at'=>now()]);
    return;
  }
  $sum=(float)DB::table('payments')->whereNull('deleted_at')->where($fk,$id)->sum('amount');
  $due=(float)($type==='invoice'?$record->total_amount:$record->amount);
  $status=$sum>=($due-0.005)?'paid':($sum>0?'partial':'unpaid');
  DB::table($table)->where('id',$id)->update(['paid_amount'=>round($sum,2),'status'=>$status,'updated_at'=>now()]);
 }
 public static function validatePayment(array $data):void {
  if(empty($data['invoice_id'])&&empty($data['installment_id']))throw ValidationException::withMessages(['invoice_id'=>'Select an invoice or instalment.']);
  foreach(['invoice'=>'invoices','installment'=>'installments'] as $kind=>$table){
    if(empty($data[$kind.'_id']))continue;
    $row=DB::table($table)->whereNull('deleted_at')->where('id',$data[$kind.'_id'])->lockForUpdate()->first();
    if(!$row || $row->status==='cancelled')throw ValidationException::withMessages([$kind.'_id'=>'Document unavailable or cancelled.']);
    if($kind==='installment'){
      if($row->collection_state!=='scheduled'||!in_array($row->status,['unpaid','partial'],true)||DB::table('installment_settlement_items')->where('installment_id',$row->id)->exists())I::fail('installment_id','Installment is not open for collection.');
      if((bool)$row->lease_id===(bool)$row->sale_id)I::fail('installment_id','Installment must belong to exactly one contract.');
      $owner=$row->lease_id?DB::table('leases')->whereNull('deleted_at')->where('id',$row->lease_id)->lockForUpdate()->first()?->tenant_contact_id:DB::table('sales')->whereNull('deleted_at')->where('id',$row->sale_id)->lockForUpdate()->first()?->buyer_contact_id;
      if(!$owner || (int)$owner!==(int)$data['contact_id'])I::fail('contact_id','Receipt client must match an existing contract client.');
      if(!empty($data['invoice_id'])){
        $invoice=DB::table('invoices')->whereNull('deleted_at')->where('id',$data['invoice_id'])->first();
        if(!$invoice||(int)$invoice->lease_id!==(int)$row->lease_id||(int)$invoice->sale_id!==(int)$row->sale_id)I::fail('invoice_id','Invoice must belong to the same contract as the installment.');
      }
      $amount=I::cents((string)$data['amount']);
      $sum=I::cents((string)DB::table('payments')->whereNull('deleted_at')->where('installment_id',$row->id)->sum('amount'));
      if($sum!==I::cents((string)($row->paid_amount??0)))I::fail('installment_id','Installment balance requires reconciliation.');
      if($amount<=0||$amount>99999999999999||$amount>I::cents((string)$row->amount)-$sum)I::fail('amount','Amount exceeds installment outstanding balance or is not positive.');
      continue;
    }
    if($kind==='invoice' && (int)$row->contact_id !== (int)$data['contact_id'])throw ValidationException::withMessages(['contact_id'=>'Receipt client must match invoice client.']);
    $total=(float)($kind==='invoice'?$row->total_amount:$row->amount);
    if((float)$data['amount']>round($total-(float)$row->paid_amount,2)+0.005)throw ValidationException::withMessages(['amount'=>'Amount exceeds outstanding balance on '.$kind.'.']);
  }
 }
 public static function onCreate(string $resource,int $id,array $data,?int $userId):void {
  if($resource==='invoices'){
    $income=self::code(!empty($data['sale_id'])?'4100':'4000');
    self::post('AUTO-INV-'.$id,$data['issued_on'],'Invoice '.$data['invoice_no'],self::code('1200'),$income,(float)$data['total_amount'],$userId);
  }
  if($resource==='payments'){
    $account=(int)($data['account_id']??0);if(!$account)$account=self::code('1000');
    $acct=DB::table('accounts')->whereNull('deleted_at')->where('id',$account)->first();
    if(!$acct||$acct->type!=='asset')throw ValidationException::withMessages(['account_id'=>'Choose an active asset / bank account.']);
    self::post('AUTO-REC-'.$id,$data['paid_on'],'Receipt '.$data['receipt_no'],$account,self::code('1200'),(float)$data['amount'],$userId);
    if(!empty($data['invoice_id']))self::refreshTarget('invoice',(int)$data['invoice_id']);
    if(!empty($data['installment_id']))self::refreshTarget('installment',(int)$data['installment_id']);
  }
 }
}
