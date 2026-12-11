@extends('crm.layout')
@section('title', \App\Support\Crm::t('Job Performance Details', 'تفاصيل الأداء الوظيفي'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
    $departmentIcon = \App\Support\HrCatalog::employeeDepartmentIcon(...);
    $departmentLabel = \App\Support\HrCatalog::employeeDepartmentLabel(...);
    $sortUrl = fn ($column) => route('crm.hr.reports.performance', [
        'sort' => $column, 'direction' => $sort === $column && $direction === 'asc' ? 'desc' : 'asc',
        'month' => $month, 'employment_status' => $selectedStatus,
    ] + $filters);
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/leave-reports.css') }}?v=10">
<div class="employee-directory leave-report">
    <header class="employee-heading">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-chart"/></svg>
            <h1>@yield('title')</h1>
        </div>
    </header>
    <form class="leave-report-filters no-print" method="get" action="{{ route('crm.hr.reports.performance') }}">
        @if($sort)
            <input type="hidden" name="sort" value="{{ $sort }}">
            <input type="hidden" name="direction" value="{{ $direction }}">
        @endif
        <label>{{ $t('Month', 'الشهر') }}
            <input type="month" name="month" value="{{ $month }}" min="2000-01" max="2100-12" required>
        </label>
        @include('crm.hr.reports.department-employee-filters')
        <label>{{ $t('Status', 'الحالة') }}
            <select name="employment_status">
                @foreach($employmentStatuses as $value => $label)
                    <option value="{{ $value }}" @selected($value === $selectedStatus)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <div class="employee-filter-actions">
            <button type="submit" class="btn employee-action">{{ $t('Filter', 'تصفية') }}</button>
            <button type="button" class="btn employee-action" data-print-report>{{ $t('Print', 'طباعة') }}</button>
        </div>
    </form>
    <div class="employee-table-card">
        <div class="employee-table-scroll" tabindex="0" aria-label="@yield('title')">
            <table class="employee-table leave-report-table">
                <thead><tr>
                    @include('crm.hr.reports.employee-sort-headings')
                    <th scope="col">{{ $t('Department', 'القسم') }}</th>
                    <th scope="col">{{ $t('Deals logged', 'الصفقات المسجلة') }}</th>
                    <th scope="col">{{ $t('Approved deals', 'الصفقات المعتمدة') }}</th>
                    <th scope="col">{{ $t('Approved company commissions (AED)', 'عمولات الشركة المعتمدة (درهم)') }}</th>
                    <th scope="col">{{ $t('Employee share (AED, not payroll)', 'حصة الموظف (درهم، ليست راتبًا)') }}</th>
                </tr></thead>
                @forelse($groups as $key => $rows)
                    <tbody class="employee-group">
                        @include('crm.hr.employees.department-heading', [
                            'columnCount' => 7,
                            'countLabel' => $rows->count().' '.($rows->count() === 1 ? $t('Employee', 'موظف') : $t('Employees', 'موظفون')),
                        ])
                        @foreach($rows as $person)
                            <tr class="employee-row">
                                <td class="employee-code"><bdi>{{ $person->employee_code ?? '—' }}</bdi></td>
                                <td>
                                    @if($person->id)
                                        @include('crm.hr.employees.person-cell', [
                                            'personUrl' => $person->deleted_at ? null : route('crm.resource.show', ['employees', $person->id]),
                                            'photoLoading' => 'eager',
                                        ])
                                    @else
                                        {{ $t('Unassigned', 'غير محدد') }}
                                    @endif
                                </td>
                                <td><span class="employee-department-badge">{{ $departmentLabel($key) }}</span></td>
                                <td>{{ $person->deal_count }}</td>
                                <td>{{ $person->approved_count }}</td>
                                <td>{{ number_format((float) $person->company_commission, 2) }}</td>
                                <td>{{ number_format((float) $person->employee_share, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td colspan="7" class="employee-empty">{{ $t('No leasing deals match your filters.', 'لا توجد صفقات تأجير تطابق الفلاتر.') }}</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </div>
</div>
@endsection
