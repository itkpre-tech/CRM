<?php
namespace App\Support;
final class RemsAdmin {
 public const PAGES=['aliases'=>'KPRE-ALIAS','master'=>'Master Setup','developers'=>'Developers','projects'=>'Projects','policies'=>'Policies & Procedures','manual'=>'User Manual','errors'=>'System Errors','rss-settings'=>'RSS Settings','rss-properties'=>'RSS Properties','reports'=>'Reports'];
 public static function aliasTargets(): array {
  $targets=[];
  foreach(config('crm.sections',[]) as $section){$targets['section:'.$section['key']]=$section['name'];foreach($section['resources'] as $key){if($section['key']==='hr')continue;$def=config('crm.resources.'.$key);if($def)$targets['resource:'.$key]=$section['name'].' / '.$def['title'];}}
  foreach(self::PAGES as $key=>$name)$targets['admin:'.$key]='Admin Tools / '.$name;
  foreach(Marketing::PAGES as $key=>$name)$targets['marketing:'.$key]='Marketing / '.$name;
  foreach(Assets::PAGES as $key=>$name)$targets['assets:'.$key]='Assets / '.$name;
  foreach(Installments::PAGES as $key=>$name)$targets['installments:'.$key]='Installments / '.$name;
  foreach(Complaints::PAGES as $key=>$name)$targets['complaints:'.$key]='Complaints / '.$name;
  foreach(Selling::PAGES as $key=>$name)$targets['selling:'.$key]='Selling / '.$name;
  foreach(Tools::PAGES as $key=>$name)$targets['tools:'.$key]='Tools / '.$name;
  return $targets;
 }
 public const DEFINITIONS=['Asset Disposal Types','Property Types','Property Classes','Property Categories','Property Status','Availability Types','Price Categories','Price Types','Area Types','Facing Location Types','Property Facilities','Titles Types','Client Types','Document Types','Address Types','Phone Types','Inquiry Types','Inquiry Source','Priority Types','PM Complaint Types','Contract Types','Contract Status Types','Mode of Payment','Payment Paid As','Property Management Charges','Property Management Instalment Status','Countries','States','Cities','Locations'];
 // Explicit projections: never select contact details, credentials, or private property notes for publication.
 public const RSS_TOKENS=['SRNO'=>'id','ID'=>'reference','TITLE'=>'title','TYPE'=>'property_type','LOCATION'=>'location','Price'=>'asking_price','AVAILABILITY'=>'status','PUBDATE'=>'published_at'];
 public const REPORTS=[
 'user-activities'=>['User Activities','audit_logs','created_at',['created_at','user_id','resource','record_id','action']],
 'admin-activities'=>['Admin/Manager Activities','audit_logs','created_at',['created_at','user_id','resource','record_id','action']],
 'inquiries'=>['All Inquiries','crm_inquiries','created_at',['created_at','reference','department','source','priority','status','assigned_employee_id']],
 'leads'=>['CRM Lead Pipeline','leads','created_at',['created_at','id','intent','source','stage','assigned_employee_id']],
 'attendance'=>['Staff Attendance','attendance','work_date',['work_date','employee_id','check_in','check_out','status']],
 'payroll'=>['Payroll Report','payroll','pay_period',['pay_period','employee_id','basic_salary','allowances','deductions','net_pay','status']],
 'employees'=>['Employee Profiles','employees','created_at',['employee_code','name','department','job_title','status']],
 'clients'=>['Sellers and Buyers','contacts','created_at',['id','name','kind','company']],
 'campaigns'=>['Advertisement Plan / Marketing','campaigns','start_date',['name','channel','start_date','end_date','budget','actual_spend','status']],
 'properties'=>['Property Inventory','properties','created_at',['reference','title','property_type','location','asking_price','status']],
 'leasing'=>['Property Leasing / Contracts','leases','start_date',['contract_no','unit_id','start_date','end_date','annual_rent','status']],
 'selling'=>['Property Selling / Sales','sales','sale_date',['contract_no','unit_id','sale_date','agreed_price','commission','status']],
 'maintenance'=>['Property Maintenance','work_orders','created_at',['work_no','category','estimated_cost','actual_cost','status']],
 'expenses'=>['Property Management Expenses','expenses','expense_date',['reference','property_id','expense_date','amount','status']],
 'payments'=>['Receipts Register','payments','paid_on',['receipt_no','paid_on','amount','method']],
 ];
}
