<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('pdc_cheques', function(Blueprint $t){
            $t->id();
            $t->string('cheque_no',80);
            $t->string('bank_name',150);
            $t->string('cheque_type',40)->default('rent');
            $t->foreignId('contact_id')->constrained('contacts');
            $t->foreignId('lease_id')->nullable()->constrained('leases')->nullOnDelete();
            $t->date('cheque_date');$t->date('received_on');
            $t->decimal('amount',16,2);
            $t->string('status',20)->default('received');
            $t->string('last_reference',100)->nullable();$t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status','cheque_date']);
            $t->unique(['contact_id','bank_name','cheque_no'],'pdc_cheque_bank_payer_unique');
        });
        Schema::create('pdc_cheque_events',function(Blueprint $t){
            $t->id();$t->foreignId('cheque_id')->constrained('pdc_cheques');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action',35);$t->text('details')->nullable();$t->timestamp('created_at');
            $t->index(['cheque_id','created_at']);
        });
    }
    public function down(): void {
        if(Schema::hasTable('pdc_cheques') && DB::table('pdc_cheques')->exists())
            throw new RuntimeException('PDC data exists. This migration cannot be rolled back destructively.');
        Schema::dropIfExists('pdc_cheque_events');
        Schema::dropIfExists('pdc_cheques');
    }
};
