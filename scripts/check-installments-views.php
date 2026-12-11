<?php
/** Offline tests: actual Blade compiler and Laravel query grammar, no database writes. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';
use App\Http\Controllers\InstallmentsController;
use App\Http\Controllers\ResourceController;
use App\Models\User;
use App\Support\Installments as I;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
$c=new InstallmentsController();
$fixture=(object)['id'=>41,'reference'=>'FIXTURE-INST-41','contract_no'=>'LEASE-1','property_name'=>'Fixture Tower','unit_number'=>'101','client_name'=>'Fixture Tenant','due_date'=>'2026-11-01','amount'=>'300.01','paid_amount'=>'0.00','penalty_amount'=>'10.00','collection_state'=>'scheduled','status'=>'unpaid','notes'=>'Fixture note','payment_mode'=>'cheque','bank_description'=>'Bank','paid_as'=>'Rent','received_on'=>'2026-12-01','settled'=>false];
foreach(I::PAGES as $page=>$label){
    $r=$requestFor('/installments/'.$page);
    $connection->pretend(function()use($c,$r,$page,$label,$checkHtml,$fixture,$paginator){
        $v=$c->index($r,$page);$checkHtml($v->render(),$label);$d=$v->getData();
        $row=clone $fixture;if(in_array($page,['received','settlements'],true)){$row->paid_amount=$row->amount;$row->status='paid';}
        $d['rows']=$paginator([$row]);$d['properties']=collect([(object)['id'=>1,'title'=>'Fixture Tower','reference'=>'PROP-1','owner_contact_id'=>2]]);$d['accounts']=collect([(object)['id'=>4,'code'=>'1000','name'=>'Cash & Bank']]);
        if($page==='settlements'){$d['filters']=['property_id'=>1,'from'=>'2026-12-01','to'=>'2026-12-07'];$d['landlord']=(object)['id'=>2,'name'=>'Fixture Landlord'];$d['banks']=collect([(object)['id'=>3,'bank_name'=>'Fixture Bank','branch'=>'Dubai','bank_code'=>'ABC','account_last4'=>'1234']]);$s=(object)['id'=>5,'reference'=>'FIXTURE-SETTLEMENT','landlord_name'=>'Fixture Landlord','property_name'=>'Fixture Tower','period_from'=>'2026-12-01','period_to'=>'2026-12-07','settled_on'=>'2026-12-07','amount'=>'300.01','notes'=>'Fixture'];$d['settlements']=$paginator([$s]);$d['detail']=$s;$d['items']=collect([(object)['reference'=>$row->reference,'amount'=>$row->amount,'received_on'=>$row->received_on]]);$d['allocations']=collect([(object)['bank_name'=>'Fixture Bank','account_last4'=>'1234','amount'=>'300.01']]);}
        if(in_array($page,['update','received'],true)){$d['edit']=$row;$d['history']=collect([(object)['created_at'=>'2026-12-01','action'=>'receipt_posted','details'=>'Fixture audit']]);}
        if($page==='received'){$d['payments']=collect([(object)['id'=>12,'receipt_no'=>'FIXTURE-RECEIPT','amount'=>'300.01','paid_on'=>'2026-12-01','method'=>'cheque','bank_reference'=>'REF','notes'=>'Note','deleted_at'=>null,'invoice_id'=>null,'reason'=>null,'replacement_payment_id'=>null]]);}
        $html=view('crm.installments.index',$d)->render();$checkHtml($html,'FIXTURE-INST-41');if($page==='update')$checkHtml($html,'Post selected receipts');$checkHtml($html,match($page){'update'=>'Post receipt','replace'=>'Create replacement schedule','settlements'=>'FIXTURE-SETTLEMENT','received'=>'Reverse and replace'});
        if($page==='received'){$row->settled=true;$html=view('crm.installments.index',$d)->render();$checkHtml($html,'Receipt corrections are locked.');requireCondition(!str_contains($html,'Reverse and replace'),'Settled correction button exposed');}
    });echo "PASS: $label (empty and populated)\n";
}
requireCondition(I::split(10001,3)===[3333,3333,3335],'Split must preserve total and remainder');
requireCondition(I::decimal(I::cents('123456789012.34'))==='123456789012.34','Exact decimal roundtrip');
try{I::split(2,3);throw new LogicException('Zero installment generated');}catch(ValidationException $e){}
foreach(['-1','1.001','1e3','abc'] as $bad)requireCondition(Validator::make(['amount'=>$bad],['amount'=>I::MONEY])->fails(),'Invalid money accepted: '.$bad);
$viewer=new User(['role'=>'viewer','active'=>true,'modules'=>['instalments']]);$viewer->id=72;
requireCondition(I::can($viewer,'view')&&!I::can($viewer,'update')&&!I::can($viewer,'receive')&&!I::can($viewer,'replace')&&!I::can($viewer,'settlements')&&!I::can($viewer,'correction'),'Viewer permission escalation');
foreach(['update','bulkReceive','replace','settle','bank','received'] as $method){$r=Request::create('/installments/update/41','POST');$r->setUserResolver(fn()=>$viewer);try{$c->$method($r,41);throw new LogicException('Viewer mutation accepted: '.$method);}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Unexpected denial');}}
foreach([['GET','/installments/update','crm.installments.index'],['GET','/installments/replace','crm.installments.index'],['GET','/installments/settlements','crm.installments.index'],['GET','/installments/received','crm.installments.index'],['POST','/installments/update/41','crm.installments.update'],['POST','/installments/update/bulk','crm.installments.bulk'],['POST','/installments/replace','crm.installments.replace'],['POST','/installments/settlements','crm.installments.settle'],['POST','/installments/settlements/bank','crm.installments.bank'],['POST','/installments/received/41','crm.installments.received']] as [$method,$path,$name])requireCondition($app['router']->getRoutes()->match(Request::create($path,$method))->getName()===$name,'Route mismatch: '.$path);
$r=Request::create('/r/installments/41','PUT');$r->setUserResolver(fn()=>$user);try{(new ResourceController())->update($r,'installments',41);throw new LogicException('Generic edit bypass');}catch(HttpException $e){requireCondition($e->getStatusCode()===409,'Expected financial write protection');}
$ddl=$connection->pretend(fn()=>(require dirname(__DIR__).'/database/migrations/2026_12_07_140000_create_rems_installments.php')->up());$sql=implode("\n",array_column($ddl,'query'));
foreach(['installment_events','installment_landlord_banks','installment_settlements','installment_settlement_items','installment_settlement_allocations','installment_receipt_corrections','collection_state','penalty_amount'] as $term)requireCondition(str_contains($sql,$term),'Migration SQL missing '.$term);
requireCondition(str_contains($sql,'installment_settlement_items_installment_id_unique'),'Missing unique settlement item constraint');
echo "PASS: monetary validation, split conservation, permission isolation, generic edit protection, route matching and MySQL DDL compilation\n";
echo "Installments offline checks passed. Live MySQL transactions and financial reconciliation require local testing.\n";
