@extends('crm.layout')
@section('title',\App\Support\Crm::t('Add Unit','إضافة وحدة'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar);@endphp
<div class="page-header"><div><p class="eyebrow">PROPERTY MANAGEMENT / {{ $property->reference }}</p><h1>{{ $t('Add a Unit','إضافة وحدة') }}</h1><p class="subtext">{{ $t('New unit in','وحدة جديدة ضمن') }} <strong>{{ $property->title }}</strong></p></div><a class="btn" href="{{ auth()->user()->canResource('units','view') ? route('crm.property.overview',$property->id) : route('crm.pm.index') }}">← {{ $t('Property 360','ملف العقار') }}</a></div>
<div class="card pm-editor"><div class="card-head"><h2>{{ $t('Unit information','معلومات الوحدة') }}</h2><small>{{ $t('Assigned automatically to this property','سيتم ربطها تلقائيًا بهذا العقار') }}</small></div>
<form method="post" action="{{ route('crm.pm.unit.store',$property->id) }}">@csrf<div class="card-body"><div class="form-grid">
<div class="form-field"><label for="pm-unit-no">{{ $t('Unit number','رقم الوحدة') }} *</label><input id="pm-unit-no" name="unit_number" required maxlength="500" value="{{ old('unit_number') }}" placeholder="A-101"></div>
<div class="form-field"><label for="pm-floor">{{ $t('Floor','الطابق') }}</label><input id="pm-floor" name="floor" value="{{ old('floor') }}"></div>
<div class="form-field"><label for="pm-utype">{{ $t('Unit type','نوع الوحدة') }}</label><select name="unit_type" id="pm-utype">@foreach(['studio'=>['Studio','استوديو'],'apartment'=>['Apartment','شقة'],'villa'=>['Villa','فيلا'],'office'=>['Office','مكتب'],'retail'=>['Retail','محل'],'warehouse'=>['Warehouse','مستودع'],'land'=>['Land','أرض']] as $key=>$l)<option value="{{ $key }}" @selected(old('unit_type','apartment')===$key)>{{ $t($l[0],$l[1]) }}</option>@endforeach</select></div>
<div class="form-field"><label for="pm-beds">{{ $t('Bedrooms','غرف النوم') }}</label><input id="pm-beds" name="bedrooms" type="number" min="0" step="1" value="{{ old('bedrooms') }}"></div>
<div class="form-field"><label for="pm-area">{{ $t('Area (sq ft)','المساحة (قدم²)') }}</label><input id="pm-area" name="area_sqft" type="number" step="0.01" min="0" value="{{ old('area_sqft') }}"></div>
<div class="form-field"><label for="pm-rent">{{ $t('Annual rent (AED)','الإيجار السنوي (درهم)') }}</label><input id="pm-rent" name="annual_rent" type="number" step="0.01" min="0" value="{{ old('annual_rent') }}"></div>
<div class="form-field"><label for="pm-sale">{{ $t('Sale price (AED)','سعر البيع (درهم)') }}</label><input id="pm-sale" name="sale_price" type="number" step="0.01" min="0" value="{{ old('sale_price') }}"></div>
<div class="form-field"><label for="pm-availability">{{ $t('Availability','حالة الوحدة') }}</label><select id="pm-availability" name="availability"><option value="available" @selected(old('availability','available')==='available')>{{ $t('Available','متاحة') }}</option><option value="maintenance" @selected(old('availability')==='maintenance')>{{ $t('Maintenance','تحت الصيانة') }}</option></select></div>
</div></div><div class="form-actions"><a class="btn" href="{{ auth()->user()->canResource('units','view') ? route('crm.property.overview',$property->id) : route('crm.pm.index') }}">{{ $t('Cancel','إلغاء') }}</a><button class="btn primary">✓ {{ $t('Save & assign tenant','حفظ وتحديد المستأجر') }}</button></div></form></div>
@endsection
