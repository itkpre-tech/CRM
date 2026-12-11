<?php
namespace App\Http\Controllers;

use App\Services\CrmLedger;
use App\Support\Installments as I;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class InstallmentsController extends Controller
{
    private function permit(Request $r,string $action): void {abort_unless(I::can($r->user(),$action),403);}
    private function query() {
        return DB::table('installments as i')
            ->leftJoin('leases as l','l.id','=','i.lease_id')->leftJoin('sales as s','s.id','=','i.sale_id')
            ->leftJoin('units as u',fn($j)=>$j->on('u.id','=',DB::raw('COALESCE(l.unit_id,s.unit_id)')))
            ->leftJoin('properties as p','p.id','=','u.property_id')
            ->leftJoin('contacts as c',fn($j)=>$j->on('c.id','=',DB::raw('COALESCE(l.tenant_contact_id,s.buyer_contact_id)')))
            ->whereNull('i.deleted_at')->select('i.*','u.unit_number','p.id as property_id','p.title as property_name','p.owner_contact_id','c.name as client_name')
            ->selectRaw('COALESCE(l.contract_no,s.contract_no) as contract_no');
    }
    private function receipts() {
        return DB::table('payments')->whereNull('deleted_at')->whereNotNull('installment_id')->groupBy('installment_id')
            ->select('installment_id')->selectRaw('SUM(amount) as receipt_total, MAX(paid_on) as received_on');
    }
    private function settlementQuery() {
        return $this->query()->joinSub($this->receipts(),'rec','rec.installment_id','=','i.id')
            ->leftJoin('installment_settlement_items as si','si.installment_id','=','i.id')->whereNull('si.id')
            ->whereNotNull('i.lease_id')->whereNull('i.sale_id')->where('i.status','paid')->where('i.collection_state','scheduled')
            ->whereNull('l.deleted_at')->whereNull('u.deleted_at')->whereNull('p.deleted_at')->whereNotNull('p.owner_contact_id')
            ->whereColumn('rec.receipt_total','i.amount')->whereColumn('rec.receipt_total','i.paid_amount')
            ->addSelect('rec.receipt_total','rec.received_on');
    }
    public function index(Request $r,string $page) {
        abort_unless(isset(I::PAGES[$page]),404);
        $this->permit($r,match($page){'settlements'=>'settlements','received'=>'received',default=>'view'});
        $filters=$r->validate(['q'=>'nullable|string|max:120','property_id'=>'nullable|integer|min:1','landlord_id'=>'nullable|integer|min:1','unit_id'=>'nullable|integer|min:1','contract'=>'nullable|string|max:190','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d','status'=>'nullable|in:unpaid,partial,paid,cancelled,bounced,replaced','edit'=>'nullable|integer|min:1','settlement'=>'nullable|integer|min:1']);
        if(!empty($filters['from'])&&!empty($filters['to'])&&$filters['from']>$filters['to'])I::fail('to','End date must be on or after start date.');
        $landlords=DB::table('contacts as c')->join('properties as p','p.owner_contact_id','=','c.id')->whereNull('p.deleted_at')->whereNull('c.deleted_at')->distinct()->orderBy('c.name')->get(['c.id','c.name']);
        $properties=DB::table('properties as p')->leftJoin('contacts as c','c.id','=','p.owner_contact_id')->whereNull('p.deleted_at')->when(!empty($filters['landlord_id']),fn($x)=>$x->where('p.owner_contact_id',$filters['landlord_id']))->orderBy('p.title')->get(['p.id','p.title','p.reference','p.owner_contact_id','c.name as landlord_name']);
        $units=empty($filters['property_id'])?collect():DB::table('units')->whereNull('deleted_at')->where('property_id',$filters['property_id'])->orderBy('unit_number')->get(['id','unit_number']);
        $paidAsOptions=DB::table('rems_admin_definitions')->where('category','Payment Paid As')->where('active',true)->orderBy('name')->pluck('name');
        $accounts=I::can($r->user(),'receive')||I::can($r->user(),'correction')?DB::table('accounts')->whereNull('deleted_at')->where('type','asset')->where('status','active')->whereNotIn('code',['1200','1010'])->orderBy('code')->get(['id','code','name']):collect();
        $edit=null;$history=collect();$banks=collect();$landlord=null;$settlements=collect();$detail=null;$allocations=collect();$items=collect();$payments=collect();
        $q=$page==='settlements'?$this->settlementQuery():$this->query();
        if($page==='replace')$q->where('i.status','unpaid')->where('i.collection_state','scheduled')->where('i.paid_amount',0);
        if($page==='received'){
            // Keep fully reversed installments discoverable in the received-history register.
            $past=DB::table('payments')->whereNotNull('installment_id')->groupBy('installment_id')->select('installment_id')->selectRaw('MAX(paid_on) as received_on, SUM(CASE WHEN deleted_at IS NULL THEN amount ELSE 0 END) as receipt_total');
            $q->joinSub($past,'rec','rec.installment_id','=','i.id')->addSelect('rec.received_on','rec.receipt_total');
        }
        if(!empty($filters['property_id']))$q->where('p.id',$filters['property_id']);
        if(!empty($filters['landlord_id']))$q->where('p.owner_contact_id',$filters['landlord_id']);
        if(!empty($filters['unit_id']))$q->where('u.id',$filters['unit_id']);
        if(!empty($filters['contract']))$q->where(fn($x)=>$x->where('l.contract_no',$filters['contract'])->orWhere('s.contract_no',$filters['contract']));
        if(!empty($filters['q'])){$search='%'.$filters['q'].'%';$q->where(fn($x)=>$x->where('i.reference','like',$search)->orWhere('p.title','like',$search)->orWhere('c.name','like',$search)->orWhere('l.contract_no','like',$search)->orWhere('s.contract_no','like',$search));}
        $dateColumn=in_array($page,['received','settlements'],true)?'rec.received_on':'i.due_date';
        if(!empty($filters['from']))$q->where($dateColumn,'>=',$filters['from']);
        if(!empty($filters['to']))$q->where($dateColumn,'<=',$filters['to']);
        if(!empty($filters['status'])&&$page==='update'){
            if(in_array($filters['status'],['bounced','replaced'],true))$q->where('i.collection_state',$filters['status']);else $q->where('i.status',$filters['status']);
        }
        if($page==='settlements'){
            // Require a property and explicit period before offering any eligible payments.
            $property=$properties->firstWhere('id',(int)($filters['property_id']??0));
            if($property&&$property->owner_contact_id){
                $landlord=DB::table('contacts')->whereNull('deleted_at')->where('id',$property->owner_contact_id)->first(['id','name']);
                if($landlord)$banks=DB::table('installment_landlord_banks')->where('landlord_id',$landlord->id)->where('active',true)->orderBy('bank_name')->get(['id','bank_name','branch','bank_code','account_last4']);
            }
            if(!$landlord||empty($filters['from'])||empty($filters['to']))$q->whereRaw('1 = 0');
            $sq=DB::table('installment_settlements as st')->join('properties as p','p.id','=','st.property_id')->join('contacts as c','c.id','=','st.landlord_id')->select('st.*','p.title as property_name','c.name as landlord_name');
            if($property)$sq->where('st.property_id',$property->id);
            $settlements=$sq->orderByDesc('st.id')->paginate(20,['*'],'history_page')->withQueryString();
            if(!empty($filters['settlement'])){
                $detail=(clone $sq)->where('st.id',$filters['settlement'])->first()??abort(404);
                $items=DB::table('installment_settlement_items as si')->join('installments as i','i.id','=','si.installment_id')->where('si.settlement_id',$detail->id)->get(['i.reference','si.amount','si.received_on']);
                $allocations=DB::table('installment_settlement_allocations as a')->join('installment_landlord_banks as b','b.id','=','a.bank_id')->where('a.settlement_id',$detail->id)->get(['b.bank_name','b.account_last4','a.amount']);
            }
        }
        if(!empty($filters['edit'])&&in_array($page,['update','received'],true)){
            $edit=$this->query()->where('i.id',$filters['edit'])->first()??abort(404);
            $history=DB::table('installment_events')->where('installment_id',$edit->id)->orderByDesc('id')->get();
            if($page==='received'){
                $payments=DB::table('payments as p')->leftJoin('installment_receipt_corrections as rc','rc.original_payment_id','=','p.id')->where('p.installment_id',$edit->id)->orderByDesc('p.id')->get(['p.id','p.receipt_no','p.amount','p.paid_on','p.method','p.bank_reference','p.notes','p.deleted_at','p.invoice_id','rc.replacement_payment_id','rc.reason']);
                $edit->settled=DB::table('installment_settlement_items')->where('installment_id',$edit->id)->exists();
            }
        }
        $rows=$q->orderBy($dateColumn)->orderBy('i.id')->paginate(25)->withQueryString();
        return view('crm.installments.index',compact('page','filters','rows','properties','landlords','units','paidAsOptions','accounts','edit','history','banks','landlord','settlements','detail','allocations','items','payments'));
    }
    private function lock(int $id): object {
        return DB::table('installments')->whereNull('deleted_at')->where('id',$id)->lockForUpdate()->first()??abort(404);
    }
    private function contract(object $i): object {
        if((bool)$i->lease_id===(bool)$i->sale_id)I::fail('installment','Installment must belong to exactly one contract.');
        $lease=(bool)$i->lease_id;$table=$lease?'leases':'sales';$id=$lease?$i->lease_id:$i->sale_id;
        $c=DB::table($table)->whereNull('deleted_at')->where('id',$id)->lockForUpdate()->first();
        if(!$c||!($client=$lease?$c->tenant_contact_id:$c->buyer_contact_id)||!DB::table('contacts')->whereNull('deleted_at')->where('id',$client)->exists())I::fail('installment','Contract or client is missing.');
        return (object)['id'=>$id,'key'=>$lease?'lease_id':'sale_id','client'=>$client,'unit'=>$c->unit_id];
    }
    private function outstanding(object $i): int {
        if($i->collection_state!=='scheduled'||!in_array($i->status,['unpaid','partial'],true))I::fail('installment','This installment is not outstanding.');
        $actual=I::cents((string)DB::table('payments')->whereNull('deleted_at')->where('installment_id',$i->id)->sum('amount'));
        if($actual!==I::cents((string)($i->paid_amount??0)))I::fail('installment','Receipt balance needs reconciliation before this operation.');
        $balance=I::cents((string)$i->amount)-$actual;
        if($balance<=0)I::fail('installment','No outstanding amount.');return $balance;
    }
    private function event(Request $r,int $id,string $action,array $details): void {
        $json=json_encode($details,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        DB::table('installment_events')->insert(['installment_id'=>$id,'action'=>$action,'details'=>$json,'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>'installments','record_id'=>$id,'action'=>$action,'details'=>$json,'ip'=>$r->ip(),'created_at'=>now()]);
    }
    private function newInstallment(Request $r,object $old,int $amount,string $date,array $meta): int {
        if($amount<=0||$amount>9999999999999999)I::fail('amount','Replacement amount outside supported range.');
        return DB::table('installments')->insertGetId(array_merge(['reference'=>'INS-'.Str::uuid(),'lease_id'=>$old->lease_id,'sale_id'=>$old->sale_id,'due_date'=>$date,'amount'=>I::decimal($amount),'paid_amount'=>'0.00','status'=>'unpaid','collection_state'=>'scheduled','created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()],$meta));
    }
    private function receipt(Request $r,object $i,object $c,array $d,int $amount): int {
        $account=DB::table('accounts')->whereNull('deleted_at')->where('id',$d['account_id'])->where('status','active')->where('type','asset')->whereNotIn('code',['1200','1010'])->first();
        if(!$account)I::fail('account_id','Choose an active receipt account, not receivables or PDC clearing.');
        $data=['receipt_no'=>'INS-REC-'.Str::uuid(),'contact_id'=>$c->client,'invoice_id'=>null,'installment_id'=>$i->id,'paid_on'=>$d['date'],'amount'=>I::decimal($amount),'method'=>$d['method'],'account_id'=>$account->id,'bank_reference'=>$d['bank_reference']??null,'notes'=>$d['notes']??null];
        CrmLedger::validatePayment($data);
        $id=DB::table('payments')->insertGetId($data+['created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        CrmLedger::onCreate('payments',$id,$data,$r->user()->id);
        return $id;
    }
    public function update(Request $r,int $id) {
        $this->permit($r,'update');
        $d=$r->validate(['action'=>'required|in:receive,bounce,details','expected_paid'=>I::MONEY,'date'=>'nullable|required_if:action,receive,bounce|date_format:Y-m-d|before_or_equal:today','next_due'=>'nullable|required_if:action,bounce|date_format:Y-m-d','amount'=>['nullable','required_if:action,receive','regex:/^\d{1,12}(?:\.\d{1,2})?$/'],'penalty'=>['nullable','regex:/^\d{1,12}(?:\.\d{1,2})?$/'],'account_id'=>'nullable|required_if:action,receive|integer|min:1','method'=>['nullable','required_if:action,receive',Rule::in(I::MODES)],'bank_reference'=>'nullable|string|max:190','bank_description'=>'nullable|string|max:190','paid_as'=>'nullable|string|max:100','payment_description'=>'nullable|string|max:190','notes'=>'nullable|string|max:2000']);
        if($d['action']==='receive')$this->permit($r,'receive');if($d['action']==='bounce')$this->permit($r,'replace');
        DB::transaction(function()use($r,$id,$d){
            $i=$this->lock($id);$balance=$this->outstanding($i);$c=$this->contract($i);
            if(I::cents((string)($i->paid_amount??0))!==I::cents($d['expected_paid']))I::fail('expected_paid','Balance changed. Reload the installment.');
            $meta=['notes'=>$d['notes']??null,'payment_description'=>$d['payment_description']??$i->payment_description,'paid_as'=>$d['paid_as']??null,'bank_description'=>$d['bank_description']??null,'updated_at'=>now()];
            if(!empty($d['method']))$meta['payment_mode']=$d['method'];
            if($d['action']==='details'){DB::table('installments')->where('id',$id)->update($meta);$this->event($r,$id,'details_updated',['previous_notes'=>$i->notes]);return;}
            if($d['date']<$i->due_date)I::fail('date','The collection date cannot be before the scheduled due date.');
            $penalty=I::cents($d['penalty']??'0');
            if($d['action']==='bounce'){
                if(trim((string)($d['notes']??''))==='')I::fail('notes','Record the reason for the bounced cheque.');
                if(I::cents((string)($i->paid_amount??0))!==0||DB::table('payments')->whereNull('deleted_at')->where('installment_id',$id)->exists())I::fail('installment','A partially received installment cannot be bounced. Correct the receipt first.');
                if($d['next_due']<$d['date'])I::fail('next_due','Replacement due date cannot precede the bounce date.');
                if(($i->payment_mode!==null&&$i->payment_mode!=='cheque')||($d['method']??$i->payment_mode)!=='cheque')I::fail('method','Only cheque installments may be marked bounced.');
                $child=$this->newInstallment($r,$i,$balance+$penalty,$d['next_due'],['source_installment_id'=>$id,'penalty_amount'=>I::decimal(I::cents((string)$i->penalty_amount)+$penalty),'payment_mode'=>'cheque','payment_description'=>$meta['payment_description'],'paid_as'=>$meta['paid_as'],'bank_description'=>$meta['bank_description'],'notes'=>$meta['notes']]);
                DB::table('installments')->where('id',$id)->update($meta+['status'=>'cancelled','collection_state'=>'bounced','collection_date'=>$d['date']]);
                $this->event($r,$id,'bounced',['replacement_id'=>$child,'penalty'=>I::decimal($penalty),'date'=>$d['date']]);
                $this->event($r,$child,'bounce_replacement',['source_id'=>$id]);return;
            }
            // Penalty is explicit additional receivable on the schedule, never a hidden receipt amount.
            $amount=I::cents($d['amount']);if($amount<=0||$amount>$balance+$penalty)I::fail('amount','Receipt must be positive and no greater than the outstanding balance plus penalty.');
            if($penalty){$total=I::cents((string)$i->amount)+$penalty;if($total>9999999999999999)I::fail('penalty','Amount outside supported range.');DB::table('installments')->where('id',$id)->update(['amount'=>I::decimal($total),'penalty_amount'=>I::decimal(I::cents((string)$i->penalty_amount)+$penalty)]);}
            $payment=$this->receipt($r,$i,$c,$d,$amount);
            DB::table('installments')->where('id',$id)->update($meta+['collection_date'=>$d['date']]);
            $this->event($r,$id,'receipt_posted',['payment_id'=>$payment,'amount'=>I::decimal($amount),'penalty'=>I::decimal($penalty),'date'=>$d['date']]);
        },3);
        return redirect()->route('crm.installments.index',['page'=>'update','edit'=>$id])->with('success','Installment updated.');
    }
    public function bulkReceive(Request $r) {
        $this->permit($r,'receive');
        $d=$r->validate(['ids'=>'required|array|min:1|max:25','ids.*'=>'required|integer|min:1|distinct','expected'=>'required|array|max:25','expected.*'=>I::MONEY,'date'=>'required|date_format:Y-m-d|before_or_equal:today','account_id'=>'required|integer|min:1','method'=>['required',Rule::in(I::MODES)],'notes'=>'nullable|string|max:2000','bank_reference'=>'nullable|string|max:190']);
        DB::transaction(function()use($r,$d){
            $ids=array_map('intval',$d['ids']);sort($ids);
            foreach($ids as $id){
                $i=$this->lock($id);$balance=$this->outstanding($i);$c=$this->contract($i);
                if(!isset($d['expected'][$id])||I::cents((string)($i->paid_amount??0))!==I::cents($d['expected'][$id]))I::fail('ids','A selected balance changed. Reload the list.');
                if($d['date']<$i->due_date)I::fail('date','All selected installments must be due on or before the receipt date.');
                if($balance>99999999999999)I::fail('ids','Selected amount exceeds the receipt limit; record a partial receipt instead.');
                $receipt=$this->receipt($r,$i,$c,$d,$balance);
                DB::table('installments')->where('id',$id)->update(['payment_mode'=>$d['method'],'collection_date'=>$d['date'],'updated_at'=>now()]);
                $this->event($r,$id,'receipt_posted',['payment_id'=>$receipt,'amount'=>I::decimal($balance),'date'=>$d['date'],'batch'=>true]);
            }
        },3);
        return redirect()->route('crm.installments.index','update')->with('success','Selected outstanding balances received and posted to Accounting.');
    }
    public function replace(Request $r) {
        $this->permit($r,'replace');
        $d=$r->validate(['ids'=>'required|array|min:1|max:25','ids.*'=>'required|integer|min:1|distinct','count'=>'required|integer|min:1|max:60','date'=>'required|date_format:Y-m-d','interval'=>'required|in:same,monthly','method'=>['required',Rule::in(I::MODES)],'bank_description'=>'nullable|string|max:190','paid_as'=>'nullable|string|max:100','payment_description'=>'nullable|string|max:190','notes'=>'required|string|max:2000']);
        DB::transaction(function()use($r,$d){
            $ids=array_map('intval',$d['ids']);sort($ids);$old=[];$total=0;$penalty=0;$key=null;$contract=null;
            foreach($ids as $id){$i=$this->lock($id);$balance=$this->outstanding($i);$c=$this->contract($i);
                if($i->status!=='unpaid'||I::cents((string)($i->paid_amount??0))!==0)I::fail('ids','Only wholly unpaid installments may be replaced.');
                if($key!==null&&($key!==$c->key||$contract!==$c->id))I::fail('ids','Select installments from one contract only.');
                $key=$c->key;$contract=$c->id;$old[]=$i;$total+=$balance;$penalty+=I::cents((string)$i->penalty_amount);
            }
            $parts=I::split($total,(int)$d['count']);$new=[];$remainingPenalty=$penalty;$start=CarbonImmutable::parse($d['date']);
            foreach($parts as $n=>$part){$date=$d['interval']==='monthly'?$start->addMonthsNoOverflow($n)->toDateString():$d['date'];$p=min($part,$remainingPenalty);$remainingPenalty-=$p;$new[]=$this->newInstallment($r,$old[0],$part,$date,['penalty_amount'=>I::decimal($p),'payment_mode'=>$d['method'],'payment_description'=>$d['payment_description']??null,'paid_as'=>$d['paid_as']??null,'bank_description'=>$d['bank_description']??null,'notes'=>$d['notes']]);}
            foreach($old as $i){DB::table('installments')->where('id',$i->id)->update(['status'=>'cancelled','collection_state'=>'replaced','collection_date'=>now()->toDateString(),'updated_at'=>now()]);$this->event($r,$i->id,'replaced',['replacement_ids'=>$new,'reason'=>$d['notes']]);}
            foreach($new as $id)$this->event($r,$id,'replacement_created',['source_ids'=>$ids]);
        },3);
        return redirect()->route('crm.installments.index','replace')->with('success','Replacement schedule created; original installments retained.');
    }
    public function bank(Request $r) {
        $this->permit($r,'settlements');
        $d=$r->validate(['property_id'=>'required|integer|min:1','bank_name'=>'required|string|max:190','bank_code'=>'nullable|string|max:80','branch'=>'nullable|string|max:190','account_number'=>'required|string|max:80|regex:/^[A-Za-z0-9 -]{4,80}$/']);
        DB::transaction(function()use($r,$d){
            $p=DB::table('properties')->whereNull('deleted_at')->where('id',$d['property_id'])->lockForUpdate()->first()??abort(404);
            $owner=DB::table('contacts')->whereNull('deleted_at')->where('id',$p->owner_contact_id)->lockForUpdate()->first();if(!$owner)I::fail('property_id','Property has no active landlord record.');
            $number=strtoupper(str_replace([' ','-'],'',$d['account_number']));if(strlen($number)<4)I::fail('account_number','Enter a valid account number.');
            foreach(DB::table('installment_landlord_banks')->where('landlord_id',$owner->id)->get() as $bank)if(Crypt::decryptString($bank->account_ciphertext)===$number)I::fail('account_number','This landlord account is already registered.');
            $id=DB::table('installment_landlord_banks')->insertGetId(['landlord_id'=>$owner->id,'bank_name'=>$d['bank_name'],'bank_code'=>$d['bank_code']??null,'branch'=>$d['branch']??null,'account_ciphertext'=>Crypt::encryptString($number),'account_last4'=>substr($number,-4),'created_at'=>now(),'updated_at'=>now()]);
            DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>'installment_landlord_banks','record_id'=>$id,'action'=>'created','details'=>json_encode(['landlord_id'=>$owner->id]),'ip'=>$r->ip(),'created_at'=>now()]);
        },3);
        return redirect()->route('crm.installments.index',['page'=>'settlements','property_id'=>$d['property_id']])->with('success','Landlord account saved. Re-select the settlement period.');
    }
    public function settle(Request $r) {
        $this->permit($r,'settlements');
        $d=$r->validate(['property_id'=>'required|integer|min:1','from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from|before_or_equal:today','ids'=>'required|array|min:1|max:25','ids.*'=>'required|integer|min:1|distinct','allocations'=>'required|array|max:100','allocations.*'=>['nullable','regex:/^\d{1,12}(?:\.\d{1,2})?$/'],'notes'=>'nullable|string|max:2000']);
        DB::transaction(function()use($r,$d){
            $ids=array_map('intval',$d['ids']);sort($ids);foreach($ids as $id){$i=$this->lock($id);$c=$this->contract($i);$unit=DB::table('units')->whereNull('deleted_at')->where('id',$c->unit)->lockForUpdate()->first();if(!$unit||(int)$unit->property_id!==(int)$d['property_id'])I::fail('ids','Selected installment no longer belongs to this property.');}
            $p=DB::table('properties')->whereNull('deleted_at')->where('id',$d['property_id'])->lockForUpdate()->first()??abort(404);
            $landlord=DB::table('contacts')->whereNull('deleted_at')->where('id',$p->owner_contact_id)->first()??abort(422,'Property has no active landlord.');
            $rows=$this->settlementQuery()->where('p.id',$p->id)->whereIn('i.id',$ids)->whereBetween('rec.received_on',[$d['from'],$d['to']])->get();
            if($rows->count()!==count($ids))I::fail('ids','Some installments are no longer eligible or already settled. Reload the list.');
            $total=0;foreach($rows as $i){$total+=I::cents((string)$i->receipt_total);if($i->owner_contact_id!=$landlord->id)I::fail('property_id','Landlord changed.');}
            $alloc=[];$allocated=0;foreach($d['allocations'] as $bank=>$amount){if($amount===null||$amount==='')continue;$cents=I::cents($amount);if(!$cents)continue;
                if(!ctype_digit((string)$bank)||!DB::table('installment_landlord_banks')->where('id',$bank)->where('landlord_id',$landlord->id)->where('active',true)->lockForUpdate()->first())I::fail('allocations','Invalid landlord bank account.');
                $alloc[$bank]=$cents;$allocated+=$cents;
            }
            if($total<=0||$total>9999999999999999||$total!==$allocated)I::fail('allocations','Allocated bank amounts must equal the selected received total exactly.');
            $st=DB::table('installment_settlements')->insertGetId(['reference'=>'SET-'.Str::uuid(),'property_id'=>$p->id,'landlord_id'=>$landlord->id,'period_from'=>$d['from'],'period_to'=>$d['to'],'settled_on'=>now()->toDateString(),'amount'=>I::decimal($total),'notes'=>$d['notes']??null,'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            foreach($rows as $i){DB::table('installment_settlement_items')->insert(['settlement_id'=>$st,'installment_id'=>$i->id,'amount'=>$i->receipt_total,'received_on'=>$i->received_on]);$this->event($r,$i->id,'settled',['settlement_id'=>$st]);}
            foreach($alloc as $bank=>$cents)DB::table('installment_settlement_allocations')->insert(['settlement_id'=>$st,'bank_id'=>$bank,'amount'=>I::decimal($cents)]);
        },3);
        return redirect()->route('crm.installments.index',['page'=>'settlements','property_id'=>$d['property_id']])->with('success','Settlement allocation recorded. No bank transfer was initiated.');
    }
    public function received(Request $r,int $id) {
        $this->permit($r,'received');$this->permit($r,'correction');
        $d=$r->validate(['action'=>'required|in:notes,reverse,replace','payment_id'=>'nullable|required_if:action,reverse,replace|integer|min:1','date'=>'nullable|required_if:action,replace|date_format:Y-m-d|before_or_equal:today','amount'=>['nullable','required_if:action,replace','regex:/^\d{1,12}(?:\.\d{1,2})?$/'],'account_id'=>'nullable|required_if:action,replace|integer|min:1','method'=>['nullable','required_if:action,replace',Rule::in(I::MODES)],'bank_reference'=>'nullable|string|max:190','notes'=>'nullable|string|max:2000','reason'=>'required|string|max:2000']);
        DB::transaction(function()use($r,$id,$d){
            $i=$this->lock($id);if($i->collection_state!=='scheduled'||$i->status==='cancelled')I::fail('installment','This installment cannot be corrected.');
            if(DB::table('installment_settlement_items')->where('installment_id',$id)->exists())I::fail('installment','Settled installments are locked; Accounting must resolve the settlement externally before a correction.');
            if($d['action']==='notes'){if(!DB::table('payments')->whereNull('deleted_at')->where('installment_id',$id)->exists())I::fail('installment','No active receipt.');DB::table('installments')->where('id',$id)->update(['notes'=>$d['notes']??null,'updated_at'=>now()]);$this->event($r,$id,'received_notes',['reason'=>$d['reason'],'previous_notes'=>$i->notes]);return;}
            $p=DB::table('payments')->where('id',$d['payment_id'])->where('installment_id',$id)->whereNull('deleted_at')->lockForUpdate()->first()??abort(404);
            if($p->invoice_id)I::fail('payment_id','Invoice-linked receipts must be corrected through Accounting.');
            $c=$this->contract($i);if((int)$p->contact_id!==(int)$c->client)I::fail('payment_id','Receipt client differs from contract.');
            $sum=I::cents((string)DB::table('payments')->whereNull('deleted_at')->where('installment_id',$id)->sum('amount'));if($sum!==I::cents((string)($i->paid_amount??0)))I::fail('payment_id','Receipt balance requires reconciliation.');
            $j=DB::table('journal_entries')->whereNull('deleted_at')->where('entry_no','AUTO-REC-'.$p->id)->where('status','posted')->first();
            if(!$j||I::cents((string)$j->amount)!==I::cents((string)$p->amount)||I::cents((string)$p->amount)>99999999999999)I::fail('payment_id','Original posted ledger entry is missing, inconsistent or exceeds the supported correction limit.');
            $ref='REV-INS-REC-'.$p->id;
            // Reversal in original period; CrmLedger rejects closed periods. Original receipt and journal remain for audit.
            CrmLedger::post($ref,$p->paid_on,'Reversal of receipt '.$p->receipt_no,(int)$j->credit_account_id,(int)$j->debit_account_id,(float)$p->amount,$r->user()->id);
            $reversal=DB::table('journal_entries')->where('entry_no',$ref)->value('id');
            DB::table('payments')->where('id',$p->id)->update(['deleted_at'=>now(),'updated_at'=>now()]);CrmLedger::refreshTarget('installment',$id);
            $replacement=null;if($d['action']==='replace'){$amount=I::cents($d['amount']);if($amount<=0||$amount>I::cents((string)$i->amount)-($sum-I::cents((string)$p->amount)))I::fail('amount','Corrected receipt exceeds outstanding balance.');$replacement=$this->receipt($r,$i,$c,$d,$amount);}
            DB::table('installment_receipt_corrections')->insert(['original_payment_id'=>$p->id,'replacement_payment_id'=>$replacement,'reversal_journal_id'=>$reversal,'reason'=>$d['reason'],'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('installments')->where('id',$id)->update(['collection_date'=>DB::table('payments')->whereNull('deleted_at')->where('installment_id',$id)->max('paid_on'),'updated_at'=>now()]);
            $this->event($r,$id,'receipt_corrected',['original_payment_id'=>$p->id,'replacement_payment_id'=>$replacement,'reason'=>$d['reason']]);
        },3);
        return redirect()->route('crm.installments.index',['page'=>'received','edit'=>$id])->with('success','Received installment correction saved.');
    }
}
