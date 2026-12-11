<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('installments', function(Blueprint $t){
            $t->string('collection_state',20)->default('scheduled')->index();
            $t->decimal('penalty_amount',16,2)->default(0);
            $t->string('payment_mode',30)->nullable();
            $t->string('payment_description',190)->nullable();
            $t->string('paid_as',100)->nullable();
            $t->string('bank_description',190)->nullable();
            $t->date('collection_date')->nullable();
            $t->unsignedBigInteger('source_installment_id')->nullable();
        });
        Schema::create('installment_events',function(Blueprint $t){
            $t->id();$t->foreignId('installment_id')->constrained('installments');$t->string('action',30);$t->json('details');$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
        });
        Schema::create('installment_landlord_banks',function(Blueprint $t){
            $t->id();$t->foreignId('landlord_id')->constrained('contacts');$t->string('bank_name',190);$t->string('bank_code',80)->nullable();$t->string('branch',190)->nullable();$t->text('account_ciphertext');$t->string('account_last4',4);$t->boolean('active')->default(true);$t->timestamps();
        });
        Schema::create('installment_settlements',function(Blueprint $t){
            $t->id();$t->string('reference',80)->unique();$t->foreignId('property_id')->constrained('properties');$t->foreignId('landlord_id')->constrained('contacts');$t->date('period_from');$t->date('period_to');$t->date('settled_on');$t->decimal('amount',16,2);$t->text('notes')->nullable();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
        });
        Schema::create('installment_settlement_items',function(Blueprint $t){
            $t->id();$t->foreignId('settlement_id')->constrained('installment_settlements');$t->foreignId('installment_id')->unique()->constrained('installments');$t->decimal('amount',16,2);$t->date('received_on');
        });
        Schema::create('installment_settlement_allocations',function(Blueprint $t){
            $t->id();$t->foreignId('settlement_id')->constrained('installment_settlements');$t->foreignId('bank_id')->constrained('installment_landlord_banks');$t->decimal('amount',16,2);$t->unique(['settlement_id','bank_id'],'inst_settlement_bank_unique');
        });
        Schema::create('installment_receipt_corrections',function(Blueprint $t){
            $t->id();$t->foreignId('original_payment_id')->unique()->constrained('payments');$t->foreignId('replacement_payment_id')->nullable()->constrained('payments');$t->foreignId('reversal_journal_id')->constrained('journal_entries');$t->text('reason');$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
        });
    }
    public function down(): void {
        // Do not allow an ordinary rollback to erase financial audit history.
        throw new RuntimeException('Installment financial history is retained. Restore a verified pre-upgrade backup for rollback.');
    }
};
