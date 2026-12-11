@extends('crm.layout')
@section('title', \App\Support\Crm::t('Monthly Attendance Register', 'كشف الحضور والانصراف الشهري'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
    $user = auth()->user();
    $groups = collect($rows)->groupBy(fn ($row) => \App\Support\HrCatalog::employeeDepartmentKey($row['employee']->department));
    $registerRoute = 'crm.hr.reports.attendance-summary';
    $scope = ['employee_id' => $selectedEmployee ?: null, 'department' => $selectedDepartment ?: null];
    $query = $scope + [
        'from' => $first->toDateString(), 'to' => $last->toDateString(),
        'employment' => $selectedEmployment, 'view' => $selectedView, 'sort' => $sort, 'direction' => $direction,
    ];
    $sortUrl = route($registerRoute, array_replace($query, ['sort' => 'name', 'direction' => $sort === 'name' && $direction === 'asc' ? 'desc' : 'asc']));
    $period = \App\Support\Crm::date($first).' – '.\App\Support\Crm::date($last);
    $singleMonth = $first->isSameMonth($last);
    $employmentOptions = ['all' => $t('All', 'الكل')] + \App\Support\HrCatalog::employeeStatusLabels();
    $codes = [
        '✓' => [$t('Recorded attendance', 'حضور مسجل'), 'present'],
        'L' => [$t('Late check-in', 'دخول متأخر'), 'late'],
        'R' => [$t('Remote', 'عن بُعد'), 'remote'],
        'F' => [$t('Field work', 'عمل خارجي'), 'field_work'],
        '½' => [$t('Half day', 'نصف يوم'), 'half_day'],
        'A' => [$t('Absent', 'غائب'), 'absent'],
        'H' => [$t('Holiday', 'عطلة مسجلة'), 'holiday'],
        'V' => [$t('Approved leave', 'إجازة معتمدة'), 'leave'],
        '—' => [$t('No entry', 'غير مسجل'), 'missing'],
        '·' => [$t('Not due / not employed', 'لم يحِن / لم يلتحق'), 'not_due'],
    ];
    foreach (\App\Support\HrAttendancePolicy::EDIT_TYPES as $status => [$en, $arabic, , , $code]) {
        if ($status !== 'present') {
            $codes[$code] ??= [$t($en, $arabic), $status];
        }
    }
    $codes['CM'] = [$t('Approved adjustment', 'تعديل معتمد'), 'adjustment'];
    $summaryColumns = [
        'present' => [$t('P', 'ح'), $t('Present', 'حاضر')],
        'field_work' => [$t('F', 'خ'), $t('Field work', 'عمل خارجي')],
        'half_day' => [$t('HD', '½'), $t('Half days', 'أنصاف الأيام')],
        'late' => [$t('L', 'ت'), $t('Late', 'متأخر')],
        'absent' => [$t('A', 'غ'), $t('Absent', 'غائب')],
        'leave' => [$t('V', 'إ'), $t('Approved leave', 'إجازة معتمدة')],
        'missing' => [$t('No entry', 'غير مسجل'), $t('Unrecorded days', 'الأيام غير المسجلة')],
        'minutes' => [$t('Hours', 'ساعات'), $t('Recorded hours', 'الساعات المسجلة')],
    ];
    $columnCount = $days + 2 + count($summaryColumns);
    $times = $selectedView === 'times';
    $punchStatuses = ['present', 'late', 'remote', 'half_day', 'ignore_late', 'time_in_not_required', 'overtime'];
    $calendarDays = collect(range(0, $days - 1))->map(fn ($offset) => $first->addDays($offset));
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/hr-monthly-v14.css') }}?v=23.0">
<link rel="stylesheet" href="{{ asset('assets/css/employee-print-brand.css') }}?v=1" media="print">

<div class="employee-directory hr-monthly" id="monthly-attendance">
    <header class="employee-heading no-print">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>
            <h1>@yield('title')</h1>
        </div>
    </header>

    <form class="employee-filters hr-monthly-filters no-print" method="get" action="{{ route($registerRoute) }}">
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <div class="hr-monthly-filter-row">
            <div class="hr-monthly-dates" role="group" aria-label="{{ $t('Date range', 'نطاق التاريخ') }}">
                <label class="hr-monthly-filter">
                    <span>{{ $t('From', 'من') }}</span>
                    <input name="from" type="date" value="{{ old('from', $query['from']) }}" min="2000-01-01" max="2100-12-31" required>
                </label>
                <label class="hr-monthly-filter">
                    <span>{{ $t('To', 'إلى') }}</span>
                    <input name="to" type="date" value="{{ old('to', $query['to']) }}" min="2000-01-01" max="2100-12-31" required>
                </label>
            </div>
            <label class="hr-monthly-filter">
                <span>{{ $t('Department', 'القسم') }}</span>
                <select name="department">
                    <option value="">{{ $t('All departments', 'جميع الأقسام') }}</option>
                    @foreach($departmentOptions as $key)
                        <option value="{{ $key }}" @selected($selectedDepartment === $key)>{{ $departmentLabel($key) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="hr-monthly-filter">
                <span>{{ $t('Employee', 'الموظف') }}</span>
                <select name="employee_id" data-report-employees>
                    @include('crm.hr.reports.employee-filter-options', ['employeeOptions' => $availableEmployees, 'selectedStatus' => $selectedEmployment])
                </select>
            </label>
            <label class="hr-monthly-filter">
                <span>{{ $t('Employment status', 'الحالة الوظيفية') }}</span>
                <select name="employment">
                    @foreach($employmentOptions as $key => $label)
                        <option value="{{ $key }}" @selected($selectedEmployment === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="hr-monthly-filter">
                <span>{{ $t('Report style', 'نمط الكشف') }}</span>
                <select name="view">
                    <option value="times" @selected($times)>{{ $t('Times + colours', 'الأوقات والألوان') }}</option>
                    <option value="compact" @selected(!$times)>{{ $t('Compact / colours only', 'مختصر / ألوان فقط') }}</option>
                </select>
            </label>
            <button class="btn employee-action" type="submit">{{ $t('Show attendance', 'عرض الحضور') }}</button>
        </div>
        <div class="employee-filter-actions">
            @if($user->canResource('attendance', 'create') || $user->canResource('attendance', 'edit'))
                <a class="btn employee-action" href="{{ route('crm.hr.attendance.bulk') }}">{{ $t('Bulk attendance / Field Work', 'حضور جماعي / عمل خارجي') }}</a>
            @endif
            <a class="btn employee-action" href="{{ route('crm.hr.reports.index', $query + ['month' => $month]) }}">{{ $t('HR Reports', 'تقارير الموارد البشرية') }}</a>
            <a class="btn employee-action" href="{{ route('crm.hr.reports.daily', $scope) }}">{{ $t('Daily attendance / Print', 'الحضور اليومي / الطباعة') }}</a>
            @if($user->canPermission('hr.attendance_import'))
                <a class="btn employee-action" href="{{ route('crm.hr.attendance.import') }}">{{ $t('Fingerprint CSV / Sync', 'ملف البصمة / المزامنة') }}</a>
            @endif
            @if($selectedEmployee && count($rows) === 1)
                <a class="btn employee-action" href="{{ route('crm.resource.show', ['employees', $selectedEmployee]) }}">{{ $t('Employee profile', 'ملف الموظف') }}</a>
            @endif
            @if($user->canResource('attendance', 'export'))
                <a class="btn employee-action" href="{{ route('crm.hr.reports.attendance-summary.export', $query) }}">{{ $t('Export CSV', 'تصدير CSV') }}</a>
            @endif
            <button class="btn employee-action" type="button" data-print-report>{{ $t('Print / Save PDF', 'طباعة / حفظ PDF') }}</button>
        </div>
    </form>

    <div class="hr-monthly-print-only hr-print-heading">
        @include('crm.hr.reports.employee-print-brand', ['reportTitle' => $t('Official Monthly Attendance Report', 'التقرير الرسمي للحضور والانصراف')])
        <p>{{ $t('Period', 'الفترة') }} <strong><bdi>{{ $period }}</bdi></strong> · {{ $t('Department', 'القسم') }}
            <strong>{{ $selectedDepartment ? $departmentLabel($selectedDepartment) : $t('All departments', 'جميع الأقسام') }}</strong>
            · {{ $t('Employees', 'الموظفون') }} {{ count($rows) }}</p>
    </div>

    <ul class="hr-legend" aria-label="{{ $t('Attendance codes and colours', 'رموز وألوان الحضور') }}">
        @foreach($codes as $code => [$label, $style])
            <li><b class="hr-code hr-code-{{ $style }}">{{ $code }}</b> {{ $label }}</li>
        @endforeach
    </ul>

    <div class="hr-monthly-period no-print">
        <strong><bdi>{{ $period }}</bdi></strong>
        <span>{{ count($rows) }} {{ $t('employees', 'موظف') }}</span>
    </div>

    <div class="employee-table-card {{ $times ? 'hr-with-times' : 'hr-compact' }}">
        @if($groups->isEmpty())
            <div class="employee-empty">{{ $t('No employees found for the selected filters.', 'لم يتم العثور على موظفين ضمن الفلاتر المختارة.') }}</div>
        @else
            <div class="employee-table-scroll" tabindex="0" aria-label="@yield('title')">
                <table class="employee-table hr-month-table" style="--attendance-days: {{ $days }}">
                    <colgroup>
                        <col class="hr-staff-column">
                        <col class="hr-employee-column">
                        <col span="{{ $days }}">
                        <col class="hr-summary-column" span="{{ count($summaryColumns) - 2 }}">
                        <col class="hr-summary-wide-column" span="2">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="hr-staff">{{ $t('Staff ID', 'الرقم الوظيفي') }}</th>
                            <th scope="col" class="hr-employee" @if($sort === 'name') aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                <a class="employee-sort" href="{{ $sortUrl }}">
                                    {{ $t('Employee', 'الموظف') }}
                                    <svg class="kp-ui-icon" viewBox="0 0 16 16" aria-hidden="true">
                                        <path class="employee-sort-up" d="m4 6 4-4 4 4"/>
                                        <path class="employee-sort-down" d="m4 10 4 4 4-4"/>
                                    </svg>
                                </a>
                            </th>
                            @foreach($calendarDays as $day)
                                <th scope="col" @class(['hr-day-col', 'weekend' => in_array($day->dayOfWeek, [0, 6], true)]) title="{{ \App\Support\Crm::date($day) }}">
                                    <span>{{ $singleMonth ? $day->day : $day->format('d-m') }}</span><small>{{ $day->format('D') }}</small>
                                </th>
                            @endforeach
                            @foreach($summaryColumns as [$short, $label])
                                <th scope="col" title="{{ $label }}">{{ $short }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    @foreach($groups as $key => $departmentRows)
                        <tbody class="employee-group">
                            @include('crm.hr.employees.department-heading', ['countLabel' => $departmentRows->count(), 'columnCount' => $columnCount])
                            @foreach($departmentRows as $row)
                                @php($person = $row['employee'])
                                <tr class="employee-row">
                                    <td class="hr-staff employee-code"><bdi>{{ $person->employee_code }}</bdi></td>
                                    <td class="hr-employee">
                                        @include('crm.hr.employees.person-cell', [
                                            'personUrl' => route($registerRoute, array_replace($query, ['employee_id' => $person->id])),
                                        ])
                                    </td>
                                    @foreach($row['days'] as $cell)
                                        @php($status = $cell['status'])
                                        <td @class(['hr-day-col', 'hr-day-'.$status, 'weekend' => $cell['weekend']])
                                            title="{{ \App\Support\Crm::date($cell['date']) }} · {{ $status }}@if($cell['check_in']) · IN {{ $cell['check_in'] }}@endif @if($cell['check_out']) · OUT {{ $cell['check_out'] }}@endif">
                                            @if($times && in_array($status, $punchStatuses, true) && ($cell['check_in'] || $cell['check_out']))
                                                <span @class(['hr-punch-line hr-punch-in', 'hr-punch-warning' => $cell['late_in']]) title="{{ $t('Time in', 'دخول') }}">{{ $cell['check_in'] ? substr($cell['check_in'], 0, 5) : '—' }}</span>
                                                <span @class(['hr-punch-line hr-punch-out', 'hr-punch-warning' => $cell['early_out']]) title="{{ $t('Time out', 'خروج') }}">{{ $cell['check_out'] ? substr($cell['check_out'], 0, 5) : '—' }}</span>
                                            @elseif($status === 'field_work' && $times)
                                                <span class="hr-field-label">{{ $t('FIELD', 'خارجي') }}</span>
                                            @else
                                                <span class="hr-code hr-code-{{ $status }}">{{ $status === 'present' ? ($times ? '—' : '✓') : $cell['code'] }}</span>
                                            @endif
                                            @if($cell['adjustments'])
                                                <span class="hr-code hr-code-adjustment hr-adjustment-marker" title="{{ implode('; ', $cell['adjustments']) }}">CM</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    @foreach(array_keys($summaryColumns) as $metric)
                                        <td class="hr-total">{{ $metric === 'minutes' ? number_format($row['summary'][$metric] / 60, 1) : $row['summary'][$metric] }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
    </div>

    <div class="hr-monthly-print-only hr-approvals">
        <div>{{ $t('Prepared by HR', 'أعدّه قسم الموارد البشرية') }}<i></i></div>
        <div>{{ $t('Reviewed by Administration', 'مراجعة الإدارة') }}<i></i></div>
        <div>{{ $t('Approved by Management', 'اعتماد المدير') }}<i></i></div>
    </div>
    <div class="hr-monthly-print-only hr-print-footer">Kings Palace Real Estate · {{ \App\Support\Crm::date($month) }} · {{ $t('Internal and confidential', 'مستند داخلي وسري') }}</div>
</div>
@endsection
