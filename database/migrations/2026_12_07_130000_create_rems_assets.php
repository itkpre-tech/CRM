<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('asset_groups',function(Blueprint $t){$t->id();$t->string('name',150)->unique();$t->string('code',80)->unique();$t->boolean('active')->default(true);$t->timestamps();});
        Schema::create('asset_brands',function(Blueprint $t){$t->id();$t->foreignId('group_id')->constrained('asset_groups')->restrictOnDelete();$t->string('name',150);$t->boolean('active')->default(true);$t->unique(['group_id','name']);$t->timestamps();});
        Schema::create('asset_details',function(Blueprint $t){$t->id();$t->foreignId('brand_id')->constrained('asset_brands')->restrictOnDelete();$t->string('name',150);$t->string('code',80)->unique();$t->boolean('active')->default(true);$t->timestamps();});
        Schema::table('assets',function(Blueprint $t){$t->foreignId('detail_id')->nullable()->constrained('asset_details')->restrictOnDelete();$t->string('branch',150)->nullable();$t->text('description')->nullable();$t->unsignedInteger('depreciation_days')->nullable();$t->unsignedInteger('life_days')->nullable();$t->boolean('depreciated')->default(false);$t->boolean('consumable')->default(false);$t->string('photo_path')->nullable();});
        Schema::create('asset_issuances',function(Blueprint $t){$t->id();$t->foreignId('asset_id')->constrained('assets')->restrictOnDelete();$t->foreignId('employee_id')->constrained('employees')->restrictOnDelete();$t->string('department',150)->nullable();$t->string('branch',150)->nullable();$t->date('issued_on')->nullable();$t->date('returned_on')->nullable();$t->text('remarks')->nullable();$t->string('status',20)->default('issued');$t->boolean('legacy')->default(false);$t->index(['asset_id','status']);$t->timestamps();});
        Schema::create('asset_disposals',function(Blueprint $t){$t->id();$t->foreignId('asset_id')->constrained('assets')->restrictOnDelete();$t->date('disposed_on');$t->string('disposal_type',100);$t->decimal('value',16,2)->default(0);$t->text('remarks')->nullable();$t->string('status',20);$t->string('previous_status',100)->nullable();$t->index(['asset_id','status']);$t->timestamps();});
        Schema::create('asset_insurers',function(Blueprint $t){$t->id();$t->string('name',150)->unique();$t->string('contact_person',150)->nullable();$t->string('contact_number',80)->nullable();$t->text('remarks')->nullable();$t->boolean('active')->default(true);$t->timestamps();});
        Schema::create('asset_coverages',function(Blueprint $t){$t->id();$t->foreignId('asset_id')->constrained('assets')->restrictOnDelete();$t->string('kind',20);$t->foreignId('insurer_id')->nullable()->constrained('asset_insurers')->restrictOnDelete();$t->date('start_date');$t->date('expiry_date');$t->decimal('insured_amount',16,2)->nullable();$t->string('policy_number',150)->nullable();$t->text('remarks')->nullable();$t->string('status',20);$t->index(['asset_id','kind','status']);$t->index('expiry_date');$t->timestamps();});
        Schema::create('asset_invoices',function(Blueprint $t){$t->id();$t->foreignId('asset_id')->constrained('assets')->restrictOnDelete();$t->string('invoice_no',150);$t->string('issuer',150);$t->foreignId('under_employee_id')->nullable()->constrained('employees')->restrictOnDelete();$t->date('issued_on');$t->decimal('amount',16,2);$t->text('remarks')->nullable();$t->boolean('active')->default(true);$t->unique(['asset_id','invoice_no']);$t->timestamps();});
        Schema::create('asset_invoice_lines',function(Blueprint $t){$t->id();$t->foreignId('invoice_id')->constrained('asset_invoices')->restrictOnDelete();$t->string('cost_type',150);$t->unsignedInteger('quantity');$t->decimal('unit_price',14,2);$t->decimal('amount',16,2);$t->text('remarks')->nullable();$t->boolean('active')->default(true);$t->timestamps();});
        // Carry existing custody forward without inventing a historical issue date.
        DB::table('asset_issuances')->insertUsing(['asset_id','employee_id','department','branch','status','legacy','created_at','updated_at'],DB::table('assets as a')->join('employees as e','e.id','=','a.assigned_employee_id')->whereNull('a.deleted_at')->whereNotNull('a.assigned_employee_id')->select('a.id','e.id','e.department','e.company_branch')->selectRaw("'issued', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP"));
    }
    public function down(): void {
        // Deliberately do not delete custody/history via a routine rollback.
        throw new \RuntimeException('Assets migration is forward-only. Restore a verified pre-migration backup to roll back.');
    }
};
