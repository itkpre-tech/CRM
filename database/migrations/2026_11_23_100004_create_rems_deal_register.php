<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('account_rems_deals')) {
            Schema::create('account_rems_deals', function (Blueprint $t) {
                $t->id(); $t->string('deal_no',40)->unique(); $t->string('deal_type',30);
                $t->date('transaction_date'); $t->unsignedBigInteger('property_id')->nullable()->index();
                $t->unsignedBigInteger('client_contact_id')->nullable()->index(); $t->unsignedBigInteger('payer_contact_id')->nullable()->index();
                $t->unsignedBigInteger('employee_id')->nullable()->index(); $t->string('department',100)->nullable();
                $t->decimal('contract_amount',16,2)->default(0); $t->string('commission_mode',20);
                $t->decimal('commission_rate',8,4)->nullable(); $t->decimal('commission_amount',16,2)->default(0);
                $t->json('sharing')->nullable(); $t->string('proof_reference',160)->nullable(); $t->text('remarks')->nullable();
                $t->string('status',24)->default('submitted'); $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps(); $t->index(['status','transaction_date']);
            });
        }
        if (!Schema::hasTable('account_rems_deal_receipts')) {
            Schema::create('account_rems_deal_receipts', function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('rems_deal_id')->index(); $t->string('payer_name',180)->nullable();
                $t->decimal('amount',16,2); $t->string('amount_type',30); $t->string('payment_mode',30);
                $t->date('payment_date'); $t->decimal('actual_received_amount',16,2);
                $t->string('proof_reference',160)->nullable(); $t->text('remarks')->nullable();
                $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps();
            });
        }
        if (!Schema::hasTable('account_rems_deal_stage_reviews')) {
            Schema::create('account_rems_deal_stage_reviews', function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('rems_deal_id')->index(); $t->string('stage',20);
                $t->string('decision',20); $t->text('remarks')->nullable(); $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->timestamps(); $t->unique(['rems_deal_id','stage'],'rems_deal_stage_unique');
            });
        }
        if (Schema::hasTable('account_commission_allocations') && !Schema::hasColumn('account_commission_allocations','rems_deal_id')) {
            Schema::table('account_commission_allocations', function (Blueprint $t) {
                $t->unsignedBigInteger('rems_deal_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['account_rems_deal_stage_reviews','account_rems_deal_receipts','account_rems_deals'] as $table) {
            if (Schema::hasTable($table) && \Illuminate\Support\Facades\DB::table($table)->exists()) {
                throw new RuntimeException('REMS deal register table '.$table.' contains business records. Destructive rollback is blocked.');
            }
        }
        if (Schema::hasTable('account_commission_allocations') && Schema::hasColumn('account_commission_allocations','rems_deal_id')) {
            if (\Illuminate\Support\Facades\DB::table('account_commission_allocations')->whereNotNull('rems_deal_id')->exists()) {
                throw new RuntimeException('Commission allocations reference REMS deals; rollback is blocked.');
            }
            Schema::table('account_commission_allocations', fn (Blueprint $t) => $t->dropColumn('rems_deal_id'));
        }
        Schema::dropIfExists('account_rems_deal_stage_reviews');
        Schema::dropIfExists('account_rems_deal_receipts');
        Schema::dropIfExists('account_rems_deals');
    }
};
