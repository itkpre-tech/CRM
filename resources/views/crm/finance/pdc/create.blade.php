@extends('crm.layout')
@section('title',\App\Support\Crm::t('New PDC Cheque','إضافة شيك مؤجل'))
@section('content')
@php $T=fn($e,$a)=>\App\Support\Crm::t($e,$a); @endphp
<div class="page-header"><div><p class="eyebrow">ACCOUNTING / PDC</p><h1>{{ $T('Register Cheque','تسجيل شيك مؤجل') }}</h1><p class="subtext">{{ $T('A tracking record, not an accounting receipt.','سجل للمتابعة فقط وليس إيصالًا ماليًا.') }}</p></div><a class="btn" href="{{ route('crm.pdc.index') }}">{{ $T('Back','عودة') }}</a></div>
@if($errors->any())<div class="notice" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<form class="card card-body kp-fin-form" method="post" action="{{ route('crm.pdc.store') }}">@csrf
 <div class="fin-form">
 <label class="form-field">{{ $T('Cheque Number','رقم الشيك') }} <input name="cheque_no" required maxlength="80" value="{{ old('cheque_no') }}"></label>
 <label class="form-field">{{ $T('Bank','البنك') }} <input name="bank_name" required maxlength="150" value="{{ old('bank_name') }}"></label>
 <label class="form-field">{{ $T('Cheque Type','نوع الشيك') }}<select name="cheque_type" required>@foreach(['rent'=>['Rent','إيجار'],'security_deposit'=>['Security deposit','تأمين'],'maintenance'=>['Maintenance','صيانة'],'brokerage'=>['Brokerage','عمولة'],'other'=>['Other','أخرى']] as $key=>$title)<option value="{{ $key }}" @selected(old('cheque_type','rent')===$key)>{{ $T($title[0],$title[1]) }}</option>@endforeach</select></label>
 <label class="form-field">{{ $T('Payer / Tenant','الدافع / المستأجر') }} <select name="contact_id" required><option value="">—</option>@foreach($contacts as $contact)<option value="{{ $contact->id }}" @selected(old('contact_id')==$contact->id)>{{ $contact->name }}</option>@endforeach</select></label>
 <label class="form-field">{{ $T('Lease (optional)','عقد الإيجار (اختياري)') }} <select name="lease_id"><option value="">—</option>@foreach($leases as $lease)<option value="{{ $lease->id }}" @selected(old('lease_id')==$lease->id)>{{ $lease->contract_no }} · {{ $lease->property_name }} / {{ $lease->unit_number }}</option>@endforeach</select></label>
 <label class="form-field">{{ $T('Cheque date','تاريخ الشيك') }} <input type="date" name="cheque_date" value="{{ old('cheque_date',date('Y-m-d')) }}" required></label>
 <label class="form-field">{{ $T('Received on','تاريخ الاستلام') }} <input type="date" name="received_on" value="{{ old('received_on',date('Y-m-d')) }}" required></label>
 <label class="form-field">{{ $T('Amount (AED)','المبلغ (درهم)') }} <input type="number" name="amount" min="0.01" step="0.01" required value="{{ old('amount') }}"></label>
 <label class="form-field fin-span">{{ $T('Notes','ملاحظات') }} <textarea name="notes" rows="3">{{ old('notes') }}</textarea></label>
 </div><div class="kp-fin-actions"><button class="btn primary">{{ $T('Save cheque','حفظ الشيك') }}</button><a class="btn" href="{{ route('crm.pdc.index') }}">{{ $T('Cancel','إلغاء') }}</a></div>
</form>
@endsection
