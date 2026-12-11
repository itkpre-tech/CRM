<?php
namespace App\Http\Controllers;

use App\Support\Assets as A;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AssetsController extends Controller
{
    private function allow(Request $r,string $action='view'):void {abort_unless(A::can($r->user()) && A::can($r->user(),$action),403);}
    private function fail(string $field,string $message):never {throw ValidationException::withMessages([$field=>$message]);}
    private function audit(Request $r,string $table,int $id,string $action):void {DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>$table,'record_id'=>$id,'action'=>$action,'ip'=>$r->ip(),'created_at'=>now()]);}
    private function tab(string $page,?string $tab):string {
        abort_unless(isset(A::TABS[$page]),404);$tab??=array_key_first(A::TABS[$page]);abort_unless(isset(A::TABS[$page][$tab]),404);return $tab;
    }
    private function query(string $tab) {
        $table=A::TABLES[$tab];$q=DB::table($table.' as t')->select('t.*');
        if(in_array($tab,['assets','maintenance'],true))$q->whereNull('t.deleted_at');
        if(in_array($tab,['registrations','insurance'],true))$q->where('t.kind',$tab==='registrations'?'registration':'insurance');
        if($tab==='assets')$q->leftJoin('asset_details as d','d.id','=','t.detail_id')->leftJoin('asset_brands as b','b.id','=','d.brand_id')->leftJoin('asset_groups as g','g.id','=','b.group_id')->leftJoin('employees as e','e.id','=','t.assigned_employee_id')->addSelect('g.name as group_name','b.name as brand_name','d.name as detail_name','e.name as employee_name','e.department as employee_department');
        if(in_array($tab,['issuances','disposals','registrations','insurance','invoices','maintenance'],true))$q->join('assets as a','a.id','=','t.asset_id')->addSelect('a.name as asset_name','a.asset_code as asset_reference','a.category as asset_category','a.detail_id as asset_detail_id','a.branch as asset_branch');
        if($tab==='issuances')$q->join('employees as e','e.id','=','t.employee_id')->addSelect('e.name as employee_name');
        if($tab==='lines')$q->join('asset_invoices as i','i.id','=','t.invoice_id')->join('assets as a','a.id','=','i.asset_id')->addSelect('i.invoice_no as invoice_reference','a.asset_code as asset_reference','a.name as asset_name');
        if($tab==='invoices')$q->leftJoin('employees as ue','ue.id','=','t.under_employee_id')->addSelect('ue.name as under_employee_name');
        if($tab==='insurance')$q->leftJoin('asset_insurers as ins','ins.id','=','t.insurer_id')->addSelect('ins.name as insurer_name');
        if($tab==='brands')$q->join('asset_groups as g','g.id','=','t.group_id')->addSelect('g.name as group_name');
        if($tab==='details')$q->join('asset_brands as b','b.id','=','t.brand_id')->join('asset_groups as g','g.id','=','b.group_id')->addSelect('b.name as brand_name','g.name as group_name');
        return $q;
    }
    private function refs(Request $r,string $tab):array {
        $refs=[];foreach(A::fields($tab) as $key=>$f){if($f[1]!=='relation')continue;
            $source=$f[3];if($source==='properties'&&!$r->user()->canResource('properties','view')){$refs[$key]=collect();continue;}
            $table=A::TABLES[$source]??$source;$q=DB::table($table);
            $cols=['id'];$cols=array_merge($cols,match($source){'assets'=>['asset_code','name','status','assigned_employee_id','branch','detail_id'],'employees'=>['employee_code','name','department','company_branch','status'],'details'=>['name','code','active'],'invoices'=>['invoice_no','asset_id','active'],'properties'=>['title'],default=>['name','active']});
            if($source==='vendors')$cols=['id','name'];
            // Historical references remain selectable on edits; validation rejects inactive new assignments.
            if(in_array($source,['properties','assets','employees','vendors'],true))$q->whereNull('deleted_at');
            $detailLabels=$source==='details'?DB::table('asset_details as d')->join('asset_brands as b','b.id','=','d.brand_id')->join('asset_groups as g','g.id','=','b.group_id')->get(['d.id','g.name as group_name','b.name as brand_name'])->keyBy('id'):collect();
            $assetGroups=$source==='assets'?DB::table('asset_details as d')->join('asset_brands as b','b.id','=','d.brand_id')->pluck('b.group_id','d.id'):collect();
            $refs[$key]=$q->orderBy('id')->get($cols)->map(function($row)use($source,$assetGroups,$detailLabels){if($source==='assets')$row->group_id=$assetGroups->get($row->detail_id);$row->label=match($source){'assets'=>$row->asset_code.' — '.$row->name.' ('.$row->status.')','employees'=>$row->employee_code.' — '.$row->name.' / '.($row->department??''),'details'=>($detailLabels->get($row->id)?->group_name??'').' / '.($detailLabels->get($row->id)?->brand_name??'').' / '.$row->code.' — '.$row->name,'invoices'=>$row->invoice_no.' / Asset #'.$row->asset_id,'properties'=>$row->title,default=>$row->name};if(isset($row->active)&&!$row->active)$row->label.=' (inactive)';return $row;});
        }return $refs;
    }
    private function columns(string $tab):array {
        $fields=array_map(fn($f)=>$f[0],A::fields($tab));
        $replace=['asset_id'=>['asset_reference'=>'Asset code','asset_name'=>'Asset'],'employee_id'=>['employee_name'=>'Employee'],'detail_id'=>['group_name'=>'Asset group','brand_name'=>'Brand','detail_name'=>'Basic details'],'group_id'=>['group_name'=>'Asset group'],'brand_id'=>['brand_name'=>'Brand','group_name'=>'Asset group'],'insurer_id'=>['insurer_name'=>'Insurance company'],'invoice_id'=>['invoice_reference'=>'Invoice','asset_reference'=>'Asset code','asset_name'=>'Asset'],'under_employee_id'=>['under_employee_name'=>'Under employee']];
        $cols=['id'=>'ID'];foreach($fields as $k=>$label){if(isset($replace[$k]))$cols+=$replace[$k];elseif(!in_array($k,['property_id','under_employee_id','vendor_id'],true))$cols[$k]=$label;}
        if($tab==='assets')$cols+=['employee_name'=>'Current custodian','employee_department'=>'Department'];
        if($tab==='issuances')$cols+=['returned_on'=>'Returned on','legacy'=>'Legacy custody'];
        if(in_array($tab,['issuances','disposals','registrations','insurance'],true))$cols+=['status'=>'Status'];
        if($tab==='lines')$cols+=['amount'=>'Line amount (AED)'];return $cols;
    }
    public function index(Request $r,string $page){
        $this->allow($r);$filters=$r->validate(['tab'=>['nullable','string'],'q'=>['nullable','string','max:100'],'asset_id'=>['nullable','integer','min:1'],'invoice_id'=>['nullable','integer','min:1'],'branch'=>['nullable','string','max:150'],'category'=>['nullable',Rule::in(A::CATEGORIES)],'group_id'=>['nullable','integer','min:1'],'department'=>['nullable','string','max:150'],'employee_id'=>['nullable','integer','min:1'],'state'=>['nullable','string','max:30'],'from'=>['nullable','date_format:Y-m-d'],'to'=>['nullable','date_format:Y-m-d',...($r->filled('from')?['after_or_equal:from']:[])],'edit'=>['nullable','integer','min:1'],'export'=>['nullable',Rule::in(['csv'])],'columns'=>['nullable','array'],'columns.*'=>['string','max:80']]);
        $tab=$this->tab($page,$filters['tab']??null);$report=$page==='reports';$target=in_array($tab,['register','asset-details'],true)?'assets':$tab;
        if($target==='maintenance')abort_unless($r->user()->canResource('asset_maintenance','view'),403);
        $q=$this->query($target);$fields=A::fields($target);if($target==='disposals')$fields['disposal_type'][3]=$this->disposalTypes();$columns=$this->columns($target);$table=A::TABLES[$target];
        if(!empty($filters['asset_id'])){if($target==='assets')$q->where('t.id',$filters['asset_id']);elseif($target==='lines')$q->where('i.asset_id',$filters['asset_id']);elseif(isset($fields['asset_id']))$q->where('t.asset_id',$filters['asset_id']);}
        if(!empty($filters['category'])&&$target==='assets')$q->where('t.category',$filters['category']);
        if(!empty($filters['group_id'])){if($target==='assets')$q->where('g.id',$filters['group_id']);elseif(isset($fields['asset_id'])||$target==='lines')$q->whereIn('a.detail_id',DB::table('asset_details as gd')->join('asset_brands as gb','gb.id','=','gd.brand_id')->where('gb.group_id',$filters['group_id'])->select('gd.id'));}
        if(!empty($filters['branch'])){if($target==='assets'||$target==='issuances')$q->where('t.branch',$filters['branch']);elseif(isset($fields['asset_id'])||$target==='lines')$q->where('a.branch',$filters['branch']);}
        if($target==='lines'&&!empty($filters['invoice_id']))$q->where('t.invoice_id',$filters['invoice_id']);
        if(!empty($filters['department'])){if($target==='assets')$q->where('e.department',$filters['department']);elseif($target==='issuances')$q->where('t.department',$filters['department']);}
        if(!empty($filters['employee_id'])){if($target==='assets')$q->where('t.assigned_employee_id',$filters['employee_id']);elseif($target==='issuances')$q->where('t.employee_id',$filters['employee_id']);}
        $state=$filters['state']??null;
        if($state==='issued'&&$target==='assets')$q->whereNotNull('t.assigned_employee_id');elseif($state==='unissued'&&$target==='assets')$q->whereNull('t.assigned_employee_id');elseif($state==='expired'&&in_array($target,['registrations','insurance'],true))$q->where('t.status','active')->where('t.expiry_date','<',now()->toDateString());elseif($state&&isset($columns['status']))$q->where('t.status',$state);elseif(in_array($state,['active','inactive'],true)&&isset($fields['active']))$q->where('t.active',$state==='active');
        $date=match($target){'assets'=>'purchase_date','issuances','invoices'=>'issued_on','disposals'=>'disposed_on','registrations','insurance'=>'expiry_date','maintenance'=>'service_date',default=>null};
        if($date){if(!empty($filters['from']))$q->where('t.'.$date,'>=',$filters['from']);if(!empty($filters['to']))$q->where('t.'.$date,'<=',$filters['to']);}
        if(!empty($filters['q'])){$search='%'.addcslashes($filters['q'],'%_\\').'%';$q->where(function($sub)use($fields,$search,$target){foreach($fields as $k=>$f)if(in_array($f[1],['text','textarea'],true))$sub->orWhere('t.'.$k,'like',$search);if(isset($fields['asset_id'])||$target==='lines')$sub->orWhere('a.asset_code','like',$search)->orWhere('a.name','like',$search);});}
        $q->orderByDesc('t.id');
        if($report&&!empty($filters['columns'])){$columns=array_intersect_key($columns,array_flip($filters['columns']));if(!$columns)$this->fail('columns','Choose at least one valid report column.');}
        if(($filters['export']??null)==='csv'){
            $this->allow($r,'export');if($target==='maintenance')abort_unless($r->user()->canResource('asset_maintenance','export'),403);
            return response()->streamDownload(function()use($q,$columns){$out=fopen('php://output','w');fputcsv($out,array_values($columns),',','"','');foreach($q->cursor() as $row){$data=[];foreach($columns as $key=>$label){$value=(string)($row->$key??'');$data[]=\App\Support\CallCenter::csvCell($value);}fputcsv($out,$data,',','"','');}fclose($out);},'assets-'.$tab.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
        }
        $edit=null;if(!$report&&!empty($filters['edit'])){$this->allow($r,'edit');$edit=$this->query($target)->where('t.id',$filters['edit'])->first();abort_unless($edit,404);if($target==='disposals'&&!in_array($edit->disposal_type,$fields['disposal_type'][3],true))$fields['disposal_type'][3][]=$edit->disposal_type;}
        $rows=$q->paginate(25)->withQueryString();$refs=$report?[]:$this->refs($r,$target);$allColumns=$this->columns($target);
        $groups=DB::table('asset_groups')->orderBy('name')->get(['id','name']);$employees=DB::table('employees')->orderBy('name')->get(['id','name','employee_code','department']);$assetOptions=DB::table('assets')->whereNull('deleted_at')->orderBy('asset_code')->get(['id','asset_code','name']);$invoiceOptions=$target==='lines'?DB::table('asset_invoices')->orderBy('invoice_no')->get(['id','invoice_no','asset_id']):collect();
        $title=A::PAGES[$page];return view('crm.assets.index',compact('page','tab','target','report','title','fields','columns','allColumns','rows','refs','edit','filters','groups','employees','assetOptions','invoiceOptions'));
    }
    private function disposalTypes():array {
        $types=DB::table('rems_admin_definitions')->where('category','Asset Disposal Types')->where('active',true)->orderBy('name')->pluck('name')->all();
        return array_values(array_filter($types,fn($type)=>mb_strlen($type)<=100))?:A::DISPOSAL;
    }
    private function rules(string $tab):array {
        $rules=[];foreach(A::fields($tab) as $k=>$f){$rule=[$f[2]?'required':'nullable'];$rule=array_merge($rule,match($f[1]){'relation'=>['integer','min:1'],'checkbox'=>['boolean'],'select'=>[Rule::in($f[3])],'date'=>['date_format:Y-m-d'],'money'=>['regex:/^\d{1,12}(?:\.\d{1,2})?$/','numeric','min:0'],'integer'=>['integer','between:'.($k==='quantity'?1:0).',1000000'],'textarea'=>['string','max:5000'],default=>['string','max:150']});$rules[$k]=$rule;}
        if(isset($rules['expiry_date']))$rules['expiry_date'][]='after_or_equal:start_date';return $rules;
    }
    private function lockedAsset(int $id):object {return DB::table('assets')->whereNull('deleted_at')->where('id',$id)->lockForUpdate()->first()??abort(404);}
    private function unique(string $table,string $field,$value,?int $id,array $scope=[]):void {$q=DB::table($table)->where($field,$value);foreach($scope as $k=>$v)$q->where($k,$v);if($id)$q->where('id','!=',$id);if($q->exists())$this->fail($field,'This value is already registered.');}
    private function reference(string $table,int $id,bool $active=true):object {
        $q=DB::table($table)->where('id',$id);if(in_array($table,['assets','employees','properties','vendors'],true))$q->whereNull('deleted_at');$row=$q->lockForUpdate()->first();
        if(!$row||($active&&isset($row->active)&&!$row->active))$this->fail('reference','The selected reference is unavailable or inactive.');return $row;
    }
    public function save(Request $r,string $page,string $tab,?int $id=null){
        $this->allow($r,$id?'edit':'create');abort_if($page==='reports',404);$this->tab($page,$tab);$table=A::TABLES[$tab];$rules=$this->rules($tab);if($tab==='disposals'){$types=$this->disposalTypes();if($id){$previous=DB::table($table)->where('id',$id)->value('disposal_type');if($previous!==null)$types[]=$previous;}$rules['disposal_type']=['required','string','max:100',Rule::in($types)];}$data=$r->validate($rules);foreach(A::fields($tab) as $key=>$field){if($field[1]==='checkbox')$data[$key]=$r->boolean($key);elseif(!array_key_exists($key,$data))$data[$key]=null;}
        try {DB::transaction(function()use($r,$tab,$table,$data,$id){
            $parent=null;if(isset($data['asset_id']))$parent=$this->lockedAsset((int)$data['asset_id']);
            if($tab==='lines'){$invoice=DB::table('asset_invoices')->where('id',$data['invoice_id'])->first()??abort(404);$parent=$this->lockedAsset((int)$invoice->asset_id);$invoice=$this->reference('asset_invoices',(int)$data['invoice_id']);}
            $old=null;if($id){$q=DB::table($table)->where('id',$id);if($tab==='assets')$q->whereNull('deleted_at');if(in_array($tab,['registrations','insurance'],true))$q->where('kind',$tab==='insurance'?'insurance':'registration');$old=$q->lockForUpdate()->first()??abort(404);}
            foreach(['asset_id','invoice_id'] as $fk)if($old&&isset($data[$fk])&&(int)$old->$fk!==(int)$data[$fk])$this->fail($fk,'The parent record cannot be changed. Create a new record instead.');
            if($tab==='assets'){
                $this->unique($table,'asset_code',$data['asset_code'],$id);if(!$id&&!$data['detail_id'])$this->fail('detail_id','Create and select asset basic details first.');if($old&&$old->status==='disposed')$this->fail('status','Cancel the disposal before editing this asset.');
                if($old&&(DB::table('asset_issuances')->where('asset_id',$id)->where('issued_on','<',$data['purchase_date'])->exists()||DB::table('asset_disposals')->where('asset_id',$id)->where('disposed_on','<',$data['purchase_date'])->exists()))$this->fail('purchase_date','Purchase date cannot follow an existing issuance or disposal.');
                if($old&&$old->assigned_employee_id&&in_array($data['status'],['lost','retired'],true))$this->fail('status','Return the issued asset first.');
                if($data['detail_id']){$detail=$this->reference('asset_details',(int)$data['detail_id'],!$old||(int)$old->detail_id!==(int)$data['detail_id']);$brand=$this->reference('asset_brands',(int)$detail->brand_id,!$old||(int)$old->detail_id!==(int)$data['detail_id']);$this->reference('asset_groups',(int)$brand->group_id,!$old||(int)$old->detail_id!==(int)$data['detail_id']);}
                if(!$r->user()->canResource('properties','view')){unset($data['property_id']);}elseif($data['property_id'])$this->reference('properties',(int)$data['property_id'],false);
                if(!$id)$data['created_by']=$r->user()->id;
            }elseif($tab==='groups'||$tab==='insurers'){$this->unique($table,'name',$data['name'],$id);if($tab==='groups')$this->unique($table,'code',$data['code'],$id);}
            elseif($tab==='brands'){$this->reference('asset_groups',(int)$data['group_id']);$this->unique($table,'name',$data['name'],$id,['group_id'=>$data['group_id']]);if($old&&(int)$old->group_id!==(int)$data['group_id']&&DB::table('asset_details')->where('brand_id',$id)->exists())$this->fail('group_id','A brand with basic details cannot change group.');}
            elseif($tab==='details'){$brand=$this->reference('asset_brands',(int)$data['brand_id']);$this->reference('asset_groups',(int)$brand->group_id);$this->unique($table,'code',$data['code'],$id);if($old&&(int)$old->brand_id!==(int)$data['brand_id']&&DB::table('assets')->where('detail_id',$id)->exists())$this->fail('brand_id','A detail used by assets cannot change brand.');}
            elseif($tab==='issuances'){
                if($old&&$old->status!=='issued')$this->fail('status','Returned records are retained as history.');
                if(!$old&&$parent->status!=='active')$this->fail('asset_id','Only active assets may be issued.');if($old&&(int)$parent->assigned_employee_id!==(int)$old->employee_id)$this->fail('asset_id','Custody mismatch; investigate before editing.');
                if(!$old&&($parent->assigned_employee_id||DB::table($table)->where('asset_id',$parent->id)->where('status','issued')->exists()))$this->fail('asset_id','Return the current assignment before issuing again.');
                if($old&&(int)$old->employee_id!==(int)$data['employee_id'])$this->fail('employee_id','Return the asset and create a new issuance to change custody.');
                $employee=$this->reference('employees',(int)$data['employee_id'],false);if(!$old&&$employee->status!=='active')$this->fail('employee_id','Select an active employee.');
                if(((!$old||$data['department']!==$old->department)&&(string)$employee->department!==$data['department'])||((!$old||$data['branch']!==$old->branch)&&$employee->company_branch&&(string)$employee->company_branch!==$data['branch']))$this->fail('department','Department and branch must match the employee record.');
                if($parent->purchase_date&&$data['issued_on']<$parent->purchase_date)$this->fail('issued_on','Issue date cannot precede purchase.');
                if($data['issued_on']>now()->toDateString())$this->fail('issued_on','Issue date cannot be in the future.');
                if(DB::table($table)->where('asset_id',$parent->id)->where('returned_on','>',$data['issued_on'])->exists())$this->fail('issued_on','Issue date precedes a recorded return.');
                $data['status']='issued';DB::table('assets')->where('id',$parent->id)->update(['assigned_employee_id'=>$employee->id,'updated_at'=>now()]);
            }elseif($tab==='disposals'){
                if($old&&$old->status!=='active')$this->fail('status','Cancelled disposal records cannot be edited.');
                if($parent->assigned_employee_id||DB::table('asset_issuances')->where('asset_id',$parent->id)->where('status','issued')->exists())$this->fail('asset_id','Return all active issuances before disposal.');
                if(!$old&&($parent->status==='disposed'||DB::table($table)->where('asset_id',$parent->id)->where('status','active')->exists()))$this->fail('asset_id','Asset already disposed.');
                if($data['disposed_on']>now()->toDateString()||($parent->purchase_date&&$data['disposed_on']<$parent->purchase_date)||DB::table('asset_issuances')->where('asset_id',$parent->id)->where('returned_on','>',$data['disposed_on'])->exists())$this->fail('disposed_on','Disposal date must follow purchase and all returns, and cannot be future.');
                if(!$old)$data['previous_status']=$parent->status;$data['status']='active';DB::table('assets')->where('id',$parent->id)->update(['status'=>'disposed','updated_at'=>now()]);
            }elseif(in_array($tab,['registrations','insurance'],true)){
                if($parent->status==='disposed')$this->fail('asset_id','Disposed assets cannot be registered or insured.');
                if($old&&$old->status!=='active')$this->fail('status','Inactive coverage records are historical.');
                $data['kind']=$tab==='insurance'?'insurance':'registration';$data['status']='active';
                $q=DB::table($table)->where('asset_id',$parent->id)->where('kind',$data['kind'])->where('status','active');if($id)$q->where('id','!=',$id);if($q->exists())$this->fail('asset_id','Deactivate the previous active record before renewal.');
                if($tab==='insurance')$this->reference('asset_insurers',(int)$data['insurer_id'],!$old||(int)$old->insurer_id!==(int)$data['insurer_id']);
            }elseif($tab==='invoices'){
                $this->unique($table,'invoice_no',$data['invoice_no'],$id,['asset_id'=>$parent->id]);if($data['under_employee_id'])$this->reference('employees',(int)$data['under_employee_id'],false);
            }elseif($tab==='lines'){$cents=A::cents((string)$data['unit_price']);$qty=(int)$data['quantity'];if($cents>intdiv(9999999999999999,$qty))$this->fail('unit_price','Line amount exceeds the supported range.');$data['amount']=A::decimal($qty*$cents);}
            $data['updated_at']=now();if($id)DB::table($table)->where('id',$id)->update($data);else{$data['created_at']=now();$id=DB::table($table)->insertGetId($data);}$this->audit($r,$table,$id,$old?'asset_updated':'asset_created');
        },3);}catch(\Illuminate\Database\UniqueConstraintViolationException $e){$this->fail('record','A record with these details already exists.');}
        return redirect()->route('crm.assets.index',['page'=>$page,'tab'=>$tab])->with('success','Record saved.');
    }
    public function transition(Request $r,string $page,string $tab,int $id){
        $this->allow($r,'edit');abort_if($page==='reports',404);$this->tab($page,$tab);$table=A::TABLES[$tab];$v=$r->validate(['action'=>['required',Rule::in(['return','cancel','deactivate','archive'])],'returned_on'=>['nullable','date_format:Y-m-d']]);
        if($v['action']==='archive')$this->allow($r,'delete');
        DB::transaction(function()use($r,$tab,$table,$id,$v){
            $lookup=DB::table($table)->where('id',$id);if(in_array($tab,['registrations','insurance'],true))$lookup->where('kind',$tab==='insurance'?'insurance':'registration');$snapshot=$lookup->first()??abort(404);
            $asset=$tab==='assets'?$this->lockedAsset($id):(isset($snapshot->asset_id)?$this->lockedAsset((int)$snapshot->asset_id):null);$row=$lookup->lockForUpdate()->first()??abort(404);
            $action=$v['action'];$change=[];
            if($tab==='issuances'&&$action==='return'){
                if($row->status!=='issued'||(int)$asset->assigned_employee_id!==(int)$row->employee_id)$this->fail('action','This record is no longer the current issuance.');$date=$v['returned_on']??null;if(!$date||$date>now()->toDateString()||($row->issued_on&&$date<$row->issued_on))$this->fail('returned_on','Enter a valid return date on or after issuance and no later than today.');
                $change=['status'=>'returned','returned_on'=>$date];DB::table('assets')->where('id',$asset->id)->update(['assigned_employee_id'=>null,'updated_at'=>now()]);
            }elseif($tab==='disposals'&&$action==='cancel'){
                if($row->status!=='active'||$asset->status!=='disposed')$this->fail('action','This disposal is not active.');$change=['status'=>'cancelled'];DB::table('assets')->where('id',$asset->id)->update(['status'=>$row->previous_status,'updated_at'=>now()]);
            }elseif(in_array($tab,['registrations','insurance'],true)&&$action==='deactivate'){$change=['status'=>'inactive'];if($row->status!=='active')$this->fail('action','Coverage is already inactive.');}
            elseif($tab==='assets'&&$action==='archive'){
                if($asset->assigned_employee_id||$asset->status==='disposed')$this->fail('action','Return custody or cancel disposal before archival.');foreach(['asset_issuances','asset_disposals','asset_coverages','asset_invoices','asset_maintenance'] as $history)if(DB::table($history)->where('asset_id',$id)->exists())$this->fail('action','Asset has history. Retire it instead of archiving.');$change=['deleted_at'=>now()];
            }else abort(422,'Invalid lifecycle action.');
            DB::table($table)->where('id',$id)->update($change+['updated_at'=>now()]);$this->audit($r,$table,$id,'asset_'.$action);
        },3);
        return redirect()->route('crm.assets.index',['page'=>$page,'tab'=>$tab])->with('success','Asset lifecycle updated.');
    }
    public function photo(Request $r,int $id){
        $this->allow($r,$r->isMethod('get')?'view':'edit');$disk=Storage::disk('local');
        if($r->isMethod('get')){$row=DB::table('assets')->whereNull('deleted_at')->where('id',$id)->first()??abort(404);abort_unless($row->photo_path&&$disk->exists($row->photo_path),404);$mime=$disk->mimeType($row->photo_path);abort_unless(in_array($mime,['image/jpeg','image/png','image/webp'],true),404);return $disk->response($row->photo_path,'asset-'.$id.'.'.pathinfo($row->photo_path,PATHINFO_EXTENSION),['Content-Type'=>$mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'],'inline');}
        $r->validate(['photo'=>['required','file','image','mimes:jpg,jpeg,png,webp','max:5120','dimensions:max_width=6000,max_height=6000']]);$path=$r->file('photo')->store('asset-photos','local');if(!$path)$this->fail('photo','Unable to store image.');
        try{$previous=DB::transaction(function()use($r,$id,$path){$asset=$this->lockedAsset($id);DB::table('assets')->where('id',$id)->update(['photo_path'=>$path,'updated_at'=>now()]);$this->audit($r,'assets',$id,'asset_photo');return $asset->photo_path;});}catch(\Throwable $e){$disk->delete($path);throw $e;}if($previous)$disk->delete($previous);
        return redirect()->route('crm.assets.index',['page'=>'management','tab'=>'assets','edit'=>$id])->with('success','Photo updated.');
    }
    public function callReports(Request $r){$this->allow($r);return (new CallCenterController())->index($r,'reports');}
}
