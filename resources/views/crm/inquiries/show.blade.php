@extends('crm.layout')
@section('title',\App\Support\Crm::t('Inquiry Details','تفاصيل الاستفسار'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar); $isDispatcher=auth()->user()->canPermission('call_center.inquiries_view'); @endphp
<div class="page-header"><div><p class="eyebrow">{{ $q->reference }} / CLIENT HANDOFF</p><h1>{{ $q->client_name }}</h1><p class="subtext">{{ $q->department==='leasing'?$t('Rental inquiry','استفسار تأجير'):$t('Local sales inquiry','استفسار مبيعات محلية') }} · {{ $t('Received','تاريخ الاستلام') }} {{ \Illuminate\Support\Carbon::parse($q->created_at)->format('d-m-Y H:i') }}</p></div><a class="btn" href="{{ route('crm.inquiries.index') }}">← {{ $t('Back to inbox','العودة للاستفسارات') }}</a></div>
<div class="inq-detail-grid"><div>
<section class="card inq-box"><div class="card-head"><h2>{{ $t('Client & request','العميل والطلب') }}</h2><span class="inq-pill">{{ ucfirst($q->status) }}</span></div><div class="card-body">
 <div class="inq-profile-grid">
  <div><small>{{ $t('Customer','العميل') }}</small><strong>{{ $q->client_name }}</strong></div>
  <div><small>{{ $t('Phone','الهاتف') }}</small><strong dir="ltr">{{ $q->client_phone?:'—' }}</strong></div>
  <div><small>{{ $t('Email','البريد') }}</small><strong dir="ltr">{{ $q->client_email?:'—' }}</strong></div>
  <div><small>{{ $t('Department','القسم') }}</small><strong>{{ $q->department==='leasing'?$t('Leasing','التأجير'):$t('Local Sales','المبيعات المحلية') }}</strong></div>
  <div><small>{{ $t('Assigned employee','الموظف المسؤول') }}</small><strong>{{ $q->agent_name??$t('Not assigned yet','لم يتم التوزيع') }}</strong></div>
  <div><small>{{ $t('Priority / source','الأولوية / المصدر') }}</small><strong>{{ ucfirst($q->priority) }} / {{ str_replace('_',' ',ucfirst($q->source)) }}</strong></div>
  <div><small>{{ $t('Budget','الميزانية') }}</small><strong>{{ $q->budget!==null?number_format((float)$q->budget,2).' AED':'—' }}</strong></div>
  <div><small>{{ $t('Next follow-up','المتابعة القادمة') }}</small><strong>{{ $q->next_follow_up?\Illuminate\Support\Carbon::parse($q->next_follow_up)->format('d-m-Y H:i'):'—' }}</strong></div>
  @if($unit)<div><small>{{ $t('Interested unit','الوحدة المطلوبة') }}</small><a href="{{ route('crm.resource.show',['units',$unit->id]) }}">{{ $unit->unit_number }} ↗</a></div>@endif
 </div>
 <div class="inq-profile-grid">
 @foreach(\App\Support\CallCenter::META as $field=>$label)
     @if(filled($q->$field ?? null))
         <div><small>{{ $label }}</small><strong>{{ $q->$field }}</strong></div>
     @endif
 @endforeach
 </div>
 <div class="inq-requirements"><small>{{ $t('Customer request','طلب العميل') }}</small><p>{{ $q->requirements }}</p></div>
 <div class="inq-links">
 @if($isDispatcher && auth()->user()->canPermission('call_center.inquiries_followup'))
     <a class="btn tiny" href="{{ route('crm.inquiries.edit',$q->id) }}">Edit inquiry</a>
 @endif
 @if($canCommunicate)
     <a class="btn tiny" href="#communications">Send Email / SMS</a>
 @endif

  @if(auth()->user()->canResource('contacts','view'))<a class="btn tiny" href="{{ route('crm.resource.show',['contacts',$q->contact_id]) }}">{{ $t('Client profile','ملف العميل') }} ↗</a>@endif
  @if(auth()->user()->canResource('calls','create') && auth()->user()->canResource('contacts','view'))<a class="btn tiny" href="{{ route('crm.resource.create',['calls','prefill_field'=>'contact_id','prefill_id'=>$q->contact_id]) }}">＋ {{ $t('Log call','تسجيل مكالمة') }}</a>@endif
  @if($q->lead_id && auth()->user()->canResource('leads','view'))<a class="btn tiny" href="{{ route('crm.resource.show',['leads',$q->lead_id]) }}">Lead #{{ $q->lead_id }} ↗</a>@endif
  @if($q->department==='leasing' && auth()->user()->canResource('leases','create') && auth()->user()->canResource('contacts','view'))<a class="btn tiny primary" href="{{ route('crm.resource.create',['leases','prefill_field'=>'tenant_contact_id','prefill_id'=>$q->contact_id]) }}">＋ {{ $t('Prepare Lease','إعداد عقد إيجار') }}</a>@endif
  @if($q->department==='selling' && auth()->user()->canResource('offers','create') && auth()->user()->canResource('leads','view'))<a class="btn tiny primary" href="{{ route('crm.resource.create',['offers','prefill_field'=>'lead_id','prefill_id'=>$q->lead_id]) }}">＋ {{ $t('Prepare Offer','إعداد عرض بيع') }}</a>@endif
 </div>
</div></section>
@if($canUpdate)
<section class="card inq-box"><div class="card-head"><h2>{{ $t('Add follow-up','إضافة متابعة') }}</h2></div><div class="card-body"><form method="post" action="{{ route('crm.inquiries.followup',$q->id) }}">@csrf<div class="form-grid">
 <div class="form-field"><label>{{ $t('Interaction type','نوع المتابعة') }}</label><select name="channel"><option value="phone">{{ $t('Phone call','مكالمة') }}</option><option value="whatsapp">WhatsApp</option><option value="email">{{ $t('Email','إيميل') }}</option><option value="meeting">{{ $t('Meeting','اجتماع') }}</option><option value="note">{{ $t('Internal note','ملاحظة داخلية') }}</option></select></div>
 <div class="form-field"><label>{{ $t('Update status','تحديث الحالة') }}</label><select name="status">@foreach(['new','assigned','contacted','qualified','viewing','negotiation','won','lost','closed'] as $status)<option value="{{ $status }}" @selected(old('status',$q->status)===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
 <div class="form-field"><label>{{ $t('Next follow-up','موعد المتابعة') }}</label><input type="datetime-local" name="next_follow_up" value="{{ old('next_follow_up',$q->next_follow_up?\Illuminate\Support\Carbon::parse($q->next_follow_up)->format('Y-m-d\TH:i'):'') }}"></div>
 <div class="form-field full"><label>{{ $t('Call summary / note','ملخص المكالمة أو الملاحظة') }} *</label><textarea name="note" rows="3" maxlength="2500" required placeholder="{{ $t('What happened? What is the next step?','ماذا حدث مع العميل؟ وما الخطوة التالية؟') }}">{{ old('note') }}</textarea></div>
 </div><div class="form-actions"><button type="submit" class="btn primary">✓ {{ $t('Save follow-up','حفظ المتابعة') }}</button></div></form></div></section>
@endif
@include('crm.call-center.reviews')
<section class="card inq-box"><div class="card-head"><h2>{{ $t('Complete activity history','سجل الاستفسار') }}</h2></div><div class="card-body"><div class="inq-timeline">
 @forelse($history as $activity)<div class="inq-event"><span class="inq-event-dot"></span><div><strong>{{ str_replace('_',' ',ucwords($activity->event,'_')) }}</strong><small>{{ $activity->by_name??$t('System','النظام') }} · {{ \App\Support\Crm::date($activity->created_at) }}</small>@php $changes=$activity->changes?json_decode($activity->changes,true):[]; @endphp
 @if(!empty($changes['channel']))<small>{{ ucfirst($changes['channel']) }}</small>@endif
 @if($activity->note)<p>{{ $activity->note }}</p>@endif</div></div>
 @empty<p class="muted">{{ $t('No activity yet','لا توجد متابعات') }}</p>@endforelse
 </div></div></section>
</div>
<aside>
@if($canAssign)<section class="card inq-box"><div class="card-head"><h2>{{ $t('Distribute inquiry','توزيع الاستفسار') }}</h2></div><div class="card-body"><form method="post" action="{{ route('crm.inquiries.assign',$q->id) }}">@csrf
 <div class="form-field"><label>{{ $t('Destination department','القسم المستلم') }}</label><select name="department" id="inqDepartment"><option value="leasing" @selected($q->department==='leasing')>{{ $t('Leasing','التأجير') }}</option><option value="selling" @selected($q->department==='selling')>{{ $t('Local Sales','المبيعات المحلية') }}</option></select></div>
 <div class="form-field"><label>{{ $t('Responsible employee','الموظف المسؤول') }}</label><select name="assigned_employee_id" id="inqAgent"><option value="">{{ $t('Unassigned / return to queue','غير موزّع') }}</option>@foreach($agents as $department=>$people)@foreach($people as $emp)<option value="{{ $emp['id'] }}" data-department="{{ $department }}" @selected((int)$q->assigned_employee_id===(int)$emp['id'])>{{ $emp['name'] }}</option>@endforeach @endforeach</select></div>
 <div class="form-field"><label>{{ $t('Transfer note (optional)','ملاحظة التحويل (اختياري)') }}</label><textarea name="note" rows="2" maxlength="2500"></textarea></div>
 <button type="submit" class="btn primary inq-wide">{{ $t('Save assignment','حفظ التوزيع') }}</button>
 <small class="muted">{{ $t('The selected employee will see this inquiry in their own queue.','سيظهر الاستفسار فقط في قائمة الموظف المعيّن له.') }}</small>
 </form></div></section>@endif
<section class="card inq-box"><div class="card-head"><h2>{{ $t('Workflow','آلية العمل') }}</h2></div><div class="card-body inq-process"><div>1 · {{ $t('Call Center receives inquiry','الكول سنتر يستقبل الاستفسار') }}</div><div>2 · {{ $t('Assign Leasing or Local Sales','توجيهه إلى التأجير أو المبيعات') }}</div><div>3 · {{ $t('Employee contacts client','الموظف يتواصل مع العميل') }}</div><div>4 · {{ $t('Track outcome / create contract','متابعة النتيجة / إنشاء العقد') }}</div></div></section>
</aside></div>
@push('scripts')<script>(function(){const dept=document.getElementById('inqDepartment'),staff=document.getElementById('inqAgent');if(!dept||!staff)return;function sync(){Array.from(staff.options).forEach(o=>{if(!o.value)return;const okay=o.dataset.department===dept.value;o.hidden=!okay;o.disabled=!okay;});if(staff.selectedOptions.length&&staff.selectedOptions[0].disabled)staff.value='';}dept.addEventListener('change',sync);sync();})();</script>@endpush
@endsection
