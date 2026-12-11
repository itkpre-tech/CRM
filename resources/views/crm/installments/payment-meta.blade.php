<div><label>Payment description<input name="payment_description" maxlength="190" value="{{ $entry?->payment_description??'' }}"></label></div>
<div><label>Payment mode<select name="method" @required($requireMode??false)><option value="">Select mode</option>
@foreach(\App\Support\Installments::MODES as $mode)
    <option value="{{ $mode }}" @selected(($entry?->payment_mode??null)===$mode)>{{ ucfirst(str_replace('_',' ',$mode)) }}</option>
@endforeach
</select></label></div>
<div><label>Bank / branch<input name="bank_description" maxlength="190" value="{{ $entry?->bank_description }}"></label></div>
<div><label>Paid as<input name="paid_as" maxlength="100" list="inst-paid-as" value="{{ $entry?->paid_as }}" placeholder="Rent, deposit, etc."></label></div>
