<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('medco_projects',function(Blueprint $t){$t->string('project_location',255)->nullable();});
        Schema::table('complaints',function(Blueprint $t){
            $t->foreignId('property_id')->nullable()->constrained('properties')->nullOnDelete();
            $t->string('complaint_type',150)->nullable();$t->boolean('amc')->default(false);
            $t->string('job_no',100)->nullable();$t->string('lpo_no',100)->nullable();$t->string('bill_no',100)->nullable();
            $t->decimal('maintenance_amount',16,2)->nullable();$t->string('paid_by',100)->nullable();
            $t->text('closure_details')->nullable();$t->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('complaint_assignments',function(Blueprint $t){$t->id();$t->foreignId('complaint_id')->constrained('complaints')->restrictOnDelete();$t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();$t->timestamps();$t->unique(['complaint_id','employee_id']);});
        Schema::create('complaint_events',function(Blueprint $t){$t->id();$t->foreignId('complaint_id')->constrained('complaints')->restrictOnDelete();$t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();$t->string('action',40);$t->text('notes')->nullable();$t->timestamp('created_at');});
        Schema::create('complaint_photos',function(Blueprint $t){$t->id();$t->foreignId('complaint_id')->constrained('complaints')->restrictOnDelete();$t->string('stage',10);$t->string('path');$t->string('original_name');$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();});
        Schema::create('complaint_invoices',function(Blueprint $t){
            $t->id();$t->foreignId('complaint_id')->constrained('complaints')->restrictOnDelete();$t->string('invoice_no',100)->unique();$t->date('invoice_date');$t->string('issued_to',255);$t->string('invoice_type',40);$t->string('quotation_no',100)->nullable();$t->text('remarks')->nullable();
            $t->decimal('subtotal',16,2);$t->string('admin_mode',10);$t->decimal('admin_value',16,2);$t->decimal('admin_amount',16,2);$t->string('discount_mode',10);$t->decimal('discount_value',16,2);$t->decimal('discount_amount',16,2);$t->decimal('total_amount',16,2);
            $t->string('status',20)->default('issued');$t->boolean('received')->default(false);$t->date('received_on')->nullable();$t->text('void_reason')->nullable();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();$t->index(['complaint_id','status']);
        });
        Schema::create('complaint_invoice_lines',function(Blueprint $t){$t->id();$t->foreignId('complaint_invoice_id')->constrained('complaint_invoices')->restrictOnDelete();$t->string('description',255);$t->string('unit',80);$t->decimal('quantity',10,3);$t->decimal('rate',16,2);$t->decimal('amount',16,2);});
        Schema::table('expenses',function(Blueprint $t){$t->foreignId('complaint_id')->nullable()->constrained('complaints')->restrictOnDelete();$t->foreignId('complaint_unit_id')->nullable()->constrained('units')->nullOnDelete();$t->string('complaint_expense_name',255)->nullable();$t->string('complaint_expense_type',100)->nullable();});
    }
    public function down():void {
        Schema::table('expenses',function(Blueprint $t){$t->dropConstrainedForeignId('complaint_id');$t->dropConstrainedForeignId('complaint_unit_id');$t->dropColumn(['complaint_expense_name','complaint_expense_type']);});
        foreach(['complaint_invoice_lines','complaint_invoices','complaint_photos','complaint_events','complaint_assignments'] as $table) Schema::dropIfExists($table);
        Schema::table('complaints',function(Blueprint $t){$t->dropConstrainedForeignId('property_id');$t->dropConstrainedForeignId('checked_by');$t->dropColumn(['complaint_type','amc','job_no','lpo_no','bill_no','maintenance_amount','paid_by','closure_details']);});
        Schema::table('medco_projects',fn(Blueprint $t)=>$t->dropColumn('project_location'));
    }
};
