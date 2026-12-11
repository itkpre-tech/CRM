@extends('crm.layout')
@section('title', \App\Support\Crm::t('HR Reports Center','مركز تقارير الموارد البشرية'))
@section('content')
@php
  $t = fn ($en, $ar) => \App\Support\Crm::t($en, $ar);
  $user = auth()->user();
  $employees = $user->canResource('employees', 'view');
  $attendance = $employees && $user->canResource('attendance', 'view');
  $canRegister = $attendance && $user->canResource('attendance', 'create');
  $leave = $user->canResource('leave_requests', 'view');
  $performance = $employees && ($user->canPermission('leasing.deals_view') || $user->canPermission('accounting.deals_view'));
  $scope = array_filter(request()->only(['employee_id', 'department', 'month']));
  $registerScope = $scope + array_filter(request()->only(['from', 'to', 'employment', 'direction']));

  $sections = [
    ['employee-summary', $t('Employee Summary','ملخص الموظفين'), 'users', [
      [$employees, 'Employee Details', 'تفاصيل الموظف', 'Select an employee and open their printable profile and record history.', 'حدد موظفًا لعرض ملفه وسجل بياناته القابل للطباعة.', 'users', null, 'employee-report-picker'],
      [$employees, 'Employee Listing', 'كشف الموظفين', 'Choose employees and the report sections to include in a printable listing.', 'حدد الموظفين وأقسام التقرير التي تريد تضمينها في كشف قابل للطباعة.', 'rows', null, 'employee-listing-picker'],
      [$performance, 'Job Performance Details', 'تفاصيل الأداء الوظيفي', 'Review registered leasing deals and commission amounts by employee.', 'راجع صفقات التأجير المسجلة ومبالغ العمولات حسب الموظف.', 'chart', route('crm.hr.reports.performance', $scope)],
    ]],
    ['attendance-summary', $t('Attendance Summary','ملخص الحضور'), 'calendar', [
      [$attendance, 'Attendance Summary', 'ملخص الحضور', 'Review attendance and recorded punches by date range.', 'راجع الحضور والبصمات المسجلة ضمن فترة محددة.', 'calendar', route('crm.hr.reports.attendance-summary', $registerScope)],
      [$attendance, 'Attendance Details', 'تفاصيل الحضور', 'Review check-in, check-out, work hours, and attendance source.', 'راجع أوقات الدخول والخروج وساعات العمل ومصدر الحضور.', 'clock', route('crm.hr.reports.attendance-details', $scope)],
      [$attendance, 'Daily Attendance', 'الحضور اليومي', 'Review a selected day’s attendance, including late and absent statuses.', 'راجع الحضور في يوم محدد، بما يشمل التأخر والغياب.', 'calendar', route('crm.hr.reports.daily', $scope)],
      [$canRegister, 'Overtime Register', 'سجل العمل الإضافي', 'Record overtime for selected employees.', 'سجّل العمل الإضافي للموظفين المحددين.', 'clock', null, 'overtime-picker'],
      [$attendance, 'Overtime Summary', 'ملخص العمل الإضافي', 'Review overtime hours, locations and notes.', 'راجع الساعات الإضافية والمواقع والملاحظات.', 'clock', route('crm.hr.reports.register-summary', ['register'=>'overtime'] + $scope)],
      [$canRegister, 'Short Visit Register', 'سجل الزيارات القصيرة', 'Request a short visit for selected employees.', 'قدّم طلب زيارة قصيرة للموظفين المحددين.', 'pin', null, 'short-visits-picker'],
      [$attendance, 'Short Visit Summary', 'ملخص الزيارات القصيرة', 'Review short visits and their approval status.', 'راجع الزيارات القصيرة وحالة الموافقة.', 'pin', route('crm.hr.reports.register-summary', ['register'=>'short-visits'] + $scope)],
      [$attendance, 'Short Visit Approvals', 'الموافقة على الزيارات القصيرة', 'Review pending short visit requests.', 'راجع طلبات الزيارات القصيرة المعلقة.', 'shield', route('crm.hr.workflow', ['page' => 'approvals', 'kind' => 'short', 'state' => 'pending'] + array_intersect_key($scope, array_flip(['month', 'employee_id'])))],
      [$employees && $leave, 'Leave Summary', 'ملخص الإجازات', 'Review employee leave requests and approved days by date range.', 'راجع طلبات إجازات الموظفين والأيام المعتمدة ضمن فترة محددة.', 'file', route('crm.hr.reports.leave-summary', $scope)],
      [$leave, 'Leave Request Approval', 'اعتماد طلبات الإجازة', 'Review leave requests and HR decisions.', 'راجع طلبات الإجازة وقرارات الموارد البشرية.', 'file', route('crm.hr.leave-approval.index')],
    ]],
    ['alerts', $t('HR Alerts Summary','ملخص تنبيهات الموارد البشرية'), 'bell', [
      [$employees, 'HR Alerts', 'تنبيهات الموارد البشرية', 'See upcoming employee birthdays and document or contract expiries.', 'اطلع على أعياد الميلاد القادمة ومواعيد انتهاء الوثائق والعقود.', 'bell', route('crm.hr.reports.alerts', $scope)],
    ]],
  ];
  $additional = [
    [$user->canResource('payroll', 'view'), 'Payroll', 'الرواتب', 'View employee payroll records.', 'اعرض سجلات رواتب الموظفين.', 'briefcase', route('crm.resource.index', 'payroll')],
    [$attendance, 'Monthly Register', 'الكشف الشهري', 'Open the monthly attendance register.', 'افتح كشف الحضور الشهري.', 'calendar-grid', route('crm.hr.reports.attendance-summary')],
  ];
  $permitted = fn ($entries) => array_filter($entries, fn ($entry) => $entry[0]);
  $additional = $permitted($additional);
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/employee-details.css') }}?v=9">
<link rel="stylesheet" href="{{ asset('assets/css/hr-reports.css') }}?v=11">
<div class="hr-reports employee-detail-page">
  <svg class="hr-reports-symbols" aria-hidden="true">
    <symbol id="kp-ico-pin" viewBox="0 0 24 24"><path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2"/></symbol>
    <symbol id="kp-ico-calendar-grid" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18M7 14h2m3 0h2m3 0h1M7 17h2m3 0h2m3 0h1"/></symbol>
  </svg>

  <header class="hr-reports-heading">
    <svg class="kp-ui-icon hr-reports-heading-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
    <h1>@yield('title')</h1>
  </header>

  @foreach($sections as [$key, $title, $icon, $reports])
    @php($entries = $permitted($reports))
    @if($entries)
      <section class="employee-detail-card hr-reports-panel" aria-labelledby="hr-reports-{{ $key }}">
        <h2 id="hr-reports-{{ $key }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $icon }}"/></svg>{{ $title }}</h2>
        @include('crm.hr.reports.links')
      </section>
    @endif
  @endforeach

  @if($additional)
    <section class="employee-detail-card hr-reports-panel" aria-labelledby="hr-reports-additional">
      <h2 id="hr-reports-additional"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-briefcase"/></svg>{{ $t('Additional CRM Reports and Tools','تقارير وأدوات CRM إضافية') }}</h2>
      @include('crm.hr.reports.links', ['entries' => $additional])
    </section>
  @endif
</div>
@if($employees)
  <link rel="stylesheet" href="{{ asset('assets/css/attendance-management.css') }}?v=8">
  <link rel="stylesheet" href="{{ asset('assets/css/employee-report-picker.css') }}?v=7">
  <script src="{{ asset('assets/js/employee-report-picker.js') }}?v=8" defer></script>
  @include('crm.hr.reports.employee-picker', ['listing' => false])
  @include('crm.hr.reports.employee-picker', ['listing' => true, 'employeeGroups' => $listingGroups])
  @if($canRegister)
    <link rel="stylesheet" href="{{ asset('assets/css/leave-requests.css') }}?v=9">
    @foreach(['overtime', 'short-visits'] as $register)
      @include('crm.hr.reports.employee-picker', ['listing' => false, 'register' => $register, 'employeeGroups' => $registerGroups])
    @endforeach
  @endif
@endif
@endsection
