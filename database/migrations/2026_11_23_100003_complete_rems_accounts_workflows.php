<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('account_cheque_books')) {
            Schema::create('account_cheque_books', function (Blueprint $t) {
                $t->id(); $t->string('bank_name',120); $t->string('account_name',160)->nullable();
                $t->string('account_number_masked',80)->nullable(); $t->string('book_reference',80)->unique();
                $t->unsignedBigInteger('first_cheque_no'); $t->unsignedBigInteger('last_cheque_no');
                $t->unsignedBigInteger('next_cheque_no'); $t->boolean('active')->default(true);
                $t->text('notes')->nullable(); $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps();
            });
        }
        if (Schema::hasTable('account_issued_cheques') && !Schema::hasColumn('account_issued_cheques','cheque_book_id')) {
            Schema::table('account_issued_cheques', function (Blueprint $t) {
                $t->unsignedBigInteger('cheque_book_id')->nullable()->index();
            });
        }
        if (Schema::hasTable('account_commission_allocations') && !Schema::hasColumn('account_commission_allocations','rems_deal_id')) {
            Schema::table('account_commission_allocations', function (Blueprint $t) {
                $t->unsignedBigInteger('rems_deal_id')->nullable()->index();
            });
        }
        if (Schema::hasTable('account_employee_loans')) {
            Schema::table('account_employee_loans', function (Blueprint $t) {
                if (!Schema::hasColumn('account_employee_loans','disbursement_account_id')) $t->unsignedBigInteger('disbursement_account_id')->nullable();
                if (!Schema::hasColumn('account_employee_loans','disbursement_journal_id')) $t->unsignedBigInteger('disbursement_journal_id')->nullable();
            });
        }
        if (!Schema::hasTable('account_commission_payments')) {
            Schema::create('account_commission_payments', function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('allocation_id')->index(); $t->date('paid_on');
                $t->decimal('amount',15,2); $t->string('payment_method',30); $t->string('payment_reference',120)->nullable();
                $t->unsignedBigInteger('account_id')->nullable(); $t->unsignedBigInteger('journal_entry_id')->nullable();
                $t->text('notes')->nullable(); $t->unsignedBigInteger('paid_by')->nullable(); $t->timestamps();
            });
        }
        if (!Schema::hasTable('account_employee_loan_repayments')) {
            Schema::create('account_employee_loan_repayments', function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('loan_id')->index(); $t->date('paid_on');
                $t->decimal('amount',15,2); $t->string('payment_method',30); $t->string('reference',120)->nullable();
                $t->unsignedBigInteger('account_id')->nullable(); $t->unsignedBigInteger('journal_entry_id')->nullable();
                $t->text('notes')->nullable(); $t->unsignedBigInteger('recorded_by')->nullable(); $t->timestamps();
            });
        }

        // Add only the source-required chart codes when they do not already exist.
        if (Schema::hasTable('accounts')) {
            foreach ([
                ['code'=>'1250','name'=>'Employee Loans Receivable','type'=>'asset','opening_balance'=>0],
                ['code'=>'5210','name'=>'Other / Agency Commission Expense','type'=>'expense','opening_balance'=>0],
            ] as $row) {
                $existing = DB::table('accounts')->where('code',$row['code'])->first();
                if (!$existing) {
                    $insert = ['code'=>$row['code'],'name'=>$row['name'],'type'=>$row['type'],'opening_balance'=>$row['opening_balance']??0,'status'=>'active','created_at'=>now(),'updated_at'=>now()];
                    $columns = Schema::getColumnListing('accounts');
                    $insert = array_intersect_key($insert,array_flip($columns));
                    DB::table('accounts')->insert($insert);
                } elseif (isset($existing->type) && $existing->type !== $row['type']) {
                    throw new RuntimeException('Chart account '.$row['code'].' exists with a conflicting account type; resolve it before migrating.');
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['account_employee_loan_repayments','account_commission_payments','account_cheque_books'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Accounts workflow table '.$table.' contains financial records. Back up and reverse records manually; destructive rollback is blocked.');
            }
        }
        Schema::dropIfExists('account_employee_loan_repayments');
        Schema::dropIfExists('account_commission_payments');
        if (Schema::hasTable('account_employee_loans')) {
            foreach (['disbursement_account_id','disbursement_journal_id'] as $c) if (Schema::hasColumn('account_employee_loans',$c)) Schema::table('account_employee_loans',fn(Blueprint $t)=>$t->dropColumn($c));
        }
        if (Schema::hasTable('account_commission_allocations') && Schema::hasColumn('account_commission_allocations','rems_deal_id')) Schema::table('account_commission_allocations',fn(Blueprint $t)=>$t->dropColumn('rems_deal_id'));
        if (Schema::hasTable('account_issued_cheques') && Schema::hasColumn('account_issued_cheques','cheque_book_id')) Schema::table('account_issued_cheques',fn(Blueprint $t)=>$t->dropColumn('cheque_book_id'));
        Schema::dropIfExists('account_cheque_books');
    }
};
