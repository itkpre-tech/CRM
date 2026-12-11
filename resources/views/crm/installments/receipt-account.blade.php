<div><label>Receipt account<select name="account_id" required><option value="">Select active account</option>
@foreach($accounts as $account)
    <option value="{{ $account->id }}">{{ $account->code }} · {{ $account->name }}</option>
@endforeach
</select></label></div>
<div><label>Bank reference<input name="bank_reference" maxlength="190" value="{{ $payment->bank_reference??'' }}"></label></div>
