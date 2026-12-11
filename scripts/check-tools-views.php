<?php
/** Offline Laravel compiler/controller/route tests. No live data, sends, uploads or writes. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';
use App\Http\Controllers\ToolsController;
use App\Http\Controllers\CallCenterController;
use App\Support\Tools as T;
use App\Support\CallCenter;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;

$c=new ToolsController();
foreach(T::PAGES as $page=>$label){
    if($page==='reports')continue;
    $r=$requestFor('/tools/'.$page);
    $connection->pretend(function()use($c,$r,$page,$label,$checkHtml,$paginator){
        $v=$c->index($r,$page);$checkHtml($v->render(),$label);$d=$v->getData();
        if($page==='web-mail'){
            $d['webmail']='https://mail.example.test/';$checkHtml(view('crm.tools.index',$d)->render(),'Open Web Mail');return;
        }
        $fixture=(object)['id'=>12,'kind'=>$page,'document_date'=>'2026-12-07','report_date'=>'2026-12-07','created_by'=>1,'title'=>'Fixture document','name'=>'Fixture client','reference'=>'FIXTURE-1','status'=>in_array($page,T::DOCS,true)?'draft':(in_array($page,T::CORRESPONDENCE,true)?'pending':'active'),'recipient'=>'Fixture recipient','recipient_number'=>'42','recipient_details'=>'Fixture address','document_type'=>'Fixture type','description'=>'Fixture description','body'=>'Fixture body','contact_id'=>1,'review_note'=>'Fixture review','due_at'=>'2026-12-07 12:00:00','completed_at'=>null,'starts_at'=>'2026-12-07 12:00:00','event_type'=>'Meeting','venue'=>'Fixture venue','priority'=>'normal','private'=>true,'phone'=>'0501234567','email'=>'fixture@example.test','custodian_id'=>1,'location'=>'Fixture location','property_type'=>'residential','asking_price'=>'150.00','created_at'=>'2026-12-07 10:00:00','recipient_type'=>'contact'];
        $d['rows']=$paginator([$fixture]);
        $d['users']=collect([(object)['id'=>1,'name'=>'Fixture user'],(object)['id'=>2,'name'=>'Other user']]);$d['departments']=collect(['IT']);$d['contacts']=collect([(object)['id'=>1,'name'=>'Fixture client','phone'=>'0501234567']]);$d['staff']=collect([(object)['id'=>2,'name'=>'Other user','department'=>'IT']]);
        if($page==='my-documents')$d['existing']=$paginator([(object)['id'=>1,'title'=>'Fixture existing','original_name'=>'example.pdf','created_at'=>'2026-12-07']]);
        if(str_ends_with($page,'transfer'))$d['history']=$paginator([(object)['record_id'=>12,'from_user_id'=>1,'to_user_id'=>2,'created_by'=>1,'reason'=>'Fixture reason','created_at'=>'2026-12-07']]);
        if($page==='planner')$d['calendar']=collect(['2026-12-07'=>2]);
        if($page==='sms'){$oldUrl=config('call_center.sms_url');$oldAck=config('call_center.sms_success');config(['call_center.sms_url'=>'https://sms.example.test/?n={number}&m={message}','call_center.sms_success'=>'OK']);}
        $checkHtml(view('crm.tools.index',$d)->render(),in_array($page,T::SEARCH,true)?($page[0]==='c'?'Fixture client':'FIXTURE-1'):($page==='sms'||$page==='reminders'?'Fixture body':'Fixture document'));
        if($page==='sms'){config(['call_center.sms_url'=>$oldUrl,'call_center.sms_success'=>$oldAck]);}
        if(!in_array($page,T::SEARCH,true)&&$page!=='sms'){$d['edit']=$fixture;$d['selected']=collect([2]);$checkHtml(view('crm.tools.index',$d)->render(),'Edit');$d['edit']=null;}
        if(in_array($page,T::DOCS,true)||in_array($page,T::CORRESPONDENCE,true)){
            $d['detail']=$fixture;$d['files']=collect([(object)['id'=>1,'original_name'=>'fixture.pdf','created_at'=>'2026-12-07']]);$d['recipients']=collect([(object)['user_id'=>1,'name'=>'Fixture user','recipient_type'=>'To','read_at'=>null]]);$checkHtml(view('crm.tools.index',$d)->render(),in_array($page,T::DOCS,true)?'Download fixture.pdf':'Fixture body');
            if(in_array($page,T::CORRESPONDENCE,true)){$fixture->created_by=2;$checkHtml(view('crm.tools.index',$d)->render(),'Save decision');$fixture->status='approved';$checkHtml(view('crm.tools.index',$d)->render(),'Mark as read');}
        }
    });echo "PASS: {$page} empty / populated rendering and applicable edit/detail forms\n";
}
foreach(array_keys(CallCenter::REPORTS) as $report){
    $r=$requestFor('/tools/reports?report='.$report);$shared=$connection->pretend(fn()=>$checkHtml($c->reports($r)->render(),'TOOLS / SHARED CALL CENTRE REPORTS'));
    $r=$requestFor('/call-center/reports?report='.$report);$original=$connection->pretend(fn()=>(new CallCenterController())->index($r,'reports'));
    requireCondition($shared[0]['query']===$original[0]['query']&&$shared[0]['bindings']===$original[0]['bindings'],'Report mismatch '.$report);echo "PASS: shared report $report\n";
}
$viewer=new User(['role'=>'viewer','active'=>true,'modules'=>['tools']]);$viewer->id=99;
requireCondition(T::can($viewer,'my-documents')&&!T::write($viewer,'my-documents')&&!T::can($viewer,'client-transfer')&&!T::can($viewer,'sms')&&!T::can($viewer,'medco-lpo')&&!T::can($viewer,'reports'),'Viewer restrictions incorrect');
$staff=new User(['role'=>'staff','active'=>true,'modules'=>['tools']]);$staff->id=77;
requireCondition(T::write($staff,'daily-report')&&!T::can($staff,'property-search')&&!$staff->canPermission('tools.correspondence_review'),'Legacy staff permission escalation');
$r=Request::create('/tools/my-documents');$r->setUserResolver(fn()=>$staff);
foreach([['documents','my-documents'],['correspondence','memos'],['personal','reminders'],['personal','planner'],['daily',null],['contacts',null]] as [$method,$page]){
    $m=new ReflectionMethod($c,$method);$q=$page===null?$m->invoke($c,$r):$m->invoke($c,$r,$page);
    requireCondition(in_array(77,$q->getBindings(),true),'Personal scope absent: '.$method);
}
$r=Request::create('/tools/my-documents/documents','POST');$r->setUserResolver(fn()=>$viewer);
try{$c->saveDocument($r,'my-documents');throw new LogicException('Viewer can write');}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Wrong denial status');}
$r=Request::create('/tools/client-transfer/transfer','POST');$r->setUserResolver(fn()=>$staff);
try{$c->transfer($r,'client-transfer');throw new LogicException('Staff can transfer');}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Wrong denial status');}
$r=Request::create('/tools/reports');$r->setUserResolver(fn()=>$staff);
try{$c->reports($r);throw new LogicException('Staff can access reports');}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Wrong denial status');}
$rules=(new ReflectionMethod($c,'docRules'))->invoke($c);requireCondition(Validator::make(['title'=>'Valid','document_date'=>'2026-12-07'],$rules)->passes(),'Valid document rejected');requireCondition(Validator::make(['title'=>'','document_date'=>'nonsense'],$rules)->fails(),'Invalid document accepted');
requireCondition(T::phone('050 123 4567')==='971501234567'&&T::phone('+971 50 123 4567')==='971501234567'&&T::phone('555abc')===null,'Phone normalization failed');
config(['tools.webmail_url'=>'http://example.test']);requireCondition(T::webmail()===null,'Insecure webmail accepted');config(['tools.webmail_url'=>'https://mail.example.test']);requireCondition(T::webmail()==='https://mail.example.test','Valid HTTPS webmail rejected');
$doc=(object)['id'=>12,'document_date'=>'2026-12-07','kind'=>'medco-lpo','status'=>'draft'];requireCondition(T::reference($doc)==='MED/2026/12/012D','Draft number incorrect');$doc->status='issued';requireCondition(T::reference($doc)==='MED/2026/12/012','Issued number incorrect');
foreach([['GET','/tools/medco-lpo','index'],['GET','/tools/reports','reports'],['GET','/tools/my-documents/existing/1','existing.download'],['POST','/tools/medco-lpo/documents','document.store'],['PUT','/tools/kpre-lpo/documents/1','document.update'],['POST','/tools/medco-quotation/documents/1/upload','document.upload'],['GET','/tools/kpre-quotation/documents/1/files/1','document.download'],['POST','/tools/my-documents/documents/1/archive','document.archive'],['POST','/tools/daily-report','daily.store'],['PUT','/tools/daily-report/1','daily.update'],['POST','/tools/daily-report/1/archive','daily.archive'],['POST','/tools/memos/correspondence','correspondence.store'],['PUT','/tools/minutes/correspondence/1','correspondence.update'],['POST','/tools/messages/correspondence/1/review','correspondence.review'],['POST','/tools/messages/correspondence/1/read','correspondence.read'],['POST','/tools/reminders/personal','personal.store'],['PUT','/tools/planner/personal/1','personal.update'],['POST','/tools/reminders/personal/1/action','personal.action'],['POST','/tools/client-transfer/transfer','transfer'],['POST','/tools/property-transfer/transfer','transfer'],['POST','/tools/sms','sms.send']] as [$verb,$path,$name])requireCondition($app['router']->getRoutes()->match(Request::create($path,$verb))->getName()==='crm.tools.'.$name,'Route mismatch '.$path);
$ddl=$connection->pretend(fn()=>(require dirname(__DIR__).'/database/migrations/2026_12_07_170000_create_rems_tools.php')->up());$sql=implode("\n",array_column($ddl,'query'));foreach(['tools_assigned_user_id','tools_documents','tools_document_files','tools_daily_reports','tools_correspondence','tools_correspondence_recipients','tools_reminders','tools_reminder_recipients','tools_planner_events','tools_planner_attendees','tools_transfers','tools_sms'] as $term)requireCondition(str_contains($sql,$term),'Missing DDL '.$term);
echo "PASS: permission isolation, personal scopes, document validation, phone normalization, secure URL, reference numbering, 21 route checks and MySQL DDL compilation\n";
echo "Tools offline regression checks passed; live database writes, file uploads and external messaging remain unverified.\n";
