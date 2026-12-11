<?php
namespace App\Http\Controllers;

use App\Services\CrmLedger;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeasingDealController extends Controller {
 private function canSeeAll(Request $r):bool{return $r->user()->canPermission('accounting.deals_view');}
 private function read(Request $r):void{abort_unless($this->canSeeAll($r)||$r->user()->canPermission('leasing.deals_view')||$r->user()->canPermission('leasing.deals_create'),403);}
 private function permit(Request $r,string $key):void{abort_unless($r->user()->canPermission($key),403);}
 private function query(){
  return DB::table('leasing_deals as d')
    ->join('leases as l','l.id','=','d.lease_id')
    ->join('units as u','u.id','=','l.unit_id')
    ->join('properties as p','p.id','=','u.property_id')
    ->leftJoin('contacts as c','c.id','=','d.payer_contact_id')
    ->leftJoin('employees as e','e.id','=','d.employee_id')
    ->leftJoin('invoices as i','i.id','=','d.invoice_id')
    ->select('d.*','l.contract_no','u.unit_number','p.title as property_name','c.name as payer_name','e.name as employee_name','i.invoice_no','i.status as invoice_status','i.paid_amount as collected_amount');
 }
 private function one(Request $r,int $id){
  $this->read($r);
  $query=$this->query()->where('d.id',$id);
  if(!$this->canSeeAll($r))$query->where('d.created_by',$r->user()->id);
  return $query->first()??abort(404);
 }
 private function audit(Request $r,int $id,string $action,array $details=[]):void{
  DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>'leasing_deals','record_id'=>$id,'action'=>$action,
    'details'=>json_encode($details),'ip'=>$r->ip(),'created_at'=>now()]);
 }
 public function index(Request $r){
  $this->read($r);
  $q=$this->query();if(!$this->canSeeAll($r))$q->where('d.created_by',$r->user()->id);
  $records=$q->orderByDesc('d.id')->paginate(35);
  return view('crm.finance.deals.index',compact('records'));
 }
 public function create(Request $r){
  $this->permit($r,'leasing.deals_create');$this->permit($r,'leases.view');
  $leases=DB::table('leases as l')->join('units as u','u.id','=','l.unit_id')
    ->join('properties as p','p.id','=','u.property_id')
    ->leftJoin('contacts as t','t.id','=','l.tenant_contact_id')
    ->whereNull('l.deleted_at')->whereNull('u.deleted_at')->whereNull('p.deleted_at')
    ->whereIn('l.status',['active','renewal_due'])->orderByDesc('l.id')->limit(800)
    ->get(['l.id','l.contract_no','l.tenant_contact_id','l.annual_rent','l.status','u.unit_number','p.title as property_name','p.owner_contact_id','t.name as tenant_name']);
  $payerIds=$leases->pluck('tenant_contact_id')->merge($leases->pluck('owner_contact_id'))->filter()->unique()->values()->all();
  $payers=DB::table('contacts')->whereNull('deleted_at')->whereIn('id',$payerIds)->orderBy('name')->get(['id','name','kind']);
  $employees=($r->user()->canPermission('accounting.deals_approve') && $r->user()->canResource('employees','view'))?
   DB::table('employees')->whereNull('deleted_at')->orderBy('name')->get(['id','name']):collect();
  $suggested=(int)$r->query('lease_id');
  return view('crm.finance.deals.create',compact('leases','payers','employees','suggested'));
 }
 public function store(Request $r){
  $this->permit($r,'leasing.deals_create');$this->permit($r,'leases.view');
  $d=$r->validate([
   'lease_id'=>['required','integer',Rule::exists('leases','id')->whereNull('deleted_at')],
   'payer_contact_id'=>['required','integer',Rule::exists('contacts','id')->whereNull('deleted_at')],
   'commission_mode'=>['required',Rule::in(['percent','fixed'])],
   'commission_rate'=>['nullable','numeric','min:0','max:100'],
   'fixed_amount'=>['nullable','numeric','gt:0','max:100000000'],
   'tax_rate'=>['required','numeric','min:0','max:100'],
   'employee_share_rate'=>['required','numeric','min:0','max:100'],
   'employee_id'=>['nullable','integer',Rule::exists('employees','id')->whereNull('deleted_at')],
   'notes'=>['nullable','string','max:1000'],
  ]);
  if($d['commission_mode']==='percent' && (!isset($d['commission_rate'])||(float)$d['commission_rate']<=0))
   throw ValidationException::withMessages(['commission_rate'=>'A positive commission rate is required.']);
  if($d['commission_mode']==='fixed' && empty($d['fixed_amount']))
   throw ValidationException::withMessages(['fixed_amount'=>'Enter the fixed commission amount.']);
  $id=DB::transaction(function()use($r,$d){
   $lease=DB::table('leases')->whereNull('deleted_at')->where('id',$d['lease_id'])->lockForUpdate()->first();abort_unless($lease,404);
   if(!in_array($lease->status,['active','renewal_due'],true))throw ValidationException::withMessages(['lease_id'=>'Only an active leasing contract may generate a brokerage deal.']);
   if(DB::table('leasing_deals')->where('lease_id',$lease->id)->whereIn('status',['submitted','approved'])->exists())
    throw ValidationException::withMessages(['lease_id'=>'A commission deal already exists for this lease.']);
   $unit=DB::table('units')->where('id',$lease->unit_id)->whereNull('deleted_at')->first();abort_unless($unit,404);
   $property=DB::table('properties')->where('id',$unit->property_id)->whereNull('deleted_at')->first();abort_unless($property,404);
   if(!in_array((int)$d['payer_contact_id'],array_filter([(int)$lease->tenant_contact_id,(int)$property->owner_contact_id]),true))
    throw ValidationException::withMessages(['payer_contact_id'=>'The payer must be the tenant or property owner on this lease.']);
   $amount=(float)($d['commission_mode']==='fixed'?$d['fixed_amount']:(float)$lease->annual_rent*(float)$d['commission_rate']/100);
   $cents=(int)round($amount*100);if($cents<=0)throw ValidationException::withMessages(['commission_rate'=>'Commission must be greater than zero.']);
   $taxCents=(int)round($cents*(float)$d['tax_rate']/100);
   $shareCents=(int)round($cents*(float)$d['employee_share_rate']/100);
   // Agents cannot choose another employee; admins/accounting reviewers can specify one.
   $employeeId=$r->user()->employee_id;
   if($r->user()->canPermission('accounting.deals_approve') && $r->user()->canResource('employees','view'))$employeeId=$d['employee_id']??$employeeId;
   if($shareCents>0 && !$employeeId)throw ValidationException::withMessages(['employee_share_rate'=>'Link your user to an employee profile, or request 0% staff share.']);
   $payload=['deal_no'=>'KP-LEASE-'.strtoupper(bin2hex(random_bytes(4))),
      'lease_id'=>$lease->id,'payer_contact_id'=>$d['payer_contact_id'],'employee_id'=>$employeeId,
      'commission_mode'=>$d['commission_mode'],'commission_rate'=>$d['commission_mode']==='percent'?$d['commission_rate']:null,
      'commission_amount'=>$cents/100,'tax_rate'=>$d['tax_rate'],'tax_amount'=>$taxCents/100,'invoice_total'=>($cents+$taxCents)/100,
      'employee_share_rate'=>$d['employee_share_rate'],'employee_share_amount'=>$shareCents/100,
      'status'=>'submitted','notes'=>$d['notes']??null,'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()];
   $id=DB::table('leasing_deals')->insertGetId($payload);
   $this->audit($r,$id,'submitted',['lease_id'=>$lease->id,'commission'=>$cents/100]);return $id;
  },3);
  return redirect()->route('crm.deals.show',$id)->with('success','Commission deal submitted. Accounting must approve before invoicing.');
 }
 public function show(Request $r,int $id){
  $deal=$this->one($r,$id);
  $accounts=($r->user()->canPermission('accounting.deals_payout') || ($r->user()->canPermission('accounting.deals_view') && $r->user()->canResource('payments','create')))?DB::table('accounts')->whereNull('deleted_at')->where('status','active')->where('type','asset')->where('code','!=','1010')->orderBy('code')->get():collect();
  return view('crm.finance.deals.show',compact('deal','accounts'));
 }
 public function approve(Request $r,int $id){
  $this->permit($r,'accounting.deals_view');$this->permit($r,'accounting.deals_approve');
  DB::transaction(function()use($r,$id){
   $deal=DB::table('leasing_deals')->where('id',$id)->lockForUpdate()->first();abort_unless($deal,404);
   if($deal->status!=='submitted')throw ValidationException::withMessages(['status'=>'Deal was already reviewed.']);
   $hodStage=DB::table('account_deal_stage_reviews')->where('leasing_deal_id',$id)->where('stage','hod')->where('decision','approved')->exists();
   $accountsStage=DB::table('account_deal_stage_reviews')->where('leasing_deal_id',$id)->where('stage','accounts')->where('decision','approved')->exists();
   if(!$hodStage||!$accountsStage)throw ValidationException::withMessages(['status'=>'Complete the HOD and Accounts approval stages before final invoice posting.']);
   if((int)$deal->created_by===$r->user()->id&&!in_array($r->user()->role,['owner','admin'],true))
    throw ValidationException::withMessages(['status'=>'A different accountant must approve this deal.']);
   $lease=DB::table('leases')->whereNull('deleted_at')->where('id',$deal->lease_id)->first();
   if(!$lease||!in_array($lease->status,['active','renewal_due'],true))throw ValidationException::withMessages(['lease_id'=>'The linked lease is no longer active.']);
   $unit=DB::table('units')->whereNull('deleted_at')->where('id',$lease->unit_id)->first();
   $property=$unit?DB::table('properties')->whereNull('deleted_at')->where('id',$unit->property_id)->first():null;
   if(!$property || !in_array((int)$deal->payer_contact_id,array_filter([(int)$lease->tenant_contact_id,(int)$property->owner_contact_id]),true))
     throw ValidationException::withMessages(['payer_contact_id'=>'The payer no longer matches the active lease tenant or property owner.']);
   if(DB::table('leasing_deals')->where('lease_id',$lease->id)->where('status','approved')->exists())
    throw ValidationException::withMessages(['lease_id'=>'Another deal has already been approved on this lease.']);
   $invoiceNo='KP-COM-'.$deal->id;
   $today=now()->toDateString();
   $invoiceId=DB::table('invoices')->insertGetId(['invoice_no'=>$invoiceNo,'contact_id'=>$deal->payer_contact_id,
       'lease_id'=>$deal->lease_id,'sale_id'=>null,'issued_on'=>$today,'due_date'=>now()->addDays(30)->toDateString(),
       'total_amount'=>$deal->invoice_total,'paid_amount'=>0,'status'=>'unpaid','description'=>'Brokerage commission · '.$deal->deal_no.' · tax '.$deal->tax_rate.'%',
       'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
   CrmLedger::post('KP-DEAL-'.$id,$today,'Brokerage commission '.$deal->deal_no,CrmLedger::code('1200'),CrmLedger::code('4200'),(float)$deal->commission_amount,$r->user()->id);
   if((float)$deal->tax_amount>0)CrmLedger::post('KP-DEAL-VAT-'.$id,$today,'Tax liability on '.$deal->deal_no,CrmLedger::code('1200'),CrmLedger::code('2200'),(float)$deal->tax_amount,$r->user()->id);
   DB::table('leasing_deals')->where('id',$id)->update(['status'=>'approved','invoice_id'=>$invoiceId,'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
   $this->audit($r,$id,'approved',['invoice_id'=>$invoiceId,'amount'=>$deal->invoice_total]);
  },3);
  return redirect()->route('crm.deals.show',$id)->with('success','Deal approved. Commission invoice and balanced journal entries posted.');
 }
 public function reject(Request $r,int $id){
  $this->permit($r,'accounting.deals_view');$this->permit($r,'accounting.deals_approve');
  $d=$r->validate(['review_note'=>['required','string','min:3','max:1000']]);
  DB::transaction(function()use($r,$id,$d){
   $deal=DB::table('leasing_deals')->where('id',$id)->lockForUpdate()->first();abort_unless($deal,404);
   if($deal->status!=='submitted')throw ValidationException::withMessages(['status'=>'Deal was already reviewed.']);
   DB::table('leasing_deals')->where('id',$id)->update(['status'=>'rejected','review_note'=>$d['review_note'],'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
   $this->audit($r,$id,'rejected');
  });
  return redirect()->route('crm.deals.show',$id)->with('success','Deal rejected. No invoice was issued.');
 }
 public function receipt(Request $r,int $id){
  $this->permit($r,'accounting.deals_view');$this->permit($r,'payments.create');
  $d=$r->validate([
    'amount'=>['required','numeric','gt:0','max:100000000'],
    'paid_on'=>['required','date_format:Y-m-d'],
    'method'=>['required',Rule::in(['bank_transfer','cash','cheque','card'])],
    'account_id'=>['required','integer',Rule::exists('accounts','id')->whereNull('deleted_at')->where('status','active')],
    'bank_reference'=>['nullable','string','max:500'],
  ]);
  if($d['paid_on']>now()->toDateString())throw ValidationException::withMessages(['paid_on'=>'Future receipt date not allowed.']);
  DB::transaction(function()use($r,$id,$d){
   $deal=DB::table('leasing_deals')->where('id',$id)->lockForUpdate()->first();abort_unless($deal,404);
   if($deal->status!=='approved'||!$deal->invoice_id)throw ValidationException::withMessages(['status'=>'Approve the deal first.']);
   $invoice=DB::table('invoices')->where('id',$deal->invoice_id)->whereNull('deleted_at')->lockForUpdate()->first();
   if(!$invoice||$invoice->status==='cancelled')throw ValidationException::withMessages(['invoice_id'=>'Invoice is unavailable.']);
   $account=DB::table('accounts')->where('id',$d['account_id'])->whereNull('deleted_at')->where('status','active')->first();
   if(!$account||$account->type!=='asset'||$account->code==='1010')throw ValidationException::withMessages(['account_id'=>'Use an active bank/general cash account, not a petty cash fund.']);
   $data=['receipt_no'=>'KP-BROK-REC-'.strtoupper(bin2hex(random_bytes(5))),
     'contact_id'=>$deal->payer_contact_id,'invoice_id'=>$invoice->id,'installment_id'=>null,
     'amount'=>$d['amount'],'paid_on'=>$d['paid_on'],'method'=>$d['method'],'account_id'=>$account->id,
     'bank_reference'=>$d['bank_reference']??null,'notes'=>'Brokerage collection for '.$deal->deal_no];
   CrmLedger::validatePayment($data);
   $paymentId=DB::table('payments')->insertGetId(array_merge($data,['created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]));
   CrmLedger::onCreate('payments',$paymentId,$data,$r->user()->id);
   DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>'payments','record_id'=>$paymentId,
     'action'=>'created','details'=>json_encode(['deal_id'=>$id,'invoice_id'=>$invoice->id]),
     'ip'=>$r->ip(),'created_at'=>now()]);
  },3);
  return redirect()->route('crm.deals.show',$id)->with('success','Receipt recorded and invoice balance updated.');
 }
 public function payout(Request $r,int $id){
  $this->permit($r,'accounting.deals_view');$this->permit($r,'accounting.deals_payout');
  $d=$r->validate(['account_id'=>['required','integer',Rule::exists('accounts','id')->whereNull('deleted_at')->where('status','active')],
     'paid_on'=>['required','date_format:Y-m-d']]);
  if($d['paid_on']>now()->toDateString())throw ValidationException::withMessages(['paid_on'=>'Future payout date not allowed.']);
  DB::transaction(function()use($r,$id,$d){
   $deal=DB::table('leasing_deals')->where('id',$id)->lockForUpdate()->first();abort_unless($deal,404);
   if($deal->status!=='approved'||$deal->paid_on||$deal->payout_journal_id)
    throw ValidationException::withMessages(['status'=>'Only an approved and unpaid deal can be paid.']);
   if($deal->employee_id && !DB::table('employees')->whereNull('deleted_at')->where('id',$deal->employee_id)->exists())
     throw ValidationException::withMessages(['employee_id'=>'The commission employee profile is inactive or archived.']);
   if((float)$deal->employee_share_amount<=0||!$deal->employee_id)
    throw ValidationException::withMessages(['status'=>'No employee commission is allocated to this deal.']);
   $invoice=DB::table('invoices')->whereNull('deleted_at')->where('id',$deal->invoice_id)->lockForUpdate()->first();
   if(!$invoice||$invoice->status!=='paid'||(float)$invoice->paid_amount+0.005<(float)$invoice->total_amount)
    throw ValidationException::withMessages(['invoice_id'=>'Collect the entire brokerage invoice before paying the employee.']);
   $account=DB::table('accounts')->where('id',$d['account_id'])->whereNull('deleted_at')->where('status','active')->first();
   if(!$account||$account->type!=='asset'||$account->code==='1010')throw ValidationException::withMessages(['account_id'=>'Choose a valid bank or general cash asset account (not petty cash).']);
   $ref='KP-DEAL-PAY-'.$id;
   CrmLedger::post($ref,$d['paid_on'],'Employee brokerage commission · '.$deal->deal_no,
     CrmLedger::code('5200'),(int)$account->id,(float)$deal->employee_share_amount,$r->user()->id);
   $journalId=DB::table('journal_entries')->where('entry_no',$ref)->value('id');
   DB::table('leasing_deals')->where('id',$id)->update(['payout_journal_id'=>$journalId,'paid_on'=>$d['paid_on'],
      'payout_account_id'=>$account->id,'paid_by'=>$r->user()->id,'updated_at'=>now()]);
   $this->audit($r,$id,'commission_paid',['journal_entry_id'=>$journalId]);
  },3);
  return redirect()->route('crm.deals.show',$id)->with('success','Employee commission payout posted.');
 }
}
