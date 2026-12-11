<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Services\CrmLedger;
use App\Services\CrmSync;
class CrmDemoSeeder extends Seeder {
 public function run():void {
  if(DB::table('properties')->where('reference','DEMO-PROP-001')->exists()){echo "Demo data already exists.\n";return;}
  DB::transaction(function(){
   $add=function(string $table,array $row){return DB::table($table)->insertGetId($row+['created_at'=>now(),'updated_at'=>now()]);};
   $owner=$add('contacts',['name'=>'DEMO - Property Owner','kind'=>'owner','phone'=>'0000000000','email'=>'owner@example.test']);
   $tenant=$add('contacts',['name'=>'DEMO - Tenant Client','kind'=>'tenant','phone'=>'0000000000','email'=>'tenant@example.test']);
   $buyer=$add('contacts',['name'=>'DEMO - Buyer Client','kind'=>'buyer','phone'=>'0000000000','email'=>'buyer@example.test']);
   $employee=$add('employees',['employee_code'=>'DEMO-EMP-001','name'=>'DEMO - Property Manager','department'=>'Property Management','job_title'=>'Portfolio Manager','status'=>'active','basic_salary'=>8500]);
   $agent=$add('employees',['employee_code'=>'DEMO-EMP-002','name'=>'DEMO - Leasing Agent','department'=>'Leasing','job_title'=>'Leasing Executive','status'=>'active','basic_salary'=>6000]);
   $building=$add('buildings',['name'=>'DEMO - Downtown Building','emirate'=>'Dubai','community'=>'Downtown Dubai','manager_id'=>$employee,'status'=>'active']);
   $property=$add('properties',['reference'=>'DEMO-PROP-001','title'=>'DEMO - Downtown Mixed Use','property_type'=>'mixed_use','building_id'=>$building,'owner_contact_id'=>$owner,'location'=>'Dubai','status'=>'available','asking_price'=>0]);
   $rentalUnit=$add('units',['unit_number'=>'DEMO-A101','property_id'=>$property,'unit_type'=>'apartment','bedrooms'=>2,'area_sqft'=>1180,'annual_rent'=>120000,'availability'=>'available']);
   $saleUnit=$add('units',['unit_number'=>'DEMO-A102','property_id'=>$property,'unit_type'=>'apartment','bedrooms'=>1,'area_sqft'=>850,'sale_price'=>1450000,'availability'=>'available']);
   $vendor=$add('vendors',['name'=>'DEMO - Facility Contractor','category'=>'maintenance','contact_name'=>'Demo Vendor','status'=>'active']);
   $lead=$add('leads',['name'=>'DEMO - Buyer Lead','contact_id'=>$buyer,'phone'=>'0000000000','interested_unit_id'=>$saleUnit,'assigned_employee_id'=>$agent,'source'=>'website','intent'=>'buy','budget'=>1500000,'stage'=>'qualified','next_follow_up'=>now()->addDays(2)]);
   $lease=$add('leases',['contract_no'=>'DEMO-LEASE-001','unit_id'=>$rentalUnit,'tenant_contact_id'=>$tenant,'start_date'=>now()->startOfMonth()->toDateString(),'end_date'=>now()->startOfMonth()->addYear()->subDay()->toDateString(),'annual_rent'=>120000,'security_deposit'=>10000,'cheques'=>4,'status'=>'active']);CrmSync::unitAvailability($rentalUnit);
   $sale=$add('sales',['contract_no'=>'DEMO-SALE-001','unit_id'=>$saleUnit,'buyer_contact_id'=>$buyer,'sale_date'=>now()->toDateString(),'agreed_price'=>1450000,'commission'=>29000,'status'=>'completed']);CrmSync::unitAvailability($saleUnit);
   $add('offers',['reference'=>'DEMO-OFFER-001','unit_id'=>$saleUnit,'contact_id'=>$buyer,'lead_id'=>$lead,'offer_amount'=>1440000,'offered_on'=>now()->subDays(2)->toDateString(),'status'=>'accepted']);
   $inst=$add('installments',['reference'=>'DEMO-INS-001','lease_id'=>$lease,'due_date'=>now()->addDays(5)->toDateString(),'amount'=>30000,'paid_amount'=>0,'status'=>'unpaid']);
   $invoice=$add('invoices',['invoice_no'=>'DEMO-INV-001','contact_id'=>$tenant,'lease_id'=>$lease,'issued_on'=>now()->toDateString(),'due_date'=>now()->addDays(5)->toDateString(),'total_amount'=>30000,'paid_amount'=>0,'status'=>'unpaid','description'=>'DEMO - First rental installment']);
   CrmLedger::onCreate('invoices',$invoice,['invoice_no'=>'DEMO-INV-001','issued_on'=>now()->toDateString(),'total_amount'=>30000,'lease_id'=>$lease],null);
   $bank=CrmLedger::code('1000');$receipt=$add('payments',['receipt_no'=>'DEMO-REC-001','contact_id'=>$tenant,'invoice_id'=>$invoice,'installment_id'=>$inst,'paid_on'=>now()->toDateString(),'amount'=>10000,'method'=>'bank_transfer','account_id'=>$bank,'notes'=>'DEMO - Partial payment']);
   CrmLedger::onCreate('payments',$receipt,['receipt_no'=>'DEMO-REC-001','paid_on'=>now()->toDateString(),'invoice_id'=>$invoice,'installment_id'=>$inst,'amount'=>10000,'account_id'=>$bank],null);
   $add('expenses',['reference'=>'DEMO-EXP-001','category'=>'maintenance','property_id'=>$property,'vendor_id'=>$vendor,'expense_date'=>now()->toDateString(),'amount'=>400,'status'=>'pending','description'=>'DEMO - Inspection parts']);
   $add('attendance',['employee_id'=>$employee,'work_date'=>now()->toDateString(),'status'=>'present','check_in'=>'09:00','check_out'=>'18:00']);
   $add('leave_requests',['employee_id'=>$agent,'leave_type'=>'annual','start_date'=>now()->addDays(20)->toDateString(),'end_date'=>now()->addDays(22)->toDateString(),'status'=>'requested']);
   $add('payroll',['employee_id'=>$employee,'pay_period'=>now()->format('Y-m'),'basic_salary'=>8500,'allowances'=>500,'deductions'=>0,'net_pay'=>9000,'status'=>'draft']);
   $asset=$add('assets',['asset_code'=>'DEMO-ASSET-001','name'=>'DEMO - Office Laptop','category'=>'it','assigned_employee_id'=>$employee,'purchase_cost'=>3900,'status'=>'active']);
   $add('asset_maintenance',['asset_id'=>$asset,'vendor_id'=>$vendor,'service_date'=>now()->toDateString(),'next_service'=>now()->addMonths(6)->toDateString(),'cost'=>100,'status'=>'scheduled']);
   $add('calls',['contact_id'=>$buyer,'lead_id'=>$lead,'employee_id'=>$agent,'direction'=>'outbound','phone'=>'0000000000','called_at'=>now(),'duration_seconds'=>120,'outcome'=>'follow_up','follow_up_at'=>now()->addDays(2),'summary'=>'DEMO - Follow-up booked']);
   $complaint=$add('complaints',['ticket_no'=>'DEMO-COMP-001','contact_id'=>$tenant,'unit_id'=>$rentalUnit,'lease_id'=>$lease,'assigned_employee_id'=>$employee,'subject'=>'DEMO - AC service request','details'=>'Test maintenance ticket','priority'=>'normal','status'=>'open','opened_at'=>now()]);
   $add('work_orders',['work_no'=>'DEMO-WO-001','unit_id'=>$rentalUnit,'complaint_id'=>$complaint,'vendor_id'=>$vendor,'assigned_employee_id'=>$employee,'category'=>'hvac','description'=>'DEMO - AC preventive maintenance','estimated_cost'=>750,'status'=>'new']);
   $campaign=$add('campaigns',['name'=>'DEMO - Leasing Campaign','channel'=>'meta','start_date'=>now()->subDays(5)->toDateString(),'end_date'=>now()->addDays(20)->toDateString(),'budget'=>6000,'actual_spend'=>1500,'status'=>'running']);
   $add('marketing_activities',['campaign_id'=>$campaign,'lead_id'=>$lead,'activity_date'=>now()->toDateString(),'activity_type'=>'social_post','cost'=>100,'notes'=>'DEMO - Campaign lead']);
   $medco=$add('medco_projects',['project_code'=>'DEMO-MEDCO-001','name'=>'DEMO - Lobby Refurbishment','property_id'=>$property,'vendor_id'=>$vendor,'manager_id'=>$employee,'start_date'=>now()->toDateString(),'due_date'=>now()->addMonths(2)->toDateString(),'budget'=>80000,'spent'=>4000,'status'=>'active']);
   $add('medco_tasks',['project_id'=>$medco,'title'=>'DEMO - Conduct site survey','assignee_id'=>$employee,'due_date'=>now()->addDays(7)->toDateString(),'estimated_cost'=>1500,'status'=>'todo']);
   $add('tasks',['title'=>'DEMO - Review annual renewals','due_date'=>now()->addDays(3)->toDateString(),'priority'=>'normal','status'=>'todo','related_module'=>'leasing']);
  });echo "Created interconnected DEMO records. Not real Kings Palace company data.\n";
 }
}
