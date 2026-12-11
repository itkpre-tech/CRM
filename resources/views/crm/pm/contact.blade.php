@extends('crm.layout')
@section('title',\App\Support\Crm::t($kind==='owner'?'Add Owner':'Add Tenant',$kind==='owner'?'إضافة مالك':'إضافة مستأجر'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar);$isOwner=$kind==='owner';$title=$isOwner?$t('New Property Owner','إضافة مالك جديد'):$t('New Tenant','إضافة مستأجر جديد'); @endphp
<div class="page-header"><div><p class="eyebrow">PROPERTY MANAGEMENT / {{ strtoupper($kind) }}</p><h1>{{ $title }}</h1><p class="subtext">{{ $isOwner?$t('Enter the owner details. The next step lets you connect a property to this owner.','أدخل بيانات المالك، ثم اربطه بالعقار في الخطوة التالية.'):$t('Enter the tenant details. The tenant will be linked to a unit when a lease is created.','أدخل بيانات المستأجر. يتم ربطه بوحدة محددة عند إنشاء عقد الإيجار.') }}</p></div><a class="btn" href="{{ route('crm.pm.index') }}">← {{ $t('Property workspace','إدارة العقارات') }}</a></div>
<div class="card pm-editor"><div class="card-head"><h2>{{ $t('Contact information','معلومات جهة الاتصال') }}</h2><small>* {{ $t('Required','إلزامي') }}</small></div>
<form method="post" action="{{ route('crm.pm.contact.store',$kind) }}">@csrf @if($unit)<input type="hidden" name="unit_id" value="{{ $unit->id }}">@endif
<div class="card-body"><div class="form-grid">
<div class="form-field"><label for="pm-name">{{ $t('Full name','الاسم الكامل') }} *</label><input id="pm-name" name="name" required maxlength="500" value="{{ old('name') }}" autocomplete="name"></div>
<div class="form-field"><label for="pm-phone">{{ $t('Phone','الهاتف') }}</label><input id="pm-phone" name="phone" type="tel" maxlength="100" value="{{ old('phone') }}"></div>
<div class="form-field"><label for="pm-email">{{ $t('Email','البريد الإلكتروني') }}</label><input id="pm-email" name="email" type="email" value="{{ old('email') }}"></div>
<div class="form-field"><label for="pm-nationality">{{ $t('Nationality','الجنسية') }}</label><input id="pm-nationality" name="nationality" value="{{ old('nationality') }}"></div>
<div class="form-field"><label for="pm-eid">{{ $t('Emirates ID','الهوية الإماراتية') }}</label><input id="pm-eid" name="emirates_id" value="{{ old('emirates_id') }}"></div>
<div class="form-field"><label for="pm-company">{{ $t('Company (optional)','الشركة (اختياري)') }}</label><input id="pm-company" name="company" value="{{ old('company') }}"></div>
<div class="form-field full"><label for="pm-address">{{ $t('Address','العنوان') }}</label><textarea id="pm-address" name="address">{{ old('address') }}</textarea></div>
<div class="form-field full"><label for="pm-notes">{{ $t('Notes','ملاحظات') }}</label><textarea id="pm-notes" name="notes">{{ old('notes') }}</textarea></div>
</div>@if($unit)<p class="pm-context">{{ $t('Continue with lease for unit','الانتقال بعد الحفظ لعقد الوحدة') }}: <strong>{{ $unit->unit_number }}</strong></p>@endif</div>
<div class="form-actions"><a href="{{ route('crm.pm.index') }}" class="btn">{{ $t('Cancel','إلغاء') }}</a><button type="submit" class="btn primary">✓ {{ $t('Save & continue','حفظ ومتابعة') }}</button></div></form></div>
@endsection
