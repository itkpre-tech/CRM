<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('crm_access_roles')) Schema::create('crm_access_roles',function(Blueprint $table){
            $table->id();$table->string('name',100)->unique();$table->string('name_ar',100)->nullable();
            $table->string('description',500)->nullable();$table->json('permissions')->nullable();
            $table->boolean('active')->default(true);$table->timestamps();
        });
        // Ready-to-assign examples; no existing employee is reassigned automatically.
        $presets=[
            ['Property Manager','مدير العقارات',['buildings','properties','units','vendors','work_orders'],'all'],
            ['Leasing Officer','موظف التأجير',['contacts','units','leases'],'leasing'],
            ['Accountant','محاسب',['accounts','invoices','payments','expenses','journal_entries','installments'],'all'],
            ['HR Officer','موظف الموارد البشرية',['employees','attendance','leave_requests','payroll'],'all'],
            ['Call Center Agent','موظف مركز الاتصال',['contacts','leads','calls','complaints'],'all'],
            ['Read Only','للعرض فقط',['buildings','properties','units','contacts','leases','sales'],'view'],
        ];
        foreach($presets as [$name,$arabic,$resources,$mode]){
            $keys=[];
            foreach($resources as $resource){
                foreach($mode==='view'?['view']:($mode==='leasing'&&$resource!=='leases'?['view']:['view','create','edit','export']) as $action){
                    $keys[]=$resource.'.'.$action;
                }
            }
            if($name==='HR Officer')$keys=array_merge($keys,['hr.attendance_import','hr.employee_files_view','hr.employee_files_upload']);
            if($name==='Accountant')$keys[]='accounting.financial_reports';
            if(DB::table('crm_access_roles')->where('name',$name)->exists())continue;
            DB::table('crm_access_roles')->insert(['name'=>$name,'name_ar'=>$arabic,'description'=>'Editable starter role','permissions'=>json_encode($keys),'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        }
        Schema::table('users',function(Blueprint $table){
            if (!Schema::hasColumn('users','access_role_id'))$table->foreignId('access_role_id')->nullable()->constrained('crm_access_roles')->nullOnDelete();
            if (!Schema::hasColumn('users','permission_overrides'))$table->json('permission_overrides')->nullable();
        });
    }
    public function down(): void {
        // Prevent accidental loss of carefully configured access policies during rollback.
        if(Schema::hasColumn('users','access_role_id'))Schema::table('users',function(Blueprint $table){$table->dropConstrainedForeignId('access_role_id');});
        if(Schema::hasColumn('users','permission_overrides'))Schema::table('users',function(Blueprint $table){$table->dropColumn('permission_overrides');});
        Schema::dropIfExists('crm_access_roles');
    }
};
