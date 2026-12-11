@extends('crm.layout')
@section('title', \App\Support\Crm::t('Employee Expired Documents', 'مستندات الموظفين المنتهية'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $sortUrl = fn ($column) => route('crm.hr.overview', [
        'sort' => $column,
        'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc',
        'from' => $from ?? '', 'to' => $to ?? '',
    ] + $filters);
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/leave-reports.css') }}?v=10">
<div class="employee-directory leave-report">
    <header class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-file"/></svg>
            <h1>@yield('title')</h1>
        </div>
    </header>
    <form class="leave-report-filters no-print" method="get" action="{{ route('crm.hr.overview') }}">
        @if($sort)
            <input type="hidden" name="sort" value="{{ $sort }}">
            <input type="hidden" name="direction" value="{{ $direction }}">
        @endif
        <div class="leave-report-date-range" role="group" aria-label="{{ $t('Expiry date range', 'فترة انتهاء الصلاحية') }}">
            <label>{{ $t('From', 'من') }} <input type="date" name="from" value="{{ old('from', $from) }}"></label>
            <label>{{ $t('To', 'إلى') }} <input type="date" name="to" value="{{ old('to', $to) }}"></label>
        </div>
        @include('crm.hr.reports.department-employee-filters')
        <label>{{ $t('Status', 'الحالة') }}
            <select name="employment_status">
                @foreach($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <div class="employee-filter-actions">
            <button type="submit" class="btn employee-action">{{ $t('Filter', 'تصفية') }}</button>
            @if(auth()->user()->canResource('attendance', 'view') && auth()->user()->canPermission('hr.attendance_import'))
                <a class="btn employee-action" href="{{ route('crm.hr.attendance.import') }}">{{ $t('Import Attendance', 'استيراد الحضور') }}</a>
            @endif
            <button type="button" class="btn employee-action" data-print-report>{{ $t('Print', 'طباعة') }}</button>
        </div>
    </form>
    <div class="employee-table-card">
        <div class="employee-table-scroll" tabindex="0" aria-label="@yield('title')">
            <table class="employee-table leave-report-table">
                <thead><tr>
                    @include('crm.hr.reports.employee-sort-headings')
                    <th scope="col">{{ $t('Department', 'القسم') }}</th>
                    <th scope="col">{{ $t('Document / contract', 'المستند / العقد') }}</th>
                    <th scope="col">{{ $t('Expiry date', 'تاريخ الانتهاء') }}</th>
                    <th scope="col">{{ $t('Document status', 'حالة المستند') }}</th>
                </tr></thead>
                <tbody>
                    @forelse($records as $record)
                        @php($person = $record['person'])
                        <tr class="employee-row">
                            <td class="employee-code"><bdi>{{ $person->employee_code ?? '—' }}</bdi></td>
                            <td>@include('crm.hr.employees.person-cell', [
                                'personUrl' => route('crm.resource.show', ['employees', $person->id]),
                                'photoLoading' => 'eager',
                            ])</td>
                            <td>{{ filled($person->department) ? $departmentLabel($person->department) : '—' }}</td>
                            <td>{{ $t(...$record['type']) }}</td>
                            <td><time datetime="{{ $record['date'] }}" dir="ltr">{{ \App\Support\Crm::date($record['date']) }}</time></td>
                            <td><span class="employee-status {{ $record['expired'] ? 'employee-status-inactive' : 'employee-status-on_leave' }}"><i aria-hidden="true"></i>{{ $record['expired'] ? $t('Expired', 'منتهي') : $t('Upcoming', 'قادم') }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="employee-empty">{{ $t('No document or contract expiries match your filters.', 'لا توجد مستندات أو عقود تطابق الفلاتر المحددة.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
