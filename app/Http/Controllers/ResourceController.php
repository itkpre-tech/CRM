<?php
namespace App\Http\Controllers;
use App\Services\CrmLedger;
use App\Services\CrmSync;
use App\Services\ResourceFilters;
use App\Services\OperationsFocus;
use App\Models\User;
use App\Support\HrCatalog;
use App\Support\EmployeeProfileRecords;
use App\Support\EmployeeReportPicker;
use App\Support\EmployeeSalary;
use App\Support\LeaveReport;
use App\Services\EmployeeFiles;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
class ResourceController extends Controller {
 private function spec(string $resource):array { $spec=config('crm.resources.'.$resource);abort_unless($spec && empty($spec['special']),404);return $spec; }
 private function writable(Request $request,array $spec):void {abort_unless($request->user()->canModule($spec['module'],true),403);}
 private function record(string $resource,int $id):object {return DB::table($resource)->whereNull('deleted_at')->where('id',$id)->first()??abort(404);}
 private function recordForSync(string $resource,int $id):object { return DB::table($resource)->where('id',$id)->first(); }
 private function audit(Request $request,string $resource,int $id,string $action,array $details=[]):void {
   DB::table('audit_logs')->insert(['user_id'=>$request->user()->id,'resource'=>$resource,'record_id'=>$id,'action'=>$action,'details'=>json_encode($details,JSON_UNESCAPED_UNICODE),'ip'=>$request->ip(),'created_at'=>now()]);
 }
 private function rules(string $resource,array $spec,?object $record=null):array {
  $rules=[];
  foreach($spec['fields'] as $f){ if(!empty($f['readonly']))continue;
   $type=$f['type'];$r=[$f['required']??false?'required':'nullable'];
   if($type==='email')$r[]='email:rfc';
   elseif($type==='money'||$type==='number'){$r[]='numeric';$r[]='min:0';}
   elseif($type==='integer'){$r[]='integer';$r[]='min:0';}
   elseif($type==='date')$r[]='date_format:Y-m-d';
   elseif($type==='datetime')$r[]='date';
   elseif($type==='time')$r[]='date_format:H:i';
   elseif($type==='relation')$r[]=$f['ref']==='users'?Rule::exists('users','id')->where('active',true):Rule::exists($f['ref'],'id')->whereNull('deleted_at');
   elseif($type==='select'){
    $options=$f['options'];
    if($resource==='employees' && in_array($f['name'],['department','contract_type'],true) && filled($record->{$f['name']}??null))$options[]=$record->{$f['name']};
    $r[]=Rule::in($options);
   }
   else {$r[]='string';$r[]='max:'.($type==='textarea'?'10000':'500');}
   if($resource==='employees' && in_array($f['name'],['first_name','middle_name','last_name','company_branch','gender','blood_group','civil_status','country_of_origin'],true))$r[]='max:150';
   if($resource==='employees' && $f['name']==='height_cm')$r[]='max:300';
   if($resource==='employees' && $f['name']==='work_hours')$r[]='max:24';
   $rules[$f['name']]=$r;
  }
  return $rules;
 }
 private function references(array $spec):array {
  $refs=[];foreach($spec['fields'] as $f){if($f['type']!=='relation')continue;
   $key=$f['ref'];if($key!=='users' && auth()->user()->access_role_id !== null && !auth()->user()->canResource($key,'view')){$refs[$f['name']]=[];continue;}
   $display=$key==='users'?'name':config('crm.resources.'.$key.'.display','name');
   $q=DB::table($key);if($key!=='users')$q->whereNull('deleted_at');else $q->where('active',true);
   $refs[$f['name']]=$q->orderByDesc('id')->limit(500)->get(['id',$display])->map(fn($r)=>['id'=>$r->id,'label'=>(string)($r->$display??('#'.$r->id))])->toArray();
  }return $refs;
 }
 private function valueLabels(array $spec,$items):array {
  $labels=[];foreach($spec['fields'] as $f){if($f['type']!=='relation')continue;
   $ref=$f['ref'];$display=$ref==='users'?'name':config('crm.resources.'.$ref.'.display','name');
   $ids=collect($items)->pluck($f['name'])->filter()->unique()->values()->all();if(!$ids)continue;
   $labels[$f['name']]=DB::table($ref)->whereIn('id',$ids)->pluck($display,'id')->all();
  }return $labels;
 }
 public function index(Request $request,string $resource){
  if($resource==='complaints')return redirect()->route('crm.complaints.index',['page'=>'complaints']+$request->only(['q','status']));
  if($resource==='assets')return redirect()->route('crm.assets.index','management');
  $spec=$this->spec($resource);
  if ($resource === 'employees') return $this->employeeIndex($request);
  $q=DB::table($resource)->whereNull('deleted_at');
  $filters=$this->listFilters($q,$request,$spec,$resource);
  $filters['focus']=OperationsFocus::apply($q,$resource,$request->query('focus'));
  $search=$filters['search'];
  $items=$q->paginate(20)->withQueryString();
  if ($resource === 'leave_requests') {
   $canCreate = $request->user()->canResource($resource, 'create') && $request->user()->canResource('employees', 'view');
   $employeeGroups = $canCreate ? EmployeeReportPicker::groups($request->user(), includeAllEmployees: true) : collect();
   $profiles = LeaveReport::employeeProfiles($items->items(), $request->user());
   $options = DB::table('employees')->whereIn('id', DB::table('leave_requests')->whereNull('deleted_at')->select('employee_id'));
   if ($request->user()->canResource('employees', 'view')) $options->orWhereNull('deleted_at');
   HrCatalog::orderEmployeeDepartments($options, maintenanceLast: true);
   $employeeOptions = $options->orderBy('name')->orderBy('id')->get(['id', 'name', 'employee_code', 'department']);
   $departmentOptions = $employeeOptions->pluck('department')->map(HrCatalog::employeeDepartmentKey(...))->uniqueStrict();
   $groups = $items->getCollection()->groupBy(fn ($row) => HrCatalog::employeeDepartmentKey($row->department));
   $listQuery = $this->leaveRequestListQuery($request);
   return view('crm.hr.reports.leave-requests', compact('resource', 'spec', 'items', 'search', 'profiles', 'filters', 'canCreate', 'employeeGroups', 'listQuery', 'employeeOptions', 'departmentOptions', 'groups'));
  }
  $labels=$this->valueLabels($spec,$items->items());
  return view('crm.resource.index',compact('resource','spec','items','search','labels','filters'));
 }
 private function leaveRequestListQuery(Request $request): array
 {
  $keys = ['q', 'state', 'status', 'from', 'to', 'sort', 'direction', 'department', 'employee_id', 'link_field', 'link_id', 'page'];
  return array_filter(array_intersect_key($request->query(), array_flip($keys)), 'is_string');
 }
 private function listFilters(Builder $query, Request $request, array $spec, string $resource): array
 {
  if ($resource !== 'leave_requests') return ResourceFilters::apply($query, $request, $spec);

  $input = $request->validate([
   'department' => ['nullable', 'string', 'max:255'],
   'employee_id' => ['nullable', 'integer', 'min:1'],
   'direction' => ['nullable', Rule::in(['asc', 'desc'])],
  ]);
  // Project just the directory fields so generic leave filters still target the request's ID and status.
  $staff = DB::table('employees')->select('id as staff_key', 'name', 'employee_code', 'department');
  $query->leftJoinSub($staff, 'staff', 'staff.staff_key', '=', 'leave_requests.employee_id')
   ->select('leave_requests.*', 'staff.department');
  $department = $input['department'] ?? '';
  if ($department === '__unassigned') {
   $query->where(fn ($q) => $q->whereNull('department')->orWhere('department', ''));
  } elseif ($department !== '') {
   $query->where('department', $department);
  }
  if (isset($input['employee_id'])) $query->where('employee_id', $input['employee_id']);
  HrCatalog::orderEmployeeDepartments($query, maintenanceLast: true);
  $sort = $request->query('sort');
  $direction = $input['direction'] ?? 'asc';
  $employeeSort = in_array($sort, ['employee_code', 'name'], true);
  if ($employeeSort) $query->orderBy('staff.'.$sort, $direction);
  $filters = ResourceFilters::apply($query, $request, $spec);
  if ($employeeSort) $filters['sort'] = $sort;
  return $filters + compact('department', 'direction') + ['employee_id' => $input['employee_id'] ?? null];
 }
 // Both directory pages share their filters and ordering with CSV export.
 private function employeeDirectoryFilters(Request $request):array {
  $raw=$request->query('q','');$search=is_string($raw)?mb_substr(trim($raw),0,100):'';
  $raw=$request->query('department','');$department=is_string($raw)?mb_substr($raw,0,255):'';
  $sort=$request->query('sort','employee_code');$direction=$request->query('direction','asc');
  if(!is_string($sort)||!in_array($sort,['employee_code','name','department','job_title','status'],true))$sort='employee_code';
  if(!is_string($direction)||!in_array($direction,['asc','desc'],true))$direction='asc';
  return [$department,$search,$sort,$direction];
 }
 private function redirectToEmployeeDirectory(Request $request,bool $inactive) {
  [$department,$search,$sort,$direction]=$this->employeeDirectoryFilters($request);
  $filters=['q'=>$search,'department'=>$department,'sort'=>$sort,'direction'=>$direction];
  return $inactive
   ? redirect()->route('crm.resource.employees.inactive',$filters)
   : redirect()->route('crm.resource.index',['resource'=>'employees']+$filters);
 }
 private function employeeDirectoryQuery(bool $inactive,string $department,string $search,string $sort,string $direction) {
  $query=HrCatalog::employeeDirectoryScope($inactive);
  if($department==='__unassigned')$query->where(fn($q)=>$q->whereNull('department')->orWhere('department',''));
  elseif($department!=='')$query->where('department',$department);
  if($search!=='')$query->where(function($q)use($search){foreach(['name','employee_code','job_title','email','phone'] as $col)$q->orWhere($col,'like','%'.$search.'%');});
  HrCatalog::orderEmployeeDepartments($query,$sort==='department'?$direction:'asc');
  if($sort!=='department')$query->orderBy($sort,$direction);
  if($sort!=='employee_code')$query->orderBy('employee_code');
  return $query->orderBy('id');
 }
 private function employeeIndex(Request $request) {
  $inactive=$request->routeIs('crm.resource.employees.inactive');
  [$department,$search,$sort,$direction]=$this->employeeDirectoryFilters($request);
  $departments=HrCatalog::directoryDepartmentOptions(HrCatalog::employeeDirectoryScope($inactive));
  $query=$this->employeeDirectoryQuery($inactive,$department,$search,$sort,$direction)->select(['id','employee_code','name','department','job_title','joining_date','phone','email','status']);
  if($request->user()->canPermission('hr.employee_files_view')){
   EmployeeFiles::addProfilePhotoId($query);
  }
  $items=$query->get();
  return view('crm.hr.employees.index',compact('items','department','search','departments','sort','direction','inactive'));
 }
 private function employeeCodeSuggestion():string {
  // Include archived codes: the database unique constraint also covers archived rows.
  $highest=1000;
  foreach(DB::table('employees')->pluck('employee_code') as $code){
    $value=(string)$code;
    if(ctype_digit($value) && strlen($value)<=9)$highest=max($highest,(int)$value);
  }
  return (string)($highest+1);
 }
 private function employeeLoginDetails(Request $request):?array {
  if(!$request->boolean('create_login'))return null;
  abort_unless(in_array($request->user()->role,['owner','admin'],true),403);
  $request->merge(['login_username'=>strtolower(trim((string)$request->input('login_username',''))),
                    'login_email'=>strtolower(trim((string)$request->input('login_email','')))]);
  return $request->validate([
    'login_username'=>['required','string','max:60','regex:/^[a-z0-9._-]+$/',Rule::unique('users','username')],
    'login_email'=>['nullable','email','max:190',Rule::unique('users','email')],
    'password'=>['required','string','confirmed'], // Retain the existing password policy; require confirmation.
    'login_role_id'=>['nullable','integer',Rule::exists('crm_access_roles','id')->where('active',true)]
  ]);
 }
 public function create(Request $request,string $resource){
  if($resource==='complaints')return redirect()->route('crm.complaints.index','complaints');
  if($resource==='assets')return redirect()->route('crm.assets.index','management');
  $spec=$this->spec($resource);$this->writable($request,$spec);$record=null;$refs=$this->references($spec);$prefill=[];
  $field=(string)$request->query('prefill_field','');$sourceId=$request->query('prefill_id');
  // Whitelist actual relation fields and verify their target record before pre-selecting it.
  if($field!=='' && is_scalar($sourceId) && ctype_digit((string)$sourceId)){
   foreach($spec['fields'] as $f){
    if($f['name']!==$field || $f['type']!=='relation')continue;
    $ref=$f['ref'];$def=config('crm.resources.'.$ref);
    if(!$def || empty($def['module']) || !$request->user()->canResource($ref,'view'))break;
    if(DB::table($ref)->whereNull('deleted_at')->where('id',(int)$sourceId)->exists()){
     $prefill[$field]=(int)$sourceId;
     if(!collect($refs[$field]??[])->contains(fn($entry)=>(int)$entry['id']===(int)$sourceId)){
      $display=config('crm.resources.'.$ref.'.display','name');
      $row=DB::table($ref)->where('id',(int)$sourceId)->first(['id',$display]);
      if($row)$refs[$field][]=['id'=>$row->id,'label'=>(string)$row->{$display}];
     }
    }
    break;
   }
  }
  $suggestedEmployeeCode=$resource==='employees'?$this->employeeCodeSuggestion():null;
  $employeeAccessRoles=$resource==='employees' && in_array($request->user()->role,['owner','admin'],true)?DB::table('crm_access_roles')->where('active',true)->orderBy('name')->get():collect();
  $employeeBranches=collect();
  if ($resource === 'employees') {
   $spec['fields'] = HrCatalog::employeeIntakeFields($spec['fields']);
   $employeeBranches=DB::table('employees')->whereNull('deleted_at')->whereNotNull('company_branch')
    ->distinct()->orderBy('company_branch')->pluck('company_branch')->filter(fn ($branch) => trim($branch) !== '');
  }
  return view('crm.resource.form',compact('resource','spec','record','refs','prefill','suggestedEmployeeCode','employeeAccessRoles','employeeBranches'));
 }
 public function store(Request $request,string $resource){
  abort_if($resource==='complaints',409,'Use the Complaints workspace.');
  abort_if($resource==='assets',409,'Use the Assets Management workspace to modify asset records safely.');
  $spec=$this->spec($resource);$this->writable($request,$spec);
  $leaveDialogReturn = $resource === 'leave_requests' && $request->query('dialog') === '1'
   ? route('crm.resource.index', ['resource' => $resource] + $this->leaveRequestListQuery($request))
   : null;
  if ($leaveDialogReturn !== null && $request->has('selection')) {
   return $this->storeLeaveRequests($request, $spec, $leaveDialogReturn);
  }
  $login=null;
  $photo=null;
  $storedPhoto=null;
  $employeeIntake=$resource==='employees' && !$request->filled('name');
  if($resource==='employees') {
   $this->normalizeEmployeeJobTitle($request);
   $request->merge(['employee_code'=>trim((string)$request->input('employee_code'))?:$this->employeeCodeSuggestion()]);
   if ($employeeIntake) {
    $spec['fields'] = HrCatalog::employeeIntakeFields($spec['fields']);
    if ($request->input('company_branch') === '__custom__') {
     $branch=$request->validate(['custom_company_branch'=>['required','string','max:150']]);
     $request->merge(['company_branch'=>$branch['custom_company_branch']]);
    }
    if ($request->anyFilled(['height_feet','height_inches'])) {
     $height=$request->validate([
      'height_feet'=>['required','integer','between:0,9'],
      'height_inches'=>['required','integer','between:0,11'],
     ]);
     $inches=(int)$height['height_feet']*12+(int)$height['height_inches'];
     if (!$inches) {
      throw ValidationException::withMessages(['height_feet'=>'Choose a height greater than zero.']);
     }
     $request->merge(['height_cm'=>(int)round($inches*2.54)]);
    }
    if ($request->anyFilled(['login_role_id','login_username','password','password_confirmation'])) {
     $request->merge(['create_login'=>true]);
    }
   }
   $login=$this->employeeLoginDetails($request);
   if ($request->hasFile('employee_photo') || $request->has('employee_photo')) {
    abort_unless($request->user()->canResource('employees','view') && $request->user()->canPermission('hr.employee_files_view') && $request->user()->canPermission('hr.employee_files_upload'),403);
    $photo=$request->validate(['employee_photo'=>['required','file','max:10240','mimetypes:image/jpeg,image/png,image/webp']])['employee_photo'];
   }
  }
  try {
   $data=Validator::make($request->all(),$this->rules($resource,$spec))->validate();
   $data=array_map(fn($v)=>$v===''?null:$v,$data);
   if ($employeeIntake) {
    $parts=[$data['first_name'],$data['middle_name']??null,$data['last_name']];
    $data['name']=implode(' ',array_filter($parts,fn($part)=>$part!==null));
    $data['status']='active';
    $data['attendance_shift']='morning';
    $data['annual_leave_days']=30;
   }
   foreach($spec['fields'] as $field){if($field['type']==='select' && empty($data[$field['name']]) && !empty($field['options']))$data[$field['name']]=$field['options'][0];}
   if($resource==='leave_requests' && ($data['status']??'requested')!=='requested')throw ValidationException::withMessages(['status'=>'Create the application as requested, then use HR Approvals.']);
   if($resource==='invoices'||$resource==='installments'){ $data['paid_amount']=0;$data['status']='unpaid'; }
   if($resource==='attendance')$data['source']='hr_manual';
   if($resource==='employees')$data=$this->employeeSalary($data);
   if($resource==='payroll')$data['net_pay']=round((float)($data['basic_salary']??0)+(float)($data['allowances']??0)-(float)($data['deductions']??0),2);
   if($resource==='journal_entries'){$data['status']='posted';if(($data['debit_account_id']??null)===($data['credit_account_id']??null))throw ValidationException::withMessages(['credit_account_id'=>'Debit and credit accounts must differ.']);}
   $this->checkData($resource,$data);
  } catch (ValidationException $exception) {
   if ($leaveDialogReturn !== null) $exception->errorBag('leaveRequest')->redirectTo($leaveDialogReturn);
   throw $exception;
  }
  try {
  $newId=DB::transaction(function()use($request,$resource,&$data,$login,$photo,&$storedPhoto){
    if($resource==='payments')CrmLedger::validatePayment($data);
    if($resource==='work_orders' && !empty($data['complaint_id'])){DB::table('complaints')->where('id',$data['complaint_id'])->lockForUpdate()->first();$this->checkData($resource,$data);}
    $data['created_by']=$request->user()->id;$data['created_at']=now();$data['updated_at']=now();
    $id=DB::table($resource)->insertGetId($data);CrmLedger::onCreate($resource,(int)$id,$data,$request->user()->id);
    CrmSync::onChange($resource,$data);
    if($resource==='employees' && array_intersect_key($data,array_flip(EmployeeSalary::INPUTS)))EmployeeSalary::syncFromEmployee((int)$id);
    if($resource==='employees' && $login!==null){
      $email=trim((string)($login['login_email']??''));
      if($email==='')$email=($login['login_username'].'@staff.kingspalace.invalid');
      if(User::query()->where('email',$email)->exists())throw ValidationException::withMessages(['login_email'=>'This login email is already used.']);
      $user=User::create(['name'=>$data['name'],'username'=>$login['login_username'],'email'=>$email,
         'password'=>$login['password'],'employee_id'=>$id,'role'=>'staff','access_role_id'=>$login['login_role_id']??null,
         'modules'=>[], 'permission_overrides'=>[], 'active'=>($data['status']??'active')!=='inactive']);
      $this->audit($request,'users',(int)$user->id,'created_with_employee',['employee_id'=>$id,'role'=>'staff','access_role_id'=>$login['login_role_id']??null]);
    }
    $this->audit($request,$resource,(int)$id,'created',['fields'=>array_keys($data)]);
    if ($photo) {
     $storedPhoto=EmployeeFiles::store($request,(int)$id,'photo',$photo,'employee_photo');
    }
    return $id;
  });
  } catch(\Throwable $e) {
     if($storedPhoto)Storage::disk('local')->delete($storedPhoto);
     if($e instanceof QueryException && $resource==='employees' && in_array((string)$e->getCode(),['23000','23505'],true))
       throw ValidationException::withMessages(['employee_code'=>'Employee ID or login already exists. Choose another ID / username.']);
     throw $e;
  }
  if ($leaveDialogReturn !== null) return redirect($leaveDialogReturn)->with('success', \App\Support\Crm::t('Leave request saved.', 'تم حفظ طلب الإجازة.'));
  return $resource==='employees'
   ? redirect()->route('crm.resource.show',['resource'=>'employees','id'=>$newId])->with('success','Employee created successfully.')
   : redirect()->route('crm.resource.index',$resource)->with('success','Record created successfully.');
 }
 private function storeLeaveRequests(Request $request, array $spec, string $returnUrl)
 {
  abort_unless($request->user()->canResource('employees', 'view'), 403);
  $t = \App\Support\Crm::t(...);
  $rules = $this->rules('leave_requests', $spec);
  unset($rules['employee_id']);
  $rules['status'][] = Rule::in(['requested']);

  try {
   $employeeIds = EmployeeReportPicker::selectedIds($request);
   $data = $request->validate($rules);
   $data['leave_type'] = ($data['leave_type'] ?? null) ?: array_column($spec['fields'], null, 'name')['leave_type']['options'][0];
   $data['status'] = 'requested';
   $this->checkData('leave_requests', $data);

   DB::transaction(function () use ($request, $employeeIds, $data, $t) {
    $availableIds = DB::table('employees')->whereNull('deleted_at')->whereIntegerInRaw('id', $employeeIds)
     ->orderBy('id')->lockForUpdate()->pluck('id');
    if ($availableIds->count() !== count($employeeIds)) {
     throw ValidationException::withMessages([
      'selection' => $t('Some selected employees are no longer available. Review the selection and try again.', 'بعض الموظفين المحددين لم يعودوا متاحين. راجع التحديد وحاول مرة أخرى.'),
     ]);
    }

    $createdAt = now();
    $fields = array_keys(['employee_id' => null] + $data);
    foreach ($availableIds as $employeeId) {
     $id = DB::table('leave_requests')->insertGetId($data + [
      'employee_id' => $employeeId,
      'created_by' => $request->user()->id,
      'created_at' => $createdAt,
      'updated_at' => $createdAt,
     ]);
     $this->audit($request, 'leave_requests', (int) $id, 'created', ['fields' => $fields]);
    }
   });
  } catch (ValidationException $exception) {
   throw $exception->errorBag('leaveRequest')->redirectTo($returnUrl);
  }

  $count = count($employeeIds);
  $message = $count === 1
   ? $t('Leave request saved.', 'تم حفظ طلب الإجازة.')
   : sprintf($t('Leave requests saved for %d employees.', 'تم حفظ طلبات الإجازة للموظفين المحددين (%d).'), $count);

  return redirect($returnUrl)->with('success', $message);
 }
 private function normalizeEmployeeJobTitle(Request $request):void {
  if($request->input('job_title')==='__custom__') {
   $custom=$request->validate(['custom_job_title'=>['required','string','max:200']]);
   $request->merge(['job_title'=>trim($custom['custom_job_title'])]);
  }
 }
 private function disableEmployeeLogin(int $id):void {
  DB::table('users')->where('employee_id',$id)->whereIn('role',['staff','manager','viewer'])
   ->update(['active'=>false,'updated_at'=>now()]);
 }
 private function employeeSalary(array $data):array {
  $this->validateEmployeeContractDates($data);
  return EmployeeSalary::calculated($data);
 }
 private function validateEmployeeContractDates(array $data):void {
  if(!empty($data['contract_start'])&&!empty($data['contract_end'])&&$data['contract_end']<$data['contract_start'])
   throw ValidationException::withMessages(['contract_end'=>'Contract end must be on or after its start date.']);
 }
 private function checkData(string $resource,array $data):void {
  $unique=match($resource){'properties'=>'reference','employees'=>'employee_code','accounts'=>'code','leases'=>'contract_no','sales'=>'contract_no','offers'=>'reference','invoices'=>'invoice_no','installments'=>'reference','payments'=>'receipt_no','expenses'=>'reference','journal_entries'=>'entry_no','assets'=>'asset_code','complaints'=>'ticket_no','work_orders'=>'work_no','medco_projects'=>'project_code',default=>null};
  if($unique && !empty($data[$unique])){
   $recordId=(int)($data['_editing_id']??0);
   $query=DB::table($resource);
   if($resource!=='employees')$query->whereNull('deleted_at');
   $query->where($unique,$data[$unique]);if($recordId)$query->where('id','!=',$recordId);
   if($query->exists())throw ValidationException::withMessages([$unique=>'This reference must be unique.']);
  }
  if(in_array($resource,['invoices','installments'],true) && !empty($data['total_amount']) && (float)$data['total_amount']<=0)throw ValidationException::withMessages(['total_amount'=>'Invoice total must be positive.']);
  if(in_array($resource,['payments','journal_entries'],true) && (float)($data['amount']??0)<=0)throw ValidationException::withMessages(['amount'=>'Amount must be positive.']);
  if($resource==='installments' && ((bool)($data['lease_id']??null)===(bool)($data['sale_id']??null) || !preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D',(string)($data['amount']??'')) || (float)($data['amount']??0)<=0))throw ValidationException::withMessages(['lease_id'=>'Select exactly one lease or sale contract and a positive installment amount (max 2 decimals).']);
  if($resource==='work_orders' && !empty($data['complaint_id'])){
   $ticket=DB::table('complaints')->whereNull('deleted_at')->where('id',$data['complaint_id'])->first();
   if(!$ticket || $ticket->status==='closed')throw ValidationException::withMessages(['complaint_id'=>'Use an open complaint before creating or changing a work order.']);
   if($ticket->unit_id && (int)$ticket->unit_id!==(int)($data['unit_id']??0))throw ValidationException::withMessages(['unit_id'=>'Work order unit must match its complaint.']);
  }
  if($resource==='leases' && in_array($data['status']??'draft',['active','renewal_due'],true) && !empty($data['unit_id'])){
   if(DB::table('sales')->whereNull('deleted_at')->where('unit_id',$data['unit_id'])->where('status','completed')->exists())throw ValidationException::withMessages(['unit_id'=>'This unit is already sold.']);
   $conflicts=DB::table('leases')->whereNull('deleted_at')->where('unit_id',$data['unit_id'])->whereIn('status',['active','renewal_due']);
   if(!empty($data['_editing_id']))$conflicts->where('id','!=',$data['_editing_id']);
   if(!empty($data['start_date'])&&!empty($data['end_date']))$conflicts->where('start_date','<=',$data['end_date'])->where('end_date','>=',$data['start_date']);
   if($conflicts->exists())throw ValidationException::withMessages(['unit_id'=>'Another active lease overlaps these dates.']);
  }
  if(isset($data['start_date'],$data['end_date']) && $data['end_date']<$data['start_date'])throw ValidationException::withMessages(['end_date'=>'End date must be after start date.']);
 }
 public function show(Request $request,string $resource,int $id){
  if($resource==='complaints')return redirect()->route('crm.complaints.index',['page'=>'complaints','edit'=>$id]);
  if($resource==='assets')return redirect()->route('crm.assets.index',['page'=>'reports','tab'=>'asset-details','asset_id'=>$id]);$spec=$this->spec($resource);$record=$this->record($resource,$id);$labels=$this->valueLabels($spec,[$record]);$related=[];
  foreach(config('crm.resources') as $name=>$def){if(!empty($def['special'])||!$request->user()->canResource($name,'view'))continue;
    foreach($def['fields'] as $field){if(($field['ref']??'')!==$resource)continue;
     $count=DB::table($name)->whereNull('deleted_at')->where($field['name'],$id)->count();
     // Only offer empty-record shortcuts for common operational workflows.
     $quickLinks=[
       'buildings'=>['properties'], 'properties'=>['units'],
       'units'=>['leads','offers','leases','sales','complaints','work_orders'],
       'contacts'=>['leads','leases','sales','complaints','invoices'],
       'leases'=>['installments','invoices'], 'sales'=>['installments','invoices'],
       'complaints'=>['work_orders'], 'invoices'=>['payments'],
       'installments'=>['payments'], 'vendors'=>['work_orders']
     ];
     $canCreate=$request->user()->canResource($name,'create') && empty($def['locked']);
     if($count || ($canCreate && in_array($name,$quickLinks[$resource]??[],true)))
       $related[]=['resource'=>$name,'field'=>$field['name'],'title'=>$def['title'],'ar'=>$def['ar'],'count'=>$count,'canCreate'=>$canCreate];
    }
  }
  $isAdmin=in_array($request->user()->role,['owner','admin'],true);
  $documents = $isAdmin
   ? DB::table('documents')->where('related_resource', $resource)->where('related_id', $id)->orderByDesc('id')->limit(30)->get()
   : collect();
  $employeeFiles=$resource==='employees' && $request->user()->canPermission('hr.employee_files_view')
   ? DB::table('employee_files')->where('employee_id',$id)->when(!$isAdmin,fn($query)=>$query->where('document_type','!=','private'))->orderByDesc('id')->get()
   : collect();
  $leaveEmployee = null;
  if ($resource === 'leave_requests' && $request->user()->canResource('employees', 'view')) {
   $employeeQuery = DB::table('employees')->where('id', $record->employee_id)->whereNull('deleted_at')
    ->select(['id', 'name', 'employee_code', 'department', 'job_title', 'status']);
   if ($request->user()->canPermission('hr.employee_files_view')) {
    EmployeeFiles::addProfilePhotoId($employeeQuery);
   }
   $leaveEmployee = $employeeQuery->first();
  }
  $profileRecords=$resource==='employees'?EmployeeProfileRecords::forEmployee($id):collect();
  return view('crm.resource.show',compact('spec','resource','record','labels','related','documents','employeeFiles','profileRecords','leaveEmployee'));
 }
 public function edit(Request $request,string $resource,int $id){
  if($resource==='complaints')return redirect()->route('crm.complaints.index',['page'=>'complaints','edit'=>$id]);
  if($resource==='installments')return redirect()->route('crm.installments.index',['page'=>'update','edit'=>$id]);
  if($resource==='assets')return redirect()->route('crm.assets.index',['page'=>'management','edit'=>$id]);
  $spec=$this->spec($resource);
  $this->writable($request,$spec);
  abort_if(!empty($spec['locked']),403,'Posted financial records are immutable.');
  $record=$this->record($resource,$id);
  $refs=$this->references($spec);
  $prefill=[];
  $suggestedEmployeeCode=null;
  $employeeAccessRoles=collect();
  $profilePhotoId=null;
  if($resource==='employees' && $request->user()->canResource('employees','view') && $request->user()->canPermission('hr.employee_files_view')){
   $profilePhotoId=DB::table('employee_files')->where('employee_id',$id)->where('document_type','photo')
    ->whereIn('mime_type',['image/jpeg','image/png','image/webp'])->max('id');
  }
  $profileRecords=$resource==='employees'?EmployeeProfileRecords::forEmployee($id):collect();
  return view('crm.resource.form',compact('resource','spec','record','refs','prefill','suggestedEmployeeCode','employeeAccessRoles','profilePhotoId','profileRecords'));
 }
 public function update(Request $request,string $resource,int $id){
  abort_if($resource==='complaints',409,'Use the Complaints workspace.');
  abort_if($resource==='installments',409,'Use Installments → Update or Replace Installments to preserve financial history.');
  abort_if($resource==='assets',409,'Use the Assets Management workspace to modify asset records safely.');
  $spec=$this->spec($resource);$this->writable($request,$spec);abort_if(!empty($spec['locked']),403);
  if($resource==='employees' && $request->has('employee_section'))return $this->updateEmployeeSection($request,$id,$spec);
  $current=$this->record($resource,$id);if($resource==='employees')$this->normalizeEmployeeJobTitle($request);$data=Validator::make($request->all(),$this->rules($resource,$spec,$current))->validate();$data=array_map(fn($v)=>$v===''?null:$v,$data);
  if($resource==='expenses' && !empty($current->complaint_expense_name)){
   foreach(['reference','category','property_id','expense_date','amount','description'] as $field){
    if(array_key_exists($field,$data) && (string)($data[$field]??'')!==(string)($current->$field??'')){
     if($field==='amount' && is_numeric($data[$field]) && (float)$data[$field]===(float)$current->$field)continue;
     throw ValidationException::withMessages([$field=>'Edit the expense details in Complaints → Expenses.']);
    }
   }
  }
  if($resource==='leave_requests'){
   if(isset($data['employee_id']) && (int)$data['employee_id']!==(int)$current->employee_id)throw ValidationException::withMessages(['employee_id'=>'The employee on an existing application cannot be changed.']);
   if(isset($data['status']) && $data['status']!==$current->status)throw ValidationException::withMessages(['status'=>'Use HR Approvals to change application status.']);
   if($current->status!=='requested')throw ValidationException::withMessages(['status'=>'Reopen this application in HR Approvals before editing.']);
  }
  // An active brokerage submission locks the commercial basis of its lease.
  if($resource==='leases' && DB::table('leasing_deals')->where('lease_id',$id)->whereIn('status',['submitted','approved'])->exists()){
    foreach(['unit_id','tenant_contact_id','annual_rent','start_date','end_date','status'] as $field){
      if(array_key_exists($field,$data) && (string)($data[$field]??'') !== (string)($current->{$field}??''))
        throw ValidationException::withMessages([$field=>'This lease has a submitted/approved brokerage deal. Ask Accounting to resolve the deal before modifying the contract.']);
    }
  }
  $data['_editing_id']=$id;$this->checkData($resource,$data);unset($data['_editing_id']);
  if($resource==='attendance')$data['source']='hr_manual';
  if($resource==='employees')$this->validateEmployeeContractDates($data+(array)$current);
  if($resource==='payroll')$data['net_pay']=round((float)($data['basic_salary']??$current->basic_salary)+(float)($data['allowances']??0)-(float)($data['deductions']??0),2);
  if(in_array($resource,['invoices','installments'],true)){
   $target=$resource==='invoices'?'total_amount':'amount';
   if(isset($data[$target]) && (float)$data[$target]<(float)$current->paid_amount)throw ValidationException::withMessages([$target=>'Cannot reduce below already paid amount.']);
   unset($data['status']);$data['status']=(float)$current->paid_amount>0?((float)$current->paid_amount>=(float)($data[$target]??$current->$target)?'paid':'partial'):'unpaid';
  }
  // Marketing-managed property owner/price changes must pass Marketing hierarchy and history validation.
  if($resource==='properties' && !empty($current->marketing_managed)){
   foreach(['owner_contact_id','asking_price'] as $field){if(array_key_exists($field,$data) && (string)($data[$field]??'')!==(string)($current->$field??'')){
    if($field==='asking_price' && $data[$field]!==null && $current->$field!==null && (float)$data[$field]===(float)$current->$field)continue;
    throw ValidationException::withMessages([$field=>'Change this field through Marketing → My Properties.']);
   }}
  }
  if($resource==='contacts' && !empty($current->marketing_managed)){
   if(array_key_exists('email',$data) && (string)$data['email']!==(string)$current->email)$data['marketing_email_consent']=false;
   if(array_key_exists('phone',$data) && (string)$data['phone']!==(string)$current->phone)$data['marketing_sms_consent']=false;
  }
  if($resource==='marketing_activities' && DB::table('marketing_delivery_attempts')->where('activity_id',$id)->exists())throw ValidationException::withMessages(['record'=>'This activity has a delivery attempt. View it under Direct Marketing.']);
  $data['updated_at']=now();$currentUnitId=$current->unit_id??null;DB::transaction(function()use($request,$resource,$id,$data,$currentUnitId){if($resource==='work_orders' && !empty($data['complaint_id'])){DB::table('complaints')->where('id',$data['complaint_id'])->lockForUpdate()->first();$this->checkData($resource,$data+['_editing_id'=>$id]);} if($resource==='expenses'){ $lockedExpense=DB::table('expenses')->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first();abort_unless($lockedExpense,404);if(!empty($lockedExpense->complaint_expense_name)){foreach(['reference','category','property_id','expense_date','amount','description'] as $field){if(array_key_exists($field,$data) && (string)($data[$field]??'')!==(string)($lockedExpense->$field??'')){if($field==='amount' && is_numeric($data[$field]) && (float)$data[$field]===(float)$lockedExpense->$field)continue;throw ValidationException::withMessages([$field=>'Expense changed. Reload before saving.']);}}$oldStatus=$lockedExpense->status??'pending';$newStatus=$data['status']??$oldStatus;$allowed=match($oldStatus){'pending'=>['pending','approved','cancelled'],'approved'=>['approved','paid','cancelled'],default=>[$oldStatus]};if(!in_array($newStatus,$allowed,true))throw ValidationException::withMessages(['status'=>'Invalid expense status transition. Reload the expense.']);}}if($resource==='leave_requests'){ $locked=DB::table($resource)->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first(); abort_unless($locked,404); if($locked->status!=='requested')throw ValidationException::withMessages(['status'=>'This application has been reviewed. Reopen before editing.']); }
   if ($resource === 'leave_requests'
       && (($data['start_date'] ?? $locked->start_date) !== $locked->start_date
           || ($data['end_date'] ?? $locked->end_date) !== $locked->end_date)) {
    $data += ['proposed_start_date' => null, 'proposed_end_date' => null];
   }
   $salaryChanged=$resource==='employees' && (bool)array_intersect_key($data,array_flip(EmployeeSalary::INPUTS));
   if($salaryChanged){
    $currentSalary=DB::table('employees')->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first(EmployeeSalary::INPUTS)??abort(404);
    $salary=EmployeeSalary::calculated($data+(array)$currentSalary);
    $data+=['gross_salary'=>$salary['gross_salary'],'net_salary'=>$salary['net_salary']];
   }
   DB::table($resource)->where('id',$id)->update($data);
   if($salaryChanged)EmployeeSalary::syncFromEmployee($id);
  if($resource==='employees' && ($data['status']??'')==='inactive')$this->disableEmployeeLogin($id);if(in_array($resource,['leases','sales','offers'],true)&&isset($currentUnitId) && $currentUnitId && $currentUnitId!==($data['unit_id']??null))CrmSync::unitAvailability((int)$currentUnitId);CrmSync::onChange($resource,$data);$this->audit($request,$resource,$id,'updated',['fields'=>array_keys($data)]);});
  return redirect()->route('crm.resource.show',[$resource,$id])->with('success','Changes saved.');
 }
 private function updateEmployeeSection(Request $request,int $id,array $spec) {
  $sections=HrCatalog::employeeEditSections($spec['fields']);
  $section=$request->validate(['employee_section'=>['required','string',Rule::in(array_keys($sections))]])['employee_section'];
  $fields=array_fill_keys(array_merge(...$sections[$section]),true);
  $spec['fields']=array_values(array_filter($spec['fields'],fn($field)=>isset($fields[$field['name']])));
  if($section==='work')$this->normalizeEmployeeJobTitle($request);

  DB::transaction(function()use($request,$id,$spec,$section,$fields){
   $query=DB::table('employees')->where('id',$id)->whereNull('deleted_at');
   $current=(clone $query)->lockForUpdate()->first()??abort(404);
   $rules=$this->rules('employees',$spec,$current);
   foreach(array_intersect_key(HrCatalog::employeeEditChoices(),$rules) as $field=>$choices){
    $options=array_keys($choices);
    if($field==='company_branch'){
     $rules[$field]=['sometimes','required','string',Rule::in($options)];
     continue;
    }
    if(filled($current->$field??null))$options[]=$current->$field;
    $rules[$field]=[in_array('required',$rules[$field],true)?'required':'nullable','string',Rule::in($options)];
   }
   $data=Validator::make($request->all(),$rules)->validate();
   $data=array_map(fn($value)=>$value===''?null:$value,$data);
   $this->checkData('employees',$data+['_editing_id'=>$id]);
   $values=array_replace(array_intersect_key((array)$current,$fields),$data);
   if($section==='work'){
    $this->validateEmployeeContractDates($values);
    $data['annual_leave_days']=$values['annual_leave_days']??30;
    $data['work_hours']=$values['work_hours']??8;
   }
   if($section==='compensation'){
    $salary=$this->employeeSalary($values);
    $data['gross_salary']=$salary['gross_salary'];
    $data['net_salary']=$salary['net_salary'];
   }
   $query->update($data+['updated_at'=>now()]);
   if($section==='compensation')EmployeeSalary::syncFromEmployee($id);
   if(($data['status']??null)==='inactive')$this->disableEmployeeLogin($id);
   CrmSync::onChange('employees',$data);
   $this->audit($request,'employees',$id,'updated',['fields'=>array_keys($data),'section'=>$section]);
  });
  $fragment=match($section){'notes'=>'employee-profile-contacts','compensation'=>'employee-profile-salary',default=>'employee-'.$section};
  return redirect()->route('crm.resource.edit',['employees',$id])->withFragment($fragment)->with([
   'success'=>\App\Support\Crm::t('Section saved.','تم حفظ القسم.'),
   'employee_edit_open'=>['employee_id'=>$id,'section'=>$fragment],
  ]);
 }
 public function updateEmployeeStatus(Request $request,int $id) {
  $this->writable($request,$this->spec('employees'));
  $fromProfile=$request->input('return_to')==='profile';
  if($fromProfile)abort_unless($request->user()->canResource('employees','view'),403);
  $statuses=$fromProfile?['active','inactive','on_leave']:['active','inactive'];
  $status=$request->validate(['status'=>['required','string',Rule::in($statuses)]])['status'];
  DB::transaction(function()use($request,$id,$status,$statuses){
   $query=DB::table('employees')->where('id',$id)->whereNull('deleted_at');
   $employee=(clone $query)->lockForUpdate()->first(['status']);
   abort_unless($employee,404);
   abort_unless(in_array($employee->status??'active',$statuses,true),409);
   if($employee->status===$status)return;

   $query->update(['status'=>$status,'updated_at'=>now()]);
   if($status==='inactive')$this->disableEmployeeLogin($id);
   $this->audit($request,'employees',$id,'updated',['fields'=>['status'],'status'=>$status]);
  });
  if($fromProfile)return redirect()->route('crm.resource.show',['employees',$id])
   ->with('success',\App\Support\Crm::t('Employee status updated.','تم تحديث حالة الموظف.'));
  $activated=$status==='active';
  $message=$activated
   ? \App\Support\Crm::t('Employee activated.','تم تنشيط الموظف.')
   : \App\Support\Crm::t('Employee inactivated.','تم إلغاء تنشيط الموظف.');
  return $this->redirectToEmployeeDirectory($request,$activated)->with('success',$message);
 }
 public function cancelLeaveRequest(Request $request, int $id)
 {
  $resource = 'leave_requests';
  $spec = $this->spec($resource);
  $this->writable($request, $spec);
  abort_unless($request->user()->canResource($resource, 'view') && $request->user()->canResource($resource, 'edit') && empty($spec['locked']), 403);

  $t = \App\Support\Crm::t(...);
  DB::transaction(function () use ($request, $resource, $id, $t) {
   $query = DB::table($resource)->where('id', $id)->whereNull('deleted_at');
   $record = (clone $query)->lockForUpdate()->first(['status']) ?? abort(404);
   if ($record->status === 'cancelled') return;
   abort_unless($record->status === 'requested', 409, $t('Only requested leave can be cancelled.', 'يمكن إلغاء طلبات الإجازة قيد الطلب فقط.'));

   $query->update(['status' => 'cancelled', 'updated_at' => now()]);
   $this->audit($request, $resource, $id, 'cancelled', ['from' => 'requested', 'to' => 'cancelled']);
  });

  return redirect()->route('crm.resource.index', ['resource' => $resource] + $this->leaveRequestListQuery($request))
   ->with('success', $t('Leave request cancelled.', 'تم إلغاء طلب الإجازة.'));
 }

 public function destroy(Request $request,string $resource,int $id){
  abort_if($resource==='complaints',409,'Use the Complaints workspace.');
  abort_if($resource==='assets',409,'Use the Assets Management workspace to modify asset records safely.');$spec=$this->spec($resource);$this->writable($request,$spec);abort_if(!empty($spec['locked'])||in_array($resource,['invoices','installments','accounts'],true),403,'Financial records must be retained.');$current=$this->record($resource,$id);
  if($resource==='expenses' && !empty($current->complaint_expense_name))throw ValidationException::withMessages(['record'=>'Cancel pending complaint expenses through Complaints.']);
  if($resource==='medco_projects' && (DB::table('MedcoLaborDailyAttendance')->where('ProjectID',$id)->exists() || DB::table('ProjectMaintenanceParts')->where('ProjectID',$id)->exists() || DB::table('medco_tasks')->where('project_id',$id)->whereNull('deleted_at')->exists()))throw ValidationException::withMessages(['record'=>'Retain projects with labour, materials or tasks; change project status instead.']);
  if(in_array($resource,['contacts','properties'],true) && !empty($current->marketing_managed))throw ValidationException::withMessages(['record'=>'Archive the record from Marketing first.']);
  if($resource==='campaigns' && DB::table('marketing_activities')->where('campaign_id',$id)->whereNull('deleted_at')->exists())throw ValidationException::withMessages(['record'=>'Archive associated campaign activities first.']);
  if($resource==='marketing_activities' && DB::table('marketing_delivery_attempts')->where('activity_id',$id)->where('status','pending')->exists())throw ValidationException::withMessages(['record'=>'A delivery attempt is pending; verify it first.']);
  if($resource==='leases' && DB::table('leasing_deals')->where('lease_id',$id)->whereIn('status',['submitted','approved'])->exists())
   throw ValidationException::withMessages(['lease_id'=>'Cannot archive a lease linked to an active brokerage commission deal.']);
  DB::transaction(function()use($request,$resource,$id){if($resource==='leave_requests'){ $locked=DB::table($resource)->where('id',$id)->whereNull('deleted_at')->lockForUpdate()->first(); abort_unless($locked,404); if($locked->status!=='requested')throw ValidationException::withMessages(['status'=>'Reopen a reviewed application before archiving.']); } DB::table($resource)->where('id',$id)->update(['deleted_at'=>now(),'updated_at'=>now()]);if($resource==='employees')$this->disableEmployeeLogin($id);CrmSync::onChange($resource,(array)$this->recordForSync($resource,$id));$this->audit($request,$resource,$id,'archived');});
  $directory=$request->query('employee_directory');
  $response=$resource==='employees' && in_array($directory,['active','inactive'],true)
   ? $this->redirectToEmployeeDirectory($request,$directory==='inactive')
   : redirect()->route('crm.resource.index',$resource);
  return $response->with('success','Record archived (history retained).');
 }
 public function export(Request $request,string $resource):StreamedResponse {
  $spec=$this->spec($resource);$fields=$spec['fields'];
  $q=DB::table($resource)->whereNull('deleted_at');
  if($resource!=='employees') $this->listFilters($q,$request,$spec,$resource);
  if($resource==='employees'){
    [$department,$search,$sort,$direction]=$this->employeeDirectoryFilters($request);
    $inactive=$request->routeIs('crm.resource.employees.inactive.export');
    $q=$this->employeeDirectoryQuery($inactive,$department,$search,$sort,$direction);
    // Directory export must not expose payroll, identity or banking fields.
    $columns=['employee_code','name','department','job_title','joining_date','phone','email','status'];
    $fields=array_values(array_filter($fields,fn($field)=>in_array($field['name'],$columns,true)));
    $q->select(array_merge(['id','created_at'],$columns));
  }
  if($resource!=='employees')OperationsFocus::apply($q,$resource,$request->query('focus'));
  $filename=($inactive??false)?'inactive-employees':$resource;
  $headers=['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="'.$filename.'-'.date('Ymd').'.csv"','Cache-Control'=>'private, no-store'];
  return response()->stream(function()use($q,$fields){
   $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
   fputcsv($out,array_merge(['id'],array_column($fields,'label'),['created_at']));
   foreach($q->cursor() as $row){$line=[$row->id];foreach($fields as $f){$v=(string)($row->{$f['name']}??'');if(preg_match('/^[=+@\-\t\r]/',$v))$v="'".$v;$line[]=$v;}$line[]=$row->created_at;fputcsv($out,$line);}fclose($out);
  },200,$headers);
 }
}
