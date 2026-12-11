<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('hr_short_visits', function(Blueprint $t){
   $t->id(); $t->foreignId('employee_id')->constrained('employees'); $t->date('work_date');
   $t->string('adjustment_type',40); $t->string('period',10); $t->time('adjusted_time')->nullable(); $t->text('remarks');
   $t->string('status',20)->default('pending'); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
   $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('reviewed_at')->nullable(); $t->text('review_remarks')->nullable();
   $t->timestamps(); $t->index(['employee_id','work_date','status']);
  });
  Schema::create('hr_overtime', function(Blueprint $t){
   $t->id(); $t->foreignId('employee_id')->constrained('employees'); $t->date('work_date'); $t->time('time_from'); $t->time('time_to');
   $t->unsignedInteger('minutes'); $t->string('location',255); $t->string('work_done',500); $t->text('remarks')->nullable();
   $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps(); $t->softDeletes(); $t->index(['employee_id','work_date']);
  });
  Schema::create('hr_financial_applications', function(Blueprint $t){
   $t->id(); $t->foreignId('employee_id')->constrained('employees'); $t->string('kind',20);
   $t->unsignedBigInteger('loan_id')->nullable()->index(); $t->date('work_date'); $t->date('proposed_payment_date')->nullable();
   $t->decimal('amount',15,2); $t->text('remarks'); $t->string('status',20)->default('pending');
   $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
   $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamp('reviewed_at')->nullable(); $t->text('review_remarks')->nullable();
   $t->timestamps(); $t->index(['employee_id','kind','status']);
  });
  Schema::table('employees',function(Blueprint $t){
   foreach(['first_name','middle_name','last_name','company_branch','gender','blood_group','civil_status','country_of_origin'] as $col) $t->string($col,150)->nullable();
   $t->unsignedSmallInteger('height_cm')->nullable(); $t->text('originating_address')->nullable(); $t->text('personnel_remarks')->nullable();
  });
 }
 public function down(): void {
  Schema::table('employees',fn(Blueprint $t)=>$t->dropColumn(['first_name','middle_name','last_name','company_branch','gender','blood_group','civil_status','country_of_origin','height_cm','originating_address','personnel_remarks']));
  Schema::dropIfExists('hr_financial_applications'); Schema::dropIfExists('hr_overtime'); Schema::dropIfExists('hr_short_visits');
 }
};
