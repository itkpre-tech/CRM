<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
 public function up(): void {
  Schema::table('employees', function (Blueprint $t) {
   $text=['nationality','emergency_contact','emirates_id','passport_number','visa_number','labor_card_number','bank_name','iban'];
   foreach($text as $column)if(!Schema::hasColumn('employees',$column))$t->string($column,500)->nullable();
   if(!Schema::hasColumn('employees','residential_address'))$t->text('residential_address')->nullable();
   foreach(['date_of_birth','emirates_id_expiry','passport_expiry','visa_expiry','labor_card_expiry','contract_start','contract_end','probation_end'] as $col)if(!Schema::hasColumn('employees',$col))$t->date($col)->nullable();
   if(!Schema::hasColumn('employees','contract_type'))$t->string('contract_type',100)->nullable();
   foreach(['weekly_work_hours','housing_allowance','transport_allowance','other_allowances','fixed_bonus','monthly_deductions','gross_salary','net_salary'] as $col)if(!Schema::hasColumn('employees',$col))$t->decimal($col,16,2)->nullable();
   if(!Schema::hasColumn('employees','annual_leave_days'))$t->integer('annual_leave_days')->nullable();
  });
  Schema::table('users', function (Blueprint $t) {
   if(!Schema::hasColumn('users','username'))$t->string('username',60)->nullable()->unique();
   if(!Schema::hasColumn('users','employee_id'))$t->foreignId('employee_id')->nullable()->unique()->constrained('employees')->nullOnDelete();
  });
  Schema::table('attendance',function(Blueprint $t){
   if(!Schema::hasColumn('attendance','source'))$t->string('source',20)->nullable();
   if(!Schema::hasColumn('attendance','imported_at'))$t->timestamp('imported_at')->nullable();
  });
  if(!Schema::hasTable('employee_files'))Schema::create('employee_files',function(Blueprint $t){
   $t->id();$t->foreignId('employee_id')->constrained('employees');$t->string('document_type',30);
   $t->string('original_name');$t->string('stored_path');$t->string('mime_type',150)->nullable();
   $t->unsignedBigInteger('size_bytes');$t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
   $t->index(['employee_id','document_type']);
  });
 }
 public function down(): void {
  Schema::dropIfExists('employee_files');
  Schema::table('attendance',function(Blueprint $t){$t->dropColumn(['source','imported_at']);});
  Schema::table('users',function(Blueprint $t){$t->dropForeign(['employee_id']);$t->dropUnique(['employee_id']);$t->dropUnique(['username']);$t->dropColumn(['username','employee_id']);});
  Schema::table('employees',function(Blueprint $t){$t->dropColumn(['nationality','date_of_birth','emergency_contact','residential_address','emirates_id','emirates_id_expiry','passport_number','passport_expiry','visa_number','visa_expiry','labor_card_number','labor_card_expiry','contract_type','contract_start','contract_end','probation_end','weekly_work_hours','annual_leave_days','bank_name','iban','housing_allowance','transport_allowance','other_allowances','fixed_bonus','monthly_deductions','gross_salary','net_salary']);});
 }
};
