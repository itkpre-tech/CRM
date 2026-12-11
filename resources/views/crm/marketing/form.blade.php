@extends('crm.layout')
@section('title',$title)
@section('content')
@include('crm.marketing.style')
<div class="page-header"><div><p class="eyebrow">MARKETING / REMS WORKSPACE</p><h1>{{ $title }}</h1></div><a class="btn" href="{{ route('crm.marketing.index',$page) }}">Back to list</a></div>
<section class="card mk-panel"><form method="post" action="{{ $record?route('crm.marketing.update',[$page,$record->id]):route('crm.marketing.store',$page) }}">
@csrf
@if($record)
@method('PUT')
@endif
<div class="mk-grid">
@foreach($fields as $key=>$f)
@php
    [$label,$type,$required]=$f;
    $value=old($key,$record?->$key??$prefill[$key]??($key==='activity_type'&&$page==='advertisement'?'advertising':''));
@endphp
<div class="form-field {{ $type==='textarea'?'mk-wide':'' }}"><label for="mk-{{ $key }}">{{ $label }} {{ $required?'*':'' }}</label>
@if($type==='select' || $type==='relation')
<select id="mk-{{ $key }}" name="{{ $key }}" @required($required)><option value="">Select</option>
@if($type==='relation')
@foreach($refs[$key]??[] as $option)
<option value="{{ $option->id }}" @selected((string)$value===(string)$option->id)>{{ $option->label }} (#{{ $option->id }})</option>
@endforeach
@else
@foreach($f[3] as $option)
<option value="{{ $option }}" @selected((string)$value===(string)$option)>{{ ucfirst(str_replace('_',' ',$option)) }}</option>
@endforeach
@endif
</select>
@elseif($type==='textarea')
<textarea id="mk-{{ $key }}" name="{{ $key }}" rows="3" maxlength="10000" @required($required)>{{ $value }}</textarea>
@elseif($type==='checkbox')
<input type="hidden" name="{{ $key }}" value="0"><input type="checkbox" id="mk-{{ $key }}" name="{{ $key }}" value="1" @checked((bool)$value)>
@else
<input id="mk-{{ $key }}" name="{{ $key }}" type="{{ $type==='money'?'number':$type }}" value="{{ $value }}" @required($required)
@if($type==='money')
min="0" step="0.01" max="99999999999999.99"
@endif
>
@endif
</div>
@endforeach
</div><div class="mk-actions"><button class="btn primary" type="submit">Save</button><a class="btn" href="{{ $record?route('crm.marketing.show',[$page,$record->id]):route('crm.marketing.index',$page) }}">Cancel</a></div></form></section>
@if($page==='developer-contracts')
<p class="subtext">Save the contract first, then add payment plans, installments and witnesses from its detail page.</p>
@elseif($page==='partnership-contracts')
<p class="subtext">Save the contract first, then add witnesses from its detail page.</p>
@endif
@endsection
