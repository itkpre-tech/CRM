@extends('crm.layout')
@section('title', \App\Support\Crm::t('Bulk Attendance Update','تحديث الحضور الجماعي'))
@section('content')
@php $t=fn($en,$ar)=>\App\Support\Crm::t($en,$ar); @endphp
<link rel="stylesheet" href="{{ asset('assets/css/hr-attendance-v15.css') }}?v=15.1">
<link rel="stylesheet" href="{{ asset('assets/css/hr-simple-v18.css') }}?v=18.0">
<link rel="stylesheet" href="{{ asset('assets/css/employees-phase114.css') }}?v=12.12">
<link rel="stylesheet" href="{{ asset('assets/css/attendance-management.css') }}?v=1">
<div class="employees-ui hr-bulk-ui attendance-bulk-theme">
  <div class="employee-heading">
    <div class="employee-heading-title">
      <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
      <h1>@yield('title')</h1>
    </div>
    <a class="btn" href="{{ route('crm.hr.attendance.index') }}">{{ $t('Back to Attendance','العودة إلى الحضور') }}</a>
  </div>
  <div class="kp18-bulk-simple-hint no-print"><span class="kp18-hint-dot"></span><strong>{{ $t('Quick workflow','طريقة سريعة') }}</strong><span>{{ $t('1. Select department and staff   →   2. Choose date and status   →   3. Save.','١. حدد القسم والموظفين ← ٢. اختر التاريخ والحالة ← ٣. احفظ.') }}</span><a href="{{ route('crm.hr.reports.daily') }}">{{ $t('Daily attendance report','تقرير الحضور اليومي') }} ↗</a></div>
  @if(session('attendance_bulk_result'))
    @php $res=session('attendance_bulk_result'); @endphp
    <div class="hr-bulk-alert success" role="status">{{ $t('Saved','تم الحفظ') }}: <strong>{{ $res['created'] }}</strong> {{ $t('new','جديد') }} · <strong>{{ $res['updated'] }}</strong> {{ $t('updated','محدّث') }} · <strong>{{ $res['skipped'] }}</strong> {{ $t('preserved/skipped','تم تخطيه للحفاظ على البيانات') }}</div>
  @endif
  @if($errors->any())<div class="hr-bulk-alert error" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
  <form method="get" action="{{ route('crm.hr.attendance.bulk') }}" class="card hr-bulk-filter">
    <label>{{ $t('Filter employees by department','تصفية الموظفين حسب القسم') }}
      <select name="department" onchange="this.form.submit()"><option value="">{{ $t('All departments','جميع الأقسام') }}</option>
        @foreach($departments as $key=>$name)<option value="{{ $key }}" @selected($selectedDepartment===$key)>{{ $t($name['en'],$name['ar']) }}</option>@endforeach
      </select>
    </label>
    <span class="hr-bulk-count">{{ $employees->count() }} {{ $t('active employees','موظفًا نشطًا') }}</span>
  </form>
  @if($canCreate || $canEdit)
  <form method="post" action="{{ route('crm.hr.attendance.bulk.store') }}" id="hr-bulk-form" class="hr-bulk-layout">
    @csrf
    <input type="hidden" name="department_filter" value="{{ $selectedDepartment }}">
    <section class="card hr-bulk-people">
      <div class="hr-bulk-head"><div><h2>{{ $t('1. Select employees','١. اختر الموظفين') }}</h2><p>{{ $t('Only checked employees are included','يتم تطبيق الإجراء على الموظفين المحددين فقط') }}</p></div><span id="hr-selected-count">0</span></div>
      <div class="hr-select-tools">
        <button type="button" class="btn" data-hr-select="all">{{ $t('Select all visible','تحديد الظاهر') }}</button>
        <button type="button" class="btn" data-hr-select="none">{{ $t('Clear selection','إلغاء التحديد') }}</button>
        <input type="search" id="hr-bulk-search" placeholder="{{ $t('Search name or employee ID','ابحث بالاسم أو الرقم الوظيفي') }}" aria-label="{{ $t('Search employees','بحث الموظفين') }}">
      </div>
      <div class="hr-people-scroll">
      @forelse($employees->groupBy(fn($e)=>$e->department?:'Unassigned') as $dept=>$people)
        <div class="hr-bulk-dept"><strong>{{ isset($departments[$dept]) ? $t($departments[$dept]['en'],$departments[$dept]['ar']) : $dept }}</strong><small>{{ count($people) }}</small></div>
        @foreach($people as $e)
          <label class="hr-bulk-person" data-search="{{ strtolower($e->name.' '.$e->employee_code.' '.$e->job_title) }}">
            <input type="checkbox" name="employee_ids[]" value="{{ $e->id }}" @checked(in_array($e->id, old('employee_ids', [])))>
            <span class="hr-person-initial">{{ mb_substr($e->name,0,1) }}</span>
            <span><strong>{{ $e->name }}</strong><small>{{ $e->employee_code }} · {{ $e->job_title }}</small></span>
          </label>
        @endforeach
      @empty
        <div class="hr-bulk-empty">{{ $t('No active employees in this department.','لا يوجد موظفون نشطون في هذا القسم.') }}</div>
      @endforelse
      </div>
    </section>
    <section class="card hr-bulk-entry"><h2>{{ $t('2. Attendance details','٢. بيانات الحضور') }}</h2>
      <div class="hr-date-grid"><label>{{ $t('From','من تاريخ') }}<input name="date_from" type="date" required value="{{ old('date_from',today()->toDateString()) }}" max="{{ today()->toDateString() }}"></label>
        <label>{{ $t('To','إلى تاريخ') }}<input name="date_to" type="date" required value="{{ old('date_to',today()->toDateString()) }}" max="{{ today()->toDateString() }}"></label></div>
      <p class="hr-bulk-hint">{{ $t('One day or up to 31 consecutive days. All dates in the selected range, including weekends, will be marked.','يوم واحد أو فترة حتى ٣١ يومًا. ستُسجل جميع أيام الفترة بما فيها العطل الأسبوعية؛ اختر الأيام بدقة.') }}</p>
      <label>{{ $t('Attendance type','نوع الحضور') }}<select name="status" id="hr-bulk-status">
        @foreach(['present'=>['Present','حضور'],'late'=>['Late','تأخير'],'half_day'=>['Half day','نصف يوم'],'field_work'=>['Field work — full day green','عمل خارجي — اليوم أخضر بالكامل'],'remote'=>['Remote','عمل عن بُعد'],'absent'=>['Recorded absence','غياب مسجل'],'holiday'=>['Holiday','عطلة']] as $status=>$labels)
        <option value="{{ $status }}" @selected(old('status','field_work')===$status)>{{ $t($labels[0],$labels[1]) }}</option>@endforeach
      </select></label>
      <div class="hr-bulk-field-notice" id="hr-field-work-hint">● {{ $t('Full-day field duty: no fingerprint required. The full day is green in the monthly register and is counted as present, not absent.','العمل الخارجي: لا يحتاج بصمة. يظهر اليوم بالكامل بالأخضر في الكشف الشهري ويُحسب حضورًا وليس غيابًا.') }}</div>
      <div class="hr-date-grid" id="hr-bulk-time-wrap"><label>{{ $t('Check-in (AM)','وقت الدخول') }}<input name="check_in" type="time" value="{{ old('check_in') }}"></label><label>{{ $t('Check-out (PM)','وقت الخروج') }}<input name="check_out" type="time" value="{{ old('check_out') }}"></label></div>
      <label>{{ $t('Reason / assigned outdoor task','ملاحظة أو مهمة العمل الخارجي') }}<textarea name="notes" rows="3" maxlength="500" placeholder="{{ $t('e.g. Property inspection, maintenance visit','مثل: معاينة عقار، مهمة صيانة خارجية') }}">{{ old('notes') }}</textarea></label>
      <label class="hr-overwrite-check"><input type="checkbox" name="overwrite" value="1" @checked(old('overwrite')) @disabled(!$canEdit)><span><strong>{{ $t('Replace existing attendance records','استبدال السجلات الموجودة') }}</strong><small>{{ $t('Off by default to protect fingerprint and manual entries. A day with multiple existing records is always skipped.','غير مفعّل افتراضيًا لحماية سجلات البصمة والإدخالات اليدوية، والأيام ذات السجلات المتعددة لا تُستبدل.') }}</small></span></label>
      <div class="hr-bulk-actions"><button class="btn primary" type="submit" id="hr-bulk-submit">{{ $t('Save for selected employees','حفظ للموظفين المحددين') }}</button>
       <a href="{{ route('crm.hr.reports.attendance-summary') }}" class="btn">{{ $t('Review monthly report','مراجعة الكشف الشهري') }}</a></div>
      <p class="hr-bulk-hint">{{ $t('Every change is logged with the user and date. No payroll deductions are calculated automatically.','كل عملية تُسجل باسم المستخدم والتاريخ، ولا تُطبق خصومات رواتب تلقائيًا.') }}</p>
    </section>
  </form>
  @else
    <div class="hr-bulk-alert error">{{ $t('You can view this page but do not have permission to add or edit attendance.','لديك صلاحية العرض فقط، ولا تملك صلاحية إضافة أو تعديل الحضور.') }}</div>
  @endif
</div>
<script src="{{ asset('assets/js/hr-attendance-v15.js') }}?v=15.1" defer></script>
@endsection
