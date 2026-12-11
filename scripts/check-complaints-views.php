<?php
/** Offline test: real Laravel Blade compiler and MySQL grammar, no live database. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';
use App\Http\Controllers\ComplaintsController;
use App\Support\Complaints as C;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
$c=new ComplaintsController();
$project=(object)['id'=>1,'project_code'=>'FIXTURE-PROJECT','quotation_no'=>'Q-123','name'=>'Fixture project','project_site'=>'Site','project_location'=>'Dubai','clients_name'=>'Client','est_starting_date'=>'2026-12-01','start_date'=>'2026-12-01','due_date'=>'2026-12-31','status'=>'active','project_details'=>'Project details','property_id'=>1,'description'=>''];
$ticket=(object)['id'=>2,'ticket_no'=>'FIXTURE-TICKET','subject'=>'Fixture complaint','details'=>'Leak','property_id'=>1,'unit_id'=>2,'contact_id'=>3,'lease_id'=>4,'complaint_type'=>'Plumbing','priority'=>'high','opened_at'=>'2026-12-01 00:00:00','status'=>'assigned','resolved_at'=>null,'amc'=>true,'assigned_employee_id'=>5,'closure_details'=>null,'job_no'=>null,'lpo_no'=>null,'bill_no'=>null,'maintenance_amount'=>null,'paid_by'=>null];
$invoice=(object)['id'=>3,'invoice_no'=>'FIXTURE-INVOICE','complaint_id'=>2,'invoice_date'=>'2026-12-07','issued_to'=>'Fixture tenant','invoice_type'=>'cash','quotation_no'=>'Q-1','subtotal'=>'100.01','admin_amount'=>'10.00','discount_amount'=>'1.00','total_amount'=>'109.01','status'=>'issued','received'=>false,'received_on'=>null,'remarks'=>'Test','void_reason'=>null];
$expense=(object)['id'=>4,'reference'=>'FIXTURE-EXPENSE','expense_date'=>'2026-12-07','complaint_expense_name'=>'Materials','complaint_expense_type'=>'Repair','property_id'=>1,'complaint_unit_id'=>2,'complaint_id'=>2,'amount'=>'23.00','status'=>'pending','category'=>'maintenance','description'=>'Test expense'];
foreach(C::PAGES as $page=>$label){
    $r=$requestFor('/complaints/'.$page);
    $connection->pretend(function()use($c,$r,$page,$label,$checkHtml,$paginator,$project,$ticket,$invoice,$expense){
        $v=$c->index($r,$page);$checkHtml($v->render(),$label);$d=$v->getData();
        $d['properties']=collect([(object)['id'=>1,'title'=>'Fixture property']]);$d['units']=collect([(object)['id'=>2,'unit_number'=>'101','property_id'=>1]]);$d['contacts']=collect([(object)['id'=>3,'name'=>'Fixture tenant']]);$d['leases']=collect([(object)['id'=>4,'contract_no'=>'LEASE-1','unit_id'=>2,'tenant_contact_id'=>3,'start_date'=>'2026-12-01','end_date'=>'2027-12-01']]);$d['employees']=collect([(object)['id'=>5,'name'=>'Fixture employee','department'=>'Maintenance']]);$d['tickets']=collect([$ticket]);
        if(in_array($page,C::PROJECT_PAGES,true)){$d['rows']=$paginator([$project]);$d['edit']=$project;$d['project']=$project;$d['labor']=collect([(object)['AttendanceDate'=>'2026-12-07','StaffID'=>'E1','Designation'=>'Technician','HrsWork'=>2,'LaborCost'=>50]]);$d['parts']=collect([(object)['DateInserted'=>'2026-12-07','Item'=>'Fixture materials','quantity'=>2,'unitprice'=>20,'totalprice'=>40]]);$expected='FIXTURE-PROJECT';}
        elseif($page==='complaints'){$d['rows']=$paginator([$ticket]);$d['edit']=$ticket;$d['assigned']=[5];$d['types']=collect(['Plumbing']);$d['events']=collect([(object)['action'=>'opened','created_at'=>'2026-12-01','user_id'=>1,'notes'=>'Fixture activity']]);$d['photos']=collect([(object)['id'=>1,'stage'=>'before','original_name'=>'fixture.jpg','created_at'=>'2026-12-01']]);$expected='FIXTURE-TICKET';}
        elseif($page==='invoice'){$d['rows']=$paginator([$invoice]);$d['invoice']=$invoice;$d['ticket']=$ticket;$d['lines']=collect([(object)['description'=>'Fixture line','unit'=>'pc','quantity'=>'1.000','rate'=>'100.01','amount'=>'100.01']]);$expected='FIXTURE-INVOICE';}
        else{$d['rows']=$paginator([$expense]);$d['edit']=$expense;$expected='FIXTURE-EXPENSE';}
        $html=view('crm.complaints.index',$d)->render();$checkHtml($html,$expected);
        if($page==='complaints'){$checkHtml($html,'Save complaint');$checkHtml($html,'Fixture activity');$closed=clone $ticket;$closed->status='closed';$closed->closure_details='Completed work';$closed->resolved_at='2026-12-07';$d['edit']=$closed;$html=view('crm.complaints.index',$d)->render();$checkHtml($html,'Completed work');$checkHtml($html,'Reopen complaint');requireCondition(!str_contains($html,'Save complaint'),'Closed complaint exposed editable intake');}
        if($page==='invoice'){$checkHtml($html,'Fixture line');$checkHtml($html,'109.01 AED');$void=clone $invoice;$void->status='void';$void->void_reason='Fixture correction';$d['invoice']=$void;$html=view('crm.complaints.index',$d)->render();$checkHtml($html,'Fixture correction');}
        if($page==='expenses'){$checkHtml($html,'Save expense');$paid=clone $expense;$paid->status='paid';$d['edit']=$paid;$html=view('crm.complaints.index',$d)->render();requireCondition(!str_contains($html,'Save expense'),'Paid expense editable');}
    });echo "PASS: $label (empty and populated)\n";
}
requireCondition(C::line('1.005','10.00')===1005,'Fractional quantity');
requireCondition(C::line('0.005','1.00')===1,'Round half up');
$t=C::totals([['quantity'=>'2.500','rate'=>'10.01']],'percent','10','fixed','1.01');requireCondition($t===['lines'=>[2503],'subtotal'=>2503,'admin'=>250,'discount'=>101,'total'=>2652],'Exact invoice calculation');
foreach([fn()=>C::line('0','1'),fn()=>C::line('1e3','1'),fn()=>C::totals([['quantity'=>'1','rate'=>'5']],'percent','101','none','0'),fn()=>C::totals([['quantity'=>'1','rate'=>'5']],'none','0','fixed','6')] as $invalid){try{$invalid();throw new LogicException('Invalid invoice accepted');}catch(ValidationException $e){}}
$viewer=new User(['role'=>'viewer','active'=>true,'modules'=>['complaints','medco','accounting']]);$viewer->id=44;
requireCondition(C::can($viewer,'complaints')&&!C::can($viewer,'complaints','edit')&&!C::can($viewer,'invoice')&&!C::can($viewer,'expenses','create'),'Viewer privilege escalation');
foreach(['saveProject','saveComplaint','transition','archive','upload','invoice','voidInvoice','receiptStatus','expense','cancelExpense'] as $method){$r=Request::create('/complaints/tickets/2','POST');$r->setUserResolver(fn()=>$viewer);try{$c->$method($r,2);throw new LogicException('Viewer mutation accepted '.$method);}catch(HttpException $e){requireCondition($e->getStatusCode()===403,'Expected denied mutation');}}
foreach([['POST','/complaints/projects','project.store'],['PUT','/complaints/projects/1','project.update'],['POST','/complaints/tickets','ticket.store'],['PUT','/complaints/tickets/1','ticket.update'],['DELETE','/complaints/tickets/1','ticket.archive'],['POST','/complaints/tickets/1/transition','ticket.transition'],['POST','/complaints/tickets/1/photos','ticket.photo'],['GET','/complaints/photos/1','photo'],['POST','/complaints/invoice','invoice.store'],['POST','/complaints/invoice/1/void','invoice.void'],['POST','/complaints/invoice/1/receipt-status','invoice.receipt'],['POST','/complaints/expenses','expense.store'],['PUT','/complaints/expenses/1','expense.update'],['POST','/complaints/expenses/1/cancel','expense.cancel']] as [$verb,$path,$name])requireCondition($app['router']->getRoutes()->match(Request::create($path,$verb))->getName()==='crm.complaints.'.$name,'Route mismatch '.$path);
$ddl=$connection->pretend(fn()=>(require dirname(__DIR__).'/database/migrations/2026_12_07_150000_create_rems_complaints.php')->up());$sql=implode("\n",array_column($ddl,'query'));
foreach(['complaint_assignments','complaint_events','complaint_photos','complaint_invoices','complaint_invoice_lines','complaint_expense_name','project_location'] as $term)requireCondition(str_contains($sql,$term),'Missing migration SQL: '.$term);
echo "PASS: exact invoice amounts, invalid input rejection, viewer permission isolation, routes and MySQL DDL compilation\n";
echo "Complaints offline checks passed. Live MySQL writes, uploads and Medco integration require local testing.\n";
