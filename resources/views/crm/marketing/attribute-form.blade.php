@php
    $suffix=$attribute?->id??'new';
    $types=$page==='contacts'?['phone','address','contact_person']:['facing','specification','facility'];
@endphp
<form method="post" class="mk-panel" action="{{ $attribute?route('crm.marketing.attribute.change',[$page,$record->id,$attribute->id]):route('crm.marketing.attribute.store',[$page,$record->id]) }}">
@csrf
@if($attribute)
@method('PUT')
@endif
<div class="mk-grid">
<div class="form-field"><label for="kind-{{ $suffix }}">Type *</label><select id="kind-{{ $suffix }}" name="kind" required>
@foreach($types as $type)
<option value="{{ $type }}" @selected($attribute?->kind===$type)>{{ ucfirst(str_replace('_',' ',$type)) }}</option>
@endforeach
</select></div>
<div class="form-field"><label for="label-{{ $suffix }}">Label *</label><input id="label-{{ $suffix }}" name="label" value="{{ $attribute?->label }}" maxlength="190" required></div>
<div class="form-field"><label for="value-{{ $suffix }}">Value *</label><textarea id="value-{{ $suffix }}" name="value" rows="2" maxlength="5000" required>{{ $attribute?->value }}</textarea></div>
<div class="form-field"><label for="remarks-{{ $suffix }}">Remarks</label><textarea id="remarks-{{ $suffix }}" name="remarks" rows="2" maxlength="5000">{{ $attribute?->remarks }}</textarea></div>
</div><div class="mk-actions"><button class="btn primary" type="submit">{{ $attribute?'Save':'Add detail' }}</button></div></form>
@if($attribute)
<form method="post" action="{{ route('crm.marketing.attribute.change',[$page,$record->id,$attribute->id]) }}" onsubmit="return confirm('Archive this detail?')">
@csrf
@method('DELETE')
<button class="btn tiny" type="submit">Archive detail</button></form>
@endif
