<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  foreach(config('crm.migration_order') as $name){$spec=config('crm.resources.'.$name);
   Schema::create($name,function(Blueprint $table)use($spec,$name){
     $table->id();
     foreach($spec['fields'] as $field){
      $col=$field['name']; $type=$field['type'];
      // These fields were introduced by later migrations. Keep the base schema stable.
      if ($name==='employees' && !in_array($col,['employee_code','name','department','job_title','email','phone','joining_date','basic_salary','status'],true)) continue;
      if ($name==='medco_projects' && in_array($col,['quotation_no','project_site','clients_name','est_starting_date','project_details'],true)) continue;
      if($type==='relation') $table->foreignId($col)->nullable()->index()->constrained($field['ref'])->nullOnDelete();
      elseif($type==='money'||$type==='number') $table->decimal($col,16,2)->nullable();
      elseif($type==='integer') $table->integer($col)->nullable();
      elseif($type==='date') $table->date($col)->nullable();
      elseif($type==='datetime') $table->dateTime($col)->nullable();
      elseif($type==='time') $table->time($col)->nullable();
      elseif($type==='textarea') $table->text($col)->nullable();
      else $table->string($col, 500)->nullable();
     }
     $uniq=['properties'=>'reference','employees'=>'employee_code','accounts'=>'code','leases'=>'contract_no','sales'=>'contract_no','offers'=>'reference','invoices'=>'invoice_no','installments'=>'reference','payments'=>'receipt_no','expenses'=>'reference','journal_entries'=>'entry_no','assets'=>'asset_code','complaints'=>'ticket_no','work_orders'=>'work_no','medco_projects'=>'project_code'];
     if(isset($uniq[$name]))$table->unique($uniq[$name]);
     $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
     $table->softDeletes();$table->timestamps();
   });
  }
  Schema::create('documents',function(Blueprint $t){$t->id();$t->string('title');$t->string('related_resource')->nullable();$t->unsignedBigInteger('related_id')->nullable();$t->string('original_name');$t->string('stored_path');$t->string('mime_type')->nullable();$t->unsignedBigInteger('file_size')->default(0);$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();});
  Schema::create('audit_logs',function(Blueprint $t){$t->id();$t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();$t->string('resource',64);$t->unsignedBigInteger('record_id')->nullable();$t->string('action',32);$t->json('details')->nullable();$t->string('ip',45)->nullable();$t->timestamp('created_at');$t->index(['resource','created_at']);});
 }
 public function down():void {Schema::dropIfExists('audit_logs');Schema::dropIfExists('documents');foreach(array_reverse(config('crm.migration_order')) as $name)Schema::dropIfExists($name);}
};
