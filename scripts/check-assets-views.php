<?php
/** Offline tests: actual Laravel compiler, routing, validation and query construction. No live DB writes. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';
use App\Http\Controllers\AssetsController;
use App\Http\Controllers\CallCenterController;
use App\Http\Controllers\ResourceController;
use App\Models\User;
use App\Support\Assets as A;
use App\Support\CallCenter as CC;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;

$controller=new AssetsController();
$fixture=static function(string $tab):object {
    $fields=A::fields($tab);$data=['id'=>37,'status'=>'active','photo_path'=>'asset-photos/fixture.jpg','assigned_employee_id'=>11,'employee_name'=>'Fixture Employee','employee_department'=>'IT','asset_name'=>'Fixture Asset','asset_reference'=>'TEST-ASSET','group_name'=>'Equipment','brand_name'=>'Brand','detail_name'=>'Detail','insurer_name'=>'Insurer','invoice_reference'=>'INV-37','returned_on'=>null,'legacy'=>0,'amount'=>'50.00'];
    foreach($fields as $key=>$spec){$data[$key]=match($spec[1]){'relation'=>11,'checkbox'=>1,'select'=>$spec[3][0],'date'=>'2026-12-01','integer'=>2,'money'=>'25.00',default=>'Fixture '.$key};}
    if($tab==='issuances')$data['status']='issued';if(in_array($tab,['registrations','insurance'],true))$data['expiry_date']='2027-01-01';return (object)$data;
};
foreach(A::TABS as $page=>$tabs){foreach($tabs as $tab=>$label){
    $r=$requestFor('/assets/'.$page.'?tab='.$tab);
    $connection->pretend(function()use($r,$controller,$page,$tab,$label,$checkHtml,$fixture,$paginator){
        $view=$controller->index($r,$page);$checkHtml($view->render(),$label);$data=$view->getData();$data['rows']=$paginator([$fixture($data['target'])]);
        $checkHtml(view('crm.assets.index',$data)->render(),'37');
        if($page!=='reports'){
            $data['edit']=$fixture($data['target']);foreach($data['refs'] as $key=>$options)$data['refs'][$key]=collect([(object)['id'=>11,'label'=>'Fixture reference','department'=>'IT','company_branch'=>'Dubai']]);
            $checkHtml(view('crm.assets.index',$data)->render(),'Edit record #37');
            if(in_array($tab,['issuances','disposals','registrations','insurance'],true)){$data['edit']->status='inactive';$checkHtml(view('crm.assets.index',$data)->render(),'cannot be edited here');}
        }
    });
    echo "PASS: $page / $tab (empty/populated".($page==='reports'?'':', edit').")\n";
}}
foreach(CC::REPORTS as $key=>$label){
    $r=$requestFor('/assets/call-reports?report='.$key);
    $actual=$connection->pretend(function()use($r,$controller,$label,$checkHtml){$html=$controller->callReports($r)->render();$checkHtml($html,$label);$checkHtml($html,'ASSETS / SHARED CALL CENTRE REPORTS');requireCondition(str_contains($html,'/assets/call-reports'),'Shared report route missing');});
    $r=$requestFor('/call-center/reports?report='.$key);$original=$connection->pretend(fn()=>(new CallCenterController())->index($r,'reports'));
    requireCondition($actual[0]['query']===$original[0]['query'] && $actual[0]['bindings']===$original[0]['bindings'],'Shared report differs: '.$key);echo "PASS: shared report $key\n";
}
$rules=new ReflectionMethod($controller,'rules');
$valid=['asset_id'=>1,'start_date'=>'2026-01-01','expiry_date'=>'2026-12-31','insurer_id'=>1,'insured_amount'=>'25.01'];
requireCondition(Validator::make($valid,$rules->invoke($controller,'insurance'))->passes(),'Valid insurance rejected');
requireCondition(Validator::make(array_replace($valid,['expiry_date'=>'2025-12-31']),$rules->invoke($controller,'insurance'))->fails(),'Reversed expiry accepted');
requireCondition(Validator::make(array_replace($valid,['insured_amount'=>'-1']),$rules->invoke($controller,'insurance'))->fails(),'Negative insurance accepted');
requireCondition(Validator::make(array_replace($valid,['insured_amount'=>'2.005']),$rules->invoke($controller,'insurance'))->fails(),'Excess precision accepted');
requireCondition(Validator::make(['invoice_id'=>1,'cost_type'=>'Repair','quantity'=>0,'unit_price'=>'1.00'],$rules->invoke($controller,'lines'))->fails(),'Zero quantity accepted');
requireCondition(A::decimal(3*A::cents('12.05'))==='36.15','Money calculation incorrect');
requireCondition(A::decimal(A::cents('999999999999.99'))==='999999999999.99','Money boundary incorrect');
$viewer=new User(['name'=>'Viewer','role'=>'viewer','active'=>true,'modules'=>['assets']]);$viewer->id=72;
requireCondition(A::can($viewer)&&!A::can($viewer,'edit')&&!A::can($viewer,'create'),'Viewer mutation access');
$r=Request::create('/assets/issuance/issuances','POST');$r->setUserResolver(fn()=>$viewer);
try{$controller->save($r,'issuance','issuances');throw new LogicException('Viewer could write');}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Unexpected denial');}
$r=Request::create('/assets/call-reports');$r->setUserResolver(fn()=>$viewer);
try{$controller->callReports($r);throw new LogicException('Asset viewer could see private call reports');}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Unexpected shared denial');}
foreach([['GET','/assets/management','crm.assets.index'],['POST','/assets/issuance/issuances','crm.assets.store'],['PUT','/assets/disposal/disposals/1','crm.assets.update'],['POST','/assets/issuance/issuances/1/transition','crm.assets.transition'],['GET','/assets/photo/1','crm.assets.photo'],['POST','/assets/photo/1','crm.assets.photo'],['GET','/assets/call-reports','crm.assets.call-reports']] as [$method,$path,$name])requireCondition($app['router']->getRoutes()->match(Request::create($path,$method))->getName()===$name,'Route mismatch: '.$path);
foreach(['store','update','destroy'] as $method){$r=Request::create('/r/assets','POST');$r->setUserResolver(fn()=>$user);try{(new ResourceController())->$method($r,'assets',1);throw new LogicException('Legacy asset write bypass');}catch(HttpException $e){requireCondition($e->getStatusCode()===409,'Unexpected legacy write response');}}
$ddl=$connection->pretend(function(){(require dirname(__DIR__).'/database/migrations/2026_12_07_130000_create_rems_assets.php')->up();});$sql=implode("\n",array_column($ddl,'query'));
foreach(['asset_groups','asset_brands','asset_details','asset_issuances','asset_disposals','asset_insurers','asset_coverages','asset_invoices','asset_invoice_lines','detail_id','assigned_employee_id'] as $term)requireCondition(str_contains($sql,$term),'Migration SQL missing '.$term);
echo "PASS: validation, exact decimal arithmetic, permission isolation, legacy write protection, route matching, MySQL DDL and custody migration SQL compilation\n";
echo "Assets offline checks passed. Live database operations and uploads still require integration testing.\n";
