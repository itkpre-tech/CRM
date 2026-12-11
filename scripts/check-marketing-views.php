<?php
/** Offline Marketing regression using actual Laravel compiler and simulated database queries. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';

use App\Http\Controllers\MarketingController;
use App\Http\Controllers\CallCenterController;
use App\Models\User;
use App\Support\Marketing as M;
use App\Support\CallCenter as CC;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;

$mk=new MarketingController();
$makeRecord=static function(string $page):object{
    $values=['id'=>123,'created_at'=>'2026-12-01 09:00:00'];
    foreach(M::fields($page) as $key=>$field)$values[$key]=match($field[1]){'relation'=>11,'select'=>$field[3][0],'money'=>'1250.00','date'=>'2026-12-01','checkbox'=>1,default=>'Marketing fixture'};
    $values['end_date']='2026-12-31';return (object)$values;
};
foreach(M::PAGES as $page=>$title){
    $r=$requestFor('/marketing/'.$page);
    $connection->pretend(function()use($mk,$r,$page,$title,$checkHtml,$paginator,$makeRecord){
        $v=$mk->index($r,$page);$checkHtml($v->render(),$title);$data=$v->getData();
        $data['rows']=$paginator([$makeRecord($data['target'])]);$html=view('crm.marketing.index',$data)->render();$checkHtml($html,'123');
    });
    if($page!=='reports'){
        $r=$requestFor('/marketing/'.$page.'/create');
        $connection->pretend(function()use($mk,$r,$page,$title,$checkHtml,$makeRecord){
            $v=$mk->form($r,$page);$checkHtml($v->render(),'Add '.$title);
            $data=$v->getData();$data['record']=$makeRecord($page);$data['title']='Edit '.$title;
            foreach($data['refs'] as $key=>$options)$data['refs'][$key]=collect([(object)['id'=>11,'label'=>'Linked fixture']]);
            $checkHtml(view('crm.marketing.form',$data)->render(),'Edit '.$title);
        });
        $r=$requestFor('/marketing/'.$page.'/123');
        $connection->pretend(function()use($page,$title,$makeRecord,$checkHtml){
            $fields=M::fields($page);$record=$makeRecord($page);$refs=[];
            foreach($fields as $key=>$field)if($field[1]==='relation')$refs[$key]=collect([(object)['id'=>11,'label'=>'Linked fixture']]);
            $plans=collect([(object)['id'=>9,'description'=>'Plan fixture']]);
            $installments=collect([9=>collect([(object)['id'=>8,'description'=>'Installment fixture','days'=>30,'amount'=>'50.00','commission'=>'2.00','amount_mode'=>'percent','commission_mode'=>'fixed']])]);
            $witnesses=collect([(object)['id'=>3,'name'=>'Witness fixture','passport_no'=>'encrypted-fixture','passport_expiry'=>'2027-01-01','employer'=>'Employer fixture','description'=>'Remarks']]);
            $children=$properties=collect([(object)['id'=>12,'reference'=>'MKT-1','title'=>'Property fixture']]);
            $prices=collect([(object)['created_at'=>'2026-12-01','price'=>'1250.00']]);
            $images=collect([(object)['id'=>23,'original_name'=>'Fixture image.jpg']]);
            $activities=collect([(object)['id'=>14,'activity_type'=>'advertising','activity_date'=>'2026-12-01','subject'=>'Ad fixture','notes'=>'Test','cost'=>'20.00','execution_status'=>'planned']]);
            $attributes=collect([(object)['id'=>1,'kind'=>$page==='contacts'?'phone':'facing','label'=>'Attribute fixture','value'=>'Fixture value','remarks'=>'Test']]);$delivery=null;
            if($page==='direct'){$record->activity_type='email';$record->execution_status='planned';}
            $html=view('crm.marketing.show',compact('page','title','record','fields','refs','plans','installments','witnesses','children','prices','images','properties','activities','attributes','delivery'))->render();
            $checkHtml($html,'Record details');
            if($page==='developer-contracts')$checkHtml($html,'Installment fixture');
            if(M::isContract($page)){$checkHtml($html,'Witness fixture');requireCondition(!str_contains($html,'encrypted-fixture'),'Witness passport ciphertext exposed');}
            if($page==='contacts'||$page==='properties')$checkHtml($html,'Attribute fixture');
            if($page==='direct'){$checkHtml($html,'Send EMAIL once');$delivery=(object)['status'=>'unknown','channel'=>'email','created_at'=>'2026-12-01'];$html=view('crm.marketing.show',compact('page','title','record','fields','refs','plans','installments','witnesses','children','prices','images','properties','activities','attributes','delivery'))->render();requireCondition(!str_contains($html,'Send EMAIL once'),'Duplicate send action');$checkHtml($html,'Unknown');}
        });
    }
    echo "PASS: Marketing $page (controller list, empty/populated view".($page==='reports'?'':', create/edit/detail templates').")\n";
}
foreach(M::REPORTS as $key=>$label){
    $r=$requestFor('/marketing/reports?report='.$key.'&from=2026-01-01&to=2026-12-31');
    $connection->pretend(function()use($mk,$r,$label,$key,$checkHtml,$paginator,$makeRecord){$v=$mk->index($r,'reports');$data=$v->getData();$checkHtml($v->render(),$label);$data['rows']=$paginator([$makeRecord($key)]);$checkHtml(view('crm.marketing.index',$data)->render(),'123');});
    echo "PASS: Marketing report $key\n";
}
foreach(CC::REPORTS as $type=>$label){
    $r=$requestFor('/marketing/call-reports?report='.$type);
    $shared=$connection->pretend(function()use($mk,$r,$checkHtml,$label){$v=$mk->callReports($r);$html=$v->render();$checkHtml($html,$label);$checkHtml($html,'MARKETING / SHARED CALL CENTRE REPORTS');requireCondition(str_contains($html,'/marketing/call-reports'),'Shared report lost its route');});
    $r=$requestFor('/call-center/reports?report='.$type);
    $original=$connection->pretend(fn()=>(new CallCenterController())->index($r,'reports'));
    // Compare actual query and bindings before view-rendering queries (navigation/alerts).
    requireCondition($shared[0]['query']===$original[0]['query'],'Shared report query differs: '.$type);
    echo "PASS: shared Call Centre report $type\n";
}
// Real Laravel validation, without database-based existence checks.
$method=new ReflectionMethod($mk,'rules');$rules=$method->invoke($mk,'developer-contracts');
$valid=['contact_id'=>1,'property_id'=>2,'contract_date'=>'2026-12-01','start_date'=>'2026-12-01','end_date'=>'2026-12-31','commission_type'=>'Fixed','contract_type'=>'Development'];
requireCondition(Validator::make($valid,$rules)->passes(),'Valid contract rejected');
requireCondition(Validator::make(array_replace($valid,['end_date'=>'2026-02-31']),$rules)->fails(),'Invalid date accepted');
$rules=$method->invoke($mk,'properties');$valid=['reference'=>'M-1','title'=>'Test','owner_contact_id'=>1,'property_type'=>'residential','status'=>'available','marketing_availability_for'=>'sale','asking_price'=>'200.10'];
requireCondition(Validator::make($valid,$rules)->passes(),'Valid property rejected');
requireCondition(Validator::make(array_replace($valid,['asking_price'=>'-2']),$rules)->fails(),'Negative price accepted');
requireCondition(Validator::make(array_replace($valid,['asking_price'=>'200.123']),$rules)->fails(),'Excess precision accepted');
$decimal=new ReflectionMethod($mk,'decimalKey');requireCondition($decimal->invoke($mk,'1250.00')===$decimal->invoke($mk,'1250'),'Price normalization');
$viewer=new User(['name'=>'Marketing viewer','role'=>'viewer','active'=>true,'modules'=>['marketing']]);$viewer->id=88;
requireCondition(M::can($viewer,'contacts')&&!M::can($viewer,'contacts','edit')&&!$viewer->canPermission('marketing.send'),'Viewer can write or send');
$staff=new User(['name'=>'Marketing staff','role'=>'staff','active'=>true,'modules'=>['marketing']]);$staff->id=89;
requireCondition(M::can($staff,'contacts','create')&&!$staff->canPermission('marketing.send'),'Implicit external send granted');
$r=Request::create('/marketing/call-reports');$r->setUserResolver(fn()=>$staff);
try{$mk->callReports($r);throw new LogicException('Marketing permission alone granted private Call Centre reports');}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Unexpected permission error');}
foreach([['GET','/marketing/contacts','crm.marketing.index'],['POST','/marketing/contacts','crm.marketing.store'],['PUT','/marketing/properties/4','crm.marketing.update'],['POST','/marketing/developer-contracts/1/details/plan','crm.marketing.child.store'],['PUT','/marketing/developer-contracts/1/details/installment/2','crm.marketing.child.change'],['DELETE','/marketing/properties/4/images/2','crm.marketing.image.delete'],['POST','/marketing/direct/7/send','crm.marketing.send'],['GET','/marketing/call-reports','crm.marketing.call-reports'],['POST','/marketing/contacts/7/attributes','crm.marketing.attribute.store']] as [$verb,$path,$expected])requireCondition($app['router']->getRoutes()->match(Request::create($path,$verb))->getName()===$expected,'Route mismatch '.$path);
$ddl=$connection->pretend(function(){(require dirname(__DIR__).'/database/migrations/2026_12_07_120000_create_rems_marketing.php')->up();});
$sql=implode("\n",array_column($ddl,'query'));
foreach(['marketing_contracts','marketing_contract_plans','marketing_contract_installments','marketing_contract_witnesses','marketing_property_prices','marketing_property_images','marketing_contact_details','marketing_property_attributes','marketing_delivery_attempts','marketing_managed','execution_status'] as $needle)requireCondition(str_contains($sql,$needle),'Missing migration SQL: '.$needle);
echo "PASS: input validation, money normalization, permission isolation, route matches and MySQL DDL compilation\n";
echo "Marketing offline regression checks passed. Live database transactions, uploads and delivery still need local integration testing.\n";
