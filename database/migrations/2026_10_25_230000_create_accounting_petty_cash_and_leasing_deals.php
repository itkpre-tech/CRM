<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
 public function up():void {
   // Fail BEFORE creating tables if a reserved GL code already has an incompatible type.
   foreach (['1010'=>'asset','2200'=>'liability','4200'=>'income','5200'=>'expense','5300'=>'expense'] as $code=>$type) {
     $existing=DB::table('accounts')->where('code',$code)->first();
     if($existing && $existing->type!==$type)
       throw new RuntimeException('Account code '.$code.' must have type '.$type.'. Correct the chart of accounts first.');
   }
   Schema::create('petty_cash_funds',function(Blueprint $t){
     $t->id();$t->string('name',150)->unique();$t->foreignId('custodian_employee_id')->nullable()->constrained('employees')->nullOnDelete();
     $t->string('currency',3)->default('AED');$t->boolean('active')->default(true);$t->timestamps();
   });
   Schema::create('petty_cash_transactions',function(Blueprint $t){
     $t->id();$t->foreignId('fund_id')->constrained('petty_cash_funds');
     $t->enum('kind',['fund','expense','return']);$t->decimal('amount',16,2);$t->date('transaction_date');
     $t->string('category',100)->nullable();$t->string('reference',100)->nullable();$t->text('description');
     $t->string('receipt_path',500)->nullable();$t->string('receipt_name',255)->nullable();
     $t->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
     $t->foreignId('property_id')->nullable()->constrained('properties')->nullOnDelete();
     $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
     $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
     $t->timestamp('reviewed_at')->nullable();$t->string('status',20)->default('pending');$t->string('review_note',500)->nullable();
     $t->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();$t->timestamps();
     $t->index(['fund_id','status']);
   });
   Schema::create('leasing_deals',function(Blueprint $t){
     $t->id();$t->string('deal_no',60)->unique();$t->foreignId('lease_id')->constrained('leases');
     $t->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
     $t->foreignId('payer_contact_id')->constrained('contacts');
     $t->string('commission_mode',20);$t->decimal('commission_rate',8,4)->nullable();
     $t->decimal('commission_amount',16,2);$t->decimal('tax_rate',6,3)->default(0);
     $t->decimal('tax_amount',16,2)->default(0);$t->decimal('invoice_total',16,2);
     $t->decimal('employee_share_rate',6,3)->default(0);$t->decimal('employee_share_amount',16,2)->default(0);
     $t->string('status',20)->default('submitted');$t->string('notes',1000)->nullable();$t->text('review_note')->nullable();
     $t->foreignId('invoice_id')->nullable()->unique()->constrained('invoices')->nullOnDelete();
     $t->foreignId('payout_journal_id')->nullable()->unique()->constrained('journal_entries')->nullOnDelete();
     $t->date('paid_on')->nullable();$t->foreignId('payout_account_id')->nullable()->constrained('accounts')->nullOnDelete();
     $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
     $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('reviewed_at')->nullable();
     $t->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
     $t->index(['lease_id','status']);
   });
   foreach([
      ['1010','Petty Cash - Company Funds','asset'],
      ['2200','Output VAT Payable - Brokerage','liability'],
      ['4200','Brokerage Commission Income','income'],
      ['5200','Employee Commission Expenses','expense'],
      ['5300','Petty Cash Operating Expenses','expense'],
   ] as [$code,$name,$type]) {
     if(($existing=DB::table('accounts')->where('code',$code)->first()) && $existing->type!==$type)throw new RuntimeException('Chart of accounts code '.$code.' must have type '.$type.'. Resolve the conflict before installing V10.');
     if(!$existing){
       DB::table('accounts')->insert(['code'=>$code,'name'=>$name,'type'=>$type,'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
     }
   }
 }
 public function down():void {
   // Records may contain posted financial transactions; never erase them by rollback.
   if(DB::table('leasing_deals')->exists()||DB::table('petty_cash_transactions')->exists()){
     throw new RuntimeException('Accounting V10 contains financial records. Back up and reverse manually; destructive rollback disabled.');
   }
   Schema::dropIfExists('leasing_deals');Schema::dropIfExists('petty_cash_transactions');Schema::dropIfExists('petty_cash_funds');
 }
};
