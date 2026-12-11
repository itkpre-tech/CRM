@php
    $suffix=$type.'-'.($detail?->id??'new').'-'.($planId??'none');
@endphp
<form class="mk-panel" method="post" action="{{ $detail?route('crm.marketing.child.change',[$page,$record->id,$type,$detail->id]):route('crm.marketing.child.store',[$page,$record->id,$type]) }}">
@csrf
@if($detail)
@method('PUT')
@endif
<div class="mk-grid">
@if($type==='witness')
<div class="form-field"><label for="name-{{ $suffix }}">Witness name *</label><input id="name-{{ $suffix }}" name="name" value="{{ $detail?->name }}" maxlength="190" required></div>
<div class="form-field"><label for="pass-{{ $suffix }}">Passport number (optional)</label><input id="pass-{{ $suffix }}" name="passport_no" type="password" maxlength="100" autocomplete="new-password" placeholder="{{ $detail?->passport_no?'Leave blank to keep existing value':'Optional' }}"></div>
<div class="form-field"><label for="expiry-{{ $suffix }}">Passport expiry</label><input id="expiry-{{ $suffix }}" type="date" name="passport_expiry" value="{{ $detail?->passport_expiry }}"></div>
<div class="form-field"><label for="employer-{{ $suffix }}">Employer</label><input id="employer-{{ $suffix }}" name="employer" value="{{ $detail?->employer }}" maxlength="190"></div>
<div class="form-field mk-wide"><label for="desc-{{ $suffix }}">Description</label><textarea id="desc-{{ $suffix }}" name="description" rows="2" maxlength="5000">{{ $detail?->description }}</textarea></div>
@else
<div class="form-field"><label for="desc-{{ $suffix }}">Description *</label><input id="desc-{{ $suffix }}" name="description" value="{{ $detail?->description }}" maxlength="190" required></div>
@if($type==='installment')
<input type="hidden" name="plan_id" value="{{ $planId }}">
<div class="form-field"><label for="days-{{ $suffix }}">Number of days *</label><input id="days-{{ $suffix }}" name="days" type="number" min="0" max="36500" value="{{ $detail?->days??0 }}" required></div>
@foreach(['amount'=>'Installment amount','commission'=>'Commission'] as $key=>$label)
<div class="form-field"><label for="mode-{{ $key }}-{{ $suffix }}">{{ $label }} mode *</label><select id="mode-{{ $key }}-{{ $suffix }}" name="{{ $key }}_mode"><option value="fixed" @selected(($detail?->{$key.'_mode'}??'fixed')==='fixed')>Fixed AED</option><option value="percent" @selected(($detail?->{$key.'_mode'}??'fixed')==='percent')>Percentage</option></select></div>
<div class="form-field"><label for="value-{{ $key }}-{{ $suffix }}">{{ $label }} *</label><input id="value-{{ $key }}-{{ $suffix }}" name="{{ $key }}" type="number" step="0.01" min="0" max="99999999999999.99" value="{{ $detail?->$key??0 }}" required></div>
@endforeach
@endif
@endif
</div><div class="mk-actions"><button class="btn primary" type="submit">{{ $detail?'Save changes':'Add '.$type }}</button></div></form>
@if($detail)
<form method="post" class="mk-inline-form" action="{{ route('crm.marketing.child.change',[$page,$record->id,$type,$detail->id]) }}" onsubmit="return confirm('Archive this detail? Archiving a plan also archives its installments.')">
@csrf
@method('DELETE')
<button type="submit" class="btn tiny">Archive {{ $type }}</button></form>
@endif
