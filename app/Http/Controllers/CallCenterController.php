<?php
namespace App\Http\Controllers;

use App\Support\CallCenter as CC;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;

final class CallCenterController extends Controller
{
    private function inquiryQuery(Request $r): Builder
    {
        return (new InquiryController())->scope($r)->join('contacts as c','c.id','=','q.contact_id')
            ->leftJoin('employees as e','e.id','=','q.assigned_employee_id');
    }
    private function filter(Request $r): array
    {
        return $r->validate([
            'from'=>['nullable','date_format:Y-m-d'], 'to'=>['nullable','date_format:Y-m-d',Rule::when($r->filled('from'),'after_or_equal:from')],
            'department'=>['nullable','string','max:190'],'employee_id'=>['nullable','integer','min:1'],
            'status'=>['nullable',Rule::in(['new','assigned','contacted','qualified','viewing','negotiation','won','lost','closed'])],
            'priority'=>['nullable',Rule::in(['normal','high','urgent'])], 'followup'=>['nullable',Rule::in(['due','all'])],
            'q'=>['nullable','string','max:100'],'extension'=>['nullable','string','max:40'],
            'stage'=>['nullable',Rule::in(array_keys(CC::STAGES))], 'state'=>['nullable',Rule::in(['due','pending','completed','all'])],
            'report'=>['nullable',Rule::in(array_keys(CC::REPORTS))], 'export'=>['nullable',Rule::in(['csv'])],
            'fields'=>['nullable','array','max:20'],'fields.*'=>['string','max:40'],
        ]);
    }
    private function dates(Builder $q,array $f,string $column): void
    {
        if(!empty($f['from']))$q->where($column,'>=',$f['from'].' 00:00:00');
        if(!empty($f['to']))$q->where($column,'<',Carbon::parse($f['to'])->addDay()->format('Y-m-d').' 00:00:00');
    }
    private function filterInquiries(Builder $q,array $f,bool $date=true): void
    {
        if($date)$this->dates($q,$f,'q.created_at');
        if(!empty($f['department']))$q->where('q.department',$f['department']);
        if(!empty($f['employee_id']))$q->where('q.assigned_employee_id',$f['employee_id']);
        if(!empty($f['status']))$q->where('q.status',$f['status']);
        if(!empty($f['priority']))$q->where('q.priority',$f['priority']);
        if(($f['followup']??'')==='due')$q->whereNotIn('q.status',CC::TERMINAL)->whereNotNull('q.next_follow_up')->where('q.next_follow_up','<=',now());
        if(!empty($f['q'])){
            $s='%'.addcslashes($f['q'],'%_\\').'%';
            $q->where(fn($b)=>$b->where('q.reference','like',$s)->orWhere('c.name','like',$s)->orWhere('c.phone','like',$s));
        }
    }
    private function hasReview(Builder $q,string $stage,bool $exists=true): void
    {
        $fn=fn($b)=>$b->selectRaw('1')->from('crm_call_reviews as cr')->whereColumn('cr.inquiry_id','q.id')->where('cr.stage',$stage);
        if($exists)$q->whereExists($fn);else$q->whereNotExists($fn);
    }
    public function index(Request $r,string $page)
    {
        abort_unless(isset(CC::PAGES[$page]),404);
        $u=$r->user(); $dispatcher=$u->canPermission('call_center.inquiries_view');
        $f=$this->filter($r); $stage=$f['stage']??'crm_first'; $state=$f['state']??'due';
        $data=['page'=>$page,'title'=>CC::PAGES[$page],'filters'=>$f,'stage'=>$stage,'state'=>$state,'agents'=>[],'rows'=>null,'columns'=>[],'report'=>$f['report']??'summary','totals'=>null];
        if($page==='extensions'){
            abort_unless($u->canPermission('call_center.pbx_view'),403);
            $f['from']??=$f['to']??now()->toDateString(); $f['to']??=$f['from']; $data['filters']=$f;
            $q=$this->pbxQuery($f);
            $data['totals']=(clone $q)->selectRaw("COUNT(*) AS total, SUM(CASE WHEN direction='inbound' AND duration_seconds>0 THEN 1 ELSE 0 END) AS inbound, SUM(CASE WHEN direction='outbound' AND duration_seconds>0 THEN 1 ELSE 0 END) AS outbound, SUM(CASE WHEN duration_seconds=0 OR direction='missed' THEN 1 ELSE 0 END) AS missed, COALESCE(SUM(charge),0) AS charge")->first();
            [$q,$cols]=$this->pbxReport($q,!empty($f['extension']));
            return $this->table($r,$data,$q,$cols);
        }
        if($page==='reports'){
            abort_unless($dispatcher && $u->canPermission('call_center.reports'),403);
            [$q,$cols]=$this->report($r,$f,$data['report']);
            return $this->table($r,$data,$q,$cols);
        }
        if($page==='departments')abort_unless($dispatcher || CC::managerDepartment($u),403);
        elseif($page==='consultants')abort_unless($dispatcher || $u->canPermission('leasing.inquiries_view') || $u->canPermission('selling.inquiries_view'),403);
        else abort_unless($dispatcher,403);
        if($page==='transfers')abort_unless($u->canPermission('call_center.inquiries_assign'),403);
        $q=$this->inquiryQuery($r);
        $this->filterInquiries($q,$f);
        if($page==='consultants'){
            $q->whereNotNull('q.assigned_employee_id');
            if(!$dispatcher)$q->where('q.assigned_employee_id',$u->employee_id);
        }
        if($page==='departments'){
            $q->whereNotNull('q.assigned_employee_id');
            if(!$dispatcher)$q->where('q.department',CC::managerDepartment($u));
        }
        if($page==='transfers'){
            $q->whereNotIn('q.status',CC::TERMINAL); $data['agents']=(new InquiryController())->employees();
        }
        if($page==='followups'){
            $stage=in_array($stage,['crm_first','crm_second'],true)?$stage:'crm_first'; $data['stage']=$stage;
            $q->whereNotNull('q.assigned_employee_id');
            if($state==='completed')$this->hasReview($q,$stage);
            if(in_array($state,['due','pending'],true)){
                $this->hasReview($q,$stage,false); $q->whereNotIn('q.status',CC::TERMINAL);
                if($stage==='crm_second')$this->hasReview($q,'crm_first');
                if($state==='due'){
                    $days=(int)config('call_center.'.($stage==='crm_first'?'first_days':'second_days'),$stage==='crm_first'?2:15);
                    $q->where('q.created_at','<',now()->startOfDay()->subDays(max(0,$days))->addDay());
                }
            }
        }
        $q->select('q.*','c.name as client_name','c.phone as client_phone','e.name as employee_name');
        foreach(CC::STAGES as $key=>$label)$q->selectSub(DB::table('crm_call_reviews')->select('updated_at')->whereColumn('inquiry_id','q.id')->where('stage',$key),$key.'_at');
        $q->orderByDesc('q.created_at')->orderByDesc('q.id');
        $data['rows']=$q->paginate(25)->withQueryString();
        return view('crm.call-center.index',$data);
    }
    private function pbxQuery(array $f): Builder
    {
        $q=DB::table('crm_pbx_calls'); $this->dates($q,$f,'called_at');
        if(!empty($f['extension']))$q->where('extension',$f['extension']);
        if(!empty($f['department']))$q->where('department',$f['department']);
        if(!empty($f['q'])){$s='%'.addcslashes($f['q'],'%_\\').'%';$q->where(fn($b)=>$b->where('phone','like',$s)->orWhere('employee_name','like',$s)->orWhere('extension','like',$s));}
        return $q;
    }
    private function pbxReport(Builder $q,bool $detail): array
    {
        if($detail)return [$q->select('external_id','extension','employee_name','department','called_at','direction','phone','duration_seconds','charge')->orderByDesc('called_at')->orderByDesc('id'),['external_id'=>'Call ID','extension'=>'Extension','employee_name'=>'Employee','department'=>'Department','called_at'=>'Date / time','direction'=>'Direction','phone'=>'Number','duration_seconds'=>'Seconds','charge'=>'Charge']];
        return [$q->select('extension','employee_name','department')->selectRaw("COUNT(*) AS total, SUM(CASE WHEN direction='inbound' AND duration_seconds>0 THEN 1 ELSE 0 END) AS inbound, SUM(CASE WHEN direction='outbound' AND duration_seconds>0 THEN 1 ELSE 0 END) AS outbound, SUM(CASE WHEN duration_seconds=0 OR direction='missed' THEN 1 ELSE 0 END) AS missed, SUM(duration_seconds) AS seconds, SUM(charge) AS charge")->groupBy('extension','employee_name','department')->orderBy('extension')->orderBy('employee_name')->orderBy('department'),['extension'=>'Extension','employee_name'=>'Employee','department'=>'Department','total'=>'Total','inbound'=>'Incoming','outbound'=>'Outgoing','missed'=>'Missed / zero duration','seconds'=>'Seconds','charge'=>'Charge']];
    }
    private function report(Request $r,array $f,string $type): array
    {
        if(in_array($type,['extensions','pbx'],true)){
            abort_unless($r->user()->canPermission('call_center.pbx_view'),403);
            return $this->pbxReport($this->pbxQuery($f),$type==='pbx');
        }
        $q=$this->inquiryQuery($r); $this->filterInquiries($q,$f,!in_array($type,['followups','sms','transfers'],true));
        if($type==='summary')return [$q->select('q.department','q.status')->selectRaw('COUNT(*) AS total')->groupBy('q.department','q.status')->orderBy('q.department')->orderBy('q.status'),['department'=>'Department','status'=>'Status','total'=>'Inquiries']];
        if($type==='source')return [$q->select('q.source')->selectRaw('COUNT(*) AS total')->groupBy('q.source')->orderBy('q.source'),['source'=>'Inquiry source','total'=>'Inquiries']];
        if($type==='followups'){
            $q->join('crm_call_reviews as a','a.inquiry_id','=','q.id')->leftJoin('users as u','u.id','=','a.user_id'); $this->dates($q,$f,'a.updated_at');
            if(!empty($f['stage']))$q->where('a.stage',$f['stage']);
            return [$q->select('q.reference','c.name as client','q.department','a.stage','a.rating','a.note','u.name as reviewer','a.updated_at')->orderByDesc('a.updated_at')->orderByDesc('a.id'),['reference'=>'Reference','client'=>'Client','department'=>'Department','stage'=>'Stage','rating'=>'Rating','note'=>'Report','reviewer'=>'Reviewer','updated_at'=>'Updated']];
        }
        if($type==='sms'){
            $q->join('crm_call_messages as m','m.inquiry_id','=','q.id');$this->dates($q,$f,'m.created_at');
            return [$q->select('q.reference','m.channel','m.recipient','m.subject','m.body','m.status','m.created_at')->orderByDesc('m.id'),['reference'=>'Reference','channel'=>'Channel','recipient'=>'Recipient','subject'=>'Subject','body'=>'Message','status'=>'Status','created_at'=>'Submitted']];
        }
        if($type==='transfers'){
            $q->join('crm_inquiry_activities as a','a.inquiry_id','=','q.id')->leftJoin('users as u','u.id','=','a.user_id')->where('a.event','reassigned');$this->dates($q,$f,'a.created_at');
            return [$q->select('q.reference','c.name as client','a.note','a.changes','u.name as actor','a.created_at')->orderByDesc('a.id'),['reference'=>'Reference','client'=>'Client','note'=>'Reason','changes'=>'Old / new assignment','actor'=>'Transferred by','created_at'=>'Transferred']];
        }
        $fields=['reference'=>['q.reference','Reference'],'created_at'=>['q.created_at','Received'],'client'=>['c.name','Client'],'phone'=>['c.phone','Phone'],'email'=>['c.email','Email'],'department'=>['q.department','Department'],'employee'=>['e.name','Consultant'],'source'=>['q.source','Source'],'status'=>['q.status','Status'],'priority'=>['q.priority','Priority'],'budget'=>['q.budget','Budget'],'requirements'=>['q.requirements','Requirements'],'next_follow_up'=>['q.next_follow_up','Next follow-up']];
        foreach(CC::META as $key=>$label)$fields[$key]=['q.'.$key,$label];
        $selected=$type==='details'?['reference','created_at','client','phone','department','employee','source','status'] : array_keys($fields);
        if($type==='custom' && !empty($f['fields'])){
            $selected=array_values(array_unique($f['fields']));
            if(array_diff($selected,array_keys($fields)))throw ValidationException::withMessages(['fields'=>'Invalid report column.']);
        }
        $cols=[];$select=[];foreach($selected as $key){$cols[$key]=$fields[$key][1];$select[]=$fields[$key][0].' as '.$key;}
        $q->select($select);
        if($type==='full')foreach(CC::STAGES as $key=>$label){$q->selectSub(DB::table('crm_call_reviews')->select('note')->whereColumn('inquiry_id','q.id')->where('stage',$key),$key);$cols[$key]=$label;}
        return [$q->orderByDesc('q.created_at')->orderByDesc('q.id'),$cols];
    }
    private function table(Request $r,array $data,Builder $q,array $cols)
    {
        if(($data['filters']['export']??'')==='csv')return response()->streamDownload(function()use($q,$cols){
            $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,array_values($cols),',','"','');
            foreach($q->cursor() as $row)fputcsv($out,array_map(fn($k)=>CC::csvCell($row->$k??null),array_keys($cols)),',','"','');fclose($out);
        },'call-center-'.$data['page'].'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
        $data['columns']=$cols;$data['rows']=$q->paginate(50)->withQueryString();
        return view('crm.call-center.index',$data);
    }
    public function review(Request $r,int $id,string $stage)
    {
        abort_unless(isset(CC::STAGES[$stage]),404);
        $rated=in_array($stage,['crm_first','crm_second'],true);
        $v=$r->validate(['note'=>['required','string','max:5000'],'rating'=>[$rated?'required':'nullable','integer','between:1,5']]);
        DB::transaction(function()use($r,$id,$stage,$v,$rated){
            $item=(new InquiryController())->scope($r)->where('q.id',$id)->lockForUpdate()->first();
            abort_unless($item && in_array($stage,CC::stagesFor($r->user(),$item),true),403);
            if(!$item->assigned_employee_id)throw ValidationException::withMessages(['note'=>'Assign a consultant before recording reports.']);
            if($stage==='crm_second' && !DB::table('crm_call_reviews')->where('inquiry_id',$id)->where('stage','crm_first')->exists())throw ValidationException::withMessages(['note'=>'Complete the first CRM review before the second.']);
            $old=DB::table('crm_call_reviews')->where('inquiry_id',$id)->where('stage',$stage)->first();
            if(!$old && $rated && now()->lt(CC::dueAt($item,$stage)))throw ValidationException::withMessages(['note'=>'This CRM review is not due yet.']);
            $values=['note'=>$v['note'],'rating'=>$rated?$v['rating']:null,'user_id'=>$r->user()->id,'updated_at'=>now()];
            if($old)DB::table('crm_call_reviews')->where('id',$old->id)->update($values);
            else DB::table('crm_call_reviews')->insert($values+['inquiry_id'=>$id,'stage'=>$stage,'created_at'=>now()]);
            $this->activity($r,$id,'review_saved',$v['note'],['stage'=>$stage,'rating'=>$values['rating'],'previous_note'=>$old?->note,'previous_rating'=>$old?->rating]);
        });
        return back()->with('success','Follow-up report saved.');
    }
    private function activity(Request $r,int $id,string $event,?string $note,array $changes): void
    {
        $json=json_encode($changes,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        DB::table('crm_inquiry_activities')->insert(['inquiry_id'=>$id,'event'=>$event,'note'=>$note,'changes'=>$json,'user_id'=>$r->user()->id,'created_at'=>now()]);
        DB::table('audit_logs')->insert(['resource'=>'crm_inquiries','record_id'=>$id,'user_id'=>$r->user()->id,'action'=>$event,'details'=>$json,'ip'=>$r->ip(),'created_at'=>now()]);
    }
    public function message(Request $r,int $id)
    {
        abort_unless($r->user()->canPermission('call_center.inquiries_view') && $r->user()->canPermission('call_center.communicate'),403);
        $v=$r->validate(['channel'=>['required',Rule::in(['email','sms'])],'subject'=>['required_if:channel,email','nullable','string','max:190','not_regex:/[\r\n]/'],'body'=>['required','string','max:2000'],'confirm'=>['accepted']]);
        $item=$this->inquiryQuery($r)->where('q.id',$id)->select('q.id','c.email','c.phone')->first();abort_unless($item,404);
        $email=$v['channel']==='email';$recipient=$email?trim((string)$item->email):preg_replace('/[\s()+-]/','',(string)$item->phone);
        if(!$email){if(str_starts_with($recipient,'00'))$recipient=substr($recipient,2);if(preg_match('/^05\d{8}$/',$recipient))$recipient='971'.substr($recipient,1);}
        if($email){
            if(!filter_var($recipient,FILTER_VALIDATE_EMAIL))throw ValidationException::withMessages(['channel'=>'The contact has no valid email.']);
            if(config('mail.default')!=='smtp')throw ValidationException::withMessages(['channel'=>'SMTP is not configured. No email was sent.']);
        }else{
            $url=(string)config('call_center.sms_url');$ack=(string)config('call_center.sms_success');
            if(!preg_match('/^[1-9]\d{7,14}$/',$recipient))throw ValidationException::withMessages(['channel'=>'The contact has no valid international SMS number.']);
            if(!str_starts_with($url,'https://') || !str_contains($url,'{number}') || !str_contains($url,'{message}') || $ack==='')throw ValidationException::withMessages(['channel'=>'SMS gateway is not configured. No SMS was sent.']);
        }
        $messageId=DB::table('crm_call_messages')->insertGetId(['inquiry_id'=>$id,'user_id'=>$r->user()->id,'channel'=>$v['channel'],'recipient'=>$recipient,'subject'=>$email?$v['subject']:null,'body'=>$v['body'],'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        // Never retry automatically: a timeout may happen after the provider has accepted a message.
        $status='unknown';
        try{
            if($email){$sent=Mail::raw($v['body'],fn($m)=>$m->to($recipient)->subject($v['subject']));$status=$sent?'accepted':'unknown';}
            else{$response=Http::connectTimeout(5)->timeout(15)->withoutRedirecting()->get(strtr($url,['{number}'=>rawurlencode($recipient),'{message}'=>rawurlencode($v['body'])]));$status=$response->successful() && trim($response->body())===$ack?'accepted':'unknown';}
        }catch(\Throwable $exception){ /* Do not log transport URLs, credentials or customer content. */ }
        DB::table('crm_call_messages')->where('id',$messageId)->update(['status'=>$status,'updated_at'=>now()]);
        $this->activity($r,$id,'message_'.$status,null,['message_id'=>$messageId,'channel'=>$v['channel']]);
        return $status==='accepted'?back()->with('success','Message accepted by transport; delivery is not confirmed.'):back()->withErrors(['channel'=>'Transport result unknown. Check the provider before retrying.']);
    }
    public function importPbx(Request $r)
    {
        abort_unless($r->user()->canPermission('call_center.pbx_view') && $r->user()->canPermission('call_center.pbx_import'),403);
        $r->validate(['file'=>['required','file','max:5120','extensions:csv,txt']]);
        $handle=fopen($r->file('file')->getRealPath(),'r');if(!$handle)throw ValidationException::withMessages(['file'=>'Cannot read upload.']);
        try{$rows=\App\Support\PbxCsv::parse($handle);}catch(\UnexpectedValueException $e){throw ValidationException::withMessages(['file'=>$e->getMessage()]);}finally{fclose($handle);}
        $added=DB::transaction(function()use($rows,$r){
            $count=0;
            foreach($rows as $row){
                $existing=DB::table('crm_pbx_calls')->where('external_id',$row['external_id'])->lockForUpdate()->first();
                if($existing){if($existing->fingerprint!==$row['fingerprint'])throw ValidationException::withMessages(['file'=>'An existing call ID has different data. Nothing imported.']);continue;}
                DB::table('crm_pbx_calls')->insert($row+['imported_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);$count++;
            }
            DB::table('audit_logs')->insert(['resource'=>'crm_pbx_calls','record_id'=>null,'user_id'=>$r->user()->id,'action'=>'import','details'=>json_encode(['added'=>$count,'duplicates'=>count($rows)-$count]),'ip'=>$r->ip(),'created_at'=>now()]);
            return $count;
        });
        return back()->with('success',"Imported $added calls; ".(count($rows)-$added).' existing calls skipped.');
    }
}
