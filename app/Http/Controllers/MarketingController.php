<?php
namespace App\Http\Controllers;

use App\Support\Marketing as M;
use App\Support\CallCenter;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MarketingController extends Controller
{
    private function allow(Request $r,string $page,string $action='view'):void
    {
        abort_unless(isset(M::PAGES[$page]) && M::can($r->user(),$page),403);
        abort_unless(M::can($r->user(),$page,$action),403);
    }
    private function query(string $page):Builder
    {
        $q=DB::table(M::table($page))->whereNull('deleted_at');
        if(in_array($page,['contacts','properties'],true))$q->where('marketing_managed',true);
        if(M::isContract($page))$q->where('kind',M::kind($page));
        if($page==='advertisement')$q->where('activity_type','advertising');
        if($page==='direct')$q->where(fn($b)=>$b->where('activity_type','<>','advertising')->orWhereNull('activity_type'));
        return $q;
    }
    private function lookup(string $page,int $id,bool $lock=false):object
    {
        $q=$this->query($page)->where('id',$id);
        if($lock)$q->lockForUpdate();
        return $q->first()??abort(404);
    }
    private function fail(string $field,string $message):never {throw ValidationException::withMessages([$field=>$message]);}
    private function filter(Request $r):array
    {
        return $r->validate(['q'=>['nullable','string','max:100'],'from'=>['nullable','date_format:Y-m-d'],'to'=>['nullable','date_format:Y-m-d',Rule::when($r->filled('from'),'after_or_equal:from')], 'contact'=>['nullable','integer','min:1'],'campaign'=>['nullable','integer','min:1'],'report'=>['nullable',Rule::in(array_keys(M::REPORTS))],'export'=>['nullable',Rule::in(['csv'])],'fields'=>['nullable','array','max:30'],'fields.*'=>['string','max:80']]);
    }
    private function filtered(string $page,array $f):Builder
    {
        $q=$this->query($page);
        $date=match($page){'campaigns'=>'start_date','advertisement','direct'=>'activity_date','developer-contracts','partnership-contracts'=>'contract_date',default=>'created_at'};
        if(!empty($f['from']))$q->whereDate($date,'>=',$f['from']);
        if(!empty($f['to']))$q->whereDate($date,'<=',$f['to']);
        if(!empty($f['contact'])){
            if($page==='contacts')$q->where('id',$f['contact']);
            elseif($page==='properties')$q->where('owner_contact_id',$f['contact']);
            elseif(M::isContract($page)||in_array($page,['direct','advertisement'],true))$q->where('contact_id',$f['contact']);
        }
        if(!empty($f['campaign'])&&in_array($page,['direct','advertisement'],true))$q->where('campaign_id',$f['campaign']);
        if(!empty($f['q'])){
            $columns=match($page){'contacts'=>['name','company','phone','marketing_telephone','email'],'properties'=>['reference','title','location','marketing_property_no'],'campaigns'=>['name','channel'],'direct','advertisement'=>['subject','medium','notes'],default=>['contract_type','commission_type','observation']};
            $search='%'.addcslashes($f['q'],'\\%_').'%';
            $q->where(function($b)use($columns,$search,$page){foreach($columns as $col)$b->orWhere($col,'like',$search);if(M::isContract($page)){$b->orWhereIn('contact_id',DB::table('contacts')->where('name','like',$search)->select('id'))->orWhereIn('property_id',DB::table('properties')->where(fn($p)=>$p->where('title','like',$search)->orWhere('reference','like',$search))->select('id'));}});
        }
        return $q->orderByDesc('id');
    }
    private function labelSource(string $source):array
    {
        return match($source){'contacts'=>['contacts','name'],'properties'=>['properties','title'],'campaigns'=>['campaigns','name'],'projects'=>['rems_admin_projects','name']};
    }
    private function refs(Request $r,string $page,?object $record):array
    {
        $out=[];
        foreach(M::fields($page) as $name=>$f){
            if($f[1]!=='relation')continue;
            [$table,$label]=$this->labelSource($f[3]);
            $q=DB::table($table);
            if($table==='rems_admin_projects')$q->where('active',true);else $q->whereNull('deleted_at');
            if(in_array($table,['contacts','properties'],true))$q->where('marketing_managed',true);
            // A property/contract/activity grant includes the minimum related labels needed to work on it.
            if($name==='marketing_parent_id'&&$record)$q->where('id','<>',$record->id);
            if($name==='contact_id'&&M::isContract($page))$q->whereIn('marketing_client_type',['developer','partner']);
            $out[$name]=$q->orderBy($label)->get(['id',$label.' as label']);
            $selected=$record?->$name??null;
            if($selected&&!$out[$name]->contains('id',$selected)){
                $out[$name]->push((object)['id'=>$selected,'label'=>'Unavailable record #'.$selected]);
            }
        }
        return $out;
    }
    private function columns(string $page):array
    {
        $fields=M::fields($page);$cols=[];
        foreach(M::columns($page) as $key)$cols[$key]=$fields[$key][0]??'Submitted';
        return $cols;
    }
    private function export(string $page,Builder $q,array $columns)
    {
        return response()->streamDownload(function()use($q,$page,$columns){$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,array_values($columns),',','"','');foreach($q->cursor() as $row)fputcsv($out,array_map(fn($key)=>CallCenter::csvCell($row->{'label_'.$key}??$row->$key??null),array_keys($columns)),',','"','');fclose($out);},'marketing-'.$page.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function index(Request $r,string $page)
    {
        $this->allow($r,$page);$filters=$this->filter($r);$report=$page==='reports';
        $target=$page;
        if($report){$available=array_filter(M::REPORTS,fn($key)=>M::can($r->user(),$key),ARRAY_FILTER_USE_KEY);$target=$filters['report']??array_key_first($available);if($target!==null)abort_unless(isset($available[$target]),403);}
        $columns=[];$rows=null;
        if($target!==null){
            $columns=$this->columns($target);
            if($report){foreach(M::fields($target) as $key=>$f)$columns[$key]=$f[0];if(!empty($filters['fields'])){$selected=array_intersect_key($columns,array_flip($filters['fields']));if($selected)$columns=$selected;}}
            // Use correlated scalar subqueries for labels; keep unqualified base filters unambiguous.
            $q=$this->filtered($target,$filters);$table=M::table($target);$q->select($table.'.*');
            foreach(M::fields($target) as $key=>$f){if($f[1]!=='relation')continue;[$ref,$label]=$this->labelSource($f[3]);$q->selectSub(DB::table($ref.' as mkref')->select('mkref.'.$label)->whereColumn('mkref.id',$table.'.'.$key),'label_'.$key);}
            if(($filters['export']??null)==='csv'){$this->allow($r,$target,'export');return $this->export($target,$q,$columns);}
            $rows=$q->paginate(25)->withQueryString();
        }
        $title=M::PAGES[$page];
        return view('crm.marketing.index',compact('page','title','target','columns','rows','filters'));
    }
    public function form(Request $r,string $page,?int $id=null)
    {
        abort_if($page==='reports',404);$this->allow($r,$page,$id?'edit':'create');$record=$id?$this->lookup($page,$id):null;
        if($page==='direct'&&$id&&DB::table('marketing_delivery_attempts')->where('activity_id',$id)->exists())return redirect()->route('crm.marketing.show',[$page,$id])->withErrors(['record'=>'A delivery attempt has been recorded; this activity is read-only.']);
        $fields=M::fields($page);$refs=$this->refs($r,$page,$record);$title=($id?'Edit ':'Add ').M::PAGES[$page];
        $prefill=[];
        if(!$record){foreach(['owner'=>'owner_contact_id','parent'=>'marketing_parent_id','campaign'=>'campaign_id'] as $param=>$key){$value=$r->query($param);if(isset($refs[$key])&&is_scalar($value)&&ctype_digit((string)$value)&&$refs[$key]->contains('id',(int)$value))$prefill[$key]=(int)$value;}}
        return view('crm.marketing.form',compact('page','title','record','fields','refs','prefill'));
    }
    private function rules(string $page):array
    {
        $rules=[];
        foreach(M::fields($page) as $key=>$f){
            $r=[$f[2]?'required':'nullable'];
            $r=array_merge($r,match($f[1]){'select'=>[Rule::in($f[3])],'relation'=>['integer','min:1'],'date'=>['date_format:Y-m-d'],'money'=>['numeric','min:0','max:99999999999999.99','decimal:0,2'],'email'=>['email:rfc','max:190'],'url'=>['url:http,https','max:500'],'checkbox'=>['boolean'],'textarea'=>['string','max:10000'],default=>['string','max:'.(in_array($key,['marketing_title','marketing_telephone'],true)?($key==='marketing_title'?50:80):($key==='commission_type'||$key==='medium'?100:190))]});
            $rules[$key]=$r;
        }
        return $rules;
    }
    private function validateRelations(string $page,array $v,?object $record):void
    {
        foreach(M::fields($page) as $key=>$f){if($f[1]!=='relation'||empty($v[$key]))continue;[$table]=$this->labelSource($f[3]);$q=DB::table($table)->where('id',$v[$key]);if($table==='rems_admin_projects')$q->where('active',true);else $q->whereNull('deleted_at');if(in_array($table,['contacts','properties'],true))$q->where('marketing_managed',true);if(!$q->lockForUpdate()->first())$this->fail($key,'Choose an active Marketing record.');}
        if(M::isContract($page)){
            $owner=$this->lookup('contacts',(int)$v['contact_id']);$property=$this->lookup('properties',(int)$v['property_id']);
            if(!in_array($owner->marketing_client_type,['developer','partner'],true))$this->fail('contact_id','Select a developer or partner contact.');
            if((int)$property->owner_contact_id!==(int)$owner->id)$this->fail('property_id','Property must belong to the selected contact.');
        }
        if($page==='properties'){
            $owner=(int)$v['owner_contact_id'];
            if($record&&(int)$record->owner_contact_id!==$owner){
                if(DB::table('marketing_contracts')->whereNull('deleted_at')->where('property_id',$record->id)->exists()||$this->query('properties')->where('marketing_parent_id',$record->id)->exists())$this->fail('owner_contact_id','Archive linked contracts and detach child properties before changing the owner.');
            }
            $parent=$v['marketing_parent_id']??null;$seen=$record?[(int)$record->id=>true]:[];
            while($parent){if(isset($seen[(int)$parent]))$this->fail('marketing_parent_id','Property hierarchy cannot contain a cycle.');$seen[(int)$parent]=true;$p=$this->query('properties')->where('id',$parent)->lockForUpdate()->first();if(!$p||(int)$p->owner_contact_id!==$owner)$this->fail('marketing_parent_id','Parent property must have the same owner.');$parent=$p->marketing_parent_id;}
        }
        if($page==='contacts'&&$record&&!in_array($v['marketing_client_type'],['developer','partner'],true)&&DB::table('marketing_contracts')->whereNull('deleted_at')->where('contact_id',$record->id)->exists())$this->fail('marketing_client_type','Archive linked contracts before changing the contact type.');
    }
    private function decimalKey(mixed $value):string
    {
        $parts=explode('.',(string)$value,2);return (ltrim($parts[0],'0')?:'0').'.'.str_pad($parts[1]??'',2,'0');
    }
    private function audit(Request $r,string $table,int $id,string $action):void
    {
        DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>$table,'record_id'=>$id,'action'=>$action,'details'=>json_encode(['module'=>'marketing']),'ip'=>$r->ip(),'created_at'=>now()]);
    }
    public function save(Request $r,string $page,?int $id=null)
    {
        abort_if($page==='reports',404);$this->allow($r,$page,$id?'edit':'create');$values=$r->validate($this->rules($page));
        $v=[];foreach(M::fields($page) as $key=>$f)$v[$key]=$f[1]==='checkbox'?$r->boolean($key):($values[$key]??null);
        if(!empty($v['start_date'])&&!empty($v['end_date'])&&$v['end_date']<$v['start_date'])$this->fail('end_date','End date must be on or after start date.');
        if($page==='contacts'&&($v['marketing_email_consent']||$v['marketing_sms_consent'])&&empty(trim((string)$v['marketing_consent_note'])))$this->fail('marketing_consent_note','Record the source or evidence of marketing consent before enabling it.');
        if($page==='contacts'&&$v['marketing_birth_date']&&$v['marketing_birth_date']>now()->toDateString())$this->fail('marketing_birth_date','Birth date cannot be in the future.');
        if($page==='properties'){
            if(!empty($v['marketing_available_on'])&&!empty($v['marketing_alive_until'])&&$v['marketing_alive_until']<$v['marketing_available_on'])$this->fail('marketing_alive_until','Listing validity cannot end before availability.');
            if($v['marketing_area']!==null&&empty($v['marketing_area_unit']))$this->fail('marketing_area_unit','Select an area unit.');
            $unique=Rule::unique('properties','reference');if($id)$unique->ignore($id);$r->validate(['reference'=>['required',$unique]]);
        }
        try{$id=DB::transaction(function()use($r,$page,$id,$v){
            $record=$id?$this->lookup($page,$id,true):null;
            if($page==='direct'&&$record&&DB::table('marketing_delivery_attempts')->where('activity_id',$id)->exists())$this->fail('record','This direct activity has a delivery attempt; create a new activity to change its message or recipient.');
            $this->validateRelations($page,$v,$record);$table=M::table($page);
            if($page==='contacts'&&$record){
                if($v['marketing_email_consent'] && (string)$v['email']!==(string)$record->email && (string)$v['marketing_consent_note']===(string)$record->marketing_consent_note)$this->fail('marketing_consent_note','New email address requires new consent evidence, or disable email consent.');
                if($v['marketing_sms_consent'] && (string)$v['phone']!==(string)$record->phone && (string)$v['marketing_consent_note']===(string)$record->marketing_consent_note)$this->fail('marketing_consent_note','New phone number requires new consent evidence, or disable SMS consent.');
            }
            $data=$v+['updated_at'=>now()];
            if($page==='contacts'){$data['marketing_managed']=true;if(!$record)$data['kind']=match($v['marketing_client_type']){'owner','buyer','seller'=>$v['marketing_client_type'],default=>'other'};}
            if($page==='properties')$data['marketing_managed']=true;
            if(M::isContract($page))$data['kind']=M::kind($page);
            if($id)DB::table($table)->where('id',$id)->update($data);else $id=DB::table($table)->insertGetId($data+['created_by'=>$r->user()->id,'created_at'=>now()]);
            if($page==='properties'&&(!$record||($record->asking_price===null)!==($v['asking_price']===null)||($record->asking_price!==null&&$v['asking_price']!==null&&$this->decimalKey($record->asking_price)!==$this->decimalKey($v['asking_price'])))&&($v['asking_price']!==null||$record?->asking_price!==null))DB::table('marketing_property_prices')->insert(['property_id'=>$id,'price'=>$v['asking_price'],'changed_by'=>$r->user()->id,'created_at'=>now()]);
            $this->audit($r,$table,$id,$record?'marketing_updated':'marketing_created');return $id;
        },3);}catch(UniqueConstraintViolationException $e){if($page==='properties')$this->fail('reference','This property reference already exists.');throw $e;}
        return redirect()->route('crm.marketing.show',[$page,$id])->with('success','Record saved.');
    }
    public function show(Request $r,string $page,int $id)
    {
        abort_if($page==='reports',404);$this->allow($r,$page);$record=$this->lookup($page,$id);$title=M::PAGES[$page].' #'.$id;$fields=M::fields($page);$refs=$this->refs($r,$page,$record);
        $plans=collect();$installments=collect();$witnesses=collect();$children=collect();$prices=collect();$images=collect();$properties=collect();$activities=collect();$attributes=collect();$delivery=null;
        if(M::isContract($page)){
            $plans=DB::table('marketing_contract_plans')->where('contract_id',$id)->whereNull('deleted_at')->orderBy('id')->get();
            $installments=DB::table('marketing_contract_installments')->whereIn('plan_id',$plans->pluck('id'))->whereNull('deleted_at')->orderBy('days')->orderBy('id')->get()->groupBy('plan_id');
            $witnesses=DB::table('marketing_contract_witnesses')->where('contract_id',$id)->whereNull('deleted_at')->orderBy('id')->get();
        }
        if($page==='properties'){$children=$this->query('properties')->where('marketing_parent_id',$id)->orderBy('title')->get();$prices=DB::table('marketing_property_prices')->where('property_id',$id)->orderByDesc('id')->limit(100)->get();$images=DB::table('marketing_property_images')->where('property_id',$id)->orderBy('id')->get();}
        if($page==='contacts'&&M::can($r->user(),'properties'))$properties=$this->query('properties')->where('owner_contact_id',$id)->orderBy('title')->get();
        if($page==='campaigns'&&M::can($r->user(),'advertisement'))$activities=DB::table('marketing_activities')->whereNull('deleted_at')->where('campaign_id',$id)->orderByDesc('activity_date')->limit(100)->get();
        if(in_array($page,['contacts','properties'],true)){$attributeTable=$page==='contacts'?'marketing_contact_details':'marketing_property_attributes';$attributes=DB::table($attributeTable)->where($page==='contacts'?'contact_id':'property_id',$id)->whereNull('deleted_at')->orderBy('id')->get();}
        if($page==='direct')$delivery=DB::table('marketing_delivery_attempts')->where('activity_id',$id)->first();
        return view('crm.marketing.show',compact('page','title','record','fields','refs','plans','installments','witnesses','children','prices','images','properties','activities','attributes','delivery'));
    }
    public function archive(Request $r,string $page,int $id)
    {
        abort_if($page==='reports',404);$this->allow($r,$page,'delete');
        DB::transaction(function()use($r,$page,$id){$this->lookup($page,$id,true);$table=M::table($page);
            if($page==='contacts'&&($this->query('properties')->where('owner_contact_id',$id)->exists()||DB::table('marketing_contracts')->whereNull('deleted_at')->where('contact_id',$id)->exists()))$this->fail('record','Archive linked Marketing properties and contracts first.');
            if($page==='properties'&&($this->query('properties')->where('marketing_parent_id',$id)->exists()||DB::table('marketing_contracts')->whereNull('deleted_at')->where('property_id',$id)->exists()))$this->fail('record','Archive child properties and linked contracts first.');
            if($page==='direct'&&DB::table('marketing_delivery_attempts')->where('activity_id',$id)->where('status','pending')->exists())$this->fail('record','A delivery attempt is pending. Review it before archiving.');
            if($page==='campaigns'&&DB::table('marketing_activities')->whereNull('deleted_at')->where('campaign_id',$id)->exists())$this->fail('record','Archive associated advertisements and activities first.');
            $data=in_array($page,['contacts','properties'],true)?['marketing_managed'=>false]:['deleted_at'=>now()];
            DB::table($table)->where('id',$id)->update($data+['updated_at'=>now()]);$this->audit($r,$table,$id,'marketing_archived');
        },3);
        return redirect()->route('crm.marketing.index',$page)->with('success','Archived from Marketing. Shared contact/property data has not been deleted.');
    }
    public function attach(Request $r,string $page)
    {
        abort_unless(in_array($page,['contacts','properties'],true),404);$this->allow($r,$page,'create');abort_unless($r->user()->canResource($page,'view')&&$r->user()->canResource($page,'edit'),403);
        $v=$r->validate(['existing_id'=>['required','integer','min:1'],'client_type'=>['nullable',Rule::in(['developer','partner','owner','buyer','seller','other'])]]);
        DB::transaction(function()use($r,$page,$v){$item=DB::table($page)->whereNull('deleted_at')->where('id',$v['existing_id'])->lockForUpdate()->first()??abort(404);if($item->marketing_managed)$this->fail('existing_id','Record is already in Marketing.');$data=['marketing_managed'=>true,'updated_at'=>now()];if($page==='contacts')$data['marketing_client_type']=$v['client_type']??'other';else{if(!$item->owner_contact_id||!$this->query('contacts')->where('id',$item->owner_contact_id)->lockForUpdate()->first())$this->fail('existing_id','Add the property owner to Marketing first.');$data['marketing_availability_for']=$item->marketing_availability_for??'both';}DB::table($page)->where('id',$item->id)->update($data);$this->audit($r,$page,$item->id,'marketing_attached');},3);
        return redirect()->route('crm.marketing.show',[$page,$v['existing_id']])->with('success','Existing shared record added to Marketing.');
    }
    public function callReports(Request $r)
    {
        $this->allow($r,'reports');return (new CallCenterController())->index($r,'reports');
    }
    public function child(Request $r,string $page,int $id,string $type,?int $child=null)
    {
        abort_unless(M::isContract($page),404);$this->allow($r,$page,'edit');abort_unless($type!=='plan' || $page==='developer-contracts',404);abort_unless($type!=='installment' || $page==='developer-contracts',404);
        $deleting=$r->isMethod('delete');
        DB::transaction(function()use($r,$page,$id,$type,$child,$deleting){
            $this->lookup($page,$id,true);$table=match($type){'plan'=>'marketing_contract_plans','installment'=>'marketing_contract_installments','witness'=>'marketing_contract_witnesses'};
            $q=DB::table($table)->whereNull('deleted_at');
            if($type==='installment')$q->whereIn('plan_id',DB::table('marketing_contract_plans')->where('contract_id',$id)->whereNull('deleted_at')->select('id'));else $q->where('contract_id',$id);
            $old=$child?(clone $q)->where('id',$child)->lockForUpdate()->first():null;if($child&&!$old)abort(404);
            if($deleting){abort_unless($child,404);if($type==='plan')DB::table('marketing_contract_installments')->where('plan_id',$child)->whereNull('deleted_at')->update(['deleted_at'=>now(),'updated_at'=>now()]);DB::table($table)->where('id',$child)->update(['deleted_at'=>now(),'updated_at'=>now()]);$this->audit($r,$table,$child,'marketing_archived');return;}
            $rules=match($type){'plan'=>['description'=>['required','string','max:190']], 'installment'=>['plan_id'=>['required','integer','min:1'],'description'=>['required','string','max:190'],'days'=>['required','integer','between:0,36500'],'amount_mode'=>['required',Rule::in(['fixed','percent'])],'amount'=>['required','numeric','decimal:0,2','min:0','max:99999999999999.99'],'commission_mode'=>['required',Rule::in(['fixed','percent'])],'commission'=>['required','numeric','decimal:0,2','min:0','max:99999999999999.99']], 'witness'=>['name'=>['required','string','max:190'],'passport_no'=>['nullable','string','max:100'],'passport_expiry'=>['nullable','date_format:Y-m-d'],'employer'=>['nullable','string','max:190'],'description'=>['nullable','string','max:5000']]};
            $validator=\Illuminate\Support\Facades\Validator::make($r->all(),$rules);
            if($validator->fails()){
                // Never retain a witness passport number in session old input.
                throw new ValidationException($validator);
            }
            $v=$validator->validated();
            if($type==='installment'){
                $plan=DB::table('marketing_contract_plans')->whereNull('deleted_at')->where('contract_id',$id)->where('id',$v['plan_id'])->lockForUpdate()->first();if(!$plan)$this->fail('plan_id','Select a payment plan belonging to this contract.');
                if($v['amount_mode']==='percent'&&(float)$v['amount']>100)$this->fail('amount','Percentage cannot exceed 100.');
                if($v['commission_mode']==='percent'&&(float)$v['commission']>100)$this->fail('commission','Percentage cannot exceed 100.');
                // Individual installments are percentages of price in the legacy workflow. Fixed and percentage lines may coexist.
            }else $v['contract_id']=$id;
            if($type==='witness'){$passport=$v['passport_no']??null;unset($v['passport_no']);if($passport!==null&&$passport!=='')$v['passport_no']=Crypt::encryptString($passport);elseif(!$old)$v['passport_no']=null;}
            $v['updated_at']=now();if($old)DB::table($table)->where('id',$child)->update($v);else $child=DB::table($table)->insertGetId($v+['created_at'=>now()]);$this->audit($r,$table,$child,$old?'marketing_updated':'marketing_created');
        },3);
        return redirect()->route('crm.marketing.show',[$page,$id])->with('success','Contract detail saved.');
    }
    public function attribute(Request $r,string $page,int $id,?int $attribute=null)
    {
        abort_unless(in_array($page,['contacts','properties'],true),404);$this->allow($r,$page,'edit');
        $table=$page==='contacts'?'marketing_contact_details':'marketing_property_attributes';$fk=$page==='contacts'?'contact_id':'property_id';
        $types=$page==='contacts'?['phone','address','contact_person']:['facing','specification','facility'];
        DB::transaction(function()use($r,$page,$id,$attribute,$table,$fk,$types){
            $this->lookup($page,$id,true);$old=$attribute?DB::table($table)->where($fk,$id)->where('id',$attribute)->whereNull('deleted_at')->lockForUpdate()->first():null;
            if($attribute&&!$old)abort(404);
            if($r->isMethod('delete')){abort_unless($old,404);DB::table($table)->where('id',$attribute)->update(['deleted_at'=>now(),'updated_at'=>now()]);$this->audit($r,$table,$attribute,'marketing_archived');return;}
            $v=$r->validate(['kind'=>['required',Rule::in($types)],'label'=>['required','string','max:190'],'value'=>['required','string','max:5000'],'remarks'=>['nullable','string','max:5000']]);
            if($old)DB::table($table)->where('id',$attribute)->update($v+['updated_at'=>now()]);else $attribute=DB::table($table)->insertGetId($v+[$fk=>$id,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,$table,$attribute,$old?'marketing_updated':'marketing_created');
        },3);
        return redirect()->route('crm.marketing.show',[$page,$id])->with('success','Detail saved.');
    }
    public function send(Request $r,int $id)
    {
        $this->allow($r,'direct','edit');abort_unless($r->user()->canPermission('marketing.send'),403);
        $r->validate(['confirm'=>['accepted']]);
        // Persist a unique pending attempt before contacting the provider. Never retry an uncertain delivery automatically.
        [$attempt,$channel,$recipient,$subject,$body]=DB::transaction(function()use($r,$id){
            $item=$this->lookup('direct',$id,true);$channel=$item->activity_type;
            if(!in_array($channel,['email','sms'],true)||$item->execution_status!=='planned')$this->fail('confirm','Only planned email or SMS activities can be sent.');
            if(DB::table('marketing_delivery_attempts')->where('activity_id',$id)->exists())$this->fail('confirm','This activity already has a delivery attempt. Verify the provider; it cannot be automatically resent.');
            if(!$item->contact_id)$this->fail('confirm','Select a contact before sending.');
            $contact=$this->lookup('contacts',(int)$item->contact_id,true);$email=$channel==='email';
            if(!($email?$contact->marketing_email_consent:$contact->marketing_sms_consent)||empty(trim((string)$contact->marketing_consent_note)))$this->fail('confirm','Marketing consent for this channel is not recorded.');
            $body=trim((string)$item->notes);$subject=trim((string)$item->subject);
            if($body===''||mb_strlen($body)>2000)$this->fail('confirm','Message content must contain 1–2,000 characters.');
            $recipient=$email?trim((string)$contact->email):preg_replace('/[\s()+-]/','',(string)$contact->phone);
            if($email){if(!filter_var($recipient,FILTER_VALIDATE_EMAIL)||$subject===''||preg_match('/[\r\n]/',$subject))$this->fail('confirm','Provide a valid recipient email and subject.');if(config('mail.default')!=='smtp')$this->fail('confirm','SMTP is not configured; nothing was sent.');}
            else{if(str_starts_with($recipient,'00'))$recipient=substr($recipient,2);if(preg_match('/^05\d{8}$/',$recipient))$recipient='971'.substr($recipient,1);if(!preg_match('/^[1-9]\d{7,14}$/',$recipient))$this->fail('confirm','Provide a valid international phone number.');$url=(string)config('call_center.sms_url');if(!str_starts_with($url,'https://')||!str_contains($url,'{number}')||!str_contains($url,'{message}')||(string)config('call_center.sms_success')==='')$this->fail('confirm','SMS gateway is not configured; nothing was sent.');}
            $attempt=DB::table('marketing_delivery_attempts')->insertGetId(['activity_id'=>$id,'user_id'=>$r->user()->id,'channel'=>$channel,'recipient'=>$recipient,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,'marketing_delivery_attempts',$attempt,'marketing_pending');return [$attempt,$channel,$recipient,$subject,$body];
        },3);
        $status='unknown';
        try{
            if($channel==='email'){$sent=Mail::raw($body,fn($m)=>$m->to($recipient)->subject($subject));if($sent)$status='accepted';}
            else{$response=Http::connectTimeout(5)->timeout(15)->withoutRedirecting()->get(strtr((string)config('call_center.sms_url'),['{number}'=>rawurlencode($recipient),'{message}'=>rawurlencode($body)]));if($response->successful()&&trim($response->body())===(string)config('call_center.sms_success'))$status='accepted';}
        }catch(\Throwable $e){/* No transport credentials or message content in logs. */}
        DB::transaction(function()use($r,$id,$attempt,$status){DB::table('marketing_delivery_attempts')->where('id',$attempt)->update(['status'=>$status,'updated_at'=>now()]);if($status==='accepted')DB::table('marketing_activities')->where('id',$id)->update(['execution_status'=>'completed','updated_at'=>now()]);$this->audit($r,'marketing_delivery_attempts',$attempt,'marketing_'.$status);});
        return $status==='accepted'?back()->with('success','Transport accepted the message; delivery is not confirmed.'):back()->withErrors(['confirm'=>'Transport result unknown. Check the provider before creating another activity.']);
    }
    public function uploadImage(Request $r,int $id)
    {
        $this->allow($r,'properties','edit');$this->lookup('properties',$id);$r->validate(['image'=>['required','file','image','mimes:jpg,jpeg,png,webp','max:5120']]);$file=$r->file('image');$path=$file->store('marketing-property-images','local');if(!$path)throw new \RuntimeException('Image storage failed.');
        try{DB::transaction(function()use($r,$id,$file,$path){$this->lookup('properties',$id,true);$image=DB::table('marketing_property_images')->insertGetId(['property_id'=>$id,'path'=>$path,'original_name'=>mb_substr($file->getClientOriginalName(),0,255),'mime'=>$file->getMimeType(),'created_at'=>now(),'updated_at'=>now()]);$this->audit($r,'marketing_property_images',$image,'marketing_created');});}catch(\Throwable $e){Storage::disk('local')->delete($path);throw $e;}
        return redirect()->route('crm.marketing.show',['properties',$id])->with('success','Image uploaded.');
    }
    public function image(Request $r,int $id,int $image)
    {
        $this->allow($r,'properties',$r->isMethod('delete')?'edit':'view');$this->lookup('properties',$id);$row=DB::table('marketing_property_images')->where('property_id',$id)->where('id',$image)->first()??abort(404);
        if($r->isMethod('delete')){DB::transaction(function()use($r,$id,$image){$this->lookup('properties',$id,true);DB::table('marketing_property_images')->where('property_id',$id)->where('id',$image)->delete();$this->audit($r,'marketing_property_images',$image,'marketing_deleted');});Storage::disk('local')->delete($row->path);return back()->with('success','Image removed.');}
        abort_unless(Storage::disk('local')->exists($row->path),404);return Storage::disk('local')->response($row->path,null,['Content-Type'=>$row->mime,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}
