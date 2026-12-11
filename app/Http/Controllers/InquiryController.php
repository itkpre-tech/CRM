<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Crm;
use App\Support\CallCenter;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;

/** Private inquiry hand-off between Call Center, Leasing and Local Sales. */
class InquiryController extends Controller
{
    public const DEPARTMENTS=['leasing'=>'Leasing','selling'=>'Sales'];
    private const SOURCES=['phone','website','whatsapp','walk_in','referral','social','campaign','other'];
    private const STATUSES=['new','assigned','contacted','qualified','viewing','negotiation','won','lost','closed'];

    private function isDispatcher(User $user): bool
    {
        return $user->canPermission('call_center.inquiries_view');
    }

    public function scope(Request $request): Builder
    {
        $q=DB::table('crm_inquiries as q');
        if ($this->isDispatcher($request->user())) return $q;
        $managerDepartment=CallCenter::managerDepartment($request->user());
        if($managerDepartment) return $q->where(function($query)use($managerDepartment,$request){
            $query->where('q.department',$managerDepartment);
            foreach(array_keys(self::DEPARTMENTS) as $department) if($request->user()->canPermission($department.'.inquiries_view'))
                $query->orWhere(fn($own)=>$own->where('q.department',$department)->where('q.assigned_employee_id',$request->user()->employee_id));
        });
        $employeeId=$request->user()->employee_id;
        abort_unless($employeeId && ($request->user()->canPermission('leasing.inquiries_view') || $request->user()->canPermission('selling.inquiries_view')),403);
        // A department user can only read records assigned to their own employee profile.
        $allowed=[];
        if ($request->user()->canPermission('leasing.inquiries_view')) $allowed[]='leasing';
        if ($request->user()->canPermission('selling.inquiries_view')) $allowed[]='selling';
        return $q->where('q.assigned_employee_id',$employeeId)->whereIn('q.department',$allowed);
    }

    private function canManage(Request $request, object $inquiry): bool
    {
        $user=$request->user();
        if ($this->isDispatcher($user) && $user->canPermission('call_center.inquiries_followup')) return true;
        if (!$user->employee_id || (int)$inquiry->assigned_employee_id !== (int)$user->employee_id) return false;
        return $user->canPermission($inquiry->department.'.inquiries_update');
    }

    public function employees(): array
    {
        $rows=DB::table('employees as e')
            ->join('users as u','u.employee_id','=','e.id')
            ->where('u.active',true)->whereNull('e.deleted_at')
            ->where('e.status','active')->whereIn('e.department',array_values(self::DEPARTMENTS))
            ->select(['e.id','e.name','e.department','u.id as user_id'])->orderBy('e.name')->get();
        $users=User::with('accessRole')->whereIn('id',$rows->pluck('user_id'))->get()->keyBy('id');
        $out=['leasing'=>[],'selling'=>[]];
        foreach ($rows as $row) {
            $department=array_search($row->department,self::DEPARTMENTS,true);
            if ($department && ($users[$row->user_id]??null)?->canPermission($department.'.inquiries_view')) {
                $out[$department][]=['id'=>$row->id,'name'=>$row->name];
            }
        }
        return $out;
    }

    private function validateAssignee(?int $id,string $department): void
    {
        if (!$id) return;
        $agents=$this->employees()[$department]??[];
        if (!in_array($id,array_column($agents,'id'),true)) {
            throw ValidationException::withMessages(['assigned_employee_id'=>'Select an active employee from the destination department with a linked CRM login and inquiry access.']);
        }
    }

    private function log(int $inquiryId, Request $request,string $event,?string $note=null,array $changes=[]):void
    {
        DB::table('crm_inquiry_activities')->insert([
            'inquiry_id'=>$inquiryId,'event'=>$event,'note'=>$note,'changes'=>$changes?json_encode($changes,JSON_UNESCAPED_UNICODE):null,
            'user_id'=>$request->user()->id,'created_at'=>now()
        ]);
        DB::table('audit_logs')->insert([
            'user_id'=>$request->user()->id,'resource'=>'crm_inquiries','record_id'=>$inquiryId,
            'action'=>$event,'details'=>json_encode($changes,JSON_UNESCAPED_UNICODE),'ip'=>$request->ip(),'created_at'=>now()
        ]);
    }

