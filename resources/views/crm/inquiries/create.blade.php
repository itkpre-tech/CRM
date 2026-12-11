@extends('crm.layout')
@section('title',\App\Support\Crm::t('Receive Inquiry','استلام استفسار'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar);@endphp
<div class="page-header"><div><p class="eyebrow">CALL CENTER / INTAKE</p><h1>{{ $t('Receive a new inquiry','استلام استفسار جديد') }}</h1><p class="subtext">{{ $t('Select an existing client, or add a new one. The system will create a linked lead automatically.','اختر عميلاً مسجلاً أو أضف عميلاً جديداً، وسيتم إنشاء Lead مرتبط تلقائياً.') }}</p></div><a class="btn" href="{{ route('crm.inquiries.index') }}">← {{ $t('Inquiries','الاستفسارات') }}</a></div>
<form method="post" action="{{ route('crm.inquiries.store') }}" class="inq-form">@csrf
 <section class="card"><div class="card-head"><h2><span class="inq-step">01</span> {{ $t('Customer information','معلومات العميل') }}</h2></div><div class="card-body"><div class="form-grid">
 <div class="form-field full"><label>{{ $t('Choose an existing contact (optional)','اختر عميلاً موجوداً (اختياري)') }}</label><select name="contact_id" id="inqContact"><option value="">{{ $t('New customer — fill in details below','عميل جديد — أدخل بياناته أدناه') }}</option>@foreach($contacts as $contact)<option value="{{ $contact->id }}" @selected((string)old('contact_id')===(string)$contact->id)>{{ $contact->name }} — {{ $contact->phone }}</option>@endforeach</select><small class="muted">{{ $t('For an existing customer, new details below are not saved over the original profile.','عند اختيار عميل موجود لن يتم تعديل بيانات ملفه السابق.') }}</small></div>
 <div class="form-field"><label>{{ $t('Client name','اسم العميل') }}</label><input name="name" maxlength="500" value="{{ old('name') }}" placeholder="{{ $t('Full name','الاسم الكامل') }}"></div>
 <div class="form-field"><label>{{ $t('Phone','الهاتف') }}</label><input name="phone" dir="ltr" maxlength="100" value="{{ old('phone') }}" placeholder="050..."></div>
 <div class="form-field"><label>{{ $t('Email','البريد الإلكتروني') }}</label><input name="email" type="email" dir="ltr" value="{{ old('email') }}"></div>
 </div></div></section>
 <section class="card"><div class="card-head"><h2><span class="inq-step">02</span> {{ $t('Request and destination','الاستفسار والقسم المستلم') }}</h2></div><div class="card-body"><div class="form-grid">
 <div class="form-field"><label>{{ $t('Send to department','توجيه إلى قسم') }} *</label><select name="department" id="inqDepartment" required><option value="leasing" @selected(old('department','leasing')==='leasing')>{{ $t('Leasing','التأجير') }}</option><option value="selling" @selected(old('department')==='selling')>{{ $t('Local Sales','المبيعات المحلية') }}</option></select></div>
 <div class="form-field"><label>{{ $t('Source','مصدر الاستفسار') }} *</label><select name="source" required>@foreach(['phone'=>'Phone / اتصال','website'=>'Website / موقع','whatsapp'=>'WhatsApp','walk_in'=>'Walk-in / زيارة','referral'=>'Referral / توصية','social'=>'Social / تواصل','campaign'=>'Campaign / حملة','other'=>'Other / أخرى'] as $value=>$label)<option value="{{ $value }}" @selected(old('source','phone')===$value)>{{ $label }}</option>@endforeach</select></div>
 <div class="form-field"><label>{{ $t('Priority','الأولوية') }} *</label><select name="priority" required>@foreach(['normal'=>'Normal / عادية','high'=>'High / عالية','urgent'=>'Urgent / عاجلة'] as $value=>$label)<option value="{{ $value }}" @selected(old('priority','normal')===$value)>{{ $label }}</option>@endforeach</select></div>
 <div class="form-field"><label>{{ $t('Budget (AED, optional)','الميزانية بالدرهم (اختياري)') }}</label><input name="budget" type="number" min="0" step="0.01" value="{{ old('budget') }}"></div>
 @if($units->count())<div class="form-field"><label>{{ $t('Interested unit','الوحدة المطلوبة') }}</label><select name="interested_unit_id"><option value="">{{ $t('No specific unit','بدون وحدة محددة') }}</option>@foreach($units as $unit)<option value="{{ $unit->id }}" @selected((string)old('interested_unit_id')===(string)$unit->id)>{{ $unit->unit_number }} (#{{ $unit->id }})</option>@endforeach</select></div>@endif
 <div class="form-field"><label>{{ $t('Next follow-up','موعد المتابعة') }}</label><input name="next_follow_up" type="datetime-local" value="{{ old('next_follow_up') }}"></div>
 @if(auth()->user()->canPermission('call_center.inquiries_assign'))<div class="form-field"><label>{{ $t('Assign to employee (optional)','توزيع على موظف (اختياري)') }}</label><select name="assigned_employee_id" id="inqAgent"><option value="">{{ $t('Keep unassigned','يبقى بدون موظف') }}</option>@foreach($agents as $department=>$staff)@foreach($staff as $employee)<option value="{{ $employee['id'] }}" data-department="{{ $department }}" @selected((string)old('assigned_employee_id')===(string)$employee['id'])>{{ $employee['name'] }}</option>@endforeach @endforeach</select><small class="muted">{{ $t('Only active employees with an enabled account and inquiry permission appear.','يظهر الموظفون النشطون الذين لديهم حساب وصلاحية عرض الاستفسارات فقط.') }}</small></div>@endif
 @foreach(\App\Support\CallCenter::META as $field=>$label)
 <div class="form-field"><label for="inq-{{ $field }}">{{ $label }}</label><input id="inq-{{ $field }}" name="{{ $field }}" maxlength="190" value="{{ old($field) }}"></div>
 @endforeach
 <div class="form-field full"><label>{{ $t('What does the customer need?','تفاصيل طلب العميل') }} *</label><textarea name="requirements" maxlength="10000" rows="4" required placeholder="{{ $t('Property type, location, rooms, timeframe, preferences...','نوع العقار والمنطقة والغرف والمدة والملاحظات...') }}">{{ old('requirements') }}</textarea></div>
 </div></div></section>
 <div class="form-actions"><a class="btn" href="{{ route('crm.inquiries.index') }}">{{ $t('Cancel','إلغاء') }}</a><button class="btn primary" type="submit">✓ {{ $t('Save inquiry & client lead','حفظ الاستفسار وربط العميل') }}</button></div>
</form>
@push('scripts')<script>
(function(){const dept=document.getElementById('inqDepartment'), staff=document.getElementById('inqAgent');if(!dept||!staff)return;
function sync(){Array.from(staff.options).forEach(o=>{if(!o.value)return;const visible=o.dataset.department===dept.value;o.hidden=!visible;o.disabled=!visible;});if(staff.selectedOptions.length&&staff.selectedOptions[0].disabled)staff.value='';}
dept.addEventListener('change',sync);sync();})();
</script>@endpush
@endsection
