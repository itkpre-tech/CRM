@php
    $hrPathResource = request()->route('resource');
    $hrCanEmployees = $u->canResource('employees', 'view');
    $hrCanAttendance = $hrCanEmployees && $u->canResource('attendance', 'view');
    $hrCanLeaves = $u->canResource('leave_requests', 'view');
    $hrLeaveActive = $hrPathResource === 'leave_requests';
    $hrReportActive = $shortVisitApprovals || request()->routeIs('crm.hr.reports.*', 'crm.hr.leave-approval.*') || $hrPathResource === 'payroll';
    $hrAttendanceActive = request()->routeIs('crm.hr.attendance.*') || $hrPathResource === 'attendance';
    $hrEmployeeActive = !$hrReportActive && !$hrAttendanceActive && ($hrPathResource === 'employees' || request()->routeIs('crm.hr.workflow','crm.hr.overview','crm.hr.employee.*'));
@endphp
@if($hrCanEmployees)
    <a class="department-panel-link {{ $hrEmployeeActive ? 'is-active' : '' }}" @if($hrEmployeeActive) aria-current="page" @endif href="{{ route('crm.resource.index','employees') }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>{{ $T('Employees','الموظفون') }}</a>
@endif
@if($hrCanAttendance)
    <a class="department-panel-link {{ $hrAttendanceActive ? 'is-active' : '' }}" @if($hrAttendanceActive) aria-current="page" @endif href="{{ route('crm.hr.attendance.index') }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>{{ $T('Attendance','الحضور') }}</a>
@endif
@if($hrCanEmployees || $u->canResource('attendance','view') || $hrCanLeaves || $u->canResource('payroll','view'))
    <a class="department-panel-link {{ $hrReportActive ? 'is-active' : '' }}" @if($hrReportActive) aria-current="page" @endif href="{{ route('crm.hr.reports.index') }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-chart"/></svg>{{ $T('Reports','التقارير') }}</a>
@endif
@if($hrCanLeaves)
    <a class="department-panel-link {{ $hrLeaveActive ? 'is-active' : '' }}" @if($hrLeaveActive) aria-current="page" @endif href="{{ route('crm.resource.index', 'leave_requests') }}"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>{{ $T('Leave Requests', 'طلبات الإجازة') }}</a>
@endif
