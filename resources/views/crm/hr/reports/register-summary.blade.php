@extends('crm.layout')
@section('title', $overtime ? \App\Support\Crm::t('Overtime Summary', 'ملخص العمل الإضافي') : \App\Support\Crm::t('Short Visit Summary', 'ملخص الزيارات القصيرة'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $url = route('crm.hr.reports.register-summary', $register);
    $sortUrl = fn ($column) => route('crm.hr.reports.register-summary', [
        'register' => $register, 'from' => $from, 'to' => $to, 'sort' => $column,
        'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc',
    ] + $filters);
    $columns = $overtime ? 7 : 9;
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/leave-reports.css') }}?v=11">
<div class="employee-directory leave-report">
    <header class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-clock"/></svg>
            <h1>@yield('title')</h1>
        </div>
    </header>
    <form class="leave-report-filters no-print" method="get" action="{{ $url }}">
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <div class="leave-report-date-range" role="group" aria-label="{{ $t('Date range', 'نطاق التاريخ') }}">
            <label>{{ $t('From', 'من') }} <input type="date" name="from" value="{{ $from }}"></label>
            <label>{{ $t('To', 'إلى') }} <input type="date" name="to" value="{{ $to }}"></label>
        </div>
        @include('crm.hr.reports.department-employee-filters')
        @if($selectedDepartment !== '')
            <template data-report-employee-options>
                @include('crm.hr.reports.employee-filter-options', ['employeeOptions' => $allEmployeeOptions, 'selectedDepartment' => '', 'selectedEmployee' => null])
            </template>
        @endif
        <div class="employee-filter-actions">
            <button class="btn employee-action" type="submit">{{ $t('Filter', 'تصفية') }}</button>
            <a class="btn employee-action" href="{{ $url }}">{{ $t('Reset', 'إعادة ضبط') }}</a>
            <button class="btn employee-action" type="button" data-print-report>{{ $t('Print', 'طباعة') }}</button>
        </div>
    </form>
    <div class="employee-table-card">
        <div class="employee-table-scroll" tabindex="0" aria-label="@yield('title')">
            <table class="employee-table leave-report-table">
                <thead><tr>
                    @include('crm.hr.reports.employee-sort-headings')
                    <th scope="col">{{ $t('From', 'من') }}</th>
                    <th scope="col">{{ $t('To', 'إلى') }}</th>
                    <th scope="col">{{ $t('Duration', 'المدة') }}</th>
                    <th scope="col">{{ $t('Location', 'الموقع') }}</th>
                    <th scope="col">{{ $overtime ? $t('Notes', 'الملاحظات') : $t('Note', 'ملاحظة') }}</th>
                    @unless($overtime)
                        <th scope="col">{{ $t('CM Notes', 'ملاحظات المدير') }}</th>
                        <th scope="col">{{ $t('Status', 'الحالة') }}</th>
                    @endunless
                </tr></thead>
                @forelse($groups as $key => $rows)
                    <tbody class="employee-group">
                        @include('crm.hr.employees.department-heading', ['columnCount' => $columns,
                            'countLabel' => $rows->pluck('employee_id')->unique()->count().' '.$t('Employees', 'موظفون')])
                        @foreach($rows as $person)
                            <tr class="employee-row">
                                <td class="employee-code"><bdi>{{ $person->employee_code ?: '—' }}</bdi></td>
                                <td>@include('crm.hr.employees.person-cell', ['personUrl' => route('crm.resource.show', ['employees', $person->employee_id]), 'photoLoading' => 'eager'])</td>
                                @if($person->timed)
                                    @foreach([$person->start, $person->end] as $stamp)
                                        <td><time datetime="{{ $stamp->toDateTimeString() }}" dir="ltr">{{ $stamp->format('d-m-Y H:i') }}</time></td>
                                    @endforeach
                                    @php($minutes = (int) $person->start->diffInMinutes($person->end))
                                    <td>{{ intdiv($minutes, 60) }}{{ $t('h', 'س') }} {{ $minutes % 60 }}{{ $t('m', 'د') }}</td>
                                @else
                                    <td>{{ \App\Support\Crm::date($person->work_date) }} · {{ \App\Http\Controllers\RemsHrController::PERIODS[$person->period] ?? $person->period }}</td>
                                    <td>—</td>
                                    <td>—</td>
                                @endif
                                <td>{{ $person->location ?: '—' }}</td>
                                <td>
                                    @if(!$overtime && !$person->timed)
                                        <div>{{ \App\Http\Controllers\RemsHrController::TYPES[$person->adjustment_type] ?? $person->adjustment_type }} {{ $person->adjusted_time ? substr($person->adjusted_time, 0, 5) : '' }}</div>
                                    @endif
                                    @if($overtime && filled($person->work_done))
                                        <div>{{ $person->work_done }}</div>
                                    @endif
                                    {{ $person->remarks }}
                                </td>
                                @unless($overtime)
                                    <td dir="auto">{{ $person->review_remarks ?: '—' }}</td>
                                    <td>@include('crm.hr.reports.short-visit-status', ['status' => $person->status])</td>
                                @endunless
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td colspan="{{ $columns }}" class="employee-empty">{{ $t('No records match your filters.', 'لا توجد سجلات مطابقة للفلاتر.') }}</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </div>
</div>
@endsection
