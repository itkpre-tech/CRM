<?php
/** Offline checks: standalone HR route/controller/view fixtures. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';

use App\Http\Controllers\RemsHrController;
use App\Http\Controllers\AttendanceManagementController;
use App\Http\Controllers\AttendanceMonthlyController;
use App\Http\Controllers\AttendanceImportController;
use App\Http\Controllers\HrReportsController;
use App\Http\Controllers\LeaveRequestApprovalController;
use App\Http\Controllers\ResourceController;
use App\Support\AttendancePunchNormalizer;
use Illuminate\Pagination\LengthAwarePaginator;

$person=(object)['id'=>7,'name'=>'HR Fixture Employee','employee_code'=>'EMP007','department'=>'HR','status'=>'active','job_title'=>'Officer','joining_date'=>'2020-01-01','email'=>'fixture@example.test','phone'=>null];
$base=['id'=>11,'employee_id'=>7,'employee_code'=>'EMP007','name'=>$person->name,'department'=>'HR','work_date'=>'2026-12-03','status'=>'pending','remarks'=>'Fixture remarks','review_remarks'=>null,'reviewed_at'=>null];
$visit=(object)($base+['adjustment_type'=>'short_visit','period'=>'am','adjusted_time'=>null]);
$overtime=(object)($base+['time_from'=>'18:00:00','time_to'=>'20:30:00','minutes'=>150,'location'=>'Office','work_done'=>'Testing']);
$leave=(object)($base+['leave_type'=>'annual','start_date'=>'2026-12-03','end_date'=>'2026-12-04','reason'=>'Fixture leave','proposed_start_date'=>null,'proposed_end_date'=>null,'reviewed_by'=>null,'updated_at'=>null]);$leave->status='requested';
$loan=(object)($base+['kind'=>'loan','amount'=>'1500.00','proposed_payment_date'=>null,'loan_id'=>null]);
$payment=(object)($base+['kind'=>'payment-plan','amount'=>'100.00','proposed_payment_date'=>'2027-01-03','loan_id'=>8]);
$hr=new RemsHrController();
foreach([['short-visits','short',$visit],['overtime','short',$overtime],['approvals','short',$visit],['approvals','leave',$leave],['approvals','loan',$loan],['approvals','payment-plan',$payment]] as [$page,$kind,$row]){
    $request=$requestFor('/hr/workflow/'.$page.'?month=2026-12&kind='.$kind);
    $connection->pretend(function()use($hr,$request,$page,$kind,$row,$person,$checkHtml){
        $view=$hr->index($request,$page);$data=$view->getData();
        $checkHtml($view->render(),['short-visits'=>'Short Visit','overtime'=>'Overtime','approvals'=>'Approvals'][$page]);
        $data['employees']=collect([$person]);$data['loans']=collect([(object)['id'=>8,'loan_no'=>'LOAN-8','employee_id'=>7,'balance'=>500]]);
        $data['rows']=new LengthAwarePaginator([$row],1,50,1);
        $data['profiles']=collect([$person])->keyBy('id');
        $checkHtml(view($view->name(),$data)->render(),$person->name);
        if($page!=='approvals'){
            $data['edit']=$row;$checkHtml(view('crm.hr.rems-workflow',$data)->render(),'Edit');
        }else{
            $approved=clone $row;$approved->status='approved';$data['rows']=new LengthAwarePaginator([$approved],1,50,1);
            $checkHtml(view($view->name(),$data)->render(),'Reopen');
        }
    });
    echo "PASS: HR $page/$kind (controller, empty, populated and edit/review fixtures)\n";
}
// Employee Details links must preserve the selected employee in the query and navigation.
foreach (['short-visits','overtime','approvals'] as $page) {
    $request=$requestFor('/hr/workflow/'.$page.'?employee_id=7&month=2026-12');
    $queries=$connection->pretend(function()use($hr,$request,$page,$checkHtml){
        $view=$hr->index($request,$page);
        requireCondition((int)$view->getData()['f']['employee_id']===7,'Employee filter lost');
        $html=$view->render();
        $checkHtml($html,route('crm.resource.show',['employees',7]));
        $checkHtml($html,route('crm.hr.workflow',['page'=>$page,'employee_id'=>7]));
    });
    requireCondition(collect($queries)->contains(fn($q)=>(str_contains($q['query'],'`e`.`id` = ?') || str_contains($q['query'],"`e`.`id` = '7'") || str_contains($q['query'],'`e`.`id` = 7')) && in_array('7',array_map('strval',$q['bindings']),true)),'Missing employee-scoped workflow query: '.$page);
}
echo "PASS: all three employee-scoped workflow queries, return to profile and reset links\n";
$request=$requestFor('/hr/reports/attendance-summary?from=2026-12-03&to=2026-12-04');
$monthlyQueries = $connection->pretend(function()use($request,$person,$checkHtml){
    $view=(new AttendanceMonthlyController())->index($request);$data=$view->getData();$checkHtml($view->render(),'Monthly Attendance Register');
    $data['selectedEmployee']=7;$data['availableEmployees']=collect([$person]);$data['employees']=collect([$person]);
    $cell=['date'=>'2026-12-03','day'=>3,'code'=>'P','status'=>'present','check_in'=>'08:30:00','check_out'=>'18:00:00','effective_in'=>'08:30:00','effective_out'=>'18:00:00','late_in'=>false,'early_out'=>false,'shift'=>'morning','scheduled_out'=>'18:00:00','hours'=>9.5,'source'=>'attendance_system','leave_type'=>null,'weekend'=>false,'adjustments'=>['Short visit (AM)']];
    $sum=$data['totals'];$sum['present']=1;$sum['minutes']=570;
    $monthlyPerson = (object) ((array) $person + ['photo_id' => 12]);
    $data['rows']=[['employee'=>$monthlyPerson,'days'=>[$cell, array_replace($cell, ['status' => 'field_work', 'code' => 'F'])],'summary'=>$sum]];
    $monthly = view('crm.hr.attendance-monthly', $data)->render();
    $checkHtml($monthly, 'Short visit (AM)');
    $dom = \Dom\HTMLDocument::createFromString($monthly, LIBXML_NOERROR);
    requireCondition($dom->querySelector('.hr-monthly .employee-heading-icon') !== null && $dom->querySelector('.hr-legend') !== null, 'The monthly report needs its heading icon and a separate legend');
    requireCondition($dom->querySelector('.hr-summary-cards, .hr-note') === null, 'Monthly analytics and explanatory notes must be removed');
    requireCondition($dom->querySelector('.hr-month-table tbody.employee-group .employee-group-heading') !== null, 'Monthly employees must be grouped by department');
    requireCondition(trim($dom->querySelector('.hr-staff.employee-code')->textContent) === $person->employee_code, 'Staff ID needs a separate column');
    requireCondition($dom->querySelector('.hr-employee img[data-employee-photo]') !== null && str_contains($dom->querySelector('.hr-employee .employee-person small')->textContent, '01-01-2020'), 'Monthly attendance must show the profile and joining date');
    requireCondition($dom->querySelectorAll('.hr-employee .employee-person small')->length === 1, 'The employee column should display the joining date without a designation');
    requireCondition(trim($dom->querySelector('.hr-punch-in')->textContent) === '08:30' && $dom->querySelectorAll('.hr-total')->length === 8, 'Punch times and attendance totals must be present');
    requireCondition($dom->querySelector('.hr-monthly-filter-row input[name="from"]')?->getAttribute('value') === '2026-12-03'
        && $dom->querySelector('.hr-monthly-filter-row input[name="to"]')?->getAttribute('value') === '2026-12-04'
        && $dom->querySelectorAll('thead .hr-day-col')->length === 2, 'The register must render exactly the requested date range');
    requireCondition($dom->querySelector('select[name="employment"] option[selected]')?->getAttribute('value') === 'active', 'Employment must default to Active');
    requireCondition(str_contains($dom->querySelector('thead .hr-employee .employee-sort')->getAttribute('href'), 'direction=desc'), 'The Employee column must offer descending sort');
    requireCondition($dom->querySelector('.hr-monthly-filter-row button[type="submit"].employee-action') !== null, 'Show Attendance belongs with the inputs');
    requireCondition($dom->querySelector('.hr-monthly-filters .employee-filter-actions a.employee-action[href^="'.route('crm.hr.reports.attendance-summary.export').'"]') !== null, 'Styled CSV export belongs with the actions');
    $compact = \Dom\HTMLDocument::createFromString(view('crm.hr.attendance-monthly', array_replace($data, ['selectedView' => 'compact']))->render(), LIBXML_NOERROR);
    requireCondition($compact->querySelector('.hr-punch-in') === null
        && $compact->querySelector('.hr-day-field_work .hr-code-field_work')?->textContent === 'F'
        && $compact->querySelector('.hr-day-field_work .hr-adjustment-marker')?->textContent === 'CM',
        'Compact mode shows field work and adjustment codes');
    $data['daily']=true;$data['records']=[['employee'=>$monthlyPerson,'day'=>$cell]];
    $daily = view('crm.hr.reports.attendance-details', $data)->render();
    $checkHtml($daily, 'CM: Short visit (AM)');
    $dom = \Dom\HTMLDocument::createFromString($daily, LIBXML_NOERROR);
    requireCondition($dom->querySelectorAll('.attendance-report-table th a.employee-sort')->length === 3, 'Staff ID, Employee and Department must be sortable');
    requireCondition($dom->querySelector('.attendance-report-filters input[name="from"]')?->getAttribute('value') === '2026-12-03'
        && $dom->querySelector('.attendance-report-filters input[name="to"]')?->getAttribute('value') === '2026-12-04', 'Daily attendance must have both date filters');
    requireCondition($dom->querySelector('select[name="employment"] option[selected]')?->getAttribute('value') === 'active', 'Daily attendance must default to active employees');
    requireCondition($dom->querySelectorAll('.attendance-report-filters .employee-filter-actions button')->length === 2
        && $dom->querySelector('.attendance-report-filters [data-print-report]') !== null, 'The filter row needs Filter and Print');
    requireCondition($dom->querySelector('.kp18-day-nav, .kp18-daily-summary, .kp21-schedule-note, .hr16-print-title') === null, 'Obsolete daily attendance controls and notes must be removed');
});
requireCondition(collect($monthlyQueries)->contains(fn ($query) => str_contains($query['query'], "IN ('maintenance', 'maintenance department') THEN 4")), 'Maintenance must be the final department in the register');
echo "PASS: monthly attendance, Maintenance ordering and daily detail color/approval fixture\n";
$request=$requestFor('/hr/attendance/import');
$connection->pretend(function()use($request,$checkHtml){$checkHtml((new AttendanceImportController())->form($request)->render(),'Attendance Management System');});
echo "PASS: attendance import page\n";
$request=$requestFor('/hr/reports?employee_id=7');
$connection->pretend(function () use ($request, $checkHtml) {
    $html = (new HrReportsController())->index($request)->render();
    $checkHtml($html, 'Overtime Register');
    $dom = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
    requireCondition($dom->querySelector('.hr-reports a[href="'.route('crm.resource.index', 'leave_requests').'"]') === null, 'Leave Requests still appears as a report card');
    $panels = iterator_to_array($dom->querySelectorAll('.hr-reports-panel > h2'), false);
    requireCondition(array_map(fn ($panel) => $panel->id, $panels) === ['hr-reports-employee-summary', 'hr-reports-attendance-summary', 'hr-reports-alerts', 'hr-reports-additional'], 'HR report sections are out of order');
    $cardNames = static fn ($panel) => array_map(fn ($card) => trim($card->textContent), iterator_to_array($panel->parentNode->querySelectorAll('.hr-reports-link strong'), false));
    requireCondition($cardNames($panels[0]) === ['Employee Details', 'Employee Listing', 'Job Performance Details'], 'The Employee Summary must include Job Performance Details');
    requireCondition($cardNames($panels[1]) === ['Attendance Summary', 'Attendance Details', 'Daily Attendance', 'Overtime Register', 'Overtime Summary', 'Short Visit Register', 'Short Visit Summary', 'Short Visit Approvals', 'Leave Summary', 'Leave Request Approval'], 'Attendance Summary must include the registers, summaries and approvals');
    requireCondition($dom->querySelector('.hr-reports a[href="'.route('crm.hr.overview').'"], .hr-reports a[href="'.route('crm.hr.reports.document-expiry').'"]') === null, 'Expiry cards must be removed from the center');
    requireCondition(!str_contains($html, 'Attendance Summary According to Colors'), 'The separate colour report card must be removed');
    requireCondition($panels[1]->parentNode->querySelector('a[href="'.route('crm.hr.leave-approval.index').'"]') !== null, 'The leave approval link belongs in Attendance Summary');
});
echo "PASS: HR report center\n";
// Verify the shared HR navigation on actual attendance and report routes.
foreach ([
    '/hr/attendance?date=2026-12-03' => fn($request)=>app(AttendanceManagementController::class)->index($request),
    '/hr/reports/attendance-summary?month=2026-12' => fn($request)=>(new AttendanceMonthlyController())->index($request),
    '/hr/reports/daily-attendance?date=2026-12-03' => fn($request)=>(new HrReportsController())->attendanceDetails($request),
    '/hr/reports' => fn($request)=>(new HrReportsController())->index($request),
    '/hr/leave-request-approval' => fn($request)=>(new LeaveRequestApprovalController())->index($request),
    '/hr/workflow/approvals?kind=short&state=pending' => fn($request)=>(new RemsHrController())->index($request, 'approvals'),
] as $uri=>$render) {
    $request=$requestFor($uri);
    $connection->pretend(function()use($request,$render){
        $html=$render($request)->render();
        preg_match('~<section[^>]*id="nav-panel-hr"[^>]*>(.*?)</section>~s',$html,$panel);
        requireCondition(isset($panel[1]), 'HR navigation panel missing');
        preg_match_all('~<a class="department-panel-link [^"]*"[^>]+href="([^"]+)"~', $panel[1], $links);
        requireCondition($links[1] === [route('crm.resource.index', 'employees'), route('crm.hr.attendance.index'), route('crm.hr.reports.index'), route('crm.resource.index', 'leave_requests')], 'Leave Request Approval must be reached through the Reports link');
        if ($request->routeIs('crm.hr.leave-approval.index')) {
            $dom = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
            requireCondition($dom->querySelector('#nav-panel-hr a[aria-current="page"]')?->getAttribute('href') === route('crm.hr.reports.index'), 'Reports must be active on the approval queue');
            requireCondition($dom->querySelector('form.leave-approval-filters select option[selected]')?->getAttribute('value') === 'requested', 'New requests must be the default approval filter');
        }
        if ($request->routeIs('crm.hr.reports.attendance-summary', 'crm.hr.workflow')) {
            $dom = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
            requireCondition($dom->querySelector('#nav-panel-hr a[aria-current="page"]')?->getAttribute('href') === route('crm.hr.reports.index'), 'Reports must be active on the attendance register and short visit approvals');
        }
        foreach(['short-visits','overtime','approvals'] as $page) requireCondition(!str_contains($panel[1],route('crm.hr.workflow',$page)),'Unexpected HR workflow navigation');
    });
}
echo "PASS: HR navigation order on attendance and reports pages\n";
$request=$requestFor('/hr/leave-request-approval');
$connection->pretend(function() use ($request, $leave, $person) {
    $data=(new LeaveRequestApprovalController())->index($request)->getData();
    $data['items']=new LengthAwarePaginator([$leave], 1, 25, 1);
    $data['dialogs']=collect([$leave]);
    $data['profiles']=collect([$person->id => (object) ((array) $person + ['deleted_at' => null])]);
    $html=view('crm.hr.leave-approval.index', $data)->render();
    $dom=\Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $trigger=$dom->querySelector('button[command="show-modal"]');
    $dialog=$trigger ? $dom->getElementById($trigger->getAttribute('commandfor')) : null;
    requireCondition($dialog !== null && $dialog->tagName === 'DIALOG', 'Review must open an in-page dialog');
    requireCondition($dialog->querySelectorAll('input[type="date"]')->length === 2 && $dialog->querySelectorAll('textarea[name="review_remarks"]')->length === 1, 'The dialog needs one date range and one note');
    requireCondition(str_contains($dialog->textContent, '03-12-2026') && $dialog->querySelector('input[name="start_date"]')->getAttribute('value') === '2026-12-03', 'Readable dates should use day-month-year while native fields retain the submitted value');
    $decisions=array_map(fn ($button) => $button->getAttribute('value'), iterator_to_array($dialog->querySelectorAll('button[name="decision"]'), false));
    requireCondition($decisions === ['approved', 'rejected', 'cancelled'], 'The pending review form must submit the note with one of the three decisions');
    requireCondition(trim($dom->querySelector('thead th')->textContent) === 'Staff ID' && trim($dom->querySelector('tbody td')->textContent) === $person->employee_code, 'The approval queue must show the staff code');
});
echo "PASS: leave approval popup and staff code\n";
// Fingerprint imports must preserve direction, including partial days and repeat fetches.
$groups=[];
foreach(['2026-12-03 18:00:00','2026-12-03 08:30:00','2026-12-03 08:30:00'] as $timestamp)AttendancePunchNormalizer::collect($groups,'0007',$timestamp,'2026-12-01','2026-12-07');
AttendancePunchNormalizer::collect($groups,'0008','2026-12-03 08:40:00.000','2026-12-01','2026-12-07');
AttendancePunchNormalizer::collect($groups,'0008','2026-12-03 08:41:00','2026-12-01','2026-12-07');
AttendancePunchNormalizer::collect($groups,'0008','2026-12-03 09:00:00','2026-12-01','2026-12-07');
AttendancePunchNormalizer::collect($groups,'0009','2026-11-30 08:00:00','2026-12-01','2026-12-07');
AttendancePunchNormalizer::collect($groups,'0010','2026-12-03 18:45:00','2026-12-01','2026-12-07');
$days=AttendancePunchNormalizer::days($groups);
requireCondition(count($days)===3 && $days[0]['code']==='0007' && $days[0]['check_in']==='08:30:00' && $days[0]['check_out']==='18:00:00' && $days[1]['check_out']===null && $days[2]['check_in']===null && $days[2]['check_out']==='18:45:00','Punch normalization failed');
$tagged = [];
AttendancePunchNormalizer::collect($tagged,'0011','2026-12-03 11:30:00','2026-12-01','2026-12-07','O');
AttendancePunchNormalizer::collect($tagged,'0012','2026-12-03 13:30:00','2026-12-01','2026-12-07','I');
[$outOnly, $inOnly] = AttendancePunchNormalizer::days($tagged);
requireCondition($outOnly['check_in'] === null && $outOnly['check_out'] === '11:30:00' && $inOnly['check_in'] === '13:30:00' && $inOnly['check_out'] === null, 'Tagged direction lost');
$manual = (object) ['check_in'=>'08:57:00', 'check_out'=>null, 'source'=>'hr_edit_auto', 'status'=>'late'];
requireCondition(AttendancePunchNormalizer::changes(['check_in'=>'08:00:00', 'check_out'=>'18:30:00'], $manual, 'biometric_device') === ['check_out'=>'18:30:00'], 'Sync overwrote a manual arrival');
$synced = (object) ['check_in'=>'08:36:00', 'check_out'=>'18:00:00', 'source'=>'biometric_device', 'status'=>'present'];
requireCondition(AttendancePunchNormalizer::changes(['check_in'=>null, 'check_out'=>'18:30:00'], $synced, 'biometric_device') === ['check_out'=>'18:30:00'], 'Departure-only sync changed arrival');
$lateCell = ['status'=>'late', 'source'=>'hr_edit_auto', 'effective_in'=>'08:57:00', 'effective_out'=>null, 'late_in'=>true, 'early_out'=>false, 'adjustments'=>[], 'code'=>'L'];
$punchView = ['cell'=>$lateCell, 'compact'=>false, 't'=>fn ($en, $ar) => $en];
$in = view('crm.hr.attendance-punch', $punchView + ['punch'=>'in'])->render();
$out = view('crm.hr.attendance-punch', $punchView + ['punch'=>'out'])->render();
requireCondition(str_contains($in, 'data-attendance-type="late"') && !str_contains($out, 'data-attendance-type="late"') && str_contains($out, '—'), 'Late arrival appeared in Time Out');
try{AttendancePunchNormalizer::collect($groups,'X','2026-02-31 08:00:00','2026-12-01','2026-12-07');throw new LogicException('Accepted invalid date');}catch(UnexpectedValueException $e){}
echo "PASS: attendance source normalization, duplicate punches, partial punch and invalid date\n";
// Route names, methods and optional IDs must actually match the controller routes.
foreach([['POST','/hr/short-visits','crm.hr.visits.save'],['POST','/hr/short-visits/11','crm.hr.visits.save'],['POST','/hr/overtime','crm.hr.overtime.save'],['DELETE','/hr/overtime/11','crm.hr.overtime.delete'],['POST','/hr/financial-applications/payment-plan','crm.hr.financial.save'],['POST','/hr/approvals/short/11','crm.hr.approvals.review'],['POST','/hr/attendance/system/sync','crm.hr.attendance.system.sync']] as [$method,$uri,$expected]){
    $route=$app['router']->getRoutes()->match(\Illuminate\Http\Request::create($uri,$method));requireCondition($route->getName()===$expected,'Route mismatch: '.$uri);
}
echo "PASS: 7 HR mutation route matches\n";
echo "HR offline checks passed. Live MySQL CRUD, ODBC and device testing still required.\n";
// Compile the new migration against the MySQL grammar without executing it.
$ddl=$connection->pretend(function(){
    $migration=require dirname(__DIR__).'/database/migrations/2026_12_07_100000_create_rems_hr_workflows.php';
    $migration->up();
});
$sql=implode("\n",array_column($ddl,'query'));
foreach(['hr_short_visits','hr_overtime','hr_financial_applications','company_branch','height_cm'] as $needle)requireCondition(str_contains($sql,$needle),'Missing migration SQL: '.$needle);
echo "PASS: new HR migration compiles to MySQL DDL (not executed)\n";
