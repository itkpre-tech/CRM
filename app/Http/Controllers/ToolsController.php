<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CallCenter;
use App\Support\Selling;
use App\Support\Tools as T;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ToolsController extends Controller
{
    private function allow(Request $r,string $page,bool $write=false): void {
        abort_unless($write?T::write($r->user(),$page):T::can($r->user(),$page),403);
    }
    private function fail(string $field,string $message): never {throw ValidationException::withMessages([$field=>$message]);}
    private function audit(Request $r,string $resource,int $id,string $action,array $details=[]): void {
        DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>$resource,'record_id'=>$id,'action'=>$action,'details'=>json_encode($details,JSON_THROW_ON_ERROR),'ip'=>$r->ip(),'created_at'=>now()]);
    }
    private function users() {return DB::table('users')->where('active',true)->orderBy('name')->get(['id','name']);}
    private function departments() {return DB::table('employees')->whereNull('deleted_at')->whereNotNull('department')->where('department','!=','')->distinct()->orderBy('department')->pluck('department');}
    private function recipients(Request $r,array $v,string $prefix=''): array {
        $ids=array_map('intval',$v[$prefix.'recipients']??[]);
        $depts=$v[$prefix.'departments']??[];
        if($depts) $ids=array_merge($ids,DB::table('users')->join('employees','employees.id','=','users.employee_id')->where('users.active',true)->whereNull('employees.deleted_at')->whereIn('employees.department',$depts)->pluck('users.id')->all());
        if(!empty($v[$prefix.'all_staff'])){
            abort_unless($r->user()->canPermission('tools.broadcast'),403);
            $ids=array_merge($ids,DB::table('users')->where('active',true)->pluck('id')->all());
        }
        $ids=array_values(array_unique($ids));
        if(count($ids)>500)$this->fail('recipients','Select no more than 500 recipients.');
        if($ids && DB::table('users')->where('active',true)->whereIn('id',$ids)->count()!==count($ids))$this->fail('recipients','Some selected users are inactive or unavailable.');
        return $ids;
    }
    private function recipientRules(string $prefix=''): array {return [
        $prefix.'recipients'=>'nullable|array|max:500',$prefix.'recipients.*'=>'integer|min:1|distinct',
        $prefix.'departments'=>'nullable|array|max:100',$prefix.'departments.*'=>'string|max:190|distinct',
        $prefix.'all_staff'=>'nullable|boolean'];}
    private function documents(Request $r,string $page): Builder {
        return DB::table('tools_documents')->where('kind',$page)->when($page==='my-documents',fn($q)=>$q->where('created_by',$r->user()->id));
    }
    private function contacts(Request $r): Builder {
        return DB::table('contacts')->whereNull('deleted_at')->when(!$r->user()->canPermission('tools.clients_search'),fn($q)=>$q->where(function($b)use($r){$b->where('selling_consultant_id',$r->user()->id)->orWhere(fn($c)=>$c->whereNull('selling_consultant_id')->where(fn($d)=>$d->where('tools_assigned_user_id',$r->user()->id)->orWhere(fn($e)=>$e->whereNull('tools_assigned_user_id')->where('created_by',$r->user()->id))));}));
    }
    private function correspondence(Request $r,string $page): Builder {
        $uid=$r->user()->id;
        return DB::table('tools_correspondence')->where('kind',$page)->when(!$r->user()->canPermission('tools.correspondence_review'),fn($q)=>$q->where(fn($b)=>$b->where('created_by',$uid)->orWhere(fn($c)=>$c->where('status','approved')->whereExists(fn($s)=>$s->selectRaw('1')->from('tools_correspondence_recipients')->whereColumn('correspondence_id','tools_correspondence.id')->where('user_id',$uid)))));
    }
    private function personal(Request $r,string $page): Builder {
        $uid=$r->user()->id;
        if($page==='reminders')return DB::table('tools_reminders')->where(fn($b)=>$b->where('created_by',$uid)->orWhereExists(fn($s)=>$s->selectRaw('1')->from('tools_reminder_recipients')->whereColumn('reminder_id','tools_reminders.id')->where('user_id',$uid)));
        return DB::table('tools_planner_events')->where(fn($b)=>$b->where('created_by',$uid)->orWhere('private',false)->orWhereExists(fn($s)=>$s->selectRaw('1')->from('tools_planner_attendees')->whereColumn('event_id','tools_planner_events.id')->where('user_id',$uid)));
    }
    private function daily(Request $r): Builder {return DB::table('tools_daily_reports')->when(!$r->user()->canPermission('tools.daily_review'),fn($q)=>$q->where('created_by',$r->user()->id));}
    private function searchQuery(Request $r,string $page,array $f): array {
        $client=str_starts_with($page,'client');$table=$client?'contacts':'properties';
        $q=DB::table($table)->whereNull('deleted_at');
        $columns=$client?['id'=>'ID','name'=>'Client','kind'=>'Type','company'=>'Company','phone'=>'Phone','email'=>'Email']:['id'=>'ID','reference'=>'Reference','title'=>'Property','property_type'=>'Type','location'=>'Location','marketing_city'=>'City','marketing_property_class'=>'Class','asking_price'=>'Price (AED)','status'=>'Status'];
        $columns['custodian_id']='Assigned user ID';
        $q->select(array_diff(array_keys($columns),['custodian_id']))->selectRaw('COALESCE(selling_consultant_id,tools_assigned_user_id,created_by) as custodian_id');
        if(isset($f['owner']))$q->whereRaw('COALESCE(selling_consultant_id,tools_assigned_user_id,created_by) = ?',[(int)$f['owner']]);
        if(!empty($f['kind']))$q->where($client?'kind':'property_type',$f['kind']);
        if(!$client){
            foreach(['country'=>'marketing_country','city'=>'marketing_city','property_class'=>'marketing_property_class','project_id'=>'marketing_project_id'] as $field=>$col) {
                if(isset($f[$field]))$q->where($col,$f[$field]);
            }
            if(!empty($f['availability'])) {
                $values=$f['availability']==='both'?['both']:[$f['availability'],'both'];
                $q->where(function($b)use($values){
                    $b->where(fn($c)=>$c->whereNotNull('selling_consultant_id')->whereIn('selling_availability_for',$values))
                        ->orWhere(fn($c)=>$c->whereNull('selling_consultant_id')->whereIn('marketing_availability_for',$values));
                });
            }
            if(!empty($f['state']))$q->where('status',$f['state']);
            foreach(['min_price'=>'>=','max_price'=>'<='] as $key=>$op)if(isset($f[$key]))$q->where('asking_price',$op,$f[$key]);
        }
        return [$q,$columns];
    }
    private function textSearch(Builder $q,array $fields,?string $text): void {
        if($text!==null&&$text!==''){$needle='%'.addcslashes($text,'\\%_').'%';$q->where(fn($b)=>$b->where(function($s)use($fields,$needle){foreach($fields as $field)$s->orWhere($field,'like',$needle);}));}
    }
    private function csv(Builder $q,array $columns,string $page) {
        return response()->streamDownload(function()use($q,$columns,$page){$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,array_values($columns),',','"','');foreach($q->cursor() as $row){$values=[];foreach($columns as $key=>$label)$values[]=CallCenter::csvCell($key==='reference_display'?T::reference($row):($row->$key??''));fputcsv($out,$values,',','"','');}fclose($out);},'tools-'.$page.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
    public function reports(Request $r) {$this->allow($r,'reports');return (new CallCenterController())->index($r,'reports');}
    public function index(Request $r,string $page) {
        $this->allow($r,$page);abort_if($page==='reports',404);
        $f=$r->validate(['q'=>'nullable|string|max:150','from'=>'nullable|date_format:Y-m-d','to'=>['nullable','date_format:Y-m-d',Rule::when($r->filled('from'),'after_or_equal:from')],'state'=>'nullable|string|max:30','kind'=>'nullable|string|max:100','owner'=>'nullable|integer|min:1','department'=>'nullable|string|max:190','country'=>'nullable|string|max:190','city'=>'nullable|string|max:190','property_class'=>'nullable|string|max:190','project_id'=>'nullable|integer|min:1','availability'=>'nullable|in:sale,lease,both','min_price'=>'nullable|numeric|min:0|max:99999999999999.99','max_price'=>['nullable','numeric','min:0','max:99999999999999.99',Rule::when($r->filled('min_price'),'gte:min_price')],'month'=>'nullable|date_format:Y-m','edit'=>'nullable|integer|min:1','view'=>'nullable|integer|min:1','export'=>'nullable|in:csv']);
        $title=T::PAGES[$page];$rows=null;$columns=[];$users=collect();$departments=collect();$edit=null;$detail=null;$files=collect();$existing=collect();$recipients=collect();$cc=collect();$selected=collect();$selectedCc=collect();$history=collect();$contacts=collect();$staff=collect();$projects=collect();$calendar=collect();$month=Carbon::parse(($f['month']??now()->format('Y-m')).'-01')->startOfMonth();$webmail=T::webmail();$dateCol=null;$q=null;$search=[];$uid=$r->user()->id;
        if(in_array($page,T::DOCS,true)){
            $q=$this->documents($r,$page);$columns=['reference_display'=>'Reference','document_date'=>'Date','title'=>'Subject','recipient'=>'To','document_type'=>'Type','created_by'=>'Created by (ID)','status'=>'Status'];$dateCol='document_date';$search=['title','description','recipient','recipient_number','document_type'];
            if(isset($f['view'])){$detail=(clone $q)->where('id',$f['view'])->first()??abort(404);$files=DB::table('tools_document_files')->where('document_id',$detail->id)->orderByDesc('id')->get();}
            if(isset($f['edit'])){$this->allow($r,$page,true);$edit=(clone $q)->where('id',$f['edit'])->where('status','draft')->first()??abort(404);}
            if($page==='my-documents')$existing=DB::table('documents')->where('created_by',$uid)->orderByDesc('id')->paginate(15,['id','title','original_name','created_at'],'existing')->withQueryString();
        }elseif($page==='daily-report'){
            $q=$this->daily($r);if($r->user()->canPermission('tools.daily_review')){$users=$this->users();$departments=$this->departments();if(isset($f['owner']))$q->where('created_by',$f['owner']);if(!empty($f['department']))$q->whereIn('created_by',DB::table('users')->join('employees','employees.id','=','users.employee_id')->whereNull('employees.deleted_at')->where('employees.department',$f['department'])->select('users.id'));}$columns=['id'=>'Report ID','report_date'=>'Date','title'=>'Heading','contact_id'=>'Client ID','created_by'=>'Author ID','body'=>'Details','status'=>'Status'];$dateCol='report_date';$search=['title','body'];
            if(isset($f['edit'])){$this->allow($r,$page,true);$edit=(clone $q)->where('id',$f['edit'])->where('created_by',$uid)->where('status','active')->first()??abort(404);}
            $contacts=$this->contacts($r)->orderBy('name')->limit(500)->get(['id','name']);
        }elseif(in_array($page,T::CORRESPONDENCE,true)){
            $q=$this->correspondence($r,$page);$q->select('tools_correspondence.*')->selectSub(DB::table('tools_correspondence_recipients')->select('read_at')->whereColumn('correspondence_id','tools_correspondence.id')->where('user_id',$uid),'my_read_at');$columns=['id'=>'Reference','document_date'=>'Date','title'=>'Subject','created_by'=>'From (ID)','status'=>'Approval','my_read_at'=>'My read date'];$dateCol='document_date';$search=['title','body'];$users=$this->users();$departments=$this->departments();
            if(isset($f['view'])){$detail=(clone $q)->where('id',$f['view'])->first()??abort(404);$recipients=DB::table('tools_correspondence_recipients')->join('users','users.id','=','user_id')->where('correspondence_id',$detail->id)->get(['user_id','users.name','recipient_type','read_at']);}
            if(isset($f['edit'])){$this->allow($r,$page,true);$edit=(clone $q)->where('id',$f['edit'])->where('created_by',$uid)->whereIn('status',['pending','rejected'])->first()??abort(404);$selected=DB::table('tools_correspondence_recipients')->where('correspondence_id',$edit->id)->where('recipient_type','To')->pluck('user_id');$selectedCc=DB::table('tools_correspondence_recipients')->where('correspondence_id',$edit->id)->where('recipient_type','CC')->pluck('user_id');}
        }elseif(in_array($page,['reminders','planner'],true)){
            $q=$this->personal($r,$page);if($page==='planner')$calendar=(clone $q)->where('status','active')->whereBetween('starts_at',[$month->copy()->startOfMonth(),$month->copy()->endOfMonth()])->selectRaw('DATE(starts_at) as event_day, COUNT(*) as total')->groupByRaw('DATE(starts_at)')->pluck('total','event_day');$users=$this->users();$departments=$this->departments();
            if($page==='reminders'){$columns=['id'=>'ID','due_at'=>'Due','body'=>'Reminder','created_by'=>'Author ID','status'=>'Status','completed_at'=>'My completion'];$dateCol='due_at';$search=['body'];$q->select('tools_reminders.*')->selectSub(DB::table('tools_reminder_recipients')->select('completed_at')->whereColumn('reminder_id','tools_reminders.id')->where('user_id',$uid),'completed_at');}
            else{$columns=['id'=>'ID','starts_at'=>'Date / time','title'=>'Subject','event_type'=>'Event','venue'=>'Venue','priority'=>'Priority','body'=>'Details','status'=>'Status'];$dateCol='starts_at';$search=['title','body','venue','event_type'];}
            if(isset($f['edit'])){$this->allow($r,$page,true);$edit=(clone $q)->where('id',$f['edit'])->where('created_by',$uid)->where('status','active')->first()??abort(404);$selected=DB::table($page==='reminders'?'tools_reminder_recipients':'tools_planner_attendees')->where($page==='reminders'?'reminder_id':'event_id',$edit->id)->pluck('user_id');}
        }elseif(in_array($page,T::SEARCH,true)){
            [$q,$columns]=$this->searchQuery($r,$page,$f);$users=$this->users();if(str_starts_with($page,'property'))$projects=DB::table('rems_admin_projects')->orderBy('name')->get(['id','name']);$search=str_starts_with($page,'client')?['name','company','phone','email']:['reference','title','location','marketing_city'];
            if(str_ends_with($page,'transfer'))$history=DB::table('tools_transfers')->where('resource',str_starts_with($page,'client')?'contacts':'properties')->orderByDesc('id')->paginate(15,['*'],'history')->withQueryString();
        }elseif($page==='sms'){
            $q=DB::table('tools_sms')->where('created_by',$uid);$columns=['id'=>'ID','created_at'=>'Date','recipient_type'=>'Recipient type','recipient'=>'Phone','body'=>'Message','status'=>'Gateway status'];$dateCol='created_at';$search=['recipient','body'];$contacts=$this->contacts($r)->whereNotNull('phone')->orderBy('name')->limit(500)->get(['id','name','phone']);$staff=$r->user()->canPermission('tools.sms_staff')?$this->staffPhones()->orderBy('name')->limit(500)->get(['id','name','phone','department']):collect();
        }
        if($q){$this->textSearch($q,$search,$f['q']??null);if($dateCol){foreach(['from'=>'>=','to'=>'<='] as $key=>$op)if(!empty($f[$key]))$q->whereDate($dateCol,$op,$f[$key]);}if(!empty($f['state'])&&!in_array($page,T::SEARCH,true))$q->where('status',$f['state']);$q->orderByDesc($dateCol??'id')->orderByDesc('id');if(($f['export']??null)==='csv')return $this->csv($q,$columns,$page);$rows=$q->paginate(25)->withQueryString();}
        return view('crm.tools.index',compact('page','title','rows','columns','users','departments','edit','detail','files','existing','recipients','selected','selectedCc','history','contacts','staff','projects','calendar','month','webmail','f'));
    }
    private function docRules(): array {return ['document_date'=>'required|date_format:Y-m-d','title'=>'required|string|max:255','document_type'=>'nullable|string|max:100','description'=>'nullable|string|max:10000','recipient'=>'nullable|string|max:190','recipient_number'=>'nullable|string|max:100','recipient_details'=>'nullable|string|max:4000'];}
    public function saveDocument(Request $r,string $page,?int $id=null) {
        abort_unless(in_array($page,T::DOCS,true),404);$this->allow($r,$page,true);$v=$r->validate($this->docRules());
        DB::transaction(function()use($r,$page,$id,$v,&$saved){if($id){$row=$this->documents($r,$page)->where('id',$id)->lockForUpdate()->first()??abort(404);if($row->status!=='draft')$this->fail('title','Only drafts can be edited.');DB::table('tools_documents')->where('id',$id)->update($v+['updated_at'=>now()]);$saved=$id;}else $saved=DB::table('tools_documents')->insertGetId($v+['kind'=>$page,'created_by'=>$r->user()->id,'status'=>'draft','created_at'=>now(),'updated_at'=>now()]);$this->audit($r,'tools_documents',$saved,$id?'updated':'created');});
        return redirect()->route('crm.tools.index',['page'=>$page,'view'=>$saved])->with('success','Document reference saved. Upload the final file to issue it.');
    }
    public function upload(Request $r,string $page,int $id) {
        abort_unless(in_array($page,T::DOCS,true),404);$this->allow($r,$page,true);$r->validate(['file'=>'required|file|max:10240|mimes:pdf,doc,docx,xls,xlsx,txt,png,jpg,jpeg']);
        $row=$this->documents($r,$page)->where('id',$id)->first()??abort(404);if($row->status==='archived')$this->fail('file','Archived documents cannot be changed.');
        $file=$r->file('file');$path=$file->store('tools-documents','local');if(!$path)$this->fail('file','Storage failed.');
        try{DB::transaction(function()use($r,$page,$id,$file,$path){$row=$this->documents($r,$page)->where('id',$id)->lockForUpdate()->first()??abort(404);if($row->status==='archived')$this->fail('file','Archived documents cannot be changed.');DB::table('tools_document_files')->insert(['document_id'=>$id,'path'=>$path,'original_name'=>Str::limit(basename(str_replace('\\','/',$file->getClientOriginalName())),250,''),'mime_type'=>$file->getMimeType()??'application/octet-stream','file_size'=>$file->getSize(),'uploaded_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);DB::table('tools_documents')->where('id',$id)->update(['status'=>'issued','updated_at'=>now()]);$this->audit($r,'tools_documents',$id,'uploaded');});}catch(\Throwable $e){Storage::disk('local')->delete($path);throw $e;}
        return back()->with('success','Document uploaded. Previous file versions are retained.');
    }
    public function download(Request $r,string $page,int $id,int $file) {
        abort_unless(in_array($page,T::DOCS,true),404);$this->allow($r,$page);$this->documents($r,$page)->where('id',$id)->first()??abort(404);
        $row=DB::table('tools_document_files')->where('document_id',$id)->where('id',$file)->first()??abort(404);abort_unless(Storage::disk('local')->exists($row->path),404);return Storage::disk('local')->download($row->path,$row->original_name);
    }
    public function existingDownload(Request $r,int $id) {$this->allow($r,'my-documents');$row=DB::table('documents')->where('id',$id)->where('created_by',$r->user()->id)->first()??abort(404);abort_unless(Storage::disk('local')->exists($row->stored_path),404);return Storage::disk('local')->download($row->stored_path,$row->original_name);}
    public function archiveDocument(Request $r,string $page,int $id) {
        abort_unless(in_array($page,T::DOCS,true),404);$this->allow($r,$page,true);DB::transaction(function()use($r,$page,$id){$row=$this->documents($r,$page)->where('id',$id)->lockForUpdate()->first()??abort(404);if($row->status!=='archived'){DB::table('tools_documents')->where('id',$id)->update(['status'=>'archived','updated_at'=>now()]);$this->audit($r,'tools_documents',$id,'archived');}});return back()->with('success','Document archived.');
    }
    public function saveDaily(Request $r,?int $id=null) {
        $this->allow($r,'daily-report',true);$v=$r->validate(['report_date'=>'required|date_format:Y-m-d','title'=>'required|string|max:255','body'=>'required|string|max:10000','contact_id'=>'nullable|integer|min:1']);if(!empty($v['contact_id'])&&!$this->contacts($r)->where('id',$v['contact_id'])->exists())$this->fail('contact_id','Client not available.');
        DB::transaction(function()use($r,$id,$v){if($id){DB::table('tools_daily_reports')->where('id',$id)->where('created_by',$r->user()->id)->where('status','active')->lockForUpdate()->first()??abort(404);DB::table('tools_daily_reports')->where('id',$id)->update($v+['updated_at'=>now()]);$saved=$id;}else $saved=DB::table('tools_daily_reports')->insertGetId($v+['created_by'=>$r->user()->id,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);$this->audit($r,'tools_daily_reports',$saved,$id?'updated':'created');});return redirect()->route('crm.tools.index','daily-report')->with('success','Daily report saved.');
    }
    public function archiveDaily(Request $r,int $id) {$this->allow($r,'daily-report',true);DB::transaction(function()use($r,$id){DB::table('tools_daily_reports')->where('id',$id)->where('created_by',$r->user()->id)->where('status','active')->lockForUpdate()->first()??abort(404);DB::table('tools_daily_reports')->where('id',$id)->update(['status'=>'archived','updated_at'=>now()]);$this->audit($r,'tools_daily_reports',$id,'archived');});return back()->with('success','Daily report archived.');}
    public function saveCorrespondence(Request $r,string $page,?int $id=null) {
        abort_unless(in_array($page,T::CORRESPONDENCE,true),404);$this->allow($r,$page,true);$v=$r->validate(['document_date'=>'required|date_format:Y-m-d','title'=>'required|string|max:255','body'=>'required|string|max:20000']+$this->recipientRules()+$this->recipientRules('cc_'));
        $to=$this->recipients($r,$v);$cc=array_values(array_diff($this->recipients($r,$v,'cc_'),$to));if(!$to)$this->fail('recipients','Select at least one To recipient.');if(count($to)+count($cc)>500)$this->fail('recipients','Select no more than 500 total recipients.');
        DB::transaction(function()use($r,$page,$id,$v,$to,$cc,&$saved){$payload=collect($v)->only(['document_date','title','body'])->all()+['status'=>'pending','reviewed_by'=>null,'reviewed_at'=>null,'review_note'=>null,'updated_at'=>now()];if($id){DB::table('tools_correspondence')->where('kind',$page)->where('id',$id)->where('created_by',$r->user()->id)->whereIn('status',['pending','rejected'])->lockForUpdate()->first()??abort(404);DB::table('tools_correspondence')->where('id',$id)->update($payload);DB::table('tools_correspondence_recipients')->where('correspondence_id',$id)->delete();$saved=$id;}else $saved=DB::table('tools_correspondence')->insertGetId($payload+['kind'=>$page,'created_by'=>$r->user()->id,'created_at'=>now()]);foreach(['To'=>$to,'CC'=>$cc] as $type=>$ids)foreach($ids as $user)DB::table('tools_correspondence_recipients')->insert(['correspondence_id'=>$saved,'user_id'=>$user,'recipient_type'=>$type]);$this->audit($r,'tools_correspondence',$saved,$id?'resubmitted':'submitted');});return redirect()->route('crm.tools.index',['page'=>$page,'view'=>$saved])->with('success','Correspondence submitted for approval.');
    }
    public function review(Request $r,string $page,int $id) {
        abort_unless(in_array($page,T::CORRESPONDENCE,true),404);$this->allow($r,$page);abort_unless($r->user()->canPermission('tools.correspondence_review'),403);$v=$r->validate(['decision'=>'required|in:approved,rejected','note'=>'required_if:decision,rejected|nullable|string|max:4000']);
        DB::transaction(function()use($r,$page,$id,$v){$row=DB::table('tools_correspondence')->where('kind',$page)->where('id',$id)->lockForUpdate()->first()??abort(404);if($row->status!=='pending')$this->fail('decision','Only pending correspondence can be reviewed.');if((int)$row->created_by===(int)$r->user()->id)$this->fail('decision','A different authorized user must approve or reject this item.');DB::table('tools_correspondence')->where('id',$id)->update(['status'=>$v['decision'],'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'review_note'=>$v['note']??null,'updated_at'=>now()]);$this->audit($r,'tools_correspondence',$id,$v['decision']);});return back()->with('success','Review saved.');
    }
    public function read(Request $r,string $page,int $id) {abort_unless(in_array($page,T::CORRESPONDENCE,true),404);$this->allow($r,$page);$this->correspondence($r,$page)->where('id',$id)->where('status','approved')->first()??abort(404);DB::table('tools_correspondence_recipients')->where('correspondence_id',$id)->where('user_id',$r->user()->id)->first()??abort(404);$changed=DB::table('tools_correspondence_recipients')->where('correspondence_id',$id)->where('user_id',$r->user()->id)->whereNull('read_at')->update(['read_at'=>now()]);return back()->with('success',$changed?'Marked as read.':'No unread recipient record for this user.');}
    public function savePersonal(Request $r,string $page,?int $id=null) {
        abort_unless(in_array($page,['reminders','planner'],true),404);$this->allow($r,$page,true);$reminder=$page==='reminders';$timeKey=$reminder?'due_at':'starts_at';
        $rules=[$timeKey=>'required|date_format:Y-m-d\TH:i','body'=>($reminder?'required':'nullable').'|string|max:10000']+$this->recipientRules();
        if(!$reminder)$rules+=['title'=>'required|string|max:255','event_type'=>'required|string|max:100','venue'=>'nullable|string|max:255','priority'=>'required|in:low,normal,high,urgent','private'=>'nullable|boolean','repeat_until'=>'nullable|date_format:Y-m-d','repeat_days'=>'nullable|integer|min:1|max:365'];
        $v=$r->validate($rules);$date=Carbon::createFromFormat('Y-m-d\TH:i',$v[$timeKey],config('app.timezone'));if($reminder&&$date->isPast())$this->fail($timeKey,'Reminder date must be in the future.');$ids=$this->recipients($r,$v);$ids=array_values(array_unique(array_merge($ids,[(int)$r->user()->id])));$table=$reminder?'tools_reminders':'tools_planner_events';$join=$reminder?'tools_reminder_recipients':'tools_planner_attendees';$fk=$reminder?'reminder_id':'event_id';
        $dates=[$date];if(!$reminder&&!empty($v['repeat_until'])){if($id)$this->fail('repeat_until','Edit individual occurrences or create a new series.');$end=Carbon::parse($v['repeat_until'],config('app.timezone'))->endOfDay();if($end->lt($date)||$end->gt($date->copy()->addYear()->endOfDay()))$this->fail('repeat_until','Choose an end date within one year after the start.');for($d=$date->copy()->addDays((int)($v['repeat_days']??1));$d->lte($end);$d->addDays((int)($v['repeat_days']??1))){$dates[]=$d->copy();if(count($dates)>100)$this->fail('repeat_until','Limit each series to 100 events.');}}
        DB::transaction(function()use($r,$id,$table,$join,$fk,$timeKey,$dates,$v,$ids,$reminder){foreach($dates as $date){$payload=collect($v)->only($reminder?['body']:['title','event_type','venue','body','priority'])->all()+[$timeKey=>$date->format('Y-m-d H:i:s'),'updated_at'=>now()];if(!$reminder)$payload['private']=$r->boolean('private',true);if($id){DB::table($table)->where('id',$id)->where('created_by',$r->user()->id)->where('status','active')->lockForUpdate()->first()??abort(404);DB::table($table)->where('id',$id)->update($payload);DB::table($join)->where($fk,$id)->delete();$saved=$id;}else $saved=DB::table($table)->insertGetId($payload+['status'=>'active','created_by'=>$r->user()->id,'created_at'=>now()]);foreach($ids as $uid)DB::table($join)->insert([$fk=>$saved,'user_id'=>$uid]);$this->audit($r,$table,$saved,$id?'updated':'created');}});return redirect()->route('crm.tools.index',$page)->with('success','Saved '.count($dates).' record(s).');
    }
    public function personalAction(Request $r,string $page,int $id) {
        abort_unless(in_array($page,['reminders','planner'],true),404);$this->allow($r,$page,true);$v=$r->validate(['action'=>'required|in:complete,reopen,cancel']);$reminder=$page==='reminders';$table=$reminder?'tools_reminders':'tools_planner_events';
        DB::transaction(function()use($r,$id,$table,$reminder,$v,$page){$row=$this->personal($r,$page)->where('id',$id)->where('status','active')->lockForUpdate()->first()??abort(404);if($v['action']==='cancel'){abort_unless((int)$row->created_by===(int)$r->user()->id,403);DB::table($table)->where('id',$id)->update(['status'=>'cancelled','updated_at'=>now()]);}else{abort_unless($reminder,422);$q=DB::table('tools_reminder_recipients')->where('reminder_id',$id)->where('user_id',$r->user()->id);$q->first()??abort(404);$q->update(['completed_at'=>$v['action']==='complete'?now():null]);}$this->audit($r,$table,$id,$v['action']);});return back()->with('success','Status updated.');
    }
    private function owner(object $row): ?int {$id=$row->selling_consultant_id??$row->tools_assigned_user_id??$row->created_by??null;return $id===null?null:(int)$id;}
    public function transfer(Request $r,string $page) {
        abort_unless(in_array($page,['client-transfer','property-transfer'],true),404);$this->allow($r,$page);$v=$r->validate(['ids'=>'required|array|min:1|max:100','ids.*'=>'required|integer|min:1|distinct','from_user_id'=>'nullable|integer|min:1','to_user_id'=>'required|integer|min:1','reason'=>'required|string|max:4000','confirm'=>'accepted']);$client=$page==='client-transfer';$table=$client?'contacts':'properties';$to=(int)$v['to_user_id'];$from=isset($v['from_user_id'])?(int)$v['from_user_id']:null;
        DB::transaction(function()use($r,$v,$client,$table,$to,$from){$dest=User::query()->with('accessRole')->where('active',true)->where('id',$to)->first();if(!$dest)$this->fail('to_user_id','Select an active user.');if($to===$from)$this->fail('to_user_id','Choose a different user.');$ids=array_map('intval',$v['ids']);sort($ids);$rows=DB::table($table)->whereNull('deleted_at')->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();if($rows->count()!==count($ids))$this->fail('ids','A selected record is missing.');
            foreach($rows as $row){$current=$this->owner($row);if($current!==$from)$this->fail('ids','Selected records must all belong to the selected source user (or be unassigned). Refresh and try again.');$selling=$row->selling_consultant_id!==null;
                if($selling){if(!Selling::can($dest,'clients','edit')||!Selling::can($dest,'properties','edit'))$this->fail('to_user_id','Destination needs Selling client and property edit permissions.');
                    if(!$client){$owner=DB::table('contacts')->whereNull('deleted_at')->where('id',$row->owner_contact_id)->lockForUpdate()->first();if(!$owner||(int)$owner->selling_consultant_id!==$to)$this->fail('ids','Selling properties follow their client. Transfer the client (and its properties) instead.');$related=DB::table('properties')->whereNull('deleted_at')->where(fn($q)=>$q->where('selling_parent_id',$row->id)->orWhere('id',$row->selling_parent_id))->exists();if($related)$this->fail('ids','Transfer the entire client to preserve the property hierarchy.');}
                }elseif(!$dest->canResource($table,'view')&&!$dest->canPermission('tools.'.($client?'clients':'properties').'_search'))$this->fail('to_user_id','Destination needs access to the relevant record type.');
                if($client&&$selling){$children=DB::table('properties')->whereNull('deleted_at')->where('owner_contact_id',$row->id)->whereNotNull('selling_consultant_id')->orderBy('id')->lockForUpdate()->get();foreach($children as $child){if((int)$child->selling_consultant_id!==$current)$this->fail('ids','Client has inconsistent property assignments; correct them before transfer.');$this->recordTransfer($r,'properties',$child,$to,$v['reason'],true);}}
                $this->recordTransfer($r,$table,$row,$to,$v['reason'],$selling);
            }
        },3);return back()->with('success','Selected records transferred. Original creator and transfer history retained.');
    }
    private function recordTransfer(Request $r,string $table,object $row,int $to,string $reason,bool $selling): void {
        $payload=['tools_assigned_user_id'=>$to,'updated_at'=>now()];if($selling)$payload['selling_consultant_id']=$to;DB::table($table)->where('id',$row->id)->update($payload);DB::table('tools_transfers')->insert(['resource'=>$table,'record_id'=>$row->id,'from_user_id'=>$this->owner($row),'to_user_id'=>$to,'created_by'=>$r->user()->id,'reason'=>$reason,'created_at'=>now(),'updated_at'=>now()]);$this->audit($r,$table,$row->id,'tools_transfer',['from'=>$this->owner($row),'to'=>$to]);
    }
    private function staffPhones(): Builder {return DB::table('employees')->whereNull('deleted_at')->where('status','active')->whereNotNull('phone')->where('phone','!=','');}
    public function sms(Request $r) {
        $this->allow($r,'sms');
        $v=$r->validate(['recipient_type'=>'required|in:contact,employee,manual','contact_id'=>'required_if:recipient_type,contact|nullable|integer|min:1','employee_id'=>'required_if:recipient_type,employee|nullable|integer|min:1','phone'=>'required_if:recipient_type,manual|nullable|string|max:40','consent_note'=>'required_if:recipient_type,manual|nullable|string|max:1000','body'=>'required|string|max:1000','request_token'=>'required|uuid','confirm'=>'accepted']);
        $url=(string)config('call_center.sms_url');$ack=(string)config('call_center.sms_success');if(!str_starts_with($url,'https://')||!str_contains($url,'{number}')||!str_contains($url,'{message}')||$ack==='')$this->fail('confirm','SMS gateway is not configured. Nothing was sent.');
        $contact=null;$employee=null;$consent=null;
        if($v['recipient_type']==='contact'){
            $contact=$this->contacts($r)->where('id',$v['contact_id'])->first()??abort(404);
            if(!$contact->marketing_sms_consent||!trim((string)$contact->marketing_consent_note))$this->fail('confirm','Recorded SMS consent is required for this contact.');
            $phone=(string)$contact->phone;$consent=$contact->marketing_consent_note;
        }elseif($v['recipient_type']==='employee'){
            abort_unless($r->user()->canPermission('tools.sms_staff'),403);
            $employee=$this->staffPhones()->where('id',$v['employee_id'])->first()??abort(404);$phone=(string)$employee->phone;
        }else{
            abort_unless($r->user()->canPermission('tools.sms_external'),403);
            $phone=$v['phone'];$consent=$v['consent_note'];
        }
        $recipient=T::phone($phone);if(!$recipient)$this->fail('confirm','Provide a valid international phone number.');
        // Unique request tokens prevent repeat form submission. No automatic retry on uncertain results.
        $inserted=DB::table('tools_sms')->insertOrIgnore(['request_token'=>$v['request_token'],'created_by'=>$r->user()->id,'contact_id'=>$contact?->id,'employee_id'=>$employee?->id,'recipient_type'=>$v['recipient_type'],'consent_note'=>$consent,'recipient'=>$recipient,'body'=>$v['body'],'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);if(!$inserted)$this->fail('confirm','This request was already submitted. Check the SMS history.');
        $id=DB::table('tools_sms')->where('request_token',$v['request_token'])->value('id');$status='unknown';try{$response=Http::connectTimeout(5)->timeout(15)->withoutRedirecting()->get(strtr($url,['{number}'=>rawurlencode($recipient),'{message}'=>rawurlencode($v['body'])]));if($response->successful()&&trim($response->body())===$ack)$status='accepted';}catch(\Throwable){/* No automatic retry; do not log URL credentials. */}
        DB::transaction(function()use($r,$id,$status){DB::table('tools_sms')->where('id',$id)->update(['status'=>$status,'updated_at'=>now()]);$this->audit($r,'tools_sms',(int)$id,$status);});return back()->with('success',$status==='accepted'?'Gateway accepted the message; delivery is not confirmed.':'Gateway result uncertain. Check with the provider before sending again.');
    }
}
