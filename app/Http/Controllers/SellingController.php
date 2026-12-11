<?php
namespace App\Http\Controllers;

use App\Support\Selling as S;
use App\Models\User;
use App\Support\CallCenter;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SellingController extends Controller
{
    private function allow(Request $r,string $page,string $action='view'):void {abort_unless(S::can($r->user(),$page,$action),403);}
    private function table(string $page):string {return match($page){'clients'=>'contacts','properties'=>'properties'};}
    private function fail(string $field,string $message):never {throw ValidationException::withMessages([$field=>$message]);}
    private function owned(Request $r,string $page):Builder {
        $q=DB::table($this->table($page))->whereNull('deleted_at')->whereNotNull('selling_consultant_id');
        if(!S::manager($r->user()))$q->where('selling_consultant_id',$r->user()->id);
        return $q;
    }
    private function shared():Builder {
        return DB::table('properties')->whereNull('deleted_at')->whereNotNull('selling_consultant_id')->where('selling_shared',true)->whereNull('selling_parent_id')->where('selling_listing_status','available')->where(fn($q)=>$q->whereNull('selling_valid_until')->orWhereDate('selling_valid_until','>=',now()->toDateString()));
    }
    private function record(Request $r,string $page,int $id,bool $lock=false):object {
        $q=$this->owned($r,$page)->where('id',$id);if($lock)$q->lockForUpdate();return $q->first()??abort(404);
    }
    private function audit(Request $r,string $page,int $id,string $action):void {
        DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>$this->table($page),'record_id'=>$id,'action'=>'selling_'.$action,'ip'=>$r->ip(),'created_at'=>now()]);
    }
    public function reports(Request $r) {$this->allow($r,'reports');return (new CallCenterController())->index($r,'reports');}
    private function columns(string $page,bool $shared=false):array {
        if($page==='clients')return ['id'=>'ID','name'=>'Client','kind'=>'Type','phone'=>'Mobile','marketing_telephone'=>'Telephone','email'=>'Email','selling_active'=>'Active'];
        return ['reference'=>'Reference','title'=>'Property','property_type'=>'Category','location'=>'Location','marketing_city'=>'City','asking_price'=>'Price (AED)','selling_availability_for'=>'Available for','selling_listing_status'=>'Availability','selling_available_on'=>'Available from','selling_valid_until'=>'Valid until'];
    }
    public function index(Request $r,string $page) {
        $this->allow($r,$page);
        $filters=$r->validate(['q'=>'nullable|string|max:100','client_id'=>'nullable|integer|min:1','include_children'=>'nullable|boolean','kind'=>['nullable',Rule::in(S::TYPES)],'property_type'=>['nullable',Rule::in(S::PROPERTY_TYPES)],'scope'=>['nullable',Rule::in(['mine','shared'])],'state'=>['nullable',Rule::in(['active','inactive','available','unavailable'])],'client'=>'nullable|integer|min:1','min_price'=>'nullable|numeric|min:0|max:99999999999999.99','max_price'=>'nullable|numeric|min:0|max:99999999999999.99','from'=>'nullable|date_format:Y-m-d','to'=>['nullable','date_format:Y-m-d',Rule::when($r->filled('from'),'after_or_equal:from')],'export'=>['nullable',Rule::in(['csv'])]]);
        $shared=$page==='properties'&&($filters['scope']??'mine')==='shared';
        $q=$shared?$this->shared():$this->owned($r,$page);
        if(!empty($filters['q'])){$needle='%'.addcslashes($filters['q'],'\\%_').'%';$search=$page==='clients'?['name','phone','email','marketing_telephone','company']:['reference','title','location','marketing_city','marketing_property_no'];$q->where(function($b)use($search,$needle){foreach($search as $col)$b->orWhere($col,'like',$needle);});}
        if($page==='clients'){
            if(!empty($filters['client_id']))$q->where('id',$filters['client_id']);
            if(!empty($filters['kind']))$q->where('kind',$filters['kind']);
            if(in_array($filters['state']??null,['active','inactive'],true))$q->where('selling_active',$filters['state']==='active');
        }else{
            if(!$shared&&empty($filters['include_children']))$q->whereNull('selling_parent_id');
            if(!empty($filters['property_type']))$q->where('property_type',$filters['property_type']);
            if(in_array($filters['state']??null,['available','unavailable'],true))$q->where('selling_listing_status',$filters['state']);
            if(!$shared&&!empty($filters['client'])){$this->allow($r,'clients');$this->record($r,'clients',(int)$filters['client']);$q->where('owner_contact_id',$filters['client']);}
            foreach(['min_price'=>'>=','max_price'=>'<='] as $key=>$op)if(isset($filters[$key]))$q->where('asking_price',$op,$filters[$key]);
        }
        foreach(['from'=>'>=','to'=>'<='] as $key=>$op)if(!empty($filters[$key]))$q->whereDate('created_at',$op,$filters[$key]);
        $columns=$this->columns($page,$shared);$q->select(array_unique(array_merge(['id'],array_keys($columns))))->orderByDesc('id');
        if(($filters['export']??null)==='csv'){
            $this->allow($r,$page,'export');return response()->streamDownload(function()use($q,$columns){$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,array_values($columns),',','"','');foreach($q->cursor() as $row)fputcsv($out,array_map(fn($key)=>CallCenter::csvCell($row->$key??null),array_keys($columns)),',','"','');fclose($out);},'selling-'.$page.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
        }
        $rows=$q->paginate(25)->withQueryString();$title=S::PAGES[$page];
        $consultants=$page==='clients'&&S::can($r->user(),'clients','create')?$this->consultants($r):collect();
        return view('crm.selling.index',compact('page','title','rows','columns','filters','shared','consultants'));
    }
    private function consultants(Request $r) {
        if(!S::manager($r->user()))return collect();
        return User::query()->with('accessRole')->where('active',true)->orderBy('name')->get()->filter(fn(User $u)=>S::can($u,'clients','edit'));
    }
    private function consultant(Request $r,?int $id):int {
        if(!$id||$id===$r->user()->id)return (int)$r->user()->id;
        abort_unless(S::manager($r->user()),403);
        $user=User::query()->with('accessRole')->where('id',$id)->where('active',true)->first();
        if(!S::can($user,'clients','edit'))$this->fail('consultant_id','Choose an active consultant with Selling client edit access.');
        return $id;
    }
    private function references(Request $r,string $page,?object $record):array {
        if($page==='clients')return [];
        $owners=$this->owned($r,'clients')->where(fn($q)=>$q->where('selling_active',true)->orWhere('id',$record?->owner_contact_id??0))->orderBy('name')->get(['id','name as label']);
        $projects=DB::table('rems_admin_projects')->where(fn($q)=>$q->where('active',true)->orWhere('id',$record?->marketing_project_id??0))->orderBy('name')->get(['id','name as label']);
        return ['owner_contact_id'=>$owners,'marketing_project_id'=>$projects];
    }
    private function rules(string $page):array {
        $rules=[];
        foreach(S::fields($page) as $key=>$f){$rule=[$f[2]?'required':'nullable'];$rule=array_merge($rule,match($f[1]){
            'select'=>[Rule::in($f[3])],'relation'=>['integer','min:1'],'money'=>['numeric','decimal:0,2','min:0','max:99999999999999.99'],'date'=>['date_format:Y-m-d'],'email'=>['email:rfc','max:500'],'url'=>['url:http,https','max:500'],'checkbox'=>['boolean'],'textarea'=>['string','max:10000'],default=>['string','max:'.(in_array($key,['name','reference','title','company','phone','nationality','location'])?500:($key==='marketing_telephone'?80:($key==='marketing_title'?50:190)))]});$rules[$key]=$rule;}
        if($page==='properties')$rules['selling_valid_until'][]=Rule::when(request()->filled('selling_available_on'),'after_or_equal:selling_available_on');
        return $rules;
    }
    public function form(Request $r,string $page,?int $id=null){
        $this->allow($r,$page,$id?'edit':'create');$record=$id?$this->record($r,$page,$id):null;
        if($page==='properties')$this->allow($r,'clients');
        $fields=S::fields($page);$refs=$this->references($r,$page,$record);$title=($id?'Edit ':'Add ').($page==='clients'?'client':'property');$prefill=[];
        if(!$id&&$page==='properties'&&$r->filled('client')){$owner=$this->record($r,'clients',$r->integer('client'));$prefill['owner_contact_id']=$owner->id;}
        if(!$id&&$page==='properties'&&$r->filled('parent')){$parent=$this->record($r,'properties',$r->integer('parent'));$prefill['owner_contact_id']=$parent->owner_contact_id;$prefill['parent']=$parent->id;}
        $consultants=$page==='clients'&&!$id?$this->consultants($r):collect();
        return view('crm.selling.form',compact('page','record','fields','refs','title','prefill','consultants'));
    }
    public function save(Request $r,string $page,?int $id=null){
        $this->allow($r,$page,$id?'edit':'create');if($page==='properties')$this->allow($r,'clients');
        $rules=$this->rules($page);if($page==='properties'&&!$id)$rules['parent']=['nullable','integer','min:1'];if($page==='clients'&&!$id)$rules['consultant_id']=['nullable','integer','min:1'];$v=$r->validate($rules);
        try{$saved=DB::transaction(function()use($r,$page,$id,$v){
            $old=$id?$this->record($r,$page,$id,true):null;$table=$this->table($page);$data=$v;
            foreach(S::fields($page) as $key=>$f)if($f[1]==='checkbox')$data[$key]=(bool)($v[$key]??false);
            if($page==='properties'){
                $owner=$this->record($r,'clients',(int)$v['owner_contact_id'],true);
                if(!$owner->selling_active&&(!$old||(int)$old->owner_contact_id!==(int)$owner->id))$this->fail('owner_contact_id','Choose an active client.');
                if($old&&(int)$owner->selling_consultant_id!==(int)$old->selling_consultant_id)$this->fail('owner_contact_id','The owner and property must belong to the same consultant.');
                if(!empty($v['marketing_project_id'])&&!DB::table('rems_admin_projects')->where('id',$v['marketing_project_id'])->where('active',true)->exists()&&(!$old||(int)$old->marketing_project_id!==(int)$v['marketing_project_id']))$this->fail('marketing_project_id','Select an active project.');
                if(!$id&& !empty($v['parent'])){$parent=$this->record($r,'properties',(int)$v['parent'],true);if((int)$parent->owner_contact_id!==(int)$owner->id)$this->fail('parent','Child property must have the same owner.');$data['selling_parent_id']=$parent->id;}
                unset($data['parent']);
                if($old&&(int)$old->owner_contact_id!==(int)$owner->id&&($old->selling_parent_id||DB::table('properties')->whereNull('deleted_at')->where('selling_parent_id',$old->id)->exists()))$this->fail('owner_contact_id','Cannot change ownership while the property belongs to a hierarchy.');
                if(!$old){$data['status']='available';$data['selling_consultant_id']=$owner->selling_consultant_id;}
            }elseif(!$old){$data['selling_consultant_id']=$this->consultant($r,isset($v['consultant_id'])?(int)$v['consultant_id']:null);$data['selling_active']=true;unset($data['consultant_id']);}
            $data['updated_at']=now();if($old){DB::table($table)->where('id',$id)->update($data);$saved=$id;}else{$saved=DB::table($table)->insertGetId($data+['created_at'=>now(),'created_by'=>$r->user()->id]);}
            if($page==='properties'&&(!$old||$this->cents((string)($old->asking_price??'0'))!==$this->cents((string)$v['asking_price'])))$this->insertPrice($r,$saved,['price'=>$v['asking_price']]);
            $this->audit($r,$page,$saved,$old?'updated':'created');return $saved;
        },3);}catch(UniqueConstraintViolationException $e){if($page==='properties')$this->fail('reference','Property reference already exists, including archived records.');throw $e;}
        return redirect()->route('crm.selling.show',[$page,$saved])->with('success','Record saved.');
    }
    public function attach(Request $r,string $page){
        $this->allow($r,$page,'create');$table=$this->table($page);abort_unless($r->user()->canResource($table,'view')&&$r->user()->canResource($table,'edit'),403);
        $v=$r->validate(['existing_id'=>'required|integer|min:1','consultant_id'=>'nullable|integer|min:1']);
        DB::transaction(function()use($r,$page,$table,$v){$q=DB::table($table)->whereNull('deleted_at')->where('id',$v['existing_id']);if(!S::manager($r->user()))$q->where('created_by',$r->user()->id);$row=$q->lockForUpdate()->first()??abort(404);
            if($row->selling_consultant_id)$this->fail('existing_id','Record is already assigned to Selling.');
            $data=['selling_consultant_id'=>$page==='clients'?$this->consultant($r,isset($v['consultant_id'])?(int)$v['consultant_id']:null):$r->user()->id];
            if($page==='properties'){$this->allow($r,'clients');$owner=$this->record($r,'clients',(int)$row->owner_contact_id,true);if(!$owner->selling_active)$this->fail('existing_id','The client must be active.');if($row->selling_parent_id){$parent=$this->record($r,'properties',(int)$row->selling_parent_id,true);if((int)$parent->owner_contact_id!==(int)$owner->id)$this->fail('existing_id','Restore the parent property under the same client first.');}$data=['selling_consultant_id'=>$owner->selling_consultant_id,'selling_listing_status'=>'unavailable','selling_shared'=>false];}else $data['selling_active']=true;
            DB::table($table)->where('id',$row->id)->update($data+['updated_at'=>now()]);$this->audit($r,$page,$row->id,'attached');
        },3);return redirect()->route('crm.selling.show',[$page,$v['existing_id']])->with('success','Existing record added to Selling.');
    }
    public function batch(Request $r,string $page){
        $this->allow($r,$page);$v=$r->validate(['ids'=>'required|array|min:1|max:100','ids.*'=>'required|integer|min:1|distinct','operation'=>['required',Rule::in(['enable','disable','archive','export'])]]);
        if($v['operation']==='export'){
            $this->allow($r,$page,'export');$columns=$this->columns($page);$rows=$this->owned($r,$page)->whereIn('id',$v['ids'])->get(array_keys($columns));
            abort_unless($rows->count()===count($v['ids']),404);
            return response()->streamDownload(function()use($rows,$columns){$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,array_values($columns),',','"','');foreach($rows as $row)fputcsv($out,array_map(fn($key)=>CallCenter::csvCell($row->$key??null),array_keys($columns)),',','"','');fclose($out);},'selling-selected-'.$page.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
        }
        $this->allow($r,$page,'edit');if($v['operation']==='archive')$this->allow($r,$page,'delete');
        DB::transaction(function()use($r,$page,$v){$ids=$v['ids'];sort($ids,SORT_NUMERIC);foreach($ids as $id){$row=$this->record($r,$page,(int)$id,true);$archive=$v['operation']==='archive';
            if($archive&&$page==='clients'&&DB::table('properties')->whereNull('deleted_at')->whereNotNull('selling_consultant_id')->where('owner_contact_id',$id)->exists())$this->fail('ids','Archive linked Selling properties first.');
            if($archive&&$page==='properties'&&DB::table('properties')->whereNull('deleted_at')->whereNotNull('selling_consultant_id')->where('selling_parent_id',$id)->exists())$this->fail('ids','Archive child properties first.');
            $data=$page==='clients'?['selling_active'=>$v['operation']==='enable']:['selling_listing_status'=>$v['operation']==='enable'?'available':'unavailable'];
            if($archive){$data['selling_consultant_id']=null;if($page==='properties'){$data['selling_shared']=false;/* retain historical parent relation */}}
            DB::table($this->table($page))->where('id',$row->id)->update($data+['updated_at'=>now()]);$this->audit($r,$page,$row->id,$v['operation']);
        }},3);return redirect()->route('crm.selling.index',$page)->with('success','Selected records updated. Shared CRM records have not been deleted.');
    }
    public function show(Request $r,string $page,int $id){
        $this->allow($r,$page);$record=$this->owned($r,$page)->where('id',$id)->first();$shared=false;
        if(!$record&&$page==='properties'){$record=$this->shared()->where('id',$id)->first();$shared=true;}
        abort_unless($record,404);
        $title=$page==='clients'?$record->name:$record->title;$fields=S::fields($page);$refs=[];$details=collect();$related=collect();$prices=collect();$images=collect();$sales=collect();
        if($shared){$fields=array_intersect_key($fields,array_flip(['reference','title','property_type','marketing_property_class','marketing_property_no','marketing_country','marketing_state','marketing_city','location','marketing_community','marketing_area','marketing_area_unit','selling_buyer_category','asking_price','selling_availability_for','selling_listing_status','selling_available_on','selling_valid_until','selling_description']));}
        else{
            if($page==='properties'&&S::can($r->user(),'clients'))$refs=$this->references($r,$page,$record);
            $kind=$page==='clients'?'contact':'property';$details=DB::table('selling_'.$kind.'_details')->where($kind.'_id',$id)->whereNull('deleted_at')->orderBy('id')->get();
            if(S::can($r->user(),'properties'))$related=$this->owned($r,'properties')->where($page==='clients'?'owner_contact_id':'selling_parent_id',$id)->orderBy('title')->get(['id','reference','title','asking_price','selling_listing_status']);
            if($page==='properties')$prices=DB::table('selling_property_prices')->where('property_id',$id)->orderByDesc('id')->limit(100)->get();
        }
        if(!$shared&&$r->user()->canResource('sales','view')){
            $q=DB::table('sales as s')->leftJoin('units as u','u.id','=','s.unit_id')->whereNull('s.deleted_at');
            if($page==='properties')$q->where('u.property_id',$id);
            else $q->where(fn($b)=>$b->where('s.buyer_contact_id',$id)->orWhereIn('u.property_id',$this->owned($r,'properties')->where('owner_contact_id',$id)->select('id')));
            $sales=$q->orderByDesc('s.id')->limit(100)->get(['s.id','s.contract_no','s.sale_date','s.agreed_price','s.status']);
        }
        if($page==='properties')$images=DB::table('selling_property_images')->where('property_id',$id)->orderBy('id')->get();
        return view('crm.selling.show',compact('page','record','title','fields','refs','details','related','prices','images','shared','sales'));
    }
    public function detail(Request $r,string $page,int $id,?int $detail=null){
        $this->allow($r,$page,'edit');$kind=$page==='clients'?'contact':'property';$table='selling_'.$kind.'_details';$deleting=$r->isMethod('delete');
        $v=$deleting?[]:$r->validate(['kind'=>['required',Rule::in($kind==='contact'?['phone','address','contact_person']:['facing','specification','facility'])],'label'=>'required|string|max:190','value'=>'required|string|max:5000']);
        DB::transaction(function()use($r,$page,$id,$detail,$kind,$table,$deleting,$v){$this->record($r,$page,$id,true);if($detail){$row=DB::table($table)->where($kind.'_id',$id)->where('id',$detail)->whereNull('deleted_at')->lockForUpdate()->first()??abort(404);DB::table($table)->where('id',$row->id)->update(($deleting?['deleted_at'=>now()]:$v)+['updated_at'=>now()]);}else{abort_if($deleting,404);DB::table($table)->insert($v+[$kind.'_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);}$this->audit($r,$page,$id,'detail');},3);
        return redirect()->route('crm.selling.show',[$page,$id])->with('success','Details updated.');
    }
    private function cents(string $value):int {if(!preg_match('/^\d{1,14}(?:\.\d{1,2})?$/D',$value))$this->fail('price','Use a decimal amount with no more than two decimal places.');[$whole,$decimal]=array_pad(explode('.',$value,2),2,'');return (int)$whole*100+(int)str_pad($decimal,2,'0');}
    private function decimal(int $value):string {return intdiv($value,100).'.'.str_pad((string)($value%100),2,'0',STR_PAD_LEFT);}
    private function insertPrice(Request $r,int $id,array $v):void {
        $data=[];$total=0;foreach(['price','premium','commission','transfer_fee','other_charges','security_deposit'] as $key){$c=$this->cents((string)($v[$key]??'0'));$total+=$c;$data[$key]=$this->decimal($c);}if($total>9999999999999999)$this->fail('price','Combined price exceeds the supported amount.');
        DB::table('selling_property_prices')->insert($data+['property_id'=>$id,'category'=>$v['category']??null,'price_type'=>$v['price_type']??null,'total'=>$this->decimal($total),'created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function price(Request $r,int $id){
        $this->allow($r,'properties','edit');$rules=['category'=>'nullable|string|max:100','price_type'=>'nullable|string|max:100'];foreach(['price','premium','commission','transfer_fee','other_charges','security_deposit'] as $key)$rules[$key]=[($key==='price'?'required':'nullable'),'numeric','decimal:0,2','min:0','max:99999999999999.99'];$v=$r->validate($rules);
        DB::transaction(function()use($r,$id,$v){$this->record($r,'properties',$id,true);$this->insertPrice($r,$id,$v);DB::table('properties')->where('id',$id)->update(['asking_price'=>$v['price'],'updated_at'=>now()]);$this->audit($r,'properties',$id,'price');},3);return redirect()->route('crm.selling.show',['properties',$id])->with('success','Price recorded.');
    }
    public function upload(Request $r,int $id){
        $this->allow($r,'properties','edit');$this->record($r,'properties',$id);$v=$r->validate(['file'=>'required|file|image|mimes:jpg,jpeg,png,webp|max:5120']);$file=$v['file'];$path=$file->store('selling/images','local');abort_unless($path,500,'Unable to save image.');
        try{DB::transaction(function()use($r,$id,$file,$path){$this->record($r,'properties',$id,true);DB::table('selling_property_images')->insert(['property_id'=>$id,'path'=>$path,'original_name'=>mb_substr($file->getClientOriginalName(),0,250),'mime_type'=>$file->getMimeType(),'created_at'=>now(),'updated_at'=>now()]);$this->audit($r,'properties',$id,'image');},3);}catch(\Throwable $e){Storage::disk('local')->delete($path);throw $e;}
        return back()->with('success','Image uploaded.');
    }
    public function image(Request $r,int $id,int $image){
        $this->allow($r,'properties',$r->isMethod('delete')?'edit':'view');
        if($r->isMethod('delete')){$path=DB::transaction(function()use($r,$id,$image){$this->record($r,'properties',$id,true);$row=DB::table('selling_property_images')->where('property_id',$id)->where('id',$image)->lockForUpdate()->first()??abort(404);DB::table('selling_property_images')->where('id',$image)->delete();$this->audit($r,'properties',$id,'image_removed');return $row->path;},3);Storage::disk('local')->delete($path);return back()->with('success','Image removed.');}
        abort_unless($this->owned($r,'properties')->where('id',$id)->exists()||$this->shared()->where('id',$id)->exists(),404);
        $row=DB::table('selling_property_images')->where('property_id',$id)->where('id',$image)->first()??abort(404);abort_unless(Storage::disk('local')->exists($row->path),404);
        return Storage::disk('local')->response($row->path,null,['Content-Type'=>$row->mime_type,'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}
