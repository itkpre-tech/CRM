<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  $role=DB::table('crm_access_roles')->where('name','Accountant')->first();if(!$role)return;
  $permissions=json_decode($role->permissions??'[]',true);if(!is_array($permissions))$permissions=[];
  $extra=['accounting.periods_view','accounting.periods_manage','accounting.periods_close','accounting.commission_view','accounting.commission_manage','accounting.cheques_view','accounting.cheques_manage','accounting.payroll_view','accounting.payroll_manage','accounting.services_view','accounting.services_manage','accounting.workflow_review','accounting.deals_accounts_review'];
  DB::table('crm_access_roles')->where('id',$role->id)->update(['permissions'=>json_encode(array_values(array_unique(array_merge($permissions,$extra)))),'updated_at'=>now()]);
 }
 public function down():void { /* Keep granted role policy stable; revoke explicitly in role management. */ }
};
