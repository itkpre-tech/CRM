<?php
/** Actual Laravel Blade/compiler and controller rendering; database calls are simulated. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';

use App\Http\Controllers\CallCenterController;
use App\Http\Controllers\InquiryController;
use App\Support\CallCenter as CC;
use App\Support\PbxCsv;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use App\Models\User;

$cc=new CallCenterController();
$fixture=(object)['id'=>3,'reference'=>'INQ-000003','client_name'=>'Fixture client','client_phone'=>'0500000000','client_email'=>'fixture@example.test','contact_id'=>2,'lead_id'=>5,'interested_unit_id'=>null,'employee_name'=>'Fixture consultant','agent_name'=>'Fixture consultant','assigned_employee_id'=>7,'department'=>'leasing','status'=>'assigned','source'=>'phone','priority'=>'normal','budget'=>null,'requirements'=>'Fixture requirements','next_follow_up'=>null,'created_at'=>'2026-01-01 08:00:00','consultant_at'=>'2026-01-02 10:00:00','crm_first_at'=>'2026-01-03 12:00:00','manager_at'=>null,'crm_second_at'=>null];
foreach(CC::PAGES as $page=>$label){
    $req=$requestFor('/call-center/'.$page.($page==='followups'?'?stage=crm_second&state=due':''));
    $connection->pretend(function()use($cc,$req,$page,$label,$fixture,$paginator,$checkHtml){
        $view=$cc->index($req,$page);$checkHtml($view->render(),$label);$data=$view->getData();
        if(in_array($page,['extensions','reports'],true)){
            $row=(object)array_fill_keys(array_keys($data['columns']),'Fixture value');
            $data['rows']=$paginator([$row]);
            if($page==='extensions')$data['totals']=(object)['total'=>1,'inbound'=>1,'outbound'=>0,'missed'=>0,'charge'=>0];
            $checkHtml(view('crm.call-center.index',$data)->render(),'Fixture value');
        }else{
            $data['rows']=$paginator([$fixture]);$data['agents']=['leasing'=>[['id'=>7,'name'=>'Fixture consultant']],'selling'=>[]];
            $checkHtml(view('crm.call-center.index',$data)->render(),'Fixture client');
        }
    });
    echo "PASS: Call Centre $page (controller, empty/populated view)\n";
}
foreach(CC::REPORTS as $type=>$label){
    $req=$requestFor('/call-center/reports?report='.$type.'&from=2026-01-01&to=2026-12-31'.($type==='custom'?'&fields[]=reference&fields[]=client':''));
    $connection->pretend(function()use($cc,$req,$type,$label,$paginator,$checkHtml){
        $view=$cc->index($req,'reports');$data=$view->getData();$checkHtml($view->render(),$label);
        $data['rows']=$paginator([(object)array_fill_keys(array_keys($data['columns']),'Report fixture')]);
        $checkHtml(view('crm.call-center.index',$data)->render(),'Report fixture');
        if($type==='custom')requireCondition(array_keys($data['columns'])===['reference','client'],'Custom field selection failed');
    });
    echo "PASS: Call Centre report $type\n";
}
$req=$requestFor('/inquiries');
$connection->pretend(function()use($req,$fixture,$paginator,$checkHtml){
    $view=(new InquiryController())->index($req);$data=$view->getData();$checkHtml($view->render(),'Call Centre Inquiries');
    $data['list']=$paginator([$fixture]);$checkHtml(view('crm.inquiries.index',$data)->render(),'Fixture client');
});
$req=$requestFor('/inquiries/create');
$connection->pretend(function()use($req,$checkHtml){$checkHtml((new InquiryController())->create($req)->render(),'Inquiry type');});
$req=$requestFor('/inquiries/3');
$connection->pretend(function()use($fixture,$checkHtml){
    $review=(object)['stage'=>'crm_first','note'=>'First review fixture','rating'=>4,'updated_at'=>'2026-01-03'];
    $data=['q'=>$fixture,'history'=>collect(),'canAssign'=>true,'canUpdate'=>true,'agents'=>['leasing'=>[],'selling'=>[]],'unit'=>null,'reviews'=>collect(['crm_first'=>$review]),'reviewStages'=>array_keys(CC::STAGES),'canCommunicate'=>true,'messages'=>collect([(object)['channel'=>'sms','recipient'=>'971500000000','status'=>'accepted','created_at'=>'2026-01-03']])];
    $html=view('crm.inquiries.show',$data)->render();$checkHtml($html,'First review fixture');$checkHtml($html,'Send Email / SMS');$checkHtml($html,'Save CRM — 15th day');
    $checkHtml(view('crm.call-center.edit',['item'=>$fixture,'sources'=>['phone','website']])->render(),'Edit inquiry');
});
echo "PASS: intake index/create and populated inquiry detail/edit/review/message views\n";
// Strict CSV format, leading zero identifiers, duplicate rejection, invalid calendar date and decimal bounds.
$csv=implode(',',PbxCsv::HEADERS)."\nPBX-0001,001,Example,IT,2026-12-01 09:30:00,inbound,0500000000,120,1.2\n";
$parse=static function(string $s){$h=fopen('php://memory','r+');fwrite($h,$s);rewind($h);try{return PbxCsv::parse($h);}finally{fclose($h);}};
$rows=$parse($csv);requireCondition(count($rows)===1 && $rows[0]['extension']==='001' && $rows[0]['duration_seconds']===120 && $rows[0]['charge']==='1.20','PBX parse mismatch');
requireCondition($rows[0]['fingerprint']===$parse($csv)[0]['fingerprint'],'Unstable fingerprint');
foreach([str_replace('2026-12-01','2026-02-31',$csv),$csv.explode("\n",$csv)[1]."\n",str_replace('inbound','missed',$csv),str_replace('1.2','-1.2',$csv),str_replace('duration_seconds','duration',$csv)] as $bad){try{$parse($bad);throw new LogicException('Accepted invalid PBX file');}catch(UnexpectedValueException $e){}}
requireCondition(CC::csvCell('=1+1')==="'=1+1" && CC::csvCell('  @SUM(A1)')==="'  @SUM(A1)" && CC::csvCell('0001')==='0001','CSV injection guard');
requireCondition(CC::dueAt($fixture,'crm_first')->toDateString()==='2026-01-03' && CC::dueAt($fixture,'crm_second')->toDateString()==='2026-01-16','Follow-up offsets');
echo "PASS: PBX parser, invalid data, repeat fingerprints, CSV injection guard and review dates\n";
// Server-side permission and scoped-query checks with actual User class.
$viewer=new User(['name'=>'Viewer','role'=>'viewer','active'=>true,'modules'=>['call_center']]);$viewer->id=9;
requireCondition($viewer->canPermission('call_center.inquiries_view')&&!$viewer->canPermission('call_center.inquiries_followup')&&!$viewer->canPermission('call_center.pbx_view'),'Read-only legacy role can mutate');
$consultant=new User(['name'=>'Consultant','role'=>'staff','active'=>true,'modules'=>['leasing'],'employee_id'=>7]);$consultant->id=10;
$req=Request::create('/inquiries');$req->setUserResolver(fn()=>$consultant);
$q=(new InquiryController())->scope($req);
requireCondition(str_contains($q->toSql(),'assigned_employee_id') && $q->getBindings()===[7,'leasing'],'Consultant scope is not private');
requireCondition(CC::stagesFor($consultant,$fixture)===['consultant'],'Consultant stage permissions');
$other=clone $fixture;$other->assigned_employee_id=8;
requireCondition(CC::stagesFor($consultant,$other)===[],'Unassigned consultant can review');
foreach([['GET','/call-center/extensions','crm.call-center.index'],['POST','/call-center/transfers','crm.call-center.transfer'],['POST','/call-center/extensions/import','crm.call-center.pbx.import'],['POST','/call-center/inquiries/3/review/crm_first','crm.call-center.review'],['POST','/call-center/inquiries/3/message','crm.call-center.message'],['GET','/inquiries/3/edit','crm.inquiries.edit'],['PUT','/inquiries/3','crm.inquiries.update']] as [$method,$uri,$name]){
    requireCondition($app['router']->getRoutes()->match(Request::create($uri,$method))->getName()===$name,'Route mismatch: '.$uri);
}
$ddl=$connection->pretend(function(){(require dirname(__DIR__).'/database/migrations/2026_12_07_110000_create_rems_call_center.php')->up();});
$sql=implode("\n",array_column($ddl,'query'));
foreach(['crm_call_reviews','crm_pbx_calls','crm_call_messages','inquiry_type'] as $needle)requireCondition(str_contains($sql,$needle),'Missing migration DDL: '.$needle);
echo "PASS: legacy viewer permissions, private consultant scope, stage authorization, 7 route matches and MySQL DDL compilation\n";
echo "Call Centre offline regression checks passed. Actual CRUD, SMTP/SMS and PBX data still need local integration testing.\n";
