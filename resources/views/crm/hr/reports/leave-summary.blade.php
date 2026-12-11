@extends('crm.layout')
@section('title', \App\Support\Crm::t('Leave Summary', 'ملخص الإجازات'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $leaveLabel = \App\Support\HrCatalog::leaveRequestLabel(...);
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
    $departmentLabel = fn ($department) => $department === '__unassigned' ? $t('Unassigned', 'غير محدد') : $department;
    $summaryUrl = route('crm.hr.reports.leave-summary');
    $columns = [
        'employee_code' => $t('Staff ID', 'الرقم الوظيفي'),
        'name' => $t('Employee', 'الموظف'),
        'department' => $t('Department', 'القسم'),
        'job_title' => $t('Designation', 'المسمى الوظيفي'),
        'leave_type' => $t('Leave type', 'نوع الإجازة'),
        'start_date' => $t('From', 'من'),
        'end_date' => $t('To', 'إلى'),
        'days' => $t('Days in range', 'الأيام ضمن الفترة'),
        'approved_days' => $t('Approved days', 'الأيام المعتمدة'),
        'status' => $t('Approval status', 'حالة الموافقة'),
    ];
    $columnCount = count($columns) + 2;
    $sortUrl = fn ($column) => route('crm.hr.reports.leave-summary', array_replace($filters, [
        'sort' => $column,
        'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc',
    ]));
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/leave-reports.css') }}?v=10">

<div class="employee-directory leave-report">
    <header class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon no-print" aria-hidden="true"><use href="#kp-ico-calendar"/></svg>
            <h1>@yield('title')</h1>
        </div>
    </header>

    <form class="leave-report-filters leave-summary-filters no-print" method="get" action="{{ $summaryUrl }}">
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <div class="leave-report-date-range" role="group" aria-label="{{ $t('Date range', 'الفترة') }}">
            <label>{{ $t('From', 'من') }} <input type="date" name="from" value="{{ old('from', $from) }}" min="2000-01-01" max="2100-12-31" required></label>
            <label>{{ $t('To', 'إلى') }} <input type="date" name="to" value="{{ old('to', $to) }}" min="2000-01-01" max="2100-12-31" required></label>
        </div>
        <label>
            {{ $t('Department', 'القسم') }}
            <select name="department">
                <option value="">{{ $t('All departments', 'جميع الأقسام') }}</option>
                @foreach($departmentOptions as $department)
                    <option value="{{ $department }}" @selected($selectedDepartment === $department)>{{ $departmentLabel($department) }}</option>
                @endforeach
            </select>
        </label>
        <label>
            {{ $t('Status', 'الحالة') }}
            <select name="employment_status">
                <option value="active" @selected($selectedStatus === 'active')>{{ $t('Active', 'نشط') }}</option>
                <option value="inactive" @selected($selectedStatus === 'inactive')>{{ $t('Inactive', 'غير نشط') }}</option>
                <option value="all" @selected($selectedStatus === 'all')>{{ $t('All', 'الكل') }}</option>
            </select>
        </label>
        <label>
            {{ $t('Employees', 'الموظفون') }}
            <select name="employee_id" data-leave-summary-employees>
                <option value="">{{ $t('All employees', 'جميع الموظفين') }}</option>
                @foreach($employeeOptions as $option)
                    @php
                        $optionDepartment = \App\Support\HrCatalog::employeeDepartmentKey($option->department);
                    @endphp
                    <option value="{{ $option->id }}" data-department="{{ $optionDepartment }}" data-employment-status="{{ $option->status }}"
                        @selected((int) ($filters['employee_id'] ?? 0) === (int) $option->id)
                        @if(!$matchingEmployees->has($option->id)) hidden disabled @endif>
                        {{ $option->name }}{{ filled($option->employee_code) ? ' · '.$option->employee_code : '' }}
                    </option>
                @endforeach
            </select>
        </label>
        <label>
            {{ $t('Leave type', 'نوع الإجازة') }}
            <select name="leave_type">
                <option value="">{{ $t('All leave types', 'جميع أنواع الإجازات') }}</option>
                @foreach($leaveTypes as $type)
                    <option value="{{ $type }}" @selected($selectedType === $type)>{{ $leaveLabel($type) }}</option>
                @endforeach
            </select>
        </label>
        <div class="employee-filter-actions">
            <button type="submit" class="btn employee-action">{{ $t('Show report', 'عرض التقرير') }}</button>
            <a class="btn employee-action" href="{{ $summaryUrl }}">{{ $t('Reset', 'إعادة ضبط') }}</a>
            <a class="btn employee-action" href="{{ route('crm.hr.reports.index') }}">{{ $t('All Reports', 'كل التقارير') }}</a>
            <button type="button" class="btn employee-action" data-print-report>{{ $t('Print / Save PDF', 'طباعة / حفظ PDF') }}</button>
        </div>
    </form>

    <div class="employee-table-card">
        <div class="employee-table-scroll" tabindex="0" aria-label="{{ $t('Leave Summary table', 'جدول ملخص الإجازات') }}">
            <table class="employee-table leave-report-table">
                <thead><tr>
                    @foreach($columns as $column => $label)
                        <th scope="col" @if($sort === $column) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                            <a class="employee-sort" href="{{ $sortUrl($column) }}">
                                {{ $label }}
                                <svg class="kp-ui-icon" viewBox="0 0 16 16" aria-hidden="true"><path class="employee-sort-up" d="m4 6 4-4 4 4"/><path class="employee-sort-down" d="m4 10 4 4 4-4"/></svg>
                            </a>
                        </th>
                    @endforeach
                    @include('crm.hr.reports.leave-review-headings')
                </tr></thead>
                @forelse($groups as $key => $rows)
                    <tbody class="employee-group">
                        @include('crm.hr.employees.department-heading', [
                            'columnCount' => $columnCount,
                            'countLabel' => $rows->count().' '.($rows->count() === 1 ? $t('Request', 'طلب') : $t('Requests', 'طلبات')),
                        ])
                        @foreach($rows as $person)
                            <tr class="employee-row">
                                <td class="employee-code"><bdi>{{ $person->employee_code }}</bdi></td>
                                <td>@include('crm.hr.employees.person-cell', [
                                    'personUrl' => route('crm.hr.reports.employee-leave-details', ['employee' => $person->id, 'summary_from' => $from, 'summary_to' => $to]
                                        + array_diff_key($filters, ['from' => true, 'to' => true])),
                                    'photoLoading' => 'eager',
                                ])</td>
                                <td><span class="employee-department-badge"><svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-{{ $departmentIcon($key) }}"/></svg>{{ $departmentLabel($key) }}</span></td>
                                <td>{{ $person->job_title ?: '—' }}</td>
                                <td>{{ $leaveLabel($person->leave_type) }}</td>
                                <td><time datetime="{{ $person->start_date }}" dir="ltr">{{ \App\Support\Crm::date($person->start_date) }}</time></td>
                                <td><time datetime="{{ $person->end_date }}" dir="ltr">{{ \App\Support\Crm::date($person->end_date) }}</time></td>
                                <td>{{ $person->days }}</td>
                                <td><strong>{{ $approvedDays->get($person->employee_id, 0) }}</strong></td>
                                <td>@include('crm.hr.reports.leave-request-status', ['status' => $person->status])</td>
                                @include('crm.hr.reports.leave-review-cells', ['reviewedLeave' => $person])
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td colspan="{{ $columnCount }}" class="employee-empty">{{ $t('No leave requests for this period.', 'لا توجد طلبات إجازة في هذه الفترة.') }}</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </div>
</div>
@endsection
