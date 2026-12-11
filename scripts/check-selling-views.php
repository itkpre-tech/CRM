<?php
/** Offline tests with installed Laravel; dummy PDO does not execute real SQL. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';
use App\Http\Controllers\SellingController;
use App\Http\Controllers\CallCenterController;
use App\Support\Selling as S;
use App\Support\CallCenter;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;
$c=new SellingController();
foreach(['clients','properties'] as $page){
    $r=$requestFor('/selling/'.$page);
    $connection->pretend(function()use($c,$r,$page,$checkHtml,$paginator){
        $v=$c->index($r,$page);$checkHtml($v->render(),S::PAGES[$page]);$d=$v->getData();
        $fixture=(object)['id'=>123,'name'=>'Fixture client','title'=>'Fixture property','reference'=>'FIXTURE-1','selling_active'=>true,'kind'=>'seller','phone'=>'12345','email'=>'fixture@example.test','property_type'=>'residential','asking_price'=>'50.00','selling_listing_status'=>'available'];
        $d['rows']=$paginator([$fixture]);$checkHtml(view('crm.selling.index',$d)->render(),$page==='clients'?'Fixture client':'Fixture property');
    });
    $r=$requestFor('/selling/'.$page.'/create');
    $connection->pretend(function()use($c,$r,$page,$checkHtml){$v=$c->form($r,$page);$checkHtml($v->render(),$page==='clients'?'Add client':'Add property');
        $d=$v->getData();$record=(object)['id'=>123];foreach(S::fields($page) as $key=>$f)$record->$key=$f[1]==='checkbox'?false:($f[1]==='relation'?1:null);$record->name='Fixture client';$record->title='Fixture property';$d['record']=$record;$checkHtml(view('crm.selling.form',$d)->render(),'Save');
        $d=['page'=>$page,'title'=>'Fixture detail','record'=>$record,'fields'=>S::fields($page),'refs'=>$d['refs'],'details'=>collect([(object)['id'=>12,'kind'=>$page==='clients'?'phone':'facility','label'=>'Fixture extra','value'=>'Fixture value']]),'related'=>collect(),'prices'=>collect(),'images'=>collect(),'shared'=>false];
        $checkHtml(view('crm.selling.show',$d)->render(),'Fixture extra');
        if($page==='properties'){$d['shared']=true;$d['fields']=array_intersect_key($d['fields'],array_flip(['title','reference','asking_price']));$html=view('crm.selling.show',$d)->render();$checkHtml($html,'SHARED PROPERTY');requireCondition(!str_contains($html,'Fixture extra')&&!str_contains($html,'Record price'),'Shared property reveals private detail or edit action');}
    });echo "PASS: $page index, create, edit and detail rendering\n";
}
$r=$requestFor('/selling/properties?scope=shared');$connection->pretend(fn()=>$checkHtml($c->index($r,'properties')->render(),'Shared Property Listing'));
foreach(array_keys(CallCenter::REPORTS) as $report){
    $r=$requestFor('/selling/reports?report='.$report);$shared=$connection->pretend(fn()=>$checkHtml($c->reports($r)->render(),'SELLING / SHARED CALL CENTRE REPORTS'));
    $r=$requestFor('/call-center/reports?report='.$report);$original=$connection->pretend(fn()=>(new CallCenterController())->index($r,'reports'));
    requireCondition($shared[0]['query']===$original[0]['query']&&$shared[0]['bindings']===$original[0]['bindings'],'Report differs: '.$report);echo "PASS: shared report $report\n";
}
$viewer=new User(['role'=>'viewer','active'=>true,'modules'=>['selling']]);$viewer->id=99;
requireCondition(S::can($viewer,'clients')&&!S::can($viewer,'clients','edit')&&!S::manager($viewer)&&!S::can($viewer,'reports'),'Viewer permissions incorrect');
$staff=new User(['role'=>'staff','active'=>true,'modules'=>['selling']]);$staff->id=77;
$r=Request::create('/selling/clients');$r->setUserResolver(fn()=>$staff);
$m=new ReflectionMethod($c,'owned');$q=$m->invoke($c,$r,'clients');requireCondition(str_contains($q->toSql(),'selling_consultant_id')&&in_array(77,$q->getBindings(),true),'Consultant scope missing');
try{$c->reports($r);throw new LogicException('Selling alone grants Call Centre reports');}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Wrong denial status');}
$r=Request::create('/selling/clients','POST');$r->setUserResolver(fn()=>$viewer);try{$c->save($r,'clients');throw new LogicException('Viewer can write');}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Wrong write denial');}
$r=$requestFor('/selling/properties/create');$rules=(new ReflectionMethod($c,'rules'))->invoke($c,'properties');
$valid=['reference'=>'TEST-1','title'=>'Test','owner_contact_id'=>1,'property_type'=>'residential','asking_price'=>'100.01','selling_availability_for'=>'sale','selling_listing_status'=>'available'];
requireCondition(Validator::make($valid,$rules)->passes(),'Valid listing rejected');requireCondition(Validator::make(array_replace($valid,['asking_price'=>'-1']),$rules)->fails(),'Negative price accepted');
$m=new ReflectionMethod($c,'cents');requireCondition($m->invoke($c,'100.01')===10001,'Incorrect monetary precision');try{$m->invoke($c,'1.001');throw new LogicException('Invalid money accepted');}catch(ValidationException $e){}
foreach([['GET','/selling/clients','index'],['GET','/selling/reports','reports'],['POST','/selling/properties','store'],['POST','/selling/clients/attach','attach'],['POST','/selling/clients/batch','batch'],['PUT','/selling/properties/1','update'],['POST','/selling/clients/1/details','detail.store'],['PUT','/selling/clients/1/details/2','detail.change'],['POST','/selling/properties/1/prices','price.store'],['GET','/selling/properties/1/images/2','image'],['DELETE','/selling/properties/1/images/2','image.delete']] as [$verb,$path,$name])requireCondition($app['router']->getRoutes()->match(Request::create($path,$verb))->getName()==='crm.selling.'.$name,'Route mismatch '.$path);
$ddl=$connection->pretend(fn()=>(require dirname(__DIR__).'/database/migrations/2026_12_07_160000_create_rems_selling.php')->up());$sql=implode("\n",array_column($ddl,'query'));foreach(['selling_consultant_id','selling_property_scope','selling_contact_details','selling_property_details','selling_property_prices','selling_property_images'] as $term)requireCondition(str_contains($sql,$term),'Missing DDL '.$term);
echo "PASS: permissions, consultant scoping, validation, monetary precision, routes and MySQL DDL compilation\n";
echo "Selling offline regression checks passed; live database writes and uploads require local testing.\n";
