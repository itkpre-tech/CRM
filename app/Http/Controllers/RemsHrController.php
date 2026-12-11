<?php
namespace App\Http\Controllers;

use App\Support\HrCatalog;
use App\Support\Crm;
use App\Support\EmployeeReportPicker;
use App\Support\HrRegisterInterval;
use App\Services\EmployeeFiles;
use App\Support\LeaveRequestReview;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RemsHrController extends Controller
{
    public const TYPES = ['short_visit'=>'Short visit','business_visit'=>'Business / official visit','time_correction'=>'Time correction'];
    public const PERIODS = ['am'=>'AM','pm'=>'PM','both'=>'AM and PM'];
    private function guard(Request $r, string $action='view'): void
    {
        abort_unless($r->user()->canResource('employees','view') && $r->user()->canResource('attendance','view') && $r->user()->canResource('attendance',$action),403);
    }
    private function approvalGuard(Request $r): void
    {
        $this->guard($r);
        abort_unless($r->user()->canPermission('hr.cm_approval'),403);
    }
    private function audit(Request $r,string $resource,int $id,string $action,array $details=[]): void
    {
        DB::table('audit_logs')->insert(['user_id'=>$r->user()->id,'resource'=>$resource,'record_id'=>$id,'action'=>$action,'details'=>json_encode($details,JSON_THROW_ON_ERROR),'ip'=>$r->ip(),'created_at'=>now()]);
    }
    private function employeeRule(): object { return Rule::exists('employees','id')->whereNull('deleted_at'); }
    public function storeRegister(Request $r, string $register)
    {
        $this->guard($r, 'create');
        $overtime = $register === 'overtime';
        try {
            $ids = EmployeeReportPicker::selectedIds($r);
            $data = $r->validate([
                'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', $overtime ? 'before_or_equal:today' : 'before_or_equal:2100-12-31'],
                'time_from' => ['required', 'date_format:H:i'],
                'time_to' => ['required', 'date_format:H:i'],
                'location' => [$overtime ? 'required' : 'nullable', 'string', 'max:255'],
                'note' => ['required', 'string', $overtime ? 'max:500' : 'max:2000'],
            ]);
            $start = CarbonImmutable::parse($data['from'].' '.$data['time_from']);
            $end = CarbonImmutable::parse($data['to'].' '.$data['time_to']);
            $fields = ['work_date' => $data['from'], 'end_date' => $data['to'], 'time_from' => $data['time_from'],
                'time_to' => $data['time_to'], 'location' => $data['location'] ?? null];
            $fields += $overtime
                ? ['minutes' => (int) $start->diffInMinutes($end), 'work_done' => $data['note']]
                : ['adjustment_type' => 'short_visit', 'period' => HrRegisterInterval::period($start, $end),
                    'remarks' => $data['note'], 'status' => 'pending'];
            DB::transaction(function () use ($r, $ids, $fields, $overtime) {
                $staff = DB::table('employees')->whereNull('deleted_at')->whereIntegerInRaw('id', $ids)
                    ->orderBy('id')->lockForUpdate()->pluck('id');
                if ($staff->count() !== count($ids)) throw ValidationException::withMessages(['selection' => 'A selected employee is no longer available.']);
                $table = $overtime ? 'hr_overtime' : 'hr_short_visits';
                foreach ($staff as $employeeId) {
                    $values = $fields + ['employee_id' => $employeeId];
                    HrRegisterInterval::checkOverlap($overtime, (object) $values);
                    $id = DB::table($table)->insertGetId($values + ['created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
                    $this->audit($r, $table, $id, $overtime ? 'created' : 'submitted', ['new' => $values]);
                }
            }, 3);
        } catch (ValidationException $error) {
            throw $error->errorBag($register)->redirectTo(route('crm.hr.reports.index', ['picker' => $register]));
        }
        return redirect()->route('crm.hr.reports.register-summary', ['register' => $register, 'from' => $data['from'], 'to' => $data['to']])
            ->with('success', $overtime ? Crm::t('Overtime recorded.', 'تم تسجيل العمل الإضافي.') : Crm::t('Short visit requested.', 'تم تقديم طلب الزيارة القصيرة.'));
    }

    public function registerSummary(Request $r, string $register)
    {
        $this->guard($r);
        $filters = $r->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($r->filled('from'), 'after_or_equal:from')],
            'department' => ['nullable', 'string', 'max:255'], 'employee_id' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', Rule::in(['employee_code', 'name'])], 'direction' => ['nullable', Rule::in(['asc','desc'])],
        ]);
        $month = CarbonImmutable::parse(($filters['month'] ?? now()->format('Y-m')).'-01');
        $from = $r->hasAny(['from','to']) ? ($filters['from'] ?? '') : $month->startOfMonth()->toDateString();
        $to = $r->hasAny(['from','to']) ? ($filters['to'] ?? '') : $month->endOfMonth()->toDateString();
        $sort = $filters['sort'] ?? 'employee_code';
        $direction = $filters['direction'] ?? 'asc';
        $selectedDepartment = $filters['department'] ?? '';
        $staff = DB::table('employees')->whereNull('deleted_at');
        $departmentOptions = HrCatalog::directoryDepartmentOptions($staff);
        $allEmployeeOptions = $staff->orderBy('name')->orderBy('id')->get(['id','name','employee_code','department']);
        $employeeOptions = $selectedDepartment === '' ? $allEmployeeOptions : $allEmployeeOptions->filter(
            fn ($employee) => strcasecmp(HrCatalog::employeeDepartmentKey($employee->department), $selectedDepartment) === 0
        );
        if (isset($filters['employee_id']) && !$employeeOptions->contains('id', $filters['employee_id'])) {
            unset($filters['employee_id']);
        }
        $overtime = $register === 'overtime';
        $query = DB::table(($overtime ? 'hr_overtime' : 'hr_short_visits').' as h')
            ->join('employees', 'employees.id', '=', 'h.employee_id')->whereNull('employees.deleted_at')
            ->select('employees.id', 'employees.name', 'employees.employee_code', 'employees.joining_date', 'employees.department',
                'h.employee_id', 'h.work_date', 'h.end_date', 'h.time_from', 'h.time_to', 'h.location', 'h.remarks')
            ->addSelect($overtime ? ['h.minutes', 'h.work_done'] : ['h.status', 'h.period', 'h.adjusted_time', 'h.adjustment_type', 'h.review_remarks']);
        if ($overtime) $query->whereNull('h.deleted_at');
        if ($to !== '') $query->where('h.work_date', '<=', $to);
        if ($from !== '') {
            // Legacy overnight overtime can finish the day after its recorded work date.
            $lower = $overtime ? CarbonImmutable::parse($from)->subDay()->toDateString() : $from;
            $query->where(fn ($q) => $q->where('h.end_date', '>=', $from)
                ->orWhere(fn ($q) => $q->whereNull('h.end_date')->where('h.work_date', '>=', $lower)));
        }
        if ($selectedDepartment === '__unassigned') $query->where(fn ($q) => $q->whereNull('department')->orWhere('department', ''));
        elseif ($selectedDepartment !== '') $query->where('department', $selectedDepartment);
        if (isset($filters['employee_id'])) $query->where('h.employee_id', $filters['employee_id']);
        $canSeePhotos = $r->user()->canPermission('hr.employee_files_view');
        if ($canSeePhotos) EmployeeFiles::addProfilePhotoId($query);
        HrCatalog::orderEmployeeDepartments($query, maintenanceLast: true);
        $rows = $query->orderBy('employees.'.$sort, $direction)->orderBy('employees.id')->orderBy('h.work_date')->orderBy('h.id')->get();
        foreach ($rows as $person) {
            [$person->start, $person->end] = HrRegisterInterval::bounds($person);
            $person->timed = !empty($person->time_from);
        }
        $first = $from === '' ? null : CarbonImmutable::parse($from);
        $groups = $rows->filter(fn ($row) => !$first || $row->end > $first)
            ->groupBy(fn ($row) => HrCatalog::employeeDepartmentKey($row->department));
        return view('crm.hr.reports.register-summary', compact('register','overtime','filters','from','to','sort','direction',
            'selectedDepartment','departmentOptions','employeeOptions','allEmployeeOptions','canSeePhotos','groups'));
    }
    private function lockEmployee(int $id): void
    {
        abort_unless(DB::table('employees')->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first(),404);
    }
    public function index(Request $r,string $page)
    {
        $this->guard($r);
        abort_unless(in_array($page,['short-visits','overtime','approvals'],true),404);
        $shortApprovals = $page === 'approvals' && ($r->query('kind') ?? 'short') === 'short';
        $f=$r->validate(['department'=>$shortApprovals ? ['nullable','string','max:255'] : ['nullable',Rule::in(array_keys(HrCatalog::departments()))],'employee_id'=>['nullable','integer','min:1'], 'month'=>['nullable','date_format:Y-m'],'state'=>['nullable',Rule::in(['all','pending','approved','rejected'])], 'kind'=>['nullable',Rule::in(['short','leave','loan','payment-plan'])],'edit'=>['nullable','integer','min:1'],'print'=>['nullable','boolean'],'q'=>['nullable','string','max:100']]);
        $month=$f['month']??now()->format('Y-m'); $start=CarbonImmutable::createFromFormat('!Y-m-d',$month.'-01');
        abort_unless($start && $start->year>=2000 && $start->year<=2100,422);
        $from=$start->toDateString(); $to=$start->endOfMonth()->toDateString();
        $staff = DB::table('employees')->whereNull('deleted_at')->select('id','employee_code','name','department','status','joining_date');
        $canSeePhotos = $shortApprovals && $r->user()->canPermission('hr.employee_files_view');
        if ($canSeePhotos) EmployeeFiles::addProfilePhotoId($staff);
        if ($shortApprovals) HrCatalog::orderEmployeeDepartments($staff, maintenanceLast: true);
        else $staff->orderBy('department');
        $employees=$staff->orderBy('name')->get();
        $kind=$page==='approvals'?($f['kind']??'short'):'short'; $state=$f['state']??($page==='approvals'?'pending':'all');
        $table=$page==='overtime'?'hr_overtime':($kind==='leave'?'leave_requests':(in_array($kind,['loan','payment-plan'],true)?'hr_financial_applications':'hr_short_visits'));
        if($kind==='leave')abort_unless($r->user()->canResource('leave_requests','view'),403);
        $financial=$table==='hr_financial_applications';
        if($financial)abort_unless($r->user()->canPermission('hr.financial_applications'),403);
        $loans=$financial && $kind==='payment-plan'?DB::table('account_employee_loans')->where('status','active')->where('balance','>',0)->orderBy('loan_no')->get(['id','employee_id','loan_no','balance']):collect();
        $q=DB::table($table.' as h')->join('employees as e','e.id','=','h.employee_id')->whereNull('e.deleted_at');
        if(in_array($table,['hr_overtime','leave_requests'],true))$q->whereNull('h.deleted_at');
        if($financial)$q->where('h.kind',$kind);
        if($table==='leave_requests')$q->where('h.start_date','<=',$to)->where('h.end_date','>=',$from);
        elseif(in_array($table,['hr_overtime','hr_short_visits'],true)) $q->where('h.work_date','<=',$to)->whereRaw('COALESCE(h.end_date, h.work_date) >= ?',[$from]);
        else $q->whereBetween('h.work_date',[$from,$to]);
        if($shortApprovals && ($f['department'] ?? '') === '__unassigned') $q->where(fn ($query) => $query->whereNull('e.department')->orWhere('e.department',''));
        elseif(!empty($f['department']))$q->where('e.department',$f['department']);
        if ($shortApprovals && filled($f['q'] ?? null)) {
            $term = '%'.addcslashes(trim($f['q']), '%_\\').'%';
            $q->where(fn ($query) => $query->where('e.name','like',$term)->orWhere('e.employee_code','like',$term)->orWhere('h.remarks','like',$term));
        }
        if(!empty($f['employee_id']))$q->where('e.id',$f['employee_id']);
        if($table!=='hr_overtime' && $state!=='all')$q->where('h.status',$kind==='leave'&&$state==='pending'?'requested':$state);
        $totalMinutes=$table==='hr_overtime'?(int)(clone $q)->sum('h.minutes'):null;
        $rows=$q->orderBy('e.department')->orderBy('e.name')->orderByDesc('h.id')->paginate($r->boolean('print')?5000:50,['h.*','e.name','e.employee_code','e.department'])->withQueryString();
        if ($shortApprovals) {
            $profiles = $employees->keyBy('id');
            $departments = $employees->pluck('department')->map(HrCatalog::employeeDepartmentKey(...))->unique();
            return view('crm.hr.reports.short-visit-approvals', compact('rows','employees','profiles','departments','f','month','state','canSeePhotos'));
        }
        $edit=null;
        if(!empty($f['edit']) && $page!=='approvals'){
            $this->guard($r,'edit');
            $edit=DB::table($table)->where('id',$f['edit'])->when($table==='hr_overtime',fn($q)=>$q->whereNull('deleted_at'))->first();
            abort_unless($edit,404);
            if($page==='short-visits' && $edit->status!=='pending')abort_unless($r->user()->canPermission('hr.cm_approval'),403);
        }
        return view('crm.hr.rems-workflow',compact('page','f','month','employees','rows','edit','kind','state','loans','totalMinutes')+['departments'=>HrCatalog::departments(),'types'=>self::TYPES,'periods'=>self::PERIODS]);
    }
    public function saveVisit(Request $r,?int $id=null)
    {
        $this->guard($r,$id?'edit':'create');
        $d=$r->validate(['employee_id'=>['required','integer',$this->employeeRule()],'work_date'=>['required','date_format:Y-m-d','after_or_equal:2000-01-01','before_or_equal:2100-12-31'],'adjustment_type'=>['required',Rule::in(array_keys(self::TYPES))],'period'=>['required',Rule::in(array_keys(self::PERIODS))],'adjusted_time'=>['nullable','required_if:adjustment_type,time_correction','date_format:H:i'],'remarks'=>['required','string','max:2000']]);
        if($d['adjustment_type']!=='time_correction')$d['adjusted_time']=null;
        if($d['adjustment_type']==='time_correction' && $d['period']==='both')throw ValidationException::withMessages(['period'=>'Select AM or PM for a time correction.']);
        DB::transaction(function()use($r,$d,$id){
            $this->lockEmployee((int)$d['employee_id']);
            $old=$id?DB::table('hr_short_visits')->where('id',$id)->lockForUpdate()->first():null;
            if($id){abort_unless($old,404); abort_unless((int)$old->employee_id===(int)$d['employee_id'],422,'Employee cannot be changed.'); abort_unless($old->status==='pending' || $r->user()->canPermission('hr.cm_approval'),403);}
            if ($old && !empty($old->time_from)) {
                $range = $r->validate(['end_date'=>['required','date_format:Y-m-d','after_or_equal:work_date','before_or_equal:2100-12-31'],
                    'time_from'=>['required','date_format:H:i'], 'time_to'=>['required','date_format:H:i'], 'location'=>['nullable','string','max:255']]);
                $d += $range;
                [$start,$end] = HrRegisterInterval::bounds((object)$d);
                $d['period'] = HrRegisterInterval::period($start,$end);
                $d['adjustment_type'] = 'short_visit';
                $d['adjusted_time'] = null;
            }
            HrRegisterInterval::checkOverlap(false, (object)$d, $id);
            $values=$d+['status'=>'pending','reviewed_by'=>null,'reviewed_at'=>null,'review_remarks'=>null,'updated_at'=>now()];
            if($id)DB::table('hr_short_visits')->where('id',$id)->update($values);
            else $id=DB::table('hr_short_visits')->insertGetId($values+['created_by'=>$r->user()->id,'created_at'=>now()]);
            $this->audit($r,'hr_short_visits',$id,$old?'updated':'submitted',['previous_status'=>$old?->status,'previous'=>$old?(array)$old:null,'new'=>$d]);
        });
        return redirect()->route('crm.hr.workflow',['page'=>'short-visits','month'=>substr($d['work_date'],0,7),'employee_id'=>$d['employee_id']])->with('success','Short visit saved for CM approval.');
    }
    public function saveOvertime(Request $r,?int $id=null)
    {
        $this->guard($r,$id?'edit':'create');
        $d=$r->validate(['employee_id'=>['required','integer',$this->employeeRule()],'work_date'=>['required','date_format:Y-m-d','after_or_equal:2000-01-01','before_or_equal:today'],'end_date'=>['nullable','date_format:Y-m-d','after_or_equal:work_date','before_or_equal:tomorrow'],'time_from'=>['required','date_format:H:i'],'time_to'=>['required','date_format:H:i'],'location'=>['required','string','max:255'],'work_done'=>['required','string','max:500'],'remarks'=>['nullable','string','max:2000']]);
        $start=CarbonImmutable::parse($d['work_date'].' '.$d['time_from']); $end=CarbonImmutable::parse(($d['end_date']??$d['work_date']).' '.$d['time_to']);
        if(empty($d['end_date']) && $end->lessThan($start))$end=$end->addDay();
        $d['end_date']=$end->toDateString();
        $d['minutes']=(int)$start->diffInMinutes($end);
        DB::transaction(function()use($r,$id,$d){
            $this->lockEmployee((int)$d['employee_id']);
            $old=$id?DB::table('hr_overtime')->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first():null;
            if($id){abort_unless($old,404);abort_unless((int)$old->employee_id===(int)$d['employee_id'],422,'Employee cannot be changed.');}
            HrRegisterInterval::checkOverlap(true, (object)$d, $id);
            if($id)DB::table('hr_overtime')->where('id',$id)->update($d+['updated_at'=>now()]);
            else $id=DB::table('hr_overtime')->insertGetId($d+['created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,'hr_overtime',$id,$old?'updated':'created',['previous'=>$old?(array)$old:null,'new'=>$d]);
        });
        return redirect()->route('crm.hr.workflow',['page'=>'overtime','month'=>substr($d['work_date'],0,7),'employee_id'=>$d['employee_id']])->with('success','Overtime saved.');
    }
    public function deleteOvertime(Request $r,int $id)
    {
        $this->guard($r,'delete');
        DB::transaction(function()use($r,$id){$row=DB::table('hr_overtime')->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first();abort_unless($row,404);DB::table('hr_overtime')->where('id',$id)->update(['deleted_at'=>now(),'updated_at'=>now()]);$this->audit($r,'hr_overtime',$id,'archived');});
        return back()->with('success','Overtime archived.');
    }
    public function saveFinancialApplication(Request $r,string $kind)
    {
        $this->guard($r,'create');
        abort_unless($r->user()->canPermission('hr.financial_applications') && in_array($kind,['loan','payment-plan'],true),403);
        $d=$r->validate(['employee_id'=>['required','integer',$this->employeeRule()],'work_date'=>['required','date_format:Y-m-d','after_or_equal:2000-01-01','before_or_equal:today'],'amount'=>['required','numeric','decimal:0,2','min:0.01','max:9999999999999.99'],'remarks'=>['required','string','max:2000'],'loan_id'=>['nullable','integer','min:1'],'proposed_payment_date'=>['nullable','date_format:Y-m-d','after_or_equal:work_date']]);
        if($kind==='payment-plan' && (empty($d['loan_id']) || empty($d['proposed_payment_date'])))throw ValidationException::withMessages(['loan_id'=>'An existing loan and proposed payment date are required.']);
        DB::transaction(function()use($r,$kind,$d){
            $this->lockEmployee((int)$d['employee_id']);
            if($kind==='payment-plan'){
                $loan=DB::table('account_employee_loans')->where('id',$d['loan_id'])->where('employee_id',$d['employee_id'])->where('status','active')->lockForUpdate()->first();
                if(!$loan || (float)$d['amount']>(float)$loan->balance)throw ValidationException::withMessages(['amount'=>'Select an active loan for this employee and an amount not exceeding its outstanding balance.']);
            }
            $id=DB::table('hr_financial_applications')->insertGetId(['employee_id'=>$d['employee_id'],'kind'=>$kind,'work_date'=>$d['work_date'],'amount'=>$d['amount'],'remarks'=>$d['remarks'],'loan_id'=>$kind==='payment-plan'?$d['loan_id']:null,'proposed_payment_date'=>$d['proposed_payment_date']??null,'status'=>'pending','created_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($r,'hr_financial_applications',$id,'submitted',['kind'=>$kind]);
        });
        return redirect()->route('crm.hr.workflow',['page'=>'approvals','kind'=>$kind,'employee_id'=>$d['employee_id'],'month'=>substr($d['work_date'],0,7)])->with('success','Financial application submitted for HR approval.');
    }
    public function review(Request $r,string $kind,int $id)
    {
        $this->approvalGuard($r);
        abort_unless(in_array($kind,['short','leave','loan','payment-plan'],true),404);
        if ($kind === 'leave') {
            LeaveRequestReview::save($r, $id, legacy: true);
            return back()->with('success','Decision saved.');
        }
        $d=$r->validate(['decision'=>['required',Rule::in(['approved','rejected','reopen'])],'review_remarks'=>['required','string','max:2000']]);
        $financial=in_array($kind,['loan','payment-plan'],true);
        if($financial)abort_unless($r->user()->canPermission('hr.financial_applications'),403);
        $table=$kind==='short'?'hr_short_visits':'hr_financial_applications';
        DB::transaction(function()use($r,$id,$kind,$table,$d){
            $candidate=DB::table($table)->where('id',$id)->first();abort_unless($candidate,404);$this->lockEmployee((int)$candidate->employee_id);
            $row=DB::table($table)->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);
            if(in_array($kind,['loan','payment-plan'],true))abort_unless($row->kind===$kind,404);
            $reopen=$d['decision']==='reopen';abort_unless($reopen?in_array($row->status,['approved','rejected'],true):$row->status==='pending',409,'Request status has changed. Refresh and try again.');
            if($kind==='short'&&$reopen) HrRegisterInterval::checkOverlap(false, $row, $id);
            $next=$reopen?'pending':$d['decision'];$values=['status'=>$next,'updated_at'=>now()];
            $values+=['reviewed_by'=>$reopen?null:$r->user()->id,'reviewed_at'=>$reopen?null:now(),'review_remarks'=>$reopen?null:$d['review_remarks']];
            DB::table($table)->where('id',$id)->update($values);$this->audit($r,$table,$id,'reviewed',['from'=>$row->status,'to'=>$next,'remarks'=>$d['review_remarks']]);
        });
        return back()->with('success','Decision saved.');
    }
}
