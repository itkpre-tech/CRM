<?php
namespace App\Http\Controllers;

use App\Services\CrmLedger;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PettyCashController extends Controller {
 private function permit(Request $request,string $permission):void {abort_unless($request->user()->canPermission('accounting.'.$permission),403);}
 private function audit(Request $r,int $id,string $action,array $details=[]):void{
  DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>'petty_cash_transactions','record_id'=>$id,'action'=>$action,'details'=>json_encode($details),'ip'=>$r->ip(),'created_at'=>now()]);
 }
 public function index(Request $request){
  $this->permit($request,'petty_view');
  $funds=DB::table('petty_cash_funds')->orderBy('name')->get();
  $balances=DB::table('petty_cash_transactions')->where('status','approved')->select('fund_id')
   ->selectRaw("SUM(CASE WHEN kind='fund' THEN amount ELSE -amount END) AS balance")
   ->groupBy('fund_id')->pluck('balance','fund_id')->all();
  $history=DB::table('petty_cash_transactions as t')->join('petty_cash_funds as f','f.id','=','t.fund_id')
   ->leftJoin('users as u','u.id','=','t.created_by')->select('t.*','f.name as fund_name','u.name as requester')
   ->when($request->filled('fund')&&ctype_digit((string)$request->query('fund')),fn($q)=>$q->where('t.fund_id',(int)$request->query('fund')))
   ->orderByDesc('t.id')->paginate(40)->withQueryString();
  $accounts=($request->user()->canPermission('accounting.petty_approve'))
   ?DB::table('accounts')->whereNull('deleted_at')->where('status','active')->whereIn('type',['asset','expense'])->where('code','!=','1010')->orderBy('code')->get():collect();
  $properties=$request->user()->canResource('properties','view') ? DB::table('properties')->whereNull('deleted_at')->orderBy('title')->limit(750)->get(['id','title']):collect();
  $employees=($request->user()->canPermission('accounting.petty_manage') && $request->user()->canResource('employees','view'))
   ?DB::table('employees')->whereNull('deleted_at')->orderBy('name')->limit(500)->get(['id','name']):collect();
  return view('crm.finance.petty',compact('funds','balances','history','accounts','employees','properties'));
 }
 public function createFund(Request $request){
  $this->permit($request,'petty_view');$this->permit($request,'petty_manage');
  $data=$request->validate(['name'=>['required','string','max:150','unique:petty_cash_funds,name'],'custodian_employee_id'=>['nullable','integer',Rule::exists('employees','id')->whereNull('deleted_at')]]);
  if(!empty($data['custodian_employee_id']))abort_unless($request->user()->canResource('employees','view'),403);
  DB::transaction(function()use($data,$request){
   $id=DB::table('petty_cash_funds')->insertGetId(['name'=>$data['name'],'custodian_employee_id'=>$data['custodian_employee_id']??null,'currency'=>'AED','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('audit_logs')->insert(['user_id'=>$request->user()->id,'resource'=>'petty_cash_funds','record_id'=>$id,'action'=>'created','details'=>null,'ip'=>$request->ip(),'created_at'=>now()]);
  });
  return redirect()->route('crm.petty.index')->with('success','Petty cash fund created. Submit a funding request before spending.');
 }
 public function store(Request $request){
  $this->permit($request,'petty_view');$this->permit($request,'petty_create');
  $d=$request->validate([
   'fund_id'=>['required','integer',Rule::exists('petty_cash_funds','id')->where('active',true)],
   'kind'=>['required',Rule::in(['fund','expense','return'])],
   'amount'=>['required','numeric','gt:0','max:100000000'],
   'transaction_date'=>['required','date_format:Y-m-d'],
   'category'=>['nullable','string','max:100'],
   'reference'=>['nullable','string','max:100'],
   'description'=>['required','string','max:3000'],
   'property_id'=>['nullable','integer',Rule::exists('properties','id')->whereNull('deleted_at')],
   'receipt_file'=>['nullable','file','mimes:pdf,jpg,jpeg,png,webp','max:6144'],
  ]);
  if($d['transaction_date']>now()->addDay()->toDateString())throw ValidationException::withMessages(['transaction_date'=>'Future accounting dates are not allowed.']);
  if(!empty($d['property_id']) && !$request->user()->canResource('properties','view'))abort(403);
  $file=$d['receipt_file']??null;unset($d['receipt_file']);
  $stored=null;
  if($file){
   $stored=Storage::disk('local')->putFile('crm/petty/receipts',$file);
   if(!$stored)throw ValidationException::withMessages(['receipt_file'=>'Receipt file could not be saved.']);
   $d['receipt_path']=$stored;$d['receipt_name']=mb_substr($file->getClientOriginalName(),0,255);
  }
  try {
   DB::transaction(function()use($request,$d){
    $id=DB::table('petty_cash_transactions')->insertGetId(array_merge($d,['status'=>'pending','created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]));
    $this->audit($request,$id,'submitted',['fund_id'=>$d['fund_id'],'kind'=>$d['kind'],'amount'=>$d['amount']]);
   });
  } catch (\Throwable $e) {
   if($stored)Storage::disk('local')->delete($stored);
   throw $e;
  }
  return redirect()->route('crm.petty.index')->with('success','Request submitted for accounting approval. No cash has been posted yet.');
 }
 public function receipt(Request $request,int $id){
  $this->permit($request,'petty_view');
  $row=DB::table('petty_cash_transactions')->where('id',$id)->first();abort_unless($row&&$row->receipt_path,404);
  abort_unless(Storage::disk('local')->exists($row->receipt_path),404);
  $safeName=preg_replace('/[^a-zA-Z0-9._-]/','_',basename($row->receipt_name??'receipt'));
  return Storage::disk('local')->download($row->receipt_path,$safeName,['X-Content-Type-Options'=>'nosniff']);
 }
 public function approve(Request $request,int $id){
  $this->permit($request,'petty_view');$this->permit($request,'petty_approve');
  $d=$request->validate(['account_id'=>['required','integer',Rule::exists('accounts','id')->whereNull('deleted_at')->where('status','active')],
   'review_note'=>['nullable','string','max:500']]);
  DB::transaction(function()use($request,$id,$d){
   $tx=DB::table('petty_cash_transactions')->where('id',$id)->lockForUpdate()->first();abort_unless($tx,404);
   if($tx->status!=='pending')throw ValidationException::withMessages(['status'=>'Already reviewed. Refresh the page.']);
   if((int)$tx->created_by===$request->user()->id && !in_array($request->user()->role,['owner','admin'],true))
    throw ValidationException::withMessages(['status'=>'Another accountant must approve the submitted request.']);
   $fund=DB::table('petty_cash_funds')->where('id',$tx->fund_id)->lockForUpdate()->first();
   if(!$fund||!$fund->active)throw ValidationException::withMessages(['fund_id'=>'Fund is no longer active.']);
   $account=DB::table('accounts')->whereNull('deleted_at')->where('status','active')->where('id',$d['account_id'])->first();
   if(!$account||$account->code==='1010'||($tx->kind==='expense'?$account->type!=='expense':$account->type!=='asset'))
    throw ValidationException::withMessages(['account_id'=>'Choose an active expense account for expenses, or an active bank/asset account for cash movements.']);
   $sum=DB::table('petty_cash_transactions')->where('fund_id',$tx->fund_id)->where('status','approved')
    ->selectRaw("COALESCE(SUM(CASE WHEN kind='fund' THEN amount ELSE -amount END),0) AS balance")->value('balance');
   $balanceCents=(int)round((float)$sum*100);$amountCents=(int)round((float)$tx->amount*100);
   if($tx->kind!=='fund' && $amountCents>$balanceCents)throw ValidationException::withMessages(['amount'=>'Insufficient approved petty cash balance.']);
   $petty=CrmLedger::code('1010');$date=$tx->transaction_date;$ref='KP-PETTY-'.$id;
   [$debit,$credit]=match($tx->kind){
     'fund'=>[$petty,(int)$account->id],
     'return'=>[(int)$account->id,$petty],
     default=>[(int)$account->id,$petty]
   };
   CrmLedger::post($ref,$date,'Petty cash '.$tx->kind.' · '.$fund->name.' · '.$tx->description,$debit,$credit,(float)$tx->amount,$request->user()->id);
   $journalId=DB::table('journal_entries')->where('entry_no',$ref)->value('id');
   DB::table('petty_cash_transactions')->where('id',$id)->update(['status'=>'approved','account_id'=>$account->id,'review_note'=>$d['review_note']??null,
    'reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'journal_entry_id'=>$journalId,'updated_at'=>now()]);
   $this->audit($request,$id,'approved',['journal_entry_id'=>$journalId]);
  },3);
  return redirect()->route('crm.petty.index')->with('success','Approved and posted to the general ledger.');
 }
 public function reject(Request $request,int $id){
  $this->permit($request,'petty_view');$this->permit($request,'petty_approve');
  $data=$request->validate(['review_note'=>['required','string','min:3','max:500']]);
  DB::transaction(function()use($request,$id,$data){
   $tx=DB::table('petty_cash_transactions')->where('id',$id)->lockForUpdate()->first();abort_unless($tx,404);
   if($tx->status!=='pending')throw ValidationException::withMessages(['status'=>'Already reviewed.']);
   DB::table('petty_cash_transactions')->where('id',$id)->update(['status'=>'rejected','review_note'=>$data['review_note'],'reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
   $this->audit($request,$id,'rejected');
  });
  return redirect()->route('crm.petty.index')->with('success','Request rejected (no accounting entries created).');
 }
}
