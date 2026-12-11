<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RemsDealController extends Controller
{
    private function allow(Request $r, string $permission): void { abort_unless($r->user()->canPermission($permission), 403); }
    private function audit(Request $r, int $id, string $action, array $details=[]): void {
        if (DB::getSchemaBuilder()->hasTable('audit_logs')) DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>'account_rems_deals','record_id'=>$id,'action'=>$action,'details'=>json_encode($details),'ip'=>$r->ip(),'created_at'=>now()]);
    }

    public function index(Request $r) {
        $this->allow($r,'accounting.rems_deals_view');
        $deals=DB::table('account_rems_deals as d')->leftJoin('properties as p','p.id','=','d.property_id')->leftJoin('contacts as c','c.id','=','d.client_contact_id')->leftJoin('employees as e','e.id','=','d.employee_id')->orderByDesc('d.id')->paginate(30,['d.*','p.title as property_name','c.name as client_name','e.name as employee_name']);
        return view('crm.finance.rems-deals.index',compact('deals'));
    }

    public function approvals(Request $r) {
        $canHod=$r->user()->canPermission('accounting.deals_hod_review');
        $canAccounts=$r->user()->canPermission('accounting.deals_accounts_review');
        abort_unless($canHod||$canAccounts,403);
        $deals=DB::table('account_rems_deals as d')
            ->leftJoin('contacts as c','c.id','=','d.client_contact_id')->leftJoin('properties as p','p.id','=','d.property_id')
            ->leftJoin('account_rems_deal_stage_reviews as h',function($j){$j->on('h.rems_deal_id','=','d.id')->where('h.stage','=','hod');})
            ->leftJoin('account_rems_deal_stage_reviews as a',function($j){$j->on('a.rems_deal_id','=','d.id')->where('a.stage','=','accounts');})
            ->where('d.status','submitted')->orderByDesc('d.id')
            ->get(['d.*','c.name as client_name','p.title as property_name','h.decision as hod_decision','h.remarks as hod_remarks','a.decision as accounts_decision','a.remarks as accounts_remarks']);
        return view('crm.finance.rems-deals.approvals',compact('deals','canHod','canAccounts'));
    }

    public function create(Request $r) {
        $this->allow($r,'accounting.rems_deals_create');
        $properties=DB::table('properties')->whereNull('deleted_at')->orderBy('title')->get(['id','title']);
        $contacts=DB::table('contacts')->whereNull('deleted_at')->orderBy('name')->get(['id','name','kind']);
        $employees=DB::table('employees')->whereNull('deleted_at')->orderBy('name')->get(['id','name','employee_code','department']);
        return view('crm.finance.rems-deals.create',compact('properties','contacts','employees'));
    }

    public function edit(Request $r,int $id) {
        $this->allow($r,'accounting.rems_deals_create');
        $deal=DB::table('account_rems_deals')->where('id',$id)->first();abort_unless($deal,404);
        abort_unless($deal->status==='submitted' && !DB::table('account_rems_deal_stage_reviews')->where('rems_deal_id',$id)->exists(),403);
        $properties=DB::table('properties')->whereNull('deleted_at')->orderBy('title')->get(['id','title']);
        $contacts=DB::table('contacts')->whereNull('deleted_at')->orderBy('name')->get(['id','name','kind']);
        $employees=DB::table('employees')->whereNull('deleted_at')->orderBy('name')->get(['id','name','employee_code','department']);
        return view('crm.finance.rems-deals.edit',compact('deal','properties','contacts','employees'));
    }

    public function update(Request $r,int $id) {
        $this->allow($r,'accounting.rems_deals_create');
        $deal=DB::table('account_rems_deals')->where('id',$id)->first();abort_unless($deal,404);
        abort_unless($deal->status==='submitted' && !DB::table('account_rems_deal_stage_reviews')->where('rems_deal_id',$id)->exists(),403);
        $d=$r->validate([
            'deal_type'=>['required',Rule::in(['sale','rental','renewal','other'])], 'transaction_date'=>['required','date'],
            'property_id'=>['nullable','integer',Rule::exists('properties','id')->whereNull('deleted_at')],
            'client_contact_id'=>['nullable','integer',Rule::exists('contacts','id')->whereNull('deleted_at')],
            'payer_contact_id'=>['nullable','integer',Rule::exists('contacts','id')->whereNull('deleted_at')],
            'employee_id'=>['nullable','integer',Rule::exists('employees','id')->whereNull('deleted_at')],
            'department'=>['nullable','string','max:100'], 'contract_amount'=>['required','numeric','min:0'],
            'commission_mode'=>['required',Rule::in(['fixed','percent'])], 'commission_rate'=>['nullable','numeric','min:0','max:100'],
            'commission_amount'=>['nullable','numeric','min:0'], 'sharing'=>['nullable','string','max:4000'],
            'proof_reference'=>['nullable','string','max:160'], 'remarks'=>['nullable','string','max:4000'],
        ]);
        if($d['commission_mode']==='percent'){if(empty($d['commission_rate'])||(float)$d['commission_rate']<=0)throw ValidationException::withMessages(['commission_rate'=>'Enter a positive commission rate.']);$d['commission_amount']=round((float)$d['contract_amount']*(float)$d['commission_rate']/100,2);}elseif(!isset($d['commission_amount'])||(float)$d['commission_amount']<=0)throw ValidationException::withMessages(['commission_amount'=>'Enter the fixed commission amount.']);
        $sharing=[];if(!empty($d['sharing'])){$sharing=json_decode($d['sharing'],true);if(!is_array($sharing))throw ValidationException::withMessages(['sharing'=>'Enter sharing allocations as a valid JSON array.']);}
        DB::table('account_rems_deals')->where('id',$id)->update(['deal_type'=>$d['deal_type'],'transaction_date'=>$d['transaction_date'],'property_id'=>$d['property_id']??null,'client_contact_id'=>$d['client_contact_id']??null,'payer_contact_id'=>$d['payer_contact_id']??null,'employee_id'=>$d['employee_id']??null,'department'=>$d['department']??null,'contract_amount'=>$d['contract_amount'],'commission_mode'=>$d['commission_mode'],'commission_rate'=>$d['commission_rate']??null,'commission_amount'=>$d['commission_amount'],'sharing'=>json_encode($sharing),'proof_reference'=>$d['proof_reference']??null,'remarks'=>$d['remarks']??null,'updated_at'=>now()]);
        $this->audit($r,$id,'updated_before_approval');
        return redirect()->route('crm.accounts.rems-deals.show',$id)->with('success','Deal submission updated.');
    }

    public function store(Request $r) {
        $this->allow($r,'accounting.rems_deals_create');
        $d=$r->validate([
            'deal_type'=>['required',Rule::in(['sale','rental','renewal','other'])], 'transaction_date'=>['required','date'],
            'property_id'=>['nullable','integer',Rule::exists('properties','id')->whereNull('deleted_at')],
            'client_contact_id'=>['nullable','integer',Rule::exists('contacts','id')->whereNull('deleted_at')],
            'payer_contact_id'=>['nullable','integer',Rule::exists('contacts','id')->whereNull('deleted_at')],
            'employee_id'=>['nullable','integer',Rule::exists('employees','id')->whereNull('deleted_at')],
            'department'=>['nullable','string','max:100'], 'contract_amount'=>['required','numeric','min:0'],
            'commission_mode'=>['required',Rule::in(['fixed','percent'])], 'commission_rate'=>['nullable','numeric','min:0','max:100'],
            'commission_amount'=>['nullable','numeric','min:0'], 'sharing'=>['nullable','string','max:4000'],
            'proof_reference'=>['nullable','string','max:160'], 'remarks'=>['nullable','string','max:4000'],
        ]);
        if ($d['commission_mode']==='percent') {
            if (empty($d['commission_rate']) || (float)$d['commission_rate']<=0) throw ValidationException::withMessages(['commission_rate'=>'Enter a positive commission rate.']);
            $d['commission_amount']=round((float)$d['contract_amount']*(float)$d['commission_rate']/100,2);
        } elseif (!isset($d['commission_amount']) || (float)$d['commission_amount']<=0) {
            throw ValidationException::withMessages(['commission_amount'=>'Enter the fixed commission amount.']);
        }
        $sharing=[];
        if (!empty($d['sharing'])) { $sharing=json_decode($d['sharing'],true); if(!is_array($sharing)) throw ValidationException::withMessages(['sharing'=>'Enter sharing allocations as a valid JSON array.']); }
        $id=DB::table('account_rems_deals')->insertGetId([
            'deal_no'=>'REMS-'.now()->format('ym').'-'.strtoupper(bin2hex(random_bytes(4))),
            'deal_type'=>$d['deal_type'],'transaction_date'=>$d['transaction_date'],'property_id'=>$d['property_id']??null,
            'client_contact_id'=>$d['client_contact_id']??null,'payer_contact_id'=>$d['payer_contact_id']??null,'employee_id'=>$d['employee_id']??null,
            'department'=>$d['department']??null,'contract_amount'=>$d['contract_amount'],'commission_mode'=>$d['commission_mode'],
            'commission_rate'=>$d['commission_rate']??null,'commission_amount'=>$d['commission_amount'],'sharing'=>json_encode($sharing),
            'proof_reference'=>$d['proof_reference']??null,'remarks'=>$d['remarks']??null,'status'=>'submitted','created_by'=>$r->user()->id,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->audit($r,$id,'submitted',['deal_type'=>$d['deal_type'],'commission_amount'=>$d['commission_amount']]);
        return redirect()->route('crm.accounts.rems-deals.show',$id)->with('success','REMS deal submitted for HOD and Accounts approval.');
    }

    public function show(Request $r,int $id) {
        $this->allow($r,'accounting.rems_deals_view');
        $deal=DB::table('account_rems_deals as d')->leftJoin('properties as p','p.id','=','d.property_id')->leftJoin('contacts as c','c.id','=','d.client_contact_id')->leftJoin('contacts as payer','payer.id','=','d.payer_contact_id')->leftJoin('employees as e','e.id','=','d.employee_id')->where('d.id',$id)->first(['d.*','p.title as property_name','c.name as client_name','payer.name as payer_name','e.name as employee_name']);
        abort_unless($deal,404);
        $reviews=DB::table('account_rems_deal_stage_reviews as r')->leftJoin('users as u','u.id','=','r.reviewed_by')->where('r.rems_deal_id',$id)->orderBy('r.id')->get(['r.*','u.name as reviewer_name']);
        $receipts=DB::table('account_rems_deal_receipts')->where('rems_deal_id',$id)->orderByDesc('payment_date')->get();
        $allocations=DB::table('account_commission_allocations')->where('rems_deal_id',$id)->orderByDesc('id')->get();
        $received=(float)$receipts->sum('actual_received_amount');
        return view('crm.finance.rems-deals.show',compact('deal','reviews','receipts','allocations','received'));
    }

    public function review(Request $r,int $id,string $stage) {
        abort_unless(in_array($stage,['hod','accounts'],true),404);
        $this->allow($r,$stage==='hod'?'accounting.deals_hod_review':'accounting.deals_accounts_review');
        $d=$r->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'remarks'=>['nullable','string','max:2000']]);
        DB::transaction(function()use($r,$id,$stage,$d){
            $deal=DB::table('account_rems_deals')->where('id',$id)->lockForUpdate()->first();abort_unless($deal,404);
            if($deal->status!=='submitted')throw ValidationException::withMessages(['decision'=>'This deal is no longer awaiting approval.']);
            if($stage==='accounts'){$hod=DB::table('account_rems_deal_stage_reviews')->where('rems_deal_id',$id)->where('stage','hod')->first();if(!$hod||$hod->decision!=='approved')throw ValidationException::withMessages(['decision'=>'HOD approval is required before Accounts review.']);}
            if(DB::table('account_rems_deal_stage_reviews')->where('rems_deal_id',$id)->where('stage',$stage)->exists())throw ValidationException::withMessages(['decision'=>'This stage has already been reviewed.']);
            DB::table('account_rems_deal_stage_reviews')->insert(['rems_deal_id'=>$id,'stage'=>$stage,'decision'=>$d['decision'],'remarks'=>$d['remarks']??null,'reviewed_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            if($d['decision']==='rejected')DB::table('account_rems_deals')->where('id',$id)->update(['status'=>'rejected','reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
            elseif($stage==='accounts')DB::table('account_rems_deals')->where('id',$id)->update(['status'=>'approved','reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,$id,$stage.'_'.$d['decision'],['remarks'=>$d['remarks']??null]);
        });
        return back()->with('success','Deal review stage recorded.');
    }

    public function receipt(Request $r,int $id) {
        $this->allow($r,'accounting.rems_deals_create');
        $d=$r->validate(['payer_name'=>['nullable','string','max:180'],'amount'=>['required','numeric','gt:0'],'amount_type'=>['required',Rule::in(['commission','deposit','other'])],'payment_mode'=>['required',Rule::in(['cash','cheque','bank_transfer','draft'])],'payment_date'=>['required','date'],'actual_received_amount'=>['required','numeric','gt:0'],'proof_reference'=>['nullable','string','max:160'],'remarks'=>['nullable','string','max:2000']]);
        $deal=DB::table('account_rems_deals')->where('id',$id)->first();abort_unless($deal,404);if($deal->status==='rejected')throw ValidationException::withMessages(['amount'=>'Receipts cannot be added to a rejected deal.']);
        $receiptId=DB::table('account_rems_deal_receipts')->insertGetId(['rems_deal_id'=>$id,'payer_name'=>$d['payer_name']??null,'amount'=>$d['amount'],'amount_type'=>$d['amount_type'],'payment_mode'=>$d['payment_mode'],'payment_date'=>$d['payment_date'],'actual_received_amount'=>$d['actual_received_amount'],'proof_reference'=>$d['proof_reference']??null,'remarks'=>$d['remarks']??null,'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        $this->audit($r,$id,'receipt_recorded',['receipt_id'=>$receiptId,'amount'=>$d['actual_received_amount']]);
        return back()->with('success','Deal receipt recorded.');
    }
}
