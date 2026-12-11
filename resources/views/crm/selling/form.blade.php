@extends('crm.layout')
@section('title',$title)
@section('content')
@include('crm.marketing.style')
<div class="page-header"><div><p class="eyebrow">SELLING / REMS WORKSPACE</p><h1>{{ $title }}</h1></div><a class="btn" href="{{ route('crm.selling.index',$page) }}">Back to list</a></div>
<section class="card mk-panel"><form method="post" action="{{ $record?route('crm.selling.update',[$page,$record->id]):route('crm.selling.store',$page) }}">
@csrf
@if(isset($prefill['parent']))
<input type="hidden" name="parent" value="{{ $prefill['parent'] }}">
@endif
@if($record)
@method('PUT')
@endif
<div class="mk-grid">
@if(!$record && $page==='clients' && ($consultants??collect())->isNotEmpty())
<div class="form-field"><label>Assigned consultant</label><select name="consultant_id"><option value="">My account</option>
@foreach($consultants as $consultant)
<option value="{{ $consultant->id }}" @selected((string)old('consultant_id')===(string)$consultant->id)>{{ $consultant->name }}</option>
@endforeach
</select></div>
@endif
@foreach($fields as $key=>$f)
@php
    [$label,$type,$required]=$f;
    $value=old($key,$record?->$key??$prefill[$key]??'');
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
</div><div class="mk-actions"><button class="btn primary" type="submit">Save</button><a class="btn" href="{{ $record?route('crm.selling.show',[$page,$record->id]):route('crm.selling.index',$page) }}">Cancel</a></div></form></section>
@endsection
