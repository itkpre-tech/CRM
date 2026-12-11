@extends('crm.layout')
@section('title', \App\Support\Crm::t('HR Alerts', 'تنبيهات الموارد البشرية'))
@section('content')
@php
    $t = \App\Support\Crm::t(...);
@endphp
<link rel="stylesheet" href="{{ asset('assets/css/hr-v16.css') }}?v=16.1">
<link rel="stylesheet" href="{{ asset('assets/css/employee-print-brand.css') }}?v=1" media="print">
<link rel="stylesheet" href="{{ asset('assets/css/hr-alerts.css') }}?v=6">

<div class="hr16-page employee-directory hr-alerts">
    <header class="employee-heading no-print">
        <div class="employee-heading-title">
            <svg class="kp-ui-icon employee-heading-icon" aria-hidden="true"><use href="#kp-ico-bell"/></svg>
            <div>
                <h1>@yield('title')</h1>
                <p>{{ $t('Upcoming birthdays and document or contract expiries.', 'أعياد الميلاد القادمة ومواعيد انتهاء الوثائق والعقود.') }}</p>
            </div>
        </div>
    </header>

    <form class="hr16-filters hr-alerts-filters card no-print" action="{{ route('crm.hr.reports.alerts') }}" method="get">
        @if($selectedEmployee !== null)
            <input type="hidden" name="employee_id" value="{{ $selectedEmployee }}">
        @endif
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <label>
            {{ $t('Department', 'القسم') }}
            <select name="department">
                <option value="">{{ $t('All departments', 'كل الأقسام') }}</option>
                @foreach($departmentOptions as $department)
                    <option value="{{ $department }}" @selected($selectedDepartment === $department)>{{ $department }}</option>
                @endforeach
            </select>
        </label>
        <label>
            {{ $t('Employment status', 'الحالة الوظيفية') }}
            <select name="status">
                @foreach($employmentStatuses as $status => $label)
                    <option value="{{ $status }}" @selected($selectedStatus === $status)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>
            {{ $t('Alert Status', 'حالة التنبيه') }}
            <select name="alert_status">
                <option value="all" @selected($selectedAlertStatus === 'all')>{{ $t('All', 'الكل') }}</option>
                @foreach($statusLabels as $value => $label)
                    <option value="{{ $value }}" @selected($selectedAlertStatus === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>
            {{ $t('Period', 'المدة') }}
            <select name="window">
                @foreach(['30', '60', '90'] as $days)
                    <option value="{{ $days }}" @selected($window === $days)>{{ $days }} {{ $t('days', 'يومًا') }}</option>
                @endforeach
                <option value="all" @selected($window === 'all')>{{ $t('All dates', 'كل التواريخ') }}</option>
            </select>
        </label>
        <div class="employee-filter-actions">
            <button type="submit" class="btn employee-action">{{ $t('Show report', 'عرض التقرير') }}</button>
            <a class="btn employee-action" href="{{ route('crm.hr.reports.index') }}">{{ $t('All Reports', 'كل التقارير') }}</a>
            <button type="button" class="btn employee-action" data-print-report>{{ $t('Print / Save PDF', 'طباعة / حفظ PDF') }}</button>
        </div>
    </form>

    <div class="hr-alerts-print-heading">
        @include('crm.hr.reports.employee-print-brand', ['reportTitle' => $t('HR Alerts', 'تنبيهات الموارد البشرية')])
        <p class="hr-alerts-print-scope">
            {{ $selectedDepartment !== '' ? $selectedDepartment : $t('All departments', 'كل الأقسام') }}
            · {{ $employmentStatuses[$selectedStatus] }}
            @if($selectedAlertStatus !== 'all') · {{ $statusLabels[$selectedAlertStatus] }} @endif
            · {{ $window === 'all' ? $t('All dates', 'كل التواريخ') : $window.' '.$t('days', 'يومًا') }}
        </p>
    </div>

    @include('crm.hr.reports.hr-alerts-table')

    <div class="hr16-signature">{{ $t('Prepared by HR', 'إعداد HR') }} __________________　 {{ $t('Management review', 'اعتماد الإدارة') }} __________________</div>
</div>
@endsection
