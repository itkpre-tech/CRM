<?php
/** Employee directory/profile offline regression. No live database writes. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';

use App\Http\Controllers\ResourceController;
use App\Http\Middleware\CrmAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;

$controller=new ResourceController();
$request=$requestFor('/r/employees');
$queries=$connection->pretend(function()use($controller,$request,$checkHtml){
    $view=$controller->index($request,'employees');
    $checkHtml($view->render(),'No employees found.');
    requireCondition($view->getData()['items'] instanceof \Illuminate\Support\Collection,'Directory is paginated');
});
$directoryQuery=collect($queries)->first(fn($q)=>str_contains($q['query'],'from `employees`') && str_contains($q['query'],'`employee_code`'));
requireCondition($directoryQuery!==null,'No directory query');
requireCondition(!preg_match('/\blimit\b|\boffset\b/i',$directoryQuery['query']),'Directory query contains a record limit');
requireCondition(str_contains($directoryQuery['query'],'`status` =') && in_array('active',$directoryQuery['bindings'],true),'Active directory status filter missing');
requireCondition(str_contains($directoryQuery['query'],"WHEN LOWER(TRIM(department)) IN ('management', 'executive management', 'management department') THEN 0")
    && str_contains($directoryQuery['query'],"WHEN LOWER(TRIM(department)) IN ('it', 'it department', 'information technology') THEN 1")
    && str_contains($directoryQuery['query'],"COALESCE(department, '') asc, `employee_code` asc"),'Active directory does not prioritize Management and IT before sorting by Staff ID');
requireCondition(str_contains($directoryQuery['query'],'`deleted_at` is null'),'Archived records are not excluded');
requireCondition(str_contains($directoryQuery['query'],'max(id)') || str_contains(strtolower($directoryQuery['query']),'max(id)'),'Photo lookup absent');
echo "PASS: empty active directory, Staff ID ordering, archived exclusion, private photo query\n";

$request=$requestFor('/r/employees?q=Fixture&department=Legacy%20Department');
$queries=$connection->pretend(fn()=>$controller->index($request,'employees'));
$query=collect($queries)->first(fn($q)=>str_contains($q['query'],'from `employees`')&&str_contains($q['query'],'`employee_code`'));
requireCondition($query && in_array('Legacy Department',$query['bindings'],true) && in_array('%Fixture%',$query['bindings'],true),'Directory filters absent');
$request=$requestFor('/r/employees/export?q=Fixture&department=Legacy%20Department');
$export=$controller->export($request,'employees');
requireCondition(str_contains($export->headers->get('Content-Type'),'text/csv'),'CSV route response is not a download');
echo "PASS: actual department and search filters, export response\n";

$inactiveRequest=$requestFor('/r/employees/inactive?q=Fixture&department=Legacy%20Department&sort=employee_code&direction=desc');
$queries=$connection->pretend(function()use($controller,$inactiveRequest,$checkHtml){
    $html=(new CrmAccess())->handle($inactiveRequest,fn()=>$controller->index($inactiveRequest,$inactiveRequest->route('resource'))->render());
    $checkHtml($html,'Inactive Users');
    $checkHtml($html,'Active Employees');
    requireCondition(str_contains($html,'id="nav-panel-hr"'),'Inactive directory navigation missing');
    requireCondition(str_contains($html,'action="'.route('crm.resource.employees.inactive').'"'),'Inactive search target missing');
    requireCondition(str_contains($html,'href="'.route('crm.resource.employees.inactive').'"'),'Inactive reset target missing');
    $checkHtml($html,route('crm.resource.employees.inactive.export',['q'=>'Fixture','department'=>'Legacy Department','sort'=>'employee_code','direction'=>'desc']));
});
$query=collect($queries)->first(fn($q)=>str_contains($q['query'],'from `employees`')&&str_contains($q['query'],'`employee_code`'));
requireCondition($query && in_array('inactive',$query['bindings'],true) && in_array('%Fixture%',$query['bindings'],true)
    && str_contains($query['query'],'order by CASE') && str_contains($query['query'],"COALESCE(department, '') asc, `employee_code` desc"),'Inactive directory scope, search or descending Staff ID sort within departments missing');
$inactiveExportRequest=$requestFor('/r/employees/inactive/export?q=Fixture');
$inactiveExport=(new CrmAccess())->handle($inactiveExportRequest,fn()=>$controller->export($inactiveExportRequest,$inactiveExportRequest->route('resource')));
requireCondition(str_contains($inactiveExport->headers->get('Content-Disposition'),'inactive-employees-'),'Inactive CSV response missing');
echo "PASS: inactive route, navigation, search, reset, descending sort and export\n";

$request=$requestFor('/r/employees');
$rows=collect(range(1,151))->map(fn($i)=>(object)[
    'id'=>$i,'employee_code'=>'EMP-'.str_pad((string)$i,4,'0',STR_PAD_LEFT),'name'=>'Fixture employee '.$i,
    'department'=>$i<=50?'Executive Management':($i<=100?'IT':'Call Center'),'job_title'=>'Fixture Officer',
    'joining_date'=>'2020-02-15','phone'=>'+971 50 000 0000','email'=>'fixture'.$i.'@example.test',
    'status'=>'active','photo_id'=>null,
]);
$groups=$rows->groupBy('department');
$html='';
$connection->pretend(function()use($rows,$groups,$checkHtml,&$html){
    $html=view('crm.hr.employees.index',['items'=>$rows,'department'=>'','search'=>'','departments'=>$groups->keys(),'sort'=>'employee_code','direction'=>'asc','inactive'=>false])->render();
    foreach(['Showing all 151 employees','Joined:','15-02-2020','Call Centre','Active','Add Employee','Inactive Users','Fixture employee 151'] as $label)$checkHtml($html,$label);
    requireCondition(substr_count($html,'class="employee-row"')===151,'Not every row was rendered');
    requireCondition(substr_count($html,'class="employee-group-heading"')===3,'Department grouping missing from the default Staff ID view');
    requireCondition(!str_contains($html,'id="emp-status"')&&!str_contains($html,'class="kp17-stats"'),'Removed controls present');
    requireCondition(str_contains($html,route('crm.resource.show',['resource'=>'employees','id'=>151])),'Employee profile link missing');
    requireCondition(str_contains($html,route('crm.resource.edit',['resource'=>'employees','id'=>151])),'Employee edit link missing');
    requireCondition(str_contains($html,'name="status" value="inactive" title="Inactivate"'),'Inactivate action missing');
    requireCondition(str_contains($html,'name="_method" value="DELETE"'),'Employee delete form missing');
    requireCondition(str_contains($html,'title="View" aria-label="View Fixture employee 151"'),'Employee view icon link missing');
    requireCondition(!str_contains($html,'employee-nav-more')&&!str_contains($html,'employee-hr-more'),'Navigation overflow dropdown present');
    preg_match('~<section[^>]*id="nav-panel-hr"[^>]*>(.*?)</section>~s',$html,$hrPanel);
    requireCondition(isset($hrPanel[1]),'HR panel missing');
    requireCondition(substr_count($hrPanel[1],'<a class="department-panel-link ')===4,'HR navigation must contain four links for the owner');
    foreach([route('crm.resource.index','employees'),route('crm.hr.attendance.index'),route('crm.hr.reports.index'),route('crm.resource.index','leave_requests')] as $url) requireCondition(str_contains($hrPanel[1],$url),'HR destination missing: '.$url);
    foreach(['short-visits','overtime','approvals'] as $page) requireCondition(!str_contains($hrPanel[1],route('crm.hr.workflow',$page)),'Employee operation still in HR navigation: '.$page);
    requireCondition(!str_contains($hrPanel[1],'department-subnav-label') && !str_contains($hrPanel[1],'kp-hr-shell'),'Obsolete HR navigation markup present');
    requireCondition(!str_contains($html,'class="department-caret"') && !str_contains($html,'class="department-subnav-label"'),'Redundant navigation labels present');
    requireCondition(str_contains($html,'navigation-phase114.css') && !str_contains($html,'hr-v16-nav.css'),'Unexpected navigation stylesheet');
    foreach(config('crm.sections') as $section) {
        requireCondition(substr_count($html,'data-nav-trigger="'.$section['key'].'"')===1,'Missing or duplicate main department: '.$section['key']);
    }
    requireCondition(!str_contains($html,'Temporary password in use')&&!str_contains($html,'class="security-warning"'),'Removed password notice is present');
});
echo "PASS: 151 rows, profile links, joined dates, status badges, navigation\n";

$request=$requestFor('/r/employees/inactive');
$connection->pretend(function()use($rows,$checkHtml){
    $person=clone $rows->first();
    $person->status='inactive';
    $html=view('crm.hr.employees.index',['items'=>collect([$person]),'department'=>'','search'=>'','departments'=>collect([$person->department]),'sort'=>'employee_code','direction'=>'asc','inactive'=>true])->render();
    $checkHtml($html,'Actions');
    requireCondition(str_contains($html,'name="status" value="active" title="Activate"'),'Activate action missing');
    requireCondition(!str_contains($html,'title="Inactivate"'),'Inactivate action shown in the inactive directory');
    requireCondition(str_contains($html,'employee_directory=inactive'),'Inactive delete action is missing its directory context');
});

$request=$requestFor('/r/employees/7');
$spec=config('crm.resources.employees');
$record=(object)['id'=>7,'created_at'=>'2026-01-01 00:00:00'];
foreach($spec['fields'] as $field)$record->{$field['name']}=match($field['type']){'date'=>'2020-02-15','money','integer','number'=>123,'select'=>$field['name']==='status'?'active':'Fixture selection',default=>'Fixture '.$field['name']};
$record->name='Fixture employee profile';
$profileRecords=collect([
    'passport'=>collect([(object)[
        'id'=>1,'data'=>['number'=>'FIXTURE-PASSPORT','issue_date'=>'2026-01-01','expiry_date'=>'2031-01-01','issuing_authority'=>'Fixture Authority'],
        'created_at'=>'2026-01-02 08:00:00','active'=>true,
    ]]),
    'salary'=>collect([
        (object)['id'=>2,'data'=>['net_salary'=>123],'created_at'=>'2026-01-02','active'=>true],
        (object)['id'=>5,'data'=>['net_salary'=>100],'created_at'=>'2026-01-01','active'=>false],
    ]),
    'contacts'=>collect([(object)['id'=>3,'data'=>['name'=>'Contact fixture'],'created_at'=>'2026-01-02','active'=>true]]),
]);
$documents=collect([(object)['id'=>2,'title'=>'Legacy private fixture','original_name'=>'private.pdf','created_at'=>'2026-01-03']]);
$employeeFiles=collect([
    (object)['id'=>3,'document_type'=>'contract','title'=>'Secured contract fixture','original_name'=>'contract.pdf','created_at'=>'2026-01-02'],
    (object)['id'=>4,'document_type'=>'photo','original_name'=>'photo.jpg','created_at'=>'2026-01-01'],
]);
$profileData=['resource'=>'employees','spec'=>$spec,'record'=>$record,'labels'=>[],'related'=>[],'documents'=>$documents,'employeeFiles'=>$employeeFiles,'profileRecords'=>$profileRecords];
$connection->pretend(function()use($profileData,$spec,$checkHtml){
    $html=view('crm.resource.show',$profileData)->render();
    $legacy=collect(\App\Support\EmployeeProfileRecords::LEGACY_COLUMNS)->flatten()->all();
    $summarySalaryFields=array_diff(\App\Support\EmployeeSalary::COLUMNS,['bank_name','iban']);
    foreach($spec['fields'] as $field){
        if(in_array($field['name'],array_merge($legacy,$summarySalaryFields,['weekly_work_hours','attendance_shift']),true))continue;
        $checkHtml($html,\App\Support\Crm::field($field));
    }
    foreach(['Attendance Shift','Passport','FIXTURE-PASSPORT','Fixture Authority','02-01-2026','Emirates ID','Driving License','Employment History'] as $label)$checkHtml($html,$label);
    foreach(['Attendance colors','Short Visit','Overtime','Approvals','Reports','Secured Files'] as $label)$checkHtml($html,$label);
    preg_match('~<nav class="employee-detail-tabs[^>]*>(.*?)</nav>~s',$html,$tabs);
    preg_match_all('~href="#employee-detail-panel-([^"]+)"~',$tabs[1]??'',$tabKeys);
    requireCondition($tabKeys[1]===\App\Support\HrCatalog::employeeProfileSectionOrder(),'Details tabs differ from Edit Employee section order');
    foreach(['Employee Details','Personal Information','Employment Identity Details','Contact Information','Status & Key Dates','Additional Information','Change Status','Print Record'] as $label)$checkHtml($html,$label);
    preg_match('~<nav class="employee-detail-actions[^>]*>(.*?)</nav>~s',$html,$profileNav);
    foreach(['short-visits','overtime','approvals'] as $page) requireCondition(str_contains($profileNav[1]??'',route('crm.hr.workflow',['page'=>$page,'employee_id'=>7])),'Missing employee-specific action: '.$page);
    foreach(['Share Documents','Print Record','All Records'] as $label)$checkHtml($profileNav[1]??'',$label);
    requireCondition(!str_contains($html,'Employee HR Profile'),'Removed HR Profile section still appears');
    requireCondition(!str_contains($html,'<table'),'Employee profile records should render as cards');
    requireCondition(substr_count($html,'type="file"')===1,'Expected one unified document upload form');
    requireCondition(!str_contains($html,'<option value="photo"'),'Document upload still offers photo upload');
    $dom=\Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);
    $files=$dom->getElementById('kp18-employee-files');
    requireCondition($files!==null && str_contains($files->textContent,'Legacy private fixture') && str_contains($files->textContent,'Secured contract fixture'),'Merged documents dropped an existing file');
    requireCondition($files->closest('#employee-detail-panel-work')!==null,'Secured Files appears outside Work Information');
    requireCondition(!str_contains($html,'Archive Record'),'Archive Record still appears on Employee Details');
    $columns=$dom->querySelectorAll('#employee-detail-panel-identity .employee-detail-overview-column');
    requireCondition(count($columns)===3,'Employee Identity does not have three independent stacks');
    foreach([[1,'Employment Identity Details','Additional Information'],[2,'Contact Information','Status & Key Dates']] as [$index,$top,$bottom]){
        $headings=$columns[$index]->querySelectorAll('h2');
        requireCondition(trim($headings[0]->textContent)===$top && trim($headings[1]->textContent)===$bottom,'Identity cards are in the wrong stack');
    }
    foreach(['passport','emirates-id','visa','labour-card','driving-license','education','employment','languages','family'] as $key){
        requireCondition($dom->querySelector('#employee-detail-panel-'.$key.' > .employee-detail-grid-full')!==null,'Record cards are missing the full-width layout: '.$key);
    }
    $salaryCards=$dom->querySelectorAll('#employee-detail-panel-salary > .employee-detail-grid-pair > .employee-detail-card');
    requireCondition(count($salaryCards)===2 && trim($salaryCards[0]->querySelector('h2')->textContent)==='Salary History' && trim($salaryCards[1]->querySelector('h2')->textContent)==='Banking','Salary History and Banking do not share the row in the requested order');
    requireCondition(count($salaryCards[0]->querySelectorAll('dl'))===2,'Salary History did not retain both records inside the same card');
    $contacts=$dom->querySelectorAll('#employee-detail-panel-contacts > .employee-detail-grid-full > .employee-detail-card');
    requireCondition(count($contacts)===1,'Notes and Contact Persons should be one full-width card');
    foreach(['Personnel Remarks','Originating Address','Contact fixture'] as $label){
        requireCondition(str_contains($contacts[0]->textContent,$label),'Missing combined card field: '.$label);
    }
    requireCondition($files->querySelector('img')===null,'An image still appears inside Secured Files');
    requireCondition($files->querySelector('a[href="'.route('crm.hr.employee.files.download',[7,4]).'"]')===null && !str_contains($files->textContent,'photo.jpg'),'Profile photo still appears in Secured Files');
    requireCondition($dom->querySelector('.employee-heading-title .employee-heading-icon use[href="#kp-ico-users"]')!==null,'Employee Details is missing the shared Employees heading icon');
    requireCondition($dom->querySelector('.employee-detail-avatar img')!==null,'The employee photo was removed from the name card');
    $headerFacts=$dom->querySelectorAll('.employee-detail-banner-facts > .employee-detail-banner-fact small');
    requireCondition(count($headerFacts)===3 && trim($headerFacts[0]->textContent)==='Department'
        && trim($headerFacts[1]->textContent)==='Designation' && trim($headerFacts[2]->textContent)==='Status','Employee header facts are missing or out of order');
    requireCondition(count($dom->querySelectorAll('.employee-detail-banner-fact > .kp-ui-icon'))===3,'Every employee fact should have its own icon');
    requireCondition(count($dom->querySelectorAll('.employee-detail-actions > .employee-detail-action-row'))===2,'Employee actions should have two rows');
    if(in_array('--preview-fixture',$GLOBALS['argv'],true))file_put_contents(sys_get_temp_dir().'/crm113-profile-preview.html',$html);
});
echo "PASS: employee detail renders every configured field for authorized administrator, HR shortcuts retained\n";

$viewer=new User(['name'=>'HR viewer','role'=>'viewer','modules'=>['hr'],'active'=>true,'password'=>'fixture-password']);$viewer->id=5;
$request=$requestFor('/r/employees/create');$request->setUserResolver(fn()=>$viewer);
try{(new CrmAccess())->handle($request,fn()=>throw new LogicException('Unexpected create access'));throw new LogicException('Expected 403');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){requireCondition($e->getStatusCode()===403,'Expected create denial');}
echo "PASS: read-only HR user cannot open employee creation\n";
$request=\Illuminate\Http\Request::create('http://localhost/r/employees/7/status','PATCH',['status'=>'inactive']);
$route=$app['router']->getRoutes()->match($request);
$request->setRouteResolver(fn()=>$route);
$request->setUserResolver(fn()=>$viewer);
try{(new CrmAccess())->handle($request,fn()=>throw new LogicException('Unexpected status edit access'));throw new LogicException('Expected 403');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){requireCondition($e->getStatusCode()===403,'Expected status edit denial');}
echo "PASS: active and inactive row actions, read-only status change denied\n";
if(in_array('--preview-fixture',$argv,true))file_put_contents(sys_get_temp_dir().'/crm11-employees-preview.html',$html);
