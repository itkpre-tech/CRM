<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Services\CrmLedger;

class AccountsWorkflowController extends Controller
{
    private function allow(Request $r, string $permission): void
    {
        abort_unless($r->user()->canPermission($permission), 403);
    }

    public function payCommission(Request $r, int $id)
    {
        $this->allow($r, 'accounting.commission_pay');
        $data = $r->validate([
            'paid_on' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', Rule::in(['bank_transfer', 'cash', 'cheque'])],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'account_id' => ['required', 'integer', Rule::exists('accounts','id')->whereNull('deleted_at')->where('status','active')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($data['paid_on'] > now()->toDateString()) throw ValidationException::withMessages(['paid_on'=>'Future commission payout date not allowed.']);
        DB::transaction(function () use ($r, $id, $data) {
            $allocation = DB::table('account_commission_allocations')->where('id', $id)->lockForUpdate()->first();
            abort_unless($allocation, 404);
            if (!in_array($allocation->status, ['approved', 'partially_paid'], true)) {
                throw ValidationException::withMessages(['amount' => 'Only approved commission allocations can be paid.']);
            }
            $paid = (float) DB::table('account_commission_payments')->where('allocation_id', $id)->sum('amount');
            $remaining = round((float) $allocation->amount - $paid, 2);
            if ((float) $data['amount'] > $remaining) {
                throw ValidationException::withMessages(['amount' => 'Payment exceeds the remaining commission balance of AED '.number_format($remaining, 2).'.']);
            }
            $account=DB::table('accounts')->where('id',$data['account_id'])->whereNull('deleted_at')->where('status','active')->first();
            if(!$account||$account->type!=='asset'||$account->code==='1010')throw ValidationException::withMessages(['account_id'=>'Choose an active bank/general cash asset account, not petty cash.']);
            $paymentId=DB::table('account_commission_payments')->insertGetId([
                'allocation_id' => $id, 'paid_on' => $data['paid_on'], 'amount' => $data['amount'],
                'payment_method' => $data['payment_method'], 'payment_reference' => $data['payment_reference'] ?? null,
                'account_id'=>$account->id, 'notes' => $data['notes'] ?? null, 'paid_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $expenseCode=$allocation->recipient_type==='employee'?'5200':'5210';
            $journalRef='KP-ALLOC-PAY-'.$paymentId;
            CrmLedger::post($journalRef,$data['paid_on'],'Commission payout allocation #'.$id,CrmLedger::code($expenseCode),(int)$account->id,(float)$data['amount'],$r->user()->id);
            $journalId=DB::table('journal_entries')->where('entry_no',$journalRef)->value('id');
            DB::table('account_commission_payments')->where('id',$paymentId)->update(['journal_entry_id'=>$journalId]);
            $newPaid = round($paid + (float) $data['amount'], 2);
            DB::table('account_commission_allocations')->where('id', $id)->update([
                'status' => $newPaid >= (float) $allocation->amount ? 'paid' : 'partially_paid',
                'paid_on' => $data['paid_on'], 'payment_reference' => $data['payment_reference'] ?? null, 'updated_at' => now(),
            ]);
            $this->audit($r, 'account_commission_allocations', $id, 'commission_payment_recorded', ['amount' => $data['amount'], 'paid_total' => $newPaid]);
        });
        return back()->with('success', 'Commission payment recorded.');
    }

    public function repayLoan(Request $r, int $id)
    {
        $this->allow($r, 'accounting.loan_repay');
        $data = $r->validate([
            'paid_on' => ['required', 'date'], 'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', Rule::in(['bank_transfer', 'cash', 'cheque'])],
            'account_id' => ['required', 'integer', Rule::exists('accounts','id')->whereNull('deleted_at')->where('status','active')],
            'reference' => ['nullable', 'string', 'max:120'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($r, $id, $data) {
            $loan = DB::table('account_employee_loans')->where('id', $id)->lockForUpdate()->first();
            abort_unless($loan, 404);
            if ($loan->status !== 'active' || (float) $loan->balance <= 0) {
                throw ValidationException::withMessages(['amount' => 'This loan is not open for repayments.']);
            }
            if ((float) $data['amount'] > (float) $loan->balance) {
                throw ValidationException::withMessages(['amount' => 'Repayment exceeds the outstanding loan balance.']);
            }
            $account=DB::table('accounts')->where('id',$data['account_id'])->whereNull('deleted_at')->where('status','active')->first();
            if(!$account||$account->type!=='asset'||$account->code==='1010')throw ValidationException::withMessages(['account_id'=>'Choose an active bank/general cash asset account, not petty cash.']);
            $repaymentId=DB::table('account_employee_loan_repayments')->insertGetId([
                'loan_id' => $id, 'paid_on' => $data['paid_on'], 'amount' => $data['amount'],
                'payment_method' => $data['payment_method'], 'reference' => $data['reference'] ?? null,
                'account_id'=>$account->id, 'notes' => $data['notes'] ?? null, 'recorded_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $journalRef='KP-LOAN-REPAY-'.$repaymentId;
            CrmLedger::post($journalRef,$data['paid_on'],'Employee loan repayment '.$loan->loan_no,(int)$account->id,CrmLedger::code('1250'),(float)$data['amount'],$r->user()->id);
            $journalId=DB::table('journal_entries')->where('entry_no',$journalRef)->value('id');
            DB::table('account_employee_loan_repayments')->where('id',$repaymentId)->update(['journal_entry_id'=>$journalId]);
            $balance = round((float) $loan->balance - (float) $data['amount'], 2);
            DB::table('account_employee_loans')->where('id', $id)->update([
                'balance' => $balance, 'status' => $balance <= 0 ? 'settled' : 'active', 'updated_at' => now(),
            ]);
            $this->audit($r, 'account_employee_loans', $id, 'loan_repayment_recorded', ['amount' => $data['amount'], 'balance' => $balance]);
        });
        return back()->with('success', 'Loan repayment recorded.');
    }

    public function chequeBooks(Request $r)
    {
        $this->allow($r, 'accounting.cheques_view');
        $books = DB::table('account_cheque_books')->orderByDesc('id')->paginate(25);
        return view('crm.finance.cheque-books', compact('books'));
    }

    public function createChequeBook(Request $r)
    {
        $this->allow($r, 'accounting.cheque_books_manage');
        $d = $r->validate([
            'bank_name' => ['required', 'string', 'max:120'], 'account_name' => ['nullable', 'string', 'max:160'],
            'account_number_masked' => ['nullable', 'string', 'max:80'], 'book_reference' => ['required', 'string', 'max:80', 'unique:account_cheque_books,book_reference'],
            'first_cheque_no' => ['required', 'integer', 'min:1'], 'last_cheque_no' => ['required', 'integer', 'gt:first_cheque_no'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $d['next_cheque_no'] = $d['first_cheque_no']; $d['active'] = true; $d['created_by'] = $r->user()->id;
        $d['created_at'] = now(); $d['updated_at'] = now();
        $id = DB::table('account_cheque_books')->insertGetId($d);
        $this->audit($r, 'account_cheque_books', $id, 'created');
        return back()->with('success', 'Cheque book registered.');
    }

    private function audit(Request $r, string $resource, int $id, string $action, array $details = []): void
    {
        if (DB::getSchemaBuilder()->hasTable('audit_logs')) {
            DB::table('audit_logs')->insert(['user_id' => $r->user()->id, 'resource' => $resource, 'record_id' => $id,
                'action' => $action, 'details' => json_encode($details), 'ip' => $r->ip(), 'created_at' => now()]);
        }
    }
}