    private function updateLead(object $inquiry,array $fields): void
    {
        if (!$inquiry->lead_id) return;
        $data=['updated_at'=>now()];
        if (array_key_exists('department',$fields)) $data['intent']=$fields['department']==='leasing'?'rent':'buy';
        if (array_key_exists('assigned_employee_id',$fields)) $data['assigned_employee_id']=$fields['assigned_employee_id'];
        if (array_key_exists('next_follow_up',$fields)) $data['next_follow_up']=$fields['next_follow_up'];
        if (array_key_exists('status',$fields)) {
            $status=$fields['status'];
            $stage=match ($status) {'qualified','contacted'=>'qualified','viewing'=>'viewing','negotiation'=>'negotiation','won'=>'won','lost'=>'lost',default=>null};
            if ($stage!==null) $data['stage']=$stage;
        }
        DB::table('leads')->where('id',$inquiry->lead_id)->whereNull('deleted_at')->update($data);
    }

    public function index(Request $request)
    {
        $q=$this->scope($request)->join('contacts as c','c.id','=','q.contact_id')
            ->leftJoin('employees as e','e.id','=','q.assigned_employee_id')
            ->select('q.*','c.name as client_name','c.phone as client_phone','e.name as employee_name');
        $filter=$request->validate([
            'department'=>['nullable',Rule::in(array_keys(self::DEPARTMENTS))],
            'status'=>['nullable',Rule::in(self::STATUSES)],
            'q'=>['nullable','string','max:100'],
            'priority'=>['nullable',Rule::in(['normal','high','urgent'])],
            'followup'=>['nullable',Rule::in(['due','all'])],
        ]);
        if(!empty($filter['department']))$q->where('q.department',$filter['department']);
        if(!empty($filter['status']))$q->where('q.status',$filter['status']);
        if(!empty($filter['priority']))$q->where('q.priority',$filter['priority']);
        if(($filter['followup']??'')==='due')$q->whereNotNull('q.next_follow_up')->where('q.next_follow_up','<=',now())->whereNotIn('q.status',['won','lost','closed']);
        if(!empty($filter['q'])){
            $search=addcslashes(trim($filter['q']),'%_\\');
            $q->where(fn($builder)=>$builder->where('c.name','like','%'.$search.'%')->orWhere('c.phone','like','%'.$search.'%')->orWhere('q.reference','like','%'.$search.'%'));
        }
        $list=$q->orderByRaw("CASE WHEN q.priority = 'urgent' THEN 0 WHEN q.priority = 'high' THEN 1 ELSE 2 END")
            ->orderByDesc('q.created_at')->paginate(20)->withQueryString();
        $counts=[];
        foreach(['all','unassigned','due'] as $bucket){
            $base=$this->scope($request);
            if($bucket==='unassigned')$base->whereNull('q.assigned_employee_id');
            if($bucket==='due')$base->whereNotIn('q.status',['won','lost','closed'])->whereNotNull('q.next_follow_up')->where('q.next_follow_up','<=',now());
            $counts[$bucket]=$base->count();
        }
        return view('crm.inquiries.index',['list'=>$list,'counts'=>$counts,'filter'=>$filter,'dispatcher'=>$this->isDispatcher($request->user()),'managerDepartment'=>CallCenter::managerDepartment($request->user())]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->canPermission('call_center.inquiries_create'),403);
        $contacts=DB::table('contacts')->whereNull('deleted_at')->orderByDesc('id')->limit(500)->get(['id','name','phone']);
        $units=$request->user()->canResource('units','view')?DB::table('units')->whereNull('deleted_at')->orderByDesc('id')->limit(300)->get(['id','unit_number']):collect();
        $agents=$request->user()->canPermission('call_center.inquiries_assign')?$this->employees():['leasing'=>[],'selling'=>[]];
        return view('crm.inquiries.create',compact('contacts','units','agents'));
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canPermission('call_center.inquiries_create'),403);
        $canAssign=$request->user()->canPermission('call_center.inquiries_assign');
        $v=$request->validate([
            'contact_id'=>['nullable','integer',Rule::exists('contacts','id')->whereNull('deleted_at')],
            'name'=>['nullable','string','max:500'],'phone'=>['nullable','string','max:100'],
            'email'=>['nullable','email','max:190'],
            'department'=>['required',Rule::in(array_keys(self::DEPARTMENTS))],
            'source'=>['required',Rule::in(self::SOURCES)],
            'priority'=>['required',Rule::in(['normal','high','urgent'])],
            'budget'=>['nullable','numeric','min:0','max:999999999999'],
            'requirements'=>['required','string','max:10000'],
            'interested_unit_id'=>['nullable','integer',Rule::exists('units','id')->whereNull('deleted_at')],
            'next_follow_up'=>['nullable','date'],
            'assigned_employee_id'=>['nullable','integer'],
        ]+array_fill_keys(array_keys(CallCenter::META),['nullable','string','max:190']));
        if(!$request->user()->canResource('units','view') && !empty($v['interested_unit_id']))abort(403);
        if(!empty($v['assigned_employee_id']) && !$canAssign)abort(403);
        if (!empty($v['next_follow_up'])) $v['next_follow_up']=Carbon::parse($v['next_follow_up'])->format('Y-m-d H:i:s');
        $assignee=$canAssign?(int)($v['assigned_employee_id']??0):0;
        $this->validateAssignee($assignee?:null,$v['department']);
        if(empty($v['contact_id'])){
            if(!filled($v['name']??null))throw ValidationException::withMessages(['name'=>'Enter a customer name or select an existing contact.']);
            if(!filled($v['phone']??null) && !filled($v['email']??null))throw ValidationException::withMessages(['phone'=>'Enter at least a phone number or email.']);
        }
        $id=DB::transaction(function()use($request,$v,$assignee){
            $contactId=(int)($v['contact_id']??0);
            if(!$contactId){
                // Exact-match re-use avoids creating a second customer for repeat inquiries.
                $existing=null;
                if(filled($v['email']??null))$existing=DB::table('contacts')->whereNull('deleted_at')->whereRaw('LOWER(email) = ?',[mb_strtolower(trim($v['email']))])->first();
                if(!$existing && filled($v['phone']??null))$existing=DB::table('contacts')->whereNull('deleted_at')->where('phone',trim($v['phone']))->first();
                if($existing){
                    // A shared phone/email is not proof of identity. Do not silently merge different names.
                    if(mb_strtolower(trim((string)$existing->name))!==mb_strtolower(trim((string)$v['name'])))
                        throw ValidationException::withMessages(['contact_id'=>'This email/phone belongs to an existing contact. Select the correct contact explicitly to avoid mixing customers.']);
                    $contactId=(int)$existing->id;
                }
                else $contactId=(int)DB::table('contacts')->insertGetId([
                    'name'=>trim($v['name']),'kind'=>$v['department']==='leasing'?'tenant':'buyer',
                    'phone'=>trim($v['phone']??'')?:null,'email'=>trim($v['email']??'')?:null,
                    'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()
                ]);
            }
            $contact=DB::table('contacts')->where('id',$contactId)->first();
            $leadId=DB::table('leads')->insertGetId([
                'name'=>$contact->name,'contact_id'=>$contactId,'phone'=>$contact->phone,'email'=>$contact->email,
                'interested_unit_id'=>$v['interested_unit_id']??null,
                'assigned_employee_id'=>$assignee?:null,'source'=>$v['source'],'intent'=>$v['department']==='leasing'?'rent':'buy',
                'budget'=>$v['budget']??null,'stage'=>'new','next_follow_up'=>$v['next_follow_up']??null,
                'notes'=>$v['requirements'],'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()
            ]);
            $id=DB::table('crm_inquiries')->insertGetId([
                'contact_id'=>$contactId,'lead_id'=>$leadId,'interested_unit_id'=>$v['interested_unit_id']??null,
                'department'=>$v['department'],'assigned_employee_id'=>$assignee?:null,
                'assigned_at'=>$assignee?now():null,'source'=>$v['source'],'priority'=>$v['priority'],
                'status'=>$assignee?'assigned':'new','budget'=>$v['budget']??null,
                'requirements'=>$v['requirements'],'next_follow_up'=>$v['next_follow_up']??null,
                'created_by'=>$request->user()->id,'updated_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()
            ]+array_intersect_key($v,CallCenter::META));
            DB::table('crm_inquiries')->where('id',$id)->update(['reference'=>'INQ-'.str_pad((string)$id,6,'0',STR_PAD_LEFT)]);
            $this->log($id,$request,'created',null,['department'=>$v['department'],'contact_id'=>$contactId]);
            if($assignee)$this->log($id,$request,'assigned',null,['assigned_employee_id'=>$assignee,'department'=>$v['department']]);
            return $id;
        });
        return redirect()->route('crm.inquiries.show',$id)->with('success','Inquiry registered and connected to the client lead.');
    }

    public function show(Request $request,int $id)
    {
        $q=$this->scope($request)->where('q.id',$id)
            ->join('contacts as c','c.id','=','q.contact_id')
            ->leftJoin('employees as e','e.id','=','q.assigned_employee_id')
            ->select('q.*','c.name as client_name','c.phone as client_phone','c.email as client_email','e.name as agent_name')->first();
        abort_unless($q,404);
        $history=DB::table('crm_inquiry_activities as a')->leftJoin('users as u','u.id','=','a.user_id')
            ->where('a.inquiry_id',$id)->select('a.*','u.name as by_name')->orderByDesc('a.id')->limit(50)->get();
        $canAssign=$this->isDispatcher($request->user()) && $request->user()->canPermission('call_center.inquiries_assign');
        $canUpdate=$this->canManage($request,$q);
        $agents=$canAssign?$this->employees():['leasing'=>[],'selling'=>[]];
        $unit=$q->interested_unit_id && $request->user()->canResource('units','view')
            ? DB::table('units')->where('id',$q->interested_unit_id)->whereNull('deleted_at')->first(['id','unit_number','property_id']):null;
        $reviews=DB::table('crm_call_reviews')->where('inquiry_id',$id)->get()->keyBy('stage');
        $reviewStages=CallCenter::stagesFor($request->user(),$q);
        $canCommunicate=$this->isDispatcher($request->user()) && $request->user()->canPermission('call_center.communicate');
        $messages=$canCommunicate?DB::table('crm_call_messages')->where('inquiry_id',$id)->orderByDesc('id')->limit(30)->get():collect();
        return view('crm.inquiries.show',compact('q','history','canAssign','canUpdate','agents','unit','reviews','reviewStages','canCommunicate','messages'));
    }

    public function edit(Request $request,int $id)
    {
        abort_unless($this->isDispatcher($request->user()) && $request->user()->canPermission('call_center.inquiries_followup'),403);
        $item=$this->scope($request)->where('q.id',$id)->first();abort_unless($item,404);
        return view('crm.call-center.edit', ['item'=>$item,'sources'=>self::SOURCES]);
    }

    public function update(Request $request,int $id)
    {
        abort_unless($this->isDispatcher($request->user()) && $request->user()->canPermission('call_center.inquiries_followup'),403);
        $v=$request->validate([
            'source'=>['required',Rule::in(self::SOURCES)],
            'priority'=>['required',Rule::in(['normal','high','urgent'])],
            'budget'=>['nullable','numeric','min:0','max:999999999999'],
            'requirements'=>['required','string','max:10000'],
        ]+array_fill_keys(array_keys(CallCenter::META),['nullable','string','max:190']));
        DB::transaction(function()use($request,$id,$v){
            $item=$this->scope($request)->where('q.id',$id)->lockForUpdate()->first();abort_unless($item,404);
            DB::table('crm_inquiries')->where('id',$id)->update($v+['updated_by'=>$request->user()->id,'updated_at'=>now()]);
            if($item->lead_id) DB::table('leads')->where('id',$item->lead_id)->whereNull('deleted_at')->update(['source'=>$v['source'],'budget'=>$v['budget']??null,'notes'=>$v['requirements'],'updated_at'=>now()]);
            $before=[];foreach(array_keys($v) as $key)$before[$key]=$item->$key;
            $this->log($id,$request,'edited',null,['before'=>$before,'after'=>$v]);
        });
        return redirect()->route('crm.inquiries.show',$id)->with('success','Inquiry details updated.');
    }

    public function assign(Request $request,int $id)
    {
        $this->transfer($request,[$id],false);
        return back()->with('success','Inquiry assignment updated.');
    }

    public function transferBatch(Request $request)
    {
        abort_unless($this->isDispatcher($request->user()) && $request->user()->canPermission('call_center.inquiries_assign'),403);
        $v=$request->validate(['ids'=>['required','array','min:1','max:100'],'ids.*'=>['required','integer','min:1','distinct']]);
        $this->transfer($request,array_map('intval',$v['ids']),true);
        return redirect()->route('crm.call-center.index','transfers')->with('success',count($v['ids']).' inquiries transferred.');
    }

    private function transfer(Request $request,array $ids,bool $bulk): void
    {
        abort_unless($this->isDispatcher($request->user()) && $request->user()->canPermission('call_center.inquiries_assign'),403);
        $v=$request->validate([
            'department'=>['required',Rule::in(array_keys(self::DEPARTMENTS))],
            'assigned_employee_id'=>[$bulk?'required':'nullable','integer','min:1'],
            'note'=>[$bulk?'required':'nullable','string','max:2500'],
        ]);
        $assignee=(int)($v['assigned_employee_id']??0);
        $this->validateAssignee($assignee?:null,$v['department']);
        DB::transaction(function()use($request,$ids,$v,$assignee){
            $items=$this->scope($request)->whereIn('q.id',$ids)->orderBy('q.id')->lockForUpdate()->get();
            abort_unless($items->count()===count($ids),404);
            foreach($items as $item){
                if(in_array($item->status,CallCenter::TERMINAL,true)) throw ValidationException::withMessages(['ids'=>'Closed, won or lost inquiries cannot be transferred. Reopen explicitly first.']);
                if($item->department===$v['department'] && (int)$item->assigned_employee_id===$assignee) continue;
                $changes=['department'=>$v['department'],'assigned_employee_id'=>$assignee?:null];
                $data=$changes+['assigned_at'=>$assignee?now():null,'updated_by'=>$request->user()->id,'updated_at'=>now()];
                // Preserve pipeline progress for same-department transfers. Cross-department moves restart dispatch.
                if($item->department!==$v['department'] || !$assignee || !$item->assigned_employee_id) $data['status']=$assignee?'assigned':'new';
                DB::table('crm_inquiries')->where('id',$item->id)->update($data);
                $this->updateLead($item,$changes);
                if(array_key_exists('status',$data) && $item->lead_id) DB::table('leads')->where('id',$item->lead_id)->whereNull('deleted_at')->update(['stage'=>'new','updated_at'=>now()]);
                $this->log($item->id,$request,'reassigned',$v['note']??null,['old_department'=>$item->department,'old_employee_id'=>$item->assigned_employee_id]+$changes);
            }
        });
    }

    public function followUp(Request $request,int $id)
    {
        $v=$request->validate([
            'note'=>['required','string','max:2500'],
            'channel'=>['required',Rule::in(['note','phone','whatsapp','email','meeting'])],
            'status'=>['nullable',Rule::in(self::STATUSES)],
            'next_follow_up'=>['nullable','date'],
        ]);
        if (!empty($v['next_follow_up'])) $v['next_follow_up']=Carbon::parse($v['next_follow_up'])->format('Y-m-d H:i:s');
        DB::transaction(function()use($request,$id,$v){
            // Lock and re-check assignment to avoid a stale employee updating a just-reassigned inquiry.
            $item=$this->scope($request)->where('q.id',$id)->lockForUpdate()->first();
            abort_unless($item && $this->canManage($request,$item),403);
            $update=['updated_by'=>$request->user()->id,'updated_at'=>now()];
            if(array_key_exists('status',$v) && $v['status']!==null) {
                // Unassigned work may be tracked by Call Center, but not marked as a completed deal.
                if(!$item->assigned_employee_id && in_array($v['status'],['won','lost'],true))
                    throw ValidationException::withMessages(['status'=>'Assign a responsible staff member before marking an inquiry won or lost.']);
                $update['status']=$v['status'];
            }
            if($request->exists('next_follow_up'))$update['next_follow_up']=$v['next_follow_up']??null;
            DB::table('crm_inquiries')->where('id',$id)->update($update);
            $this->updateLead($item,$update);
            $this->log($id,$request,'followed_up',$v['note'],['status'=>$update['status']??$item->status,'channel'=>$v['channel'],'next_follow_up'=>$update['next_follow_up']??$item->next_follow_up]);
        });
        return back()->with('success','Follow-up saved in the inquiry timeline.');
    }
}
