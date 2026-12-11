@extends('crm.layout')
@section('title', $daily ? \App\Support\Crm::t('Daily Attendance', 'الحضور اليومي') : \App\Support\Crm::t('Attendance Details', 'تفاصيل الحضور والانصراف'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
    $statusNames = [
        'present' => ['Present', 'حضور'],
        'late' => ['Late', 'متأخر'],
        'half_day' => ['Half day', 'نصف يوم'],
        'remote' => ['Remote', 'عن بعد'],
        'field_work' => ['Field Work', 'عمل خارجي'],
        'absent' => ['Recorded absence', 'غياب مسجل'],
        'holiday' => ['Holiday', 'عطلة'],
        'leave' => ['Approved leave', 'إجازة معتمدة'],
        'missing' => ['Unrecorded', 'غير مسجل'],
        'not_due' => ['Not due', 'غير مستحق'],
    ] + \App\Support\HrAttendancePolicy::EDIT_TYPES;
    $endpoint = $daily ? 'crm.hr.reports.daily' : 'crm.hr.reports.attendance-details';
    $filters = [
        'from' => $first->toDateString(), 'to' => $last->toDateString(),
        'department' => $selectedDepartment ?: null, 'employee_id' => $selectedEmployee ?: null,
        'employment' => $selectedEmployment, 'sort' => $sort, 'direction' => $direction,
    ];
    $employmentOptions = ['all' => $t('All', 'الكل')] + \App\Support\HrCatalog::employeeStatusLabels();
    $sortColumns = [
        'employee_code' => $t('Staff ID', 'الرقم الوظيفي'),
        'name' => $t('Employee', 'الموظف'),
        'department' => $t('Department', 'القسم'),
    ];
    $sortUrl = fn ($column) => route($endpoint, array_replace($filters, [
        'sort' => $column,
        'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc',
    ]));
    $groups = collect($records)->groupBy(fn ($row) => \App\Support\HrCatalog::employeeDepartmentKey($row['employee']->department));
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/attendance-report.css') }}?v=1">

<div class="employee-directory attendance-report">
    <header class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>
            <h1>@yield('title')</h1>
        </div>
    </header>

    <form class="employee-filters attendance-report-filters no-print" action="{{ route($endpoint) }}" method="get">
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <div class="attendance-report-dates" role="group" aria-label="{{ $t('Choose date range', 'اختر نطاق التاريخ') }}">
            <label>
                <span>{{ $t('From', 'من') }}</span>
                <input type="date" name="from" value="{{ old('from', $filters['from']) }}" min="2000-01-01" max="2100-12-31" required>
            </label>
            <label>
                <span>{{ $t('To', 'إلى') }}</span>
                <input type="date" name="to" value="{{ old('to', $filters['to']) }}" min="2000-01-01" max="2100-12-31" required>
            </label>
        </div>
        <label>
            <span>{{ $t('Department', 'القسم') }}</span>
            <select name="department">
                <option value="">{{ $t('All departments', 'جميع الأقسام') }}</option>
                @foreach($departmentOptions as $key)
                    <option value="{{ $key }}" @selected($selectedDepartment === $key)>{{ $departmentLabel($key) }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span>{{ $t('Employment status', 'الحالة الوظيفية') }}</span>
            <select name="employment">
                @foreach($employmentOptions as $key => $label)
                    <option value="{{ $key }}" @selected($selectedEmployment === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span>{{ $t('Employee', 'الموظف') }}</span>
            <select name="employee_id" data-report-employees>
                @include('crm.hr.reports.employee-filter-options', ['employeeOptions' => $availableEmployees, 'selectedStatus' => $selectedEmployment])
            </select>
        </label>
        <div class="employee-filter-actions">
            <button type="submit" class="btn employee-action">{{ $t('Filter', 'تصفية') }}</button>
            <button type="button" class="btn employee-action" data-print-report>{{ $t('Print', 'طباعة') }}</button>
        </div>
    </form>

    <div class="employee-table-card">
        <div class="employee-table-scroll" tabindex="0" aria-label="@yield('title')">
            <table class="employee-table attendance-report-table">
                <thead>
                    <tr>
                        @foreach($sortColumns as $column => $label)
                            <th scope="col" @if($sort === $column) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                <a class="employee-sort" href="{{ $sortUrl($column) }}">
                                    {{ $label }}
                                    <svg class="kp-ui-icon" viewBox="0 0 16 16" aria-hidden="true">
                                        <path class="employee-sort-up" d="m4 6 4-4 4 4"/>
                                        <path class="employee-sort-down" d="m4 10 4 4 4-4"/>
                                    </svg>
                                </a>
                            </th>
                        @endforeach
                        <th scope="col">{{ $t('Date', 'التاريخ') }}</th>
                        <th scope="col">{{ $t('Status', 'الحالة') }}</th>
                        <th scope="col">{{ $t('Time in', 'الحضور') }}</th>
                        <th scope="col">{{ $t('Time out', 'الانصراف') }}</th>
                        <th scope="col">{{ $t('Hours', 'الساعات') }}</th>
                        <th scope="col">{{ $t('Source', 'المصدر') }}</th>
                    </tr>
                </thead>
                @forelse($groups as $key => $departmentRecords)
                    <tbody class="employee-group">
                        @include('crm.hr.employees.department-heading', [
                            'columnCount' => 9,
                            'countLabel' => $departmentRecords->pluck('employee.id')->unique()->count(),
                        ])
                        @foreach($departmentRecords as $row)
                            @php
                                $person = $row['employee'];
                                $day = $row['day'];
                                $status = $day['status'];
                            @endphp
                            <tr class="employee-row">
                                <td class="employee-code"><bdi>{{ $person->employee_code }}</bdi></td>
                                <td>@include('crm.hr.employees.person-cell', [
                                    'personUrl' => route('crm.hr.reports.attendance-summary', [
                                        'employee_id' => $person->id, 'from' => $filters['from'], 'to' => $filters['to'], 'employment' => $selectedEmployment,
                                    ]),
                                ])</td>
                                <td><span class="employee-department-badge"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $departmentIcon($key) }}"/></svg>{{ $departmentLabel($key) }}</span></td>
                                <td><time datetime="{{ $day['date'] }}" dir="ltr">{{ \App\Support\Crm::date($day['date']) }}</time></td>
                                <td><span class="employee-status attendance-report-status-{{ $status }}"><i aria-hidden="true"></i>{{ $t($statusNames[$status][0], $statusNames[$status][1]) }}</span></td>
                                <td><strong @class(['attendance-report-punch-warning' => $day['late_in']])>{{ $day['check_in'] ? substr($day['check_in'], 0, 5) : '—' }}</strong></td>
                                <td><strong @class(['attendance-report-punch-warning' => $day['early_out']])>{{ $day['check_out'] ? substr($day['check_out'], 0, 5) : '—' }}</strong></td>
                                <td>{{ $day['hours'] > 0 ? number_format($day['hours'], 2) : '—' }}</td>
                                <td>
                                    {{ $day['source'] ?: '—' }}
                                    @if($day['adjustments'])
                                        <small class="attendance-report-adjustment">CM: {{ implode('; ', $day['adjustments']) }}</small>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td class="employee-empty" colspan="9">{{ $t('No attendance records for these filters.', 'لا توجد سجلات حضور ضمن الفلاتر.') }}</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </div>
    @if($employeePages?->hasPages())
        <nav class="attendance-report-pagination no-print" aria-label="{{ $t('Attendance report pages', 'صفحات تقرير الحضور') }}">
            @if($employeePages->previousPageUrl())
                <a class="btn employee-action" href="{{ $employeePages->previousPageUrl() }}" rel="prev">{{ $t('Previous page', 'الصفحة السابقة') }}</a>
            @endif
            @if($employeePages->nextPageUrl())
                <a class="btn employee-action" href="{{ $employeePages->nextPageUrl() }}" rel="next">{{ $t('Next page', 'الصفحة التالية') }}</a>
            @endif
        </nav>
    @endif
</div>
@endsection
